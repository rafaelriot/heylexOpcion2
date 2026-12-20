<?php
// backend/controllers/VehicleController.php
declare(strict_types=1);

require_once __DIR__ . '/BaseController.php';
require_once __DIR__ . '/../models/VehicleModel.php';
require_once __DIR__ . '/../models/AuditModel.php';

class VehicleController extends BaseController {
    private VehicleModel $vehicleModel;

    public function __construct() {
        $this->vehicleModel = new VehicleModel();
    }

    /**
     * Endpoint /vehicles:
     * - GET: Residente (propios), Admin o Guardia (fraccionamiento + búsqueda por placas)
     * - POST/PUT/DELETE: Residente (propios) o Admin (su fraccionamiento)
     */
    public function vehicles(): void {
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

        if ($method === 'GET') {
            $idSe = $this->resolveCommunityId($this->requestedCommunityId());
            $residentId = $this->isResident() ? $this->authUserId() : ($this->getQueryInt('residentId', 0) ?: null);
            $search = $this->getQueryString('search', '');
            $vehicles = $this->vehicleModel->listVehicles($idSe, $residentId, $search);
            Response::success(['vehicles' => $vehicles]);
        } elseif ($method === 'POST') {
            if (!$this->isResident() && !$this->isAdmin()) {
                Response::error('No tiene permisos para registrar vehículos.', 403);
            }
            $input = $this->getJsonInput();
            if ($this->isResident()) {
                $idSe = $this->resolveCommunityId(null);
                $residentId = $this->authUserId();
            } else {
                $idSe = $this->resolveCommunityId(isset($input['communityId']) ? (int)$input['communityId'] : null);
                $residentId = (int)($input['residentId'] ?? 0);
                if ($residentId <= 0) {
                    Response::error('Selecciona el residente propietario del vehículo.', 400);
                }
            }

            try {
                $veh = $this->vehicleModel->createVehicle($idSe, $residentId, $input);
            } catch (InvalidArgumentException $e) {
                Response::error($e->getMessage(), 400);
            } catch (RuntimeException $e) {
                $code = $e->getCode() === 409 ? 409 : 400;
                Response::error($e->getMessage(), $code);
            }

            AuditModel::record($idSe, $this->authUserId(), $this->authRole(), 'residentes', 'create_vehicle', (string)$veh['id'], "Alta de vehículo placas {$veh['plate']} ({$veh['brand']} {$veh['model']})");
            Response::success(['vehicle' => $veh], 'Vehículo registrado correctamente.');
        } elseif ($method === 'PUT' || $method === 'PATCH') {
            if (!$this->isResident() && !$this->isAdmin()) {
                Response::error('No tiene permisos para editar vehículos.', 403);
            }
            $input = $this->getJsonInput();
            $idVeh = (int)($input['id'] ?? $this->getQueryInt('id', 0));
            if ($idVeh <= 0) {
                Response::error('ID de vehículo inválido.', 400);
            }
            $existing = $this->vehicleModel->findById($idVeh);
            if (!$existing) {
                Response::error('Vehículo no encontrado.', 404);
            }
            if ($this->isResident() && (int)$existing['residentId'] !== $this->authUserId()) {
                Response::error('No puedes editar vehículos de otro residente.', 403);
            }
            if (!$this->isResident() && !$this->canAccessCommunity((int)$existing['communityId'])) {
                Response::error('El vehículo no pertenece a su fraccionamiento.', 403);
            }

            try {
                $veh = $this->vehicleModel->updateVehicle($idVeh, $input);
            } catch (InvalidArgumentException $e) {
                Response::error($e->getMessage(), 400);
            } catch (RuntimeException $e) {
                $code = in_array($e->getCode(), [404, 409], true) ? $e->getCode() : 400;
                Response::error($e->getMessage(), $code);
            }

            AuditModel::record((int)$existing['communityId'], $this->authUserId(), $this->authRole(), 'residentes', 'update_vehicle', (string)$idVeh, "Actualización de vehículo {$veh['plate']}");
            Response::success(['vehicle' => $veh], 'Vehículo actualizado.');
        } elseif ($method === 'DELETE') {
            if (!$this->isResident() && !$this->isAdmin()) {
                Response::error('No tiene permisos para eliminar vehículos.', 403);
            }
            $input = $this->getJsonInput();
            $idVeh = (int)($this->getQueryInt('id', 0) ?: ($input['id'] ?? 0));
            if ($idVeh <= 0) {
                Response::error('ID de vehículo inválido.', 400);
            }
            $existing = $this->vehicleModel->findById($idVeh);
            if (!$existing) {
                Response::error('Vehículo no encontrado.', 404);
            }
            if ($this->isResident() && (int)$existing['residentId'] !== $this->authUserId()) {
                Response::error('No puedes eliminar vehículos de otro residente.', 403);
            }
            if (!$this->isResident() && !$this->canAccessCommunity((int)$existing['communityId'])) {
                Response::error('El vehículo no pertenece a su fraccionamiento.', 403);
            }

            $this->vehicleModel->deleteVehicle($idVeh);
            AuditModel::record((int)$existing['communityId'], $this->authUserId(), $this->authRole(), 'residentes', 'delete_vehicle', (string)$idVeh, "Baja de vehículo placas {$existing['plate']}");
            Response::success(['deletedId' => $idVeh], 'Vehículo eliminado del padrón.');
        } else {
            Response::error('Method Not Allowed', 405);
        }
    }
}
