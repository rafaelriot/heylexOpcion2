<?php
// backend/controllers/LicenseController.php
declare(strict_types=1);

require_once __DIR__ . '/BaseController.php';
require_once __DIR__ . '/../models/LicenseModel.php';
require_once __DIR__ . '/../models/AuditModel.php';

class LicenseController extends BaseController {
    private LicenseModel $licenseModel;

    public function __construct() {
        $this->licenseModel = new LicenseModel();
    }

    /**
     * Endpoint /licenses: CRUD del catálogo independiente de planes y licencias (solo Administrador General)
     */
    public function licenses(): void {
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

        if ($method === 'GET') {
            $search = $this->getQueryString('search', '');
            $licenses = $this->licenseModel->listLicenses($search);
            Response::success(['licenses' => $licenses]);
        } elseif ($method === 'POST') {
            $input = $this->getJsonInput();
            try {
                $license = $this->licenseModel->createLicense($input, $this->authUserId());
            } catch (InvalidArgumentException $e) {
                Response::error($e->getMessage(), 400);
            } catch (RuntimeException $e) {
                $code = $e->getCode() === 409 ? 409 : 400;
                Response::error($e->getMessage(), $code);
            }
            AuditModel::record(0, $this->authUserId(), $this->authRole(), 'licencias', 'create_license', (string)($license['id'] ?? ''), "Emisión de licencia {$license['plan']} ({$license['key']})");
            Response::success(['license' => $license], 'Licencia registrada exitosamente.');
        } elseif ($method === 'PUT' || $method === 'PATCH') {
            $input = $this->getJsonInput();
            $idLic = (int)($input['id'] ?? $this->getQueryInt('id', 0));
            if ($idLic <= 0) {
                Response::error('ID de licencia inválido.', 400);
            }
            try {
                $license = $this->licenseModel->updateLicense($idLic, $input, $this->authUserId());
            } catch (InvalidArgumentException $e) {
                Response::error($e->getMessage(), 400);
            } catch (RuntimeException $e) {
                $code = in_array($e->getCode(), [404, 409], true) ? $e->getCode() : 400;
                Response::error($e->getMessage(), $code);
            }
            AuditModel::record((int)($license['assignedCommunityId'] ?? 0), $this->authUserId(), $this->authRole(), 'licencias', 'update_license', (string)$idLic, "Actualización de licencia {$license['key']} (estado: {$license['status']})");
            Response::success(['license' => $license], 'Licencia actualizada exitosamente.');
        } elseif ($method === 'DELETE') {
            $input = $this->getJsonInput();
            $idLic = (int)($this->getQueryInt('id', 0) ?: ($input['id'] ?? 0));
            if ($idLic <= 0) {
                Response::error('ID de licencia inválido.', 400);
            }
            try {
                $this->licenseModel->deleteLicense($idLic, $this->authUserId());
            } catch (InvalidArgumentException $e) {
                Response::error($e->getMessage(), 400);
            } catch (RuntimeException $e) {
                $code = $e->getCode() === 404 ? 404 : 400;
                Response::error($e->getMessage(), $code);
            }
            AuditModel::record(0, $this->authUserId(), $this->authRole(), 'licencias', 'delete_license', (string)$idLic, "Eliminación de licencia #{$idLic}");
            Response::success(['deletedId' => $idLic], 'Licencia eliminada exitosamente.');
        } else {
            Response::error('Method Not Allowed', 405);
        }
    }

    /**
     * Endpoint /activate_license: Permite al Administrador del fraccionamiento ingresar el código de licencia
     */
    public function activate(): void {
        $this->requireMethod('POST');
        $input = $this->getJsonInput();
        $code = trim((string)($input['code'] ?? ''));
        $communityId = $this->resolveCommunityId((int)($input['communityId'] ?? 0));

        try {
            $status = $this->licenseModel->activateForCommunity($code, $communityId, $this->authUserId());
        } catch (InvalidArgumentException $e) {
            Response::error($e->getMessage(), 400);
        } catch (RuntimeException $e) {
            $codeStatus = in_array($e->getCode(), [404, 409], true) ? $e->getCode() : 400;
            Response::error($e->getMessage(), $codeStatus);
        }

        AuditModel::record($communityId, $this->authUserId(), $this->authRole(), 'licencias', 'activate_license', (string)($status['id'] ?? ''), "Activación de licencia {$code} en fraccionamiento #{$communityId}");
        Response::success(
            ['communityLicense' => $status],
            'Licencia activada correctamente. Todas las herramientas del panel han sido habilitadas.'
        );
    }
}
