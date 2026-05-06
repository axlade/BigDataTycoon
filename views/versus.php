<?php
/**
 * views/versus.php — Page de jeu mode versus
 */

session_start();

require_once dirname(__DIR__) . '/config/db.php';
require_once dirname(__DIR__) . '/src/Game.php';
require_once dirname(__DIR__) . '/src/Versus.php';

if (empty($_SESSION['user_id'])) {
    header('Location: /views/login.php');
    exit;
}

// Charge l'utilisateur
$db    = getDB();
$uStmt = $db->prepare('SELECT username FROM users WHERE id = ?');
$uStmt->execute([(int)$_SESSION['user_id']]);
$user  = $uStmt->fetch();
if (!$user) { session_destroy(); header('Location: /views/login.php'); exit; }

// Vérifie que le jeu en session est un jeu versus
$gameId = (int)($_SESSION['game_id'] ?? 0);
if (!$gameId) { header('Location: /views/versus_lobby.php'); exit; }

$gStmt = $db->prepare('SELECT versus_match_id FROM games WHERE id = ? AND user_id = ?');
$gStmt->execute([$gameId, (int)$_SESSION['user_id']]);
$gameRow = $gStmt->fetch();
if (!$gameRow || !$gameRow['versus_match_id']) {
    header('Location: /views/versus_lobby.php');
    exit;
}

$matchId     = (int)$gameRow['versus_match_id'];
$matchStatus = Versus::getMatchStatus($gameId);
$opponentName = $matchStatus['opponent']['username'] ?? null;
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>BigDataTycoon — Versus</title>
<link href="https://fonts.googleapis.com/css2?family=Oxanium:wght@400;600;700;800&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="/assets/css/game.css?v=22">
<link rel="stylesheet" href="/assets/css/lobby.css?v=6">
</head>
<body>

<!-- HELP OVERLAY (accessible via ?, masqué au démarrage en versus) -->
<div id="help-overlay" style="display:none">
  <div id="help-box">
    <h1>BigDataTycoon — VERSUS</h1>
    <p style="color:#4a7fa5;margin-bottom:12px">Affrontez votre adversaire en 250 jours !</p>
    <ul>
      <li>⚔️ <b>Versus:</b> la partie dure exactement <b>250 jours</b></li>
      <li>🎯 <b>Malus:</b> envoyez des attaques à votre adversaire via le panneau ⚔️</li>
      <li>📊 <b>Score:</b> Finances · Réputation · Clients · Recherche</li>
      <li>🏆 <b>Victoire:</b> le meilleur score à J250 gagne</li>
    </ul>
    <div class="hint">💡 Même règles que le solo — construisez vite et sabotez l'adversaire !</div>
    <div class="hint">⌨️ WASD / Flèches = caméra | Clic droit / Échap = annuler</div>
    <button class="btn primary" style="margin-top:16px;font-size:14px;padding:12px;letter-spacing:1px" onclick="document.getElementById('help-overlay').style.display='none'">▶ JOUER</button>
  </div>
</div>

<!-- TOP BAR -->
<div id="topbar">
  <div class="topbar-brand"></div>
  <div class="stat"><span class="stat-label">💰</span><span class="stat-value good" id="stat-money">$100,000</span></div>
  <div class="stat"><span class="stat-label">📅</span><span class="stat-value" id="stat-day">Jour 1</span></div>
  <div class="stat"><span class="stat-label">⚡</span><span class="stat-value" id="stat-power">0/0 kW</span></div>
  <div class="stat"><span class="stat-label">💾</span><span class="stat-value" id="stat-cap">0/0 UC</span></div>
  <div class="stat"><span class="stat-label">👥</span><span class="stat-value" id="stat-emp">0</span></div>
  <div class="stat"><span class="stat-label">📋</span><span class="stat-value" id="stat-cont">0</span></div>
  <div class="stat"><span class="stat-label">⭐</span><span class="stat-value" id="stat-rep">50/100</span></div>
  <div class="stat"><span class="stat-label">📈</span><span class="stat-value good" id="stat-net">+$0/j</span></div>
  <div class="stat" style="border-right:none"><span class="stat-label">🔬</span><span class="stat-value" id="stat-rp" style="color:#a78bfa">0 RP</span></div>
  <div id="topbar-user">
    <span class="user-badge">👤 <?= htmlspecialchars($user['username']) ?></span>
    <div id="speed-controls">
      <button class="speed-btn active" style="cursor:default;opacity:.6" title="Vitesse fixée à 1x en versus">1x 🔒</button>
      <button class="speed-btn" style="margin-left:6px" onclick="document.getElementById('help-overlay').style.display='flex'">?</button>
      <button class="speed-btn" style="margin-left:4px" id="btn-mute" onclick="toggleMusic()" title="Musique">🔊</button>
      <button class="speed-btn" style="margin-left:4px;color:#e74c3c" onclick="leaveVersus()">⏻</button>
    </div>
  </div>
</div>

<audio id="bg-music" src="/assets/song/Song.mp3" loop preload="auto"></audio>

<!-- VERSUS PANEL -->
<div id="versus-panel">
  <div id="vp-tab" onclick="toggleVersusPanel()">⚔️</div>
  <div id="vp-header">⚔️ VERSUS · Jour <span id="vp-day">1</span>/<span id="vp-maxdays"><?= (int)($matchStatus['max_days'] ?? 250) ?></span></div>
  <div id="vp-day-bar"><div id="vp-day-fill" style="width:0%"></div></div>

  <!-- Scores -->
  <div id="vp-scores">
    <div class="vp-score-col">
      <div class="vp-score-name">Vous</div>
      <div class="vp-score-val" id="vp-my-score">0</div>
    </div>
    <div class="vp-score-col">
      <div class="vp-score-name" id="vp-opp-name"><?= htmlspecialchars($opponentName ?? '…') ?></div>
      <div class="vp-score-val" id="vp-opp-score">0</div>
    </div>
  </div>

  <!-- Opponent quick stats -->
  <div id="vp-opp-stats">
    <div>💰 <b id="vp-opp-money">—</b></div>
    <div>⭐ <b id="vp-opp-rep">—</b></div>
    <div>🖥️ <b id="vp-opp-srv">—</b> serveurs</div>
    <div>🤝 <b id="vp-opp-cli">—</b> clients</div>
  </div>

  <!-- Malus buttons -->
  <div id="vp-malus">
    <div class="vp-malus-title">⚡ ATTAQUES</div>
    <div class="vp-malus-grid" id="vp-malus-grid"></div>
  </div>

  <!-- Indicateur déconnexion adversaire -->
  <div id="vp-opp-offline" class="vp-opp-offline" style="display:none">⚠️ Adversaire déconnecté</div>

  <!-- Waiting message (hidden when active) -->
  <div id="vp-waiting" style="display:none">
    <b>En attente d'adversaire…</b>
    Partagez l'ID du match à un ami.<br>
    La partie continue en solo en attendant.
  </div>
</div>

<!-- MAIN -->
<div id="main">
  <canvas id="gameCanvas"></canvas>
  <div id="room-popup" style="display:none"></div>
  <div id="mode-hud">
    <button class="mode-btn active-mode" id="mbtn-select"   onclick="setMode('select')">👆</button>
    <button class="mode-btn"             id="mbtn-demolish" onclick="setMode('demolish')">🗑️</button>
  </div>

  <!-- Bottom nav -->
  <div id="bottom-nav">
    <button class="nav-btn" id="nav-build"       onclick="openPanel('build')">      <span class="nav-icon">🏗️</span>Construire</button>
    <button class="nav-btn" id="nav-servers"     onclick="openPanel('servers')">    <span class="nav-icon">🖥️</span>Serveurs</button>
    <button class="nav-btn" id="nav-employees"   onclick="openPanel('employees')">  <span class="nav-icon">👥</span>Équipe</button>
    <button class="nav-btn" id="nav-clients"     onclick="openPanel('clients')">    <span class="nav-icon">🤝</span>Clients</button>
    <button class="nav-btn" id="nav-finance"     onclick="openPanel('finance')">    <span class="nav-icon">🏦</span>Finance</button>
    <button class="nav-btn" id="nav-research"    onclick="openPanel('research')">   <span class="nav-icon">🔬</span>R&D</button>
    <button class="nav-btn" id="nav-competitors" onclick="openPanel('competitors')"><span class="nav-icon">⚔️</span>Rivaux</button>
  </div>
</div>

<!-- PANEL DRAWER -->
<div id="panel-overlay" onclick="handleOverlayClick(event)">
  <div id="panel-drawer">
    <div id="panel-drawer-header">
      <div id="panel-drawer-title">Panel</div>
      <button id="panel-drawer-close" onclick="closePanel()">✕</button>
    </div>
    <div id="panel-content"></div>
  </div>
</div>

<!-- NOTIFICATIONS -->
<div id="notifications"></div>

<!-- MODAL CONFIRM -->
<div id="modal-overlay">
  <div id="modal">
    <h2 id="modal-title"></h2>
    <div id="modal-body"></div>
    <div class="modal-actions">
      <button class="btn" onclick="closeModal()">Annuler</button>
      <button class="btn primary" id="modal-confirm">Confirmer</button>
    </div>
  </div>
</div>

<!-- MINI-JEU DÉFENSE -->
<div id="minigame-overlay">
  <div id="minigame-box">
    <div id="minigame-title">🛡️ Défense</div>
    <div id="minigame-sub">Cliquez les chiffres dans l'ordre croissant pour bloquer l'attaque !</div>
    <div id="minigame-timer-bar"><div id="minigame-timer-fill" style="width:100%"></div></div>
    <div id="minigame-grid"></div>
    <button id="minigame-skip" onclick="closeMinigame()">Ignorer (subir l'attaque)</button>
  </div>
</div>

<!-- COUNTDOWN OVERLAY -->
<div id="versus-countdown-overlay" style="display:none">
  <div id="versus-countdown-box">
    <div style="font-size:52px;margin-bottom:12px">⚔️</div>
    <h1 style="font-family:'Oxanium',sans-serif;font-weight:800;font-size:22px;letter-spacing:2px;margin:0 0 6px;color:#1a2d42">LES DEUX JOUEURS SONT PRÊTS</h1>
    <p style="color:#4a7fa5;font-size:12px;margin:0 0 20px">La partie commence dans</p>
    <div id="versus-countdown-num" style="font-family:'Oxanium',sans-serif;font-weight:800;font-size:72px;color:#2f80ed;line-height:1">30</div>
    <div style="color:#4a7fa5;font-size:11px;margin-top:6px;letter-spacing:1px">SECONDES</div>
    <div id="versus-countdown-opp" style="margin-top:18px;font-size:12px;color:#4a7fa5">Adversaire : <b style="color:#1a2d42"><?= htmlspecialchars($opponentName ?? '…') ?></b></div>
  </div>
</div>

<!-- VERSUS END OVERLAY -->
<div id="versus-end-overlay">
  <div id="versus-end-box">
    <div id="versus-end-icon"></div>
    <h1 id="versus-end-title"></h1>
    <p id="versus-end-sub"></p>
    <div id="versus-end-scores"></div>
    <button class="btn primary" style="font-size:14px;padding:12px 28px;letter-spacing:1px" onclick="leaveVersus()">🏠 Retour au Lobby</button>
  </div>
</div>

<!-- SCRIPTS -->
<script>
const VERSUS_CONFIG = <?= json_encode([
    'match_id'      => $matchId,
    'my_username'   => $user['username'],
    'match_status'  => $matchStatus['match_status'] ?? 'waiting',
    'opponent_name' => $opponentName,
]) ?>;
</script>
<script src="/assets/js/constants.js?v=22"></script>
<script src="/assets/js/api.js?v=20"></script>
<script src="/assets/js/ui.js?v=22"></script>
<script src="/assets/js/game.js?v=18"></script>
<script src="/assets/js/versus.js?v=16"></script>
<script>
function leaveVersus() {
  window.location.href = '/views/lobby.php';
}
</script>
<script>
(function() {
  const music = document.getElementById('bg-music');
  const btn   = document.getElementById('btn-mute');
  music.volume = 0.35;

  function updateBtn() {
    btn.textContent = music.muted ? '🔇' : '🔊';
  }

  window.toggleMusic = function() {
    music.muted = !music.muted;
    if (!music.muted && music.paused) music.play().catch(() => {});
    updateBtn();
  };

  music.play().catch(() => {});
  document.addEventListener('click', function startOnClick() {
    if (music.paused && !music.muted) music.play().catch(() => {});
    document.removeEventListener('click', startOnClick);
  }, { once: true });
})();
</script>
</body>
</html>
