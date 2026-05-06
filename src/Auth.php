<?php
/**
 * src/Auth.php — Inscription, connexion, 2FA, Google OAuth
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/Totp.php';

class Auth
{
    // ── Inscription ───────────────────────────────────────────────
    public static function register(string $username, string $email, string $password, string $ip = ''): array
    {
        if (strlen($username) < 3 || strlen($username) > 50) {
            return ['success' => false, 'message' => "Le pseudo doit contenir entre 3 et 50 caractères."];
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'message' => "Adresse e-mail invalide."];
        }
        if (strlen($password) < 8) {
            return ['success' => false, 'message' => "Le mot de passe doit contenir au moins 8 caractères."];
        }

        $db    = getDB();
        $check = $db->prepare('SELECT id FROM users WHERE username = ? OR email = ?');
        $check->execute([$username, $email]);
        if ($check->fetch()) {
            return ['success' => false, 'message' => "Nom d'utilisateur ou email déjà utilisé."];
        }

        $hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 11]);
        $stmt = $db->prepare(
            'INSERT INTO users (username, email, password_hash, gdpr_consent_at, gdpr_consent_ip)
             VALUES (?, ?, ?, NOW(), ?)'
        );
        $stmt->execute([$username, $email, $hash, $ip ?: null]);

        return ['success' => true, 'user_id' => (int)$db->lastInsertId()];
    }

    // ── Connexion ─────────────────────────────────────────────────
    public static function login(string $username, string $password): array
    {
        $db   = getDB();
        $stmt = $db->prepare('SELECT id, password_hash, totp_enabled FROM users WHERE username = ?');
        $stmt->execute([$username]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, $user['password_hash'])) {
            return ['success' => false, 'message' => 'Identifiants invalides.'];
        }

        if ($user['totp_enabled']) {
            // Stocke l'identifiant en attente — la session user_id n'est pas encore créée
            $_SESSION['2fa_pending'] = (int)$user['id'];
            return ['success' => true, 'requires_2fa' => true];
        }

        return ['success' => true, 'user_id' => (int)$user['id']];
    }

    // ── Vérification code 2FA lors de la connexion ────────────────
    public static function verify2fa(string $code): array
    {
        $pendingId = $_SESSION['2fa_pending'] ?? null;
        if (!$pendingId) {
            return ['success' => false, 'message' => 'Session expirée, reconnectez-vous.'];
        }

        $db   = getDB();
        $stmt = $db->prepare('SELECT totp_secret FROM users WHERE id = ? AND totp_enabled = 1');
        $stmt->execute([$pendingId]);
        $user = $stmt->fetch();

        if (!$user) {
            return ['success' => false, 'message' => 'Compte introuvable.'];
        }
        if (!Totp::verify($user['totp_secret'], $code)) {
            return ['success' => false, 'message' => 'Code invalide ou expiré.'];
        }

        unset($_SESSION['2fa_pending']);
        return ['success' => true, 'user_id' => (int)$pendingId];
    }

    // ── Initialisation de la configuration 2FA ────────────────────
    public static function setupTotp(int $userId): array
    {
        $db       = getDB();
        $secret   = Totp::generateSecret();
        $stmt     = $db->prepare('SELECT username FROM users WHERE id = ?');
        $stmt->execute([$userId]);
        $user     = $stmt->fetch();

        // Stocke le secret en session (pas encore activé)
        $_SESSION['totp_pending_secret'] = $secret;

        return [
            'success'    => true,
            'secret'     => $secret,
            'otpauth'    => Totp::getOtpAuthUrl($secret, $user['username']),
        ];
    }

    // ── Activation 2FA (après confirmation du premier code) ───────
    public static function enableTotp(int $userId, string $code): array
    {
        $secret = $_SESSION['totp_pending_secret'] ?? null;
        if (!$secret) {
            return ['success' => false, 'message' => 'Session expirée, recommencez la configuration.'];
        }
        if (!Totp::verify($secret, $code)) {
            return ['success' => false, 'message' => 'Code incorrect. Vérifiez votre application.'];
        }

        $db   = getDB();
        $stmt = $db->prepare('UPDATE users SET totp_secret = ?, totp_enabled = 1 WHERE id = ?');
        $stmt->execute([$secret, $userId]);
        unset($_SESSION['totp_pending_secret']);

        return ['success' => true, 'message' => 'Authentification à deux facteurs activée !'];
    }

    // ── Désactivation 2FA ─────────────────────────────────────────
    public static function disableTotp(int $userId, string $code): array
    {
        $db   = getDB();
        $stmt = $db->prepare('SELECT totp_secret FROM users WHERE id = ? AND totp_enabled = 1');
        $stmt->execute([$userId]);
        $user = $stmt->fetch();

        if (!$user) {
            return ['success' => false, 'message' => 'La 2FA n\'est pas activée sur ce compte.'];
        }
        if (!Totp::verify($user['totp_secret'], $code)) {
            return ['success' => false, 'message' => 'Code incorrect.'];
        }

        $stmt = $db->prepare('UPDATE users SET totp_secret = NULL, totp_enabled = 0 WHERE id = ?');
        $stmt->execute([$userId]);

        return ['success' => true, 'message' => 'Authentification à deux facteurs désactivée.'];
    }

    // ── Utilitaire ────────────────────────────────────────────────
    public static function getUser(int $userId): ?array
    {
        $db   = getDB();
        $stmt = $db->prepare('SELECT id, username, email, totp_enabled, created_at FROM users WHERE id = ?');
        $stmt->execute([$userId]);
        return $stmt->fetch() ?: null;
    }
}
