<?php
/**
 * views/2fa_setup.php — Configuration de l'authentification à deux facteurs
 */
session_start();
require_once dirname(__DIR__) . '/config/db.php';
require_once dirname(__DIR__) . '/src/Auth.php';

if (empty($_SESSION['user_id'])) {
    header('Location: /views/login.php'); exit;
}

$user = Auth::getUser((int)$_SESSION['user_id']);
if (!$user) { session_destroy(); header('Location: /views/login.php'); exit; }
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>BigDataTycoon — Double authentification</title>
<link href="https://fonts.googleapis.com/css2?family=Oxanium:wght@400;600;700;800&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="/assets/css/game.css">
<script src="https://cdn.jsdelivr.net/npm/qrcode@1.5.3/build/qrcode.min.js"></script>
<style>
  .twofa-box {
    max-width: 480px; margin: 60px auto; padding: 36px;
    background: rgba(247,251,255,0.97); border: 1.5px solid rgba(210,228,248,0.9);
    border-radius: 20px; box-shadow: 0 16px 48px rgba(30,80,180,0.12);
  }
  .twofa-box h1 { font-family:'Oxanium',sans-serif; font-size:20px; font-weight:800; color:#1a2d42; margin:0 0 6px; }
  .twofa-box p  { font-size:12px; color:#4a7fa5; line-height:1.6; margin:0 0 18px; }
  .twofa-step   { background:rgba(47,128,237,0.06); border:1px solid rgba(180,210,248,0.6); border-radius:12px; padding:16px 18px; margin-bottom:14px; }
  .step-num     { display:inline-flex; align-items:center; justify-content:center; width:22px; height:22px; background:#2f80ed; color:#fff; border-radius:50%; font-size:11px; font-weight:800; margin-right:8px; font-family:'Oxanium',sans-serif; }
  .step-title   { font-size:12px; font-weight:700; color:#1a2d42; }
  .step-desc    { font-size:11px; color:#4a7fa5; margin:6px 0 0 30px; line-height:1.5; }
  #qrcode       { margin:12px auto; display:flex; justify-content:center; }
  .secret-code  { font-family:'Oxanium',monospace; font-size:13px; font-weight:700; letter-spacing:3px; color:#2f80ed; background:rgba(47,128,237,0.08); border:1px solid rgba(180,210,248,0.6); border-radius:8px; padding:8px 14px; text-align:center; margin:8px 0; word-break:break-all; }
  .disable-zone { border:1px solid rgba(231,76,60,0.3); border-radius:12px; padding:16px 18px; }
  .back-link    { display:inline-block; margin-bottom:18px; font-size:12px; color:#4a7fa5; text-decoration:none; }
  .back-link:hover { color:#2f80ed; }
</style>
</head>
<body style="overflow:auto;background:linear-gradient(135deg,#e8f0fe 0%,#f0f7ff 100%);min-height:100vh">

<div class="twofa-box">
  <a href="/views/lobby.php" class="back-link">← Retour au lobby</a>
  <h1>🔐 Double authentification</h1>
  <p>Sécurisez votre compte avec une application TOTP (Google Authenticator, Authy, etc.).</p>

  <?php if ($user['totp_enabled']): ?>
  <!-- 2FA déjà activée -->
  <div style="padding:12px 16px;background:rgba(46,204,113,0.08);border:1px solid rgba(46,204,113,0.3);border-radius:10px;margin-bottom:18px">
    <span style="color:#2ecc71;font-weight:700">✓ La double authentification est activée</span><br>
    <span style="font-size:11px;color:#4a7fa5">Votre compte est protégé par TOTP.</span>
  </div>
  <div class="disable-zone">
    <div class="step-title" style="color:#e74c3c;margin-bottom:8px">⚠️ Désactiver la 2FA</div>
    <p style="font-size:11px;color:#4a7fa5;margin:0 0 10px">Entrez un code de votre application pour confirmer la désactivation.</p>
    <input type="text" id="disable-code" placeholder="000000" maxlength="6" inputmode="numeric"
           style="text-align:center;font-size:18px;letter-spacing:6px;font-family:'Oxanium',sans-serif;margin-bottom:8px">
    <button class="btn danger" style="width:100%" onclick="disable2fa()">Désactiver la 2FA</button>
  </div>

  <?php else: ?>
  <!-- Étape 1 : Générer le QR code -->
  <div class="twofa-step" id="step-generate">
    <div><span class="step-num">1</span><span class="step-title">Générer votre clé secrète</span></div>
    <div class="step-desc">Cliquez pour créer une clé unique liée à votre compte.</div>
    <button class="btn primary" style="margin-top:10px;width:100%" onclick="generateSecret()">🔑 Générer la clé</button>
  </div>

  <!-- Étape 2 : Scanner le QR code (caché au départ) -->
  <div class="twofa-step" id="step-scan" style="display:none">
    <div><span class="step-num">2</span><span class="step-title">Scanner avec votre application</span></div>
    <div class="step-desc">Scannez ce QR code avec Google Authenticator ou Authy.</div>
    <div id="qrcode"></div>
    <div class="step-desc">Ou entrez manuellement la clé :</div>
    <div class="secret-code" id="secret-display"></div>
  </div>

  <!-- Étape 3 : Confirmer le code -->
  <div class="twofa-step" id="step-confirm" style="display:none">
    <div><span class="step-num">3</span><span class="step-title">Confirmer avec un code</span></div>
    <div class="step-desc">Entrez le code à 6 chiffres affiché dans votre application pour activer la 2FA.</div>
    <input type="text" id="confirm-code" placeholder="000000" maxlength="6" inputmode="numeric"
           style="text-align:center;font-size:24px;letter-spacing:8px;font-family:'Oxanium',sans-serif;margin:12px 0 8px">
    <button class="btn primary" style="width:100%" onclick="enableTotp()">✅ Activer la double authentification</button>
  </div>
  <?php endif; ?>

  <div id="twofa-msg" style="margin-top:12px;font-size:12px;font-weight:600"></div>
</div>

<script>
async function apiCall(data) {
  const r = await fetch('/api/auth.php', {
    method: 'POST', credentials: 'same-origin',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(data),
  });
  return r.json();
}

function showMsg(msg, ok) {
  const el = document.getElementById('twofa-msg');
  el.textContent = msg;
  el.style.color = ok ? '#2ecc71' : '#e74c3c';
}

async function generateSecret() {
  const r = await apiCall({ action: 'setup_2fa' });
  if (!r.success) { showMsg(r.message, false); return; }

  document.getElementById('secret-display').textContent = r.secret;
  document.getElementById('step-scan').style.display    = '';
  document.getElementById('step-confirm').style.display = '';

  // Génère le QR code côté client (aucune donnée envoyée à un tiers)
  const container = document.getElementById('qrcode');
  container.innerHTML = '';
  QRCode.toCanvas(r.otpauth, { width: 180, margin: 2 }, function(err, canvas) {
    if (!err) container.appendChild(canvas);
  });
}

async function enableTotp() {
  const code = document.getElementById('confirm-code').value.trim();
  const r    = await apiCall({ action: 'enable_2fa', code });
  if (r.success) {
    showMsg('✓ ' + r.message, true);
    setTimeout(() => location.reload(), 1500);
  } else {
    showMsg(r.message, false);
  }
}

async function disable2fa() {
  const code = document.getElementById('disable-code').value.trim();
  const r    = await apiCall({ action: 'disable_2fa', code });
  if (r.success) {
    showMsg('✓ ' + r.message, true);
    setTimeout(() => location.reload(), 1500);
  } else {
    showMsg(r.message, false);
  }
}
</script>
</body>
</html>
