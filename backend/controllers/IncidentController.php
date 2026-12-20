<?php
// backend/controllers/IncidentController.php
declare(strict_types=1);

require_once __DIR__ . '/BaseController.php';
require_once __DIR__ . '/../models/IncidentModel.php';
require_once __DIR__ . '/../models/AuditModel.php';

class IncidentController extends BaseController {
    private IncidentModel $incidentModel;

    public function __construct() {
        $this->incidentModel = new IncidentModel();
    }

    /**
     * Endpoint /incidents:
     * - GET: Residente (propios), Admin (todos del fraccionamiento), Guardia (emergencias activas o reportes del fraccionamiento)
     * - POST: Residente / Admin / Guardia crean incidencia o alerta de emergencia SOS (nunca bloqueada por mora)
     * - PUT/PATCH: Admin o Guardia actualizan estatus/respuesta
     */
    public function incidents(): void {
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

        if ($method === 'GET') {
            $idSe = $this->resolveCommunityId($this->requestedCommunityId());
            $onlyEmerg = $this->getQueryString('onlyActiveEmergencies', '') === '1';
            $residentId = $this->isResident() ? $this->authUserId() : null;
            $status = $this->getQueryString('status', '');
            $type = $this->getQueryString('type', '');

            $rows = $this->incidentModel->listIncidents($idSe, $residentId, $status, $type, $onlyEmerg);
            Response::success(['incidents' => $rows]);
        } elseif ($method === 'POST') {
            $input = $this->getJsonInput();
            $idSe = $this->isResident()
                ? $this->resolveCommunityId(null)
                : $this->resolveCommunityId(isset($input['communityId']) ? (int)$input['communityId'] : null);

            try {
                $inc = $this->incidentModel->createIncident($idSe, $this->authUserId(), $input);
            } catch (InvalidArgumentException $e) {
                Response::error($e->getMessage(), 400);
            }

            AuditModel::record(
                $idSe,
                $this->authUserId(),
                $this->authRole(),
                'seguridad',
                $inc['type'] === 'emergencia' ? 'trigger_sos' : 'create_incident',
                (string)$inc['id'],
                ($inc['type'] === 'emergencia' ? 'ALERTA SOS: ' : 'Incidencia: ') . $inc['title']
            );
            $msg = $inc['type'] === 'emergencia'
                ? 'Alerta de emergencia enviada de inmediato a Caseta de Seguridad.'
                : 'Reporte registrado correctamente.';
            Response::success(['incident' => $inc], $msg);
        } elseif ($method === 'PUT' || $method === 'PATCH') {
            if ($this->isResident()) {
                Response::error('Solo Administración o Caseta pueden actualizar el seguimiento de incidencias.', 403);
            }
            $input = $this->getJsonInput();
            $idInc = (int)($input['id'] ?? $this->getQueryInt('id', 0));
            if ($idInc <= 0) {
                Response::error('ID de incidencia inválido.', 400);
            }
            $existing = $this->incidentModel->findById($idInc);
            if (!$existing) {
                Response::error('Incidencia no encontrada.', 404);
            }
            if (!$this->canAccessCommunity((int)$existing['communityId'])) {
                Response::error('La incidencia no pertenece a su fraccionamiento.', 403);
            }

            try {
                $updated = $this->incidentModel->updateIncident($idInc, $this->authUserId(), $input);
            } catch (RuntimeException $e) {
                Response::error($e->getMessage(), $e->getCode() === 404 ? 404 : 400);
            }

            AuditModel::record(
                (int)$existing['communityId'],
                $this->authUserId(),
                $this->authRole(),
                'seguridad',
                'update_incident',
                (string)$idInc,
                "Seguimiento incidencia #{$idInc} -> {$updated['status']}"
            );
            Response::success(['incident' => $updated], 'Seguimiento de incidencia actualizado.');
        } else {
            Response::error('Method Not Allowed', 405);
        }
    }
}
