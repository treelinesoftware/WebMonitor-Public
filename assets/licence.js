// ---- Treeline licence (Settings -> Licence) ----
// One subscription covers WebMonitor and the AI Helpdesk. Customers send the installation ID with
// their order and paste the licence block they receive here. Verified offline on the server.

const LICENCE_STATUS = {
  none: 'No licence installed',
  valid: 'Licence active',
  grace: 'Expired - grace period',
  expired: 'Expired',
  wrong_install: 'For a different installation',
  invalid: 'Not valid',
};

async function renderLicencePanel() {
  const box = document.getElementById('licence-status');
  let L;
  try { L = await jsonApi('api/licence.php', 'GET'); }
  catch (err) { box.innerHTML = `<p class="warn-text">${escapeHtml(err.message)}</p>`; return; }

  const ok = L.status === 'valid' || L.status === 'grace';
  const details = L.customer ? `
      <p>Licensed to <b>${escapeHtml(L.customer)}</b>${L.email ? ' · ' + escapeHtml(L.email) : ''}</p>
      <p class="hint">Edition: ${escapeHtml(L.edition || '-')} · Expires: ${escapeHtml(L.expires || 'never')} · Licence ${escapeHtml(L.lid || '')}</p>` : '';
  const proNote = L.webmonitor_pro && !L.pro_installed
    ? '<p class="warn-text small">This licence includes WebMonitor Pro, but the Pro edition is not installed on this server. Install it to use the Pro features.</p>'
    : L.webmonitor_pro ? '<p class="hint">WebMonitor Pro is unlocked by this licence. Choose which Pro features are on under <b>WebMonitor Pro</b>.</p>' : '';

  box.innerHTML = `
    <div class="settings-card">
      <h3>${escapeHtml(LICENCE_STATUS[L.status] || L.status)}</h3>
      ${L.message ? `<p class="${ok ? 'hint' : 'warn-text small'}">${escapeHtml(L.message)}</p>` : ''}
      ${details}
      ${proNote}
      ${L.status !== 'none' ? '<div class="settings-form inline"><button type="button" class="section-btn" id="licence-remove">Remove licence</button></div>' : ''}
    </div>
    <div class="settings-card">
      <h3>Install a licence</h3>
      <p class="hint">Subscriptions come from Treeline Software and cover WebMonitor and the AI Helpdesk.
        Send this installation ID with your order, then paste the licence block you receive.</p>
      <div class="settings-form inline">
        <code id="licence-iid">${escapeHtml(L.install_id)}</code>
        <button type="button" class="section-btn" id="licence-copy">Copy</button>
      </div>
      <form id="licence-form" class="settings-form">
        <textarea id="licence-text" rows="8" spellcheck="false" required
          placeholder="-----BEGIN TREELINE LICENCE-----" style="width:100%;font-family:ui-monospace,monospace;font-size:12px"></textarea>
        <div class="settings-form inline">
          <button type="submit" class="primary-btn">Install licence</button>
          <span class="form-msg" id="licence-msg"></span>
        </div>
      </form>
      <p class="hint">Get a subscription at <a href="${escapeHtml(L.upgrade_url)}" target="_blank" rel="noopener">treelinesoftware.ca</a>.</p>
    </div>`;

  document.getElementById('licence-copy').addEventListener('click', async () => {
    try { await navigator.clipboard.writeText(L.install_id); setMsg(document.getElementById('licence-msg'), 'Installation ID copied'); }
    catch (e) { setMsg(document.getElementById('licence-msg'), 'Select the ID and copy it', false); }
  });
  document.getElementById('licence-form').addEventListener('submit', async e => {
    e.preventDefault();
    const msg = document.getElementById('licence-msg');
    try {
      await jsonApi('api/licence.php', 'PUT', { text: document.getElementById('licence-text').value });
      reloadToSettings('licence');   // Pro tabs may appear
    } catch (err) { setMsg(msg, err.message, false); }
  });
  document.getElementById('licence-remove')?.addEventListener('click', async () => {
    if (!confirm('Remove the licence? Features it unlocks switch off. Nothing is deleted, and you can paste it again later.')) return;
    try { await jsonApi('api/licence.php', 'DELETE'); reloadToSettings('licence'); }
    catch (err) { setMsg(document.getElementById('licence-msg'), err.message, false); }
  });
}
