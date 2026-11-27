<?php
// backend/models/AmenidadModel.php
declare(strict_types=1);

require_once __DIR__ . '/BaseModel.php';

class AmenidadModel extends BaseModel {
    /**
     * Obtiene recursos o amenidades activas de una comunidad
     */
    public function getActive(int $id_se): array {
        $this->requireConnection();
        $stmt = $this->pdo->prepare("SELECT * FROM apprecursos WHERE activo_rec = 'y' AND id_se = ? ORDER BY nombre_rec ASC");
        $stmt->execute([$id_se]);
        return $stmt->fetchAll();
    }

    public function findById(int $idRec): ?array {
        $this->requireConnection();
        $stmt = $this->pdo->prepare("SELECT * FROM apprecursos WHERE id_rec = ? AND activo_rec = 'y' LIMIT 1");
        $stmt->execute([$idRec]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function createAmenidad(int $idSe, int $creatorId, array $data): array {
        $this->requireConnection();
        $name = trim((string)($data['name'] ?? ''));
        if ($name === '') {
            throw new InvalidArgumentException('El nombre de la amenidad es obligatorio.');
        }
        $description = trim((string)($data['description'] ?? ''));
        $type = trim((string)($data['type'] ?? 'Inmueble')) ?: 'Inmueble';
        $capacity = max(1, (int)($data['capacity'] ?? 10));
        $cost = max(0.0, (float)($data['cost'] ?? 0.0));
        $rawStatus = (string)($data['status'] ?? 'disponible');
        $status = in_array($rawStatus, ['disponible', 'mantenimiento', 'inactivo'], true) ? $rawStatus : 'disponible';

        $stmt = $this->pdo->prepare("
            INSERT INTO apprecursos (
                id_se, id_cl, nombre_rec, descripcion_rec, tipo_rec,
                capacidad_rec, costo_rec, estado_rec, activo_rec, idalta_rec
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'y', ?)
        ");
        $stmt->execute([$idSe, $idSe, $name, $description, $type, $capacity, $cost, $status, $creatorId]);
        $newId = (int)$this->pdo->lastInsertId();
        return $this->findById($newId);
    }

    public function updateAmenidad(int $idRec, int $modifierId, array $data): array {
        $this->requireConnection();
        $existing = $this->findById($idRec);
        if (!$existing) {
            throw new RuntimeException('Amenidad no encontrada.', 404);
        }
        $name = trim((string)($data['name'] ?? $existing['nombre_rec']));
        if ($name === '') {
            throw new InvalidArgumentException('El nombre de la amenidad es obligatorio.');
        }
        $description = trim((string)($data['description'] ?? $existing['descripcion_rec']));
        $type = trim((string)($data['type'] ?? $existing['tipo_rec'])) ?: 'Inmueble';
        $capacity = max(1, (int)($data['capacity'] ?? $existing['capacidad_rec']));
        $cost = max(0.0, (float)($data['cost'] ?? $existing['costo_rec']));
        $status = in_array(($data['status'] ?? $existing['estado_rec']), ['disponible', 'mantenimiento', 'inactivo'], true)
            ? ($data['status'] ?? $existing['estado_rec']) : $existing['estado_rec'];

        $this->pdo->prepare("
            UPDATE apprecursos
            SET nombre_rec = ?, descripcion_rec = ?, tipo_rec = ?,
                capacidad_rec = ?, costo_rec = ?, estado_rec = ?, idmodif_rec = ?, fechamodif_rec = NOW()
            WHERE id_rec = ?
        ")->execute([$name, $description, $type, $capacity, $cost, $status, $modifierId, $idRec]);

        return $this->findById($idRec);
    }

    public function deleteAmenidad(int $idRec, int $modifierId): void {
        $this->requireConnection();
        $existing = $this->findById($idRec);
        if (!$existing) {
            throw new RuntimeException('Amenidad no encontrada.', 404);
        }
        $this->pdo->prepare("UPDATE apprecursos SET activo_rec = 'n', idmodif_rec = ?, fechamodif_rec = NOW() WHERE id_rec = ?")
            ->execute([$modifierId, $idRec]);
    }
}
