<?php
/**
 * views/versus_lobby.php — Matchmaking versus
 */

session_start();
if (empty($_SESSION['user_id'])) {
    header('Location: /views/login.php');
    exit;
}

require_once dirname(__DIR__) . '/config/db.php';
require_once dirname(__DIR__) . '/src/Versus.php';
require_once dirname(__DIR__) . '/src/Game.php';

$userId      = (int)$_SESSION['user_id'];
$db          = getDB();
$uStmt       = $db->prepare('SELECT username FROM users WHERE id = ?');
$uStmt->execute([$userId]);
$user        = $uStmt->fetch();
if (!$user) { session_destroy(); header('Location: /views/login.php'); exit; }

// ── Détection d'un match actif existant (reconnexion) ─────────
$rcStmt = $db->prepare(
    'SELECT g.id AS game_id, vm.id AS match_id, vm.status, vm.max_days
     FROM games g
     JOIN versus_matches vm ON g.versus_match_id = vm.id
     WHERE g.user_id = ? AND vm.status IN ("waiting","active")
     ORDER BY g.id DESC LIMIT 1'
);
$rcStmt->execute([$userId]);
$existingMatch = $rcStmt->fetch();

$openMatches = Versus::getOpenMatches($userId);
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>BigDataTycoon — Versus</title>
<link href="https://fonts.googleapis.com/css2?family=Oxanium:wght@400;600;700;800&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="/assets/css/lobby.css">
<link rel="stylesheet" href="/assets/css/game.css">
<style>
.vs-duration-group { display:flex; gap:8px; margin-bottom:14px; }
.vs-dur-btn {
  flex:1; padding:10px 6px; border:1.5px solid rgba(180,210,248,0.7);
  border-radius:10px; background:rgba(240,247,255,0.7);
  font-family:'Oxanium',sans-serif; font-size:11px; font-weight:700;
  color:#4a7fa5; cursor:pointer; transition:all 0.15s; text-align:center;
}
.vs-dur-btn.selected, .vs-dur-btn:hover {
  background:rgba(47,128,237,0.1); border-color:rgba(47,128,237,0.5); color:#2563b0;
}
.vs-dur-btn .dur-label { display:block; font-size:14px; margin-bottom:2px; }
.vs-dur-btn .dur-days  { display:block; font-size:9px; opacity:0.7; }
.vs-reconnect-box {
  background: rgba(255,248,230,0.9); border: 1.5px solid rgba(230,180,0,0.4);
  border-radius:12px; padding:14px 16px; margin-bottom:16px;
  display:flex; align-items:center; gap:12px; flex-wrap:wrap;
}
.vs-reconnect-box .rc-icon { font-size:24px; flex-shrink:0; }
.vs-reconnect-box .rc-text { flex:1; min-width:0; }
.vs-reconnect-box .rc-title { font-weight:700; font-size:13px; color:#7d5a00; }
.vs-reconnect-box .rc-sub   { font-size:10px; color:#a07020; margin-top:2px; }
.vs-match-row .dur-badge {
  font-size:9px; color:#4a7fa5; background:rgba(47,128,237,0.08);
  border:1px solid rgba(47,128,237,0.2); border-radius:6px; padding:1px 6px;
  margin-left:6px; font-weight:700; vertical-align:middle;
}
</style>
</head>
<body style="background:none">
<div class="vs-lobby-page">

  <div class="vs-lobby-box">
    <a href="/views/lobby.php" style="font-size:12px;color:#4a7fa5;text-decoration:none;display:inline-block;margin-bottom:20px">← Retour au lobby</a>

    <div class="vs-lobby-title">⚔️ MODE VERSUS</div>
    <div class="vs-lobby-sub">1v1 · Score au classement</div>

    <?php if ($existingMatch): ?>
    <!-- Bannière reconnexion -->
    <div class="vs-reconnect-box">
      <div class="rc-icon">🔄</div>
      <div class="rc-text">
        <div class="rc-title">Partie en cours détectée</div>
        <div class="rc-sub">
          Match #<?= (int)$existingMatch['match_id'] ?> ·
          <?= $existingMatch['status'] === 'active' ? 'En cours' : 'En attente' ?> ·
          <?= (int)$existingMatch['max_days'] ?> jours
        </div>
      </div>
      <button class="btn primary" style="font-size:12px;padding:8px 14px;white-space:nowrap"
        onclick="reconnect(<?= (int)$existingMatch['game_id'] ?>, '<?= $existingMatch['status'] ?>')">
        ↩ Reprendre
      </button>
    </div>
    <?php endif; ?>

    <!-- Durée de la partie -->
    <div style="font-size:11px;font-weight:700;color:#4a7fa5;letter-spacing:1px;margin-bottom:8px">DURÉE DE LA PARTIE</div>
    <div class="vs-duration-group" id="duration-group">
      <button class="vs-dur-btn" data-days="100" onclick="selectDuration(100, this)">
        <span class="dur-label">⚡ Rapide</span>
        <span class="dur-days">100 jours</span>
      </button>
      <button class="vs-dur-btn selected" data-days="250" onclick="selectDuration(250, this)">
        <span class="dur-label">⚔️ Normal</span>
        <span class="dur-days">250 jours</span>
      </button>
      <button class="vs-dur-btn" data-days="500" onclick="selectDuration(500, this)">
        <span class="dur-label">🏰 Long</span>
        <span class="dur-days">500 jours</span>
      </button>
    </div>

    <!-- Créer un match -->
    <button class="btn primary" style="width:100%;font-size:14px;padding:14px;letter-spacing:1px" onclick="createMatch()">
      ➕ Créer un nouveau match
    </button>

    <hr class="vs-sep">

    <!-- Matches disponibles -->
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px">
      <div style="font-size:11px;font-weight:700;color:#4a7fa5;letter-spacing:1px">MATCHES EN ATTENTE</div>
      <button onclick="refreshList()" style="background:none;border:none;cursor:pointer;font-size:12px;color:#4a7fa5" title="Rafraîchir">🔄</button>
    </div>

    <div class="vs-match-list" id="match-list">
      <?php if (empty($openMatches)): ?>
        <div class="vs-empty">Aucun match en attente.<br>Créez le vôtre !</div>
      <?php else: foreach ($openMatches as $m): ?>
        <div class="vs-match-row">
          <div class="vs-match-info">
            👤 <?= htmlspecialchars($m['p1_name']) ?>
            <span class="dur-badge"><?= (int)$m['max_days'] ?> j</span>
            <small>Créé le <?= date('d/m H:i', strtotime($m['created_at'])) ?></small>
          </div>
          <button class="btn primary" style="font-size:12px;padding:7px 16px"
            onclick="joinMatch(<?= (int)$m['id'] ?>)">
            Rejoindre
          </button>
        </div>
      <?php endforeach; endif; ?>
    </div>

    <div id="vs-message" style="min-height:24px;font-size:12px;text-align:center;color:#4a7fa5;margin-top:12px"></div>
  </div>

</div>

<script>
let _selectedDuration = 250;

function selectDuration(days, btn) {
  _selectedDuration = days;
  document.querySelectorAll('.vs-dur-btn').forEach(b => b.classList.remove('selected'));
  btn.classList.add('selected');
}

async function vsApi(data) {
  const resp = await fetch('/api/versus.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    credentials: 'same-origin',
    body: JSON.stringify(data),
  });
  return resp.json();
}

async function createMatch() {
  setMsg('Création du match…');
  const r = await vsApi({ action: 'create', max_days: _selectedDuration });
  if (r.success) {
    window.location.href = '/views/versus_waiting.php';
  } else {
    setMsg('❌ ' + (r.message || 'Erreur'));
  }
}

async function joinMatch(matchId) {
  setMsg('Connexion au match…');
  const r = await vsApi({ action: 'join', match_id: matchId });
  if (r.success) {
    window.location.href = '/views/versus.php';
  } else {
    setMsg('❌ ' + (r.message || 'Erreur'));
  }
}

function reconnect(gameId, status) {
  // Restaure le game_id en session via l'API puis redirige
  fetch('/api/versus.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    credentials: 'same-origin',
    body: JSON.stringify({ action: 'reconnect' }),
  }).then(r => r.json()).then(d => {
    if (d.success) {
      window.location.href = d.status === 'waiting' ? '/views/versus_waiting.php' : '/views/versus.php';
    } else {
      setMsg('❌ Impossible de reprendre la partie.');
    }
  });
}

// Auto-join via ?join=ID dans l'URL
const urlJoin = new URLSearchParams(location.search).get('join');
if (urlJoin) joinMatch(parseInt(urlJoin));

// Rafraîchissement de la liste toutes les 8s
async function refreshList() {
  try {
    const r = await vsApi({ action: 'list' });
    if (!r.success) return;
    const list = document.getElementById('match-list');
    if (!list) return;
    if (!r.matches || !r.matches.length) {
      list.innerHTML = '<div class="vs-empty">Aucun match en attente.<br>Créez le vôtre !</div>';
      return;
    }
    list.innerHTML = r.matches.map(m => `
      <div class="vs-match-row">
        <div class="vs-match-info">
          👤 ${m.p1_name}
          <span class="dur-badge">${m.max_days} j</span>
          <small>Créé le ${formatDate(m.created_at)}</small>
        </div>
        <button class="btn primary" style="font-size:12px;padding:7px 16px"
          onclick="joinMatch(${m.id})">Rejoindre</button>
      </div>`).join('');
  } catch (_) {}
}

function formatDate(str) {
  const d = new Date(str.replace(' ', 'T'));
  return d.toLocaleDateString('fr-FR', { day:'2-digit', month:'2-digit' })
       + ' ' + d.toLocaleTimeString('fr-FR', { hour:'2-digit', minute:'2-digit' });
}

setInterval(refreshList, 8000);

function setMsg(msg) {
  document.getElementById('vs-message').textContent = msg;
}
</script>
</body>
</html>
