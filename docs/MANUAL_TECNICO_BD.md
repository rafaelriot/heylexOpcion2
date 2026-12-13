# HEYLEX — Manual Técnico de Base de Datos y Lógica de Negocio

> **Documentación Técnica Oficial** · Versión 2.0 · Actualizada: 2026-12-13  
> Esquema fuente: `database/heylex_xampp_install.sql` / `database/heylex_hostinger_install.sql` · Motor: **MySQL / MariaDB (InnoDB, `utf8mb4_unicode_ci`)**

---

## Tabla de Contenido

- [1. Arquitectura General y Convenciones del Esquema](#1-arquitectura-general-y-convenciones-del-esquema)
- [2. Diagrama Entidad-Relación (ER)](#2-diagrama-entidad-relación-er)
- [3. Dominio 1 — Multi-tenancy, Catálogos y Licenciamiento SaaS](#3-dominio-1--multi-tenancy-catálogos-y-licenciamiento-saas)
  - [3.1 `roles`](#31-roles)
  - [3.2 `servicios`](#32-servicios)
  - [3.3 `appcomunidades`](#33-appcomunidades)
  - [3.4 `appplanes`](#34-appplanes)
  - [3.5 `applicencias`](#35-applicencias)
- [4. Dominio 2 — Identidad, Usuarios y Enrolamiento](#4-dominio-2--identidad-usuarios-y-enrolamiento)
  - [4.1 `usuarios`](#41-usuarios)
  - [4.2 `serviciosusuarios`](#42-serviciosusuarios)
  - [4.3 `appinvitaciones`](#43-appinvitaciones)
- [5. Dominio 3 — Control de Accesos y Caseta](#5-dominio-3--control-de-accesos-y-caseta)
  - [5.1 `appvisitasprogramadas`](#51-appvisitasprogramadas)
  - [5.2 `apphistorialaccesos`](#52-apphistorialaccesos)
- [6. Dominio 4 — Comunicación, Adjuntos y Amenidades](#6-dominio-4--comunicación-adjuntos-y-amenidades)
  - [6.1 `appcomunicados`](#61-appcomunicados)
  - [6.2 `adjuntos`](#62-adjuntos)
  - [6.3 `apprecursos`](#63-apprecursos)
- [7. Dominio 5 — Finanzas y Cobranza Condominal](#7-dominio-5--finanzas-y-cobranza-condominal)
  - [7.1 `appcuotas`](#71-appcuotas)
  - [7.2 `apppagos`](#72-apppagos)
- [8. Dominio 6 — Comercial B2B](#8-dominio-6--comercial-b2b)
  - [8.1 `appleads`](#81-appleads)
- [9. Matriz de Tablas ↔ Modelos PHP ↔ Controladores](#9-matriz-de-tablas--modelos-php--controladores)

---

## 1. Arquitectura General y Convenciones del Esquema

La base de datos de **HEYLEX** consta de **16 tablas** diseñadas bajo un modelo **multi-tenant** donde la entidad raíz de aislamiento es el **fraccionamiento/condominio (`servicios.id_se`)**.

### Convenciones técnicas clave
- **Llaves lógicas sin `CONSTRAINT FOREIGN KEY` físicas:** Todas las relaciones entre tablas (`id_se`, `id_u`, `id_ro`, `id_plan`, `id_li`, `id_vp`, `id_cuo`, `id_com`) se mantienen mediante índices y validaciones en la capa de Modelos PHP (`backend/models/`). Esto permite ejecutar migraciones idempotentes y sincronizaciones en MySQL compartido (XAMPP y Hostinger) sin bloqueos por orden de inserción.
- **Borrado lógico (`Soft Delete`):** La mayoría de las entidades operativas utilizan una bandera `activo_* ENUM('y','n')` (`activo_se`, `activo_u`, `activo_lic`, `activo_inv`, `activo_com`, `activo_rec`, `activo_ha`, `activo_ad`, `activo_lead`, `activo_plan`, `activo_ro`). Las consultas de operación filtran por `activo_* = 'y'` para preservar la integridad histórica y auditoría.
- **Trazabilidad de auditoría:** Las tablas heredadas y extendidas incluyen columnas de autoría `idalta_*`, `fechaalta_*`, `idmodif_*`, `fechamodif_*`.
- **Sufijos por tabla:** Cada columna conserva un sufijo identificador de su tabla (`_ro`, `_se`, `_com`, `_plan`, `_lic`, `_u`, `_us`/`_su`, `_inv`, `_vp`, `_ha`, `_ad`, `_rec`, `_cuo`, `_pag`, `_lead`), evitando colisiones en `JOIN` complejos.

---

## 2. Diagrama Entidad-Relación (ER)

```mermaid
erDiagram
  roles ||--o{ usuarios : "id_ro"
  servicios ||--|| appcomunidades : "id_se = id_com"
  appplanes ||--o{ applicencias : "id_plan"
  servicios ||--o| applicencias : "1:1 id_se"
  servicios ||--o{ serviciosusuarios : "id_se"
  usuarios ||--o{ serviciosusuarios : "id_u"
  servicios ||--o{ appinvitaciones : "id_se"
  usuarios ||--o{ appinvitaciones : "id_uc creador"
  servicios ||--o{ appvisitasprogramadas : "id_se"
  usuarios ||--o{ appvisitasprogramadas : "id_u anfitrion"
  servicios ||--o{ apphistorialaccesos : "id_se"
  usuarios ||--o{ apphistorialaccesos : "id_ur / id_uguardia_ha"
  appvisitasprogramadas ||--o{ apphistorialaccesos : "id_vp (0 si residente)"
  servicios ||--o{ appcomunicados : "id_se"
  appcomunicados ||--o{ adjuntos : "id_com"
  servicios ||--o{ apprecursos : "id_se"
  servicios ||--o{ appcuotas : "id_se"
  usuarios ||--o{ appcuotas : "id_u"
  appcuotas ||--o{ apppagos : "id_cuo"
  usuarios ||--o{ apppagos : "id_u / id_ua"
```

---

## 3. Dominio 1 — Multi-tenancy, Catálogos y Licenciamiento SaaS

### 3.1 `roles`
Catálogo maestro de perfiles de usuario del sistema.

- **Llaves e índices:** `PRIMARY KEY (id_ro)`.
- **Valores oficiales:**
  - `0` `(Sin rol)` — `activo_ro = 'n'` (placeholder legacy).
  - `1` `Administrativo`, `2` `Supervisor` — roles heredados sin acceso a módulos operativos actuales.
  - `3` `Guardia` — operador de caseta (`caseta.html`).
  - `4` `Administrador` — Administrador Local asignado `1:1` a un fraccionamiento (`admin.html`).
  - `5` `Residente` — usuario habitacional (`index.html` Portal de Residentes).
  - `6` `Administrador General` — superadministrador global multi-fraccionamiento (`admin.html`).
- **Lógica de negocio (`RN-01`, `RN-02`):** El mapeo numérico a nombre de rol en JWT (`GUARDIA`, `ADMINISTRADOR`, `RESIDENTE`, `ADMINISTRADOR_GENERAL`) determina la matriz completa de permisos de la API.

### 3.2 `servicios`
Entidad raíz del modelo **multi-tenant**: representa cada fraccionamiento, condominio o desarrollo atendido.

- **Llaves e índices:** `PRIMARY KEY (id_se)`, `UNIQUE KEY uk_servicio_nombre (nombre_se)`.
- **Campos clave:**
  - `id_se`: identificador del desarrollo usado en casi todas las tablas del sistema.
  - `id_li`: referencia rápida a la licencia actualmente vinculada (`applicencias.id_lic`, `0` si no tiene).
  - `nombre_se`, `direccion_se`, `telefono_se`, `compania_se`: datos generales mostrados en login, caseta y portal.
  - `activo_se` (`'y'|'n'`): habilita o da de baja lógica al fraccionamiento.
- **Lógica de negocio:**
  - Todo fraccionamiento activo en `servicios` debe tener su registro espejo `1:1` en `appcomunidades`.
  - No se permite eliminar/desactivar el **último** fraccionamiento activo del sistema (`CommunityModel` / `CommunityController`).
  - En `login`, `UserModel::getAssignment()` lee `direccion_se` para construir la ficha del inmueble del usuario.

### 3.3 `appcomunidades`
Extensión `1:1` de `servicios` enfocada en configuración comunitaria y datos bancarios de cobranza SPEI.

- **Llaves e índices:** `PRIMARY KEY (id_com)` (mismo ID que `servicios.id_se`), `KEY idx_com_licencia (id_li)`.
- **Campos clave:**
  - `id_li`, `codigo_li`: espejo de la licencia activa asignada.
  - `tipo_com` (`fraccionamiento`, `condominio`, `estacionamiento`, `fabrica`, `residencial`, `edificio`).
  - `banco_com`, `beneficiario_com`, `clabe_com`, `whatsapp_com`: datos mostrados en tiempo real en la pestaña **Datos del Inmueble** del Portal de Residentes para transferencias SPEI.
- **Lógica de negocio:**
  - Al crear, editar o asignar licencia a un fraccionamiento desde `CommunityModel` o `LicenseModel`, se sincronizan `servicios` y `appcomunidades` para mantener consistentes `id_li`, `codigo_li`, dirección y teléfono.

### 3.4 `appplanes`
Catálogo comercial de planes SaaS administrado exclusivamente por `ADMINISTRADOR_GENERAL`.

- **Llaves e índices:** `PRIMARY KEY (id_plan)`, `UNIQUE KEY uk_plan_codigo (codigo_plan)`.
- **Campos clave:**
  - `codigo_plan` (ej. `PILOTO`, `BASICO`, `PRO`, `ENTERPRISE`), `nombre_plan`.
  - `max_activaciones_plan`: **tope fijo de residentes activos** que heredarán las licencias emitidas con este plan.
  - `duracion_meses_plan`, `precio_plan`.
  - `activo_plan` (`'y'|'n'`).
- **Lógica de negocio (`RN-12`):**
  - Al editar un plan en `PlanModel`, si se modifica `nombre_plan` o `max_activaciones_plan`, los cambios se propagan a sus licencias vinculadas en `applicencias`.
  - **Candado de integridad:** el sistema impide reducir `max_activaciones_plan` por debajo del número de residentes activos que ya tenga alguna licencia de ese plan.

### 3.5 `applicencias`
Controla el licenciamiento SaaS de cada desarrollo y la capacidad de residentes permitida.

- **Llaves e índices:** `PRIMARY KEY (id_lic)`, `UNIQUE KEY uk_licencia_clave (clave_lic)`, `KEY idx_lic_servicio (id_se, activo_lic)`, `KEY idx_lic_plan (id_plan)`.
- **Campos clave:**
  - `id_plan`, `tipo_lic`: plan del catálogo del cual hereda el cupo.
  - `id_se`: fraccionamiento asignado (`0` si está disponible).
  - `estado_lic` (`'activo'`, `'inactivo'`, `'expirado'`): controla si la licencia fue pagada/activada.
  - `fechavencimiento_lic`: fecha límite de vigencia.
  - `maximasactivaciones_lic`: cupo máximo de **residentes** activos.
  - `activacionesactuales_lic`: contador sincronizado de residentes activos en ese `id_se`.
- **Lógica de negocio (`RN-03`, `RN-12`):**
  - **Exclusividad `1:1`:** una clave de licencia solo puede estar asignada a **un fraccionamiento activo a la vez**; para reasignarla primero debe liberarse o no estar ocupada por otro `id_se`.
  - **Creación:** toda licencia nueva emitida por `ADMINISTRADOR_GENERAL` nace con `estado_lic = 'inactivo'` (pendiente de pago) hasta que se confirme el pago o el Administrador Local la active con su clave.
  - **Cupo exclusivo para Residentes:** solo los usuarios con `id_ro = 5` (`RESIDENTE`) y `activo_u = 'y'` consumen lugar en `activacionesactuales_lic`. **Guardias (`id_ro = 3`) y Administradores (`id_ro = 4`, `6`) no consumen cupo.**
  - **Bloqueo operativo:** si el fraccionamiento no tiene licencia activa o está vencida (`fechavencimiento_lic < CURDATE()`), `admin.html` bloquea operaciones y `caseta.html` queda restringida hasta activar una licencia vigente.

---

## 4. Dominio 2 — Identidad, Usuarios y Enrolamiento

### 4.1 `usuarios`
Padrón único de cuentas autenticables (Residentes, Guardias, Administradores Locales y Administradores Generales).

- **Llaves e índices:** `PRIMARY KEY (id_u)`, `UNIQUE KEY uk_usuario_email (email_u)`, `KEY idx_usuario_rol (id_ro)`, `KEY idx_usuario_estatus (id_eu)`, `KEY idx_usuario_tokenqr (tokenqr_u)`.
- **Campos clave:**
  - `id_ro`: rol del usuario (`3`, `4`, `5`, `6`).
  - `id_eu`: estatus operativo (`1` = Activo / Al corriente, `3` = Suspendido por mora o decisión administrativa).
  - `pasword_u`: hash `bcrypt` (`password_hash`). Soporta migración transparente desde hashes MD5 legacy durante el primer inicio de sesión exitoso en `AuthController`.
  - `tokenqr_u`, `qractivo_u`: identificador base del residente para su credencial QR y bandera de habilitación.
  - `calle_u`, `numero_u`, `numerointerior_u`, `colonia_u`: domicilio del residente dentro del fraccionamiento.
  - `activo_u` (`'y'|'n'`): borrado lógico de la cuenta.
- **Lógica de negocio (`RN-01`, `RN-04`, `RN-05`, `RN-06`):**
  - **QR Dinámico de Residente:** `AuthController` emite un token temporal firmado con vigencia de **180 segundos**; al validarlo en caseta, `GuardModel` verifica que `activo_u = 'y'`, `id_eu = 1`, `qractivo_u = 'y'` y que no existan cuotas vencidas.
  - **Autogestión de perfil:** todo usuario autenticado puede actualizar su nombre, teléfono y contraseña (validando contraseña actual) desde `AuthController`.
  - **Protección de rol global:** nunca se puede eliminar ni degradar al último `ADMINISTRADOR_GENERAL` (`id_ro = 6`) activo.

### 4.2 `serviciosusuarios`
Tabla pivote que vincula a un usuario (`id_u`) con su fraccionamiento (`id_se`).

- **Llaves e índices:** `PRIMARY KEY (id_us)`, `UNIQUE KEY uk_servicio_usuario (id_se, id_u)`, `KEY idx_su_usuario (id_u)`.
- **Lógica de negocio (`RN-01`, `RN-02`, `RN-11`):**
  - **Aislamiento multi-tenant:** para `RESIDENTE` (`5`), `GUARDIA` (`3`) y `ADMINISTRADOR` local (`4`), esta tabla define el único `id_se` al que tienen acceso. Cualquier petición de API hacia otro `id_se` retorna `403 Forbidden`.
  - **Exclusividad `1:1` de Administrador Local:** cada fraccionamiento solo puede tener **máximo un `ADMINISTRADOR` (`id_ro = 4`) activo** (`activo_u = 'y'`) asociado en `serviciosusuarios`. Intentar crear un segundo devuelve `409 Conflict`.
  - **Excepción Global:** `ADMINISTRADOR_GENERAL` (`id_ro = 6`) **no requiere fila fija en `serviciosusuarios`** ni está atado a ningún inmueble; puede consultar y operar cualquier `id_se` activo.

### 4.3 `appinvitaciones`
Códigos de enrolamiento para auto-registro de nuevos usuarios desde `index.html`.

- **Llaves e índices:** `PRIMARY KEY (id_inv)`, `UNIQUE KEY uk_invitacion_codigo (invitacion_inv)`, `KEY idx_inv_servicio (id_se)`.
- **Campos clave:**
  - `tipo_inv` (`'residente'` → prefijo `INV-`, `'administrador'` → prefijo `ADM-`).
  - `usosmaximos_inv`, `usosactuales_inv`: control de redenciones permitidas.
  - `fechavencimiento_inv`, `estado_inv` (`'activo'|'inactivo'|'expirado'`), `activo_inv`.
- **Lógica de negocio (`RN-11`, `RN-12`, `RN-13`):**
  - **Códigos `INV-` (Residentes):** pueden ser generados por `ADMINISTRADOR` local o `ADMINISTRADOR_GENERAL`. Su `usosmaximos_inv` no puede exceder el cupo disponible de la licencia (`maximasactivaciones_lic - activacionesactuales_lic`).
  - **Códigos `ADM-` (Administrador Local):** solo pueden ser emitidos por `ADMINISTRADOR_GENERAL`, siempre con **`usosmaximos_inv = 1`**, y quedan bloqueados (`409 Conflict`) si el fraccionamiento destino ya tiene un Administrador Local activo.
  - Al canjearse exitosamente en `EnrollmentController`, incrementa `usosactuales_inv` (pasando a `inactivo` si llega a `usosmaximos_inv`), crea el registro en `usuarios` + `serviciosusuarios` y sincroniza `applicencias.activacionesactuales_lic` si fue residente.

---

## 5. Dominio 3 — Control de Accesos y Caseta

### 5.1 `appvisitasprogramadas`
Almacena los pases QR generados por residentes para visitantes/paquetería y los ingresos exprés creados por guardias en caseta.

- **Llaves e índices:** `PRIMARY KEY (id_vp)`, `KEY idx_vp_servicio (id_se)`, `KEY idx_vp_usuario (id_u)`, `KEY idx_vp_token (tokenqr_vp)`, `KEY idx_vp_fecha (fechainicial_vp)`.
- **Campos clave:**
  - `origen_vp` (`'web'|'androidapp'|'iosapp'|'caseta'`): distingue si lo creó el residente o un guardia como delivery exprés (`4` horas).
  - `tipovisita_vp` (`'unica'` = 1 sola entrada, `'periodo'` = múltiples entradas/salidas por 24 h o 48 h).
  - `tipocruce_vp` (`'vehicular'|'peatonal'`), `observacionguardia_vp` (placas y notas).
  - `tokenqr_vp`, `qractivo_vp`, `fechaexpiracion_qr`.
  - `estado_vp` (`'pendiente'`, `'activo'`, `'usado'`, `'expirado'`, `'cancelado'`).
- **Máquina de estados y lógica (`RN-06`, `RN-08`, `RN-09`):**
  - Nace en `activo` (o `pendiente`) con `qractivo_vp = 'y'`.
  - Si el residente anfitrión (`id_u`) cae en mora (`id_eu = 3` o tiene cuotas vencidas), **tanto crear nuevos pases como validar pases existentes en caseta queda bloqueado** con motivo de mora.
  - En caseta (`GuardModel`):
    - Si `tipovisita_vp = 'unica'`, al confirmar la primera entrada pasa automáticamente a `estado_vp = 'usado'` y `qractivo_vp = 'n'`.
    - Si `tipovisita_vp = 'periodo'`, permanece `activo` mientras `NOW() <= fechaexpiracion_qr`.
    - Si venció `fechaexpiracion_qr`, el pase es rechazado (`expirado`) y no permite cruce.
  - Puede ser cancelado manualmente por el residente dueño o por el administrador (`estado_vp = 'cancelado'`, `qractivo_vp = 'n'`).

### 5.2 `apphistorialaccesos`
Bitácora forense inmutable de todos los intentos de acceso, entradas, salidas y aperturas de emergencia en caseta.

- **Llaves e índices:** `PRIMARY KEY (id_ha)`, `KEY idx_ha_servicio_fecha (id_se, fecha_ha)`, `KEY idx_ha_residente (id_ur)`, `KEY idx_ha_visita (id_vp)`.
- **Campos clave:**
  - `tipo_ha` (`'usuario'|'residente'|'visita'|'desconocido'`).
  - `id_ur`: ID del residente que cruza o del residente anfitrión de la visita (`0` en emergencias sin residente).
  - `id_vp`: ID de la visita programada (`0` cuando es pase propio de residente o emergencia).
  - `resultado_ha` (`'permitido'|'denegado'`), `movimiento_ha` (`'entrada'|'salida'`).
  - `motivo_ha`: razón del dictamen o texto obligatorio `[PROTOCOLO DE EMERGENCIA] ...`.
  - `id_uguardia_ha`: guardia o administrador que operó la caseta.
- **Lógica de negocio (`RN-08`, `RN-10`):**
  - Es una tabla de **solo inserción operativa** (`AccessLogModel` / `GuardModel`): registra tanto cruces autorizados como intentos rechazados por mora, QR expirado o cruce entre fraccionamientos.
  - Las aperturas manuales de emergencia exigen `motivo_ha` no vacío y firman el registro con `id_uguardia_ha`.

---

## 6. Dominio 4 — Comunicación, Adjuntos y Amenidades

### 6.1 `appcomunicados`
Avisos oficiales publicados por la administración hacia los residentes del fraccionamiento.

- **Llaves e índices:** `PRIMARY KEY (id_com)`, `KEY idx_comunicado_servicio (id_se, estado_com, fecha_com)`.
- **Campos clave:**
  - `id_ua`: administrador autor del comunicado.
  - `titulo_com`, `contenido_com`, `tipo_com` (`general`, `aviso`, `finanzas`, `seguridad`), `prioridad_com` (`baja`, `normal`, `alta`, `urgente`).
  - `estado_com` (`borrador`, `pendiente`, `activo`, `publicado`, `cancelado`, `archivado`, `expirado`).
  - `audiencia_com` (`todos`, `residentes`, `administradores`, `personal`), `activo_com`.
- **Lógica de negocio:**
  - Solo los comunicados con `activo_com = 'y'` y `estado_com IN ('activo', 'publicado')` se muestran en el Portal de Residentes (`ComunicadoModel::listByCommunity` con `includeAll = false`).
  - En `admin.html`, el administrador consulta todos (`includeAll = true`), incluyendo borradores, y puede crear, editar o dar de baja lógica (`activo_com = 'n'`).

### 6.2 `adjuntos`
Repositorio genérico de archivos adjuntos (imágenes o PDF) ligados por clave lógica a comunicados u otras entidades.

- **Llaves e índices:** `PRIMARY KEY (id_ad)`, `KEY idx_ad_comunicado (id_com)`.
- **Campos clave:** `id_com`, `id_u`, `documento_ad`, `pdf_ad`, `nombre_ad`, `archivo_ad`, `directorio_ad`, `activo_ad`.
- **Lógica de negocio:**
  - `ComunicadoModel` la vincula mediante `id_com` (y `activo_ad = 'y'`) para asociar archivos complementarios a comunicados cuando existan adjuntos cargados.

### 6.3 `apprecursos`
Catálogo de amenidades y espacios reservables de cada fraccionamiento (salones, albercas, palapas, mobiliario).

- **Llaves e índices:** `PRIMARY KEY (id_rec)`, `KEY idx_rec_servicio (id_se, activo_rec)`.
- **Campos clave:**
  - `nombre_rec`, `descripcion_rec`, `tipo_rec` (`Equipo`, `Inmueble`, `Mobiliario`, `Otro`).
  - `capacidad_rec`, `costo_rec` (`decimal(10,4)`).
  - `estado_rec` (`'disponible'|'mantenimiento'|'inactivo'`), `activo_rec`.
- **Lógica de negocio:**
  - Gestionada mediante CRUD completo en `AmenidadModel` / `AmenidadController` desde `admin.html` (**Configuración → Amenidades y Espacios**).
  - Los registros con `activo_rec = 'y'` se muestran en tiempo real en la pestaña **Avisos y Amenidades** del Portal de Residentes.

---

## 7. Dominio 5 — Finanzas y Cobranza Condominal

### 7.1 `appcuotas`
Cargos y cuotas condominales asignadas por lote/residente (`ordinaria`, `extraordinaria`, `amenidad`, `multa`).

- **Llaves e índices:** `PRIMARY KEY (id_cuo)`, `KEY idx_cuo_servicio (id_se)`, `KEY idx_cuo_usuario_estado (id_u, estado_cuo)`, `KEY idx_cuo_estado (estado_cuo)`, `KEY idx_cuo_vencimiento (fechavencimiento_cuo)`.
- **Campos clave:**
  - `concepto_cuo`, `tipo_cuo`, `monto_cuo`, `fechavencimiento_cuo`.
  - `estado_cuo` (`'pendiente'`, `'pagada'`, `'vencida'`, `'cancelada'`).
- **Lógica de negocio (`RN-07`):**
  - **Emisión individual o masiva:** `FinanceModel` permite generar una cuota a un residente específico o aplicarla masivamente a todos los residentes activos del `id_se` (evitando duplicar el mismo concepto activo para el mismo residente).
  - **Transición automática a mora:** al consultar cuotas, finanzas o estatus de acceso, toda cuota en `estado_cuo = 'pendiente'` cuya `fechavencimiento_cuo < CURDATE()` pasa automáticamente a `'vencida'`, sincronizando al residente a `usuarios.id_eu = 3` (Suspendido).
  - **Inmutabilidad de cuotas pagadas:** las cuotas con `estado_cuo = 'pagada'` **no pueden editarse ni cancelarse** (`HTTP 409 Conflict`).
  - **Reactivación por cancelación:** si se cancela (`estado_cuo = 'cancelada'`) una cuota vencida y el residente queda con `0` cuotas vencidas restantes, su estatus en `usuarios.id_eu` se reactiva automáticamente a `1`.

### 7.2 `apppagos`
Registro histórico de cobros aplicados a cuotas y emisión de recibos digitales.

- **Llaves e índices:** `PRIMARY KEY (id_pag)`, `UNIQUE KEY uk_pago_folio (folio_pag)`, `KEY idx_pag_cuo (id_cuo)`, `KEY idx_pag_usuario (id_u)`, `KEY idx_pag_admin (id_ua)`, `KEY idx_pag_fecha (fechapago_pag)`.
- **Campos clave:**
  - `id_cuo`, `id_u`, `id_ua` (administrador que registró el pago).
  - `folio_pag`: folio único generado automáticamente con formato `REC-YYYY-XXXXX`.
  - `metodo_pag` (`transferencia`, `efectivo`, `tarjeta`, `deposito`), `referencia_pag`, `fechapago_pag`, `estado_pag` (`verificado`, `en_revision`, `rechazado`).
- **Lógica de negocio (`RN-07`):**
  - Al registrar un pago verificado sobre una cuota (`FinanceModel::registerPayment`), la cuota vinculada en `appcuotas` cambia a `estado_cuo = 'pagada'`.
  - Acto seguido, el sistema recalcula si el residente aún tiene cuotas en `vencida`; si queda en cero adeudos vencidos, actualiza `usuarios.id_eu = 1` y reactiva inmediatamente su QR propio y sus pases de visita.
  - Los residentes pueden consultar y generar la vista imprimible de su recibo usando `folio_pag`.

---

## 8. Dominio 6 — Comercial B2B

### 8.1 `appleads`
Almacena las solicitudes comerciales enviadas desde el formulario público *"Solicitar Cotización Formal"* de `index.html`.

- **Llaves e índices:** `PRIMARY KEY (id_lead)`, `UNIQUE KEY uk_lead_folio (folio_lead)`, `KEY idx_lead_estado (estado_lead)`.
- **Campos clave:**
  - `folio_lead`: folio único generado automáticamente (`HLX-YYYY-XXXXX`).
  - `nombre_lead`, `telefono_lead`, `email_lead`, `sector_lead`, `ciudad_lead`, `unidades_lead`, `comentarios_lead`.
  - `estado_lead` (`'nuevo'`, `'contactado'`, `'cotizado'`, `'cerrado'`), `notas_internas_lead`, `activo_lead`.
- **Lógica de negocio:**
  - **Inserción pública:** `LeadController` / `LeadModel` acepta envíos sin sesión (`POST action=leads`) desde la landing page y devuelve el folio `HLX-YYYY-XXXXX`.
  - **Gestión privada:** únicamente `ADMINISTRADOR_GENERAL` (`id_ro = 6`) puede listar los leads, actualizar su etapa en el embudo (`nuevo → contactado → cotizado → cerrado`) y registrar `notas_internas_lead` desde `admin.html`.

---

## 9. Matriz de Tablas ↔ Modelos PHP ↔ Controladores

| Tabla | Dominio | Modelos PHP que la operan | Controladores principales |
|---|---|---|---|
| `roles` | Catálogo | `UserModel` *(implícito por `id_ro`)* | `AuthController`, `UserController` |
| `servicios` | Multi-tenant | `CommunityModel`, `GuardModel`, `LicenseModel`, `PlanModel`, `UserModel` | `CommunityController`, `AuthController` |
| `appcomunidades` | Multi-tenant / SPEI | `CommunityModel`, `LicenseModel` | `CommunityController`, `LicenseController` |
| `appplanes` | SaaS Planes | `PlanModel`, `LicenseModel`, `UserModel` | `PlanController`, `LicenseController` |
| `applicencias` | SaaS Licencias | `LicenseModel`, `PlanModel`, `CommunityModel`, `UserModel` | `LicenseController`, `CommunityController` |
| `usuarios` | Identidad | `UserModel`, `ResidentModel`, `GuardModel`, `FinanceModel`, `CommunityModel`, `LicenseModel`, `PlanModel`, `EnrollmentCodeModel`, `VisitModel`, `AccessLogModel` | `AuthController`, `UserController`, `ResidentController`, `GuardController` |
| `serviciosusuarios` | Relación Tenant | `UserModel`, `CommunityModel`, `ResidentModel`, `GuardModel`, `FinanceModel`, `LicenseModel`, `PlanModel`, `EnrollmentCodeModel` | `UserController`, `CommunityController`, `EnrollmentController` |
| `appinvitaciones` | Enrolamiento | `EnrollmentCodeModel` | `EnrollmentController`, `AuthController` |
| `appvisitasprogramadas` | Caseta / Visitas | `VisitModel`, `GuardModel`, `AccessLogModel` | `VisitController`, `GuardController` |
| `apphistorialaccesos` | Bitácora Forense | `AccessLogModel`, `GuardModel` | `AccessLogController`, `GuardController` |
| `appcomunicados` | Comunicación | `ComunicadoModel` | `ComunicadoController` |
| `adjuntos` | Archivos | `ComunicadoModel` | `ComunicadoController` |
| `apprecursos` | Amenidades | `AmenidadModel` | `AmenidadController` |
| `appcuotas` | Finanzas | `FinanceModel`, `ResidentModel`, `GuardModel`, `UserModel` | `FinanceController`, `ResidentController`, `GuardController` |
| `apppagos` | Cobranza / Recibos | `FinanceModel`, `ResidentModel`, `UserModel` | `FinanceController`, `ResidentController` |
| `appleads` | Comercial B2B | `LeadModel` | `LeadController` |
