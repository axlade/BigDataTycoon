<?php
/** api/auth.php — POST: login / register / logout / 2FA / Google */

require_once __DIR__ . '/init.php';
require_once dirname(__DIR__) . '/src/Auth.php';

$body   = getBody();
$action = $body['action'] ?? '';

switch ($action) {

    // ── Inscription ───────────────────────────────────────────────
    case 'register':
        if (empty($body['gdpr_consent']) || empty($body['age_consent'])) {
            jsonResponse(['success' => false, 'message' => 'Vous devez accepter les conditions et confirmer votre âge.']);
            break;
        }
        $ip     = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? '';
        $result = Auth::register(
            trim($body['username'] ?? ''),
            trim($body['email']    ?? ''),
            $body['password']      ?? '',
            (string)$ip
        );
        if ($result['success']) {
            $_SESSION['user_id'] = $result['user_id'];
            unset($_SESSION['game_id']);
        }
        jsonResponse($result);
        break;

    // ── Connexion ─────────────────────────────────────────────────
    case 'login':
        $result = Auth::login(
            trim($body['username'] ?? ''),
            $body['password']      ?? ''
        );
        if ($result['success'] && empty($result['requires_2fa'])) {
            $_SESSION['user_id'] = $result['user_id'];
            unset($_SESSION['game_id']);
        }
        jsonResponse($result);
        break;

    // ── Vérification code 2FA (étape 2 de la connexion) ──────────
    case 'verify_2fa':
        $result = Auth::verify2fa(trim($body['code'] ?? ''));
        if ($result['success']) {
            $_SESSION['user_id'] = $result['user_id'];
            unset($_SESSION['game_id']);
        }
        jsonResponse($result);
        break;

    // ── Initialiser la configuration 2FA ─────────────────────────
    case 'setup_2fa':
        if (empty($_SESSION['user_id'])) { jsonResponse(['success' => false, 'message' => 'Non authentifié.'], 401); break; }
        jsonResponse(Auth::setupTotp((int)$_SESSION['user_id']));
        break;

    // ── Activer la 2FA (confirmer le premier code) ────────────────
    case 'enable_2fa':
        if (empty($_SESSION['user_id'])) { jsonResponse(['success' => false, 'message' => 'Non authentifié.'], 401); break; }
        jsonResponse(Auth::enableTotp((int)$_SESSION['user_id'], trim($body['code'] ?? '')));
        break;

    // ── Désactiver la 2FA ─────────────────────────────────────────
    case 'disable_2fa':
        if (empty($_SESSION['user_id'])) { jsonResponse(['success' => false, 'message' => 'Non authentifié.'], 401); break; }
        jsonResponse(Auth::disableTotp((int)$_SESSION['user_id'], trim($body['code'] ?? '')));
        break;

    // ── Déconnexion ───────────────────────────────────────────────
    case 'logout':
        session_destroy();
        jsonResponse(['success' => true]);
        break;

    default:
        jsonResponse(['success' => false, 'message' => 'Action inconnue.'], 400);
}
