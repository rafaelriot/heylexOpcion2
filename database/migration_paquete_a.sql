-- ==============================================================================
-- HEYLEX - Migración Incremental Segura: Paquete A
-- (Anti Fuerza Bruta, Recuperación de Contraseña, Revocación JWT y Auditoría)
-- 100% Idempotente — Segura para ejecutar en Hostinger / XAMPP sobre BD en vivo
-- ==============================================================================

CREATE TABLE IF NOT EXISTS `applogin_intentos` (
  `id_li` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  `email_li` varchar(180) NOT NULL DEFAULT '',
  `ip_li` varchar(64) NOT NULL DEFAULT '',
  `fecha_li` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_li`),
  KEY `idx_li_email_fecha` (`email_li`, `fecha_li`),
  KEY `idx_li_ip_fecha` (`ip_li`, `fecha_li`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT='Control anti fuerza bruta en autenticación HEYLEX';

CREATE TABLE IF NOT EXISTS `apppassword_resets` (
  `id_pr` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_u` int(10) UNSIGNED NOT NULL,
  `email_pr` varchar(180) NOT NULL,
  `token_hash_pr` varchar(128) NOT NULL,
  `expira_pr` datetime NOT NULL,
  `usado_pr` enum('y','n') NOT NULL DEFAULT 'n',
  `ip_pr` varchar(64) NOT NULL DEFAULT '',
  `fechaalta_pr` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_pr`),
  KEY `idx_pr_email` (`email_pr`, `usado_pr`),
  KEY `idx_pr_expira` (`expira_pr`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT='Códigos temporales de un solo uso para restablecimiento de contraseña';

CREATE TABLE IF NOT EXISTS `appauditoria` (
  `id_aud` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_se` double UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Fraccionamiento (0 = global)',
  `id_u` int(10) UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Usuario actor',
  `actor_nombre_aud` varchar(150) NOT NULL DEFAULT '',
  `rol_aud` varchar(40) NOT NULL DEFAULT '',
  `modulo_aud` varchar(50) NOT NULL DEFAULT '',
  `accion_aud` varchar(60) NOT NULL DEFAULT '',
  `entidad_id_aud` varchar(80) NOT NULL DEFAULT '',
  `resumen_aud` varchar(255) NOT NULL DEFAULT '',
  `detalle_json` mediumtext DEFAULT NULL,
  `ip_aud` varchar(64) NOT NULL DEFAULT '',
  `fecha_aud` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_aud`),
  KEY `idx_aud_se_fecha` (`id_se`, `fecha_aud`),
  KEY `idx_aud_modulo` (`modulo_aud`),
  KEY `idx_aud_actor` (`id_u`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT='Bitácora forense de auditoría administrativa HEYLEX';

-- Nota: la columna `usuarios.token_version_u` se crea automáticamente al arrancar
-- AuthSecurityModel::ensureSchema() si aún no existe en la tabla `usuarios`.
