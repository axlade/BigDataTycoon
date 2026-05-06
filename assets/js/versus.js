/**
 * assets/js/versus.js — Logique client du mode versus
 * Chargé après game.js dans views/versus.php
 */

// ── Gel immédiat du jeu ────────────────────────────────────────
if (typeof G !== 'undefined') { G.speed = 0; G.paused = true; G.time = 0; }

// ── Patch setSpeed ─────────────────────────────────────────────
const _vsOrigSetSpeed = window.setSpeed;
window.setSpeed = function vsSetSpeed(s) { G.speed = s; G.paused = (s === 0); };

// Ticks journaliers gérés côté serveur — no-op côté client
API.tick = () => Promise.resolve({});

let _vpPollInterval      = null;
let _vpCollapsed         = false;
let _vpEnded             = false;
let _vpCurrentDay        = null;
let _vpMaxDays           = 250;
let _vpCountdownActive   = false;
let _vpLastGameTime      = 0;
let _vpCooldowns         = {};        // { TYPE: secondesRestantes }
let _vpDynamicCosts      = {};        // { TYPE: cout_reel }
let _vpMyMoney           = 0;
let _vpCooldownTimer     = null;
let _vpOppOnline         = true;
let _vpUnlockedAttacks   = new Set(); // types débloqués par achat

// ── Initialisation ─────────────────────────────────────────────
function initVersus() {
  renderMalusButtons();
  updateVpDay();
  _vpPollInterval = setInterval(pollVersus, 5000);
  pollVersus();
  // Décrément local des cooldowns entre deux polls
  _vpCooldownTimer = setInterval(_tickCooldowns, 1000);
}

// ── Polling serveur ────────────────────────────────────────────
async function pollVersus() {
  if (_vpEnded) return;
  try {
    const resp = await fetch('/api/versus.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      credentials: 'same-origin',
      body: JSON.stringify({ action: 'status' }),
    });
    const data = await resp.json();
    if (!data.success) return;

    // Cooldowns, coûts dynamiques et déblocages mis à jour depuis le serveur
    if (data.attack_cooldowns)  { _vpCooldowns         = data.attack_cooldowns; }
    if (data.dynamic_costs)     { _vpDynamicCosts       = data.dynamic_costs; }
    if (data.my_money != null)  { _vpMyMoney            = data.my_money; }
    if (data.max_days != null)  { _vpMaxDays            = data.max_days; }
    if (data.unlocked_attacks)  { _vpUnlockedAttacks    = new Set(data.unlocked_attacks); }
    _vpOppOnline = data.opponent_online ?? true;

    updateVersusPanel(data);
    refreshMalusButtons();

    if (data.state) applyState(data.state);
    if (data.events && data.events.length) {
      data.events.forEach(ev => {
        if (ev.type === 'attack_alert') {
          notifyAttack(ev);
          openMinigame(ev);
        } else if (ev.msg) {
          notify(ev.msg, ev.type);
        }
      });
    }

    if (data.match_status === 'finished' && !_vpEnded) {
      _vpEnded = true;
      clearInterval(_vpPollInterval);
      clearInterval(_vpCooldownTimer);
      showVersusEnd(data);
    }
  } catch (_) {}
}

// ── Décompte avant le début ────────────────────────────────────
function handleCountdown(seconds) {
  if (seconds > 0) {
    if (!_vpCountdownActive) {
      _vpCountdownActive = true;
      setSpeed(0);
      const overlay = document.getElementById('versus-countdown-overlay');
      if (overlay) overlay.style.display = 'flex';
      clearInterval(_vpPollInterval);
      _vpPollInterval = setInterval(pollVersus, 1000);
    }
    if (seconds <= 2) {
      clearInterval(_vpPollInterval);
      _vpPollInterval = setInterval(pollVersus, 200);
    }
    setText('versus-countdown-num', seconds);
  } else if (_vpCountdownActive) {
    endCountdown();
  }
}

function endCountdown() {
  if (!_vpCountdownActive) return;
  _vpCountdownActive = false;

  clearInterval(_vpPollInterval);
  _vpPollInterval = setInterval(pollVersus, 5000);

  const overlay = document.getElementById('versus-countdown-overlay');
  if (overlay) overlay.style.display = 'none';

  G.time   = _vpLastGameTime;
  G.speed  = 1;
  G.paused = false;
  window.setSpeed = () => {};
}

// ── Mise à jour du panneau versus ─────────────────────────────
function updateVersusPanel(data) {
  handleCountdown(data.countdown ?? 0);

  if (data.game_time != null) {
    _vpLastGameTime = data.game_time;
    if (!_vpCountdownActive && !G.tickPending) {
      G.time = data.game_time;
      if (G.paused) { G.paused = false; G.speed = 1; }
    }
  }

  if (data.current_day != null) {
    _vpCurrentDay = data.current_day;
    updateVpDay(_vpCurrentDay);
  }

  const my  = data.my_score       ?? 0;
  const opp = data.opponent_score ?? 0;

  const myEl  = document.getElementById('vp-my-score');
  const oppEl = document.getElementById('vp-opp-score');
  if (myEl)  { myEl.textContent  = my.toFixed(1);  myEl.className  = 'vp-score-val ' + (my >= opp ? 'winning' : 'losing'); }
  if (oppEl) { oppEl.textContent = opp.toFixed(1); oppEl.className = 'vp-score-val ' + (opp > my  ? 'winning' : 'losing'); }

  const o = data.opponent;
  if (o) {
    const nameEl = document.getElementById('vp-opp-name');
    if (nameEl && o.username) nameEl.textContent = o.username;
    setText('vp-opp-money', o.money      != null ? fmtk(o.money)                    : '—');
    setText('vp-opp-rep',   o.reputation != null ? Math.round(o.reputation) + '/100' : '—');
    setText('vp-opp-srv',   o.servers    ?? '—');
    setText('vp-opp-cli',   o.clients    ?? '—');
  }

  // Indicateur connexion adversaire
  const offlineEl = document.getElementById('vp-opp-offline');
  if (offlineEl) offlineEl.style.display = _vpOppOnline ? 'none' : 'block';
}

// Jour dans le panneau versus
function updateVpDay(day) {
  const d = day ?? _vpCurrentDay ?? G.day ?? 1;
  setText('vp-day', d);
  setText('vp-maxdays', _vpMaxDays);
  const fill = document.getElementById('vp-day-fill');
  if (fill) fill.style.width = Math.min(100, d / _vpMaxDays * 100) + '%';
}

function setText(id, val) {
  const el = document.getElementById(id);
  if (el) el.textContent = val;
}

// ── Panel collapse ─────────────────────────────────────────────
function toggleVersusPanel() {
  _vpCollapsed = !_vpCollapsed;
  const panel = document.getElementById('versus-panel');
  if (panel) panel.classList.toggle('collapsed', _vpCollapsed);
}

// ── Utilitaires ────────────────────────────────────────────────
function _fmtCost(n) {
  if (n >= 1000000) return '$' + (n / 1000000).toFixed(1) + 'M';
  if (n >= 1000)    return '$' + (n / 1000).toFixed(0) + 'k';
  return '$' + n;
}

function _isAttackUnlocked(type) {
  const m = MALUS_TYPES[type];
  if (!m) return false;
  return (m.unlock_cost || 0) === 0 || _vpUnlockedAttacks.has(type);
}

// ── Rendu initial des boutons (grille 2 colonnes) ─────────────
function renderMalusButtons() {
  const grid = document.getElementById('vp-malus-grid');
  if (!grid) return;
  const keys = Object.keys(MALUS_TYPES);
  grid.innerHTML = keys.map((key, i) => {
    const m    = MALUS_TYPES[key];
    const wide = keys.length % 2 !== 0 && i === keys.length - 1;
    const unlockCost = m.unlock_cost || 0;
    const lockBadge  = unlockCost > 0
      ? `<span class="vp-lock-badge">🔒 ${_fmtCost(unlockCost)}</span>` : '';
    return `<button class="vp-malus-btn${wide ? ' wide' : ''}"
              id="malus-btn-${key}"
              title="${m.desc}"
              onclick="onMalusClick('${key}')">
      ${lockBadge}
      ${m.icon} ${m.name}
      <span class="vp-cost" id="malus-cost-${key}">−$${m.cost.toLocaleString('fr-FR')}</span>
      <div class="vp-cooldown-overlay" id="cd-overlay-${key}" style="display:none">
        <span id="cd-label-${key}">0s</span>
        <div class="vp-cooldown-bar" id="cd-bar-${key}" style="width:100%"></div>
      </div>
    </button>`;
  }).join('');
}

// Met à jour visuellement les boutons (cooldown + unlock + coût dynamique)
function refreshMalusButtons() {
  Object.entries(MALUS_TYPES).forEach(([key, m]) => {
    const btn      = document.getElementById(`malus-btn-${key}`);
    const costEl   = document.getElementById(`malus-cost-${key}`);
    const cdOverlay= document.getElementById(`cd-overlay-${key}`);
    const cdLabel  = document.getElementById(`cd-label-${key}`);
    const cdBar    = document.getElementById(`cd-bar-${key}`);
    if (!btn) return;

    const unlocked   = _isAttackUnlocked(key);
    const cdSecs     = _vpCooldowns[key] ?? 0;
    const onCooldown = cdSecs > 0 && unlocked;
    const realCost   = _vpDynamicCosts[key] ?? m.cost;

    btn.classList.toggle('locked',      !unlocked);
    btn.classList.toggle('on-cooldown', onCooldown);
    btn.disabled = onCooldown;

    if (costEl) costEl.textContent = unlocked
      ? ('−$' + realCost.toLocaleString('fr-FR'))
      : 'Acheter';

    if (cdOverlay) cdOverlay.style.display = onCooldown ? 'flex' : 'none';
    if (onCooldown) {
      if (cdLabel) cdLabel.textContent = cdSecs + 's';
      if (cdBar)   cdBar.style.width   = Math.min(100, cdSecs / m.cooldown * 100) + '%';
    }
  });
}

function onMalusClick(type) {
  _isAttackUnlocked(type) ? confirmMalus(type) : confirmUnlock(type);
}

// Décrémente les cooldowns localement chaque seconde
function _tickCooldowns() {
  let changed = false;
  Object.keys(_vpCooldowns).forEach(key => {
    if (_vpCooldowns[key] > 0) { _vpCooldowns[key]--; changed = true; }
  });
  if (changed) refreshMalusButtons();
}

// ── Achat de déblocage ─────────────────────────────────────────
function confirmUnlock(type) {
  const m = MALUS_TYPES[type];
  if (!m) return;
  const cost = m.unlock_cost || 0;
  showModal(
    `🔓 Débloquer ${m.icon} ${m.name}`,
    `${m.desc}<br><br>
     Achat <b>unique et permanent</b> pour cette partie.<br>
     Coût : <b style="color:#7c3aed">−$${cost.toLocaleString('fr-FR')}</b>`,
    () => doBuyUnlock(type)
  );
}

async function doBuyUnlock(type) {
  try {
    const resp = await fetch('/api/versus.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      credentials: 'same-origin',
      body: JSON.stringify({ action: 'buy_unlock', type }),
    });
    const data = await resp.json();
    notify(data.message || (data.success ? 'Attaque débloquée !' : 'Erreur'), data.success ? 'success' : 'error');
    if (data.success) {
      _vpUnlockedAttacks = new Set(data.unlocked_attacks ?? [..._vpUnlockedAttacks, type]);
      refreshMalusButtons();
    }
    if (data.state) applyState(data.state);
  } catch (_) { notify('Erreur réseau', 'error'); }
}

// ── Utilisation d'une attaque ──────────────────────────────────
function confirmMalus(type) {
  const m = MALUS_TYPES[type];
  if (!m) return;

  if (!_isAttackUnlocked(type)) {
    notify('🔒 Débloquez d\'abord cette attaque', 'warning');
    return;
  }
  if ((_vpCooldowns[type] ?? 0) > 0) {
    notify(`⏳ Encore ${_vpCooldowns[type]}s de cooldown`, 'warning');
    return;
  }

  const realCost = _vpDynamicCosts[type] ?? m.cost;
  const extraInfo = realCost > m.cost
    ? `<br><small style="color:#7d5a00">Coût majoré car vous avez beaucoup d'argent</small>` : '';

  showModal(
    `${m.icon} ${m.name}`,
    `${m.desc}${extraInfo}<br><br>Coût : <b style="color:#c0392b">−$${realCost.toLocaleString('fr-FR')}</b>`,
    () => doSendMalus(type)
  );
}

async function doSendMalus(type) {
  const resp = await fetch('/api/versus.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    credentials: 'same-origin',
    body: JSON.stringify({ action: 'send_malus', type }),
  });
  const data = await resp.json();
  notify(data.message || (data.success ? 'Malus envoyé !' : 'Erreur'), data.success ? 'success' : 'error');
  if (data.success) {
    // Déclenche le cooldown côté client immédiatement
    _vpCooldowns[type] = MALUS_TYPES[type].cooldown;
    refreshMalusButtons();
  }
  if (data.state) applyState(data.state);
}

// ── Mini-jeu défense ───────────────────────────────────────────
let _mgToken      = null;
let _mgTimer      = null;
let _mgSecsLeft   = 0;
let _mgNextExpect = 1;   // prochain chiffre attendu (1–9)

function openMinigame(ev) {
  _mgToken      = ev.defense_token || null;
  if (!_mgToken) return;

  _mgNextExpect = 1;

  const overlay = document.getElementById('minigame-overlay');
  if (!overlay) return;

  setText('minigame-title', `🛡️ Défense — ${ev.attack_icon ?? '⚠️'} ${ev.attack_name ?? ev.attack_type}`);
  setText('minigame-sub',   `${ev.competitor} vous attaque ! Cliquez les chiffres dans l'ordre pour bloquer l'attaque.`);

  // Génère une grille 3×3 avec les chiffres 1–9 mélangés
  const nums = [1,2,3,4,5,6,7,8,9].sort(() => Math.random() - 0.5);
  const grid = document.getElementById('minigame-grid');
  if (grid) {
    grid.innerHTML = nums.map(n =>
      `<button class="mg-btn" id="mg-btn-${n}" onclick="mgClick(${n})">${n}</button>`
    ).join('');
  }

  // Timer 15s
  _mgSecsLeft = 15;
  const fill  = document.getElementById('minigame-timer-fill');
  if (fill) fill.style.width = '100%';

  clearInterval(_mgTimer);
  _mgTimer = setInterval(() => {
    _mgSecsLeft -= 0.2;
    const pct = Math.max(0, _mgSecsLeft / 15 * 100);
    if (fill) fill.style.width = pct + '%';
    if (_mgSecsLeft <= 0) { clearInterval(_mgTimer); mgTimeOut(); }
  }, 200);

  overlay.classList.add('open');
}

function mgClick(n) {
  if (n !== _mgNextExpect) {
    const btn = document.getElementById(`mg-btn-${n}`);
    if (btn) { btn.classList.add('wrong'); setTimeout(() => btn.classList.remove('wrong'), 300); }
    return;
  }
  const btn = document.getElementById(`mg-btn-${n}`);
  if (btn) { btn.classList.add('correct'); btn.disabled = true; }
  _mgNextExpect++;
  if (_mgNextExpect > 9) mgSuccess();
}

async function mgSuccess() {
  clearInterval(_mgTimer);
  showMgResult('✅', '🛡️ Attaque bloquée !', '#1a7a43');
  if (_mgToken) {
    try {
      await fetch('/api/versus.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        credentials: 'same-origin',
        body: JSON.stringify({ action: 'defend_malus', token: _mgToken }),
      });
    } catch (_) {}
    _mgToken = null;
  }
}

function mgTimeOut() {
  showMgResult('💥', 'Trop tard — attaque non bloquée', '#922b21');
  _mgToken = null;
}

function showMgResult(icon, msg, color) {
  const grid = document.getElementById('minigame-grid');
  if (grid) grid.innerHTML = `
    <div class="mg-result-icon" style="grid-column:1/-1">${icon}</div>
    <div class="mg-result-msg" style="grid-column:1/-1;color:${color}">${msg}</div>
  `;
  // Ferme automatiquement après 1.8s
  setTimeout(closeMinigame, 1800);
}

function closeMinigame() {
  clearInterval(_mgTimer);
  _mgToken = null;
  const overlay = document.getElementById('minigame-overlay');
  if (overlay) overlay.classList.remove('open');
}

// ── Écran de fin versus ────────────────────────────────────────
function showVersusEnd(data) {
  setSpeed(0);
  const won     = (data.my_score ?? 0) >= (data.opponent_score ?? 0);
  const overlay = document.getElementById('versus-end-overlay');
  if (!overlay) return;

  setText('versus-end-icon',  won ? '🏆' : '😔');
  setText('versus-end-title', won ? 'VICTOIRE !' : 'DÉFAITE');
  setText('versus-end-sub',   won
    ? 'Vous remportez ce match versus !'
    : 'Votre adversaire vous a devancé.');

  const myName  = VERSUS_CONFIG.my_username  || 'Vous';
  const oppName = document.getElementById('vp-opp-name')?.textContent || 'Adversaire';
  const myScore  = (data.my_score  ?? 0).toFixed(1);
  const oppScore = (data.opponent_score ?? 0).toFixed(1);

  document.getElementById('versus-end-scores').innerHTML = `
    <div class="ve-score-box ${won ? 'winner' : 'loser'}">
      <div class="ve-name">👤 ${myName}</div>
      <div class="ve-pts">${myScore}<small style="font-size:12px;font-weight:400"> pts</small></div>
    </div>
    <div class="ve-score-box ${won ? 'loser' : 'winner'}">
      <div class="ve-name">👤 ${oppName}</div>
      <div class="ve-pts">${oppScore}<small style="font-size:12px;font-weight:400"> pts</small></div>
    </div>`;

  overlay.style.display = 'flex';
  overlay.className     = won ? 'won' : 'lost';
}

// ── Patch applyState ───────────────────────────────────────────
const _origApplyState = typeof applyState === 'function' ? applyState : null;
if (_origApplyState) {
  window.applyState = function(state) {
    if (state) {
      delete state.game_won;
      delete state.game_lost;
      delete state.time;
    }
    _origApplyState(state);
    if (state && !_vpEnded) updateVpDay();
  };
}

// ── Démarrage ──────────────────────────────────────────────────
document.addEventListener('DOMContentLoaded', () => setTimeout(initVersus, 1000));
