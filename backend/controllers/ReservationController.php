<?php
// backend/controllers/ReservationController.php
declare(strict_types=1);

require_once __DIR__ . '/BaseController.php';
require_once __DIR__ . '/../models/ReservationModel.php';
require_once __DIR__ . '/../models/UserModel.php';
require_once __DIR__ . '/../models/AuditModel.php';

class ReservationController extends BaseController {
    private ReservationModel $reservationModel;

    public function __construct() {
        $this->reservationModel = new ReservationModel();
    }

    /**
     * Endpoint /reservations:
     * - GET: lista reservas (residente ve solo las suyas + puede pedir slots ocupados con ?slots=1&amenidadId=...&date=...)
     * - POST: crea reserva (bloquea residentes morosos/suspendidos; anti-traslape; genera cuota si costo > 0)
     * - PUT/PATCH/DELETE: cancela o actualiza estatus
     */
    public function reservations(): void {
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

        if ($method === 'GET') {
            $idSe = $this->resolveCommunityId($this->requestedCommunityId());
            if ($this->getQueryString('slots', '') === '1') {
                $amId = $this->getQueryInt('amenidadId', 0);
                $date = $this->getQueryString('date', '');
                if ($amId <= 0 || $date === '') {
                    Response::error('amenidadId y date son obligatorios para consultar disponibilidad.', 400);
                }
                $slots = $this->reservationModel->getOccupiedSlots($idSe, $amId, $date);
                Response::success(['slots' => $slots]);
            }

            $residentId = $this->isResident() ? $this->authUserId() : ($this->getQueryInt('residentId', 0) ?: null);
            $amenidadId = $this->getQueryInt('amenidadId', 0) ?: null;
            $date = $this->getQueryString('date', '');
            $status = $this->getQueryString('status', '');

            $rows = $this->reservationModel->listReservations($idSe, $residentId, $amenidadId, $date, $status);
            Response::success(['reservations' => $rows]);
        } elseif ($method === 'POST') {
            if (!$this->isResident() && !$this->isAdmin()) {
                Response::error('No tiene permisos para crear reservaciones.', 403);
            }
            $input = $this->getJsonInput();
            if ($this->isResident()) {
                $idSe = $this->resolveCommunityId(null);
                $residentId = $this->authUserId();
                $userModel = new UserModel();
                $uRow = $userModel->findById($residentId);
                if (!$uRow) {
                    Response::error('Usuario no encontrado.', 404);
                }
                $membership = $userModel->getMembershipDetails($residentId, $idSe, $uRow);
                if (($membership['status'] ?? '') !== 'ACTIVE') {
                    Response::error(
                        $membership['suspensionReason'] ?? 'Tu cuenta tiene cuotas vencidas o acceso suspendido y no puede reservar amenidades.',
                        403
                    );
                }
            } else {
                $idSe = $this->resolveCommunityId(isset($input['communityId']) ? (int)$input['communityId'] : null);
                $residentId = (int)($input['residentId'] ?? 0) ?: $this->authUserId();
            }

            try {
                $res = $this->reservationModel->createReservation($idSe, $residentId, $input);
            } catch (InvalidArgumentException $e) {
                Response::error($e->getMessage(), 400);
            } catch (RuntimeException $e) {
                $code = in_array($e->getCode(), [404, 409], true) ? $e->getCode() : 400;
                Response::error($e->getMessage(), $code);
            }

            AuditModel::record(
                $idSe,
                $this->authUserId(),
                $this->authRole(),
                'amenidades',
                'create_reservation',
                (string)$res['id'],
                "Reservación de {$res['amenidadName']} ({$res['date']} {$res['startTime']}-{$res['endTime']})"
            );
            $msg = $res['cost'] > 0
                ? 'Reservación registrada como pendiente de pago. Se generó la cuota en tu estado de cuenta para liquidarla en línea o por SPEI.'
                : 'Reservación confirmada exitosamente.';
            Response::success(['reservation' => $res], $msg);
        } elseif ($method === 'PUT' || $method === 'PATCH' || $method === 'DELETE') {
            $input = $this->getJsonInput();
            $idRes = (int)($this->getQueryInt('id', 0) ?: ($input['id'] ?? 0));
            if ($idRes <= 0) {
                Response::error('ID de reservación inválido.', 400);
            }
            $existing = $this->reservationModel->findById($idRes);
            if (!$existing) {
                Response::error('Reservación no encontrada.', 404);
            }
            if ($this->isResident()) {
                if ((int)$existing['residentId'] !== $this->authUserId()) {
                    Response::error('No puedes modificar reservaciones de otro residente.', 403);
                }
                $newStatus = 'cancelada';
            } else {
                if (!$this->isAdmin() || !$this->canAccessCommunity((int)$existing['communityId'])) {
                    Response::error('No tienes permiso sobre esta reservación.', 403);
                }
                $newStatus = ($method === 'DELETE') ? 'cancelada' : strtolower(trim((string)($input['status'] ?? 'cancelada')));
            }

            try {
                $updated = $this->reservationModel->updateStatus($idRes, $newStatus);
            } catch (InvalidArgumentException $e) {
                Response::error($e->getMessage(), 400);
            } catch (RuntimeException $e) {
                Response::error($e->getMessage(), $e->getCode() === 404 ? 404 : 400);
            }

            AuditModel::record(
                (int)$existing['communityId'],
                $this->authUserId(),
                $this->authRole(),
                'amenidades',
                'update_reservation_' . $newStatus,
                (string)$idRes,
                "Reservación #{$idRes} ({$existing['amenidadName']}) marcada como {$newStatus}"
            );
            Response::success(['reservation' => $updated], 'Reservación actualizada.');
        } else {
            Response::error('Method Not Allowed', 405);
        }
    }
}
