/**
 * assets/js/api.js — Couche d'accès à l'API PHP
 * Toutes les requêtes retournent { success, message, state?, events? }
 * Après chaque action réussie, l'état est automatiquement appliqué.
 */

const API = (() => {
  const BASE = '/api';

  async function call(endpoint, data = {}) {
    try {
      const resp = await fetch(`${BASE}/${endpoint}.php`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        credentials: 'same-origin',
        body: JSON.stringify(data),
      });
      if (resp.status === 401) {
        window.location.href = '/views/lobby.php';
        return { success: false };
      }
      const text = await resp.text();
      try {
        return JSON.parse(text);
      } catch (err) {
        console.error(`API ${endpoint} returned invalid JSON:`, text);
        return { success: false, message: 'Réponse serveur invalide.', details: text };
      }
    } catch (e) {
      return { success: false, message: 'Erreur réseau: ' + e.message };
    }
  }

  async function get(endpoint) {
    try {
      const resp = await fetch(`${BASE}/${endpoint}.php`, {
        credentials: 'same-origin',
      });
      if (resp.status === 401) { window.location.href = '/views/lobby.php'; return { success: false }; }
      const text = await resp.text();
      try {
        return JSON.parse(text);
      } catch (err) {
        console.error(`API ${endpoint} returned invalid JSON:`, text);
        return { success: false, message: 'Réponse serveur invalide.', details: text };
      }
    } catch (e) {
      return { success: false, message: 'Erreur réseau: ' + e.message };
    }
  }

  return {
    // ── État ──────────────────────────────────────────────────
    getState: () => get('state'),

    // ── Salles ────────────────────────────────────────────────
    buildRoom:      (type, x, y, w, h) => call('room', { action:'build', type, x, y, w, h }),
    demolishRoom:   (room_id)         => call('room', { action:'demolish', room_id }),
    moveRoom:       (room_id, cells)  => call('room', { action:'move', room_id, cells }),
    updateRoomCells:(room_id, cells)  => call('room', { action:'update_cells', room_id, cells }),

    // ── Serveurs ──────────────────────────────────────────────
    buyServer:       (type, room_id) => call('server', { action:'buy',      type, room_id }),
    sellServer:      (server_id)    => call('server', { action:'sell',     server_id }),
    repairServer:    (server_id)    => call('server', { action:'repair',   server_id }),
    sellAllServers:  ()             => call('server', { action:'sell_all'  }),
    repairAllServers:()             => call('server', { action:'repair_all'}),

    // ── Employés ──────────────────────────────────────────────
    hireEmployee: (type)            => call('employee', { action:'hire', type }),
    fireEmployee: (emp_id)          => call('employee', { action:'fire', emp_id }),

    // ── Contrats ──────────────────────────────────────────────
    acceptContract: (contract_id)   => call('contract', { action:'accept', contract_id }),
    breakContract:  (contract_id)   => call('contract', { action:'break',  contract_id }),

    // ── Finance ───────────────────────────────────────────────
    takeLoan:   (amount)            => call('finance', { action:'loan',  amount }),
    repayLoan:  (loan_id, amount)   => call('finance', { action:'repay', loan_id, amount }),

    // ── R&D ───────────────────────────────────────────────────
    startResearch:  (tech_id)  => call('research', { action:'start',  tech_id }),
    cancelResearch: ()         => call('research', { action:'cancel' }),

    // ── Tick journalier ───────────────────────────────────────
    tick:       (time)              => call('tick', { time }),

    // ── Clients ───────────────────────────────────────────────
    signClient:   (offer_id)  => call('client', { action:'sign',      offer_id }),
    cancelClient: (client_id) => call('client', { action:'cancel',    client_id }),
    prCampaign:   (size)      => call('client', { action:'pr_campaign', size }),

    // ── Concurrents ───────────────────────────────────────────
    acquireCompetitor: (competitor_id) => call('competitor', { action: 'acquire', competitor_id }),

    // ── Partie ────────────────────────────────────────────────
    resetGame: () => call('reset', {}),

    // ── Auth ──────────────────────────────────────────────────
    login:    (username, password)              => call('auth', { action:'login',    username, password }),
    register: (username, email, password)       => call('auth', { action:'register', username, email, password }),
    logout:   ()                               => call('auth', { action:'logout' }),
  };
})();
