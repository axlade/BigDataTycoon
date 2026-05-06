<?php
/**
 * index.php — Point d'entrée principal
 * Redirige vers la page de login si non authentifié,
 * sinon affiche le jeu.
 */

session_start();

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/src/Game.php';

// Authentification
if (empty($_SESSION['user_id'])) {
    header('Location: /views/login.php');
    exit;
}

// Charge les infos utilisateur
$db     = getDB();
$uStmt  = $db->prepare('SELECT username FROM users WHERE id = ?');
$uStmt->execute([(int)$_SESSION['user_id']]);
$user   = $uStmt->fetch();
if (!$user) {
    session_destroy();
    header('Location: /views/login.php');
    exit;
}

// Force le game_id sur la partie solo (pas versus)
$_SESSION['game_id'] = Game::findOrCreateSolo((int)$_SESSION['user_id']);
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>BigDataTycoon</title>
<link href="https://fonts.googleapis.com/css2?family=Oxanium:wght@400;600;700;800&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="/assets/css/game.css?v=22">
</head>
<body>

<!-- HELP OVERLAY -->
<div id="help-overlay">
  <div id="help-box">
    <h1>BigDataTycoon</h1>
    <p style="color:#4a7fa5;margin-bottom:12px">Construisez et gérez votre propre datacenter!</p>
    <ul>
      <li>🏗️ <b>Construire:</b> cliquez <b>Build</b> en bas, choisissez une salle, puis cliquez-glissez sur la grille</li>
      <li>🖥️ <b>Serveurs:</b> achetez des serveurs dans <b>Serveurs</b>, puis cliquez sur une Salle Serveur</li>
      <li>👥 <b>Employés:</b> embauchez des techniciens pour maintenir vos serveurs</li>
      <li>📋 <b>Contrats:</b> acceptez des contrats clients pour gagner de l'argent</li>
      <li>🏦 <b>Finance:</b> prenez des prêts bancaires si besoin</li>
      <li>🔬 <b>R&D:</b> construisez un Labo R&D et débloquez l'arbre technologique</li>
    </ul>
    <div class="hint">💡 Ordre recommandé: Salle Électrique → Refroidissement → Salle Serveur → Serveurs → Contrats → Labo R&D → Recherches</div>
    <div class="hint">⌨️ WASD / Flèches = caméra | Clic droit / Echap = annuler le mode</div>
    <button class="btn primary" style="margin-top:16px;font-size:14px;padding:12px;letter-spacing:1px" onclick="document.getElementById('help-overlay').style.display='none'">▶ COMMENCER</button>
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
      <button class="speed-btn" id="btn-pause" onclick="setSpeed(0)">⏸</button>
      <button class="speed-btn active" id="btn-1x" onclick="setSpeed(1)">1x</button>
      <button class="speed-btn" id="btn-2x" onclick="setSpeed(2)">2x</button>
      <button class="speed-btn" id="btn-5x" onclick="setSpeed(5)">5x</button>
      <button class="speed-btn" style="margin-left:6px" onclick="document.getElementById('help-overlay').style.display='flex'">?</button>
      <button class="speed-btn" style="margin-left:4px" id="btn-mute" onclick="toggleMusic()" title="Musique">🔊</button>
      <button class="speed-btn" style="margin-left:4px" onclick="window.location.href='/views/lobby.php'">🏠</button>
      <button class="speed-btn" style="margin-left:4px;color:#e74c3c" onclick="logout()">⏻</button>
    </div>
  </div>
</div>

<audio id="bg-music" src="/assets/song/Song.mp3" loop preload="auto"></audio>

<!-- MAIN -->
<div id="main">
  <canvas id="gameCanvas"></canvas>

  <!-- Popup contextuel de salle -->
  <div id="room-popup" style="display:none"></div>

  <!-- Mode HUD -->
  <div id="mode-hud">
    <button class="mode-btn active-mode" id="mbtn-select"  title="Sélectionner"       onclick="setMode('select')">👆</button>
    <button class="mode-btn"             id="mbtn-demolish" title="Démolir (40% remb.)" onclick="setMode('demolish')">🗑️</button>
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

<!-- GAME OVER OVERLAY -->
<div id="gameover-overlay" style="display:none">
  <div id="gameover-box">
    <div id="gameover-icon"></div>
    <h1 id="gameover-title"></h1>
    <p id="gameover-sub"></p>
    <div id="gameover-stats"></div>
    <button class="btn primary" style="font-size:15px;padding:14px 32px;letter-spacing:1px" onclick="newGame()">🔄 Nouvelle Partie</button>
  </div>
</div>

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

<!-- SCRIPTS (ordre important) -->
<script src="/assets/js/constants.js?v=22"></script>
<script src="/assets/js/api.js?v=20"></script>
<script src="/assets/js/ui.js?v=22"></script>
<script src="/assets/js/game.js?v=18"></script>
<script>
async function logout() {
  await API.logout();
  window.location.href = '/views/login.php';
}
</script>
<script>
(function() {
  const music = document.getElementById('bg-music');
  const btn   = document.getElementById('btn-mute');
  music.volume = 0.35;

  function tryPlay() {
    music.play().catch(() => {});
  }

  function updateBtn() {
    btn.textContent = music.muted ? '🔇' : '🔊';
  }

  window.toggleMusic = function() {
    music.muted = !music.muted;
    if (!music.muted && music.paused) music.play().catch(() => {});
    updateBtn();
  };

  // Tente l'autoplay ; sinon démarre au premier clic
  tryPlay();
  document.addEventListener('click', function startOnClick() {
    if (music.paused && !music.muted) music.play().catch(() => {});
    document.removeEventListener('click', startOnClick);
  }, { once: true });
})();
</script>
</body>
</html>
