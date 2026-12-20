<?php
// backend/controllers/ResidentController.php
declare(strict_types=1);

require_once __DIR__ . '/BaseController.php';
require_once __DIR__ . '/../models/ResidentModel.php';
require_once __DIR__ . '/../models/AuditModel.php';

class ResidentController extends BaseController {
    private ResidentModel $residentModel;

    public function __construct() {
        $this->residentModel = new ResidentModel();
    }

    /**
     * Listado de residentes con cálculo dinámico de cartera vencida
     */
    public function list(): void {
        $this->requireMethod('GET');
        $id_se = $this->resolveCommunityId($this->requestedCommunityId());
        $filter = $this->getQueryString('filter', 'ALL');
        $search = $this->getQueryString('search', '');

        $residents = $this->residentModel->getResidents($id_se, $filter, $search);
        Response::success(['residents' => $residents]);
    }

    /**
     * Alterna o actualiza el estatus del residente (ACTIVE / SUSPENDED)
     */
    public function updateStatus(): void {
        $this->requireMethod(['POST', 'PATCH']);
        $input = $this->getJsonInput();
        $residentId = (int)($input['residentId'] ?? 0);
        $status = strtoupper(trim((string)($input['status'] ?? '')));

        if ($residentId <= 0 || !in_array($status, ['ACTIVE', 'SUSPENDED'], true)) {
            Response::error('Parámetros residentId o status inválidos.', 400);
        }

        // El residente debe pertenecer a alguna comunidad que administre el usuario autenticado
        $residentServices = (new UserModel())->getServiceIds($residentId);
        $allowed = array_filter($residentServices, fn(int $id) => $this->canAccessCommunity($id));
        if (!$allowed) {
            Response::error('El residente no pertenece a una comunidad bajo su administración.', 403);
        }

        $ok = $this->residentModel->updateStatus($residentId, $status);
        if (!$ok) {
            Response::error('No se pudo actualizar el estatus en la base de datos.', 500);
        }

        $targetSe = (int)(reset($allowed) ?: 0);
        AuditModel::record(
            $targetSe,
            $this->authUserId(),
            $this->authRole(),
            'residentes',
            $status === 'SUSPENDED' ? 'suspend_access' : 'reactivate_access',
            (string)$residentId,
            ($status === 'SUSPENDED' ? 'Suspensión manual de acceso QR' : 'Reactivación manual de acceso QR') . " (Residente #{$residentId})",
            ['residentId' => $residentId, 'status' => $status]
        );

        Response::success([
            'residentId' => $residentId,
            'status' => $status
        ], 'Estatus de acceso actualizado en la base de datos MySQL.');
    }
}

