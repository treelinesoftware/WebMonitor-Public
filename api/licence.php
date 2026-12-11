<?php
// Treeline licence (Settings -> Licence). Admins only.
//   GET               -> status, customer, expiry, features, this installation's ID
//   PUT {text}        -> install a licence block
//   DELETE            -> remove the licence (the Pro password unlock, if used, is unaffected)
require_once __DIR__ . '/../includes/pro.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/subscription.php';
header('Content-Type: application/json');
$me = require_api_auth('admin');

function fail(int $code, string $msg): void {
    http_response_code($code);
    echo json_encode(['error' => $msg]);
    exit;
}

$method = $_SERVER['REQUEST_METHOD'];
if ($method === 'PUT') {
    $text = (string) ((json_decode(file_get_contents('php://input'), true) ?? [])['text'] ?? '');
    [$ok, $msg] = subscription_install($text);
    if (!$ok) fail(400, $msg);
    [$p] = subscription_parse($text);
    audit_log('licence.install', 'Installed Treeline licence', $p['lid'] ?? null,
              ['customer' => $p['customer'] ?? null, 'edition' => $p['edition'] ?? null, 'expires' => $p['expires'] ?? null],
              'ok', $me);
    echo json_encode(['ok' => true, 'message' => $msg, 'reload' => true]);
    exit;
}
if ($method === 'DELETE') {
    [$p] = subscription_licence();
    subscription_remove();
    audit_log('licence.remove', 'Removed Treeline licence', $p['lid'] ?? null, null, 'ok', $me);
    echo json_encode(['ok' => true, 'reload' => true]);
    exit;
}
if ($method !== 'GET') fail(405, 'method not allowed');

[$p, $status, $msg] = subscription_licence();
echo json_encode([
    'status' => $status,                 // none | valid | grace | expired | wrong_install | invalid
    'message' => $msg,
    'install_id' => pro_install_id(),
    'pro_installed' => pro_available(),
    'customer' => $p['customer'] ?? null,
    'email' => $p['email'] ?? null,
    'edition' => $p['edition'] ?? null,
    'expires' => $p['expires'] ?? null,
    'lid' => $p['lid'] ?? null,
    'features' => $p['features'] ?? [],
    'webmonitor_pro' => subscription_has('webmonitor_pro'),
    'upgrade_url' => 'https://treelinesoftware.ca',
]);
