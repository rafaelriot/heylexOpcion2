<?php
// backend/services/NotificationService.php
declare(strict_types=1);

require_once __DIR__ . '/../config/env.php';
require_once __DIR__ . '/../models/NotificationModel.php';

/**
 * Servicio centralizado de notificaciones de HEYLEX:
 *  - Registra alertas in-app persistentes en `appnotificaciones`
 *  - Envía correos HTML vía SMTP nativo (TLS/STARTTLS o SSL, sin dependencias Composer)
 *    cuando SMTP_HOST está configurado en `env.local.php` / `heylex.env.php`.
 *  - Si SMTP no está configurado, opera en modo degradado seguro (sin romper ningún endpoint).
 */
class NotificationService {
    public static function getSmtpConfig(): array {
        $host      = trim((string)heylex_env('SMTP_HOST', ''));
        $port      = (int)heylex_env('SMTP_PORT', '587');
        $secure    = strtolower(trim((string)heylex_env('SMTP_SECURE', $port === 465 ? 'ssl' : 'tls')));
        $user      = trim((string)heylex_env('SMTP_USER', ''));
        $pass      = (string)heylex_env('SMTP_PASS', '');
        $fromEmail = trim((string)heylex_env('SMTP_FROM_EMAIL', $user !== '' ? $user : 'no-reply@heylex.mx'));
        $fromName  = trim((string)heylex_env('SMTP_FROM_NAME', 'HEYLEX Residencial'));
        $adminMail = trim((string)heylex_env('SMTP_ADMIN_EMAIL', ''));

        return [
            'configured' => ($host !== '' && $port > 0),
            'host'       => $host,
            'port'       => $port > 0 ? $port : 587,
            'secure'     => in_array($secure, ['tls', 'ssl', 'none'], true) ? $secure : 'tls',
            'user'       => $user,
            'pass'       => $pass,
            'fromEmail'  => $fromEmail,
            'fromName'   => $fromName,
            'adminEmail' => $adminMail,
        ];
    }

    public static function isSmtpConfigured(): bool {
        return self::getSmtpConfig()['configured'];
    }

    /**
     * Envía un correo HTML + texto plano usando sockets SMTP nativos con soporte STARTTLS / SSL / AUTH LOGIN.
     * @return array{sent: bool, status: string, error: ?string}
     */
    public static function sendEmail(string $toEmail, string $subject, string $htmlBody, string $plainText = ''): array {
        $toEmail = trim($toEmail);
        if (!filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
            return ['sent' => false, 'status' => 'omitido', 'error' => 'Correo destino inválido.'];
        }

        $cfg = self::getSmtpConfig();
        if (!$cfg['configured']) {
            return ['sent' => false, 'status' => 'omitido', 'error' => 'SMTP no configurado (solo notificación in-app).'];
        }

        $host = $cfg['host'];
        $port = $cfg['port'];
        $secure = $cfg['secure'];
        $remote = ($secure === 'ssl' ? 'ssl://' : '') . $host . ':' . $port;

        $ctx = stream_context_create([
            'ssl' => [
                'verify_peer'      => true,
                'verify_peer_name' => true,
                'allow_self_signed'=> false,
            ],
        ]);

        $errno = 0;
        $errstr = '';
        $fp = @stream_socket_client($remote, $errno, $errstr, 8, STREAM_CLIENT_CONNECT, $ctx);
        if (!$fp) {
            error_log("[HEYLEX SMTP] Connect failed {$remote}: {$errno} {$errstr}");
            return ['sent' => false, 'status' => 'error', 'error' => "Error conectando al servidor SMTP ({$errstr})."];
        }

        stream_set_timeout($fp, 8);

        $readResponse = static function ($sock): array {
            $lines = '';
            $code = 0;
            while (!feof($sock)) {
                $line = fgets($sock, 1024);
                if ($line === false) {
                    break;
                }
                $lines .= $line;
                if (preg_match('/^(\d{3})([\s-])/', $line, $m)) {
                    $code = (int)$m[1];
                    if ($m[2] === ' ') {
                        break;
                    }
                }
            }
            return [$code, trim($lines)];
        };

        $sendCmd = static function ($sock, string $cmd, array $expectedCodes) use ($readResponse): array {
            fwrite($sock, $cmd . "\r\n");
            [$code, $resp] = $readResponse($sock);
            if (!in_array($code, $expectedCodes, true)) {
                return [false, "SMTP {$code}: {$resp}"];
            }
            return [true, $resp];
        };

        try {
            [$greetCode, $greetResp] = $readResponse($fp);
            if ($greetCode !== 220) {
                throw new RuntimeException("Saludo SMTP inválido ({$greetCode}): {$greetResp}");
            }

            $ehloHost = preg_replace('/[^a-zA-Z0-9.-]/', '', (string)($_SERVER['HTTP_HOST'] ?? 'heylex.mx')) ?: 'heylex.mx';
            [$ok, $err] = $sendCmd($fp, "EHLO {$ehloHost}", [250]);
            if (!$ok) {
                throw new RuntimeException($err);
            }

            if ($secure === 'tls') {
                [$ok, $err] = $sendCmd($fp, 'STARTTLS', [220]);
                if (!$ok) {
                    throw new RuntimeException($err);
                }
                $cryptoOk = @stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT);
                if ($cryptoOk !== true) {
                    throw new RuntimeException('No se pudo negociar cifrado TLS con el servidor SMTP.');
                }
                [$ok, $err] = $sendCmd($fp, "EHLO {$ehloHost}", [250]);
                if (!$ok) {
                    throw new RuntimeException($err);
                }
            }

            if ($cfg['user'] !== '') {
                [$ok, $err] = $sendCmd($fp, 'AUTH LOGIN', [334]);
                if (!$ok) {
                    throw new RuntimeException($err);
                }
                [$ok, $err] = $sendCmd($fp, base64_encode($cfg['user']), [334]);
                if (!$ok) {
                    throw new RuntimeException($err);
                }
                [$ok, $err] = $sendCmd($fp, base64_encode($cfg['pass']), [235]);
                if (!$ok) {
                    throw new RuntimeException('Credenciales SMTP rechazadas: ' . $err);
                }
            }

            $fromEmail = $cfg['fromEmail'];
            [$ok, $err] = $sendCmd($fp, "MAIL FROM:<{$fromEmail}>", [250]);
            if (!$ok) {
                throw new RuntimeException($err);
            }
            [$ok, $err] = $sendCmd($fp, "RCPT TO:<{$toEmail}>", [250, 251]);
            if (!$ok) {
                throw new RuntimeException($err);
            }
            [$ok, $err] = $sendCmd($fp, 'DATA', [354]);
            if (!$ok) {
                throw new RuntimeException($err);
            }

            $boundary = 'hlx_' . bin2hex(random_bytes(8));
            $encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
            $encodedFromName = '=?UTF-8?B?' . base64_encode($cfg['fromName']) . '?=';
            $plain = $plainText !== '' ? $plainText : trim(strip_tags(str_replace(['<br>', '<br/>', '</p>', '</tr>'], "\n", $htmlBody)));

            $headers = [
                'Date: ' . date('r'),
                "From: {$encodedFromName} <{$fromEmail}>",
                "To: <{$toEmail}>",
                "Subject: {$encodedSubject}",
                'MIME-Version: 1.0',
                "Content-Type: multipart/alternative; boundary=\"{$boundary}\"",
                'X-Mailer: HEYLEX-Notifier/1.0',
            ];

            $body = implode("\r\n", $headers) . "\r\n\r\n"
                . "--{$boundary}\r\n"
                . "Content-Type: text/plain; charset=UTF-8\r\n"
                . "Content-Transfer-Encoding: base64\r\n\r\n"
                . chunk_split(base64_encode($plain)) . "\r\n"
                . "--{$boundary}\r\n"
                . "Content-Type: text/html; charset=UTF-8\r\n"
                . "Content-Transfer-Encoding: base64\r\n\r\n"
                . chunk_split(base64_encode($htmlBody)) . "\r\n"
                . "--{$boundary}--\r\n.";

            [$ok, $err] = $sendCmd($fp, $body, [250]);
            if (!$ok) {
                throw new RuntimeException($err);
            }
            @fwrite($fp, "QUIT\r\n");
            @fclose($fp);
            return ['sent' => true, 'status' => 'enviado', 'error' => null];
        } catch (Throwable $e) {
            @fclose($fp);
            error_log('[HEYLEX SMTP] ' . $e->getMessage());
            return ['sent' => false, 'status' => 'error', 'error' => $e->getMessage()];
        }
    }

    private static function wrapHtml(string $title, string $badge, string $innerHtml): string {
        $safeTitle = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
        $safeBadge = htmlspecialchars($badge, ENT_QUOTES, 'UTF-8');
        $publicUrl = rtrim((string)heylex_env('APP_PUBLIC_URL', 'https://heylex.mx'), '/');
        return "<!DOCTYPE html><html lang=\"es\"><body style=\"margin:0;padding:24px;background:#f4f7fb;font-family:Arial,Helvetica,sans-serif;color:#102a43;\">"
            . "<div style=\"max-width:560px;margin:0 auto;background:#ffffff;border-radius:16px;overflow:hidden;border:1px solid #d9e2ec;\">"
            . "<div style=\"background:#001c38;padding:20px 24px;color:#ffffff;\">"
            . "<div style=\"font-size:11px;letter-spacing:1.2px;text-transform:uppercase;color:#d6f542;font-weight:bold;\">HEYLEX · {$safeBadge}</div>"
            . "<h1 style=\"margin:6px 0 0;font-size:20px;line-height:1.3;color:#ffffff;\">{$safeTitle}</h1>"
            . "</div>"
            . "<div style=\"padding:24px;font-size:14px;line-height:1.6;color:#243b53;\">{$innerHtml}</div>"
            . "<div style=\"padding:16px 24px;background:#f8fafc;border-top:1px solid #e2e8f0;font-size:11px;color:#627d98;text-align:center;\">"
            . "Notificación automática de <strong>HEYLEX Residencial</strong> · <a href=\"{$publicUrl}\" style=\"color:#001c38;\">Abrir Portal</a>"
            . "</div></div></body></html>";
    }

    private static function fetchUserContact(PDO $pdo, int $userId): ?array {
        if ($userId <= 0) {
            return null;
        }
        try {
            $stmt = $pdo->prepare("SELECT id_u, nombre_u, apaterno_u, email_u FROM usuarios WHERE id_u = ? LIMIT 1");
            $stmt->execute([$userId]);
            $row = $stmt->fetch();
            if (!$row) {
                return null;
            }
            return [
                'id'    => (int)$row['id_u'],
                'name'  => trim(($row['nombre_u'] ?? '') . ' ' . ($row['apaterno_u'] ?? '')) ?: 'Residente',
                'email' => trim((string)($row['email_u'] ?? '')),
            ];
        } catch (Throwable $e) {
            return null;
        }
    }

    /**
     * 1) Recibo automático de pago verificado (Stripe, SPEI aprobado o cobro manual).
     */
    public static function notifyPaymentReceipt(
        PDO $pdo,
        int $idSe,
        int $residentId,
        string $folio,
        string $concept,
        float $amount,
        string $method
    ): void {
        try {
            $user = self::fetchUserContact($pdo, $residentId);
            if (!$user) {
                return;
            }
            $amountFmt = '$' . number_format($amount, 2) . ' MXN';
            $title = "Recibo de pago verificado · {$folio}";
            $message = "Tu pago de {$amountFmt} por \"{$concept}\" ({$method}) quedó verificado con folio {$folio}.";
            $html = self::wrapHtml(
                'Pago Verificado Exitosamente',
                'Recibo Digital',
                "<p>Hola <strong>" . htmlspecialchars($user['name'], ENT_QUOTES, 'UTF-8') . "</strong>,</p>"
                . "<p>Confirmamos la recepción y verificación de tu pago en HEYLEX:</p>"
                . "<table style=\"width:100%;border-collapse:collapse;margin:14px 0;font-size:13px;\">"
                . "<tr><td style=\"padding:8px;border-bottom:1px solid #e2e8f0;color:#627d98;\">Folio oficial</td><td style=\"padding:8px;border-bottom:1px solid #e2e8f0;font-weight:bold;\">" . htmlspecialchars($folio, ENT_QUOTES, 'UTF-8') . "</td></tr>"
                . "<tr><td style=\"padding:8px;border-bottom:1px solid #e2e8f0;color:#627d98;\">Concepto</td><td style=\"padding:8px;border-bottom:1px solid #e2e8f0;\">" . htmlspecialchars($concept, ENT_QUOTES, 'UTF-8') . "</td></tr>"
                . "<tr><td style=\"padding:8px;border-bottom:1px solid #e2e8f0;color:#627d98;\">Monto pagado</td><td style=\"padding:8px;border-bottom:1px solid #e2e8f0;font-weight:bold;color:#059669;\">{$amountFmt}</td></tr>"
                . "<tr><td style=\"padding:8px;color:#627d98;\">Método</td><td style=\"padding:8px;\">" . htmlspecialchars(strtoupper($method), ENT_QUOTES, 'UTF-8') . "</td></tr>"
                . "</table>"
                . "<p style=\"font-size:12px;color:#627d98;\">Puedes descargar e imprimir tu comprobante en cualquier momento desde tu Portal de Residente.</p>"
            );
            $mail = self::sendEmail($user['email'], "HEYLEX · {$title}", $html, $message);
            NotificationModel::record(
                $pdo,
                $idSe,
                $residentId,
                'pago',
                $title,
                $message,
                $user['email'],
                'ambos',
                $mail['status'],
                ['folio' => $folio, 'amount' => $amount, 'method' => $method]
            );
        } catch (Throwable $e) {
            error_log('[HEYLEX NotificationService::notifyPaymentReceipt] ' . $e->getMessage());
        }
    }

    /**
     * 2) Aviso automático al residente cuando su visitante o paquetería registra cruce en Caseta.
     */
    public static function notifyVisitorArrival(
        PDO $pdo,
        int $idSe,
        int $residentId,
        string $visitorLabel,
        string $movement,
        string $reason
    ): void {
        try {
            if ($residentId <= 0) {
                return;
            }
            $user = self::fetchUserContact($pdo, $residentId);
            if (!$user) {
                return;
            }
            $movLabel = strtolower($movement) === 'salida' ? 'salida' : 'ingreso';
            $title = "Caseta: {$movLabel} de {$visitorLabel}";
            $timeStr = date('H:i');
            $message = "Caseta registró {$movLabel} de {$visitorLabel} a las {$timeStr} hrs. ({$reason})";
            $html = self::wrapHtml(
                'Aviso de Acceso en Caseta',
                'Seguridad en Vivo',
                "<p>Hola <strong>" . htmlspecialchars($user['name'], ENT_QUOTES, 'UTF-8') . "</strong>,</p>"
                . "<p>La caseta de vigilancia acaba de registrar un movimiento vinculado a tu domicilio:</p>"
                . "<div style=\"background:#f0fdf4;border:1px solid #bbf7d0;border-radius:10px;padding:12px 14px;margin:12px 0;\">"
                . "<strong>" . htmlspecialchars($visitorLabel, ENT_QUOTES, 'UTF-8') . "</strong><br>"
                . "Movimiento: <strong>" . strtoupper($movLabel) . "</strong> · Hora: {$timeStr} hrs<br>"
                . "<span style=\"font-size:12px;color:#475569;\">" . htmlspecialchars($reason, ENT_QUOTES, 'UTF-8') . "</span>"
                . "</div>"
            );
            $mail = self::sendEmail($user['email'], "HEYLEX · {$title}", $html, $message);
            NotificationModel::record(
                $pdo,
                $idSe,
                $residentId,
                'visita',
                $title,
                $message,
                $user['email'],
                'ambos',
                $mail['status'],
                ['visitor' => $visitorLabel, 'movement' => $movLabel]
            );
        } catch (Throwable $e) {
            error_log('[HEYLEX NotificationService::notifyVisitorArrival] ' . $e->getMessage());
        }
    }

    /**
     * 3) Alerta al Admin General cuando entra una nueva solicitud de cotización B2B.
     */
    public static function notifyNewB2BLead(PDO $pdo, array $lead): void {
        try {
            $folio = (string)($lead['folio'] ?? 'COT');
            $comm  = (string)($lead['communityName'] ?? 'Fraccionamiento');
            $name  = (string)($lead['contactName'] ?? 'Prospecto');
            $phone = (string)($lead['phone'] ?? '');
            $email = (string)($lead['email'] ?? '');
            $units = (string)($lead['unitsCount'] ?? '');

            $title = "Nueva cotización B2B · {$comm}";
            $message = "Folio {$folio}: {$name} ({$phone} / {$email}) solicitó cotización para {$comm} ({$units} viviendas).";

            $cfg = self::getSmtpConfig();
            $targetEmail = $cfg['adminEmail'];
            if ($targetEmail === '') {
                $stmtAdm = $pdo->query("SELECT email_u FROM usuarios WHERE id_ro = 6 AND activo_u = 'y' LIMIT 1");
                $targetEmail = trim((string)($stmtAdm ? $stmtAdm->fetchColumn() : ''));
            }

            $html = self::wrapHtml(
                'Nueva Solicitud de Cotización B2B',
                'Comercial SaaS',
                "<p>Ingresó un nuevo prospecto desde la landing de HEYLEX:</p>"
                . "<table style=\"width:100%;border-collapse:collapse;margin:12px 0;font-size:13px;\">"
                . "<tr><td style=\"padding:6px;color:#627d98;\">Folio</td><td style=\"padding:6px;font-weight:bold;\">" . htmlspecialchars($folio, ENT_QUOTES, 'UTF-8') . "</td></tr>"
                . "<tr><td style=\"padding:6px;color:#627d98;\">Fraccionamiento</td><td style=\"padding:6px;font-weight:bold;\">" . htmlspecialchars($comm, ENT_QUOTES, 'UTF-8') . "</td></tr>"
                . "<tr><td style=\"padding:6px;color:#627d98;\">Contacto</td><td style=\"padding:6px;\">" . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . "</td></tr>"
                . "<tr><td style=\"padding:6px;color:#627d98;\">Teléfono / Email</td><td style=\"padding:6px;\">" . htmlspecialchars("{$phone} · {$email}", ENT_QUOTES, 'UTF-8') . "</td></tr>"
                . "<tr><td style=\"padding:6px;color:#627d98;\">Viviendas estimadas</td><td style=\"padding:6px;\">" . htmlspecialchars($units, ENT_QUOTES, 'UTF-8') . "</td></tr>"
                . "</table>"
            );

            $mail = $targetEmail !== ''
                ? self::sendEmail($targetEmail, "HEYLEX · {$title}", $html, $message)
                : ['sent' => false, 'status' => 'omitido', 'error' => null];

            // Registro global (id_u = 0, id_se = 0, tipo = 'lead') visible para Admin General
            NotificationModel::record(
                $pdo,
                0,
                0,
                'lead',
                $title,
                $message,
                $targetEmail !== '' ? $targetEmail : null,
                'ambos',
                $mail['status'],
                ['folio' => $folio, 'communityName' => $comm, 'leadId' => $lead['id'] ?? null]
            );
        } catch (Throwable $e) {
            error_log('[HEYLEX NotificationService::notifyNewB2BLead] ' . $e->getMessage());
        }
    }

    /**
     * 4) Notificación al emitir nueva cuota mensual al residente.
     */
    public static function notifyMonthlyCuotaIssued(
        PDO $pdo,
        int $idSe,
        int $residentId,
        string $concept,
        float $amount,
        string $dueDate,
        bool $sendMail = true
    ): bool {
        try {
            $user = self::fetchUserContact($pdo, $residentId);
            if (!$user) {
                return false;
            }
            $amountFmt = '$' . number_format($amount, 2) . ' MXN';
            $title = "Nueva cuota generada · {$concept}";
            $message = "Se generó tu cuota \"{$concept}\" por {$amountFmt} con fecha límite {$dueDate}. Paga en línea con tarjeta o sube tu comprobante SPEI.";
            $status = 'omitido';
            if ($sendMail) {
                $html = self::wrapHtml(
                    'Nueva Cuota Condominal Disponible',
                    'Estado de Cuenta',
                    "<p>Hola <strong>" . htmlspecialchars($user['name'], ENT_QUOTES, 'UTF-8') . "</strong>,</p>"
                    . "<p>Ya se encuentra disponible tu cuota del periodo en el Portal de Residente:</p>"
                    . "<table style=\"width:100%;border-collapse:collapse;margin:14px 0;font-size:13px;\">"
                    . "<tr><td style=\"padding:8px;border-bottom:1px solid #e2e8f0;color:#627d98;\">Concepto</td><td style=\"padding:8px;border-bottom:1px solid #e2e8f0;font-weight:bold;\">" . htmlspecialchars($concept, ENT_QUOTES, 'UTF-8') . "</td></tr>"
                    . "<tr><td style=\"padding:8px;border-bottom:1px solid #e2e8f0;color:#627d98;\">Monto</td><td style=\"padding:8px;border-bottom:1px solid #e2e8f0;font-weight:bold;\">{$amountFmt}</td></tr>"
                    . "<tr><td style=\"padding:8px;color:#627d98;\">Fecha límite</td><td style=\"padding:8px;font-weight:bold;color:#b45309;\">" . htmlspecialchars($dueDate, ENT_QUOTES, 'UTF-8') . "</td></tr>"
                    . "</table>"
                );
                $mail = self::sendEmail($user['email'], "HEYLEX · {$title}", $html, $message);
                $status = $mail['status'];
            }
            NotificationModel::record(
                $pdo,
                $idSe,
                $residentId,
                'cuota',
                $title,
                $message,
                $user['email'],
                $sendMail ? 'ambos' : 'app',
                $status,
                ['concept' => $concept, 'amount' => $amount, 'dueDate' => $dueDate]
            );
            return $status === 'enviado';
        } catch (Throwable $e) {
            error_log('[HEYLEX NotificationService::notifyMonthlyCuotaIssued] ' . $e->getMessage());
            return false;
        }
    }

    /**
     * 5) Código de recuperación de contraseña por correo SMTP (reemplaza mail() crudo).
     */
    public static function notifyPasswordReset(
        PDO $pdo,
        int $userId,
        string $email,
        string $userName,
        string $plainCode
    ): bool {
        $title = 'Código de recuperación de contraseña';
        $message = "Tu código temporal de recuperación es {$plainCode} (válido por 15 minutos).";
        $html = self::wrapHtml(
            'Restablecimiento de Contraseña',
            'Seguridad de Cuenta',
            "<p>Hola <strong>" . htmlspecialchars($userName ?: 'Usuario', ENT_QUOTES, 'UTF-8') . "</strong>,</p>"
            . "<p>Recibimos una solicitud para restablecer tu contraseña en HEYLEX. Usa el siguiente código temporal (vigente <strong>15 minutos</strong>):</p>"
            . "<div style=\"text-align:center;margin:20px 0;\">"
            . "<span style=\"display:inline-block;padding:12px 24px;font-size:24px;letter-spacing:4px;font-weight:bold;background:#001c38;color:#d6f542;border-radius:10px;font-family:monospace;\">"
            . htmlspecialchars($plainCode, ENT_QUOTES, 'UTF-8')
            . "</span></div>"
            . "<p style=\"font-size:12px;color:#627d98;\">Si no solicitaste este cambio, ignora este correo.</p>"
        );
        $mail = self::sendEmail($email, 'HEYLEX · Código de recuperación de contraseña', $html, $message);
        NotificationModel::record(
            $pdo,
            0,
            $userId,
            'seguridad',
            $title,
            'Se solicitó un código de recuperación de contraseña para tu cuenta.',
            $email,
            'ambos',
            $mail['status']
        );
        return $mail['sent'];
    }

    /**
     * Prueba manual de conectividad SMTP desde el Panel Admin.
     */
    public static function sendTestEmail(string $toEmail): array {
        $cfg = self::getSmtpConfig();
        if (!$cfg['configured']) {
            return [
                'configured' => false,
                'sent'       => false,
                'status'     => 'omitido',
                'message'    => 'SMTP aún no está configurado en heylex.env.php / env.local.php (define SMTP_HOST, SMTP_PORT, SMTP_USER y SMTP_PASS). Las notificaciones in-app ya operan normalmente.',
            ];
        }
        $html = self::wrapHtml(
            'Prueba de Correo SMTP Exitosa',
            'Diagnóstico SMTP',
            "<p>Este correo confirma que el servidor SMTP de <strong>HEYLEX Residencial</strong> está correctamente configurado y enviando notificaciones automáticas.</p>"
            . "<p style=\"font-size:12px;color:#627d98;\">Servidor: " . htmlspecialchars($cfg['host'] . ':' . $cfg['port'] . ' (' . strtoupper($cfg['secure']) . ')', ENT_QUOTES, 'UTF-8') . "<br>Fecha: " . date('Y-m-d H:i:s') . "</p>"
        );
        $res = self::sendEmail($toEmail, 'HEYLEX · Prueba de notificaciones SMTP', $html, 'Prueba SMTP exitosa desde HEYLEX.');
        return [
            'configured' => true,
            'sent'       => $res['sent'],
            'status'     => $res['status'],
            'message'    => $res['sent']
                ? "Correo de prueba enviado correctamente a {$toEmail}."
                : ('Error al enviar correo SMTP: ' . ($res['error'] ?? 'desconocido')),
        ];
    }
}
