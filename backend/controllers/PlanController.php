<?php
// backend/controllers/PlanController.php
declare(strict_types=1);

require_once __DIR__ . '/BaseController.php';
require_once __DIR__ . '/../models/PlanModel.php';

class PlanController extends BaseController {
    private PlanModel $planModel;

    public function __construct() {
        $this->planModel = new PlanModel();
    }

    /**
     * Endpoint /plans: CRUD del catálogo maestro de planes SaaS (solo Administrador General)
     */
    public function plans(): void {
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

        if ($method === 'GET') {
            $search = $this->getQueryString('search', '');
            $plans = $this->planModel->listPlans($search);
            Response::success(['plans' => $plans]);
        } elseif ($method === 'POST') {
            $input = $this->getJsonInput();
            try {
                $plan = $this->planModel->createPlan($input, $this->authUserId());
            } catch (InvalidArgumentException $e) {
                Response::error($e->getMessage(), 400);
            } catch (RuntimeException $e) {
                $code = $e->getCode() === 409 ? 409 : 400;
                Response::error($e->getMessage(), $code);
            }
            Response::success(['plan' => $plan], 'Plan registrado exitosamente.');
        } elseif ($method === 'PUT' || $method === 'PATCH') {
            $input = $this->getJsonInput();
            $idPlan = (int)($input['id'] ?? $this->getQueryInt('id', 0));
            if ($idPlan <= 0) {
                Response::error('ID de plan inválido.', 400);
            }
            try {
                $plan = $this->planModel->updatePlan($idPlan, $input, $this->authUserId());
            } catch (InvalidArgumentException $e) {
                Response::error($e->getMessage(), 400);
            } catch (RuntimeException $e) {
                $code = in_array($e->getCode(), [404, 409], true) ? $e->getCode() : 400;
                Response::error($e->getMessage(), $code);
            }
            Response::success(['plan' => $plan], 'Plan actualizado exitosamente.');
        } elseif ($method === 'DELETE') {
            $input = $this->getJsonInput();
            $idPlan = (int)($this->getQueryInt('id', 0) ?: ($input['id'] ?? 0));
            if ($idPlan <= 0) {
                Response::error('ID de plan inválido.', 400);
            }
            try {
                $this->planModel->deletePlan($idPlan, $this->authUserId());
            } catch (InvalidArgumentException $e) {
                Response::error($e->getMessage(), 400);
            } catch (RuntimeException $e) {
                $code = $e->getCode() === 404 ? 404 : 400;
                Response::error($e->getMessage(), $code);
            }
            Response::success(['deletedId' => $idPlan], 'Plan eliminado exitosamente.');
        } else {
            Response::error('Method Not Allowed', 405);
        }
    }
}
