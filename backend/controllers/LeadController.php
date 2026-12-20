<?php
// backend/controllers/LeadController.php
declare(strict_types=1);

require_once __DIR__ . '/BaseController.php';
require_once __DIR__ . '/../models/LeadModel.php';
require_once __DIR__ . '/../services/NotificationService.php';

class LeadController extends BaseController {
    private LeadModel $leadModel;

    public function __construct() {
        $this->leadModel = new LeadModel();
    }

    /**
     * Endpoint /leads:
     * - POST (público): registra solicitud de cotización B2B desde landing page.
     * - GET / PUT (solo ADMINISTRADOR_GENERAL): consulta y da seguimiento a cotizaciones.
     */
    public function leads(): void {
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

        if ($method === 'POST') {
            $input = $this->getJsonInput();
            try {
                $lead = $this->leadModel->createLead($input);
            } catch (InvalidArgumentException $e) {
                Response::error($e->getMessage(), 400);
            }
            $pdo = Database::getConnection();
            if ($pdo) {
                NotificationService::notifyNewB2BLead($pdo, $lead);
            }
            Response::success(['lead' => $lead, 'folio' => $lead['folio']], 'Solicitud de cotización registrada exitosamente.');
        }

        $this->authenticate([self::ROLE_ADMIN_GENERAL]);

        if ($method === 'GET') {
            $status = $this->getQueryString('status', '');
            $search = $this->getQueryString('search', '');
            $leads = $this->leadModel->listLeads($status, $search);
            Response::success(['leads' => $leads]);
        } elseif ($method === 'PUT' || $method === 'PATCH') {
            $input = $this->getJsonInput();
            $idLead = (int)($input['id'] ?? $this->getQueryInt('id', 0));
            if ($idLead <= 0) {
                Response::error('ID de solicitud inválido.', 400);
            }
            $status = (string)($input['status'] ?? '');
            $notes = (string)($input['internalNotes'] ?? '');
            try {
                $lead = $this->leadModel->updateLeadStatus($idLead, $status, $notes);
            } catch (InvalidArgumentException $e) {
                Response::error($e->getMessage(), 400);
            } catch (RuntimeException $e) {
                $code = $e->getCode() === 404 ? 404 : 400;
                Response::error($e->getMessage(), $code);
            }
            Response::success(['lead' => $lead], 'Cotización actualizada.');
        } elseif ($method === 'DELETE') {
            $idLead = $this->getQueryInt('id', 0);
            if ($idLead <= 0) {
                Response::error('ID de solicitud inválido.', 400);
            }
            $this->leadModel->deleteLead($idLead);
            Response::success(['deletedId' => $idLead], 'Cotización eliminada.');
        } else {
            Response::error('Method Not Allowed', 405);
        }
    }
}
