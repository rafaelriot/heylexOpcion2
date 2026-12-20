<?php
// backend/models/AuthSecurityModel.php
declare(strict_types=1);

require_once __DIR__ . '/BaseModel.php';
require_once __DIR__ . '/../services/NotificationService.php';
require_once __DIR__ . '/../config/env.php';

class AuthSecurityModel extends BaseModel {
    private static bool $schemaChecked = false;
    private const LOGIN_MAX_FAILS = 5;
    private const LOGIN_WINDOW_MINUTES = 15;
    private const RESET_MAX_REQUESTS = 3;
    private const RESET_TTL_MINUTES = 15;

    public static function ensureSchema(PDO $pdo): void {
        if (self::$schemaChecked) {
            return;
        }
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `applogin_intentos` (
              `id_li` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
              `email_li` varchar(180) NOT NULL DEFAULT '',
              `ip_li` varchar(64) NOT NULL DEFAULT '',
              `fecha_li` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
              PRIMARY KEY (`id_li`),
              KEY `idx_li_email_fecha` (`email_li`, `fecha_li`),
              KEY `idx_li_ip_fecha` (`ip_li`, `fecha_li`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            COMMENT='Control anti fuerza bruta en autenticación HEYLEX'
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `apppassword_resets` (
              `id_pr` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
              `id_u` int(10) UNSIGNED NOT NULL,
              `email_pr` varchar(180) NOT NULL,
              `token_hash_pr` varchar(128) NOT NULL,
              `expira_pr` datetime NOT NULL,
              `usado_pr` enum('y','n') NOT NULL DEFAULT 'n',
              `ip_pr` varchar(64) NOT NULL DEFAULT '',
              `fechaalta_pr` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
              PRIMARY KEY (`id_pr`),
              KEY `idx_pr_email` (`email_pr`, `usado_pr`),
              KEY `idx_pr_expira` (`expira_pr`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            COMMENT='Códigos temporales de un solo uso para restablecimiento de contraseña'
        ");

        // Asegurar columna token_version_u en usuarios para revocación inmediata de JWT
        $stmtCol = $pdo->query("SHOW COLUMNS FROM `usuarios` LIKE 'token_version_u'");
        if (!$stmtCol->fetch()) {
            $pdo->exec("ALTER TABLE `usuarios` ADD COLUMN `token_version_u` int(10) UNSIGNED NOT NULL DEFAULT 1 AFTER `pasword_u`");
        }

        self::$schemaChecked = true;
    }

    public static function getClientIp(): string {
        $raw = $_SERVER['HTTP_CF_CONNECTING_IP']
            ?? (isset($_SERVER['HTTP_X_FORWARDED_FOR']) ? explode(',', (string)$_SERVER['HTTP_X_FORWARDED_FOR'])[0] : null)
            ?? ($_SERVER['REMOTE_ADDR'] ?? '');
        $ip = trim((string)$raw);
        return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : 'unknown';
    }

    /**
     * Valida que el correo/IP no haya superado el máximo de intentos fallidos recientes.
     */
    public function assertLoginNotRateLimited(string $email): void {
        $this->requireConnection();
        self::ensureSchema($this->pdo);
        $email = strtolower(trim($email));
        $ip = self::getClientIp();

        // Limpieza ocasional de registros viejos (> 1 día)
        $this->pdo->exec("DELETE FROM applogin_intentos WHERE fecha_li < DATE_SUB(NOW(), INTERVAL 1 DAY)");

        $stmtEmail = $this->pdo->prepare("
            SELECT COUNT(*) FROM applogin_intentos
            WHERE email_li = ? AND fecha_li >= DATE_SUB(NOW(), INTERVAL " . self::LOGIN_WINDOW_MINUTES . " MINUTE)
        ");
        $stmtEmail->execute([$email]);
        if ((int)$stmtEmail->fetchColumn() >= self::LOGIN_MAX_FAILS) {
            throw new RuntimeException(
                'Demasiados intentos fallidos de inicio de sesión. Por seguridad espera 15 minutos o restablece tu contraseña.',
                429
            );
        }

        // Límite por IP (más amplio para no bloquear múltiples usuarios detrás de la misma red/NAT de caseta)
        if ($ip !== 'unknown') {
            $stmtIp = $this->pdo->prepare("
                SELECT COUNT(*) FROM applogin_intentos
                WHERE ip_li = ? AND fecha_li >= DATE_SUB(NOW(), INTERVAL " . self::LOGIN_WINDOW_MINUTES . " MINUTE)
            ");
            $stmtIp->execute([$ip]);
            if ((int)$stmtIp->fetchColumn() >= (self::LOGIN_MAX_FAILS * 4)) {
                throw new RuntimeException(
                    'Se detectaron demasiados intentos fallidos desde esta dirección de red. Espera 15 minutos antes de intentar de nuevo.',
                    429
                );
            }
        }
    }

    public function recordFailedLogin(string $email): void {
        try {
            $this->requireConnection();
            self::ensureSchema($this->pdo);
            $this->pdo->prepare("INSERT INTO applogin_intentos (email_li, ip_li, fecha_li) VALUES (?, ?, NOW())")
                ->execute([strtolower(trim($email)), self::getClientIp()]);
        } catch (Throwable $e) {
            error_log('[HEYLEX AUTH] ' . $e->getMessage());
        }
    }

    public function clearFailedLogins(string $email): void {
        try {
            $this->requireConnection();
            self::ensureSchema($this->pdo);
            $this->pdo->prepare("DELETE FROM applogin_intentos WHERE email_li = ?")
                ->execute([strtolower(trim($email))]);
        } catch (Throwable $e) {
            error_log('[HEYLEX AUTH] ' . $e->getMessage());
        }
    }

    /**
     * Incrementa token_version_u para revocar inmediatamente cualquier JWT emitido anteriormente.
     */
    public static function bumpTokenVersion(PDO $pdo, int $userId): int {
        self::ensureSchema($pdo);
        $pdo->prepare("UPDATE usuarios SET token_version_u = COALESCE(token_version_u, 1) + 1 WHERE id_u = ?")
            ->execute([$userId]);
        $stmt = $pdo->prepare("SELECT COALESCE(token_version_u, 1) FROM usuarios WHERE id_u = ? LIMIT 1");
        $stmt->execute([$userId]);
        return (int)($stmt->fetchColumn() ?: 1);
    }

    public static function getTokenVersion(PDO $pdo, int $userId): ?array {
        self::ensureSchema($pdo);
        $stmt = $pdo->prepare("SELECT activo_u, COALESCE(token_version_u, 1) AS tv FROM usuarios WHERE id_u = ? LIMIT 1");
        $stmt->execute([$userId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * Crea un código temporal de recuperación de contraseña (15 min, SHA-256 en BD) y lo envía por correo si aplica.
     */
    public function createPasswordReset(string $email): array {
        $this->requireConnection();
        self::ensureSchema($this->pdo);

        $email = strtolower(trim($email));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Ingresa un correo electrónico válido.');
        }

        // Rate limit por correo (máx 3 solicitudes cada 15 min)
        $stmtRl = $this->pdo->prepare("
            SELECT COUNT(*) FROM apppassword_resets
            WHERE email_pr = ? AND fechaalta_pr >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)
        ");
        $stmtRl->execute([$email]);
        if ((int)$stmtRl->fetchColumn() >= self::RESET_MAX_REQUESTS) {
            throw new RuntimeException('Ya se enviaron varias solicitudes recientes. Espera 15 minutos antes de solicitar otro código.', 429);
        }

        $stmtUser = $this->pdo->prepare("SELECT id_u, nombre_u, email_u FROM usuarios WHERE email_u = ? AND activo_u = 'y' LIMIT 1");
        $stmtUser->execute([$email]);
        $user = $stmtUser->fetch();
        if (!$user) {
            // Respuesta neutra para impedir enumeración de correos registrados
            return ['sent' => false, 'emailExists' => false, 'devCode' => null];
        }

        // Invalidar códigos previos sin usar del mismo usuario
        $this->pdo->prepare("UPDATE apppassword_resets SET usado_pr = 'y' WHERE id_u = ? AND usado_pr = 'n'")
            ->execute([(int)$user['id_u']]);

        $plainCode = strtoupper(bin2hex(random_bytes(4))); // 8 chars hex seguros (32 bits)
        $hash = hash('sha256', $plainCode);
        $expiresAt = date('Y-m-d H:i:s', time() + (self::RESET_TTL_MINUTES * 60));

        $this->pdo->prepare("
            INSERT INTO apppassword_resets (id_u, email_pr, token_hash_pr, expira_pr, usado_pr, ip_pr, fechaalta_pr)
            VALUES (?, ?, ?, ?, 'n', ?, NOW())
        ")->execute([(int)$user['id_u'], $email, $hash, $expiresAt, self::getClientIp()]);

        $sent = NotificationService::notifyPasswordReset(
            $this->pdo,
            (int)$user['id_u'],
            $email,
            (string)$user['nombre_u'],
            $plainCode
        );

        $pubUrl = strtolower((string)heylex_env('APP_PUBLIC_URL', ''));
        $isLocalDev = str_contains($pubUrl, 'localhost') || str_contains($pubUrl, '127.0.0.1')
            || strtolower((string)heylex_env('PAYMENT_PROVIDER', '')) === 'sandbox';

        return [
            'sent'        => $sent,
            'emailExists' => true,
            'expiresInMinutes' => self::RESET_TTL_MINUTES,
            'devCode'     => $isLocalDev ? $plainCode : null,
        ];
    }

    /**
     * Verifica el código de recuperación, actualiza la contraseña en Bcrypt y revoca todos los JWT anteriores.
     */
    public function consumePasswordReset(string $email, string $code, string $newPassword): int {
        $this->requireConnection();
        self::ensureSchema($this->pdo);

        $email = strtolower(trim($email));
        $code = strtoupper(trim($code));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $code === '') {
            throw new InvalidArgumentException('Correo y código de recuperación son obligatorios.');
        }
        if (strlen($newPassword) < 6) {
            throw new InvalidArgumentException('La nueva contraseña debe tener al menos 6 caracteres.');
        }

        $hash = hash('sha256', $code);
        $stmt = $this->pdo->prepare("
            SELECT id_pr, id_u, token_hash_pr, expira_pr
            FROM apppassword_resets
            WHERE email_pr = ? AND usado_pr = 'n'
            ORDER BY id_pr DESC
            LIMIT 1
        ");
        $stmt->execute([$email]);
        $row = $stmt->fetch();
        if (!$row || !hash_equals((string)$row['token_hash_pr'], $hash)) {
            throw new RuntimeException('El código de recuperación es inválido o ya fue utilizado.', 400);
        }
        if (strtotime((string)$row['expira_pr']) < time()) {
            $this->pdo->prepare("UPDATE apppassword_resets SET usado_pr = 'y' WHERE id_pr = ?")->execute([(int)$row['id_pr']]);
            throw new RuntimeException('El código de recuperación expiró. Solicita uno nuevo.', 400);
        }

        $userId = (int)$row['id_u'];
        $newHash = password_hash($newPassword, PASSWORD_BCRYPT, ['cost' => 12]);

        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare("UPDATE apppassword_resets SET usado_pr = 'y' WHERE id_u = ? AND usado_pr = 'n'")
                ->execute([$userId]);
            $this->pdo->prepare("UPDATE usuarios SET pasword_u = ?, token_version_u = COALESCE(token_version_u, 1) + 1 WHERE id_u = ?")
                ->execute([$newHash, $userId]);
            $this->pdo->prepare("DELETE FROM applogin_intentos WHERE email_li = ?")
                ->execute([$email]);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return $userId;
    }

    private function dispatchResetEmail(string $toEmail, string $name, string $code): bool {
        $from = trim((string)heylex_env('MAIL_FROM', 'no-reply@heylex.mx'));
        $subject = 'HEYLEX - Código para restablecer tu contraseña';
        $body = "Hola {$name},\n\n"
            . "Recibimos una solicitud para restablecer la contraseña de tu cuenta HEYLEX.\n\n"
            . "Tu código temporal (válido por 15 minutos) es:\n"
            . "    {$code}\n\n"
            . "Si tú no realizaste esta solicitud, puedes ignorar este correo de forma segura.\n\n"
            . "— Equipo de Seguridad HEYLEX";

        $headers = "From: HEYLEX Seguridad <{$from}>\r\n"
            . "Reply-To: {$from}\r\n"
            . "Content-Type: text/plain; charset=UTF-8\r\n"
            . "X-Mailer: HEYLEX-Security";

        $sent = false;
        if (function_exists('mail')) {
            $sent = @mail($toEmail, $subject, $body, $headers);
        }
        error_log("[HEYLEX PASSWORD RESET] email={$toEmail} mail_sent=" . ($sent ? '1' : '0'));
        return $sent;
    }
}
