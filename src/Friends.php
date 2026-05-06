<?php
/**
 * src/Friends.php — Système d'amis
 */

require_once __DIR__ . '/../config/db.php';

class Friends
{
    // ── Envoyer une demande ───────────────────────────────────────
    public static function send(int $userId, string $targetUsername): array
    {
        $db = getDB();

        $target = $db->prepare('SELECT id FROM users WHERE username = ?');
        $target->execute([$targetUsername]);
        $targetUser = $target->fetch();

        if (!$targetUser) {
            return ['success' => false, 'message' => "Joueur « $targetUsername » introuvable."];
        }
        $targetId = (int)$targetUser['id'];

        if ($targetId === $userId) {
            return ['success' => false, 'message' => 'Vous ne pouvez pas vous ajouter vous-même.'];
        }

        // Vérifier si une relation existe déjà dans un sens ou l'autre
        $check = $db->prepare(
            'SELECT id, status FROM friendships
             WHERE (requester_id = ? AND addressee_id = ?)
                OR (requester_id = ? AND addressee_id = ?)'
        );
        $check->execute([$userId, $targetId, $targetId, $userId]);
        $existing = $check->fetch();

        if ($existing) {
            if ($existing['status'] === 'accepted') {
                return ['success' => false, 'message' => 'Vous êtes déjà amis.'];
            }
            return ['success' => false, 'message' => 'Une demande est déjà en attente.'];
        }

        $db->prepare('INSERT INTO friendships (requester_id, addressee_id) VALUES (?, ?)')
           ->execute([$userId, $targetId]);

        return ['success' => true, 'message' => "Demande envoyée à $targetUsername !"];
    }

    // ── Accepter une demande ──────────────────────────────────────
    public static function accept(int $userId, int $friendshipId): array
    {
        $db   = getDB();
        $stmt = $db->prepare(
            'UPDATE friendships SET status = "accepted"
             WHERE id = ? AND addressee_id = ? AND status = "pending"'
        );
        $stmt->execute([$friendshipId, $userId]);

        if ($stmt->rowCount() === 0) {
            return ['success' => false, 'message' => 'Demande introuvable.'];
        }
        return ['success' => true, 'message' => 'Ami accepté !'];
    }

    // ── Refuser / annuler une demande ─────────────────────────────
    public static function decline(int $userId, int $friendshipId): array
    {
        $db = getDB();
        $db->prepare(
            'DELETE FROM friendships
             WHERE id = ? AND (addressee_id = ? OR requester_id = ?)'
        )->execute([$friendshipId, $userId, $userId]);

        return ['success' => true, 'message' => 'Demande refusée.'];
    }

    // ── Supprimer un ami ──────────────────────────────────────────
    public static function remove(int $userId, int $friendId): array
    {
        $db = getDB();
        $db->prepare(
            'DELETE FROM friendships
             WHERE status = "accepted"
               AND ((requester_id = ? AND addressee_id = ?)
                 OR (requester_id = ? AND addressee_id = ?))'
        )->execute([$userId, $friendId, $friendId, $userId]);

        return ['success' => true, 'message' => 'Ami retiré.'];
    }

    // ── Récupérer la liste complète ───────────────────────────────
    public static function getAll(int $userId): array
    {
        $db = getDB();

        // Amis acceptés
        $stmt = $db->prepare(
            'SELECT
               f.id AS fid,
               u.id, u.username, u.last_activity
             FROM friendships f
             JOIN users u ON u.id = IF(f.requester_id = :uid, f.addressee_id, f.requester_id)
             WHERE f.status = "accepted"
               AND (f.requester_id = :uid2 OR f.addressee_id = :uid3)
             ORDER BY u.username'
        );
        $stmt->execute([':uid' => $userId, ':uid2' => $userId, ':uid3' => $userId]);
        $friends = $stmt->fetchAll();

        // Demandes reçues en attente
        $stmt2 = $db->prepare(
            'SELECT f.id AS fid, u.id, u.username
             FROM friendships f
             JOIN users u ON u.id = f.requester_id
             WHERE f.addressee_id = ? AND f.status = "pending"
             ORDER BY f.created_at DESC'
        );
        $stmt2->execute([$userId]);
        $pending = $stmt2->fetchAll();

        // Demandes envoyées en attente
        $stmt3 = $db->prepare(
            'SELECT f.id AS fid, u.id, u.username
             FROM friendships f
             JOIN users u ON u.id = f.addressee_id
             WHERE f.requester_id = ? AND f.status = "pending"
             ORDER BY f.created_at DESC'
        );
        $stmt3->execute([$userId]);
        $sent = $stmt3->fetchAll();

        $threshold = date('Y-m-d H:i:s', time() - 45); // en ligne si actif dans les 45 s

        return [
            'success' => true,
            'friends' => array_map(fn($f) => [
                'fid'      => (int)$f['fid'],
                'id'       => (int)$f['id'],
                'username' => $f['username'],
                'online'   => $f['last_activity'] && $f['last_activity'] > $threshold,
            ], $friends),
            'pending' => array_map(fn($f) => [
                'fid'      => (int)$f['fid'],
                'id'       => (int)$f['id'],
                'username' => $f['username'],
            ], $pending),
            'sent' => array_map(fn($f) => [
                'fid'      => (int)$f['fid'],
                'id'       => (int)$f['id'],
                'username' => $f['username'],
            ], $sent),
        ];
    }

    // ── Mettre à jour le statut en ligne ─────────────────────────
    public static function touch(int $userId): void
    {
        getDB()->prepare('UPDATE users SET last_activity = NOW() WHERE id = ?')
               ->execute([$userId]);
    }

    // ── Table versus_invites (créée si absente) ───────────────────
    private static function _ensureInvitesTable(): void
    {
        static $checked = false;
        if ($checked) return;
        $checked = true;
        getDB()->exec(
            'CREATE TABLE IF NOT EXISTS `versus_invites` (
               `id`           INT(11)      NOT NULL AUTO_INCREMENT,
               `from_user_id` INT(11)      NOT NULL,
               `to_user_id`   INT(11)      NOT NULL,
               `match_id`     INT(11)      NOT NULL,
               `status`       ENUM("pending","accepted","declined","expired") NOT NULL DEFAULT "pending",
               `created_at`   TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
               PRIMARY KEY (`id`),
               KEY `idx_to_user` (`to_user_id`, `status`)
             ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci'
        );
    }

    // ── Envoyer une invitation Versus ─────────────────────────────
    public static function sendVersusInvite(int $fromUserId, int $toUserId, int $matchId): array
    {
        self::_ensureInvitesTable();
        $db = getDB();

        // Expire les invitations précédentes de cet expéditeur
        $db->prepare(
            'UPDATE versus_invites SET status = "expired"
             WHERE from_user_id = ? AND status = "pending"'
        )->execute([$fromUserId]);

        $db->prepare(
            'INSERT INTO versus_invites (from_user_id, to_user_id, match_id) VALUES (?, ?, ?)'
        )->execute([$fromUserId, $toUserId, $matchId]);

        return ['success' => true, 'message' => 'Invitation envoyée !'];
    }

    // ── Récupérer les invitations Versus reçues ───────────────────
    public static function getPendingInvites(int $userId): array
    {
        self::_ensureInvitesTable();
        $db = getDB();

        // Expire les invitations > 5 min
        $db->prepare(
            'UPDATE versus_invites SET status = "expired"
             WHERE to_user_id = ? AND status = "pending"
               AND created_at < DATE_SUB(NOW(), INTERVAL 5 MINUTE)'
        )->execute([$userId]);

        // Joint versus_matches pour ne retourner que les matches encore en attente
        $stmt = $db->prepare(
            'SELECT vi.id, vi.match_id, vi.created_at, u.username AS from_username
             FROM versus_invites vi
             JOIN users u ON vi.from_user_id = u.id
             JOIN versus_matches vm ON vi.match_id = vm.id AND vm.status = "waiting"
             WHERE vi.to_user_id = ? AND vi.status = "pending"
             ORDER BY vi.created_at DESC'
        );
        $stmt->execute([$userId]);

        return array_map(fn($r) => [
            'id'            => (int)$r['id'],
            'match_id'      => (int)$r['match_id'],
            'from_username' => $r['from_username'],
            'created_at'    => $r['created_at'],
        ], $stmt->fetchAll(PDO::FETCH_ASSOC) ?: []);
    }

    // ── Décliner une invitation Versus ────────────────────────────
    public static function declineVersusInvite(int $userId, int $inviteId): array
    {
        self::_ensureInvitesTable();
        getDB()->prepare(
            'UPDATE versus_invites SET status = "declined"
             WHERE id = ? AND to_user_id = ?'
        )->execute([$inviteId, $userId]);

        return ['success' => true, 'message' => 'Invitation refusée.'];
    }
}
