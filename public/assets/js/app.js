const state = {
  user: null,
  devices: [],
  tickets: [],
  sessions: [],
  totpSetup: null,
};

const baseUrl = window.APP_BASE_URL || '';

function buildUrl(path) {
  if (path.startsWith('http')) {
    return path;
  }
  if (baseUrl && baseUrl !== '/' && !path.startsWith('/')) {
    return `${baseUrl.replace(/\/$/, '')}/${path}`;
  }
  if (baseUrl && baseUrl !== '/' && path.startsWith('/')) {
    return baseUrl.replace(/\/$/, '') + path;
  }
  return path;
}

async function apiRequest(path, options = {}) {
  const init = {
    method: 'GET',
    headers: {
      'Content-Type': 'application/json',
    },
    credentials: 'include',
    ...options,
  };

  const response = await fetch(buildUrl(path), init);
  if (response.status === 204) {
    return {};
  }

  const data = await response.json().catch(() => ({}));
  if (!response.ok) {
    const error = new Error(data.error || 'errore');
    error.code = data.error || 'error';
    error.status = response.status;
    error.payload = data;
    throw error;
  }
  return data;
}

function toggleDashboard(visible) {
  document.getElementById('authSection').classList.toggle('hidden', visible);
  document.getElementById('dashboardSection').classList.toggle('hidden', !visible);
  document.getElementById('dashboardNav').classList.toggle('hidden', !visible);
  document.getElementById('logoutBtn').classList.toggle('hidden', !visible);
  document.getElementById('loginNav').classList.toggle('hidden', visible);
  if (visible) {
    document.getElementById('loginForm').reset();
    hideTotpField();
    clearLoginError();
    return;
  }
  const exportResult = document.getElementById('exportResult');
  if (exportResult) {
    exportResult.classList.add('hidden');
    exportResult.textContent = '';
  }
  state.totpSetup = null;
}

function setLoginError(message) {
  const el = document.getElementById('loginError');
  if (!message) {
    el.classList.add('hidden');
    el.textContent = '';
    return;
  }
  el.textContent = message;
  el.classList.remove('hidden');
}

function showTotpField() {
  document.getElementById('totpWrapper').classList.remove('hidden');
}

function hideTotpField() {
  document.getElementById('totpWrapper').classList.add('hidden');
  const input = document.querySelector('input[name="totp_token"]');
  if (input) {
    input.value = '';
  }
}

async function loadProfile() {
  try {
    const data = await apiRequest('/api/profile');
    state.user = data.user;
    toggleDashboard(true);
    await Promise.all([
      refreshDevices(),
      refreshTickets(),
      refreshSessions(),
    ]);
    updateStats();
    updateSecurityUI();
  } catch (err) {
    console.warn('Profilo non disponibile', err);
  }
}

function renderDevices(devices) {
  const container = document.getElementById('devicesTable');
  container.innerHTML = '';
  devices.forEach((device) => {
    const tr = document.createElement('tr');
    tr.innerHTML = `
      <td class="px-3 py-2">${device.name}</td>
      <td class="px-3 py-2 text-xs font-mono">${device.device_token}</td>
      <td class="px-3 py-2">${device.last_seen || '—'}</td>
      <td class="px-3 py-2"><span class="px-2 py-1 rounded text-xs ${device.status === 'online' ? 'bg-green-100 text-green-700' : 'bg-slate-100 text-slate-600'}">${device.status}</span></td>
      <td class="px-3 py-2 text-right">
        <button class="text-sm text-blue-600" data-device-id="${device.id}">Dettagli</button>
      </td>
    `;
    container.appendChild(tr);
  });
  state.devices = devices;
}

function renderTickets(tickets) {
  const container = document.getElementById('ticketsTable');
  container.innerHTML = '';
  tickets.forEach((ticket) => {
    const tr = document.createElement('tr');
    tr.innerHTML = `
      <td class="px-3 py-2">${ticket.id}</td>
      <td class="px-3 py-2">${ticket.subject}</td>
      <td class="px-3 py-2">${ticket.device_name || ticket.device_id}</td>
      <td class="px-3 py-2">${ticket.status}</td>
      <td class="px-3 py-2">${ticket.updated_at}</td>
    `;
    container.appendChild(tr);
  });
  state.tickets = tickets;
}

function updateStats() {
  const online = state.devices.filter((d) => d.status === 'online').length;
  const openTickets = state.tickets.filter((t) => ['open', 'in_progress'].includes(t.status)).length;
  const today = new Date().toISOString().slice(0, 10);
  const sessionsToday = state.sessions.filter((s) => s.started_at && s.started_at.startsWith(today)).length;

  document.getElementById('statsOnline').textContent = online;
  document.getElementById('statsTickets').textContent = openTickets;
  document.getElementById('statsSessions').textContent = sessionsToday;
}

async function refreshDevices() {
  const data = await apiRequest('/api/devices');
  renderDevices(data.devices || []);
}

async function refreshTickets() {
  const data = await apiRequest('/api/tickets');
  renderTickets(data.tickets || []);
}

async function refreshSessions() {
  const data = await apiRequest('/api/sessions');
  state.sessions = data.sessions || [];
}

async function handleLogin(event) {
  event.preventDefault();
  const formData = new FormData(event.target);
  const payload = Object.fromEntries(formData.entries());
  try {
    await apiRequest('/api/login', {
      method: 'POST',
      body: JSON.stringify(payload),
    });
    await loadProfile();
  } catch (err) {
    if (err.code === 'totp_required') {
      showTotpField();
      setLoginError('Inserisci il codice 2FA per completare l\'accesso.');
      return;
    }
    if (err.code === 'totp_invalid') {
      showTotpField();
      setLoginError('Codice 2FA non valido. Riprova.');
      return;
    }
    setLoginError('Accesso fallito: ' + err.message);
  }
}

function clearLoginError() {
  setLoginError('');
}

async function handleLogout() {
  try {
    await apiRequest('/api/logout', { method: 'POST', body: '{}' });
  } catch (err) {
    console.warn('Logout fallito', err);
  }
  state.user = null;
  toggleDashboard(false);
}

async function handleStartSession(event) {
  event.preventDefault();
  const formData = new FormData(event.target);
  if (!formData.get('consent')) {
    alert('Serve confermare il consenso.');
    return;
  }
  const payload = {
    ticket_id: Number(formData.get('ticket_id')),
    device_id: Number(formData.get('device_id')),
    consent: 'yes',
  };
  try {
    const data = await apiRequest('/api/sessions/start', {
      method: 'POST',
      body: JSON.stringify(payload),
    });
    const lines = [
      `ID sessione: ${data.session_id}`,
      `Stanza generata: ${data.room}`,
      `Endpoint REST signalling: ${data.signalling.endpoint}`,
    ];
    if (data.signalling?.websocket_url) {
      lines.push(`WebSocket signalling: ${data.signalling.websocket_url}`);
      lines.push('Usa /api/signalling/token per ottenere il token WebSocket.');
    }
    if (data.remote_agent?.enabled) {
      lines.push(`Agente remoto (${data.remote_agent.vendor}): ${data.remote_agent.host}:${data.remote_agent.port}`);
    }
    document.getElementById('sessionResult').textContent = lines.join('\n');
    await refreshSessions();
    updateStats();
  } catch (err) {
    alert('Impossibile creare la sessione: ' + err.message);
  }
}

function updateSecurityUI() {
  const statusEl = document.getElementById('totpStatus');
  const setupBtn = document.getElementById('setup2faBtn');
  const disableBtn = document.getElementById('disable2faBtn');
  const setupPane = document.getElementById('totpSetup');

  if (!state.user) {
    statusEl.textContent = '2FA non attiva';
    setupBtn.disabled = false;
    setupBtn.classList.remove('hidden');
    disableBtn.classList.add('hidden');
    setupPane.classList.add('hidden');
    return;
  }

  if (state.user.totp_enabled) {
    statusEl.textContent = '2FA attiva su questo account';
    statusEl.classList.remove('text-yellow-600');
    statusEl.classList.add('text-green-600');
    disableBtn.classList.remove('hidden');
    setupBtn.classList.add('hidden');
    setupPane.classList.add('hidden');
  } else {
    statusEl.textContent = '2FA non attiva';
    statusEl.classList.remove('text-green-600');
    statusEl.classList.add('text-yellow-600');
    setupBtn.classList.remove('hidden');
    disableBtn.classList.add('hidden');
    setupPane.classList.add('hidden');
  }
}

async function handle2faSetup() {
  try {
    const data = await apiRequest('/api/2fa/setup', { method: 'POST', body: '{}' });
    state.totpSetup = data;
    document.getElementById('totpSecret').textContent = data.secret;
    document.getElementById('totpUri').textContent = data.otpauth_uri;
    document.getElementById('totpUri').href = data.otpauth_uri;
    document.getElementById('totpSetup').classList.remove('hidden');
  } catch (err) {
    alert('Impossibile generare il segreto 2FA: ' + err.message);
  }
}

async function handle2faConfirm(event) {
  event.preventDefault();
  const formData = new FormData(event.target);
  try {
    await apiRequest('/api/2fa/enable', {
      method: 'POST',
      body: JSON.stringify({ code: formData.get('code') }),
    });
    state.totpSetup = null;
    document.getElementById('totpSetup').classList.add('hidden');
    await loadProfile();
    alert('2FA attivata con successo.');
  } catch (err) {
    alert('Errore durante la conferma 2FA: ' + err.message);
  }
}

async function handle2faDisable() {
  const code = window.prompt('Inserisci un codice TOTP corrente per disattivare la 2FA');
  if (!code) {
    return;
  }
  try {
    await apiRequest('/api/2fa/disable', {
      method: 'POST',
      body: JSON.stringify({ code }),
    });
    await loadProfile();
    alert('2FA disattivata.');
  } catch (err) {
    alert('Impossibile disattivare la 2FA: ' + err.message);
  }
}

async function handleExportData() {
  try {
    const data = await apiRequest('/api/privacy/export');
    const pretty = JSON.stringify(data.export, null, 2);
    const output = document.getElementById('exportResult');
    output.textContent = pretty;
    output.classList.remove('hidden');
  } catch (err) {
    alert('Export fallito: ' + err.message);
  }
}

async function handleDeleteAccount() {
  const confirmed = window.confirm('Sei sicuro di voler cancellare definitivamente il tuo account?');
  if (!confirmed) {
    return;
  }
  try {
    const result = await apiRequest('/api/privacy/delete', {
      method: 'DELETE',
      body: JSON.stringify({}),
    });
    if (result.status === 'scheduled') {
      alert(`Richiesta registrata. L'account sarà cancellato trascorsi ${result.grace_days} giorni (non prima di ${result.available_at}).`);
      return;
    }
    alert('Account cancellato. Verrai disconnesso.');
    await handleLogout();
  } catch (err) {
    alert('Impossibile cancellare l\'account: ' + err.message);
  }
}

function init() {
  document.getElementById('loginForm').addEventListener('submit', handleLogin);
  document.getElementById('logoutBtn').addEventListener('click', handleLogout);
  document.getElementById('refreshDevices').addEventListener('click', () => refreshDevices().catch(console.error));
  document.getElementById('refreshTickets').addEventListener('click', () => refreshTickets().catch(console.error));
  document.getElementById('startSessionForm').addEventListener('submit', handleStartSession);
  document.getElementById('setup2faBtn').addEventListener('click', handle2faSetup);
  document.getElementById('confirm2faForm').addEventListener('submit', handle2faConfirm);
  document.getElementById('disable2faBtn').addEventListener('click', handle2faDisable);
  document.getElementById('exportDataBtn').addEventListener('click', handleExportData);
  document.getElementById('deleteDataBtn').addEventListener('click', handleDeleteAccount);
  loadProfile().catch(() => toggleDashboard(false));
}

document.addEventListener('DOMContentLoaded', init);
