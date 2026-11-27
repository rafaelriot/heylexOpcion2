<?php
// backend/controllers/ComunicadoController.php
declare(strict_types=1);

require_once __DIR__ . '/BaseController.php';
require_once __DIR__ . '/../models/ComunicadoModel.php';

class ComunicadoController extends BaseController {
    private ComunicadoModel $comunicadoModel;

    public function __construct() {
        $this->comunicadoModel = new ComunicadoModel();
    }

    /**
     * Endpoint /comunicados: GET listado (todos pueden ver activos; admin ve todos), POST/PUT/DELETE (solo admin)
     */
    public function list(): void {
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

        if ($method === 'GET') {
            $id_se = $this->resolveCommunityId($this->requestedCommunityId());
            $includeAll = $this->isAdmin() && $this->getQueryString('includeAll', '') === '1';
            $comunicados = $this->comunicadoModel->getActive($id_se, $includeAll);
            Response::success(['comunicados' => $comunicados]);
        }

        if (!$this->isAdmin()) {
            Response::error('Solo administradores pueden gestionar comunicados.', 403);
        }

        $input = $this->getJsonInput();
        if ($method === 'POST') {
            $id_se = $this->resolveCommunityId(isset($input['communityId']) ? (int)$input['communityId'] : $this->requestedCommunityId());
            try {
                $row = $this->comunicadoModel->createComunicado($id_se, $this->authUserId(), $input);
            } catch (InvalidArgumentException $e) {
                Response::error($e->getMessage(), 400);
            }
            Response::success(['comunicado' => $row], 'Comunicado registrado exitosamente.');
        } elseif ($method === 'PUT' || $method === 'PATCH') {
            $idCom = (int)($input['id'] ?? $this->getQueryInt('id', 0));
            if ($idCom <= 0) {
                Response::error('ID de comunicado inválido.', 400);
            }
            $existing = $this->comunicadoModel->findById($idCom);
            if (!$existing) {
                Response::error('Comunicado no encontrado.', 404);
            }
            if (!$this->canAccessCommunity((int)$existing['id_se'])) {
                Response::error('El comunicado no pertenece a su fraccionamiento.', 403);
            }
            try {
                $row = $this->comunicadoModel->updateComunicado($idCom, $this->authUserId(), $input);
            } catch (InvalidArgumentException $e) {
                Response::error($e->getMessage(), 400);
            } catch (RuntimeException $e) {
                Response::error($e->getMessage(), $e->getCode() === 404 ? 404 : 400);
            }
            Response::success(['comunicado' => $row], 'Comunicado actualizado.');
        } elseif ($method === 'DELETE') {
            $idCom = (int)($this->getQueryInt('id', 0) ?: ($input['id'] ?? 0));
            if ($idCom <= 0) {
                Response::error('ID de comunicado inválido.', 400);
            }
            $existing = $this->comunicadoModel->findById($idCom);
            if (!$existing) {
                Response::error('Comunicado no encontrado.', 404);
            }
            if (!$this->canAccessCommunity((int)$existing['id_se'])) {
                Response::error('El comunicado no pertenece a su fraccionamiento.', 403);
            }
            $this->comunicadoModel->deleteComunicado($idCom, $this->authUserId());
            Response::success(['deletedId' => $idCom], 'Comunicado eliminado.');
        } else {
            Response::error('Method Not Allowed', 405);
        }
    }
}
