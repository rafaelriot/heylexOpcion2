-- ==============================================================================
-- HEYLEX SECURITY PLATFORM - SCRIPT DE BASE DE DATOS PARA HOSTINGER (phpMyAdmin)
-- ------------------------------------------------------------------------------
-- Compatible con: MariaDB / MySQL en Hosting Compartido Hostinger (sin privilegios SUPER)
--
-- INSTRUCCIONES EN HOSTINGER:
--   1. En hPanel -> Bases de datos -> Bases de datos MySQL:
--      Crea la base de datos y su usuario (ej. u123456789_heylex).
--   2. Entra a phpMyAdmin y SELECCIONA tu base de datos en el menú izquierdo.
--   3. Ve a la pestaña "Importar", sube este archivo y pulsa "Importar".
--   4. En tu servidor Hostinger, copia backend/config/env.example.php como
--      backend/config/env.local.php con los datos de Hostinger (DB_NAME, DB_USER,
--      DB_PASS y HEYLEX_JWT_SECRET).
--
-- Usuarios de prueba (contraseña MD5 legacy, se migra a bcrypt al primer login):
--   admingeneral@heylex.mx     / HeylexAdmin2026! (Administrador General global, rol 6 - 1..N sin serviciosusuarios)
--   admin@heylex.mx            / admin123         (Administrador local Cumbres id_se=2, rol 4 - estricto 1:1)
--   admin.altavista@heylex.mx  / admin123         (Administrador local Altavista id_se=1, rol 4 - estricto 1:1)
--   guardia@heylex.mx          / guardia123       (Guardia Cumbres, rol 3)
--   residente@heylex.mx        / password123      (Residente al corriente)
--   suspendido@heylex.mx       / password123      (Residente suspendido por mora)
--   david.ruiz@heylex.mx       / password123      (Residente al corriente)
--   valeria.ortiz@heylex.mx    / password123      (Residente con 3 cuotas vencidas)
-- ==============================================================================

SET NAMES utf8mb4;
SET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';
SET FOREIGN_KEY_CHECKS = 0;

-- ==============================================================================
-- 1. CATÁLOGOS: ROLES, SERVICIOS (COMUNIDADES), COMUNIDADES Y LICENCIAS
-- ==============================================================================

DROP TABLE IF EXISTS `roles`;
CREATE TABLE `roles` (
  `id_ro` int(10) UNSIGNED NOT NULL AUTO_INCREMENT,
  `rol_ro` varchar(50) NOT NULL DEFAULT '',
  `descripcion_ro` varchar(255) NOT NULL DEFAULT '',
  `activo_ro` enum('y','n') NOT NULL DEFAULT 'y',
  `fechaalta_ro` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_ro`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Catálogo de roles de usuario';

DROP TABLE IF EXISTS `servicios`;
CREATE TABLE `servicios` (
  `id_se` double UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'ID Servicio / Fraccionamiento',
  `id_cl` double UNSIGNED NOT NULL DEFAULT 0 COMMENT 'ID Cliente',
  `id_li` double UNSIGNED NOT NULL DEFAULT 0 COMMENT 'ID Licencia',
  `id_zo` double UNSIGNED NOT NULL DEFAULT 0 COMMENT 'ID Zona',
  `nombre_se` varchar(100) NOT NULL DEFAULT '',
  `direccion_se` varchar(255) NOT NULL DEFAULT '' COMMENT 'Dirección (usada en login: UserModel::getAssignment)',
  `telefono_se` varchar(50) NOT NULL DEFAULT '',
  `compania_se` varchar(100) NOT NULL DEFAULT '',
  `activo_se` enum('y','n') NOT NULL DEFAULT 'y',
  `orden_se` int(10) UNSIGNED NOT NULL DEFAULT 1000,
  `idalta_se` double UNSIGNED NOT NULL DEFAULT 0,
  `fechaalta_se` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `idmodif_se` double UNSIGNED DEFAULT NULL,
  `fechamodif_se` datetime DEFAULT NULL,
  PRIMARY KEY (`id_se`),
  UNIQUE KEY `uk_servicio_nombre` (`nombre_se`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Fraccionamientos / comunidades atendidas';

DROP TABLE IF EXISTS `appcomunidades`;
CREATE TABLE `appcomunidades` (
  `id_com` double UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'ID Comunidad (= id_se)',
  `id_li` double UNSIGNED NOT NULL DEFAULT 0,
  `codigo_li` varchar(255) NOT NULL DEFAULT '',
  `nombre_com` varchar(100) NOT NULL DEFAULT '',
  `descripcion_com` varchar(255) NOT NULL DEFAULT '',
  `ubicacion_com` varchar(150) NOT NULL DEFAULT '',
  `tipo_com` enum('fraccionamiento','condominio','estacionamiento','fabrica','residencial','edificio') NOT NULL DEFAULT 'fraccionamiento',
  `banco_com` varchar(100) NOT NULL DEFAULT '',
  `beneficiario_com` varchar(150) NOT NULL DEFAULT '',
  `clabe_com` varchar(30) NOT NULL DEFAULT '',
  `whatsapp_com` varchar(25) NOT NULL DEFAULT '',
  `activo_com` enum('y','n') NOT NULL DEFAULT 'y',
  `idalta_com` double UNSIGNED NOT NULL DEFAULT 0,
  `fechaalta_com` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `idmodif_com` double UNSIGNED DEFAULT NULL,
  `fechamodif_com` datetime DEFAULT NULL,
  PRIMARY KEY (`id_com`),
  KEY `idx_com_licencia` (`id_li`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Datos de comunidad y cuenta bancaria SPEI';

DROP TABLE IF EXISTS `appplanes`;
CREATE TABLE `appplanes` (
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

DROP TABLE IF EXISTS `applicencias`;
CREATE TABLE `applicencias` (
  `id_lic` double UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'ID Licencia',
  `id_cl` double UNSIGNED NOT NULL DEFAULT 0 COMMENT 'ID Cliente',
  `id_se` double UNSIGNED NOT NULL DEFAULT 0 COMMENT 'ID Servicio asignado (1:1)',
  `id_plan` int(10) UNSIGNED NOT NULL DEFAULT 0 COMMENT 'ID Plan del catálogo (appplanes)',
  `tipo_lic` varchar(100) NOT NULL DEFAULT 'Plan Residencial Pro' COMMENT 'Nombre del plan heredado de appplanes',
  `clave_lic` varchar(255) NOT NULL,
  `validarchecksum_lic` enum('y','n') NOT NULL DEFAULT 'y',
  `fechacreacion_lic` date DEFAULT NULL,
  `fechaactivacion_lic` date DEFAULT NULL,
  `fechavencimiento_lic` date DEFAULT NULL,
  `estado_lic` enum('activo','inactivo','expirado') NOT NULL DEFAULT 'inactivo',
  `maximasactivaciones_lic` int(10) UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Cupo fijo de residentes heredado del plan',
  `activacionesactuales_lic` int(10) UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Residentes activos sincronizados',
  `activo_lic` enum('y','n') NOT NULL DEFAULT 'y',
  `idalta_lic` double UNSIGNED NOT NULL DEFAULT 0,
  `fechaalta_lic` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `idmodif_lic` double UNSIGNED DEFAULT NULL,
  `fechamodif_lic` datetime DEFAULT NULL,
  PRIMARY KEY (`id_lic`),
  UNIQUE KEY `uk_licencia_clave` (`clave_lic`),
  KEY `idx_lic_servicio` (`id_se`, `activo_lic`),
  KEY `idx_lic_plan` (`id_plan`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Licencias de la plataforma ligadas a un Plan y exclusivas 1:1 por comunidad';

-- ==============================================================================
-- 2. USUARIOS Y ASIGNACIÓN A COMUNIDADES
-- ==============================================================================

DROP TABLE IF EXISTS `usuarios`;
CREATE TABLE `usuarios` (
  `id_u` int(10) UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_ro` int(10) UNSIGNED NOT NULL DEFAULT 5 COMMENT '3: Guardia, 4: Admin, 5: Residente',
  `id_eu` int(10) UNSIGNED NOT NULL DEFAULT 1 COMMENT '1: Activo, 3: Suspendido por mora',
  `email_u` varchar(100) NOT NULL,
  `pasword_u` varchar(255) NOT NULL DEFAULT '' COMMENT 'bcrypt (o MD5 legacy, se migra en login)',
  `tokenqr_u` varchar(100) NOT NULL DEFAULT '',
  `qractivo_u` enum('y','n') NOT NULL DEFAULT 'y',
  `nombre_u` varchar(60) NOT NULL DEFAULT '',
  `apaterno_u` varchar(60) NOT NULL DEFAULT '',
  `amaterno_u` varchar(60) NOT NULL DEFAULT '',
  `sexo_u` enum('h','m') NOT NULL DEFAULT 'h',
  `telefonomovil_u` varchar(30) NOT NULL DEFAULT '',
  `telefonocasa_u` varchar(30) NOT NULL DEFAULT '',
  `colonia_u` varchar(100) NOT NULL DEFAULT '',
  `calle_u` varchar(100) NOT NULL DEFAULT '',
  `numero_u` varchar(20) NOT NULL DEFAULT '',
  `numerointerior_u` varchar(20) NOT NULL DEFAULT '',
  `activo_u` enum('y','n') NOT NULL DEFAULT 'y',
  `fecharegistro_u` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_u`),
  UNIQUE KEY `uk_usuario_email` (`email_u`),
  KEY `idx_usuario_rol` (`id_ro`),
  KEY `idx_usuario_estatus` (`id_eu`),
  KEY `idx_usuario_tokenqr` (`tokenqr_u`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Padrón de usuarios HEYLEX (residentes, guardias, administradores)';

DROP TABLE IF EXISTS `serviciosusuarios`;
CREATE TABLE `serviciosusuarios` (
  `id_us` double UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_se` double UNSIGNED NOT NULL COMMENT 'ID Servicio',
  `id_u` double UNSIGNED NOT NULL COMMENT 'ID Usuario',
  `id_su` double UNSIGNED NOT NULL DEFAULT 0 COMMENT 'ID Supervisor',
  `entrada_us` datetime DEFAULT NULL,
  `salida_us` datetime DEFAULT NULL,
  `idalta_us` double UNSIGNED NOT NULL DEFAULT 0,
  `fechaalta_su` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `idmodif_su` double UNSIGNED DEFAULT NULL,
  `fechamodif_su` datetime DEFAULT NULL,
  PRIMARY KEY (`id_us`),
  UNIQUE KEY `uk_servicio_usuario` (`id_se`, `id_u`),
  KEY `idx_su_usuario` (`id_u`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Asignación de usuarios a comunidades';

-- ==============================================================================
-- 3. CONTROL DE ACCESOS: INVITACIONES, VISITAS PROGRAMADAS Y BITÁCORA
-- ==============================================================================

DROP TABLE IF EXISTS `appinvitaciones`;
CREATE TABLE `appinvitaciones` (
  `id_inv` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'ID Invitación / Código de enrolamiento',
  `id_se` double UNSIGNED NOT NULL DEFAULT 0 COMMENT 'ID Servicio',
  `id_uc` double UNSIGNED NOT NULL DEFAULT 0 COMMENT 'ID Usuario Creador',
  `origen_inv` enum('web','androidapp','iosapp') NOT NULL DEFAULT 'web',
  `tipo_inv` enum('residente','administrador') NOT NULL DEFAULT 'residente',
  `invitacion_inv` varchar(50) NOT NULL,
  `usosmaximos_inv` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `usosactuales_inv` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `fechacreacion_inv` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `fechavencimiento_inv` datetime DEFAULT NULL,
  `estado_inv` enum('activo','inactivo','expirado') NOT NULL DEFAULT 'activo',
  `activo_inv` enum('y','n') NOT NULL DEFAULT 'y',
  `idalta_inv` double UNSIGNED NOT NULL DEFAULT 0,
  `fechaalta_inv` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `idmodif_inv` double UNSIGNED DEFAULT NULL,
  `fechamodif_inv` datetime DEFAULT NULL,
  PRIMARY KEY (`id_inv`),
  UNIQUE KEY `uk_invitacion_codigo` (`invitacion_inv`),
  KEY `idx_inv_servicio` (`id_se`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Códigos de enrolamiento para nuevos residentes / administradores';

-- Tabla compartida: el RESIDENTE crea visitas (VisitModel) y el GUARDIA las valida en caseta (GuardModel)
DROP TABLE IF EXISTS `appvisitasprogramadas`;
CREATE TABLE `appvisitasprogramadas` (
  `id_vp` double UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'ID Visita Programada',
  `id_se` double UNSIGNED NOT NULL DEFAULT 0 COMMENT 'ID Servicio',
  `id_u` double UNSIGNED NOT NULL DEFAULT 0 COMMENT 'ID Residente anfitrión',
  `origen_vp` enum('web','androidapp','iosapp','caseta') NOT NULL DEFAULT 'web',
  `nombre_vp` varchar(100) NOT NULL DEFAULT '',
  `asunto_vp` varchar(255) NOT NULL DEFAULT '',
  `telefono_vp` varchar(20) NOT NULL DEFAULT '',
  `tipovisita_vp` enum('unica','periodo') NOT NULL DEFAULT 'unica',
  `tipocruce_vp` enum('vehicular','peatonal') NOT NULL DEFAULT 'vehicular' COMMENT 'Tipo de cruce en caseta',
  `fechainicial_vp` date DEFAULT NULL,
  `horainicial_vp` time NOT NULL DEFAULT '00:00:00',
  `fechafinal_vp` date DEFAULT NULL,
  `horafinal_vp` time NOT NULL DEFAULT '23:59:59',
  `tokenqr_vp` varchar(50) NOT NULL DEFAULT '',
  `qractivo_vp` enum('y','n') NOT NULL DEFAULT 'y',
  `observacionguardia_vp` text DEFAULT NULL COMMENT 'Placas / notas para caseta',
  `observacionvisitante_vp` text DEFAULT NULL,
  `fechaexpiracion_qr` datetime DEFAULT NULL,
  `estado_vp` enum('pendiente','activo','usado','expirado','cancelado') NOT NULL DEFAULT 'pendiente',
  `idalta_vp` double UNSIGNED NOT NULL DEFAULT 0,
  `fechaalta_vp` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `idmodif_vp` double UNSIGNED DEFAULT NULL,
  `fechamodif_vp` datetime DEFAULT NULL,
  PRIMARY KEY (`id_vp`),
  KEY `idx_vp_servicio` (`id_se`),
  KEY `idx_vp_usuario` (`id_u`),
  KEY `idx_vp_token` (`tokenqr_vp`),
  KEY `idx_vp_fecha` (`fechainicial_vp`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Pases de visita (residente) validados en caseta (guardia)';

DROP TABLE IF EXISTS `apphistorialaccesos`;
CREATE TABLE `apphistorialaccesos` (
  `id_ha` double UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'ID historial acceso',
  `tipo_ha` enum('usuario','residente','visita','desconocido') NOT NULL DEFAULT 'usuario',
  `id_se` double UNSIGNED NOT NULL DEFAULT 0 COMMENT 'ID Servicio',
  `id_ur` double UNSIGNED NOT NULL DEFAULT 0 COMMENT 'ID Usuario Residente',
  `id_ug` double UNSIGNED NOT NULL DEFAULT 0 COMMENT 'ID Usuario Guardia (legacy)',
  `id_vp` double UNSIGNED NOT NULL DEFAULT 0 COMMENT 'ID Visita Programada (0 = sin visita)',
  `resultado_ha` enum('permitido','denegado') NOT NULL DEFAULT 'permitido',
  `motivo_ha` varchar(255) NOT NULL DEFAULT '',
  `movimiento_ha` enum('entrada','salida') NOT NULL DEFAULT 'entrada',
  `fecha_ha` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `id_uguardia_ha` double UNSIGNED NOT NULL DEFAULT 0 COMMENT 'ID Guardia que registró',
  `activo_ha` enum('y','n') NOT NULL DEFAULT 'y',
  `idalta_ha` double UNSIGNED NOT NULL DEFAULT 0,
  `fechaalta_ha` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `idmodif_ha` double UNSIGNED DEFAULT NULL,
  `fechamodif_ha` datetime DEFAULT NULL,
  PRIMARY KEY (`id_ha`),
  KEY `idx_ha_servicio_fecha` (`id_se`, `fecha_ha`),
  KEY `idx_ha_residente` (`id_ur`),
  KEY `idx_ha_visita` (`id_vp`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Bitácora de entradas y salidas en caseta';

-- ==============================================================================
-- 4. COMUNICACIÓN: COMUNICADOS, ADJUNTOS Y AMENIDADES
-- ==============================================================================

DROP TABLE IF EXISTS `appcomunicados`;
CREATE TABLE `appcomunicados` (
  `id_com` double UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'ID Comunicado',
  `id_se` double UNSIGNED NOT NULL DEFAULT 0 COMMENT 'ID Servicio',
  `id_ua` double UNSIGNED NOT NULL DEFAULT 0 COMMENT 'ID Usuario autor',
  `origen_com` enum('web','androidapp','iosapp') NOT NULL DEFAULT 'web',
  `titulo_com` varchar(150) NOT NULL,
  `contenido_com` text NOT NULL,
  `tipo_com` enum('general','aviso','finanzas','seguridad') NOT NULL DEFAULT 'general',
  `prioridad_com` enum('baja','normal','alta','urgente') NOT NULL DEFAULT 'normal',
  `requiereconfirmacion_com` enum('y','n') NOT NULL DEFAULT 'n',
  `fecha_com` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `fechavigencia_com` datetime DEFAULT NULL,
  `audiencia_com` enum('todos','residentes','administradores','personal') NOT NULL DEFAULT 'todos',
  `estado_com` enum('borrador','pendiente','activo','publicado','cancelado','archivado','expirado') NOT NULL DEFAULT 'borrador',
  `activo_com` enum('y','n') NOT NULL DEFAULT 'y',
  `idalta_com` double UNSIGNED NOT NULL DEFAULT 0,
  `fechaalta_com` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `idmodif_com` double UNSIGNED DEFAULT NULL,
  `fechamodif_com` datetime DEFAULT NULL,
  PRIMARY KEY (`id_com`),
  KEY `idx_comunicado_servicio` (`id_se`, `estado_com`, `fecha_com`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Comunicados de la administración';

DROP TABLE IF EXISTS `adjuntos`;
CREATE TABLE `adjuntos` (
  `id_ad` double UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_re` double UNSIGNED NOT NULL DEFAULT 0 COMMENT 'ID Reporte',
  `id_co` double UNSIGNED NOT NULL DEFAULT 0 COMMENT 'ID Comentario',
  `id_mo` double UNSIGNED NOT NULL DEFAULT 0 COMMENT 'ID Movimiento',
  `id_rg` double UNSIGNED NOT NULL DEFAULT 0 COMMENT 'ID Resguardo',
  `id_u` double UNSIGNED NOT NULL DEFAULT 0 COMMENT 'ID Usuario',
  `id_com` double UNSIGNED NOT NULL DEFAULT 0 COMMENT 'ID Comunicado',
  `documento_ad` enum('y','n') NOT NULL DEFAULT 'n',
  `pdf_ad` enum('y','n') NOT NULL DEFAULT 'n',
  `nombre_ad` varchar(255) NOT NULL DEFAULT '',
  `archivo_ad` varchar(255) NOT NULL,
  `directorio_ad` varchar(255) NOT NULL DEFAULT 'imagenes/',
  `fecha_ad` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `activo_ad` enum('y','n') NOT NULL DEFAULT 'y',
  `idalta_ad` double UNSIGNED NOT NULL DEFAULT 0,
  `fechaalta_ad` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `idmodif_ad` double UNSIGNED DEFAULT NULL,
  `fechamodif_ad` datetime DEFAULT NULL,
  PRIMARY KEY (`id_ad`),
  KEY `idx_ad_comunicado` (`id_com`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Archivos adjuntos (imágenes / PDF)';

DROP TABLE IF EXISTS `apprecursos`;
CREATE TABLE `apprecursos` (
  `id_rec` double UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'ID Recurso / Amenidad',
  `id_se` double UNSIGNED NOT NULL DEFAULT 0 COMMENT 'ID Servicio',
  `id_cl` double UNSIGNED NOT NULL DEFAULT 0 COMMENT 'ID Cliente',
  `nombre_rec` varchar(100) NOT NULL DEFAULT '',
  `descripcion_rec` varchar(255) NOT NULL DEFAULT '',
  `tipo_rec` enum('Equipo','Inmueble','Mobiliario','Otro') NOT NULL DEFAULT 'Otro',
  `capacidad_rec` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `costo_rec` decimal(10,4) UNSIGNED NOT NULL DEFAULT 0.0000,
  `estado_rec` enum('disponible','mantenimiento','inactivo') NOT NULL DEFAULT 'disponible',
  `activo_rec` enum('y','n') NOT NULL DEFAULT 'y',
  `idalta_rec` double UNSIGNED NOT NULL DEFAULT 0,
  `fechalta_rec` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `idmodif_rec` double UNSIGNED DEFAULT NULL,
  `fechamodif_rec` datetime DEFAULT NULL,
  PRIMARY KEY (`id_rec`),
  KEY `idx_rec_servicio` (`id_se`, `activo_rec`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Amenidades y recursos reservables';

-- ==============================================================================
-- 5. FINANZAS: CUOTAS Y PAGOS
-- ==============================================================================

DROP TABLE IF EXISTS `appcuotas`;
CREATE TABLE `appcuotas` (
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

DROP TABLE IF EXISTS `apppagos`;
CREATE TABLE `apppagos` (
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

DROP TABLE IF EXISTS `appleads`;
CREATE TABLE `appleads` (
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

DROP TABLE IF EXISTS `apppagos_intentos`;
CREATE TABLE `apppagos_intentos` (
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
-- 6. DATOS DE PRUEBA (Comunidad principal: id_se = 2 "Residencial Cumbres Del Ángel")
-- ==============================================================================

INSERT INTO `roles` (`id_ro`, `rol_ro`, `descripcion_ro`, `activo_ro`) VALUES
(0, '(Sin rol)',      '',                        'n'),
(1, 'Administrativo', 'Personal administrativo', 'y'),
(2, 'Supervisor',     'Supervisores',            'y'),
(3, 'Guardia',        'Guardia de seguridad',    'y'),
(4, 'Administrador',         'Administrador de Fraccionamiento', 'y'),
(5, 'Residente',             'Residente App',                    'y'),
(6, 'Administrador General', 'Acceso total a todos los fraccionamientos', 'y');

INSERT INTO `servicios` (`id_se`, `id_cl`, `id_li`, `id_zo`, `nombre_se`, `direccion_se`, `telefono_se`, `compania_se`, `orden_se`, `idalta_se`) VALUES
(1, 1, 0, 1, 'Torre Altavista Condominios',   'Paseo Tabasco 1203, Villahermosa, Tabasco',  '9931234567',   'HEYLEX', 1, 1),
(2, 2, 1, 1, 'Residencial Cumbres Del Ángel', 'Av. Universidad 402, Villahermosa, Tabasco', '529933784115', 'HEYLEX', 2, 1);

INSERT INTO `appcomunidades` (`id_com`, `id_li`, `codigo_li`, `nombre_com`, `descripcion_com`, `ubicacion_com`, `tipo_com`, `banco_com`, `beneficiario_com`, `clabe_com`, `whatsapp_com`) VALUES
(1, 0, '',                             'Torre Altavista Condominios',   'Torre de condominios residenciales', 'Paseo Tabasco 1203, Villahermosa, Tabasco',  'condominio',      'Santander México', 'Condominio Altavista A.C.',     '014 790 00987654321 2', '529931234567'),
(2, 1, 'KD7XM-4Z8PQ-TN6KY-R3V2A-9F4C', 'Residencial Cumbres Del Ángel', 'Fraccionamiento Residencial Privado', 'Av. Universidad 402, Villahermosa, Tabasco', 'fraccionamiento', 'BBVA México',      'Fraccionamiento Cumbres A.C.', '012 790 00123456789 4', '529933784115');

INSERT INTO `appplanes` (`id_plan`, `codigo_plan`, `nombre_plan`, `descripcion_plan`, `max_activaciones_plan`, `duracion_meses_plan`, `precio_plan`, `activo_plan`) VALUES
(1, 'PILOTO',     'Plan Piloto / Evaluación', 'Ideal para pruebas operativas de caseta y portal hasta 15 residentes.', 15,  1,    0.00, 'y'),
(2, 'BASICO',     'Plan Residencial Básico',  'Fraccionamientos y privadas pequeñas hasta 50 residentes activos.',     50, 12, 1990.00, 'y'),
(3, 'PRO',        'Plan Residencial Pro',     'Residenciales y condominios medianos hasta 200 residentes activos.',   200, 12, 3990.00, 'y'),
(4, 'ENTERPRISE', 'Plan Enterprise / Macro',  'Desarrollos grandes y corporativos hasta 500 residentes activos.',     500, 12, 7490.00, 'y');

INSERT INTO `applicencias` (`id_lic`, `id_cl`, `id_se`, `id_plan`, `tipo_lic`, `clave_lic`, `fechacreacion_lic`, `fechaactivacion_lic`, `fechavencimiento_lic`, `estado_lic`, `maximasactivaciones_lic`, `activacionesactuales_lic`, `activo_lic`) VALUES
(1, 2, 2, 3, 'Plan Residencial Pro', 'KD7XM-4Z8PQ-TN6KY-R3V2A-9F4C', '2026-04-20', '2026-04-20', '2026-12-31', 'activo', 200, 4, 'y');

-- Usuarios semilla (RN-01 / RN-09):
--   * 1 Administrador General global (1650, rol 6 - puede haber 1..N sin fila en serviciosusuarios)
--   * 1 Administrador local exclusivo por cada fraccionamiento (1652 -> Cumbres id_se=2; 1653 -> Altavista id_se=1)
--   * 1 Guardia (721, rol 3) y 4 Residentes (1665-1668, rol 5) en Cumbres
INSERT INTO `usuarios` (`id_u`, `id_ro`, `id_eu`, `email_u`, `pasword_u`, `tokenqr_u`, `qractivo_u`, `nombre_u`, `apaterno_u`, `amaterno_u`, `sexo_u`, `telefonomovil_u`, `colonia_u`, `calle_u`, `numero_u`, `numerointerior_u`, `activo_u`) VALUES
(721,  3, 1, 'guardia@heylex.mx',         MD5('guardia123'),       'HLX-GRD-GOMEZ-01',     'y', 'Roberto',      'Gómez',   'Oficial',  'h', '+52 993 555 0101', 'Caseta Principal',       'Acceso Vehicular',    'A',  '',  'y'),
(1650, 6, 1, 'admingeneral@heylex.mx',    MD5('HeylexAdmin2026!'), 'HLX-ADG-CORP-01',      'y', 'Dirección',    'General', 'HEYLEX',   'h', '+52 993 378 4115', 'Corporativo HEYLEX',     'Acceso Global',       '0',  '',  'y'),
(1652, 4, 1, 'admin@heylex.mx',           MD5('admin123'),         'HLX-ADM-MORALES-01',   'y', 'Lic. Roberto', 'Morales', 'Pérez',    'h', '+52 993 311 2233', 'Administración Cumbres', 'Oficinas Cumbres',    '1',  '',  'y'),
(1653, 4, 1, 'admin.altavista@heylex.mx', MD5('admin123'),         'HLX-ADM-ALTAVISTA-01', 'y', 'Arq. Mariana', 'Estrada', 'López',    'm', '+52 993 422 5566', 'Admin Altavista',        'Torre Altavista',     'PB', '',  'y'),
(1665, 5, 1, 'residente@heylex.mx',       MD5('password123'),      'HLX-RES-MENDOZA-42B',  'y', 'Carlos',       'Mendoza', 'R.',       'h', '+52 993 123 4567', 'Privada Los Robles',     'Roble Real',          '42', 'B', 'y'),
(1666, 5, 3, 'suspendido@heylex.mx',      MD5('password123'),      'HLX-RES-GARZA-18A',    'n', 'Ana Sofía',    'Garza',   'Treviño',  'm', '+52 993 987 6543', 'Privada Los Robles',     'Roble Real',          '18', 'A', 'y'),
(1667, 5, 1, 'david.ruiz@heylex.mx',      MD5('password123'),      'HLX-RES-RUIZ-LOT07',   'y', 'David',        'Ruiz',    'Calderón', 'h', '+52 993 555 1122', 'Av. Las Palmas',         'Circuito Palmeras',   '07', '',  'y'),
(1668, 5, 3, 'valeria.ortiz@heylex.mx',   MD5('password123'),      'HLX-RES-ORTIZ-03C',    'n', 'Valeria',      'Ortiz',   'Blanco',   'm', '+52 993 666 3344', 'Privada Magnolia',       'Paseo de las Flores', '03', 'C', 'y');

ALTER TABLE `usuarios` AUTO_INCREMENT = 1700;

-- Asignación 1:1 de Administradores locales y personal/residentes (Admin General 1650 es global: 0 filas aquí)
INSERT INTO `serviciosusuarios` (`id_se`, `id_u`) VALUES
(1, 1653),
(2, 1652),
(2, 721),
(2, 1665), (2, 1666), (2, 1667), (2, 1668);

INSERT INTO `appinvitaciones` (`id_inv`, `id_se`, `id_uc`, `origen_inv`, `tipo_inv`, `invitacion_inv`, `usosmaximos_inv`, `usosactuales_inv`, `fechacreacion_inv`, `fechavencimiento_inv`, `estado_inv`) VALUES
(101, 2, 1650, 'web', 'residente',     'INV-WQGX1M',  10, 4, '2026-06-10 14:54:04', '2026-12-31 23:59:59', 'activo'),
(102, 2, 1650, 'web', 'residente',     'INV-IB8LL3',  10, 6, '2026-10-01 18:21:30', '2026-11-30 23:59:59', 'activo'),
(103, 2, 1650, 'web', 'administrador', 'ADM-SEC2026',  1, 1, '2026-01-15 09:00:00', '2026-12-31 23:59:59', 'inactivo');

-- Visitas con fechas relativas al día de instalación para que los QR sean válidos al probar
INSERT INTO `appvisitasprogramadas` (`id_vp`, `id_se`, `id_u`, `origen_vp`, `nombre_vp`, `asunto_vp`, `telefono_vp`, `tipovisita_vp`, `tipocruce_vp`, `fechainicial_vp`, `horainicial_vp`, `fechafinal_vp`, `horafinal_vp`, `tokenqr_vp`, `qractivo_vp`, `observacionguardia_vp`, `observacionvisitante_vp`, `estado_vp`) VALUES
(501, 2, 1665, 'web', 'Roberto Sánchez',         'Reunión de Proyectos',    '+52 993 444 8811', 'unica',   'vehicular', CURDATE(),                            '00:00:00', DATE_ADD(CURDATE(), INTERVAL 1 DAY), '23:59:59', 'HLX-VISIT-894A',   'y', 'Placas: WSR-4421', 'Presentar código en tótem',     'activo'),
(502, 2, 1665, 'web', 'Técnico de Fibra Telmex', 'Instalación de Servicio', '+52 993 111 2233', 'unica',   'vehicular', DATE_SUB(CURDATE(), INTERVAL 2 DAY), '10:00:00', DATE_SUB(CURDATE(), INTERVAL 2 DAY), '18:00:00', 'HLX-VISIT-TELMEX', 'y', 'Placas: WSA-9011', 'Lleva escalera y herramientas', 'activo'),
(503, 2, 1667, 'web', 'Dra. Carmen Villalobos',  'Visita Médica Familiar',  '+52 993 888 9900', 'periodo', 'peatonal',  DATE_SUB(CURDATE(), INTERVAL 1 DAY), '07:00:00', DATE_ADD(CURDATE(), INTERVAL 4 DAY), '20:00:00', 'HLX-VISIT-CARMEN', 'y', '',                 'Pase frecuente autorizado',     'activo'),
(504, 2, 1666, 'web', 'Mariana López',           'Visita social',           '+52 993 222 7788', 'unica',   'vehicular', CURDATE(),                            '09:00:00', CURDATE(),                            '22:00:00', 'HLX-VISIT-MORA01', 'y', 'Placas: XYZ-1020', '',                              'activo');

INSERT INTO `apphistorialaccesos` (`id_ha`, `tipo_ha`, `id_se`, `id_ur`, `id_uguardia_ha`, `id_vp`, `resultado_ha`, `motivo_ha`, `movimiento_ha`, `fecha_ha`) VALUES
(201, 'usuario', 2, 1665, 721, 0,   'permitido', 'Usuario activo',             'entrada', DATE_SUB(NOW(), INTERVAL 3 HOUR)),
(202, 'visita',  2, 1665, 721, 501, 'permitido', 'QR activo de visita',        'entrada', DATE_SUB(NOW(), INTERVAL 2 HOUR)),
(203, 'visita',  2, 1665, 721, 502, 'denegado',  'QR expirado en horario',     'entrada', DATE_SUB(NOW(), INTERVAL 2 DAY)),
(204, 'usuario', 2, 1665, 721, 0,   'permitido', 'Salida de residente',        'salida',  DATE_SUB(NOW(), INTERVAL 1 HOUR)),
(205, 'usuario', 2, 1666, 721, 0,   'denegado',  'Acceso suspendido por mora', 'entrada', DATE_SUB(NOW(), INTERVAL 5 HOUR));

INSERT INTO `appcomunicados` (`id_com`, `id_se`, `id_ua`, `origen_com`, `titulo_com`, `contenido_com`, `tipo_com`, `prioridad_com`, `requiereconfirmacion_com`, `fecha_com`, `audiencia_com`, `estado_com`, `idalta_com`) VALUES
(1, 2, 1652, 'web', 'AVISO: Mantenimiento de áreas comunes y jornada de limpieza',
 'Estimados vecinos:\n\nEl próximo lunes se realizarán labores de mantenimiento preventivo y limpieza profunda en áreas comunes, incluyendo la zona de juegos infantiles y la casa club.\n\nHorario: 08:00 a 16:00 horas.\n\nLes pedimos retirar vehículos o pertenencias personales de dichas áreas.\n\nAtentamente,\nLa Administración',
 'aviso', 'normal', 'y', DATE_SUB(NOW(), INTERVAL 10 DAY), 'todos', 'activo', 1652),
(2, 2, 1652, 'web', 'RECOMENDACIONES DE SEGURIDAD - Ingreso de visitas',
 'A toda la comunidad:\n\n• Registro previo: notifique en la app la llegada de visitas, proveedores o delivery.\n• Identificación: se solicitará identificación oficial en caseta a toda persona ajena.\n• Velocidad: el límite dentro del fraccionamiento es de 20 km/h.\n\nLa seguridad es tarea de todos.\n\nLa Administración',
 'seguridad', 'alta', 'y', DATE_SUB(NOW(), INTERVAL 7 DAY), 'todos', 'activo', 1652),
(3, 2, 1652, 'web', 'Recordatorio: Pago de cuotas de mantenimiento',
 'Estimado/a propietario/a:\n\nLe recordamos que la cuota de mantenimiento vence el día 10 de cada mes. Su pago puntual cubre seguridad 24/7, alumbrado, recolección de basura y jardinería.\n\nMonto: $1,850.00 MXN\nCuenta BBVA CLABE: 012 790 00123456789 4\n\nSi ya realizó su pago, omita este mensaje.',
 'finanzas', 'normal', 'y', DATE_SUB(NOW(), INTERVAL 3 DAY), 'todos', 'activo', 1652),
(4, 2, 1652, 'web', 'Mantenimiento de áreas verdes',
 'Se informa que el lunes se dará mantenimiento a las áreas verdes. Favor de mantener a sus mascotas bajo control y permitir trabajar al personal sin contratiempos.',
 'aviso', 'normal', 'n', DATE_SUB(NOW(), INTERVAL 1 DAY), 'todos', 'activo', 1652);

INSERT INTO `adjuntos` (`id_ad`, `id_u`, `id_com`, `nombre_ad`, `archivo_ad`, `directorio_ad`, `idalta_ad`) VALUES
(683, 1652, 1, 'IMG_1763437732', 'comunicado_1763437732.png', 'imagenes/', 1652),
(687, 1652, 3, 'imagen_1777271443929', 'comunicado_1777271447.jpg', 'imagenes/', 1652);

INSERT INTO `apprecursos` (`id_rec`, `id_se`, `id_cl`, `nombre_rec`, `descripcion_rec`, `tipo_rec`, `capacidad_rec`, `costo_rec`, `estado_rec`, `idalta_rec`) VALUES
(1, 2, 2, 'Salón de fiestas',                'Salón de fiestas para 100 personas', 'Inmueble',   100, 1500.0000, 'disponible',    1652),
(2, 2, 2, 'Cancha de Basquetbol / Voleibol', 'Cancha de usos múltiples',           'Inmueble',   200,    0.0000, 'disponible',    1652),
(3, 2, 2, 'Alberca',                         'Alberca privada',                    'Inmueble',    20,    0.0000, 'mantenimiento', 1652),
(4, 2, 2, 'Palapa y Asador',                 'Palapa con asador familiar',         'Mobiliario',   4,  650.0000, 'disponible',    1652),
(5, 2, 2, 'Mesas',                           'Mesas plegables',                    'Mobiliario',   6,    0.0000, 'disponible',    1652),
(6, 2, 2, 'Cancha de tenis',                 'Cancha de tenis',                    'Inmueble',    40,    0.0000, 'disponible',    1652);

-- Cuotas: 1665 al corriente (1 pendiente), 1666 y 1668 con vencidas (suspendidos), 1667 al corriente
INSERT INTO `appcuotas` (`id_cuo`, `id_se`, `id_u`, `concepto_cuo`, `tipo_cuo`, `monto_cuo`, `fechavencimiento_cuo`, `estado_cuo`, `fechageneracion_cuo`) VALUES
(1, 2, 1665, 'Mantenimiento Mensual Vigente',           'ordinaria', 1850.00, DATE_ADD(CURDATE(), INTERVAL 15 DAY), 'pendiente', NOW()),
(2, 2, 1665, 'Mantenimiento Mensual Octubre 2026',      'ordinaria', 1850.00, '2026-10-10', 'pagada',    '2026-10-01 00:00:00'),
(3, 2, 1666, 'Mantenimiento Mensual Octubre 2026',      'ordinaria', 1850.00, '2026-10-10', 'vencida',   '2026-10-01 00:00:00'),
(4, 2, 1666, 'Mantenimiento Mensual Septiembre 2026',   'ordinaria', 1850.00, '2026-09-10', 'vencida',   '2026-09-01 00:00:00'),
(5, 2, 1668, 'Mantenimiento Mensual Agosto 2026',       'ordinaria', 1850.00, '2026-08-10', 'vencida',   '2026-08-01 00:00:00'),
(6, 2, 1668, 'Mantenimiento Mensual Septiembre 2026',   'ordinaria', 1850.00, '2026-09-10', 'vencida',   '2026-09-01 00:00:00'),
(7, 2, 1668, 'Mantenimiento Mensual Octubre 2026',      'ordinaria', 1850.00, '2026-10-10', 'vencida',   '2026-10-01 00:00:00'),
(8, 2, 1667, 'Renta Palapa & Asador de Convivencia',    'amenidad',   650.00, '2026-11-05', 'pagada',    '2026-11-01 10:00:00'),
(9, 2, 1667, 'Mantenimiento Mensual Noviembre 2026',    'ordinaria', 1850.00, '2026-11-10', 'pagada',    '2026-11-01 00:00:00');

INSERT INTO `apppagos` (`id_pag`, `id_cuo`, `id_u`, `id_ua`, `folio_pag`, `monto_pag`, `metodo_pag`, `referencia_pag`, `comprobante_url_pag`, `fechapago_pag`, `estado_pag`, `notas_pag`, `fecharegistro_pag`) VALUES
(1, 2, 1665, 1652, 'REC-2026-00084', 1850.00, 'transferencia', 'SPEI-BBVA-7829104', 'recibos/rec_00084.pdf', '2026-10-05 11:22:15', 'verificado', 'Pago puntual con transferencia bancaria SPEI', '2026-10-05 11:30:00'),
(2, 8, 1667, 1652, 'REC-2026-00109',  650.00, 'efectivo',      'REC-CAJA-044',      'recibos/rec_00109.pdf', '2026-11-01 14:00:00', 'verificado', 'Liquidación en caseta de vigilancia para evento', '2026-11-01 14:05:00'),
(3, 9, 1667, 1652, 'REC-2026-00110', 1850.00, 'transferencia', 'SPEI-SANT-9932184', '',                      NOW(),                 'verificado', 'Pago mes corriente', NOW());

SET FOREIGN_KEY_CHECKS = 1;

-- ==============================================================================
-- 7. PLANTILLA SQL OPCIONAL PARA ALTA MANUAL (También disponible en Panel Admin)
--    Ver reglas oficiales de roles y cupos en docs/REGLAS_DE_NEGOCIO.md
--    id_ro: 3 = Guardia, 4 = Administrador (máx. 1/fracc.), 5 = Residente, 6 = Admin General (1..N global)
-- ==============================================================================
-- INSERT INTO `usuarios` (`id_ro`, `email_u`, `pasword_u`, `tokenqr_u`, `nombre_u`, `apaterno_u`, `amaterno_u`, `sexo_u`, `telefonomovil_u`, `colonia_u`, `calle_u`, `numero_u`, `numerointerior_u`)
-- VALUES (5, 'nuevo@correo.mx', MD5('ContraseñaTemporal1'), CONCAT('HLX-RES-', UPPER(SUBSTRING(MD5(RAND()), 1, 8))), 'Nombre', 'ApellidoP', 'ApellidoM', 'h', '+52 993 000 0000', 'Privada X', 'Calle Y', '10', '');
-- INSERT INTO `serviciosusuarios` (`id_se`, `id_u`) VALUES (2, LAST_INSERT_ID());
