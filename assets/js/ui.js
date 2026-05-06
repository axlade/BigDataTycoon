/**
 * assets/js/ui.js — Rendu des panneaux et interactions UI
 * Dépend de: constants.js, api.js
 * G est défini dans game.js (chargé après ui.js)
 */

// ── Helpers de formatage ──────────────────────────────────────
function fmt(n) {
  const a = Math.abs(n), s = n < 0 ? '-' : '';
  if (a >= 1e6) return s + '$' + (a / 1e6).toFixed(1) + 'M';
  if (a >= 1000) return s + '$' + (a / 1000).toFixed(1) + 'k';
  return s + '$' + Math.floor(a).toLocaleString('fr');
}
function fmtk(n) {
  const s = n < 0 ? '-' : '';
  return s + '$' + Math.abs(Math.floor(n)).toLocaleString('fr');
}

function repInfo(rep) {
  if (rep >= 75) return { label: 'Excellent',  color: '#2ecc71', cls: 'good' };
  if (rep >= 55) return { label: 'Bon',        color: '#4ade80', cls: 'good' };
  if (rep >= 40) return { label: 'Moyen',      color: '#f39c12', cls: 'warn' };
  if (rep >= 25) return { label: 'Bas',        color: '#e67e22', cls: 'warn' };
  return             { label: 'Critique',   color: '#e74c3c', cls: 'bad'  };
}

// ── Notifications (toasts) ────────────────────────────────────
function notify(msg, type = 'info') {
  const container = document.getElementById('notifications');
  const d = document.createElement('div');
  d.className = 'notif ' + type;
  d.textContent = msg;
  container.appendChild(d);
  setTimeout(() => d.remove(), 4000);
}

// Notification d'attaque persistante et cliquable — reste jusqu'à interaction
function notifyAttack(event) {
  const container = document.getElementById('notifications');

  const typeIcon = { HACK:'🔓', STEAL_CONTRACT:'📋', SABOTAGE:'⚙️', REPUTATION_SMEAR:'📢' };
  const typeName = { HACK:'Piratage', STEAL_CONTRACT:'Vol de contrat', SABOTAGE:'Sabotage', REPUTATION_SMEAR:'Diffamation' };

  const d = document.createElement('div');
  d.className = 'notif-attack';
  d.innerHTML = `
    <span class="notif-attack-close" title="Ignorer">✕</span>
    ${typeIcon[event.attack_type] ?? '⚠️'} Attaque — ${typeName[event.attack_type] ?? event.attack_type}
    <div class="notif-attack-sub">Par <b>${event.competitor}</b> · Cliquez pour répondre</div>
    <div class="notif-attack-bar"></div>
  `;

  // Clic sur la notif → ouvre le panneau Rivaux
  d.addEventListener('click', e => {
    if (e.target.classList.contains('notif-attack-close')) { d.remove(); return; }
    d.remove();
    openPanel('competitors');
  });

  container.appendChild(d);

  // Barre qui se vide en 60s
  let secs = 60;
  const bar = d.querySelector('.notif-attack-bar');
  const t = setInterval(() => {
    secs--;
    if (bar) bar.style.width = Math.max(0, (secs / 60) * 100) + '%';
    if (secs <= 0) { clearInterval(t); d.remove(); }
  }, 1000);
}

// ── Application d'un état serveur ─────────────────────────────
function applyState(state) {
  if (!state) return;
  const clientOnly = {
    speed: G.speed, paused: G.paused, mode: G.mode,
    buildRoom: G.buildRoom, buildSrv: G.buildSrv,
    drag0: G.drag0, dragN: G.dragN, selRoom: G.selRoom,
    activeTab: G.activeTab, empAnims: G.empAnims,
    tickPending: G.tickPending,
  };
  Object.assign(G, state, clientOnly);

  G.employees.forEach(emp => {
    if (!G.empAnims[emp.id]) G.empAnims[emp.id] = { tx: emp.x, ty: emp.y, mt: 0 };
  });
  const empIds = new Set(G.employees.map(e => e.id));
  Object.keys(G.empAnims).forEach(id => { if (!empIds.has(+id)) delete G.empAnims[id]; });

  if (G.game_won || G.game_lost) {
    showGameOver(!!G.game_won);
    return;
  }

  updateTopBar();
  if (document.getElementById('panel-overlay').classList.contains('open')) renderPanel();
  if (G.selRoom) showRoomPopup(G.selRoom);
}

// ── Écran de fin de partie ────────────────────────────────────
function showGameOver(won) {
  setSpeed(0);
  const overlay = document.getElementById('gameover-overlay');
  document.getElementById('gameover-icon').textContent  = won ? '🏆' : '💸';
  document.getElementById('gameover-title').textContent = won ? 'VICTOIRE !' : 'FAILLITE';
  document.getElementById('gameover-sub').textContent   = won
    ? 'Vous avez conquis le marché des données !'
    : 'Votre datacenter est en faillite (−$50 000).';

  const competitors = (G.competitors || []);
  const acquired    = competitors.filter(c => c.status === 'defeated').length;
  const totalCells  = (G.rooms || []).reduce((s, r) => s + (r.cell_count || r.w * r.h), 0);

  document.getElementById('gameover-stats').innerHTML = `
    <div class="go-stat">📅 Durée &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;: <b>Jour ${G.day}</b></div>
    <div class="go-stat">💰 Solde &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;: <b>${fmtk(G.money)}</b></div>
    <div class="go-stat">⭐ Réputation : <b>${Math.round(G.reputation)}/100</b></div>
    <div class="go-stat">⚔️ Rivaux &nbsp;&nbsp;&nbsp;&nbsp;: <b>${acquired}/${competitors.length} rachetés</b></div>
    <div class="go-stat">🏗️ Grille &nbsp;&nbsp;&nbsp;&nbsp;: <b>${totalCells}/225 cellules</b></div>
    <div class="go-stat">📈 Revenus tot.: <b>${fmtk(G.total_rev)}</b></div>
  `;
  overlay.className     = won ? 'gameover-win' : 'gameover-lose';
  overlay.style.display = 'flex';
}

async function newGame() {
  const r = await API.resetGame();
  if (r.success) window.location.reload();
  else notify(r.message || 'Erreur lors de la réinitialisation.', 'error');
}

// ── Topbar ────────────────────────────────────────────────────
function updateTopBar() {
  const st = G.stats || {};
  const mo = document.getElementById('stat-money');
  mo.textContent = fmtk(G.money);
  mo.className = 'stat-value ' + (G.money < 0 ? 'bad' : G.money < 15000 ? 'warn' : 'good');

  document.getElementById('stat-day').textContent = 'Jour ' + G.day;

  const pw = document.getElementById('stat-power');
  pw.textContent = (st.used_pow || 0) + '/' + (st.total_pow || 0) + ' kW';
  pw.className = 'stat-value ' + (st.used_pow > st.total_pow ? 'bad' : st.used_pow > st.total_pow * 0.8 ? 'warn' : '');

  document.getElementById('stat-cap').textContent = (st.used_cap || 0) + '/' + (st.total_cap || 0) + ' UC';
  document.getElementById('stat-emp').textContent = (G.employees || []).length;

  const nc  = (G.contracts || []).length;
  const ncl = (G.clients   || []).filter(c => c.status === 'active').length;
  document.getElementById('stat-cont').textContent = (nc + ncl) + ' actifs';

  const rep   = G.reputation != null ? G.reputation : 50;
  const ri    = repInfo(rep);
  const repEl = document.getElementById('stat-rep');
  if (repEl) {
    repEl.textContent = Math.round(rep) + '/100';
    repEl.className   = 'stat-value ' + ri.cls;
  }

  const net = document.getElementById('stat-net');
  const dn  = st.daily_net || 0;
  net.textContent = (dn >= 0 ? '+' : '') + fmtk(dn) + '/j';
  net.className = 'stat-value ' + (dn >= 0 ? 'good' : 'bad');

  const rpEl = document.getElementById('stat-rp');
  const ar   = G.active_research;
  if (ar) {
    rpEl.textContent = `🔬 ${ar.name} ${ar.pct}%`;
    rpEl.title = `ETA: ~${ar.eta_days}j | +${G.rp_per_day || 0} RP/j`;
  } else {
    rpEl.textContent = Math.floor(G.rp || 0) + ' RP';
    rpEl.title = `+${G.rp_per_day || 0} RP/jour`;
  }
  rpEl.style.color = '#a78bfa';
}

// ── Panel Drawer ─────────────────────────────────────────────
const PANEL_TITLES = {
  build:     '🏗️ Construction',
  servers:   '🖥️ Serveurs',
  employees: '👥 Équipe',
  contracts: '📋 Contrats',
  clients:   '🤝 Clients & Abonnements',
  finance:   '🏦 Finance',
  research:  '🔬 Arbre de Recherche',
  competitors: '⚔️ Concurrents & Attaques',
};

function openPanel(tab) {
  G.activeTab = tab;
  document.querySelectorAll('.nav-btn').forEach(b => b.classList.remove('nav-active'));
  const nbtn = document.getElementById('nav-' + tab);
  if (nbtn) nbtn.classList.add('nav-active');
  const titleEl = document.getElementById('panel-drawer-title');
  if (titleEl) titleEl.textContent = PANEL_TITLES[tab] || tab;
  const isWide    = (tab === 'research');
  const isTabbed  = (tab === 'clients');
  document.getElementById('panel-drawer').classList.toggle('panel-wide',   isWide);
  document.getElementById('panel-drawer').classList.toggle('panel-tabbed', isTabbed);
  document.getElementById('panel-overlay').classList.add('open');
  renderPanel();
}

function closePanel() {
  document.getElementById('panel-overlay').classList.remove('open');
  document.querySelectorAll('.nav-btn').forEach(b => b.classList.remove('nav-active'));
  const drawer = document.getElementById('panel-drawer');
  drawer.classList.remove('panel-wide', 'panel-tabbed');
  G.activeTab = null;
}

function handleOverlayClick(e) {
  if (e.target === document.getElementById('panel-overlay')) closePanel();
}

function renderPanel() {
  const el = document.getElementById('panel-content');
  if (!el) return;
  switch (G.activeTab) {
    case 'build':     renderBuild(el);     break;
    case 'servers':   renderServers(el);   break;
    case 'employees': renderEmployees(el); break;
    case 'contracts': renderContracts(el); break;
    case 'clients':   renderClients(el);   break;
    case 'finance':   renderFinance(el);   break;
    case 'research':  renderResearch(el);  break;
    case 'competitors': renderCompetitors(el); break;
  }
}

// ── Mode ──────────────────────────────────────────────────────
function setMode(mode) {
  G.mode = mode; G.drag0 = null; G.dragN = null;
  if (mode !== 'move_room')  G.movingRoom = null;
  if (mode !== 'edit_cells') G.editCells  = null;
  const cursors = { build:'crosshair', demolish:'not-allowed', place_server:'cell', move_room:'grab', edit_cells:'crosshair' };
  document.getElementById('gameCanvas').style.cursor = cursors[mode] || 'default';
  // Masquer le popup en mode actif (il gênerait la visibilité)
  if (mode !== 'select') {
    const popup = document.getElementById('room-popup');
    if (popup) popup.style.display = 'none';
  }
  updateModeHud();
}

function updateModeHud() {
  const hud = document.getElementById('mode-hud');
  if (!hud) return;
  if (G.mode === 'edit_cells' && G.editCells) {
    const cnt = G.editCells.current.length;
    hud.innerHTML = `
      <span style="color:#a78bfa;font-size:10px;padding:0 6px;font-family:'Oxanium',sans-serif">${cnt} cellule${cnt>1?'s':''}</span>
      <button class="mode-btn active-mode" onclick="confirmEditCells()" title="Confirmer la forme">✓</button>
      <button class="mode-btn" onclick="cancelEditCells()" title="Annuler">✕</button>`;
  } else if (G.mode === 'move_room') {
    hud.innerHTML = `
      <span style="color:#f39c12;font-size:10px;padding:0 6px;font-family:'Oxanium',sans-serif">Cliquez pour placer</span>
      <button class="mode-btn" onclick="cancelMove()" title="Annuler le déplacement">✕</button>`;
  } else {
    hud.innerHTML = `
      <button class="mode-btn ${G.mode==='select'?'active-mode':''}" id="mbtn-select" title="Sélectionner" onclick="setMode('select')">👆</button>
      <button class="mode-btn ${G.mode==='demolish'?'demolish-mode':''}" id="mbtn-demolish" title="Démolir (40% remb.)" onclick="setMode('demolish')">🗑️</button>`;
  }
}

// ── Déplacement de salle ──────────────────────────────────────
function enterMoveMode(roomId) {
  const room = G.rooms.find(r => r.id === roomId);
  if (!room) return;
  G.movingRoom = { id: roomId, cells: roomCells(room) };
  setMode('move_room');
  closePanel();
  notify('Cliquez sur la grille pour déposer la salle · Clic droit ou Échap pour annuler', 'info');
}

function cancelMove() {
  G.movingRoom = null;
  setMode('select');
}

// ── Édition de forme ──────────────────────────────────────────
function enterEditMode(roomId) {
  const room = G.rooms.find(r => r.id === roomId);
  if (!room) return;
  const cells = roomCells(room);
  G.editCells = { roomId, original: cells.map(c => [c[0],c[1]]), current: cells.map(c => [c[0],c[1]]), dragMode: null };
  setMode('edit_cells');
  closePanel();
  notify('Cliquez sur une cellule voisine pour l\'ajouter (+450$) · Cliquez sur une cellule existante pour la retirer · Glissez pour peindre', 'info');
}

function confirmEditCells() {
  if (!G.editCells) return;
  const { roomId, current } = G.editCells;
  G.editCells = null;
  setMode('select');
  API.updateRoomCells(roomId, current).then(resp => {
    if (resp.message) notify(resp.message, resp.success ? 'success' : 'error');
    if (resp.state)   applyState(resp.state);
  });
}

function cancelEditCells() {
  G.editCells = null;
  setMode('select');
}

// ── Popup contextuel de salle ─────────────────────────────────

function showRoomPopup(roomId) {
  if (!roomId) { hideRoomPopup(); return; }
  const room = G.rooms.find(r => r.id === roomId);
  if (!room)  { hideRoomPopup(); return; }

  const rt  = ROOMS[room.type];
  const cnt = room.cell_count || room.w * room.h;

  // Stats spécifiques au type
  let stats = `${cnt} cellule${cnt > 1 ? 's' : ''}`;
  if (room.type === 'SERVER')   stats += ` &nbsp;·&nbsp; ${room.servers.length}/${cnt} serveurs`;
  if (room.type === 'POWER')    stats += ` &nbsp;·&nbsp; ${cnt * 25} kW`;
  if (room.type === 'COOLING')  stats += ` &nbsp;·&nbsp; ${cnt * 20} refr.`;
  if (room.type === 'UPS')      stats += ` &nbsp;·&nbsp; ${cnt * 15} kW secours`;
  if (room.type === 'HYPERCOOL') stats += ` &nbsp;·&nbsp; ${cnt * 50} refr.`;
  if (room.type === 'LABRD')    stats += ` &nbsp;·&nbsp; Héberge chercheurs`;
  if (room.type === 'BIOLAB')   stats += ` &nbsp;·&nbsp; ${cnt * 8} RP/j`;
  if (room.type === 'NETWORK')  stats += ` &nbsp;·&nbsp; +20% revenus`;
  if (room.type === 'OFFICE')   stats += ` &nbsp;·&nbsp; +${cnt * 4} slots employés`;
  if (room.cells && room.cells.length) stats += ' &nbsp;<span style="color:#a78bfa;font-size:9px">★ libre</span>';

  const popup = document.getElementById('room-popup');
  popup.innerHTML = `
    <button class="rp-close" onclick="hideRoomPopup()">✕</button>
    <div class="rp-title">${rt.icon} ${rt.name}</div>
    <div class="rp-stats">${stats}</div>
    <div class="rp-actions">
      <button class="rp-btn" onclick="enterMoveMode(${room.id})">🔀<span>Déplacer</span></button>
      <button class="rp-btn" onclick="enterEditMode(${room.id})">✏️<span>Modifier</span></button>
      <button class="rp-btn rp-btn-danger" onclick="showModal('Démolir','Démolir cette salle? (40% remboursé)',()=>doAction('demolish',${room.id}))">🗑️<span>Démolir</span></button>
    </div>`;
  popup.style.display = 'block';
  _positionRoomPopup(room);
}

function hideRoomPopup() {
  const popup = document.getElementById('room-popup');
  if (popup) popup.style.display = 'none';
  G.selRoom = null;
}

function _positionRoomPopup(room) {
  const popup  = document.getElementById('room-popup');
  const canvas = document.getElementById('gameCanvas');
  if (!popup || !canvas) return;

  const rect = canvas.getBoundingClientRect();
  const off  = gridOffset();

  // Centre horizontal de la bbox, bord supérieur
  const screenX = rect.left + off.x + (room.x + room.w / 2) * CELL;
  const screenY = rect.top  + off.y + room.y * CELL;

  popup.style.left = screenX + 'px';
  popup.style.top  = (screenY - 12) + 'px';
  popup.style.setProperty('--arrow-offset', '0px');

  // Clamp horizontal après un frame (on connaît la largeur réelle)
  requestAnimationFrame(() => {
    const pw   = popup.offsetWidth;
    const vw   = window.innerWidth;
    let   left = screenX - pw / 2;
    const clamped = Math.max(8, Math.min(vw - pw - 8, left));
    popup.style.left = clamped + 'px';
    // Décaler la flèche pour pointer quand même sur la salle
    popup.style.setProperty('--arrow-offset', (left - clamped) + 'px');
  });
}

function updateRoomPopupPos() {
  if (!G.selRoom) return;
  const room = G.rooms.find(r => r.id === G.selRoom);
  if (room) _positionRoomPopup(room);
}

function setBuildRoom(type) {
  G.buildRoom = type; G.mode = 'build';
  document.getElementById('gameCanvas').style.cursor = 'crosshair';
  updateModeHud();
  closePanel();
  notify('Mode construction: ' + ROOMS[type].name + ' — cliquez-glissez sur la grille', 'info');
}

function setBuildServer(type) {
  G.buildSrv = type; G.mode = 'place_server';
  document.getElementById('gameCanvas').style.cursor = 'cell';
  closePanel();
  notify('Cliquez sur une Salle Serveur pour installer!', 'info');
}

// ── Helper: vérif tech débloquée ──────────────────────────────
function isUnlocked(requires_tech) {
  if (!requires_tech) return true;
  return !!(G.researched && G.researched[requires_tech]);
}

function lockedLabel(requires_tech) {
  if (!requires_tech) return '';
  const tech = TECHS[requires_tech];
  return `<span style="font-size:9px;color:#4a7fa5">🔒 Requiert: ${tech ? tech.name : requires_tech}</span>`;
}

// ── Render: Build ─────────────────────────────────────────────
function renderBuild(el) {
  let warns = '';
  if (!G.rooms.some(r => r.type === 'POWER'))   warns += '<div class="notif warning" style="position:relative;margin-bottom:6px;pointer-events:auto;animation:none">⚡ Construisez une Salle Électrique!</div>';
  if (!G.rooms.some(r => r.type === 'COOLING')) warns += '<div class="notif warning" style="position:relative;margin-bottom:6px;pointer-events:auto;animation:none">❄️ Une Salle de Refroidissement est recommandée</div>';
  if (!G.rooms.some(r => r.type === 'SERVER'))  warns += '<div class="notif info" style="position:relative;margin-bottom:6px;pointer-events:auto;animation:none">🖥️ Construisez une Salle Serveur pour installer des serveurs</div>';

  const available = [], locked = [];
  Object.values(ROOMS).forEach(rt => {
    if (isUnlocked(rt.requires_tech)) available.push(rt); else locked.push(rt);
  });

  const availCards = available.map(rt => {
    const active = G.mode === 'build' && G.buildRoom === rt.id;
    return `<div class="card ${active ? 'selected' : ''}" onclick="setBuildRoom('${rt.id}')">
      <div class="flex-row">
        <div class="card-title">${rt.icon} ${rt.name}</div>
        <div class="card-cost">dès ${fmt(rt.cost)}</div>
      </div>
      <div class="card-desc">${rt.desc}</div>
    </div>`;
  }).join('');

  const lockedCards = locked.length === 0 ? '' : `
    <div class="section-title" style="color:#2e4a63;margin-top:10px">🔒 Pièces verrouillées</div>
    ${locked.map(rt => `<div class="card" style="opacity:0.45;cursor:not-allowed">
      <div class="flex-row">
        <div class="card-title">${rt.icon} ${rt.name}</div>
        <div class="card-cost" style="color:#2e4a63">${fmt(rt.cost)}</div>
      </div>
      <div class="card-desc">${rt.desc}</div>
      ${lockedLabel(rt.requires_tech)}
    </div>`).join('')}`;

  el.innerHTML = `
    ${warns}
    <p class="help-text">${G.mode === 'build' ? '<b style="color:#2f80ed">Mode construction actif — cliquez-glissez sur la grille</b>' : 'Sélectionnez une salle puis cliquez-glissez sur la grille.'}</p>
    ${availCards}${lockedCards}`;
}

// ── Render: Servers ───────────────────────────────────────────
function renderServers(el) {
  const serverRooms = G.rooms.filter(r => r.type === 'SERVER');
  const warn = serverRooms.length === 0
    ? '<div class="notif info" style="position:relative;margin-bottom:8px;pointer-events:auto;animation:none">Construisez d\'abord une Salle Serveur!</div>' : '';

  const available = [], locked = [];
  Object.values(SRVTYPES).forEach(st => {
    if (isUnlocked(st.requires_tech)) available.push(st); else locked.push(st);
  });

  const buyCards = available.map(st => {
    const active = G.mode === 'place_server' && G.buildSrv === st.id;
    const can    = G.money >= st.cost;
    return `<div class="card ${active ? 'selected' : ''}" onclick="setBuildServer('${st.id}')">
      <div class="flex-row">
        <div class="card-title">🖥️ ${st.name}</div>
        <div class="card-cost ${can ? '' : 'bad'}">${fmt(st.cost)}</div>
      </div>
      <div style="margin:3px 0">
        <span class="tag blue">⚡${st.pwr}kW</span>
        <span class="tag green">💾${st.cap}UC</span>
        <span class="tag yellow">🔧${fmt(st.maint)}/j</span>
      </div>
    </div>`;
  }).join('');

  const lockedCards = locked.length === 0 ? '' : `
    <div class="section-title" style="color:#2e4a63;margin-top:10px">🔒 Serveurs verrouillés</div>
    ${locked.map(st => `<div class="card" style="opacity:0.45;cursor:not-allowed">
      <div class="flex-row">
        <div class="card-title">🖥️ ${st.name}</div>
        <div class="card-cost" style="color:#2e4a63">${fmt(st.cost)}</div>
      </div>
      <div style="margin:3px 0">
        <span class="tag blue">⚡${st.pwr}kW</span>
        <span class="tag green">💾${st.cap}UC</span>
        <span class="tag yellow">🔧${fmt(st.maint)}/j</span>
      </div>
      ${lockedLabel(st.requires_tech)}
    </div>`).join('')}`;

  const list = G.servers.length === 0 ? '<p class="help-text">Aucun serveur installé.</p>' :
    G.servers.map(sv => {
      const st   = SRVTYPES[sv.type];
      const room = G.rooms.find(r => r.id === sv.room_id);
      const hc   = sv.health > 60 ? 'pf-green' : sv.health > 30 ? 'pf-yellow' : 'pf-red';
      return `<div class="eitem">
        <div class="flex-row">
          <div class="ename">🖥️ ${st.name}</div>
          <span class="tag ${sv.active ? 'green' : 'red'}">${sv.active ? 'Actif' : 'Panne'}</span>
        </div>
        <div class="erole">${room ? ROOMS[room.type].name : '?'}</div>
        <div style="font-size:10px;color:#4a7fa5;margin-top:3px">Santé: ${Math.floor(sv.health)}%</div>
        <div class="progress-bar"><div class="progress-fill ${hc}" style="width:${sv.health}%"></div></div>
        <div style="display:flex;gap:4px;margin-top:5px">
          ${!sv.active && sv.health > 0 ? `<button class="btn primary" style="margin:0;font-size:10px;padding:3px 6px" onclick="doAction('repairServer',${sv.id})">🔧 Rép. (${fmt(Math.floor(st.cost*0.12))})</button>` : ''}
          <button class="btn danger" style="margin:0;font-size:10px;padding:3px 6px" onclick="doAction('sellServer',${sv.id})">💰 Vendre (${fmt(Math.floor(st.cost*0.5*sv.health/100))})</button>
        </div>
      </div>`;
    }).join('');

  el.innerHTML = `
    ${warn}
    <div class="section-title">Acheter & Installer</div>
    <p class="help-text">${G.mode === 'place_server' ? '<b style="color:#2f80ed">Cliquez maintenant sur une Salle Serveur!</b>' : 'Sélectionnez un type puis cliquez sur une Salle Serveur.'}</p>
    ${buyCards}${lockedCards}
    <div class="section-title" style="display:flex;align-items:center;justify-content:space-between">
      <span>Serveurs installés (${G.servers.length})</span>
      ${G.servers.length > 0 ? `<div style="display:flex;gap:4px">
        <button class="btn primary" style="margin:0;font-size:10px;padding:3px 7px" onclick="confirmRepairAll()">🔧 Tout réparer</button>
        <button class="btn danger"  style="margin:0;font-size:10px;padding:3px 7px" onclick="confirmSellAll()">💰 Tout vendre</button>
      </div>` : ''}
    </div>
    ${list}`;
}

// ── Render: Employees ─────────────────────────────────────────
function renderEmployees(el) {
  const offices    = G.rooms.filter(r => r.type === 'OFFICE').length;
  const maxEmp     = 3 + offices * 4;
  const techs      = G.employees.filter(e => e.type === 'TECHNICIAN').length;
  const maintained = techs * 6;
  let warn = '';
  if (G.servers.length > maintained && techs < Math.ceil(G.servers.length / 6))
    warn = `<div class="notif warning" style="position:relative;margin-bottom:7px;pointer-events:auto;animation:none">⚠️ ${G.servers.length - maintained} serveur(s) sans maintenance!</div>`;

  const available = [], locked = [];
  Object.values(EMPTYPES).forEach(et => {
    if (isUnlocked(et.requires_tech)) available.push(et); else locked.push(et);
  });

  const hireCards = available.map(et => `
    <div class="card" onclick="doAction('hireEmployee','${et.id}')">
      <div class="flex-row">
        <div class="card-title">${et.icon} ${et.name}</div>
        <div class="card-cost bad">${fmt(et.salary)}/j</div>
      </div>
      <div class="card-desc">${et.desc}</div>
      <button class="btn primary" style="margin-top:5px">+ Embaucher</button>
    </div>`).join('');

  const lockedCards = locked.length === 0 ? '' : `
    <div class="section-title" style="color:#2e4a63;margin-top:10px">🔒 Employés verrouillés</div>
    ${locked.map(et => `<div class="card" style="opacity:0.45;cursor:not-allowed">
      <div class="flex-row">
        <div class="card-title">${et.icon} ${et.name}</div>
        <div class="card-cost" style="color:#2e4a63">${fmt(et.salary)}/j</div>
      </div>
      <div class="card-desc">${et.desc}</div>
      ${lockedLabel(et.requires_tech)}
    </div>`).join('')}`;

  const list = G.employees.length === 0 ? '<p class="help-text">Aucun employé. Embauchez des Techniciens!</p>' :
    G.employees.map(emp => {
      const et = EMPTYPES[emp.type];
      const hc = emp.happiness > 60 ? 'pf-green' : emp.happiness > 30 ? 'pf-yellow' : 'pf-red';
      return `<div class="eitem">
        <div class="flex-row">
          <div><div class="ename">${et.icon} ${emp.name}</div><div class="erole">${et.name}</div></div>
          <div style="color:#e74c3c;font-size:11px">-${fmt(emp.salary)}/j</div>
        </div>
        <div style="font-size:10px;color:#4a7fa5;margin-top:3px">Bonheur: ${Math.floor(emp.happiness)}%</div>
        <div class="progress-bar"><div class="progress-fill ${hc}" style="width:${emp.happiness}%"></div></div>
        <button class="btn danger" style="margin-top:5px" onclick="doAction('fireEmployee',${emp.id})">Licencier</button>
      </div>`;
    }).join('');

  el.innerHTML = `
    ${warn}
    <p class="help-text">Employés: ${G.employees.length}/${maxEmp} | Bureaux: ${offices}</p>
    <div class="section-title">Embaucher</div>
    ${hireCards}${lockedCards}
    <div class="section-title">Équipe actuelle (${G.employees.length})</div>
    ${list}`;
}

// ── Render: Contracts (standalone) ───────────────────────────
function renderContracts(el) {
  const st      = G.stats || {};
  const usedCap = (st.used_cap || 0) + (st.client_used_cap || 0);
  const free    = (st.total_cap || 0) - usedCap;
  const pct     = st.total_cap > 0 ? usedCap / st.total_cap * 100 : 0;

  const activeList = G.contracts.length === 0 ? '<p class="help-text">Aucun contrat actif.</p>' :
    G.contracts.map(c => {
      const prog = c.left / c.dur * 100;
      return `<div class="eitem">
        <div class="flex-row"><b>${c.name}</b><span style="color:#2ecc71;font-size:11px">+${fmt(c.pay)}/j</span></div>
        <div style="font-size:10px;color:#4a7fa5">${c.cap} UC | ${c.left} jours restants</div>
        <div class="progress-bar"><div class="progress-fill pf-blue" style="width:${prog}%"></div></div>
        <div style="font-size:10px;color:#4a7fa5">Total estimé: ${fmt(c.pay * c.left)}</div>
        <button class="btn danger" style="margin-top:5px;font-size:10px" onclick="doAction('breakContract',${c.id})">Rompre (pénalité: ${fmt(c.penalty)})</button>
      </div>`;
    }).join('');

  const tierColor = { 1:'green', 2:'yellow', 3:'red', 4:'blue' };
  const availList = G.available.length === 0 ? '<p class="help-text">Aucun contrat disponible. Attendez quelques jours...</p>' :
    G.available.map(c => {
      const canAccept = free >= c.cap;
      return `<div class="eitem">
        <div class="flex-row"><b>${c.name}</b><span class="tag ${tierColor[c.tier] || 'blue'}">Tier ${c.tier}</span></div>
        <div style="font-size:11px;margin:4px 0">
          <span style="color:#2ecc71">+${fmt(c.pay)}/j</span> &nbsp;|&nbsp;
          <span style="color:#4a7fa5">Durée: ${c.dur}j &nbsp;|&nbsp; Requis: ${c.cap} UC</span>
        </div>
        <div style="font-size:10px;color:#f39c12">Total: ${fmt(c.pay * c.dur)}</div>
        <button class="btn primary" style="margin-top:6px" ${canAccept ? '' : 'disabled'} onclick="doAction('acceptContract',${c.id})">
          ${canAccept ? '✅ Accepter' : `❌ Insuffisant (${c.cap} UC requis, ${free} UC libre)`}
        </button>
      </div>`;
    }).join('');

  el.innerHTML = `
    <div class="section-title">Capacité</div>
    <div class="eitem" style="cursor:default">
      <div class="flex-row"><span style="color:#4a7fa5">Utilisée:</span><b>${st.used_cap || 0} / ${st.total_cap || 0} UC</b></div>
      <div class="progress-bar" style="margin-top:6px"><div class="progress-fill pf-blue" style="width:${pct}%"></div></div>
      <div style="font-size:10px;color:#4a7fa5;margin-top:3px">Libre: <b style="color:#2ecc71">${free} UC</b></div>
    </div>
    <div class="section-title">Contrats actifs (${G.contracts.length})</div>
    ${activeList}
    <div class="section-title">Contrats disponibles (${G.available.length})</div>
    ${availList}`;
}

function cancelClientConfirm(id) {
  const cl = (G.clients || []).find(c => c.id == id);
  if (!cl) return;
  const atRisk = cl.status === 'at_risk';
  const body = `Résilier l'abonnement de <b>${cl.name}${atRisk ? ' (client À RISQUE)' : ''}</b> ?`
    + `<br><br>Conséquences :<ul style="margin:6px 0 0 16px;font-size:12px">`
    + `<li>Perte de <b>+${fmt(cl.monthly_rev)}/mois</b> de revenus</li>`
    + `<li>Pénalité de <b>−5 réputation</b></li></ul>`;
  showModal("Résilier l'abonnement", body, () => doAction('cancelClient', id));
}

// ── Render: Clients & Abonnements ─────────────────────────────
function renderClients(el) {
  const st   = G.stats    || {};
  const rep  = G.reputation != null ? G.reputation : 50;
  const ri   = repInfo(rep);
  const tab  = G.clientTab || 'clients';

  const totalCap    = st.total_cap       || 0;
  const contractCap = st.used_cap        || 0;
  const clientCap   = st.client_used_cap || 0;
  const freeCap     = totalCap - contractCap - clientCap;
  const contractFree= totalCap - contractCap;

  const offers        = G.client_offers || [];
  const activeClients = (G.clients || []).filter(c => c.status === 'active' || c.status === 'at_risk');

  // ── Tab bar ──────────────────────────────────────────────────
  function ctab(id, icon, label, count) {
    const badge = count > 0 ? `<span class="ctab-badge">${count}</span>` : '';
    return `<button class="ctab ${tab===id?'active':''}" onclick="G.clientTab='${id}';renderPanel()">${icon} ${label}${badge}</button>`;
  }
  const tabBar = `<div class="ctab-bar">
    ${ctab('clients',   '🤝', 'Clients',    offers.length)}
    ${ctab('contracts', '📋', 'Contrats',   G.available.length)}
    ${ctab('rep',       '⭐', 'Réputation', 0)}
  </div>`;

  let html = '';

  // ── Tab: Clients & Offres ────────────────────────────────────
  if (tab === 'clients') {
    const usedPct = totalCap > 0 ? (contractCap + clientCap) / totalCap * 100 : 0;
    html += `<div class="cap-banner">
      <div class="flex-row" style="margin-bottom:5px">
        <span style="font-size:11px;color:#4a7fa5;font-weight:600">Capacité serveur</span>
        <span style="font-size:12px;font-weight:700;color:#1a2d42">${freeCap} UC libre <span style="font-weight:400;color:#4a7fa5">/ ${totalCap} UC</span></span>
      </div>
      <div class="progress-bar" style="height:6px">
        <div class="progress-fill pf-blue" style="width:${Math.min(100,usedPct)}%"></div>
      </div>
      <div style="font-size:9px;color:#4a7fa5;margin-top:4px">Contrats: ${contractCap} UC · Abonnés: ${clientCap} UC</div>
    </div>`;

    html += `<div class="section-title">🤝 NOUVELLES OFFRES (${offers.length})</div>`;
    if (offers.length === 0) {
      html += '<p class="help-text">Aucune offre disponible. Revenez dans quelques jours...</p>';
    } else {
      offers.forEach(o => {
        const tier   = CLIENT_TIERS[o.tier] || CLIENT_TIERS.SMALL;
        const canRep = rep >= o.min_rep;
        const canCap = freeCap >= o.required_cap;
        const canSign= canRep && canCap;
        html += `<div class="eitem">
          <div class="flex-row">
            <div style="display:flex;align-items:center;gap:6px">
              <span class="client-tier-badge" style="background:${tier.bg};border:1px solid ${tier.border};color:${tier.color}">${tier.icon} ${tier.label}</span>
              <b>${o.name}</b>
            </div>
            <span style="color:#2ecc71;font-weight:700;white-space:nowrap">+${fmt(o.monthly_rev)}/mois</span>
          </div>
          <div style="font-size:10px;color:#4a7fa5;margin:4px 0">
            ${o.required_cap} UC · Rép. min: ${o.min_rep}
            ${!canRep ? `<span style="color:#e74c3c"> · Actuelle: ${Math.round(rep)}</span>` : ''}
            ${canRep && !canCap ? `<span style="color:#e74c3c"> · Libre: ${freeCap} UC</span>` : ''}
          </div>
          <button class="btn${canSign?' primary':''}" style="width:100%;margin-top:4px" ${canSign?'':'disabled'}
            onclick="doAction('signClient',${o.id})">
            ${!canRep ? `❌ Rép. insuffisante (${Math.round(rep)}/${o.min_rep})` : !canCap ? `❌ Capacité insuffisante (${freeCap}/${o.required_cap} UC)` : '✅ Signer (+1.5 rép.)'}
          </button>
        </div>`;
      });
    }

    html += `<div class="section-title">👥 CLIENTS ABONNÉS (${activeClients.length})</div>`;
    if (activeClients.length === 0) {
      html += '<p class="help-text">Aucun client abonné. Signez des offres ci-dessus!</p>';
    } else {
      activeClients.forEach(cl => {
        const tier   = CLIENT_TIERS[cl.tier] || CLIENT_TIERS.SMALL;
        const sat    = Math.max(0, Math.min(100, parseFloat(cl.satisfaction) || 50));
        const satCls = sat > 60 ? 'pf-green' : sat > 30 ? 'pf-yellow' : 'pf-red';
        const atRisk = cl.status === 'at_risk';
        html += `<div class="eitem${atRisk?' eitem-risk':''}">
          <div class="flex-row">
            <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap">
              <span class="client-tier-badge" style="background:${tier.bg};border:1px solid ${tier.border};color:${tier.color}">${tier.icon} ${tier.label}</span>
              <b>${cl.name}</b>
              ${atRisk ? '<span style="color:#e74c3c;font-size:9px;font-weight:700;letter-spacing:1px">⚠ À RISQUE</span>' : ''}
            </div>
            <span style="color:#2ecc71;font-weight:700;white-space:nowrap">+${fmt(cl.monthly_rev)}/mois</span>
          </div>
          <div style="font-size:10px;color:#4a7fa5;margin:3px 0">${cl.required_cap} UC · j.${cl.joined_day} · Sat: ${Math.floor(sat)}%</div>
          <div class="progress-bar"><div class="progress-fill ${satCls}" style="width:${sat}%"></div></div>
          <button class="btn danger" style="margin-top:5px;font-size:10px;padding:3px 8px"
            onclick="cancelClientConfirm(${cl.id})">✕ Résilier l'abonnement</button>
        </div>`;
      });
    }

  // ── Tab: Contrats ────────────────────────────────────────────
  } else if (tab === 'contracts') {
    const usedPct = totalCap > 0 ? (contractCap + clientCap) / totalCap * 100 : 0;
    html += `<div class="cap-banner">
      <div class="flex-row" style="margin-bottom:5px">
        <span style="font-size:11px;color:#4a7fa5;font-weight:600">Capacité serveur</span>
        <span style="font-size:12px;font-weight:700;color:#1a2d42">${contractFree} UC libre <span style="font-weight:400;color:#4a7fa5">/ ${totalCap} UC</span></span>
      </div>
      <div class="progress-bar" style="height:6px">
        <div class="progress-fill pf-blue" style="width:${Math.min(100,usedPct)}%"></div>
      </div>
      <div style="font-size:9px;color:#4a7fa5;margin-top:4px">Contrats: ${contractCap} UC · Abonnés: ${clientCap} UC · Libre: <b style="color:#2ecc71">${contractFree} UC</b></div>
    </div>`;

    const tierColor = { 1:'green', 2:'yellow', 3:'red', 4:'blue' };

    html += `<div class="section-title">📋 CONTRATS DISPONIBLES (${G.available.length})</div>`;
    if (G.available.length === 0) {
      html += '<p class="help-text">Aucun contrat disponible. Attendez quelques jours...</p>';
    } else {
      G.available.forEach(c => {
        const canAccept = contractFree >= c.cap;
        html += `<div class="eitem">
          <div class="flex-row">
            <b>${c.name}</b>
            <span class="tag ${tierColor[c.tier]||'blue'}">Tier ${c.tier}</span>
          </div>
          <div style="font-size:11px;margin:5px 0;display:flex;gap:12px;flex-wrap:wrap">
            <span style="color:#2ecc71;font-weight:700">+${fmt(c.pay)}/j</span>
            <span style="color:#4a7fa5">Durée: ${c.dur}j</span>
            <span style="color:#4a7fa5">Requis: ${c.cap} UC</span>
            <span style="color:#1a2d42;font-weight:700">Total: ${fmt(c.pay*c.dur)}</span>
          </div>
          <button class="btn${canAccept?' primary':''}" style="width:100%;margin-top:4px" ${canAccept?'':'disabled'}
            onclick="doAction('acceptContract',${c.id})">
            ${canAccept ? '✅ Accepter' : `❌ Insuffisant (${contractFree}/${c.cap} UC)`}
          </button>
        </div>`;
      });
    }

    html += `<div class="section-title" style="margin-top:20px">📋 CONTRATS ACTIFS (${G.contracts.length})</div>`;
    if (G.contracts.length === 0) {
      html += '<p class="help-text">Aucun contrat actif.</p>';
    } else {
      G.contracts.forEach(c => {
        const prog = c.left / c.dur * 100;
        html += `<div class="eitem">
          <div class="flex-row">
            <b>${c.name}</b>
            <span style="color:#2ecc71;font-weight:700">+${fmt(c.pay)}/j</span>
          </div>
          <div style="font-size:10px;color:#4a7fa5;margin:3px 0">${c.cap} UC · ${c.left}j restants</div>
          <div class="progress-bar"><div class="progress-fill pf-blue" style="width:${prog}%"></div></div>
          <button class="btn danger" style="margin-top:5px;font-size:10px"
            onclick="doAction('breakContract',${c.id})">Rompre (pénalité: ${fmt(c.penalty)})</button>
        </div>`;
      });
    }

  // ── Tab: Réputation ──────────────────────────────────────────
  } else {
    const tiers = [
      { rep: 75, label: 'Hyperscale',   icon: '🌐', color: '#9b59b6' },
      { rep: 55, label: 'Grand Compte', icon: '🏛️', color: '#e67e22' },
      { rep: 30, label: 'Moyenne Ent.', icon: '🏢', color: '#f39c12' },
      { rep:  0, label: 'Petite Ent.',  icon: '🏪', color: '#2ecc71' },
    ];
    html += `<div class="rep-card" style="margin-bottom:16px">
      <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:16px">
        <div>
          <div class="rep-score" style="color:${ri.color}">${Math.round(rep)}<span>/100</span></div>
          <div class="rep-label" style="color:${ri.color}">${ri.label}</div>
        </div>
        <div style="display:flex;flex-direction:column;gap:4px;min-width:170px">
          ${tiers.map(t => {
            const met = rep >= t.rep;
            return `<div style="display:flex;align-items:center;gap:6px;padding:5px 8px;border-radius:7px;background:${met?'rgba(46,204,113,0.08)':'rgba(180,210,240,0.12)'}">
              <span>${t.icon}</span>
              <span style="font-size:10px;font-weight:600;color:${t.color};flex:1">${t.label}</span>
              <span style="font-size:9px;color:#4a7fa5">${t.rep > 0 ? t.rep + '+' : 'Tous'}</span>
              <span style="font-size:13px;color:${met?'#2ecc71':'#ccc'}">${met ? '✓' : '✗'}</span>
            </div>`;
          }).join('')}
        </div>
      </div>
      <div class="rep-gauge-track" style="margin-top:12px">
        <div class="rep-gauge-fill" style="width:${rep}%;background:${ri.color}"></div>
      </div>
      <div style="font-size:9px;color:#4a7fa5;margin-top:6px">+0.15/j passif · +0.35/client satisfait · −1.5/panne serveur · −6/churn</div>
    </div>`;

    const prCampaigns = [
      { size:'small',  label:'📰 Communiqué',        cost:8000,  rep:10 },
      { size:'medium', label:'📣 Campagne Médias',    cost:22000, rep:25 },
      { size:'large',  label:'📺 Campagne Nationale', cost:50000, rep:50 },
    ];
    html += `<div class="section-title">📣 RELATIONS PUBLIQUES</div>
      <p style="font-size:10px;color:#4a7fa5;margin:0 0 10px">Dépensez pour booster votre réputation immédiatement.</p>
      <div style="display:flex;flex-direction:column;gap:6px">
        ${prCampaigns.map(p => {
          const canAfford = G.money >= p.cost;
          return `<button class="btn${canAfford?' primary':''} pr-btn" ${canAfford?'':'disabled'}
            onclick="confirmPrCampaign('${p.size}')">
            <span class="pr-btn-label">${p.label}</span>
            <span class="pr-btn-cost">
              <span style="color:#c0392b">-${fmt(p.cost)}</span>
              <span style="color:#2ecc71">+${p.rep} rép.</span>
            </span>
          </button>`;
        }).join('')}
      </div>`;
  }

  el.innerHTML = tabBar + `<div class="ctab-content">${html}</div>`;
}

// ── Render: Finance ───────────────────────────────────────────
function renderFinance(el) {
  const st         = G.stats || {};
  const sal        = G.employees.reduce((s, e) => s + e.salary, 0);
  const maint      = G.servers.reduce((s, sv) => s + SRVTYPES[sv.type].maint, 0);
  const intrt      = G.loans.reduce((s, l) => s + l.daily_interest, 0);
  const contractRev= st.contract_daily_rev || 0;
  const clientRev  = st.client_daily_rev   || 0;
  const inc        = st.daily_income || (contractRev + clientRev);
  const net        = inc - sal - maint - intrt;
  const debt       = G.loans.reduce((s, l) => s + l.remaining, 0);

  const loanList = G.loans.length === 0 ? '<p class="help-text">Aucun prêt en cours.</p>' :
    G.loans.map(l => {
      const pct = Math.max(0, 100 - (l.remaining / l.amount * 100));
      return `<div class="eitem">
        <div class="flex-row">
          <span style="color:#4a7fa5">Prêt: ${fmt(l.amount)}</span>
          <span style="color:#e74c3c">Reste: ${fmtk(Math.floor(l.remaining))}</span>
        </div>
        <div class="progress-bar"><div class="progress-fill pf-red" style="width:${100-pct}%"></div></div>
        <div style="font-size:10px;color:#4a7fa5">Intérêts: ${fmtk(Math.floor(l.daily_interest))}/j</div>
        <div style="display:flex;gap:4px;margin-top:5px">
          <button class="btn" style="margin:0;font-size:10px" onclick="doAction('repayLoan',${l.id},1000)">Payer 1k$</button>
          <button class="btn primary" style="margin:0;font-size:10px" onclick="doAction('repayLoan',${l.id},${Math.floor(Math.min(G.money,l.remaining))})">Tout rembourser</button>
        </div>
      </div>`;
    }).join('');

  el.innerHTML = `
    <div class="section-title">Bilan journalier</div>
    <div class="eitem" style="cursor:default">
      <div class="flex-row" style="margin-bottom:8px">
        <span style="color:#4a7fa5">Solde:</span>
        <b style="font-size:16px;font-family:'Oxanium',sans-serif;color:${G.money>=0?'#2ecc71':'#e74c3c'}">${fmtk(G.money)}</b>
      </div>
      <div class="flex-row"><span style="color:#4a7fa5">Revenus contrats:</span><span style="color:#2ecc71">+${fmtk(contractRev)}/j</span></div>
      <div class="flex-row"><span style="color:#4a7fa5">Revenus clients:</span><span style="color:#2ecc71">+${fmtk(Math.floor(clientRev/30))}/j (${fmt(clientRev)}/mois)</span></div>
      <div class="flex-row"><span style="color:#4a7fa5">Salaires:</span><span style="color:#e74c3c">-${fmtk(sal)}/j</span></div>
      <div class="flex-row"><span style="color:#4a7fa5">Maintenance:</span><span style="color:#e74c3c">-${fmtk(Math.floor(maint))}/j</span></div>
      <div class="flex-row"><span style="color:#4a7fa5">Intérêts:</span><span style="color:#e74c3c">-${fmtk(Math.floor(intrt))}/j</span></div>
      <hr style="border-color:rgba(180,210,240,0.4);margin:8px 0">
      <div class="flex-row">
        <b style="font-family:'Oxanium',sans-serif;color:#1a2d42">Net journalier:</b>
        <b style="font-family:'Oxanium',sans-serif;color:${net>=0?'#2ecc71':'#e74c3c'}">${net>=0?'+':''}${fmtk(net)}/j</b>
      </div>
    </div>
    <div class="section-title">Statistiques</div>
    <div class="eitem" style="cursor:default">
      <div class="flex-row"><span style="color:#4a7fa5">Revenus totaux:</span><span style="color:#2ecc71">${fmtk(G.total_rev||0)}</span></div>
      <div class="flex-row"><span style="color:#4a7fa5">Dépenses totales:</span><span style="color:#e74c3c">${fmtk(G.total_exp||0)}</span></div>
      <div class="flex-row"><span style="color:#4a7fa5">Dette totale:</span><span style="color:${debt>0?'#e74c3c':'#2ecc71'}">${fmtk(Math.floor(debt))}</span></div>
      <div class="flex-row"><span style="color:#4a7fa5">Jours d'activité:</span><span style="font-family:'Oxanium',sans-serif;color:#2f80ed">${G.day}</span></div>
    </div>
    <div class="section-title">Banque — Prêts (5%/mois)</div>
    <div class="eitem" style="cursor:default">
      <div style="font-size:12px;color:#4a7fa5;margin-bottom:5px">Montant du prêt:</div>
      <input type="number" id="loan-input" value="10000" min="5000" max="500000" step="5000">
      <button class="btn primary" onclick="doAction('takeLoan', parseInt(document.getElementById('loan-input').value))">Demander le prêt</button>
    </div>
    <div class="section-title">Prêts en cours (${G.loans.length})</div>
    ${loanList}`;
}

// ── Render: Research — Arbre de compétences ──────────────────
let _selectedTech = null;

function renderResearch(el) {
  const rpp        = G.rp_per_day || 0;
  const totalTechs = Object.keys(TECHS).length;
  const doneTechs  = Object.keys(G.researched || {}).length;
  const ar         = G.active_research;
  const researched = G.researched || {};

  // ── En-tête ───────────────────────────────────────────────────
  let header = `<div class="rp-header">
    <div class="rph-left">
      <div class="rph-rp">${Math.floor(G.rp || 0)} <span>RP</span></div>
      <div class="rph-rate">+${rpp} RP/j &nbsp;·&nbsp; ${doneTechs}/${totalTechs} recherches</div>
      ${!G.rooms.some(r => r.type==='BIOLAB') && !G.employees.some(e => e.type==='RESEARCHER'||e.type==='DATASCI')
        ? `<div style="font-size:9px;color:#f39c12;margin-top:5px">💡 Embauchez un Chercheur ou construisez un Centre de Recherche pour +RP/jour</div>` : ''}
    </div>`;
  if (ar) {
    header += `<div class="rph-active">
      <div class="rpha-title">${ar.icon} ${ar.name}</div>
      <div class="rpha-bar"><div class="rpha-fill" style="width:${ar.pct}%"></div></div>
      <div class="rpha-meta">${ar.pct}% · ~${ar.eta_days}j · +${rpp} RP/j</div>
      <button class="btn danger" style="margin-top:6px;font-size:9px;padding:3px 8px;width:auto" onclick="doAction('cancelResearch')">✕ Annuler</button>
    </div>`;
  } else {
    header += `<div class="rph-none">Cliquez sur un nœud pour lancer une recherche</div>`;
  }
  header += `</div>`;

  // ── Skill tree — colonnes par branche ─────────────────────────
  const R_ring = 32, Circ = +(2 * Math.PI * R_ring).toFixed(2);

  // En-têtes des branches
  let branchHeads = `<div class="st-row-heads">`;
  Object.keys(TECH_BRANCHES).forEach(branchId => {
    const branch = TECH_BRANCHES[branchId];
    const techs  = Object.values(TECHS).filter(t => t.branch === branchId);
    const done   = techs.filter(t => researched[t.id]).length;
    branchHeads += `<div class="st-col-head" style="--bc:${branch.color}">
      <span class="st-head-icon">${branch.icon}</span>
      <span class="st-head-name">${branch.name}</span>
      <span class="st-head-prog">${done}/${techs.length}</span>
    </div>`;
  });
  branchHeads += `</div>`;

  // Colonnes de nœuds
  let cols = `<div class="st-cols">`;
  Object.keys(TECH_BRANCHES).forEach(branchId => {
    const branch = TECH_BRANCHES[branchId];
    const techs  = Object.values(TECHS).filter(t => t.branch === branchId).sort((a,b) => a.tier - b.tier);
    cols += `<div class="st-col">`;

    techs.forEach((tech, idx) => {
      if (idx > 0) {
        const prev    = techs[idx - 1];
        const prevDone = !!researched[prev.id];
        const prevAct  = !!(ar && ar.tech_id === prev.id);
        cols += `<div class="st-conn${prevDone ? ' stc-done' : prevAct ? ' stc-active' : ''}"></div>`;
      }

      const isDone     = !!researched[tech.id];
      const prereqsMet = !tech.requires || tech.requires.every(r => researched[r]);
      const isActive   = !!(ar && ar.tech_id === tech.id);
      const isSel      = _selectedTech === tech.id;
      const state      = isDone ? 'stn-done' : isActive ? 'stn-active' : prereqsMet ? 'stn-avail' : 'stn-locked';

      // Anneau de progression SVG pour la recherche active
      let ring = '';
      if (isActive) {
        const pct     = ar.pct || 0;
        const dashLen = (Circ * pct / 100).toFixed(1);
        ring = `<svg class="stn-ring" viewBox="0 0 74 74" xmlns="http://www.w3.org/2000/svg">
          <circle cx="37" cy="37" r="${R_ring}" fill="none" stroke="rgba(124,58,237,0.15)" stroke-width="4"/>
          <circle cx="37" cy="37" r="${R_ring}" fill="none" stroke="#9b59b6" stroke-width="4"
            stroke-dasharray="${dashLen} ${Circ}" stroke-linecap="round" transform="rotate(-90 37 37)"/>
        </svg>`;
      }

      let badge = '';
      if (isDone)           badge = `<div class="stn-badge" style="color:#1e8449">✓</div>`;
      else if (isActive)    badge = `<div class="stn-badge" style="color:#7c3aed">${ar.pct}%</div>`;
      else if (!prereqsMet) badge = `<div class="stn-badge" style="color:#a0b8cc">🔒</div>`;

      const lblCls = isDone ? ' stn-label-done' : isActive ? ' stn-label-act' : !prereqsMet ? ' stn-label-lock' : '';

      cols += `<div class="st-cell">
        <div class="st-node ${state}${isSel ? ' stn-sel' : ''}" data-tech="${tech.id}"
          style="--bc:${branch.color}" onclick="selectTech('${tech.id}')">
          ${ring}${badge}
          <div class="stn-icon">${tech.icon}</div>
          ${!isDone && !isActive ? `<div class="stn-cost">${tech.cost} RP</div>` : ''}
        </div>
        <div class="stn-label${lblCls}">${tech.name}</div>
      </div>`;
    });

    cols += `</div>`;
  });
  cols += `</div>`;

  // ── Colonne droite : détail ────────────────────────────────────
  const detailDefault = `<div class="detail-placeholder">
    <div class="dp-icon">🔬</div>
    <div class="dp-text">Sélectionnez<br>une technologie</div>
  </div>`;

  el.innerHTML = `${header}
    <div class="research-layout">
      <div class="research-tree-col">
        <div class="st-grid">${branchHeads}${cols}</div>
      </div>
      <div class="research-detail-col" id="tech-detail-zone">${detailDefault}</div>
    </div>`;

  if (_selectedTech && TECHS[_selectedTech]) renderTechDetail(_selectedTech);
}

// ── Sélection d'un nœud ───────────────────────────────────────
function selectTech(techId) {
  _selectedTech = techId;
  document.querySelectorAll('.tree-node').forEach(n => n.classList.remove('tn-selected'));
  document.querySelectorAll(`[data-tech="${techId}"]`).forEach(n => n.classList.add('tn-selected'));
  renderTechDetail(techId);
}

// ── Détail d'une technologie (colonne droite) ─────────────────
function renderTechDetail(techId) {
  const zone = document.getElementById('tech-detail-zone');
  if (!zone) return;
  zone.innerHTML = '';
  const tech = TECHS[techId];
  if (!tech) return;

  const rpp        = G.rp_per_day || 0;
  const ar         = G.active_research;
  const isDone     = !!(G.researched && G.researched[techId]);
  const prereqsMet = !tech.requires || tech.requires.every(r => G.researched && G.researched[r]);
  const isActive   = !!(ar && ar.tech_id === techId);
  const canStart   = !isDone && prereqsMet && !ar;
  const eta        = rpp > 0 ? Math.ceil(tech.cost / rpp) : 9999;
  const branch     = TECH_BRANCHES[tech.branch];
  const moneyCost  = tech.money_cost || 0;
  const canAfford  = (G.money || 0) >= moneyCost;

  const unlockBadges = tech.unlocks?.length
    ? `<div class="tdp-row">${tech.unlocks.map(u => {
        const [kind, id] = u.split(':');
        const name = kind==='room' ? (ROOMS[id]?.name||id) : kind==='server' ? (SRVTYPES[id]?.name||id) : (EMPTYPES[id]?.name||id);
        const icon = kind==='room' ? '🏗️' : kind==='server' ? '🖥️' : '👤';
        return `<span class="tdp-unlock-badge">${icon} ${name}</span>`;
      }).join('')}</div>` : '';

  const prereqNames = tech.requires
    ? tech.requires.map(r => TECHS[r]?.name || r).join(' + ')
    : 'Aucun';

  let actions = '';
  if (isDone) {
    actions = `<span style="color:#2ecc71;font-weight:700;font-size:12px;font-family:'Oxanium',sans-serif">✓ Technologie maîtrisée</span>`;
  } else if (isActive) {
    actions = `
      <div style="flex:1;min-width:0">
        <div style="font-size:10px;color:#a78bfa;margin-bottom:5px">⏳ En cours — ${Math.floor(ar.rp_invested)}/${ar.rp_required} RP</div>
        <div class="rpha-bar"><div class="rpha-fill" style="width:${ar.pct}%"></div></div>
        <div style="font-size:9px;color:#4a7fa5;margin-top:3px">${ar.pct}% · ~${ar.eta_days} jours restants</div>
      </div>
      <button class="btn danger" onclick="doAction('cancelResearch')" style="font-size:10px;flex-shrink:0">✕ Annuler</button>`;
  } else if (canStart) {
    const moneyLabel = moneyCost > 0 ? ` &nbsp;·&nbsp; $${moneyCost.toLocaleString('fr-FR')}` : '';
    const disabledAttr = canAfford ? '' : 'disabled title="Fonds insuffisants"';
    actions = `<button class="btn primary" onclick="doAction('startResearch','${techId}')" style="flex:1" ${disabledAttr}>
      🔬 Lancer — ${tech.cost} RP${moneyLabel} &nbsp;·&nbsp; ~${eta} jours
    </button>${!canAfford ? `<div style="font-size:9px;color:#e74c3c;margin-top:4px">⚠️ Fonds insuffisants (manque $${(moneyCost-(G.money||0)).toLocaleString('fr-FR')})</div>` : ''}`;
  } else if (!prereqsMet) {
    actions = `<span style="color:#2e4a63;font-size:10px">🔒 Prérequis: <b style="color:#4a7fa5">${prereqNames}</b></span>`;
  } else if (ar) {
    actions = `<span style="color:#2e4a63;font-size:10px">⏳ Terminez d'abord: <b style="color:#a78bfa">${ar.name}</b></span>`;
  }

  zone.innerHTML = `<div class="tech-detail-panel">
    <div style="text-align:center;padding:8px 0 12px;border-bottom:1px solid rgba(180,210,240,0.4);margin-bottom:12px">
      <div style="font-size:36px;line-height:1;margin-bottom:6px">${tech.icon}</div>
      <div class="tdp-title">${tech.name}</div>
      <div class="tdp-branch" style="color:${branch.color}">${branch.icon} ${branch.name} · Niveau ${tech.tier}</div>
    </div>
    <div class="tdp-desc">${tech.desc}</div>
    <div class="tdp-effect">${tech.effect}</div>
    ${unlockBadges}
    <div class="tdp-meta" style="margin-top:8px">
      <div>Prérequis: <b style="color:#4a7fa5">${prereqNames}</b></div>
      ${!isDone ? `<div>Coût RP: <b style="color:#a78bfa">${tech.cost} RP</b></div>${moneyCost>0?`<div>Coût $: <b style="color:${canAfford?'#f39c12':'#e74c3c'}">$${moneyCost.toLocaleString('fr-FR')}</b></div>`:''}  <div>ETA: <b style="color:#4a7fa5">~${eta} jours</b></div>` : ''}
    </div>
    <div class="tdp-actions" style="margin-top:14px;flex-direction:column">${actions}</div>
  </div>`;
}

// ── Rendu Concurrents et Attaques ─────────────────────────────
function renderCompetitors(el) {
  const activeComps    = (G.competitors || []).filter(c => c.status === 'active');
  const defeatedComps  = (G.competitors || []).filter(c => c.status === 'defeated');
  const playerMoney    = G.money || 0;

  const levelColor = { WEAK: '#2ecc71', NORMAL: '#f39c12', STRONG: '#e67e22', GENIUS: '#cc0000' };
  const levelLabel = { WEAK: 'Faible',  NORMAL: 'Normal',  STRONG: 'Fort',    GENIUS: 'Génie'  };
  const levelIcon  = { WEAK: '🟢',      NORMAL: '🟡',       STRONG: '🟠',      GENIUS: '🔴'     };

  let html = `<div style="padding:14px">`;

  // ── Concurrents actifs ────────────────────────────────────
  html += `<h3 style="margin-bottom:12px;color:#1a2d42;font-size:15px;font-weight:700">⚔️ Concurrents actifs</h3>`;

  if (activeComps.length === 0) {
    html += `<div style="padding:18px;text-align:center;color:#2ecc71;background:rgba(46,204,113,0.08);border:1px solid rgba(46,204,113,0.25);border-radius:10px;margin-bottom:16px;font-size:13px">
      🏆 Vous dominez le marché — aucun concurrent actif!
    </div>`;
  } else {
    activeComps.forEach(comp => {
      const canAfford = playerMoney >= comp.valuation;
      const repBonus  = { WEAK: 3, NORMAL: 6, STRONG: 10, GENIUS: 15 }[comp.level] ?? 5;
      const offerHint = Math.max(1, Math.min(3, Math.ceil(comp.client_count * 0.25)));

      html += `
      <div class="card" style="margin-bottom:12px;border-left:4px solid ${levelColor[comp.level]}">
        <!-- En-tête -->
        <div style="display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:10px">
          <div>
            <div style="font-weight:700;color:#1a2d42;font-size:13px">${comp.name}</div>
            <div style="font-size:11px;margin-top:2px">
              ${levelIcon[comp.level]}
              <span style="color:${levelColor[comp.level]};font-weight:700">${levelLabel[comp.level]}</span>
              &nbsp;·&nbsp; Pouvoir: <b>${Math.round(comp.power)}%</b>
              &nbsp;·&nbsp; Tech: <b>Niv.${comp.technology_level}</b>
            </div>
          </div>
          <div style="text-align:right">
            <div style="font-size:18px;margin-bottom:2px">⚔️</div>
            <div style="font-size:10px;color:#7a9bb8">Rép. ${Math.round(comp.reputation)}/100</div>
          </div>
        </div>

        <!-- Métriques clés -->
        <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:6px;margin-bottom:10px">
          <div style="background:rgba(46,204,113,0.08);border:1px solid rgba(46,204,113,0.2);border-radius:6px;padding:6px;text-align:center">
            <div style="font-size:16px">👥</div>
            <div style="font-size:13px;font-weight:700;color:#2ecc71">${comp.client_count}</div>
            <div style="font-size:9px;color:#7a9bb8">clients</div>
          </div>
          <div style="background:rgba(241,196,15,0.08);border:1px solid rgba(241,196,15,0.2);border-radius:6px;padding:6px;text-align:center">
            <div style="font-size:16px">💰</div>
            <div style="font-size:13px;font-weight:700;color:#f1c40f">${fmtk(comp.money)}</div>
            <div style="font-size:9px;color:#7a9bb8">trésorerie</div>
          </div>
          <div style="background:rgba(52,152,219,0.08);border:1px solid rgba(52,152,219,0.2);border-radius:6px;padding:6px;text-align:center">
            <div style="font-size:16px">📈</div>
            <div style="font-size:13px;font-weight:700;color:#3498db">${fmtk(comp.valuation)}</div>
            <div style="font-size:9px;color:#7a9bb8">valorisation</div>
          </div>
        </div>

        <!-- Bouton acquisition -->
        <button
          class="btn ${canAfford ? 'primary' : ''}"
          style="width:100%;font-size:11px;padding:7px 10px;${canAfford ? '' : 'opacity:0.55;cursor:not-allowed'}"
          ${canAfford ? '' : 'disabled'}
          onclick="confirmAcquire(${comp.id}, '${comp.name.replace(/'/g, "\\'")}', ${comp.valuation}, ${repBonus}, ${offerHint})">
          ${canAfford ? `🤝 Racheter — ${fmt(comp.valuation)}` : `🔒 Fonds insuffisants (${fmt(comp.valuation)} requis)`}
        </button>
      </div>`;
    });
  }

  // ── Concurrents rachetés ──────────────────────────────────
  if (defeatedComps.length > 0) {
    html += `<h3 style="margin:20px 0 10px;color:#1a2d42;font-size:14px;font-weight:700">🏆 Rachetés / Éliminés</h3>`;
    defeatedComps.forEach(comp => {
      html += `
      <div style="display:flex;align-items:center;gap:8px;padding:8px 10px;background:rgba(46,204,113,0.06);border:1px solid rgba(46,204,113,0.2);border-radius:8px;margin-bottom:6px">
        <span style="font-size:16px">✅</span>
        <div style="flex:1">
          <div style="font-size:12px;font-weight:700;color:#2ecc71">${comp.name}</div>
          <div style="font-size:10px;color:#7a9bb8">${levelLabel[comp.level]} · ${comp.client_count} clients absorbés</div>
        </div>
        <div style="font-size:10px;color:#4a7fa5">Racheté</div>
      </div>`;
    });
  }

  // ── Attaques en cours / historique ───────────────────────
  html += `<h3 style="margin:20px 0 10px;color:#1a2d42;font-size:14px;font-weight:700">🚨 Attaques en cours</h3>`;

  const pendingAtks = (G.pending_attacks || []).filter(atk => atk.status === 'pending');
  const resolvedAtks = (G.pending_attacks || []).filter(atk => atk.status !== 'pending');

  if (pendingAtks.length === 0) {
    html += `<p style="font-size:12px;color:#7a9bb8;padding:8px 0">Aucune attaque en attente.</p>`;
  } else {
    const typeIcon = { HACK:'🔓', STEAL_CONTRACT:'📋', INNOVATION:'🧬', SABOTAGE:'⚙️', REPUTATION_SMEAR:'📢' };
    const typeName = { HACK:'Piratage', STEAL_CONTRACT:'Vol de contrat', INNOVATION:'Innovation', SABOTAGE:'Sabotage', REPUTATION_SMEAR:'Diffamation' };
    pendingAtks.forEach(atk => {
      html += `
      <div class="card" style="margin-bottom:10px;border-left:4px solid #cc0000;background:rgba(255,77,77,0.05)">
        <div style="font-weight:700;color:#cc0000;margin-bottom:4px">${typeIcon[atk.attack_type] ?? '⚠️'} ${typeName[atk.attack_type] ?? atk.attack_type}</div>
        <div style="font-size:11px;color:#7a9bb8;margin-bottom:8px">Par <b>${atk.competitor_name}</b> · Jour ${atk.day_triggered} · Impact: ${fmtk(atk.cost_to_player)}</div>
        <div style="display:flex;gap:8px">
          <button onclick="defendAttackPay(${atk.id})" style="flex:1;padding:7px;background:#f39c12;color:#fff;border:none;border-radius:6px;cursor:pointer;font-weight:700;font-size:11px">
            💰 Payer ${fmtk(atk.cost_to_player)}
          </button>
          <button onclick="defenseMiniGame(${atk.id},'${atk.attack_type}')" style="flex:1;padding:7px;background:#2f80ed;color:#fff;border:none;border-radius:6px;cursor:pointer;font-weight:700;font-size:11px">
            🎮 Mini-jeu
          </button>
        </div>
      </div>`;
    });
  }

  if (resolvedAtks.length > 0) {
    html += `<details style="margin-top:8px"><summary style="font-size:12px;color:#7a9bb8;cursor:pointer">Historique (${resolvedAtks.length} attaque(s) résolues)</summary>`;
    const typeIcon = { HACK:'🔓', STEAL_CONTRACT:'📋', INNOVATION:'🧬', SABOTAGE:'⚙️', REPUTATION_SMEAR:'📢' };
    const typeName = { HACK:'Piratage', STEAL_CONTRACT:'Vol de contrat', INNOVATION:'Innovation', SABOTAGE:'Sabotage', REPUTATION_SMEAR:'Diffamation' };
    const statusLabel = { defended:'✅ Défendue', active:'❌ Subie', failed:'⚠️ Échouée' };
    resolvedAtks.forEach(atk => {
      html += `
      <div style="padding:7px 8px;border-left:3px solid #333;margin:4px 0;font-size:11px;color:#4a7fa5">
        ${typeIcon[atk.attack_type] ?? '⚠️'} <b>${typeName[atk.attack_type] ?? atk.attack_type}</b>
        par ${atk.competitor_name} · ${statusLabel[atk.status] ?? atk.status}
      </div>`;
    });
    html += `</details>`;
  }

  html += `</div>`;
  el.innerHTML = html;
}

// ── Confirmation rachat d'un concurrent ──────────────────────
function confirmAcquire(competitorId, name, valuation, repBonus, offerHint) {
  const body =
    '<b>Acquérir ce concurrent</b> pour absorber sa part de marché.<br><br>' +
    '<ul style="margin:8px 0 0 16px;font-size:12px">' +
      '<li>Coût : <b>' + fmt(valuation) + '</b></li>' +
      '<li>Réputation : <b>+' + repBonus + '</b></li>' +
      '<li><b>' + offerHint + '</b> offre(s) client récupérée(s) <span style="color:#2ecc71">(+10% revenus)</span></li>' +
      '<li style="color:#e74c3c">Concurrent définitivement éliminé du marché</li>' +
    '</ul>';
  showModal('Racheter ' + name, body, () => doAction('acquireCompetitor', competitorId));
}

// ══════════════════════════════════════════════════════════════
// ── MINI-JEUX DE DÉFENSE ──────────────────────────────────────
// ══════════════════════════════════════════════════════════════

let _mgCleanup = null; // fonction de nettoyage du mini-jeu actif

function _mgStop() {
  if (_mgCleanup) { _mgCleanup(); _mgCleanup = null; }
}

// Dispatch selon le type d'attaque
function defenseMiniGame(attackId, attackType) {
  _mgStop();
  switch (attackType) {
    case 'HACK':             _mgHack(attackId);        break;
    case 'STEAL_CONTRACT':   _mgIntercept(attackId);   break;
    case 'SABOTAGE':         _mgVirusHunt(attackId);   break;
    case 'REPUTATION_SMEAR': _mgTweetBlaster(attackId);break;
    default:                 _mgHack(attackId);        break;
  }
}

// ── Soumission commune ────────────────────────────────────────
async function _mgSubmit(attackId, score) {
  _mgStop();
  // Supprimer l'attaque immédiatement de l'UI
  G.pending_attacks = (G.pending_attacks || []).filter(a => +a.id !== +attackId);
  renderPanel();

  const resp = await API.call('competitor', {
    action: 'defend_game', attack_id: attackId,
    score: Math.max(0, Math.min(100, Math.round(score)))
  });
  notify(resp.success ? '✅ ' + resp.msg : '❌ ' + resp.msg, resp.success ? 'success' : 'error');
  API.getState().then(s => applyState(s));
}

// ── Helpers UI mini-jeux ──────────────────────────────────────
function _mgModal(title, html) {
  // Utilise le modal existant mais cache le bouton Confirmer (inutile dans les jeux)
  document.getElementById('modal-title').textContent = title;
  document.getElementById('modal-body').innerHTML = html;
  document.querySelector('.modal-actions').style.display = 'none';
  document.getElementById('modal-overlay').classList.add('open');
}
function _mgClose() {
  document.querySelector('.modal-actions').style.display = '';
  closeModal();
}

// ──────────────────────────────────────────────────────────────
// 1. HACK — Terminal Breaker
//    Tapez le code hex affiché avant la fin du chrono (12s)
// ──────────────────────────────────────────────────────────────
function _mgHack(attackId) {
  const chars = '0123456789ABCDEF';
  const code  = Array.from({length: 6}, () => chars[Math.random()*16|0]).join('');
  let typed = '', errors = 0, timeLeft = 12;

  _mgModal('🔓 Terminal Breaker', `
    <div style="text-align:center;font-family:monospace;padding:10px 0">
      <div style="font-size:11px;color:#7a9bb8;margin-bottom:8px">Tapez le code avant la fin du chrono</div>
      <div id="mg-code" style="font-size:28px;font-weight:700;letter-spacing:8px;color:#2ecc71;margin-bottom:12px">${code}</div>
      <div id="mg-typed" style="font-size:22px;letter-spacing:8px;color:#58a6ff;min-height:32px">${'_'.repeat(6)}</div>
      <div style="margin-top:12px;display:flex;justify-content:center;gap:24px">
        <span style="color:#e74c3c">Erreurs: <b id="mg-err">0</b>/3</span>
        <span style="color:#f39c12">Temps: <b id="mg-time">12</b>s</span>
      </div>
      <div id="mg-result" style="margin-top:12px;font-size:13px;min-height:18px"></div>
    </div>`);

  const tick = setInterval(() => {
    timeLeft--;
    const el = document.getElementById('mg-time');
    if (el) el.textContent = timeLeft;
    if (timeLeft <= 0) finish(false, 0);
  }, 1000);

  function onKey(e) {
    if (!document.getElementById('mg-code')) return;
    const k = e.key.toUpperCase();
    if (!'0123456789ABCDEF'.includes(k) || k.length !== 1) return;
    e.preventDefault();
    const expected = code[typed.length];
    if (k === expected) {
      typed += k;
      document.getElementById('mg-typed').textContent = typed.padEnd(6, '_');
      if (typed === code) finish(true, Math.round(70 + (timeLeft / 12) * 30));
    } else {
      errors++;
      document.getElementById('mg-err').textContent = errors;
      document.getElementById('mg-typed').style.color = '#e74c3c';
      setTimeout(() => { const el = document.getElementById('mg-typed'); if (el) el.style.color = '#58a6ff'; }, 300);
      if (errors >= 3) finish(false, Math.max(0, Math.round((typed.length / 6) * 50 - 10)));
    }
  }

  function finish(success, score) {
    clearInterval(tick);
    document.removeEventListener('keydown', onKey);
    const res = document.getElementById('mg-result');
    if (res) res.innerHTML = success
      ? `<span style="color:#2ecc71;font-weight:700">✅ Code validé! Score: ${score}%</span>`
      : `<span style="color:#e74c3c;font-weight:700">❌ Échec! Score: ${score}%</span>`;
    setTimeout(() => { _mgClose(); _mgSubmit(attackId, score); }, 1000);
  }

  document.addEventListener('keydown', onKey);
  _mgCleanup = () => { clearInterval(tick); document.removeEventListener('keydown', onKey); };
}

// ──────────────────────────────────────────────────────────────
// 2. STEAL_CONTRACT — Intercept
//    3 rounds: cliquez l'enveloppe rouge avant les autres (3s/round)
// ──────────────────────────────────────────────────────────────
function _mgIntercept(attackId) {
  let round = 0, hits = 0;
  const ROUNDS = 3, COLS = 5;

  _mgModal('📋 Intercept — Vol de Contrat', `
    <div style="text-align:center;padding:10px 0">
      <div style="font-size:11px;color:#7a9bb8;margin-bottom:10px">Cliquez l'enveloppe <b style="color:#e74c3c">rouge</b> avant qu'elle s'échappe!</div>
      <div style="font-size:13px;margin-bottom:10px">Round <b id="mg-round">1</b>/${ROUNDS} &nbsp;·&nbsp; Score: <b id="mg-hits">0</b>/${ROUNDS}</div>
      <div id="mg-envelopes" style="display:flex;justify-content:center;gap:10px;margin:16px 0;min-height:60px"></div>
      <div id="mg-feedback" style="font-size:13px;min-height:20px"></div>
      <div style="margin-top:8px;background:rgba(180,210,240,0.35);border-radius:6px;height:6px;overflow:hidden">
        <div id="mg-bar" style="height:100%;background:#e74c3c;width:100%;transition:width 0.1s linear"></div>
      </div>
    </div>`);

  let roundTimer = null;

  function nextRound() {
    if (round >= ROUNDS) { endGame(); return; }
    round++;
    document.getElementById('mg-round').textContent = round;
    const hotIdx = Math.floor(Math.random() * COLS);
    const container = document.getElementById('mg-envelopes');
    if (!container) return;
    container.innerHTML = '';
    let timeLeft = 1.0;

    for (let i = 0; i < COLS; i++) {
      const btn = document.createElement('button');
      const isHot = i === hotIdx;
      btn.textContent = '✉️';
      btn.style.cssText = `font-size:28px;background:${isHot ? 'rgba(231,76,60,0.25)' : 'rgba(52,152,219,0.1)'};border:2px solid ${isHot ? '#e74c3c' : '#2d4a6a'};border-radius:8px;padding:8px;cursor:pointer;transition:transform 0.1s`;
      btn.onclick = () => {
        clearInterval(roundTimer);
        if (isHot) {
          hits++;
          document.getElementById('mg-hits').textContent = hits;
          document.getElementById('mg-feedback').innerHTML = '<span style="color:#2ecc71">✅ Intercepté!</span>';
        } else {
          document.getElementById('mg-feedback').innerHTML = '<span style="color:#e74c3c">❌ Raté!</span>';
        }
        setTimeout(nextRound, 600);
      };
      container.appendChild(btn);
    }

    const barEl = document.getElementById('mg-bar');
    if (barEl) barEl.style.width = '100%';
    roundTimer = setInterval(() => {
      timeLeft -= 0.05;
      const b = document.getElementById('mg-bar');
      if (b) b.style.width = Math.max(0, timeLeft * 100) + '%';
      if (timeLeft <= 0) {
        clearInterval(roundTimer);
        document.getElementById('mg-feedback').innerHTML = '<span style="color:#e74c3c">⏰ Trop lent!</span>';
        setTimeout(nextRound, 600);
      }
    }, 50);
  }

  function endGame() {
    const score = Math.round((hits / ROUNDS) * 100);
    const el = document.getElementById('mg-envelopes');
    if (el) el.innerHTML = `<div style="font-size:32px">${score >= 60 ? '🛡️' : '💸'}</div>`;
    const fb = document.getElementById('mg-feedback');
    if (fb) fb.innerHTML = `<b style="color:${score>=60?'#2ecc71':'#e74c3c'}">${score>=60?'Contrat sauvé!':'Contrat volé!'} Score: ${score}%</b>`;
    setTimeout(() => { _mgClose(); _mgSubmit(attackId, score); }, 1200);
  }

  _mgCleanup = () => clearInterval(roundTimer);
  nextRound();
}

// ──────────────────────────────────────────────────────────────
// 3. SABOTAGE — Virus Hunt
//    Grille 4×4 : cliquez les cellules infectées avant qu'elles se propagent (12s)
// ──────────────────────────────────────────────────────────────
function _mgVirusHunt(attackId) {
  const SIZE = 4;
  let grid = Array(SIZE * SIZE).fill(false);
  let kills = 0, missed = 0, timeLeft = 12;

  _mgModal('⚙️ Virus Hunt — Sabotage', `
    <div style="text-align:center;padding:6px 0">
      <div style="font-size:11px;color:#7a9bb8;margin-bottom:10px">Neutralisez les cellules <b style="color:#e74c3c">infectées</b> avant qu'elles se propagent!</div>
      <div style="display:flex;justify-content:center;gap:20px;margin-bottom:10px;font-size:12px">
        <span>🎯 Neutralisés: <b id="mg-kills">0</b></span>
        <span style="color:#e74c3c">💀 Manqués: <b id="mg-missed">0</b></span>
        <span style="color:#f39c12">⏱ <b id="mg-time">12</b>s</span>
      </div>
      <div id="mg-grid" style="display:grid;grid-template-columns:repeat(4,1fr);gap:5px;max-width:220px;margin:0 auto"></div>
      <div id="mg-result" style="margin-top:10px;font-size:13px;min-height:18px"></div>
    </div>`);

  function render() {
    const g = document.getElementById('mg-grid');
    if (!g) return;
    g.innerHTML = '';
    grid.forEach((infected, i) => {
      const cell = document.createElement('div');
      cell.style.cssText = `height:44px;border-radius:6px;cursor:pointer;transition:background 0.15s;background:${infected ? 'rgba(231,76,60,0.18)' : 'rgba(240,246,255,0.9)'};border:1.5px solid ${infected ? '#e74c3c' : 'rgba(180,210,240,0.9)'};display:flex;align-items:center;justify-content:center;font-size:18px`;
      cell.textContent = infected ? '🦠' : '';
      cell.onclick = () => {
        if (!grid[i]) return;
        grid[i] = false;
        kills++;
        const k = document.getElementById('mg-kills'); if (k) k.textContent = kills;
        render();
      };
      g.appendChild(cell);
    });
  }

  // Infecter des cellules aléatoirement
  function infect() {
    const empty = grid.map((v,i)=>(!v?i:null)).filter(i=>i!==null);
    if (!empty.length) return;
    const count = Math.min(empty.length, Math.floor(Math.random() * 2) + 1);
    for (let c = 0; c < count; c++) {
      const idx = empty[Math.floor(Math.random() * empty.length)];
      grid[idx] = true;
      // Si pas cliqué après 2s → missed
      setTimeout(() => {
        if (grid[idx]) { grid[idx] = false; missed++; const m = document.getElementById('mg-missed'); if (m) m.textContent = missed; render(); }
      }, 2000);
    }
    render();
  }

  render();
  const infectInterval = setInterval(infect, 1200);
  const timeInterval   = setInterval(() => {
    timeLeft--;
    const t = document.getElementById('mg-time'); if (t) t.textContent = timeLeft;
    if (timeLeft <= 0) endGame();
  }, 1000);

  function endGame() {
    clearInterval(infectInterval);
    clearInterval(timeInterval);
    const score = Math.max(0, Math.min(100, Math.round(kills * 12 - missed * 8)));
    const res = document.getElementById('mg-result');
    if (res) res.innerHTML = `<b style="color:${score>=60?'#2ecc71':'#e74c3c'}">${score>=60?'🛡️ Serveur protégé!':'💥 Sabotage partiel!'} Score: ${score}%</b>`;
    setTimeout(() => { _mgClose(); _mgSubmit(attackId, score); }, 1200);
  }

  _mgCleanup = () => { clearInterval(infectInterval); clearInterval(timeInterval); };
}

// ──────────────────────────────────────────────────────────────
// 4. REPUTATION_SMEAR — Tweet Blaster
//    Détruisez les tweets négatifs avant qu'ils s'accumulent (12s)
// ──────────────────────────────────────────────────────────────
function _mgTweetBlaster(attackId) {
  let score = 0, missed = 0, timeLeft = 12;
  const tweets = [
    '😡 "Service catastrophique!"',
    '💀 "Évitez cette entreprise!"',
    '🤮 "Pire datacenter de l\'année"',
    '🗑️ "Arnaque totale!"',
    '⚠️ "Pannes constantes!"',
    '😤 "Support inexistant!"',
    '🚫 "Ne faites jamais confiance"',
    '💩 "Scandale de données!"',
  ];

  _mgModal('📢 Tweet Blaster — Diffamation', `
    <div style="padding:6px 0">
      <div style="text-align:center;font-size:11px;color:#7a9bb8;margin-bottom:8px">Cliquez les tweets <b style="color:#e74c3c">négatifs</b> pour les supprimer!</div>
      <div style="display:flex;justify-content:center;gap:20px;margin-bottom:8px;font-size:12px">
        <span style="color:#2ecc71">✅ Détruits: <b id="mg-score">0</b></span>
        <span style="color:#e74c3c">❌ Manqués: <b id="mg-missed">0</b></span>
        <span style="color:#f39c12">⏱ <b id="mg-time">12</b>s</span>
      </div>
      <div id="mg-feed" style="height:180px;overflow:hidden;position:relative;background:rgba(240,246,255,0.8);border-radius:8px;border:1.5px solid rgba(180,210,240,0.9)"></div>
    </div>`);

  function spawnTweet() {
    const feed = document.getElementById('mg-feed');
    if (!feed) return;
    const div = document.createElement('div');
    const txt = tweets[Math.floor(Math.random() * tweets.length)];
    div.textContent = txt;
    div.style.cssText = 'position:absolute;left:50%;transform:translateX(-50%);background:rgba(231,76,60,0.15);border:1px solid rgba(231,76,60,0.5);border-radius:20px;padding:6px 12px;font-size:11px;color:#e74c3c;cursor:pointer;white-space:nowrap;animation:mgFloat 3s linear forwards';
    div.style.top = Math.floor(Math.random() * 140) + 'px';
    div.onclick = () => {
      div.style.animation = 'none';
      div.style.background = 'rgba(46,204,113,0.2)';
      div.style.borderColor = '#2ecc71';
      div.style.color = '#2ecc71';
      div.textContent = '✅ Supprimé!';
      score++;
      const s = document.getElementById('mg-score'); if (s) s.textContent = score;
      setTimeout(() => div.remove(), 300);
    };
    feed.appendChild(div);
    // Si pas cliqué en 3s → missed
    setTimeout(() => {
      if (div.parentNode) { div.remove(); missed++; const m = document.getElementById('mg-missed'); if (m) m.textContent = missed; }
    }, 3000);
  }

  // Injecter le keyframe si pas déjà présent
  if (!document.getElementById('mg-style')) {
    const st = document.createElement('style');
    st.id = 'mg-style';
    st.textContent = '@keyframes mgFloat{from{opacity:1;left:10%}to{opacity:0;left:90%}}';
    document.head.appendChild(st);
  }

  const spawnInterval = setInterval(spawnTweet, 800);
  const timeInterval  = setInterval(() => {
    timeLeft--;
    const t = document.getElementById('mg-time'); if (t) t.textContent = timeLeft;
    if (timeLeft <= 0) endGame();
  }, 1000);
  spawnTweet();

  function endGame() {
    clearInterval(spawnInterval);
    clearInterval(timeInterval);
    const finalScore = Math.max(0, Math.min(100, Math.round(score * 10 - missed * 5)));
    const feed = document.getElementById('mg-feed');
    if (feed) feed.innerHTML = `<div style="text-align:center;padding:40px;font-size:14px;font-weight:700;color:${finalScore>=60?'#2ecc71':'#e74c3c'}">${finalScore>=60?'🛡️ Réputation défendue!':'📉 Dommages subis!'}<br>Score: ${finalScore}%</div>`;
    setTimeout(() => { _mgClose(); _mgSubmit(attackId, finalScore); }, 1300);
  }

  _mgCleanup = () => { clearInterval(spawnInterval); clearInterval(timeInterval); };
}

// ──────────────────────────────────────────────────────────────

async function defendAttackPay(attackId) {
  // Supprimer immédiatement de l'UI
  G.pending_attacks = (G.pending_attacks || []).filter(a => +a.id !== +attackId);
  renderPanel();

  const resp = await API.call('competitor', { action: 'defend_pay', attack_id: attackId });
  notify(resp.success ? '💰 ' + resp.msg : '❌ ' + resp.msg, resp.success ? 'success' : 'error');
  API.getState().then(s => applyState(s));
}

// ── Modal de confirmation ──────────────────────────────────────
let _modalCb = null;
function showModal(title, body, cb) {
  document.getElementById('modal-title').textContent = title;
  document.getElementById('modal-body').innerHTML = '<div>' + body + '</div>';
  document.getElementById('modal-overlay').classList.add('open');
  _modalCb = cb;
}
function closeModal() {
  document.getElementById('modal-overlay').classList.remove('open');
  _modalCb = null;
  if (_attackTimer) clearInterval(_attackTimer);
  if (_attackTimeout) clearTimeout(_attackTimeout);
  _attackTimer = null;
  _attackTimeout = null;
}
document.addEventListener('DOMContentLoaded', () => {
  document.getElementById('modal-confirm').addEventListener('click', () => {
    const cb = _modalCb;
    closeModal();
    if (cb) cb();
  });
});

// ── Modal d'attaque ───────────────────────────────────────────
let _attackTimer = null;
let _attackTimeout = null;

function showAttackModal(event) {
  const attackId = event.attack_id;
  const competitor = event.competitor;
  const attackType = event.attack_type;
  const cost = event.cost;

  let typeDesc = '';
  switch (attackType) {
    case 'HACK': typeDesc = 'Piratage détecté'; break;
    case 'STEAL_CONTRACT': typeDesc = 'Tentative de vol de contrat'; break;
    case 'SABOTAGE': typeDesc = 'Sabotage en cours'; break;
    case 'REPUTATION_SMEAR': typeDesc = 'Campagne de diffamation'; break;
  }

  document.getElementById('modal-title').textContent = `🚨 Alerte ${typeDesc}`;
  document.getElementById('modal-body').innerHTML = `
    <p><strong>${competitor}</strong> lance une attaque !</p>
    <p>Vous avez <span id="attack-timer">60</span> secondes pour réagir.</p>
    <div style="margin: 20px 0; padding: 10px; background: rgba(255,100,100,0.1); border-radius: 8px;">
      <strong>Options de défense :</strong>
    </div>
  `;

  // Custom buttons for attack
  const actions = document.querySelector('.modal-actions');
  actions.innerHTML = `
    <button class="btn" onclick="defendWithPay(${attackId}, ${cost})">💰 Payer ${fmtk(cost)}$</button>
    <button class="btn primary" onclick="defendWithGame(${attackId})">🎮 Mini-jeu</button>
  `;

  document.getElementById('modal-overlay').classList.add('open');

  // Start timer
  let timeLeft = 60;
  const timerEl = document.getElementById('attack-timer');
  _attackTimer = setInterval(() => {
    timeLeft--;
    timerEl.textContent = timeLeft;
    if (timeLeft <= 0) {
      clearInterval(_attackTimer);
      autoResolveAttack(attackId);
    }
  }, 1000);

  // Auto-resolve after 60 seconds
  _attackTimeout = setTimeout(() => {
    autoResolveAttack(attackId);
  }, 60000);
}

function autoResolveAttack(attackId) {
  closeModal();
  G.pending_attacks = (G.pending_attacks || []).filter(a => +a.id !== +attackId);
  renderPanel();
  API.call('competitor', { action: 'auto_resolve', attack_id: attackId }).then(resp => {
    if (resp.success) notify(resp.msg, 'error');
    API.getState().then(s => applyState(s));
  });
}

// ── Dispatch d'actions ────────────────────────────────────────
async function doAction(action, ...args) {
  let resp;
  switch (action) {
    case 'demolish':        resp = await API.demolishRoom(args[0]);         break;
    case 'sellServer':       resp = await API.sellServer(args[0]);          break;
    case 'repairServer':     resp = await API.repairServer(args[0]);        break;
    case 'sellAllServers':   resp = await API.sellAllServers();             break;
    case 'repairAllServers': resp = await API.repairAllServers();           break;
    case 'hireEmployee':    resp = await API.hireEmployee(args[0]);         break;
    case 'fireEmployee':    resp = await API.fireEmployee(args[0]);         break;
    case 'acceptContract':  resp = await API.acceptContract(args[0]);       break;
    case 'breakContract':   resp = await API.breakContract(args[0]);        break;
    case 'takeLoan':        resp = await API.takeLoan(args[0]);             break;
    case 'repayLoan':       resp = await API.repayLoan(args[0], args[1]);   break;
    case 'startResearch':   resp = await API.startResearch(args[0]);        break;
    case 'cancelResearch':  resp = await API.cancelResearch();              break;
    case 'signClient':      resp = await API.signClient(args[0]);           break;
    case 'cancelClient':    resp = await API.cancelClient(args[0]);         break;
    case 'prCampaign':      resp = await API.prCampaign(args[0]);           break;
    case 'acquireCompetitor':  resp = await API.acquireCompetitor(args[0]);     break;
    default: return;
  }
  if (resp.message) notify(resp.message, resp.success ? 'success' : 'error');
  if (resp.state)   applyState(resp.state);
}

const _PR_CAMPAIGNS = {
  small:  { label:'📰 Communiqué',        cost:8000,  rep:10 },
  medium: { label:'📣 Campagne Médias',    cost:22000, rep:25 },
  large:  { label:'📺 Campagne Nationale', cost:50000, rep:50 },
};
function confirmPrCampaign(size) {
  const p = _PR_CAMPAIGNS[size];
  if (!p) return;
  showModal(
    p.label,
    `Lancer une campagne de relations publiques ?<br><br>
     Coût : <b style="color:#c0392b">-${fmt(p.cost)}</b><br>
     Gain réputation : <b style="color:#2ecc71">+${p.rep}</b>`,
    () => doAction('prCampaign', size)
  );
}

function confirmSellAll() {
  const count = G.servers.length;
  if (!count) return;
  const totalRefund = G.servers.reduce((s, sv) => s + Math.floor((SRVTYPES[sv.type]?.cost ?? 0) * 0.5 * sv.health / 100), 0);
  showModal('💰 Vendre tous les serveurs',
    `Vendre <b>${count}</b> serveur(s) ?<br>Remboursement total estimé : <b style="color:#27ae60">${fmt(totalRefund)}</b>`,
    () => doAction('sellAllServers'));
}

function confirmRepairAll() {
  const broken = G.servers.filter(sv => !sv.active && sv.health > 0);
  if (!broken.length) { notify('Aucun serveur en panne', 'info'); return; }
  const totalCost = broken.reduce((s, sv) => s + Math.floor((SRVTYPES[sv.type]?.cost ?? 0) * 0.12), 0);
  showModal('🔧 Réparer tous les serveurs en panne',
    `Réparer <b>${broken.length}</b> serveur(s) en panne ?<br>Coût total : <b style="color:#c0392b">-${fmt(totalCost)}</b>`,
    () => doAction('repairAllServers'));
}