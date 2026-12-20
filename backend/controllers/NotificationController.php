<?php
// backend/controllers/NotificationController.php
declare(strict_types=1);

require_once __DIR__ . '/BaseController.php';
require_once __DIR__ . '/../models/NotificationModel.php';
require_once __DIR__ . '/../services/NotificationService.php';

class NotificationController extends BaseController {
    private NotificationModel $model;

    public function __construct() {
        $this->model = new NotificationModel();
    }

    /**
     * GET  ?action=notifications -> lista alertas in-app y contador de no leídas
     * POST/PUT ?action=notifications -> marca una notificación (`id`) o todas (`markAllRead: true`) como leídas
     */
    public function notifications(): void {
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        $userId = $this->authUserId();
        $role   = $this->authRole();
        $idSe   = $this->isGeneralAdmin()
            ? (int)($this->requestedCommunityId() ?? 0)
            : $this->resolveCommunityId($this->requestedCommunityId());

        if ($method === 'GET') {
            $limit = $this->getQueryInt('limit', 40);
            $res = $this->model->listForUser($userId, $role, $idSe, $limit);
            $res['smtpConfigured'] = NotificationService::isSmtpConfigured();
            Response::success($res);
        } elseif ($method === 'POST' || $method === 'PUT' || $method === 'PATCH') {
            $input = $this->getJsonInput();
            $markAll = !empty($input['markAllRead']);
            $id = isset($input['id']) ? (int)$input['id'] : null;
            if (!$markAll && ($id === null || $id <= 0)) {
                Response::error('Envía id de notificación o markAllRead=true.', 400);
            }
            $updated = $this->model->markRead($userId, $role, $idSe, $markAll ? null : $id);
            Response::success(['updated' => $updated], 'Notificaciones actualizadas.');
        } else {
            Response::error('Method Not Allowed', 405);
        }
    }

    /**
     * POST ?action=test_smtp -> valida configuración SMTP enviando un correo de prueba (solo Admin)
     */
    public function testSmtp(): void {
        $this->requireMethod('POST');
        if (!$this->isAdmin()) {
            Response::error('Solo administradores pueden probar el servidor SMTP.', 403);
        }
        $input = $this->getJsonInput();
        $toEmail = trim((string)($input['toEmail'] ?? ($this->auth['email'] ?? '')));
        if (!filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
            Response::error('Ingresa un correo destino válido.', 400);
        }
        $res = NotificationService::sendTestEmail($toEmail);
        Response::success($res, $res['message']);
    }
}
