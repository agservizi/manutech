<?php
use App\Support\Helpers;
$baseUrl = Helpers::config('base_url', '/');
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AssistMe • Manutenzione PC</title>
    <link rel="icon" type="image/png" href="data:image/png;base64,iVBORw0KGgo=" />
  <link href="https://cdn.jsdelivr.net/npm/tailwindcss@3.4.13/dist/tailwind.min.css" rel="stylesheet" crossorigin="anonymous">
</head>
<body class="bg-slate-100 text-slate-900 min-h-screen">
<header class="bg-slate-900 text-white p-4">
  <div class="max-w-6xl mx-auto flex items-center justify-between">
    <h1 class="text-xl font-semibold">AssistMe • Manutenzione PC</h1>
    <nav class="space-x-3">
      <button id="loginNav" class="px-3 py-2 rounded hover:bg-slate-800">Accesso</button>
      <button id="dashboardNav" class="px-3 py-2 rounded hover:bg-slate-800 hidden">Dashboard</button>
      <button id="logoutBtn" class="px-3 py-2 rounded bg-red-500 hover:bg-red-600 hidden">Logout</button>
    </nav>
  </div>
</header>

<main class="max-w-6xl mx-auto p-6 space-y-8">
  <section id="authSection" class="bg-white shadow rounded p-6">
    <h2 class="text-lg font-semibold mb-4">Accedi</h2>
    <form id="loginForm" class="space-y-4">
      <div>
        <label class="block text-sm font-medium">Email</label>
        <input type="email" name="email" class="mt-1 w-full border rounded px-3 py-2" required>
      </div>
      <div>
        <label class="block text-sm font-medium">Password</label>
        <input type="password" name="password" class="mt-1 w-full border rounded px-3 py-2" required>
      </div>
      <div id="totpWrapper" class="hidden">
        <label class="block text-sm font-medium">Codice 2FA</label>
  <input type="text" name="totp_token" inputmode="numeric" pattern="\d{6}" maxlength="6" class="mt-1 w-full border rounded px-3 py-2" placeholder="000000">
        <p class="mt-1 text-xs text-slate-500" id="totpHint">Inserisci il codice generato dall'app di autenticazione.</p>
      </div>
      <p id="loginError" class="text-sm text-red-600 hidden"></p>
      <button type="submit" class="px-4 py-2 bg-blue-600 text-white rounded hover:bg-blue-700">Entra</button>
    </form>
  </section>

  <section id="dashboardSection" class="hidden space-y-6">
    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
      <div class="bg-white shadow rounded p-4">
        <h3 class="font-semibold">Device online</h3>
        <p id="statsOnline" class="text-3xl">0</p>
      </div>
      <div class="bg-white shadow rounded p-4">
        <h3 class="font-semibold">Ticket aperti</h3>
        <p id="statsTickets" class="text-3xl">0</p>
      </div>
      <div class="bg-white shadow rounded p-4">
        <h3 class="font-semibold">Sessioni oggi</h3>
        <p id="statsSessions" class="text-3xl">0</p>
      </div>
    </div>

    <section class="bg-white shadow rounded p-4">
      <div class="flex items-center justify-between mb-4">
        <div>
          <h3 class="font-semibold">Dispositivi</h3>
          <p class="text-sm text-slate-500">Gestione dispositivi registrati</p>
        </div>
        <button id="refreshDevices" class="px-3 py-2 rounded bg-slate-900 text-white hover:bg-slate-800">Aggiorna</button>
      </div>
      <div class="overflow-x-auto">
        <table class="w-full text-left text-sm">
          <thead class="bg-slate-100 text-xs uppercase">
            <tr>
              <th class="px-3 py-2">Nome</th>
              <th class="px-3 py-2">Token</th>
              <th class="px-3 py-2">Ultimo contatto</th>
              <th class="px-3 py-2">Stato</th>
              <th class="px-3 py-2 text-right">Azioni</th>
            </tr>
          </thead>
          <tbody id="devicesTable" class="divide-y"></tbody>
        </table>
      </div>
    </section>

    <section class="bg-white shadow rounded p-4">
      <div class="flex items-center justify-between mb-4">
        <div>
          <h3 class="font-semibold">Ticket</h3>
          <p class="text-sm text-slate-500">Richieste di assistenza</p>
        </div>
        <button id="refreshTickets" class="px-3 py-2 rounded bg-slate-900 text-white hover:bg-slate-800">Aggiorna</button>
      </div>
      <div class="overflow-x-auto">
        <table class="w-full text-left text-sm">
          <thead class="bg-slate-100 text-xs uppercase">
            <tr>
              <th class="px-3 py-2">ID</th>
              <th class="px-3 py-2">Oggetto</th>
              <th class="px-3 py-2">Dispositivo</th>
              <th class="px-3 py-2">Stato</th>
              <th class="px-3 py-2">Aggiornato</th>
            </tr>
          </thead>
          <tbody id="ticketsTable" class="divide-y"></tbody>
        </table>
      </div>
    </section>

    <section class="bg-white shadow rounded p-4">
      <h3 class="font-semibold mb-4">Avvia sessione remota</h3>
      <form id="startSessionForm" class="space-y-4">
        <div>
          <label class="block text-sm font-medium">Ticket ID</label>
          <input type="number" name="ticket_id" class="mt-1 w-full border rounded px-3 py-2" required>
        </div>
        <div>
          <label class="block text-sm font-medium">Device ID</label>
          <input type="number" name="device_id" class="mt-1 w-full border rounded px-3 py-2" required>
        </div>
        <div class="flex items-center">
          <input id="consentCheckbox" type="checkbox" name="consent" value="yes" class="mr-2" required>
          <label for="consentCheckbox" class="text-sm">Confermo di aver ricevuto consenso esplicito dal cliente</label>
        </div>
        <button type="submit" class="px-4 py-2 bg-yellow-500 text-white rounded hover:bg-yellow-600">Genera stanza</button>
      </form>
      <div id="sessionResult" class="mt-4 text-sm text-slate-600"></div>
    </section>

    <section class="bg-white shadow rounded p-4 space-y-4">
      <div>
        <h3 class="font-semibold">Protezione account</h3>
        <p class="text-sm text-slate-500">Abilita l'autenticazione a due fattori per rafforzare la sicurezza.</p>
      </div>
      <p id="totpStatus" class="text-sm font-medium text-yellow-600">2FA non attiva</p>
      <div id="totpSetup" class="hidden space-y-3 border rounded p-3 bg-slate-50">
        <p class="text-sm">Scansiona il QR code generato dalla stringa riportata di seguito oppure inserisci manualmente il segreto nell'app di autenticazione.</p>
        <div class="text-sm">
          <span class="font-semibold">Segreto:</span>
          <code id="totpSecret" class="text-xs bg-white px-2 py-1 rounded border">—</code>
        </div>
        <div class="text-sm">
          <span class="font-semibold">URI:</span>
          <a id="totpUri" href="#" target="_blank" class="text-blue-600 break-all">—</a>
        </div>
        <form id="confirm2faForm" class="space-y-2">
          <label class="block text-sm font-medium">Codice di verifica</label>
          <input type="text" name="code" inputmode="numeric" pattern="\d{6}" maxlength="6" class="w-full border rounded px-3 py-2" required placeholder="000000">
          <button type="submit" class="px-4 py-2 bg-blue-600 text-white rounded hover:bg-blue-700">Conferma attivazione</button>
        </form>
      </div>
      <div class="flex flex-wrap gap-2">
  <button id="setup2faBtn" type="button" class="px-4 py-2 bg-slate-900 text-white rounded hover:bg-slate-800">Genera segreto 2FA</button>
  <button id="disable2faBtn" type="button" class="px-4 py-2 bg-red-500 text-white rounded hover:bg-red-600 hidden">Disattiva 2FA</button>
      </div>
    </section>

    <section class="bg-white shadow rounded p-4 space-y-3">
      <div>
        <h3 class="font-semibold">Privacy & GDPR</h3>
        <p class="text-sm text-slate-500">Scarica i tuoi dati o richiedi la cancellazione completa.</p>
      </div>
      <div class="flex flex-wrap gap-2">
  <button id="exportDataBtn" type="button" class="px-4 py-2 bg-green-600 text-white rounded hover:bg-green-700">Esporta dati</button>
  <button id="deleteDataBtn" type="button" class="px-4 py-2 bg-red-600 text-white rounded hover:bg-red-700">Cancella account</button>
      </div>
      <pre id="exportResult" class="text-xs bg-slate-900 text-slate-100 p-3 rounded hidden overflow-x-auto"></pre>
    </section>
  </section>
</main>

<div id="consentModal" class="fixed inset-0 flex items-center justify-center bg-black/50 hidden">
  <div class="bg-white rounded p-6 w-full max-w-md">
    <h3 class="text-lg font-semibold">Conferma condivisione</h3>
    <p class="mt-2 text-sm" id="consentMessage">Il tecnico richiede di avviare una sessione remota.</p>
    <div class="mt-4 flex justify-end space-x-2">
      <button class="px-4 py-2 rounded border" id="consentCancel">Annulla</button>
      <button class="px-4 py-2 rounded bg-blue-600 text-white" id="consentConfirm">Conferma e avvia</button>
    </div>
  </div>
</div>

<script>window.APP_BASE_URL = <?php echo json_encode($baseUrl, JSON_UNESCAPED_SLASHES); ?>;</script>
<script src="/assets/js/app.js" defer></script>
</body>
</html>
