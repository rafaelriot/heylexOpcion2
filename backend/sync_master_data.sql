-- ==============================================================================
-- AVISO: Para instalación limpia en XAMPP usar database/heylex_xampp_install.sql
-- ==============================================================================
-- HEYLEX - SCRIPT MAESTRO DE CONSOLIDACIÓN Y SINCRONIZACIÓN DE DATOS
-- Compatible con XAMPP (seteinc_app) y Hostinger (u980038333_heylex)
-- INSTRUCCIÓN: Selecciona primero tu base de datos en phpMyAdmin antes de
-- ejecutar este archivo (no incluye USE fijo para evitar errores de permisos).
-- Integra: Planes SaaS, Jerarquía RN-01, Residentes, Visitas, Códigos y Finanzas
-- ==============================================================================

-- 1. TABLAS DE PLANES SAAS Y FINANCIERAS CONDOMINALES
CREATE TABLE IF NOT EXISTS `appplanes` (
  `id_plan` int(10) UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'ID Plan SaaS',
  `codigo_plan` varchar(40) NOT NULL,
  `nombre_plan` varchar(100) NOT NULL,
  `descripcion_plan` varchar(255) NOT NULL DEFAULT '',
  `max_activaciones_plan` int(10) UNSIGNED NOT NULL DEFAULT 50 COMMENT 'Límite fijo de residentes activos por licencia',
  `duracion_meses_plan` int(10) UNSIGNED NOT NULL DEFAULT 12,
  `precio_plan` decimal(10,2) NOT NULL DEFAULT 0.00,
  `activo_plan` enum('y','n') NOT NULL DEFAULT 'y',
  `idalta_plan` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `fechaalta_plan` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `idmodif_plan` int(10) UNSIGNED DEFAULT NULL,
  `fechamodif_plan` datetime DEFAULT NULL,
  PRIMARY KEY (`id_plan`),
  UNIQUE KEY `uk_plan_codigo` (`codigo_plan`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Catálogo maestro de planes SaaS HEYLEX';

INSERT IGNORE INTO `appplanes` (
  `id_plan`, `codigo_plan`, `nombre_plan`, `descripcion_plan`,
  `max_activaciones_plan`, `duracion_meses_plan`, `precio_plan`, `activo_plan`
) VALUES
(1, 'PILOTO',     'Plan Piloto / Evaluación', 'Ideal para pruebas operativas de caseta y portal hasta 15 residentes.', 15,  1,    0.00, 'y'),
(2, 'BASICO',     'Plan Residencial Básico',  'Fraccionamientos y privadas pequeñas hasta 50 residentes activos.',     50, 12, 1990.00, 'y'),
(3, 'PRO',        'Plan Residencial Pro',     'Residenciales y condominios medianos hasta 200 residentes activos.',   200, 12, 3990.00, 'y'),
(4, 'ENTERPRISE', 'Plan Enterprise / Macro',  'Desarrollos grandes y corporativos hasta 500 residentes activos.',     500, 12, 7490.00, 'y');

-- Asegurar columna id_plan en applicencias de forma idempotente (MySQL y MariaDB)
SET @has_id_plan := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'applicencias' AND COLUMN_NAME = 'id_plan'
);
SET @sql_add_id_plan := IF(
  @has_id_plan = 0,
  'ALTER TABLE `applicencias` ADD COLUMN `id_plan` int(10) UNSIGNED NOT NULL DEFAULT 0 AFTER `id_se`, ADD KEY `idx_lic_plan` (`id_plan`)',
  'SELECT 1'
);
PREPARE stmt_add_id_plan FROM @sql_add_id_plan;
EXECUTE stmt_add_id_plan;
DEALLOCATE PREPARE stmt_add_id_plan;

-- Vincular licencias legacy sin plan asignado al plan correspondiente
UPDATE `applicencias`
SET `id_plan` = CASE
  WHEN `maximasactivaciones_lic` >= 400 THEN 4
  WHEN `maximasactivaciones_lic` >= 100 THEN 3
  WHEN `maximasactivaciones_lic` >= 30  THEN 2
  ELSE 1
END
WHERE `id_plan` = 0;

CREATE TABLE IF NOT EXISTS `appcuotas` (
  `id_cuo` double UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `id_se` double UNSIGNED NOT NULL COMMENT 'ID Servicio / Fraccionamiento (FK servicios)',
  `id_u` double UNSIGNED NOT NULL COMMENT 'ID Residente Titular (FK usuarios)',
  `concepto_cuo` varchar(150) NOT NULL COMMENT 'Ej. Cuota Mantenimiento Noviembre 2026',
  `tipo_cuo` enum('ordinaria','extraordinaria','amenidad','multa') NOT NULL DEFAULT 'ordinaria',
  `monto_cuo` decimal(10,2) NOT NULL DEFAULT 0.00,
  `fechavencimiento_cuo` date NOT NULL,
  `estado_cuo` enum('pendiente','pagada','vencida','cancelada') NOT NULL DEFAULT 'pendiente',
  `fechageneracion_cuo` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_cuo_servicio` (`id_se`),
  INDEX `idx_cuo_usuario` (`id_u`),
  INDEX `idx_cuo_estado` (`estado_cuo`),
  INDEX `idx_cuo_vencimiento` (`fechavencimiento_cuo`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Registro de cuotas de mantenimiento y adeudos de residentes';

CREATE TABLE IF NOT EXISTS `apppagos` (
  `id_pag` double UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `id_cuo` double UNSIGNED NOT NULL COMMENT 'FK appcuotas',
  `id_u` double UNSIGNED NOT NULL COMMENT 'ID Residente que efectúa el pago',
  `id_ua` double UNSIGNED NOT NULL COMMENT 'ID Administrador que aprobó/registró el cobro',
  `folio_pag` varchar(50) NOT NULL UNIQUE COMMENT 'Folio oficial, ej. REC-2026-00101',
  `monto_pag` decimal(10,2) NOT NULL DEFAULT 0.00,
  `metodo_pag` enum('transferencia','efectivo','tarjeta','deposito') NOT NULL DEFAULT 'transferencia',
  `referencia_pag` varchar(100) NOT NULL DEFAULT '' COMMENT 'Clave de rastreo SPEI o autorización POS',
  `comprobante_url_pag` varchar(255) NOT NULL DEFAULT '' COMMENT 'Ruta de archivo digital (foto o PDF)',
  `fechapago_pag` datetime NOT NULL,
  `estado_pag` enum('verificado','en_revision','rechazado') NOT NULL DEFAULT 'verificado',
  `notas_pag` text DEFAULT NULL,
  `fecharegistro_pag` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_pag_cuo` (`id_cuo`),
  INDEX `idx_pag_usuario` (`id_u`),
  INDEX `idx_pag_admin` (`id_ua`),
  INDEX `idx_pag_fecha` (`fechapago_pag`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Historial de pagos y recibos validados';

CREATE TABLE IF NOT EXISTS `appleads` (
  `id_lead` int(10) UNSIGNED NOT NULL AUTO_INCREMENT,
  `folio_lead` varchar(30) NOT NULL,
  `nombre_lead` varchar(120) NOT NULL,
  `telefono_lead` varchar(30) NOT NULL,
  `email_lead` varchar(120) NOT NULL,
  `sector_lead` varchar(80) NOT NULL DEFAULT 'Residencial / Fraccionamiento',
  `ciudad_lead` varchar(100) NOT NULL DEFAULT '',
  `unidades_lead` varchar(80) NOT NULL DEFAULT '',
  `comentarios_lead` text DEFAULT NULL,
  `estado_lead` enum('nuevo','contactado','cotizado','cerrado') NOT NULL DEFAULT 'nuevo',
  `notas_internas_lead` text DEFAULT NULL,
  `activo_lead` enum('y','n') NOT NULL DEFAULT 'y',
  `fechaalta_lead` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `fechamodif_lead` datetime DEFAULT NULL,
  PRIMARY KEY (`id_lead`),
  UNIQUE KEY `uk_lead_folio` (`folio_lead`),
  KEY `idx_lead_estado` (`estado_lead`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Solicitudes B2B de cotización desde Landing Page';

CREATE TABLE IF NOT EXISTS `apppagos_intentos` (
  `id_intent` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  `tipo_intent` enum('cuota','licencia') NOT NULL,
  `id_se` double UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Fraccionamiento / Comunidad',
  `id_u` int(10) UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Usuario que inicia el pago',
  `id_cuo` double UNSIGNED DEFAULT NULL COMMENT 'Cuota individual (cuando tipo_intent=cuota)',
  `id_lic` double UNSIGNED DEFAULT NULL COMMENT 'Licencia SaaS (cuando tipo_intent=licencia)',
  `id_plan` int(10) UNSIGNED DEFAULT NULL COMMENT 'Plan SaaS seleccionado',
  `proveedor_intent` enum('stripe','sandbox') NOT NULL DEFAULT 'stripe',
  `session_id_intent` varchar(120) NOT NULL,
  `payment_ref_intent` varchar(120) NOT NULL DEFAULT '',
  `monto_intent` decimal(10,2) NOT NULL DEFAULT 0.00,
  `moneda_intent` varchar(10) NOT NULL DEFAULT 'MXN',
  `estado_intent` enum('pendiente','pagado','fallido','expirado') NOT NULL DEFAULT 'pendiente',
  `payload_json` mediumtext DEFAULT NULL,
  `fechapago_intent` datetime DEFAULT NULL,
  `fechaalta_intent` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_intent`),
  UNIQUE KEY `uk_intent_session` (`session_id_intent`),
  KEY `idx_intent_cuota` (`id_cuo`),
  KEY `idx_intent_licencia` (`id_lic`),
  KEY `idx_intent_estado` (`estado_intent`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Intentos y confirmaciones idempotentes de pasarela de pago (Stripe / Sandbox)';


-- 1B. JERARQUÍA OFICIAL DE ADMINISTRADORES (RN-01 / RN-09)
-- Respeta IDs y contraseñas Bcrypt existentes validando por email_u (sin duplicados)
INSERT IGNORE INTO `roles` (`id_ro`, `rol_ro`, `descripcion_ro`, `activo_ro`) VALUES
(3, 'Guardia',               'Guardia de seguridad',                     'y'),
(4, 'Administrador',         'Administrador de Fraccionamiento',         'y'),
(5, 'Residente',             'Residente App',                            'y'),
(6, 'Administrador General', 'Acceso total a todos los fraccionamientos','y');

-- 1B.1 Administrador General global (1..N, rol 6, 0 filas en serviciosusuarios)
INSERT INTO `usuarios` (
  `id_ro`, `id_eu`, `email_u`, `pasword_u`, `tokenqr_u`, `qractivo_u`,
  `nombre_u`, `apaterno_u`, `amaterno_u`, `telefonomovil_u`, `sexo_u`,
  `colonia_u`, `calle_u`, `numero_u`, `numerointerior_u`, `activo_u`, `fecharegistro_u`
)
SELECT
  6, 1, 'admingeneral@heylex.mx', MD5('HeylexAdmin2026!'), 'HLX-ADG-CORP-01', 'y',
  'Dirección', 'General', 'HEYLEX', '+52 993 378 4115', 'h',
  'Corporativo HEYLEX', 'Acceso Global', '0', '', 'y', NOW()
FROM DUAL
WHERE NOT EXISTS (
  SELECT 1 FROM `usuarios` WHERE `email_u` = 'admingeneral@heylex.mx'
);

UPDATE `usuarios`
SET `id_ro` = 6, `id_eu` = 1, `activo_u` = 'y'
WHERE `email_u` = 'admingeneral@heylex.mx';

DELETE su FROM `serviciosusuarios` su
INNER JOIN `usuarios` u ON u.id_u = su.id_u
WHERE u.id_ro = 6;

-- 1B.2 Administrador local de Residencial Cumbres Del Ángel (id_se = 2, exclusivo 1:1)
INSERT INTO `usuarios` (
  `id_u`, `id_ro`, `id_eu`, `email_u`, `pasword_u`, `tokenqr_u`, `qractivo_u`,
  `nombre_u`, `apaterno_u`, `amaterno_u`, `telefonomovil_u`, `sexo_u`,
  `colonia_u`, `calle_u`, `numero_u`, `numerointerior_u`, `activo_u`, `fecharegistro_u`
)
SELECT
  1652, 4, 1, 'admin@heylex.mx', MD5('admin123'), 'HLX-ADM-MORALES-01', 'y',
  'Lic. Roberto', 'Morales', 'Pérez', '+52 993 311 2233', 'h',
  'Administración Cumbres', 'Oficinas Cumbres', '1', '', 'y', NOW()
FROM DUAL
WHERE NOT EXISTS (
  SELECT 1 FROM `usuarios` WHERE `email_u` = 'admin@heylex.mx'
);

UPDATE `usuarios`
SET `id_ro` = 4, `id_eu` = 1, `activo_u` = 'y'
WHERE `email_u` = 'admin@heylex.mx';

DELETE su FROM `serviciosusuarios` su
INNER JOIN `usuarios` u ON u.id_u = su.id_u
WHERE u.email_u = 'admin@heylex.mx';

INSERT IGNORE INTO `serviciosusuarios` (`id_se`, `id_u`)
SELECT 2, `id_u` FROM `usuarios` WHERE `email_u` = 'admin@heylex.mx' LIMIT 1;

-- 1B.3 Administrador local de Torre Altavista Condominios (id_se = 1, exclusivo 1:1)
INSERT INTO `usuarios` (
  `id_ro`, `id_eu`, `email_u`, `pasword_u`, `tokenqr_u`, `qractivo_u`,
  `nombre_u`, `apaterno_u`, `amaterno_u`, `telefonomovil_u`, `sexo_u`,
  `colonia_u`, `calle_u`, `numero_u`, `numerointerior_u`, `activo_u`, `fecharegistro_u`
)
SELECT
  4, 1, 'admin.altavista@heylex.mx', MD5('admin123'), 'HLX-ADM-ALTAVISTA-01', 'y',
  'Arq. Mariana', 'Estrada', 'López', '+52 993 422 5566', 'm',
  'Admin Altavista', 'Torre Altavista', 'PB', '', 'y', NOW()
FROM DUAL
WHERE NOT EXISTS (
  SELECT 1 FROM `usuarios` WHERE `email_u` = 'admin.altavista@heylex.mx'
);

UPDATE `usuarios`
SET `id_ro` = 4, `id_eu` = 1, `activo_u` = 'y'
WHERE `email_u` = 'admin.altavista@heylex.mx';

DELETE su FROM `serviciosusuarios` su
INNER JOIN `usuarios` u ON u.id_u = su.id_u
WHERE u.email_u = 'admin.altavista@heylex.mx';

INSERT IGNORE INTO `serviciosusuarios` (`id_se`, `id_u`)
SELECT 1, `id_u` FROM `usuarios` WHERE `email_u` = 'admin.altavista@heylex.mx' LIMIT 1;


-- 2. PADRÓN DE RESIDENTES MODELO EN `usuarios` (id_ro = 5: Residente, id_se = 2: Cumbres)
-- Conserva contraseñas Bcrypt si el usuario ya inició sesión previamente

-- 2.1 Residente 1: Ing. Carlos Mendoza R. (ID 1665)
INSERT INTO `usuarios` (
  `id_u`, `id_ro`, `id_eu`, `email_u`, `pasword_u`, `tokenqr_u`, `qractivo_u`,
  `nombre_u`, `apaterno_u`, `amaterno_u`, `telefonomovil_u`, `sexo_u`,
  `colonia_u`, `calle_u`, `numero_u`, `numerointerior_u`, `activo_u`, `fecharegistro_u`
) VALUES (
  1665, 5, 1, 'residente@heylex.mx', MD5('password123'), 'HLX-RES-MENDOZA-42B', 'y',
  'Carlos', 'Mendoza', 'R.', '+52 993 123 4567', 'h',
  'Privada Los Robles', 'Roble Real', '42', 'B', 'y', NOW()
) ON DUPLICATE KEY UPDATE
  `nombre_u` = 'Carlos', `apaterno_u` = 'Mendoza', `amaterno_u` = 'R.',
  `email_u` = 'residente@heylex.mx',
  `pasword_u` = COALESCE(NULLIF(`pasword_u`, ''), MD5('password123')),
  `telefonomovil_u` = '+52 993 123 4567', `sexo_u` = 'h',
  `colonia_u` = 'Privada Los Robles', `calle_u` = 'Roble Real', `numero_u` = '42', `numerointerior_u` = 'B',
  `id_ro` = 5, `id_eu` = 1, `qractivo_u` = 'y', `activo_u` = 'y';

-- 2.2 Residente 2: Lic. Ana Sofía Garza (ID 1666)
INSERT INTO `usuarios` (
  `id_u`, `id_ro`, `id_eu`, `email_u`, `pasword_u`, `tokenqr_u`, `qractivo_u`,
  `nombre_u`, `apaterno_u`, `amaterno_u`, `telefonomovil_u`, `sexo_u`,
  `colonia_u`, `calle_u`, `numero_u`, `numerointerior_u`, `activo_u`, `fecharegistro_u`
) VALUES (
  1666, 5, 3, 'suspendido@heylex.mx', MD5('password123'), 'HLX-RES-GARZA-18A', 'n',
  'Ana Sofía', 'Garza', 'Treviño', '+52 993 987 6543', 'm',
  'Privada Los Robles', 'Roble Real', '18', 'A', 'y', NOW()
) ON DUPLICATE KEY UPDATE
  `nombre_u` = 'Ana Sofía', `apaterno_u` = 'Garza', `amaterno_u` = 'Treviño',
  `email_u` = 'suspendido@heylex.mx',
  `pasword_u` = COALESCE(NULLIF(`pasword_u`, ''), MD5('password123')),
  `telefonomovil_u` = '+52 993 987 6543', `sexo_u` = 'm',
  `colonia_u` = 'Privada Los Robles', `calle_u` = 'Roble Real', `numero_u` = '18', `numerointerior_u` = 'A',
  `id_ro` = 5, `id_eu` = 3, `qractivo_u` = 'n', `activo_u` = 'y';

-- 2.3 Residente 3: Dr. David Ruiz Calderón (ID 1667)
INSERT INTO `usuarios` (
  `id_u`, `id_ro`, `id_eu`, `email_u`, `pasword_u`, `tokenqr_u`, `qractivo_u`,
  `nombre_u`, `apaterno_u`, `amaterno_u`, `telefonomovil_u`, `sexo_u`,
  `colonia_u`, `calle_u`, `numero_u`, `numerointerior_u`, `activo_u`, `fecharegistro_u`
) VALUES (
  1667, 5, 1, 'david.ruiz@heylex.mx', MD5('password123'), 'HLX-RES-RUIZ-LOT07', 'y',
  'David', 'Ruiz', 'Calderón', '+52 993 555 1122', 'h',
  'Av. Las Palmas', 'Circuito Palmeras', '07', '', 'y', NOW()
) ON DUPLICATE KEY UPDATE
  `nombre_u` = 'David', `apaterno_u` = 'Ruiz', `amaterno_u` = 'Calderón',
  `email_u` = 'david.ruiz@heylex.mx',
  `pasword_u` = COALESCE(NULLIF(`pasword_u`, ''), MD5('password123')),
  `telefonomovil_u` = '+52 993 555 1122', `sexo_u` = 'h',
  `colonia_u` = 'Av. Las Palmas', `calle_u` = 'Circuito Palmeras', `numero_u` = '07', `numerointerior_u` = '',
  `id_ro` = 5, `id_eu` = 1, `qractivo_u` = 'y', `activo_u` = 'y';

-- 2.4 Residente 4: Sra. Valeria Ortiz Blanco (ID 1668)
INSERT INTO `usuarios` (
  `id_u`, `id_ro`, `id_eu`, `email_u`, `pasword_u`, `tokenqr_u`, `qractivo_u`,
  `nombre_u`, `apaterno_u`, `amaterno_u`, `telefonomovil_u`, `sexo_u`,
  `colonia_u`, `calle_u`, `numero_u`, `numerointerior_u`, `activo_u`, `fecharegistro_u`
) VALUES (
  1668, 5, 3, 'valeria.ortiz@heylex.mx', MD5('password123'), 'HLX-RES-ORTIZ-03C', 'n',
  'Valeria', 'Ortiz', 'Blanco', '+52 993 666 3344', 'm',
  'Privada Magnolia', 'Paseo de las Flores', '03', 'C', 'y', NOW()
) ON DUPLICATE KEY UPDATE
  `nombre_u` = 'Valeria', `apaterno_u` = 'Ortiz', `amaterno_u` = 'Blanco',
  `email_u` = 'valeria.ortiz@heylex.mx',
  `pasword_u` = COALESCE(NULLIF(`pasword_u`, ''), MD5('password123')),
  `telefonomovil_u` = '+52 993 666 3344', `sexo_u` = 'm',
  `colonia_u` = 'Privada Magnolia', `calle_u` = 'Paseo de las Flores', `numero_u` = '03', `numerointerior_u` = 'C',
  `id_ro` = 5, `id_eu` = 3, `qractivo_u` = 'n', `activo_u` = 'y';


-- 3. VINCULACIÓN DE RESIDENTES EN `serviciosusuarios` (id_se = 2: Cumbres Del Ángel)
INSERT IGNORE INTO `serviciosusuarios` (`id_se`, `id_u`) VALUES
(2, 1665),
(2, 1666),
(2, 1667),
(2, 1668);


-- 4. CÓDIGOS DE ENROLAMIENTO EN `appinvitaciones` (ADM- estrictamente 1 uso por RN-01)
INSERT INTO `appinvitaciones` (
  `id_inv`, `id_se`, `id_uc`, `origen_inv`, `tipo_inv`, `invitacion_inv`,
  `usosmaximos_inv`, `usosactuales_inv`, `fechacreacion_inv`, `fechavencimiento_inv`, `estado_inv`, `activo_inv`
) VALUES
(101, 2, 1652, 'web', 'residente',     'INV-WQGX1M',  10, 4, '2026-06-10 14:54:04', '2026-12-31 23:59:59', 'activo',   'y'),
(102, 2, 1652, 'web', 'residente',     'INV-IB8LL3',  10, 6, '2026-10-01 18:21:30', '2026-11-30 23:59:59', 'activo',   'y'),
(103, 2, 1652, 'web', 'administrador', 'ADM-SEC2026',  1, 1, '2026-01-15 09:00:00', '2026-12-31 23:59:59', 'inactivo', 'y')
ON DUPLICATE KEY UPDATE
  `usosmaximos_inv` = VALUES(`usosmaximos_inv`),
  `usosactuales_inv` = VALUES(`usosactuales_inv`),
  `estado_inv` = VALUES(`estado_inv`);


-- 5. VISITAS PROGRAMADAS EN `appvisitasprogramadas`
INSERT INTO `appvisitasprogramadas` (
  `id_vp`, `id_se`, `id_u`, `origen_vp`, `nombre_vp`, `asunto_vp`, `telefono_vp`,
  `tipovisita_vp`, `fechainicial_vp`, `horainicial_vp`, `fechafinal_vp`, `horafinal_vp`,
  `tokenqr_vp`, `qractivo_vp`, `observacionguardia_vp`, `observacionvisitante_vp`, `estado_vp`
) VALUES
(501, 2, 1665, 'web', 'Roberto Sánchez', 'Reunión de Proyectos', '+52 993 444 8811', 'unica', '2026-11-01', '08:00:00', '2026-11-02', '23:59:59', 'HLX-VISIT-894A', 'y', 'Placas: WSR-4421', 'Presentar código en tótem', 'activo'),
(502, 2, 1665, 'web', 'Técnico de Fibra Telmex', 'Instalación de Servicio', '+52 993 111 2233', 'unica', '2026-11-01', '10:00:00', '2026-11-01', '18:00:00', 'HLX-VISIT-TELMEX', 'y', 'Placas: WSA-9011', 'Lleva escalera y herramientas', 'activo'),
(503, 2, 1667, 'web', 'Dra. Carmen Villalobos', 'Visita Médica Familiar', '+52 993 888 9900', 'periodo', '2026-11-01', '07:00:00', '2026-11-05', '20:00:00', 'HLX-VISIT-CARMEN', 'y', 'Placas: VHK-9920', 'Pase frecuente autorizado', 'activo')
ON DUPLICATE KEY UPDATE
  `nombre_vp` = VALUES(`nombre_vp`),
  `tokenqr_vp` = VALUES(`tokenqr_vp`),
  `estado_vp` = VALUES(`estado_vp`);


-- 6. EVENTOS DE BITÁCORA EN `apphistorialaccesos`
INSERT INTO `apphistorialaccesos` (
  `id_ha`, `tipo_ha`, `id_se`, `id_ur`, `id_uguardia_ha`, `id_vp`,
  `resultado_ha`, `motivo_ha`, `movimiento_ha`, `fecha_ha`, `activo_ha`
) VALUES
(201, 'usuario', 2, 1665, 721, 0, 'permitido', 'Usuario activo', 'entrada', '2026-10-31 15:42:10', 'y'),
(202, 'visita', 2, 1665, 721, 501, 'permitido', 'QR activo de visita', 'entrada', '2026-10-31 15:20:00', 'y'),
(203, 'visita', 2, 1665, 721, 502, 'denegado', 'QR expirado en horario', 'entrada', '2026-10-31 14:55:18', 'y'),
(204, 'usuario', 2, 1665, 721, 0, 'permitido', 'Salida de residente', 'salida', '2026-10-31 14:10:05', 'y'),
(205, 'usuario', 2, 1666, 721, 0, 'denegado', 'Acceso suspendido por mora', 'entrada', '2026-10-31 11:15:22', 'y')
ON DUPLICATE KEY UPDATE
  `resultado_ha` = VALUES(`resultado_ha`),
  `movimiento_ha` = VALUES(`movimiento_ha`);


-- 7. CUOTAS CONDOMINALES EN `appcuotas`
INSERT INTO `appcuotas` (
  `id_cuo`, `id_se`, `id_u`, `concepto_cuo`, `tipo_cuo`, `monto_cuo`, `fechavencimiento_cuo`, `estado_cuo`, `fechageneracion_cuo`
) VALUES
(1, 2, 1665, 'Mantenimiento Mensual Vigente', 'ordinaria', 1850.00, DATE_ADD(CURDATE(), INTERVAL 15 DAY), 'pendiente', NOW()),
(2, 2, 1665, 'Mantenimiento Mensual Octubre 2026', 'ordinaria', 1850.00, '2026-10-10', 'pagada', '2026-10-01 00:00:00'),
(3, 2, 1666, 'Mantenimiento Mensual Octubre 2026', 'ordinaria', 1850.00, '2026-10-10', 'vencida', '2026-10-01 00:00:00'),
(4, 2, 1666, 'Mantenimiento Mensual Septiembre 2026', 'ordinaria', 1850.00, '2026-09-10', 'vencida', '2026-09-01 00:00:00'),
(5, 2, 1668, 'Mantenimiento Mensual Agosto 2026', 'ordinaria', 1850.00, '2026-08-10', 'vencida', '2026-08-01 00:00:00'),
(6, 2, 1668, 'Mantenimiento Mensual Septiembre 2026', 'ordinaria', 1850.00, '2026-09-10', 'vencida', '2026-09-01 00:00:00'),
(7, 2, 1668, 'Mantenimiento Mensual Octubre 2026', 'ordinaria', 1850.00, '2026-10-10', 'vencida', '2026-10-01 00:00:00'),
(8, 2, 1667, 'Renta Palapa & Asador de Convivencia', 'amenidad', 650.00, '2026-11-05', 'pagada', '2026-11-01 10:00:00')
ON DUPLICATE KEY UPDATE
  `concepto_cuo` = VALUES(`concepto_cuo`),
  `monto_cuo` = VALUES(`monto_cuo`),
  `fechavencimiento_cuo` = VALUES(`fechavencimiento_cuo`),
  `estado_cuo` = VALUES(`estado_cuo`);


-- 8. PAGOS Y RECIBOS VALIDADOS EN `apppagos`
INSERT INTO `apppagos` (
  `id_pag`, `id_cuo`, `id_u`, `id_ua`, `folio_pag`, `monto_pag`, `metodo_pag`,
  `referencia_pag`, `comprobante_url_pag`, `fechapago_pag`, `estado_pag`, `notas_pag`, `fecharegistro_pag`
) VALUES
(1, 2, 1665, 1652, 'REC-2026-00084', 1850.00, 'transferencia', 'SPEI-BBVA-7829104', 'recibos/rec_00084.pdf', '2026-10-05 11:22:15', 'verificado', 'Pago puntual con transferencia bancaria SPEI', '2026-10-05 11:30:00'),
(2, 8, 1667, 1652, 'REC-2026-00109', 650.00, 'efectivo', 'REC-CAJA-044', 'recibos/rec_00109.pdf', '2026-11-01 14:00:00', 'verificado', 'Liquidación en caseta de vigilancia para evento', '2026-11-01 14:05:00')
ON DUPLICATE KEY UPDATE
  `folio_pag` = VALUES(`folio_pag`),
  `monto_pag` = VALUES(`monto_pag`),
  `estado_pag` = VALUES(`estado_pag`);


-- 9. VERIFICACIÓN FINAL DE USUARIOS ACTIVOS Y ASIGNACIONES (RN-01)
SELECT u.id_u, u.id_ro, r.rol_ro, u.email_u,
       COALESCE(GROUP_CONCAT(su.id_se ORDER BY su.id_se), 'GLOBAL') AS fraccionamientos
FROM `usuarios` u
LEFT JOIN `roles` r ON r.id_ro = u.id_ro
LEFT JOIN `serviciosusuarios` su ON su.id_u = u.id_u
WHERE u.activo_u = 'y'
GROUP BY u.id_u, u.id_ro, r.rol_ro, u.email_u
ORDER BY u.id_ro DESC, u.id_u ASC;
