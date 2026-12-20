-- ==============================================================================
-- HEYLEX - Migración Incremental Segura: Paquete B
-- (#4 Reservaciones de Amenidades, #5 Padrón de Vehículos, #8 Incidencias/SOS)
-- 100% Idempotente — Segura para ejecutar en Hostinger / XAMPP sobre BD en vivo
-- ==============================================================================

CREATE TABLE IF NOT EXISTS `appreservas` (
  `id_res` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_se` double UNSIGNED NOT NULL DEFAULT 0,
  `id_rec` double UNSIGNED NOT NULL COMMENT 'FK apprecursos (amenidad)',
  `id_u` int(10) UNSIGNED NOT NULL COMMENT 'Residente titular',
  `fecha_res` date NOT NULL,
  `horainicio_res` time NOT NULL,
  `horafin_res` time NOT NULL,
  `invitados_res` int(10) UNSIGNED NOT NULL DEFAULT 1,
  `notas_res` varchar(300) NOT NULL DEFAULT '',
  `costo_res` decimal(10,2) NOT NULL DEFAULT 0.00,
  `id_cuo` double UNSIGNED DEFAULT NULL COMMENT 'Cuota generada automáticamente si costo_res > 0',
  `estado_res` enum('confirmada','pendiente_pago','cancelada','completada') NOT NULL DEFAULT 'confirmada',
  `fechaalta_res` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_res`),
  KEY `idx_res_se_fecha` (`id_se`, `fecha_res`),
  KEY `idx_res_rec_fecha` (`id_rec`, `fecha_res`, `estado_res`),
  KEY `idx_res_usuario` (`id_u`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT='Reservaciones de amenidades con control anti-traslape y cobro integrado';

CREATE TABLE IF NOT EXISTS `appvehiculos` (
  `id_veh` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_se` double UNSIGNED NOT NULL DEFAULT 0,
  `id_u` int(10) UNSIGNED NOT NULL COMMENT 'Residente propietario',
  `placas_veh` varchar(20) NOT NULL,
  `marca_veh` varchar(60) NOT NULL DEFAULT '',
  `modelo_veh` varchar(60) NOT NULL DEFAULT '',
  `color_veh` varchar(40) NOT NULL DEFAULT '',
  `anio_veh` varchar(10) NOT NULL DEFAULT '',
  `tag_veh` varchar(40) NOT NULL DEFAULT '',
  `activo_veh` enum('y','n') NOT NULL DEFAULT 'y',
  `fechaalta_veh` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_veh`),
  KEY `idx_veh_se_placas` (`id_se`, `placas_veh`),
  KEY `idx_veh_usuario` (`id_u`, `activo_veh`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT='Padrón de vehículos y placas autorizadas por residente para verificación en Caseta';

CREATE TABLE IF NOT EXISTS `appincidencias` (
  `id_inc` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_se` double UNSIGNED NOT NULL DEFAULT 0,
  `id_u` int(10) UNSIGNED NOT NULL COMMENT 'Usuario reportante',
  `tipo_inc` enum('emergencia','seguridad','mantenimiento','ruido','otro') NOT NULL DEFAULT 'mantenimiento',
  `prioridad_inc` enum('baja','media','alta','critica') NOT NULL DEFAULT 'media',
  `titulo_inc` varchar(160) NOT NULL,
  `descripcion_inc` text NOT NULL,
  `ubicacion_inc` varchar(160) NOT NULL DEFAULT '',
  `estado_inc` enum('abierto','en_proceso','resuelto','cerrado') NOT NULL DEFAULT 'abierto',
  `respuesta_inc` text DEFAULT NULL,
  `idatendio_inc` int(10) UNSIGNED DEFAULT NULL,
  `fechaalta_inc` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `fechacierre_inc` datetime DEFAULT NULL,
  PRIMARY KEY (`id_inc`),
  KEY `idx_inc_se_estado` (`id_se`, `estado_inc`, `tipo_inc`),
  KEY `idx_inc_usuario` (`id_u`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT='Reportes de incidencias, mantenimiento y alertas de emergencia (SOS) a Caseta';
