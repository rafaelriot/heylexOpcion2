<?php
// backend/models/ComunicadoModel.php
declare(strict_types=1);

require_once __DIR__ . '/BaseModel.php';

class ComunicadoModel extends BaseModel {
    /**
     * Obtiene comunicados activos (para portal) o todos los vigentes/borradores (para panel admin)
     */
    public function getActive(int $id_se, bool $includeAll = false): array {
        $this->requireConnection();
        $where = "c.id_se = ? AND c.activo_com = 'y'";
        if (!$includeAll) {
            $where .= " AND c.estado_com = 'activo'";
        }
        $stmt = $this->pdo->prepare("
            SELECT c.*, CONCAT(COALESCE(a.directorio_ad, ''), COALESCE(a.archivo_ad, '')) AS url_ad
            FROM appcomunicados c
            LEFT JOIN adjuntos a ON c.id_com = a.id_com
            WHERE {$where}
            ORDER BY c.fecha_com DESC, c.id_com DESC
        ");
        $stmt->execute([$id_se]);
        return $stmt->fetchAll();
    }

    public function findById(int $idCom): ?array {
        $this->requireConnection();
        $stmt = $this->pdo->prepare("SELECT * FROM appcomunicados WHERE id_com = ? AND activo_com = 'y' LIMIT 1");
        $stmt->execute([$idCom]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function createComunicado(int $idSe, int $authorId, array $data): array {
        $this->requireConnection();
        $title = trim((string)($data['title'] ?? ''));
        $content = trim((string)($data['content'] ?? ''));
        if ($title === '' || $content === '') {
            throw new InvalidArgumentException('Título y contenido del comunicado son obligatorios.');
        }

        $rawType = (string)($data['type'] ?? 'aviso');
        $rawPrio = (string)($data['priority'] ?? 'normal');
        $rawAud = (string)($data['audience'] ?? 'todos');
        $rawStatus = (string)($data['status'] ?? 'activo');
        $type = in_array($rawType, ['general', 'aviso', 'finanzas', 'seguridad'], true) ? $rawType : 'aviso';
        $priority = in_array($rawPrio, ['baja', 'normal', 'alta', 'urgente'], true) ? $rawPrio : 'normal';
        $audience = in_array($rawAud, ['todos', 'residentes', 'administradores', 'personal'], true) ? $rawAud : 'todos';
        $status = in_array($rawStatus, ['borrador', 'activo', 'archivado'], true) ? $rawStatus : 'activo';

        $stmt = $this->pdo->prepare("
            INSERT INTO appcomunicados (
                id_se, id_ua, origen_com, titulo_com, contenido_com,
                tipo_com, prioridad_com, requiereconfirmacion_com, fecha_com, audiencia_com, estado_com, activo_com, idalta_com
            ) VALUES (?, ?, 'web', ?, ?, ?, ?, 'n', NOW(), ?, ?, 'y', ?)
        ");
        $stmt->execute([$idSe, $authorId, $title, $content, $type, $priority, $audience, $status, $authorId]);
        $newId = (int)$this->pdo->lastInsertId();
        return $this->findById($newId);
    }

    public function updateComunicado(int $idCom, int $modifierId, array $data): array {
        $this->requireConnection();
        $existing = $this->findById($idCom);
        if (!$existing) {
            throw new RuntimeException('Comunicado no encontrado.', 404);
        }

        $title = trim((string)($data['title'] ?? $existing['titulo_com']));
        $content = trim((string)($data['content'] ?? $existing['contenido_com']));
        if ($title === '' || $content === '') {
            throw new InvalidArgumentException('Título y contenido del comunicado son obligatorios.');
        }

        $type = in_array(($data['type'] ?? $existing['tipo_com']), ['general', 'aviso', 'finanzas', 'seguridad'], true)
            ? ($data['type'] ?? $existing['tipo_com']) : $existing['tipo_com'];
        $priority = in_array(($data['priority'] ?? $existing['prioridad_com']), ['baja', 'normal', 'alta', 'urgente'], true)
            ? ($data['priority'] ?? $existing['prioridad_com']) : $existing['prioridad_com'];
        $audience = in_array(($data['audience'] ?? $existing['audiencia_com']), ['todos', 'residentes', 'administradores', 'personal'], true)
            ? ($data['audience'] ?? $existing['audiencia_com']) : $existing['audiencia_com'];
        $status = in_array(($data['status'] ?? $existing['estado_com']), ['borrador', 'pendiente', 'activo', 'publicado', 'cancelado', 'archivado', 'expirado'], true)
            ? ($data['status'] ?? $existing['estado_com']) : $existing['estado_com'];

        $this->pdo->prepare("
            UPDATE appcomunicados
            SET titulo_com = ?, contenido_com = ?, tipo_com = ?, prioridad_com = ?,
                audiencia_com = ?, estado_com = ?, idmodif_com = ?, fechamodif_com = NOW()
            WHERE id_com = ?
        ")->execute([$title, $content, $type, $priority, $audience, $status, $modifierId, $idCom]);

        return $this->findById($idCom);
    }

    public function deleteComunicado(int $idCom, int $modifierId): void {
        $this->requireConnection();
        $existing = $this->findById($idCom);
        if (!$existing) {
            throw new RuntimeException('Comunicado no encontrado.', 404);
        }
        $this->pdo->prepare("UPDATE appcomunicados SET activo_com = 'n', estado_com = 'archivado', idmodif_com = ?, fechamodif_com = NOW() WHERE id_com = ?")
            ->execute([$modifierId, $idCom]);
    }
}
