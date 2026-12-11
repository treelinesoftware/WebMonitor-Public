<?php
/**
 * Treeline licence check for WebMonitor (copy to includes/subscription.php).
 *
 * Accepts the same signed licence block as the AI Helpdesk, so one subscription covers both products.
 * Verification is offline (ECDSA P-256 / SHA-256 via openssl_verify) against the public key below.
 *
 * Hook into includes/pro.php, inside pro_unlocked(), before the token check:
 *     require_once __DIR__ . '/subscription.php';
 *     if (pro_available() && subscription_has('webmonitor_pro')) return $u = true;
 * The password unlock keeps working, so existing Pro customers are unaffected.
 * The licence block is stored in settings k='subscription_licence'.
 */

const SUBSCRIPTION_PUBLIC_KEY = <<<'PEM'
-----BEGIN PUBLIC KEY-----
MFkwEwYHKoZIzj0CAQYIKoZIzj0DAQcDQgAEFYOB0vwoBJE7N5DikJPA/ayTP954
qcQTw5DqyGUYGF51kaEcjUpSmgBcYWavQVWZmBIcBkvjOlj4nVZu19FsKQ==
-----END PUBLIC KEY-----
PEM;
const SUBSCRIPTION_GRACE_DAYS = 14;

function subscription_b64url_decode(string $s): string|false {
    return base64_decode(strtr($s, '-_', '+/') . str_repeat('=', (4 - strlen($s) % 4) % 4), true);
}

/** Raw ECDSA signature (r||s, 64 bytes) -> DER, which openssl_verify expects. Python's cryptography emits DER already. */
function subscription_sig_der(string $sig): string {
    if (strlen($sig) !== 64) return $sig;
    $int = function (string $x): string {
        $x = ltrim($x, "\0");
        if ($x === '' || ord($x[0]) & 0x80) $x = "\0" . $x;
        return "\x02" . chr(strlen($x)) . $x;
    };
    $seq = $int(substr($sig, 0, 32)) . $int(substr($sig, 32));
    return "\x30" . chr(strlen($seq)) . $seq;
}

/** Verify a licence block. Returns [payload|null, status, message]; status: valid|grace|expired|wrong_install|invalid. */
function subscription_parse(string $text, ?string $installId = null): array {
    if (!preg_match('/-----BEGIN TREELINE LICENCE-----(.*?)-----END TREELINE LICENCE-----/s', $text, $m))
        return [null, 'invalid', 'Paste the whole licence block.'];
    $parts = explode('.', preg_replace('/\s+/', '', $m[1]));
    if (count($parts) !== 2) return [null, 'invalid', 'The licence block is damaged.'];
    [$body, $sig] = [subscription_b64url_decode($parts[0]), subscription_b64url_decode($parts[1])];
    if ($body === false || $sig === false) return [null, 'invalid', 'The licence block is damaged.'];
    if (openssl_verify($body, subscription_sig_der($sig), SUBSCRIPTION_PUBLIC_KEY, OPENSSL_ALGO_SHA256) !== 1)
        return [null, 'invalid', 'Signature check failed: not issued by Treeline, or changed.'];
    $p = json_decode($body, true);
    if (!is_array($p) || !in_array('webmonitor', $p['products'] ?? [], true))
        return [null, 'invalid', 'This licence does not cover WebMonitor.'];
    if (!empty($p['install_id']) && $installId !== null && !hash_equals((string) $p['install_id'], $installId))
        return [$p, 'wrong_install', 'This licence was issued for a different installation.'];
    if (!empty($p['expires'])) {
        $days = (int) floor((strtotime($p['expires'] . ' 00:00:00 UTC') - strtotime(gmdate('Y-m-d') . ' 00:00:00 UTC')) / 86400);
        if ($days < -SUBSCRIPTION_GRACE_DAYS) return [$p, 'expired', "Expired on {$p['expires']}."];
        if ($days < 0) return [$p, 'grace', "Expired on {$p['expires']}; renew within " . (SUBSCRIPTION_GRACE_DAYS + $days) . ' days.'];
    }
    return [$p, 'valid', ''];
}

/** The installed licence, verified once per request. */
function subscription_licence(): array {
    static $cache = null;
    if ($cache !== null) return $cache;
    $text = '';
    try {
        $text = (string) db()->query("SELECT v FROM settings WHERE k = 'subscription_licence'")->fetchColumn();
    } catch (Throwable $e) { /* settings table not ready */ }
    if ($text === '') return $cache = [null, 'none', ''];
    // WebMonitor's own install id: licences issued for the helpdesk's install id are bound there instead,
    // so a combined licence should be issued without --install-id, or one per product.
    return $cache = subscription_parse($text, function_exists('pro_install_id') ? pro_install_id() : null);
}

function subscription_has(string $feature): bool {
    [$p, $status] = subscription_licence();
    return $p !== null && in_array($status, ['valid', 'grace'], true) && in_array($feature, $p['features'] ?? [], true);
}

/** Store a pasted licence after checking it. Returns [ok, message]. */
function subscription_install(string $text): array {
    [$p, $status, $msg] = subscription_parse($text, function_exists('pro_install_id') ? pro_install_id() : null);
    if (!in_array($status, ['valid', 'grace'], true)) return [false, $msg];
    db()->prepare("INSERT INTO settings (k, v) VALUES ('subscription_licence', ?) ON DUPLICATE KEY UPDATE v = VALUES(v)")
        ->execute([trim($text)]);
    return [true, 'Licensed to ' . ($p['customer'] ?? '?') . ($p['expires'] ? " until {$p['expires']}" : '')];
}

function subscription_remove(): void {
    db()->prepare("DELETE FROM settings WHERE k = 'subscription_licence'")->execute();
}
