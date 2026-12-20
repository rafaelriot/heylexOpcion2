<?php
// backend/controllers/AuditController.php
declare(strict_types=1);

require_once __DIR__ . '/BaseController.php';
require_once __DIR__ . '/../models/AuditModel.php';

class AuditController extends BaseController {
    private AuditModel $auditModel;

    public function __construct() {
        $this->auditModel = new AuditModel();
    }

    /**
     * Endpoint GET ?action=audit_logs: historial forense de acciones administrativas
     */
    public function list(): void {
        $this->requireMethod('GET');
        $requestedSe = $this->requestedCommunityId();
        $idSe = $this->isGeneralAdmin()
            ? (int)($requestedSe ?? 0)
            : $this->resolveCommunityId($requestedSe);

        $module = $this->getQueryString('module', 'all');
        $search = $this->getQueryString('search', '');
        $limit = max(1, min(300, $this->getQueryInt('limit', 120)));

        $logs = $this->auditModel->listLogs($idSe, $this->isGeneralAdmin(), $module, $search, $limit);
        Response::success(['logs' => $logs]);
    }
}
