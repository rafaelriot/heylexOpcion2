<?php
// backend/models/NotificationModel.php
declare(strict_types=1);

require_once __DIR__ . '/BaseModel.php';

class NotificationModel extends BaseModel {
    private static bool $schemaChecked = false;

    public static function ensureSchema(PDO $pdo): void {
        if (self::$schemaChecked) {
            return;
        }
        self::$schemaChecked = true;
        try {
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS `appnotificaciones` (
                  `id_not` INT NOT NULL AUTO_INCREMENT,
                  `id_se` INT NOT NULL DEFAULT 0,
                  `id_u` INT NOT NULL DEFAULT 0,
                  `tipo_not` ENUM('pago','visita','lead','cuota','seguridad','sistema') NOT NULL DEFAULT 'sistema',
                  `titulo_not` VARCHAR(160) NOT NULL,
                  `mensaje_not` TEXT NOT NULL,
                  `email_destino_not` VARCHAR(180) DEFAULT NULL,
                  `canal_not` ENUM('app','email','ambos') NOT NULL DEFAULT 'ambos',
                  `estado_envio_not` ENUM('pendiente','enviado','omitido','error') NOT NULL DEFAULT 'omitido',
                  `leida_not` CHAR(1) NOT NULL DEFAULT 'n',
                  `meta_json` TEXT DEFAULT NULL,
                  `fechaalta_not` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                  PRIMARY KEY (`id_not`),
                  KEY `idx_not_user_read` (`id_u`, `leida_not`, `fechaalta_not`),
                  KEY `idx_not_comm_date` (`id_se`, `fechaalta_not`),
                  KEY `idx_not_tipo` (`tipo_not`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ");
        } catch (Throwable $e) {
            error_log('[HEYLEX NotificationModel::ensureSchema] ' . $e->getMessage());
        }
    }

    /**
     * Inserta un registro en appnotificaciones (nunca interrumpe el flujo principal).
     */
    public static function record(
        PDO $pdo,
        int $idSe,
        int $userId,
        string $type,
        string $title,
        string $message,
        ?string $email = null,
        string $channel = 'ambos',
        string $deliveryStatus = 'omitido',
        ?array $meta = null
    ): int {
        try {
            self::ensureSchema($pdo);
            $allowedTypes = ['pago', 'visita', 'lead', 'cuota', 'seguridad', 'sistema'];
            if (!in_array($type, $allowedTypes, true)) {
                $type = 'sistema';
            }
            $allowedChannels = ['app', 'email', 'ambos'];
            if (!in_array($channel, $allowedChannels, true)) {
                $channel = 'app';
            }
            $allowedStates = ['pendiente', 'enviado', 'omitido', 'error'];
            if (!in_array($deliveryStatus, $allowedStates, true)) {
                $deliveryStatus = 'omitido';
            }
            $stmt = $pdo->prepare("
                INSERT INTO appnotificaciones (
                    id_se, id_u, tipo_not, titulo_not, mensaje_not,
                    email_destino_not, canal_not, estado_envio_not, leida_not, meta_json, fechaalta_not
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'n', ?, NOW())
            ");
            $stmt->execute([
                $idSe,
                $userId,
                $type,
                mb_substr(trim($title), 0, 160),
                trim($message),
                $email !== null && $email !== '' ? mb_substr(trim($email), 0, 180) : null,
                $channel,
                $deliveryStatus,
                $meta !== null ? json_encode($meta, JSON_UNESCAPED_UNICODE) : null,
            ]);
            return (int)$pdo->lastInsertId();
        } catch (Throwable $e) {
            error_log('[HEYLEX NotificationModel::record] ' . $e->getMessage());
            return 0;
        }
    }

    /**
     * Lista notificaciones según rol (tabla `roles`: 3=GUARDIA, 4=ADMIN, 5=RESIDENTE, 6=ADMIN_GENERAL):
     * - Residente (5) / Guardia (3): estrictamente sus propias notificaciones (id_u = $userId).
     * - Admin Local (4): las propias + eventos comunitarios de su fraccionamiento (id_se = $idSe y id_u = 0, sin leads).
     * - Admin General (6): las propias + leads globales (id_u = 0 y tipo_not = 'lead') + comunidad seleccionada si se filtra.
     */
    public function listForUser(int $userId, int $role, int $idSe, int $limit = 40): array {
        $this->requireConnection();
        self::ensureSchema($this->pdo);
        $limit = max(1, min(100, $limit));

        if ($role === 5 || $role === 3) {
            $where = "id_u = :uid";
            $params = [':uid' => $userId];
        } elseif ($role === 6) {
            if ($idSe > 0) {
                $where = "(id_u = :uid OR (id_u = 0 AND (id_se = :se OR tipo_not = 'lead')))";
                $params = [':uid' => $userId, ':se' => $idSe];
            } else {
                $where = "(id_u = :uid OR id_u = 0)";
                $params = [':uid' => $userId];
            }
        } else {
            // Admin local (role 4)
            $where = "(id_u = :uid OR (id_u = 0 AND id_se = :se AND tipo_not <> 'lead'))";
            $params = [':uid' => $userId, ':se' => $idSe];
        }

        $sql = "SELECT * FROM appnotificaciones WHERE {$where} ORDER BY id_not DESC LIMIT :lim";
        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v, PDO::PARAM_INT);
        }
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll();

        $stmtUnread = $this->pdo->prepare("SELECT COUNT(*) FROM appnotificaciones WHERE {$where} AND leida_not = 'n'");
        foreach ($params as $k => $v) {
            $stmtUnread->bindValue($k, $v, PDO::PARAM_INT);
        }
        $stmtUnread->execute();
        $unreadCount = (int)$stmtUnread->fetchColumn();

        $items = array_map(static function (array $r): array {
            $meta = null;
            if (!empty($r['meta_json'])) {
                $dec = json_decode((string)$r['meta_json'], true);
                if (is_array($dec)) {
                    $meta = $dec;
                }
            }
            return [
                'id'             => (int)$r['id_not'],
                'communityId'    => (int)$r['id_se'],
                'userId'         => (int)$r['id_u'],
                'type'           => (string)$r['tipo_not'],
                'title'          => (string)$r['titulo_not'],
                'message'        => (string)$r['mensaje_not'],
                'email'          => $r['email_destino_not'],
                'channel'        => (string)$r['canal_not'],
                'deliveryStatus' => (string)$r['estado_envio_not'],
                'read'           => (($r['leida_not'] ?? 'n') === 'y'),
                'meta'           => $meta,
                'createdAt'      => (string)$r['fechaalta_not'],
            ];
        }, $rows);

        return [
            'notifications' => $items,
            'unreadCount'   => $unreadCount,
        ];
    }

    public function markRead(int $userId, int $role, int $idSe, ?int $notificationId = null): int {
        $this->requireConnection();
        self::ensureSchema($this->pdo);

        if ($notificationId !== null && $notificationId > 0) {
            if ($role === 5 || $role === 3) {
                $stmt = $this->pdo->prepare("UPDATE appnotificaciones SET leida_not = 'y' WHERE id_not = ? AND id_u = ?");
                $stmt->execute([$notificationId, $userId]);
            } elseif ($role === 6) {
                $stmt = $this->pdo->prepare("UPDATE appnotificaciones SET leida_not = 'y' WHERE id_not = ? AND (id_u = ? OR id_u = 0)");
                $stmt->execute([$notificationId, $userId]);
            } else {
                $stmt = $this->pdo->prepare("UPDATE appnotificaciones SET leida_not = 'y' WHERE id_not = ? AND (id_u = ? OR (id_u = 0 AND id_se = ?))");
                $stmt->execute([$notificationId, $userId, $idSe]);
            }
            return $stmt->rowCount();
        }

        // Marcar todas como leídas
        if ($role === 5 || $role === 3) {
            $stmt = $this->pdo->prepare("UPDATE appnotificaciones SET leida_not = 'y' WHERE id_u = ? AND leida_not = 'n'");
            $stmt->execute([$userId]);
        } elseif ($role === 6) {
            $stmt = $this->pdo->prepare("UPDATE appnotificaciones SET leida_not = 'y' WHERE (id_u = ? OR id_u = 0) AND leida_not = 'n'");
            $stmt->execute([$userId]);
        } else {
            $stmt = $this->pdo->prepare("UPDATE appnotificaciones SET leida_not = 'y' WHERE (id_u = ? OR (id_u = 0 AND id_se = ? AND tipo_not <> 'lead')) AND leida_not = 'n'");
            $stmt->execute([$userId, $idSe]);
        }
        return $stmt->rowCount();
    }
}
