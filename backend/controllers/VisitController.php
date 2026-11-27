<?php
// backend/controllers/VisitController.php
declare(strict_types=1);

require_once __DIR__ . '/BaseController.php';
require_once __DIR__ . '/../models/VisitModel.php';
require_once __DIR__ . '/../models/UserModel.php';

class VisitController extends BaseController {
    private VisitModel $visitModel;

    public function __construct() {
        $this->visitModel = new VisitModel();
    }

    /**
     * Endpoint /invitations: GET lista visitas, POST crea nueva visita
     */
    public function invitations(): void {
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

        if ($method === 'GET') {
            $id_se = $this->resolveCommunityId($this->requestedCommunityId());
            // Un residente solo ve las invitaciones que él creó
            $id_u = $this->isResident() ? $this->authUserId() : null;
            $invitations = $this->visitModel->getScheduledVisits(50, $id_se, $id_u);
            Response::success(['invitations' => $invitations]);
        } elseif ($method === 'POST') {
            if (!$this->isResident() && !$this->isAdmin()) {
                Response::error('No tiene permisos para crear invitaciones.', 403);
            }
            $input = $this->getJsonInput();
            if ($this->isResident()) {
                // El residente siempre invita a su nombre y en su comunidad, validando cuotas/licencia en BD
                $residentId = $this->authUserId();
                $communityId = $this->resolveCommunityId();
                $userModel = new UserModel();
                $userRow = $userModel->findById($residentId);
                if (!$userRow) {
                    Response::error('Usuario no encontrado o inactivo.', 404);
                }
                $membership = $userModel->getMembershipDetails($residentId, $communityId, $userRow);
                if ($membership['status'] !== 'ACTIVE' || !$membership['canInviteVisitors']) {
                    $reason = $membership['suspensionReason'] ?? 'Tu cuenta está suspendida o vencida y no puede generar invitaciones QR.';
                    Response::error($reason, 403);
                }
                $input['residentId'] = $residentId;
                $input['communityId'] = $communityId;
            } else {
                $input['communityId'] = $this->resolveCommunityId(isset($input['communityId']) ? (int)$input['communityId'] : null);
                $input['residentId'] = (int)($input['residentId'] ?? 0) ?: $this->authUserId();
            }
            try {
                $res = $this->visitModel->createVisit($input);
            } catch (InvalidArgumentException $e) {
                Response::error($e->getMessage(), 400);
            }
            Response::success($res, 'Invitación creada exitosamente');
        } elseif ($method === 'DELETE') {
            if (!$this->isResident() && !$this->isAdmin()) {
                Response::error('No tiene permisos para cancelar invitaciones.', 403);
            }
            $input = $this->getJsonInput();
            $visitId = (int)($this->getQueryInt('id', 0) ?: ($input['id'] ?? 0));
            if ($visitId <= 0) {
                Response::error('ID de invitación inválido.', 400);
            }
            $id_se = $this->resolveCommunityId($this->requestedCommunityId());
            $ok = $this->visitModel->cancelVisit($visitId, $this->authUserId(), $this->isAdmin(), $id_se);
            if (!$ok) {
                Response::error('Invitación no encontrada o sin permiso para cancelarla.', 404);
            }
            Response::success(['cancelledId' => $visitId], 'Invitación cancelada exitosamente.');
        } else {
            Response::error('Method Not Allowed', 405);
        }
    }

    /**
     * Endpoint /all_visits: listado unificado de visitas con anfitrión
     */
    public function allVisits(): void {
        $this->requireMethod('GET');
        $id_se = $this->resolveCommunityId($this->requestedCommunityId());
        $visits = $this->visitModel->getAllVisits(100, $id_se);
        Response::success(['visits' => $visits]);
    }
}
