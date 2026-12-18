-- ==============================================================================
-- HEYLEX SECURITY PLATFORM - SCRIPT DE UNIFICACIÓN CON seteinc_app_desarrollo.sql
-- ------------------------------------------------------------------------------
-- Propósito : Fusiona una base de datos legacy (database_old/seteinc_app_desarrollo.sql)
--             con TODAS las tablas, columnas, índices y reglas actuales de HEYLEX,
--             SIN eliminar ninguna de las 53 tablas legacy ni las columnas históricas
--             (ej. las 97 columnas adicionales de `usuarios` o `_li` de `applicencias`).
--
-- Compatible: MariaDB 10.4+ (XAMPP / Hostinger) y MySQL 5.7 / 8.0+
-- Idempotente: Puede ejecutarse múltiples veces sin fallar ni duplicar datos.
--
-- USO RECOMENDADO:
--   1. Asegúrate de tener seleccionada tu base de datos (ej. `seteinc_app` con el
--      respaldo de `seteinc_app_desarrollo.sql` ya importado).
--   2. Ejecuta este script en phpMyAdmin ("Importar" / "SQL") o por consola:
--        C:\xampp\mysql\bin\mysql.exe -uroot seteinc_app < database\merge_seteinc_to_heylex.sql
-- ==============================================================================

SET NAMES utf8mb4;
SET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';
SET FOREIGN_KEY_CHECKS = 0;

-- ==============================================================================
-- 1. AJUSTES DE COMPATIBILIDAD EN LAS 12 TABLAS COMPARTIDAS
-- ==============================================================================

-- 1.1 ROLES: asegurar INT UNSIGNED AUTO_INCREMENT y rol 6 (Administrador General)
ALTER TABLE `roles`
  MODIFY COLUMN `id_ro` int(10) UNSIGNED NOT NULL AUTO_INCREMENT,
  MODIFY COLUMN `fechaalta_ro` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP;

INSERT INTO `roles` (`id_ro`, `rol_ro`, `descripcion_ro`, `activo_ro`)
SELECT 6, 'Administrador General', 'Administrador General HEYLEX (alcance global multi-fraccionamiento)', 'y'
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `roles` WHERE `id_ro` = 6);

UPDATE `roles` SET `rol_ro` = 'Administrador', `descripcion_ro` = 'Administrador de Fraccionamiento' WHERE `id_ro` = 4;
UPDATE `roles` SET `rol_ro` = 'Residente',     `descripcion_ro` = 'Residente de Fraccionamiento'     WHERE `id_ro` = 5;

-- 1.2 SERVICIOS: agregar `direccion_se`, ampliar longitudes y asegurar AUTO_INCREMENT
SET @exists := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'servicios' AND COLUMN_NAME = 'direccion_se'
);
SET @sql := IF(@exists = 0,
  'ALTER TABLE `servicios` ADD COLUMN `direccion_se` varchar(255) NOT NULL DEFAULT '''' COMMENT ''Dirección (usada en login: UserModel::getAssignment)'' AFTER `nombre_se`',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

ALTER TABLE `servicios`
  MODIFY COLUMN `id_se` double UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'ID Servicio / Fraccionamiento',
  MODIFY COLUMN `id_cl` double UNSIGNED NOT NULL DEFAULT 0 COMMENT 'ID Cliente',
  MODIFY COLUMN `nombre_se` varchar(100) NOT NULL DEFAULT '',
  MODIFY COLUMN `telefono_se` varchar(50) NOT NULL DEFAULT '',
  MODIFY COLUMN `compania_se` varchar(100) NOT NULL DEFAULT '',
  MODIFY COLUMN `fechaalta_se` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP;

-- 1.3 APPCOMUNIDADES: agregar campos SPEI/WhatsApp, corregir defaults y AUTO_INCREMENT
SET @exists := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'appcomunidades' AND COLUMN_NAME = 'banco_com'
);
SET @sql := IF(@exists = 0,
  'ALTER TABLE `appcomunidades` ADD COLUMN `banco_com` varchar(100) NOT NULL DEFAULT '''' AFTER `tipo_com`, ADD COLUMN `beneficiario_com` varchar(150) NOT NULL DEFAULT '''' AFTER `banco_com`, ADD COLUMN `clabe_com` varchar(30) NOT NULL DEFAULT '''' AFTER `beneficiario_com`, ADD COLUMN `whatsapp_com` varchar(25) NOT NULL DEFAULT '''' AFTER `clabe_com`',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

UPDATE `appcomunidades` SET `fechaalta_com` = NOW() WHERE `fechaalta_com` = '0000-00-00 00:00:00' OR `fechaalta_com` IS NULL;

ALTER TABLE `appcomunidades`
  MODIFY COLUMN `id_com` double UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'ID Comunidad (= id_se)',
  MODIFY COLUMN `codigo_li` varchar(255) NOT NULL DEFAULT '',
  MODIFY COLUMN `nombre_com` varchar(100) NOT NULL DEFAULT '',
  MODIFY COLUMN `ubicacion_com` varchar(150) NOT NULL DEFAULT '',
  MODIFY COLUMN `fechaalta_com` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP;

-- 1.4 APPLICENCIAS: conservar columnas legacy (`*_li`) y agregar todas las columnas HEYLEX (`*_lic`)
--     Se promueve `id_lic` como PRIMARY KEY AUTO_INCREMENT (migrando `id_li` -> `id_lic`) para
--     mantener compatibilidad con LicenseModel::create() / lastInsertId().
SET @has_id_lic := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'applicencias' AND COLUMN_NAME = 'id_lic'
);

SET @sql := IF(@has_id_lic = 0,
  'ALTER TABLE `applicencias`
     ADD COLUMN `id_lic` double UNSIGNED NOT NULL DEFAULT 0 COMMENT ''ID Licencia'' FIRST,
     MODIFY COLUMN `id_cl` double UNSIGNED NOT NULL DEFAULT 0 COMMENT ''ID Cliente'',
     MODIFY COLUMN `id_se` double UNSIGNED NOT NULL DEFAULT 0 COMMENT ''ID Servicio asignado (1:1)'',
     ADD COLUMN `id_plan` int(10) UNSIGNED NOT NULL DEFAULT 0 COMMENT ''ID Plan del catálogo (appplanes)'' AFTER `id_se`,
     ADD COLUMN `tipo_lic` varchar(100) NOT NULL DEFAULT ''Plan Residencial Pro'' COMMENT ''Nombre del plan heredado de appplanes'' AFTER `id_plan`,
     ADD COLUMN `clave_lic` varchar(255) NOT NULL DEFAULT '''' AFTER `tipo_lic`,
     ADD COLUMN `validarchecksum_lic` enum(''y'',''n'') NOT NULL DEFAULT ''y'' AFTER `clave_lic`,
     ADD COLUMN `fechacreacion_lic` date DEFAULT NULL AFTER `validarchecksum_lic`,
     ADD COLUMN `fechaactivacion_lic` date DEFAULT NULL AFTER `fechacreacion_lic`,
     ADD COLUMN `fechavencimiento_lic` date DEFAULT NULL AFTER `fechaactivacion_lic`,
     ADD COLUMN `estado_lic` enum(''activo'',''inactivo'',''expirado'') NOT NULL DEFAULT ''inactivo'' AFTER `fechavencimiento_lic`,
     ADD COLUMN `maximasactivaciones_lic` int(10) UNSIGNED NOT NULL DEFAULT 0 COMMENT ''Cupo fijo de residentes heredado del plan'' AFTER `estado_lic`,
     ADD COLUMN `activacionesactuales_lic` int(10) UNSIGNED NOT NULL DEFAULT 0 COMMENT ''Residentes activos sincronizados'' AFTER `maximasactivaciones_lic`,
     ADD COLUMN `activo_lic` enum(''y'',''n'') NOT NULL DEFAULT ''y'' AFTER `activacionesactuales_lic`,
     ADD COLUMN `idalta_lic` double UNSIGNED NOT NULL DEFAULT 0 AFTER `activo_lic`,
     ADD COLUMN `fechaalta_lic` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP AFTER `idalta_lic`,
     ADD COLUMN `idmodif_lic` double UNSIGNED DEFAULT NULL AFTER `fechaalta_lic`,
     ADD COLUMN `fechamodif_lic` datetime DEFAULT NULL AFTER `idmodif_lic`',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Copiar datos legacy `*_li` -> `*_lic` cuando `id_li` exista y `id_lic` aún sea 0
SET @has_id_li := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'applicencias' AND COLUMN_NAME = 'id_li'
);
SET @sql := IF(@has_id_li > 0,
  'UPDATE `applicencias` SET
     `id_lic` = CASE WHEN `id_lic` = 0 THEN `id_li` ELSE `id_lic` END,
     `tipo_lic` = CASE WHEN `tipo_lic` = ''Plan Residencial Pro'' AND `tipo_li` <> '''' THEN `tipo_li` ELSE `tipo_lic` END,
     `clave_lic` = CASE WHEN `clave_lic` = '''' THEN `clave_li` ELSE `clave_lic` END,
     `validarchecksum_lic` = COALESCE(`validarchecksum_li`, ''y''),
     `fechacreacion_lic` = CASE WHEN `fechacreacion_lic` IS NULL AND `fechacreacion_li` <> ''0000-00-00'' THEN `fechacreacion_li` ELSE `fechacreacion_lic` END,
     `fechaactivacion_lic` = CASE WHEN `fechaactivacion_lic` IS NULL AND `fechaactivacion_li` <> ''0000-00-00'' THEN `fechaactivacion_li` ELSE `fechaactivacion_lic` END,
     `fechavencimiento_lic` = CASE WHEN `fechavencimiento_lic` IS NULL AND `fechavencimiento_li` <> ''0000-00-00'' THEN `fechavencimiento_li` ELSE `fechavencimiento_lic` END,
     `estado_lic` = COALESCE(`estado_li`, ''inactivo''),
     `maximasactivaciones_lic` = CASE WHEN `maximasactivaciones_lic` = 0 THEN `maximasactivaciones_li` ELSE `maximasactivaciones_lic` END,
     `activacionesactuales_lic` = CASE WHEN `activacionesactuales_lic` = 0 THEN `activacionesactuales_li` ELSE `activacionesactuales_lic` END,
     `activo_lic` = COALESCE(`activo_li`, ''y''),
     `idalta_lic` = CASE WHEN `idalta_lic` = 0 THEN `idalta_li` ELSE `idalta_lic` END,
     `fechaalta_lic` = CASE WHEN `fechaalta_li` <> ''0000-00-00 00:00:00'' THEN `fechaalta_li` ELSE `fechaalta_lic` END
   WHERE `id_lic` = 0 OR `clave_lic` = ''''',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Dejar columnas legacy `_li` con defaults seguros para que nuevos INSERT de HEYLEX no fallen
SET @sql := IF(@has_id_li > 0,
  'ALTER TABLE `applicencias`
     MODIFY COLUMN `id_li` double UNSIGNED NOT NULL DEFAULT 0 COMMENT ''ID Licencia (legacy)'',
     MODIFY COLUMN `clave_li` varchar(255) NOT NULL DEFAULT ''''',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Promover `id_lic` a PRIMARY KEY AUTO_INCREMENT si la PK actual es `id_li`
SET @pk_col := (
  SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'applicencias' AND CONSTRAINT_NAME = 'PRIMARY'
  LIMIT 1
);
SET @sql := IF(@pk_col = 'id_li',
  'ALTER TABLE `applicencias` DROP PRIMARY KEY, ADD PRIMARY KEY (`id_lic`), ADD KEY `idx_lic_legacy_id_li` (`id_li`)',
  IF(@pk_col IS NULL, 'ALTER TABLE `applicencias` ADD PRIMARY KEY (`id_lic`)', 'SELECT 1')
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

ALTER TABLE `applicencias`
  MODIFY COLUMN `id_lic` double UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'ID Licencia';

SET @idx_exists := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'applicencias' AND INDEX_NAME = 'uk_licencia_clave'
);
SET @sql := IF(@idx_exists = 0,
  'ALTER TABLE `applicencias` ADD UNIQUE KEY `uk_licencia_clave` (`clave_lic`), ADD KEY `idx_lic_servicio` (`id_se`, `activo_lic`), ADD KEY `idx_lic_plan` (`id_plan`)',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 1.5 USUARIOS: conservar las 97 columnas legacy, ampliar columnas HEYLEX (bcrypt) y sanear defaults
UPDATE `usuarios` SET `fecharegistro_u` = NOW() WHERE `fecharegistro_u` = '0000-00-00 00:00:00' OR `fecharegistro_u` IS NULL;

ALTER TABLE `usuarios`
  MODIFY COLUMN `id_u` int(10) UNSIGNED NOT NULL AUTO_INCREMENT,
  MODIFY COLUMN `id_ro` int(10) UNSIGNED NOT NULL DEFAULT 5 COMMENT '3: Guardia, 4: Admin, 5: Residente, 6: Admin General',
  MODIFY COLUMN `id_eu` int(10) UNSIGNED NOT NULL DEFAULT 1 COMMENT '1: Activo, 3: Suspendido por mora',
  MODIFY COLUMN `email_u` varchar(100) NOT NULL DEFAULT '',
  MODIFY COLUMN `pasword_u` varchar(255) NOT NULL DEFAULT '' COMMENT 'bcrypt (o MD5 legacy, se migra en login)',
  MODIFY COLUMN `tokenqr_u` varchar(100) NOT NULL DEFAULT '',
  MODIFY COLUMN `nombre_u` varchar(60) NOT NULL DEFAULT '',
  MODIFY COLUMN `apaterno_u` varchar(60) NOT NULL DEFAULT '',
  MODIFY COLUMN `amaterno_u` varchar(60) NOT NULL DEFAULT '',
  MODIFY COLUMN `colonia_u` varchar(100) NOT NULL DEFAULT '',
  MODIFY COLUMN `calle_u` varchar(100) NOT NULL DEFAULT '',
  MODIFY COLUMN `fecharegistro_u` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP;

-- Si existen las columnas legacy de `usuarios` sin DEFAULT, asignarles defaults seguros para no romper INSERT de HEYLEX
SET @has_legacy_u := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usuarios' AND COLUMN_NAME = 'id_su'
);
SET @sql := IF(@has_legacy_u > 0,
  'ALTER TABLE `usuarios`
     MODIFY COLUMN `id_su` double UNSIGNED NOT NULL DEFAULT 0,
     MODIFY COLUMN `id_de` double UNSIGNED NOT NULL DEFAULT 0,
     MODIFY COLUMN `id_tu` double UNSIGNED NOT NULL DEFAULT 0,
     MODIFY COLUMN `id_ef` double UNSIGNED NOT NULL DEFAULT 0,
     MODIFY COLUMN `observacionreingreso_u` text NULL,
     MODIFY COLUMN `causabaja_u` text NULL,
     MODIFY COLUMN `firma_u` text NULL,
     MODIFY COLUMN `invitacion_u` varchar(20) NOT NULL DEFAULT '''',
     MODIFY COLUMN `clave_u` varchar(255) NOT NULL DEFAULT '''',
     MODIFY COLUMN `licencia_u` varchar(255) NOT NULL DEFAULT ''''',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 1.6 SERVICIOSUSUARIOS: asegurar AUTO_INCREMENT y defaults en fechas
UPDATE `serviciosusuarios` SET `entrada_us` = NULL WHERE `entrada_us` = '0000-00-00 00:00:00';
UPDATE `serviciosusuarios` SET `salida_us` = NULL WHERE `salida_us` = '0000-00-00 00:00:00';
UPDATE `serviciosusuarios` SET `fechaalta_su` = NOW() WHERE `fechaalta_su` = '0000-00-00 00:00:00' OR `fechaalta_su` IS NULL;

ALTER TABLE `serviciosusuarios`
  MODIFY COLUMN `id_us` double UNSIGNED NOT NULL AUTO_INCREMENT,
  MODIFY COLUMN `id_su` double UNSIGNED NOT NULL DEFAULT 0 COMMENT 'ID Supervisor',
  MODIFY COLUMN `entrada_us` datetime DEFAULT NULL,
  MODIFY COLUMN `salida_us` datetime DEFAULT NULL,
  MODIFY COLUMN `fechaalta_su` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP;

-- 1.7 APPINVITACIONES: asegurar AUTO_INCREMENT y DATETIME en fechas
UPDATE `appinvitaciones` SET `fechacreacion_inv` = NOW() WHERE `fechacreacion_inv` = '0000-00-00' OR `fechacreacion_inv` IS NULL;
UPDATE `appinvitaciones` SET `fechavencimiento_inv` = NULL WHERE `fechavencimiento_inv` = '0000-00-00';

ALTER TABLE `appinvitaciones`
  MODIFY COLUMN `id_inv` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'ID Invitación / Código de enrolamiento',
  MODIFY COLUMN `invitacion_inv` varchar(50) NOT NULL DEFAULT '',
  MODIFY COLUMN `fechacreacion_inv` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  MODIFY COLUMN `fechavencimiento_inv` datetime DEFAULT NULL,
  MODIFY COLUMN `fechaalta_inv` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP;

-- 1.8 APPVISITASPROGRAMADAS: agregar `tipocruce_vp`, ampliar `origen_vp` (+ 'caseta'), defaults y AUTO_INCREMENT
SET @exists := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'appvisitasprogramadas' AND COLUMN_NAME = 'tipocruce_vp'
);
SET @sql := IF(@exists = 0,
  'ALTER TABLE `appvisitasprogramadas` ADD COLUMN `tipocruce_vp` enum(''vehicular'',''peatonal'') NOT NULL DEFAULT ''vehicular'' COMMENT ''Tipo de cruce en caseta'' AFTER `tipovisita_vp`',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

UPDATE `appvisitasprogramadas` SET `fechainicial_vp` = NULL WHERE `fechainicial_vp` = '0000-00-00';
UPDATE `appvisitasprogramadas` SET `fechafinal_vp` = NULL WHERE `fechafinal_vp` = '0000-00-00';
UPDATE `appvisitasprogramadas` SET `fechaexpiracion_qr` = NULL WHERE `fechaexpiracion_qr` = '0000-00-00 00:00:00';
UPDATE `appvisitasprogramadas` SET `fechaalta_vp` = NOW() WHERE `fechaalta_vp` = '0000-00-00 00:00:00' OR `fechaalta_vp` IS NULL;

ALTER TABLE `appvisitasprogramadas`
  MODIFY COLUMN `id_vp` double UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'ID Visita Programada',
  MODIFY COLUMN `origen_vp` enum('web','androidapp','iosapp','caseta') NOT NULL DEFAULT 'web',
  MODIFY COLUMN `asunto_vp` varchar(255) NOT NULL DEFAULT '',
  MODIFY COLUMN `fechainicial_vp` date DEFAULT NULL,
  MODIFY COLUMN `fechafinal_vp` date DEFAULT NULL,
  MODIFY COLUMN `horafinal_vp` time NOT NULL DEFAULT '23:59:59',
  MODIFY COLUMN `observacionguardia_vp` text DEFAULT NULL COMMENT 'Placas / notas para caseta',
  MODIFY COLUMN `observacionvisitante_vp` text DEFAULT NULL,
  MODIFY COLUMN `fechaexpiracion_qr` datetime DEFAULT NULL,
  MODIFY COLUMN `fechaalta_vp` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP;

-- 1.9 APPHISTORIALACCESOS: asegurar AUTO_INCREMENT y defaults
ALTER TABLE `apphistorialaccesos`
  MODIFY COLUMN `id_ha` double UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'ID historial acceso',
  MODIFY COLUMN `fecha_ha` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  MODIFY COLUMN `fechaalta_ha` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP;

-- 1.10 APPCOMUNICADOS: ampliar `titulo_com`, defaults y AUTO_INCREMENT
UPDATE `appcomunicados` SET `fechavigencia_com` = NULL WHERE `fechavigencia_com` = '0000-00-00 00:00:00';

ALTER TABLE `appcomunicados`
  MODIFY COLUMN `id_com` double UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'ID Comunicado',
  MODIFY COLUMN `titulo_com` varchar(150) NOT NULL DEFAULT '',
  MODIFY COLUMN `fecha_com` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  MODIFY COLUMN `fechavigencia_com` datetime DEFAULT NULL,
  MODIFY COLUMN `fechaalta_com` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP;

-- 1.11 ADJUNTOS: asegurar AUTO_INCREMENT y defaults
ALTER TABLE `adjuntos`
  MODIFY COLUMN `id_ad` double UNSIGNED NOT NULL AUTO_INCREMENT,
  MODIFY COLUMN `id_u` double UNSIGNED NOT NULL DEFAULT 0 COMMENT 'ID Usuario',
  MODIFY COLUMN `nombre_ad` varchar(255) NOT NULL DEFAULT '',
  MODIFY COLUMN `archivo_ad` varchar(255) NOT NULL DEFAULT '',
  MODIFY COLUMN `directorio_ad` varchar(255) NOT NULL DEFAULT 'imagenes/',
  MODIFY COLUMN `fecha_ad` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  MODIFY COLUMN `fechaalta_ad` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP;

-- 1.12 APPRECURSOS: asegurar AUTO_INCREMENT y defaults
ALTER TABLE `apprecursos`
  MODIFY COLUMN `id_rec` double UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'ID Recurso / Amenidad',
  MODIFY COLUMN `descripcion_rec` varchar(255) NOT NULL DEFAULT '',
  MODIFY COLUMN `tipo_rec` enum('Equipo','Inmueble','Mobiliario','Otro') NOT NULL DEFAULT 'Otro',
  MODIFY COLUMN `estado_rec` enum('disponible','mantenimiento','inactivo') NOT NULL DEFAULT 'disponible',
  MODIFY COLUMN `fechalta_rec` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP;

-- ==============================================================================
-- 2. CREACIÓN DE LAS 4 TABLAS NUEVAS EXCLUSIVAS DE HEYLEX
-- ==============================================================================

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

CREATE TABLE IF NOT EXISTS `appcuotas` (
  `id_cuo` double UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_se` double UNSIGNED NOT NULL COMMENT 'ID Servicio / Fraccionamiento',
  `id_u` double UNSIGNED NOT NULL COMMENT 'ID Residente Titular',
  `concepto_cuo` varchar(150) NOT NULL COMMENT 'Ej. Cuota Mantenimiento Noviembre 2026',
  `tipo_cuo` enum('ordinaria','extraordinaria','amenidad','multa') NOT NULL DEFAULT 'ordinaria',
  `monto_cuo` decimal(10,2) NOT NULL DEFAULT 0.00,
  `fechavencimiento_cuo` date NOT NULL,
  `estado_cuo` enum('pendiente','pagada','vencida','cancelada') NOT NULL DEFAULT 'pendiente',
  `fechageneracion_cuo` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_cuo`),
  KEY `idx_cuo_servicio` (`id_se`),
  KEY `idx_cuo_usuario_estado` (`id_u`, `estado_cuo`),
  KEY `idx_cuo_estado` (`estado_cuo`),
  KEY `idx_cuo_vencimiento` (`fechavencimiento_cuo`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Cuotas de mantenimiento y adeudos de residentes';

CREATE TABLE IF NOT EXISTS `apppagos` (
  `id_pag` double UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_cuo` double UNSIGNED NOT NULL COMMENT 'Cuota pagada',
  `id_u` double UNSIGNED NOT NULL COMMENT 'Residente que paga',
  `id_ua` double UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Administrador que registró el cobro',
  `folio_pag` varchar(50) NOT NULL COMMENT 'Folio oficial, ej. REC-2026-00101',
  `monto_pag` decimal(10,2) NOT NULL DEFAULT 0.00,
  `metodo_pag` enum('transferencia','efectivo','tarjeta','deposito') NOT NULL DEFAULT 'transferencia',
  `referencia_pag` varchar(100) NOT NULL DEFAULT '' COMMENT 'Clave de rastreo SPEI o autorización POS',
  `comprobante_url_pag` varchar(255) NOT NULL DEFAULT '',
  `fechapago_pag` datetime NOT NULL,
  `estado_pag` enum('verificado','en_revision','rechazado') NOT NULL DEFAULT 'verificado',
  `notas_pag` text DEFAULT NULL,
  `fecharegistro_pag` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_pag`),
  UNIQUE KEY `uk_pago_folio` (`folio_pag`),
  KEY `idx_pag_cuo` (`id_cuo`),
  KEY `idx_pag_usuario` (`id_u`),
  KEY `idx_pag_admin` (`id_ua`),
  KEY `idx_pag_fecha` (`fechapago_pag`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Pagos y recibos validados';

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

-- ==============================================================================
-- 3. CATÁLOGO BASE DE PLANES, ADMIN GENERAL Y SINCRONIZACIÓN DE CUPOS
--    (Inserción segura por clave/email sin colisionar con IDs legacy existentes)
-- ==============================================================================

INSERT INTO `appplanes` (`codigo_plan`, `nombre_plan`, `descripcion_plan`, `max_activaciones_plan`, `duracion_meses_plan`, `precio_plan`, `activo_plan`, `idalta_plan`)
SELECT 'PILOTO', 'Plan Piloto 15', 'Plan piloto para privadas pequeñas (hasta 15 residentes)', 15, 3, 990.00, 'y', 1
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `appplanes` WHERE `codigo_plan` = 'PILOTO');

INSERT INTO `appplanes` (`codigo_plan`, `nombre_plan`, `descripcion_plan`, `max_activaciones_plan`, `duracion_meses_plan`, `precio_plan`, `activo_plan`, `idalta_plan`)
SELECT 'BASICO', 'Plan Residencial Básico', 'Hasta 50 residentes activos', 50, 12, 2490.00, 'y', 1
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `appplanes` WHERE `codigo_plan` = 'BASICO');

INSERT INTO `appplanes` (`codigo_plan`, `nombre_plan`, `descripcion_plan`, `max_activaciones_plan`, `duracion_meses_plan`, `precio_plan`, `activo_plan`, `idalta_plan`)
SELECT 'PRO', 'Plan Residencial Pro', 'Hasta 200 residentes activos + Caseta y Finanzas', 200, 12, 4990.00, 'y', 1
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `appplanes` WHERE `codigo_plan` = 'PRO');

INSERT INTO `appplanes` (`codigo_plan`, `nombre_plan`, `descripcion_plan`, `max_activaciones_plan`, `duracion_meses_plan`, `precio_plan`, `activo_plan`, `idalta_plan`)
SELECT 'ENTERPRISE', 'Plan Enterprise 500', 'Hasta 500 residentes activos para macro-desarrollos', 500, 12, 9990.00, 'y', 1
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `appplanes` WHERE `codigo_plan` = 'ENTERPRISE');

-- Crear cuenta global `admingeneral@heylex.mx` (password: HeylexAdmin2026!) si no existe aún
INSERT INTO `usuarios` (`id_ro`, `id_eu`, `email_u`, `pasword_u`, `tokenqr_u`, `qractivo_u`, `nombre_u`, `apaterno_u`, `amaterno_u`, `sexo_u`, `telefonomovil_u`, `activo_u`)
SELECT 6, 1, 'admingeneral@heylex.mx', MD5('HeylexAdmin2026!'), 'HLX-GEN-ADMIN01', 'y', 'Administrador', 'General', 'HEYLEX', 'h', '+52 993 378 4115', 'y'
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `usuarios` WHERE `email_u` = 'admingeneral@heylex.mx');

-- Sincronizar `activacionesactuales_lic` con el conteo real de residentes activos (id_ro = 5)
UPDATE `applicencias` l
SET l.`activacionesactuales_lic` = (
  SELECT COUNT(DISTINCT su.`id_u`)
  FROM `servicios` s
  INNER JOIN `serviciosusuarios` su ON s.`id_se` = su.`id_se`
  INNER JOIN `usuarios` u ON su.`id_u` = u.`id_u`
  WHERE s.`id_li` = l.`id_lic` AND s.`activo_se` = 'y' AND u.`activo_u` = 'y' AND u.`id_ro` = 5
);

SET FOREIGN_KEY_CHECKS = 1;
