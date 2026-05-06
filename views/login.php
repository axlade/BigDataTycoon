<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>BigDataTycoon — Connexion</title>
<link href="https://fonts.googleapis.com/css2?family=Oxanium:wght@400;600;700;800&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="/assets/css/game.css">
<style>
  .gdpr-notice {
    font-size:11px; color:#4a7fa5;
    background:rgba(47,128,237,0.06); border:1px solid rgba(180,210,248,0.6);
    border-radius:8px; padding:8px 12px; margin-bottom:12px; line-height:1.5;
  }
  .gdpr-check {
    display:flex; align-items:flex-start; gap:9px;
    font-size:12px; color:#2c3e50; margin-bottom:9px; cursor:pointer; line-height:1.4;
  }
  .gdpr-check input[type=checkbox] { margin-top:2px; flex-shrink:0; width:15px; height:15px; accent-color:#2f80ed; }
  .gdpr-check a { color:#2f80ed; text-decoration:underline; }
  .cookie-notice { font-size:10px; color:#7f8c8d; text-align:center; margin-top:14px; line-height:1.5; }
  .cookie-notice a { color:#4a7fa5; text-decoration:underline; }
  .pw-strength { height:3px; border-radius:3px; margin-top:4px; transition:all .3s; background:#e74c3c; }

  /* Modale politique */
  #privacy-modal { display:none; position:fixed; inset:0; z-index:9999; background:rgba(10,20,50,0.65); backdrop-filter:blur(6px); align-items:center; justify-content:center; }
  #privacy-modal.open { display:flex; }
  #privacy-box { background:rgba(247,251,255,0.98); border:1.5px solid rgba(210,228,248,0.9); border-radius:18px; padding:28px 32px; max-width:540px; width:92%; max-height:80vh; overflow-y:auto; box-shadow:0 24px 64px rgba(30,80,180,0.18); position:relative; }
  #privacy-box h2 { font-family:'Oxanium',sans-serif; font-size:16px; font-weight:800; color:#1a2d42; margin:0 0 14px; }
  #privacy-box h3 { font-family:'Oxanium',sans-serif; font-size:12px; font-weight:700; color:#2f80ed; margin:16px 0 5px; letter-spacing:.5px; }
  #privacy-box p, #privacy-box li { font-size:12px; color:#4a7fa5; line-height:1.6; margin:0 0 6px; }
  #privacy-box ul { padding-left:18px; margin:0 0 8px; }
  #privacy-box b { color:#1a2d42; }
  .privacy-close { position:absolute; top:14px; right:16px; background:rgba(200,220,245,0.4); border:1px solid rgba(200,220,245,0.7); border-radius:8px; width:30px; height:30px; cursor:pointer; font-size:14px; display:flex; align-items:center; justify-content:center; color:#4a7fa5; }
  .privacy-close:hover { background:rgba(231,76,60,0.1); color:#e74c3c; }

  /* Étape 2FA */
  .twofa-step-ui { text-align:center; }
  .twofa-step-ui h3 { font-family:'Oxanium',sans-serif; font-weight:800; color:#1a2d42; margin:0 0 6px; }
  .twofa-step-ui p  { font-size:12px; color:#4a7fa5; margin:0 0 16px; }
  #code-2fa { text-align:center; font-size:28px; letter-spacing:10px; font-family:'Oxanium',sans-serif; font-weight:700; }
</style>
</head>
<body style="overflow:auto">

<?php
// Afficher l'erreur OAuth si présente
$oauthErr = htmlspecialchars($_GET['oauth_error'] ?? '');
?>

<!-- MODALE POLITIQUE DE CONFIDENTIALITÉ -->
<div id="privacy-modal">
  <div id="privacy-box">
    <button class="privacy-close" onclick="closePrivacy()">✕</button>
    <h2>🔒 Politique de confidentialité</h2>
    <p>Dernière mise à jour : mai 2025 &nbsp;·&nbsp; <b>BigDataTycoon</b></p>
    <h3>1. DONNÉES COLLECTÉES</h3>
    <ul>
      <li><b>Pseudo</b> — identifiant public dans le jeu</li>
      <li><b>Adresse e-mail</b> — récupération de compte uniquement</li>
      <li><b>Mot de passe</b> — stocké sous forme de hachage BCrypt (jamais en clair)</li>
      <li><b>Données de jeu</b> — progression, ressources, statistiques</li>
      <li><b>Adresse IP</b> — enregistrée une fois à l'inscription comme preuve de consentement RGPD</li>
    </ul>
    <h3>2. FINALITÉ</h3>
    <ul>
      <li>Authentification et accès au jeu</li>
      <li>Sauvegarde de la progression</li>
      <li>Sécurité des comptes (2FA optionnelle)</li>
    </ul>
    <h3>3. DURÉE DE CONSERVATION</h3>
    <p>Données conservées tant que le compte est actif. Suppression après <b>24 mois</b> d'inactivité ou sur demande.</p>
    <h3>4. VOS DROITS (RGPD)</h3>
    <ul>
      <li><b>Accès</b> — consulter vos données</li>
      <li><b>Rectification</b> — corriger des informations inexactes</li>
      <li><b>Effacement</b> — supprimer votre compte et toutes vos données</li>
      <li><b>Portabilité</b> — recevoir vos données dans un format lisible</li>
      <li><b>Opposition</b> — vous opposer à un traitement</li>
    </ul>
    <p>Toute demande sera traitée sous <b>30 jours</b>.</p>
    <h3>5. COOKIES</h3>
    <p>Un <b>cookie de session strictement nécessaire</b> (PHPSESSID) maintient votre connexion. Il expire à la fermeture du navigateur. Aucun cookie publicitaire ou de traçage.</p>
    <h3>6. PARTAGE</h3>
    <p>Données <b>jamais vendues ni partagées</b> avec des tiers à des fins commerciales.</p>
    <button class="btn primary" style="margin-top:18px;font-size:13px;padding:10px 24px" onclick="closePrivacy()">✓ Compris</button>
  </div>
</div>

<div class="login-page">
  <div class="login-box">
    <img src="../bigdatatycoon.png" alt="BigDataTycoon" style="width:100%;height:auto;margin-bottom:16px">

    <!-- ── ÉTAPE 1 : Connexion / Inscription ── -->
    <div id="step-auth">
      <div class="login-tabs">
        <button class="login-tab active" id="tab-login"    onclick="switchTab('login')">Connexion</button>
        <button class="login-tab"        id="tab-register" onclick="switchTab('register')">Inscription</button>
      </div>

      <!-- Formulaire connexion -->
      <form id="form-login" onsubmit="submitLogin(event)">
        <?php if ($oauthErr): ?>
          <div style="color:#e74c3c;font-size:12px;margin-bottom:10px">⚠️ <?= $oauthErr ?></div>
        <?php endif; ?>
        <div class="form-group">
          <label class="form-label">Nom d'utilisateur</label>
          <input type="text" id="login-username" placeholder="votre_pseudo" autocomplete="username" required>
        </div>
        <div class="form-group">
          <label class="form-label">Mot de passe</label>
          <input type="password" id="login-password" placeholder="••••••••" autocomplete="current-password" required>
        </div>
        <button type="submit" class="btn primary" style="font-size:14px;padding:12px;letter-spacing:1px;margin-top:8px">▶ JOUER</button>
        <div class="cookie-notice">
          Cookie de session strictement nécessaire utilisé.<br>
          <a href="#" onclick="openPrivacy();return false">Politique de confidentialité</a>
        </div>
      </form>

      <!-- Formulaire inscription -->
      <form id="form-register" style="display:none" onsubmit="submitRegister(event)">
        <div class="form-group">
          <label class="form-label">Nom d'utilisateur <span style="color:#4a7fa5;font-size:10px">(3–50 caractères)</span></label>
          <input type="text" id="reg-username" placeholder="votre_pseudo" autocomplete="username" required minlength="3" maxlength="50">
        </div>
        <div class="form-group">
          <label class="form-label">Adresse e-mail</label>
          <input type="email" id="reg-email" placeholder="vous@exemple.com" autocomplete="email" required>
        </div>
        <div class="form-group">
          <label class="form-label">Mot de passe <span style="color:#4a7fa5;font-size:10px">(8 caractères min.)</span></label>
          <input type="password" id="reg-password" placeholder="••••••••" autocomplete="new-password" required minlength="8" oninput="checkStrength(this.value)">
          <div class="pw-strength" id="pw-strength" style="width:0"></div>
        </div>
        <div class="form-group">
          <label class="form-label">Confirmer le mot de passe</label>
          <input type="password" id="reg-confirm" placeholder="••••••••" autocomplete="new-password" required minlength="8">
        </div>
        <div class="gdpr-notice">
          <b>Données collectées :</b> pseudo, e-mail, mot de passe (hachage BCrypt), IP (preuve de consentement).<br>
          Finalité : identification et sauvegarde. Aucune donnée revendue.
        </div>
        <label class="gdpr-check">
          <input type="checkbox" id="gdpr-consent" required>
          <span>J'ai lu et j'accepte la <a href="#" onclick="openPrivacy();return false">Politique de confidentialité</a> et les conditions d'utilisation.</span>
        </label>
        <label class="gdpr-check">
          <input type="checkbox" id="age-consent" required>
          <span>Je confirme avoir <b>16 ans ou plus</b>.</span>
        </label>
        <button type="submit" class="btn primary" style="font-size:14px;padding:12px;letter-spacing:1px;margin-top:4px">✅ CRÉER MON COMPTE</button>
      </form>

      <div id="login-error" style="margin-top:10px;font-size:12px;font-weight:600"></div>
    </div>

    <!-- ── ÉTAPE 2 : Code 2FA ── -->
    <div id="step-2fa" style="display:none" class="twofa-step-ui">
      <div style="font-size:40px;margin-bottom:12px">🔐</div>
      <h3>Double authentification</h3>
      <p>Entrez le code à 6 chiffres de votre application (Google Authenticator, Authy…)</p>
      <input type="text" id="code-2fa" placeholder="000000" maxlength="6" inputmode="numeric"
             oninput="if(this.value.length===6) submit2fa()">
      <button class="btn primary" style="width:100%;margin-top:12px;font-size:14px;padding:12px" onclick="submit2fa()">✓ Valider</button>
      <button class="btn" style="width:100%;margin-top:6px;font-size:12px" onclick="cancelStep2fa()">← Retour</button>
      <div id="twofa-error" style="margin-top:10px;font-size:12px;font-weight:600;color:#e74c3c"></div>
    </div>

  </div>
</div>

<script>
function openPrivacy()  { document.getElementById('privacy-modal').classList.add('open'); }
function closePrivacy() { document.getElementById('privacy-modal').classList.remove('open'); }
document.getElementById('privacy-modal').addEventListener('click', e => { if (e.target === document.getElementById('privacy-modal')) closePrivacy(); });

function switchTab(tab) {
  document.getElementById('form-login').style.display    = tab === 'login'    ? '' : 'none';
  document.getElementById('form-register').style.display = tab === 'register' ? '' : 'none';
  document.getElementById('tab-login').classList.toggle('active',    tab === 'login');
  document.getElementById('tab-register').classList.toggle('active', tab === 'register');
  document.getElementById('login-error').textContent = '';
}

function checkStrength(pw) {
  let score = 0;
  if (pw.length >= 8)             score++;
  if (pw.length >= 12)            score++;
  if (/[A-Z]/.test(pw))           score++;
  if (/[0-9]/.test(pw))           score++;
  if (/[^A-Za-z0-9]/.test(pw))    score++;
  const pct   = (score / 5) * 100;
  const color = score <= 1 ? '#e74c3c' : score <= 3 ? '#f39c12' : '#2ecc71';
  Object.assign(document.getElementById('pw-strength').style, { width: pct + '%', background: color });
}

function showError(msg) {
  const el = document.getElementById('login-error');
  el.style.color = '#e74c3c';
  el.textContent = msg;
}
function showInfo(msg) {
  const el = document.getElementById('login-error');
  el.style.color = '#4a7fa5';
  el.textContent = msg;
}

async function apiCall(data) {
  const r = await fetch('/api/auth.php', {
    method: 'POST', credentials: 'same-origin',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(data),
  });
  return r.json();
}

async function submitLogin(e) {
  e.preventDefault();
  showInfo('Connexion en cours…');
  const r = await apiCall({
    action:   'login',
    username: document.getElementById('login-username').value.trim(),
    password: document.getElementById('login-password').value,
  });
  if (r.requires_2fa) {
    document.getElementById('step-auth').style.display = 'none';
    document.getElementById('step-2fa').style.display  = '';
    document.getElementById('code-2fa').focus();
  } else if (r.success) {
    window.location.href = '/views/lobby.php';
  } else {
    showError(r.message || 'Identifiants invalides.');
  }
}

async function submitRegister(e) {
  e.preventDefault();
  const pw  = document.getElementById('reg-password').value;
  const pw2 = document.getElementById('reg-confirm').value;
  if (pw !== pw2) { showError('Les mots de passe ne correspondent pas.'); return; }
  showInfo('Création en cours…');
  const r = await apiCall({
    action:       'register',
    username:     document.getElementById('reg-username').value.trim(),
    email:        document.getElementById('reg-email').value.trim(),
    password:     pw,
    gdpr_consent: document.getElementById('gdpr-consent').checked,
    age_consent:  document.getElementById('age-consent').checked,
  });
  if (r.success) {
    window.location.href = '/views/lobby.php';
  } else {
    showError(r.message || 'Erreur lors de la création.');
  }
}

async function submit2fa() {
  const code = document.getElementById('code-2fa').value.trim();
  if (code.length !== 6) return;
  const r = await apiCall({ action: 'verify_2fa', code });
  if (r.success) {
    window.location.href = '/views/lobby.php';
  } else {
    document.getElementById('twofa-error').textContent = r.message || 'Code invalide.';
    document.getElementById('code-2fa').value = '';
    document.getElementById('code-2fa').focus();
  }
}

function cancelStep2fa() {
  document.getElementById('step-2fa').style.display  = 'none';
  document.getElementById('step-auth').style.display = '';
  document.getElementById('login-error').textContent = '';
  document.getElementById('code-2fa').value = '';
}

</script>
</body>
</html>
