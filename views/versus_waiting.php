<?php
/**
 * views/versus_waiting.php — Salle d'attente avant le début de la partie
 */

session_start();
if (empty($_SESSION['user_id'])) {
    header('Location: /views/login.php');
    exit;
}

require_once dirname(__DIR__) . '/config/db.php';
require_once dirname(__DIR__) . '/src/Versus.php';

$userId  = (int)$_SESSION['user_id'];
$gameId  = (int)($_SESSION['game_id'] ?? 0);

if (!$gameId) { header('Location: /views/versus_lobby.php'); exit; }

$db     = getDB();
$gStmt  = $db->prepare('SELECT versus_match_id FROM games WHERE id = ? AND user_id = ?');
$gStmt->execute([$gameId, $userId]);
$gRow   = $gStmt->fetch();
if (!$gRow || !$gRow['versus_match_id']) {
    header('Location: /views/versus_lobby.php');
    exit;
}

$matchId    = (int)$gRow['versus_match_id'];
$mStmt      = $db->prepare('SELECT vm.*, u.username AS p1_name FROM versus_matches vm JOIN users u ON vm.player1_id = u.id WHERE vm.id = ?');
$mStmt->execute([$matchId]);
$match      = $mStmt->fetch();

// Si le match est déjà actif ou terminé → aller directement au jeu
if ($match && $match['status'] !== 'waiting') {
    header('Location: /views/versus.php');
    exit;
}

$joinUrl = 'http://' . $_SERVER['HTTP_HOST'] . '/views/versus_lobby.php?join=' . $matchId;
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>BigDataTycoon — En attente…</title>
<link href="https://fonts.googleapis.com/css2?family=Oxanium:wght@400;600;700;800&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="/assets/css/lobby.css">
<style>
.waiting-box {
  background: rgba(247,251,255,0.97);
  border: 1.5px solid rgba(180,210,248,0.9);
  border-radius: 24px;
  padding: 48px 52px;
  text-align: center;
  min-width: 380px;
  max-width: 480px;
  box-shadow: 0 12px 40px rgba(30,80,180,0.12), inset 0 1px 0 rgba(255,255,255,0.9);
  z-index: 1;
}
.waiting-anim {
  font-size: 56px;
  animation: pulse 1.4s ease-in-out infinite;
  display: block;
  margin-bottom: 20px;
}
@keyframes pulse {
  0%,100% { transform: scale(1); opacity:1; }
  50%      { transform: scale(1.12); opacity:.7; }
}
.waiting-title {
  font-family: 'Oxanium', sans-serif; font-weight: 800; font-size: 24px;
  color: #1a2d42; letter-spacing: 2px; margin-bottom: 8px;
}
.waiting-sub { font-size: 13px; color: #4a7fa5; margin-bottom: 28px; }
.match-badge {
  display: inline-block; background: rgba(47,128,237,0.08);
  border: 1.5px solid rgba(47,128,237,0.2); border-radius: 12px;
  padding: 10px 20px; margin-bottom: 24px;
  font-family: 'Oxanium', sans-serif; font-size: 13px; color: #2563b0;
}
.match-badge b { font-size: 18px; display: block; }
.invite-label { font-size: 11px; color: #4a7fa5; margin-bottom: 8px; font-weight: 600; letter-spacing: 1px; }
.invite-row {
  display: flex; gap: 8px; margin-bottom: 24px;
}
.invite-input {
  flex: 1; background: rgba(240,247,255,0.9); border: 1.5px solid rgba(180,210,248,0.8);
  border-radius: 10px; padding: 10px 14px; font-size: 11px; color: #1a2d42;
  font-family: 'Oxanium', sans-serif; outline: none;
}
.copy-btn {
  background: rgba(47,128,237,0.1); border: 1.5px solid rgba(47,128,237,0.3);
  border-radius: 10px; padding: 10px 14px; cursor: pointer;
  font-size: 12px; color: #2563b0; white-space: nowrap; transition: all 0.15s;
}
.copy-btn:hover { background: rgba(47,128,237,0.2); }
.dots { display: inline-block; width: 24px; text-align: left; }
</style>
</head>
<body>
<div class="lobby-page">
  <div class="waiting-box">
    <span class="waiting-anim">⚔️</span>
    <div class="waiting-title">SALLE D'ATTENTE</div>
    <p class="waiting-sub">En attente d'un adversaire<span class="dots" id="dots">…</span></p>

    <div class="match-badge">
      Match ID
      <b>#<?= $matchId ?></b>
    </div>

    <div class="invite-label">LIEN D'INVITATION</div>
    <div class="invite-row">
      <input class="invite-input" type="text" value="<?= htmlspecialchars($joinUrl) ?>" readonly id="invite-url">
      <button class="copy-btn" onclick="copyLink()">📋 Copier</button>
    </div>

    <button class="btn" style="font-size:12px;padding:10px 24px;color:#c0392b;border-color:rgba(192,57,43,0.3)"
      onclick="cancelMatch()">✕ Annuler le match</button>
  </div>
</div>

<script>
// Animation des points
let dotState = 0;
setInterval(() => {
  dotState = (dotState + 1) % 4;
  document.getElementById('dots').textContent = '.'.repeat(dotState) || '…';
}, 500);

// Polling toutes les 2s
setInterval(async () => {
  try {
    const r = await fetch('/api/versus.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      credentials: 'same-origin',
      body: JSON.stringify({ action: 'status' }),
    });
    const d = await r.json();
    if (d.match_status === 'active') {
      window.location.href = '/views/versus.php';
    }
  } catch (e) {}
}, 2000);

function copyLink() {
  const el = document.getElementById('invite-url');
  el.select();
  document.execCommand('copy');
  const btn = event.target;
  btn.textContent = '✅ Copié !';
  setTimeout(() => { btn.textContent = '📋 Copier'; }, 2000);
}

async function cancelMatch() {
  await fetch('/api/versus.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    credentials: 'same-origin',
    body: JSON.stringify({ action: 'cancel_waiting' }),
  });
  window.location.href = '/views/versus_lobby.php';
}
</script>
</body>
</html>
