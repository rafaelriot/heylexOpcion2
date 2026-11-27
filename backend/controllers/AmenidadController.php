<?php
// backend/controllers/AmenidadController.php
declare(strict_types=1);

require_once __DIR__ . '/BaseController.php';
require_once __DIR__ . '/../models/AmenidadModel.php';

class AmenidadController extends BaseController {
    private AmenidadModel $amenidadModel;

    public function __construct() {
        $this->amenidadModel = new AmenidadModel();
    }

    /**
     * Endpoint /amenidades: GET listado de recursos, POST/PUT/DELETE (solo admin)
     */
    public function list(): void {
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

        if ($method === 'GET') {
            $id_se = $this->resolveCommunityId($this->requestedCommunityId());
            $amenidades = $this->amenidadModel->getActive($id_se);
            Response::success(['amenidades' => $amenidades]);
        }

        if (!$this->isAdmin()) {
            Response::error('Solo administradores pueden gestionar amenidades.', 403);
        }

        $input = $this->getJsonInput();
        if ($method === 'POST') {
            $id_se = $this->resolveCommunityId(isset($input['communityId']) ? (int)$input['communityId'] : $this->requestedCommunityId());
            try {
                $row = $this->amenidadModel->createAmenidad($id_se, $this->authUserId(), $input);
            } catch (InvalidArgumentException $e) {
                Response::error($e->getMessage(), 400);
            }
            Response::success(['amenidad' => $row], 'Amenidad registrada exitosamente.');
        } elseif ($method === 'PUT' || $method === 'PATCH') {
            $idRec = (int)($input['id'] ?? $this->getQueryInt('id', 0));
            if ($idRec <= 0) {
                Response::error('ID de amenidad inválido.', 400);
            }
            $existing = $this->amenidadModel->findById($idRec);
            if (!$existing) {
                Response::error('Amenidad no encontrada.', 404);
            }
            if (!$this->canAccessCommunity((int)$existing['id_se'])) {
                Response::error('La amenidad no pertenece a su fraccionamiento.', 403);
            }
            try {
                $row = $this->amenidadModel->updateAmenidad($idRec, $this->authUserId(), $input);
            } catch (InvalidArgumentException $e) {
                Response::error($e->getMessage(), 400);
            } catch (RuntimeException $e) {
                Response::error($e->getMessage(), $e->getCode() === 404 ? 404 : 400);
            }
            Response::success(['amenidad' => $row], 'Amenidad actualizada.');
        } elseif ($method === 'DELETE') {
            $idRec = (int)($this->getQueryInt('id', 0) ?: ($input['id'] ?? 0));
            if ($idRec <= 0) {
                Response::error('ID de amenidad inválido.', 400);
            }
            $existing = $this->amenidadModel->findById($idRec);
            if (!$existing) {
                Response::error('Amenidad no encontrada.', 404);
            }
            if (!$this->canAccessCommunity((int)$existing['id_se'])) {
                Response::error('La amenidad no pertenece a su fraccionamiento.', 403);
            }
            $this->amenidadModel->deleteAmenidad($idRec, $this->authUserId());
            Response::success(['deletedId' => $idRec], 'Amenidad eliminada.');
        } else {
            Response::error('Method Not Allowed', 405);
        }
    }
}
