<?php
// backend/cron_monthly_cuotas.php
// Script idempotente para Hostinger Cron Job (ejecutar día 1 de cada mes):
//   CLI:  /usr/bin/php /home/uXXXX/domains/.../public_html/backend/cron_monthly_cuotas.php
//   HTTP: GET /backend/cron_monthly_cuotas.php?secret=<CRON_SECRET>
declare(strict_types=1);

require_once __DIR__ . '/config/env.php';
require_once __DIR__ . '/config/Database.php';
require_once __DIR__ . '/models/FinanceModel.php';
require_once __DIR__ . '/models/AuditModel.php';

$isCli = (PHP_SAPI === 'cli');
if (!$isCli) {
    header('Content-Type: application/json; charset=utf-8');
    $expected = trim((string)heylex_env('CRON_SECRET', ''));
    $provided = trim((string)($_GET['secret'] ?? ($_SERVER['HTTP_X_CRON_SECRET'] ?? '')));
    if ($expected === '' || $provided === '' || !hash_equals($expected, $provided)) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'Acceso no autorizado al cron.']);
        exit;
    }
}

$period = $isCli && !empty($argv[1])
    ? trim((string)$argv[1])
    : trim((string)($_GET['period'] ?? date('Y-m')));

try {
    $pdo = Database::getConnection();
    if (!$pdo) {
        throw new RuntimeException('Base de datos no disponible.');
    }
    $overdueSynced = FinanceModel::syncOverdueCuotas($pdo);

    $fm = new FinanceModel();
    $communityIds = $fm->getAutoGenerateCommunityIds();
    $results = [];
    foreach ($communityIds as $idSe) {
        try {
            $res = $fm->generateMonthlyCuotas($idSe, $period);
            AuditModel::record($idSe, 0, 6, 'finanzas', 'cron_monthly_cuotas', $period, "Cron {$period}: {$res['createdCount']} creadas, {$res['skippedCount']} omitidas");
            $results[] = ['communityId' => $idSe, 'ok' => true] + $res;
        } catch (Throwable $e) {
            $results[] = ['communityId' => $idSe, 'ok' => false, 'error' => $e->getMessage()];
        }
    }

    $output = [
        'ok'             => true,
        'period'         => $period,
        'overdueSynced'  => $overdueSynced,
        'communitiesRun' => count($communityIds),
        'results'        => $results,
        'executedAt'     => date('c'),
    ];
    echo json_encode($output, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n";
} catch (Throwable $e) {
    if (!$isCli) {
        http_response_code(500);
    }
    echo json_encode(['ok' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE) . "\n";
    exit(1);
}
