-- ============================================================================
-- HEYLEX · Migración Incremental Segura · Paquete C
-- #6 Notificaciones Automáticas (SMTP + Alertas en Portal/Admin)
-- #7 Configuración de Cuotas Mensuales Recurrentes (Cron + 1 Clic)
-- Compatible con MySQL 5.7+ / 8.0+ / MariaDB 10.4+ (idempotente)
-- ============================================================================

CREATE TABLE IF NOT EXISTS `appnotificaciones` (
  `id_not` INT NOT NULL AUTO_INCREMENT,
  `id_se` INT NOT NULL DEFAULT 0,
  `id_u` INT NOT NULL DEFAULT 0,
  `tipo_not` ENUM('pago','visita','lead','cuota','seguridad','sistema') NOT NULL DEFAULT 'sistema',
  `titulo_not` VARCHAR(160) NOT NULL,
  `mensaje_not` TEXT NOT NULL,
  `email_destino_not` VARCHAR(180) DEFAULT NULL,
  `canal_not` ENUM('app','email','ambos') NOT NULL DEFAULT 'ambos',
  `estado_envio_not` ENUM('pendiente','enviado','omitido','error') NOT NULL DEFAULT 'omitido',
  `leida_not` CHAR(1) NOT NULL DEFAULT 'n',
  `meta_json` TEXT DEFAULT NULL,
  `fechaalta_not` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_not`),
  KEY `idx_not_user_read` (`id_u`, `leida_not`, `fechaalta_not`),
  KEY `idx_not_comm_date` (`id_se`, `fechaalta_not`),
  KEY `idx_not_tipo` (`tipo_not`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `appcuotas_config` (
  `id_cfg` INT NOT NULL AUTO_INCREMENT,
  `id_se` INT NOT NULL,
  `concepto_base_cfg` VARCHAR(140) NOT NULL DEFAULT 'Mantenimiento Mensual',
  `monto_default_cfg` DECIMAL(10,2) NOT NULL DEFAULT 1850.00,
  `dia_vencimiento_cfg` TINYINT NOT NULL DEFAULT 10,
  `auto_generar_cfg` CHAR(1) NOT NULL DEFAULT 'n',
  `notificar_email_cfg` CHAR(1) NOT NULL DEFAULT 'y',
  `fechamodif_cfg` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_cfg`),
  UNIQUE KEY `uq_cuotas_cfg_comm` (`id_se`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
