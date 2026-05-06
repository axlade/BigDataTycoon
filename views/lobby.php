<?php
/**
 * views/lobby.php — Page d'accueil après connexion
 */

session_start();
if (empty($_SESSION['user_id'])) {
    header('Location: /views/login.php');
    exit;
}

require_once dirname(__DIR__) . '/config/db.php';
require_once dirname(__DIR__) . '/src/Auth.php';

$db    = getDB();
$uStmt = $db->prepare('SELECT username, totp_enabled FROM users WHERE id = ?');
$uStmt->execute([(int)$_SESSION['user_id']]);
$user  = $uStmt->fetch();
if (!$user) {
    session_destroy();
    header('Location: /views/login.php');
    exit;
}

// Mise à jour statut en ligne
$db->prepare('UPDATE users SET last_activity = NOW() WHERE id = ?')
   ->execute([(int)$_SESSION['user_id']]);
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>BigDataTycoon — Lobby</title>
<link href="https://fonts.googleapis.com/css2?family=Oxanium:wght@400;600;700;800&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="/assets/css/lobby.css?v=7">
</head>
<body>
<div class="lobby-page">

  <!-- ── Panneau Amis ─────────────────────────────────────── -->
  <div id="friends-panel">
    <button id="fp-toggle" onclick="toggleFriends()" title="Amis">👥</button>

    <div id="fp-header">👥 AMIS</div>

    <div id="fp-add">
      <input type="text" id="fp-search" placeholder="Ajouter un joueur…" maxlength="50"
             onkeydown="if(event.key==='Enter') sendFriendRequest()">
      <button onclick="sendFriendRequest()" title="Envoyer une demande">+</button>
    </div>

    <div id="fp-msg"></div>
    <div id="fp-content"></div>
  </div>

  <!-- Lien configuration 2FA -->
  <a href="/views/2fa_setup.php" class="lobby-2fa-link" title="Configurer la double authentification">
    🔐 <?= $user['totp_enabled'] ? '2FA active' : '2FA' ?>
  </a>

  <!-- User badge + logout -->
  <div class="lobby-user">
    <span class="user-badge">👤 <?= htmlspecialchars($user['username']) ?></span>
    <button class="lobby-logout" onclick="doLogout()">⏻ Déconnexion</button>
  </div>

  <!-- Logo -->
  <div class="lobby-header">
    <div class="lobby-logo">
      <img src="../bigdatatycoon.png" alt="BigDataTycoon" style="width:450px;height:auto">
    </div>
  </div>

  <!-- Cards -->
  <div class="lobby-cards">

    <!-- SOLO -->
    <a class="lobby-card" href="/">
      <div class="lobby-card-icon"><img src="../assets/img/Solo.png" alt="SOLO" style="width:250px"></div>
      <div class="lobby-card-title">SOLO</div>
      <div class="lobby-card-desc">
        Construisez votre datacenter à votre rythme.<br>
        Gérez serveurs, clients et recherche.<br>
        Pas de limite de temps.
      </div>
      <div class="lobby-card-badge">MODE CLASSIQUE</div>
    </a>

    <!-- VERSUS -->
    <div class="lobby-card versus" onclick="goVersus()">
      <div class="lobby-card-icon"><img src="../assets/img/Versus.png" alt="VERSUS" style="width:250px"></div>
      <div class="lobby-card-title">VERSUS</div>
      <div class="lobby-card-desc">
        Affrontez un autre joueur en 1v1.<br>
        Envoyez des malus, sabotez l'adversaire.<br>
        La partie dure <b>250 jours</b> — le score décide.
      </div>
      <div class="lobby-card-badge">MULTIJOUEUR</div>
    </div>

  </div>

</div>

<script>
// ── État ──────────────────────────────────────────────────────
let fpCollapsed = false;

function toggleFriends() {
  fpCollapsed = !fpCollapsed;
  document.getElementById('friends-panel').classList.toggle('collapsed', fpCollapsed);
  document.getElementById('fp-toggle').textContent = fpCollapsed ? '👥' : '◀';
}

// ── API helper ────────────────────────────────────────────────
async function friendsApi(data) {
  const r = await fetch('/api/friends.php', {
    method: 'POST', credentials: 'same-origin',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(data),
  });
  return r.json();
}

function fpMsg(msg, ok) {
  const el = document.getElementById('fp-msg');
  el.textContent = msg;
  el.style.color = ok ? '#2ecc71' : '#e74c3c';
  if (msg) setTimeout(() => { if (el.textContent === msg) el.textContent = ''; }, 3000);
}

// ── Envoyer une demande ───────────────────────────────────────
async function sendFriendRequest() {
  const input = document.getElementById('fp-search');
  const name  = input.value.trim();
  if (!name) return;
  const r = await friendsApi({ action: 'send', username: name });
  fpMsg(r.message, r.success);
  if (r.success) { input.value = ''; loadFriends(); }
}

// ── Accepter ──────────────────────────────────────────────────
async function acceptFriend(fid) {
  const r = await friendsApi({ action: 'accept', fid });
  fpMsg(r.message, r.success);
  loadFriends();
}

// ── Refuser / annuler ─────────────────────────────────────────
async function declineFriend(fid) {
  const r = await friendsApi({ action: 'decline', fid });
  loadFriends();
}

// ── Supprimer ─────────────────────────────────────────────────
async function removeFriend(friendId) {
  if (!confirm('Retirer cet ami ?')) return;
  await friendsApi({ action: 'remove', friend_id: friendId });
  loadFriends();
}

// ── Défier en Versus (crée un match + invite l'ami) ──────────
async function challengeFriend(friendId) {
  const r = await friendsApi({ action: 'invite_versus', friend_id: friendId });
  if (r.success) {
    window.location.href = '/views/versus_waiting.php';
  } else {
    fpMsg(r.message || 'Erreur lors de l\'invitation.', false);
  }
}

// ── Rejoindre une invitation Versus ───────────────────────────
function joinInvite(matchId) {
  window.location.href = '/views/versus_lobby.php?join=' + matchId;
}

// ── Refuser une invitation Versus ─────────────────────────────
async function declineInvite(inviteId) {
  await friendsApi({ action: 'decline_invite', invite_id: inviteId });
  loadFriends();
}

// ── Charger et afficher ───────────────────────────────────────
async function loadFriends() {
  const data = await friendsApi({ action: 'list' });
  if (!data.success) return;

  const el = document.getElementById('fp-content');
  let html = '';

  // Invitations Versus reçues
  if (data.invites && data.invites.length > 0) {
    html += `<div class="fp-section fp-section-invite">⚔️ INVITATIONS (${data.invites.length})</div>`;
    data.invites.forEach(inv => {
      html += `<div class="fp-row fp-row-invite">
        <div class="fp-dot online"></div>
        <div class="fp-name">${esc(inv.from_username)}<small>Défi Versus !</small></div>
        <button class="fp-btn accept" onclick="joinInvite(${inv.match_id})" title="Rejoindre">⚔️</button>
        <button class="fp-btn decline" onclick="declineInvite(${inv.id})" title="Refuser">✕</button>
      </div>`;
    });
  }

  // Demandes d'amitié reçues
  if (data.pending.length > 0) {
    html += `<div class="fp-section">EN ATTENTE (${data.pending.length})</div>`;
    data.pending.forEach(f => {
      html += `<div class="fp-row">
        <div class="fp-dot offline"></div>
        <div class="fp-name">${esc(f.username)}<small>Demande reçue</small></div>
        <button class="fp-btn accept"  onclick="acceptFriend(${f.fid})">✓</button>
        <button class="fp-btn decline" onclick="declineFriend(${f.fid})">✕</button>
      </div>`;
    });
  }

  // Demandes envoyées
  if (data.sent.length > 0) {
    html += `<div class="fp-section">ENVOYÉES (${data.sent.length})</div>`;
    data.sent.forEach(f => {
      html += `<div class="fp-row">
        <div class="fp-dot offline"></div>
        <div class="fp-name">${esc(f.username)}<small>En attente…</small></div>
        <button class="fp-btn remove" onclick="declineFriend(${f.fid})" title="Annuler">✕</button>
      </div>`;
    });
  }

  // Amis acceptés
  html += `<div class="fp-section">AMIS (${data.friends.length})</div>`;
  if (data.friends.length === 0) {
    html += `<div class="fp-empty">Aucun ami pour l'instant.<br>Ajoutez des joueurs ci-dessus !</div>`;
  } else {
    data.friends.forEach(f => {
      const dotCls = f.online ? 'online' : 'offline';
      const status = f.online ? 'En ligne' : 'Hors ligne';
      html += `<div class="fp-row">
        <div class="fp-dot ${dotCls}"></div>
        <div class="fp-name">${esc(f.username)}<small>${status}</small></div>
        <button class="fp-btn versus" onclick="challengeFriend(${f.id})" title="Défier en Versus">⚔️</button>
        <button class="fp-btn remove" onclick="removeFriend(${f.id})" title="Retirer">✕</button>
      </div>`;
    });
  }

  el.innerHTML = html;
}

function esc(s) {
  return s.replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
}

// ── Navigation ────────────────────────────────────────────────
function goVersus() {
  window.location.href = '/views/versus_lobby.php';
}

async function doLogout() {
  await fetch('/api/auth.php', {
    method: 'POST', credentials: 'same-origin',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ action: 'logout' }),
  });
  window.location.href = '/views/login.php';
}

// ── Init ──────────────────────────────────────────────────────
loadFriends();
setInterval(loadFriends, 8000);
</script>
</body>
</html>
