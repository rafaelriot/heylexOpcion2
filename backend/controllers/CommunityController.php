<?php
// backend/controllers/CommunityController.php
declare(strict_types=1);

require_once __DIR__ . '/BaseController.php';
require_once __DIR__ . '/../models/CommunityModel.php';

class CommunityController extends BaseController {
    private CommunityModel $communityModel;

    public function __construct() {
        $this->communityModel = new CommunityModel();
    }

    /**
     * Endpoint público /public_communities: GET catálogo básico (id y nombre) de fraccionamientos activos
     */
    public function publicList(): void {
        $this->requireMethod('GET');
        $pdo = Database::getConnection();
        if (!$pdo) {
            Response::error('Base de datos no disponible.', 503);
        }
        $stmt = $pdo->query("SELECT id_se AS id, nombre_se AS name FROM servicios WHERE activo_se = 'y' ORDER BY nombre_se ASC");
        $rows = array_map(fn(array $r) => [
            'id' => (int)$r['id'],
            'name' => $r['name']
        ], $stmt->fetchAll());
        Response::success(['communities' => $rows]);
    }

    /**
     * Endpoint /community_info: GET datos generales de la comunidad
     */
    public function info(): void {
        $this->requireMethod('GET');
        $id_se = $this->resolveCommunityId($this->requestedCommunityId());
        $data = $this->communityModel->getCommunity($id_se);
        Response::success($data);
    }

    /**
     * Endpoint /community_bank_info: GET datos bancarios SPEI dinámicos para portal de residentes
     */
    public function bankInfo(): void {
        $this->requireMethod('GET');
        $id_se = $this->resolveCommunityId($this->requestedCommunityId());
        $bank = $this->communityModel->getBankInfo($id_se);
        Response::success($bank);
    }

    /**
     * Endpoint /communities: GET lista, POST crea, PUT/PATCH edita, DELETE da de baja lógica
     */
    public function communities(): void {
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

        if ($method === 'GET') {
            $assignedSeId = $this->isGeneralAdmin() ? null : $this->resolveCommunityId(null);
            $communities = $this->communityModel->listCommunities($this->authUserId(), $this->isGeneralAdmin(), $assignedSeId);
            Response::success(['communities' => $communities]);
        } elseif ($method === 'POST') {
            if (!$this->isGeneralAdmin()) {
                Response::error('Solo el Administrador General puede registrar nuevos fraccionamientos.', 403);
            }
            $input = $this->getJsonInput();
            try {
                $community = $this->communityModel->createCommunity($input, $this->authUserId());
            } catch (InvalidArgumentException $e) {
                Response::error($e->getMessage(), 400);
            } catch (RuntimeException $e) {
                $code = $e->getCode() === 409 ? 409 : 400;
                Response::error($e->getMessage(), $code);
            }
            Response::success(['community' => $community], 'Fraccionamiento y licencia registrados exitosamente.');
        } elseif ($method === 'PUT' || $method === 'PATCH') {
            $input = $this->getJsonInput();
            $idSe = (int)($input['communityId'] ?? $this->getQueryInt('id_se', 0));
            if ($idSe <= 0) {
                Response::error('ID de fraccionamiento inválido.', 400);
            }
            if (!$this->isGeneralAdmin()) {
                if (!$this->canAccessCommunity($idSe)) {
                    Response::error('No puedes editar información de otro fraccionamiento.', 403);
                }
                // Admin local solo puede editar datos operativos/SPEI de su propio fraccionamiento (sin cambiar nombre, tipo ni licencia)
                $allowedKeys = ['address', 'description', 'phone', 'whatsapp', 'bank', 'beneficiary', 'clabe'];
                $filtered = [];
                foreach ($allowedKeys as $k) {
                    if (array_key_exists($k, $input)) {
                        $filtered[$k] = $input[$k];
                    }
                }
                $input = $filtered;
            }
            try {
                $community = $this->communityModel->updateCommunity($idSe, $input, $this->authUserId());
            } catch (InvalidArgumentException $e) {
                Response::error($e->getMessage(), 400);
            } catch (RuntimeException $e) {
                $code = in_array($e->getCode(), [404, 409], true) ? $e->getCode() : 400;
                Response::error($e->getMessage(), $code);
            }
            Response::success(['community' => $community], 'Fraccionamiento y licencia actualizados.');
        } elseif ($method === 'DELETE') {
            if (!$this->isGeneralAdmin()) {
                Response::error('Solo el Administrador General puede eliminar fraccionamientos.', 403);
            }
            $input = $this->getJsonInput();
            $idSe = (int)($this->getQueryInt('id_se', 0) ?: ($input['communityId'] ?? 0));
            if ($idSe <= 0) {
                Response::error('ID de fraccionamiento inválido.', 400);
            }
            try {
                $this->communityModel->deleteCommunity($idSe);
            } catch (InvalidArgumentException $e) {
                Response::error($e->getMessage(), 400);
            } catch (RuntimeException $e) {
                $code = $e->getCode() === 404 ? 404 : 400;
                Response::error($e->getMessage(), $code);
            }
            Response::success(['deletedId' => $idSe], 'Fraccionamiento eliminado exitosamente.');
        } else {
            Response::error('Method Not Allowed', 405);
        }
    }
}

