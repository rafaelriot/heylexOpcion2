# HEYLEX — Reglas de Negocio Oficiales

> **Documento Maestro Autorizado** · Última actualización: 2026-11-27  
> Toda nueva funcionalidad, endpoint, cambio de interfaz o script de base de datos **debe cumplir estrictamente** estas 13 reglas (`RN-01` a `RN-13`).

---

## RN-01 · Jerarquía de Roles y Cardinalidad

La plataforma opera con **4 roles activos** (tabla `roles`):

| ID (`id_ro`) | Rol | Cardinalidad | Alcance | Inmueble / Licencia Propia | Consume Cupo del Plan |
|---:|---|---|---|---|---|
| **6** | `ADMINISTRADOR_GENERAL` | **1 a N** (uno o varios globales) | **Todos** los fraccionamientos (`global`) | `community: null`, `communityLicense: null` (sin filas en `serviciosusuarios`) | **No** |
| **4** | `ADMINISTRADOR` | **Máximo 1 activo por fraccionamiento** (estricto `1:1`) | Exclusivo de **1** fraccionamiento (`serviciosusuarios`) | Vinculado al fraccionamiento asignado y su licencia SaaS | **No** |
| **3** | `GUARDIA` | **0 a N** por fraccionamiento | Exclusivo de **1** fraccionamiento (`caseta.html`) | Vinculado al fraccionamiento asignado | **No** |
| **5** | `RESIDENTE` | **0 a `max_activaciones_plan`** por fraccionamiento | Exclusivo de **1** fraccionamiento (`index.html` / Portal) | Vinculado a su unidad/lote y cobranza condominal | **Sí (único rol que consume cupo)** |

### Reglas estrictas de continuidad y unicidad de Administradores
1. **Múltiples Administradores Generales (`1..N`)**:
   - Puede haber uno o varios `ADMINISTRADOR_GENERAL` para llevar el control corporativo de todos los fraccionamientos.
   - Solo un `ADMINISTRADOR_GENERAL` puede ver, crear, editar o dar de baja a otros `ADMINISTRADOR_GENERAL`.
   - **Protección contra orfandad**: El sistema **nunca permite eliminar ni degradar al último `ADMINISTRADOR_GENERAL` activo** (`HTTP 400`).
   - Los `ADMINISTRADOR_GENERAL` no se registran en `serviciosusuarios` y no están atados a ningún inmueble.
2. **Un Administrador Local por cada Fraccionamiento (`1:1`)**:
   - Cada fraccionamiento tiene su propio `ADMINISTRADOR` local (`id_ro = 4`) asignado **exclusivamente** a ese fraccionamiento (1 fila en `serviciosusuarios`).
   - No se permite registrar ni canjear (`ADM-`) un segundo `ADMINISTRADOR` activo en un fraccionamiento que ya cuenta con uno (`HTTP 409`). Para relevar al administrador, primero se edita su cuenta o se da de baja al actual.
   - El `ADMINISTRADOR` local queda estrictamente aislado a su fraccionamiento (`BaseController::canAccessCommunity()` devuelve `403` ante cualquier intento de leer o escribir en otro `id_se`).

---

## RN-02 · Matriz de Permisos por Módulo y Endpoint (`Router.php`)

| Capacidad / Endpoint | Público (Sin JWT) | `ADMINISTRADOR_GENERAL` | `ADMINISTRADOR` (Local) | `GUARDIA` | `RESIDENTE` |
|---|---|---|---|---|---|
| **Salud y diagnóstico** (`status`) | Sí | Sí | Sí | Sí | Sí |
| **Login** (`login`) | Sí | Sí | Sí | Sí | Sí |
| **Catálogo público de fracc.** (`public_communities`) | Sí | Sí | Sí | Sí | Sí |
| **Canjear invitación** (`redeem_code`) | Sí | Sí | Sí | Sí | Sí |
| **Validar enlace QR público** (`verify_qr_link`) | Sí (sin datos sensibles) | Sí | Sí | Sí | Sí |
| **Info del fraccionamiento y SPEI** (`community_info`, `community_bank_info`) | `401` | Todos | Solo su fracc. | Solo su fracc. | Solo su fracc. |
| **Catálogo de Planes** (`plans`) | `401` | CRUD completo | `403` | `403` | `403` |
| **Licencias SaaS** (`licenses`) | `401` | CRUD completo + pago | `403` | `403` | `403` |
| **Activar Licencia con Clave** (`activate_license`) | `401` | Sí (cualquier fracc.) | Sí (solo su fracc.) | `403` | `403` |
| **Fraccionamientos** (`communities`) | `401` | CRUD completo (todos) | Lectura + edición operativa/SPEI del propio (`PUT` sin cambiar nombre/tipo/licencia) | `403` | `403` |
| **Mi Perfil y Contraseña** (`my_profile`, `change_password`) | `401` | Propio | Propio | Propio | Propio |
| **Cotizaciones B2B** (`leads`) | `POST` (registro) | `GET`/`PUT` seguimiento | `403` | `403` | `403` |
| **Usuarios — `ADMINISTRADOR_GENERAL`** (`users`) | `401` | Sí (`1..N`) | Ocultos / `403` | `403` | `403` |
| **Usuarios — `ADMINISTRADOR` local** (`users`) | `401` | Sí (máx. 1 por fracc.) | `403` | `403` | `403` |
| **Usuarios — `GUARDIA` y `RESIDENTE`** (`users`) | `401` | Sí (cualquier fracc.) | Sí (solo su fracc., lic. activa) | `403` | `403` |
| **Padrón y estatus manual** (`residents`, `update_resident_status`) | `401` | Todos | Solo su fracc. | `403` | `403` |
| **Códigos `ADM-`** (`enrollment_codes`) | `401` | Sí (1 uso, sin Admin previo) | `403` | `403` | `403` |
| **Códigos `INV-`** (`enrollment_codes`) | `401` | Sí (topado a cupo libre) | Sí (su fracc., lic. activa, topado) | `403` | `403` |
| **Finanzas** (`cuotas`, `pagos`, `register_payment`, `finance_metrics`) | `401` | Todos los fracc. | Solo su fracc. | `403` | Solo propias (lectura en `cuotas`/`pagos`) |
| **Caseta** (`verify_pass`, `record_access`, `register_delivery`, `guard_visits`, `all_visits`, `access_logs`) | `401` | Todos los fracc. | Solo su fracc. (lic. activa) | Solo su fracc. (botón `Panel Admin` bloqueado) | `403` |
| **Pase QR Propio** (`generate_resident_pass`) | `401` | Sí | Sí | Sí | Sí (solo si está al corriente y con lic. activa) |
| **Invitaciones QR Visitas/Paquetería** (`invitations` GET/POST/DELETE) | `401` | Todos | Solo su fracc. | Solo lectura | Propias (crear/cancelar solo si está al corriente) |
| **Comunicados y Amenidades** (`comunicados`, `amenidades`) | `401` | CRUD (todos) | CRUD (solo su fracc.) | Solo lectura (su fracc.) | Solo lectura (su fracc.) |

---

## RN-03 · Catálogo Maestro de Planes SaaS (`appplanes`)

1. Todo plan comercial vive en `appplanes` y define:
   - `codigo_plan` (único, normalizado a mayúsculas alfanuméricas/guion bajo, máx. 40 caracteres), `nombre_plan`, `descripcion_plan`.
   - `max_activaciones_plan`: **límite fijo de residentes activos** (`id_ro = 5`, mínimo `1`) por licencia emitida bajo ese plan.
   - `duracion_meses_plan`: vigencia base sugerida en meses (`1` a `60`).
   - `precio_plan`: precio de referencia (`≥ 0.00`).
2. **Planes semilla estándar**:
   - `PILOTO` — *Plan Piloto / Evaluación*: **15** residentes · 1 mes.
   - `BASICO` — *Plan Residencial Básico*: **50** residentes · 12 meses.
   - `PRO` — *Plan Residencial Pro*: **200** residentes · 12 meses.
   - `ENTERPRISE` — *Plan Enterprise / Macro*: **500** residentes · 12 meses.
3. **Propagación y protección de integridad**:
   - El límite de activaciones de una licencia es **fijo según el Plan** (sin override manual por licencia).
   - Al actualizar el nombre o tope de un Plan, los cambios se propagan a todas sus licencias activas; no se permite reducir `max_activaciones_plan` por debajo de los residentes activos de ninguna licencia vinculada (`HTTP 400`).
   - No se puede eliminar un Plan mientras tenga licencias activas vinculadas (`HTTP 400`).

---

## RN-04 · Códigos de Licencia (`applicencias`) y Exclusividad `1:1`

1. **Vínculo obligatorio a Plan**: Toda licencia (`POST/PUT /licenses`) exige un `planId` válido en `appplanes` y hereda automáticamente `tipo_lic` y `maximasactivaciones_lic`. La clave `clave_lic` es única (`HTTP 409` si se duplica).
2. **Ciclo de vida de pago**:
   - Toda licencia nueva nace con estado **`inactivo`** (*Pendiente de Pago*).
   - Solo un `ADMINISTRADOR_GENERAL` puede cambiarla a **`activo`** una vez confirmado el pago.
   - Si `fechavencimiento_lic < fecha actual`, el estado efectivo pasa a **`expirado`** automáticamente.
3. **Exclusividad estricta (`1 Código de Licencia = 1 Fraccionamiento`)**:
   - Una clave de licencia solo puede estar asignada a **un único fraccionamiento activo** a la vez.
   - Intentar asignar o activar la misma clave en un segundo fraccionamiento devuelve **`HTTP 409 Conflict`**.
   - Al cambiar o desvincular la licencia de un fraccionamiento (o dar de baja el fraccionamiento), la licencia anterior se libera (`id_se = 0`).
4. **Integridad al cambiar o eliminar**:
   - No se puede activar ni asignar una licencia cuyo Plan tenga un límite menor al número de residentes activos que ya existen en ese fraccionamiento (`HTTP 400`).
   - No se puede eliminar una licencia mientras esté asignada a un fraccionamiento activo (`HTTP 400`).

---

## RN-05 · Activación de Licencia y Conteo de Activaciones

1. **Bloqueo preventivo del Dashboard y Caseta (`ADMINISTRADOR` local)**:
   - Si el fraccionamiento del `ADMINISTRADOR` local no tiene licencia asignada, está `inactivo` o está `expirado`, el panel (`admin.html`) inicia **bloqueado** (herramientas, navegación a Caseta y acciones inhabilitadas) mostrando únicamente el banner para ingresar la clave de licencia pagada (`POST /activate_license`) y el botón de Cerrar Sesión.
   - Igualmente, un `ADMINISTRADOR` local con licencia inactiva no puede operar `caseta.html`, y los pases de residentes de un fraccionamiento sin licencia activa se deniegan en Caseta.
2. **Conteo exclusivo de Residentes (`id_ro = 5`)**:
   - Únicamente los usuarios con `activo_u = 'y' AND id_ro = 5` consumen 1 activación del cupo fijo de la licencia.
   - Guardias (`id_ro = 3`), Administradores locales (`id_ro = 4`) y Administradores Generales (`id_ro = 6`) **no consumen cupo**.
   - Alta de `GUARDIA`: requiere licencia activa y vigente, pero procede aunque el cupo de residentes esté al 100 %.
   - Alta de `ADMINISTRADOR` local: permitida incluso antes de activar la licencia (para que pueda iniciar sesión y activar su clave).
   - Alta/traslado de `RESIDENTE`: exige licencia activa/vigente y cupo disponible (`used < max`) validado dentro de transacción con bloqueo `FOR UPDATE`.
   - Dar de baja lógica a un `RESIDENTE` (`DELETE /users`) libera automáticamente **1 cupo** y sincroniza `applicencias.activacionesactuales_lic`.

---

## RN-06 · Códigos de Invitación (`appinvitaciones`: `INV-` y `ADM-`)

1. **Códigos `INV-` (Auto-registro de Residentes)**:
   - Emitidos por `ADMINISTRADOR_GENERAL` (cualquier fraccionamiento) o `ADMINISTRADOR` local (solo su fraccionamiento con licencia activa/vigente).
   - Rangos operativos: `usosmaximos_inv` entre `1` y `500` (nunca mayor que los cupos libres del Plan `availableActivations`; si excede o hay `0` libres → `HTTP 400`); vigencia en días entre `1` y `365`.
   - Al canjearse (`POST /redeem_code`), valida bajo bloqueo `FOR UPDATE` que el código esté activo y vigente (si expiró lo marca `'expirado'`; si agotó usos lo marca `'inactivo'`), verifica que el fraccionamiento seleccionado coincida con el código, descuenta 1 uso y consume 1 cupo de residente en la licencia.
2. **Códigos `ADM-` (Auto-registro de Administrador de Fraccionamiento)**:
   - Exclusivos del `ADMINISTRADOR_GENERAL` (`403` para Admin Local).
   - Siempre de **`1` uso máximo** (`usosmaximos_inv = 1`) y bloqueados (`HTTP 409`) si el fraccionamiento ya tiene un `ADMINISTRADOR` activo.
   - Funcionan incluso si la licencia del fraccionamiento aún está pendiente (`inactivo`), y devuelven `communityLicense` en la respuesta para que el nuevo Admin vea el banner de activación al ser redirigido a `admin.html`.

---

## RN-07 · Cobranza Condominal, Mora Automática y Datos SPEI

1. **Terminología diferenciada**:
   - *Licencia SaaS*: suscripción del fraccionamiento a la plataforma HEYLEX.
   - *Estatus de Acceso del Residente*: derecho operativo individual (`ACTIVO / AL CORRIENTE` vs `SUSPENDIDO POR MORA`).
2. **Catálogo de Cuotas (`appcuotas`) y Pagos (`apppagos`)**:
   - Tipos de cuota permitidos: `ordinaria`, `extraordinaria`, `amenidad`, `multa`.
   - Estados de cuota: `pendiente`, `pagada`, `vencida`, `cancelada`.
   - Métodos de pago permitidos: `transferencia`, `efectivo`, `tarjeta`, `deposito`.
   - Cada pago registrado por un administrador (`POST /register_payment`) asigna automáticamente el `id_ua` del administrador autenticado, genera un folio único `REC-YYYY-XXXXX` y rechaza con **`HTTP 409`** cualquier intento de cobrar una cuota ya marcada como `pagada`.
3. **Transición automática a Mora (`pendiente` → `vencida`)**:
   - Toda cuota con `estado_cuo = 'pendiente'` cuya fecha `fechavencimiento_cuo < CURDATE()` pasa automáticamente a **`vencida`** al consultar finanzas, padrón, membresía o caseta (`FinanceModel::syncOverdueCuotas()`).
   - Cuando una cuota pasa automáticamente a `vencida`, el residente titular (`id_ro = 5`) queda automáticamente suspendido (`id_eu = 3`, `qractivo_u = 'n'`).
4. **Efecto de la Mora, Cascada a Visitantes y Reactivación**:
   - Un residente con cuotas vencidas, `id_eu = 3` o `qractivo_u = 'n'` queda bloqueado (`HTTP 403`) para generar su QR propio y para crear nuevas invitaciones QR.
   - **Cascada a visitantes**: si el residente anfitrión cae en mora, **los pases QR de sus visitantes ya emitidos también son denegados en Caseta** (`GuardModel::evaluateVisitorAccess()`).
   - El administrador puede también suspender o reactivar manualmente a un residente desde el Padrón (`POST/PATCH /update_resident_status`).
   - **Reactivación automática**: al liquidar cuotas mediante `POST /register_payment`, si el residente queda con `0` cuotas vencidas, su acceso (`id_eu = 1`, `qractivo_u = 'y'`) se reactiva automáticamente.
5. **Datos Bancarios SPEI Dinámicos y Métricas**:
   - Cada fraccionamiento expone sus datos bancarios SPEI propios (`action=community_bank_info`: banco, beneficiario, CLABE y WhatsApp) en el Portal del Residente.
   - Las métricas financieras (`finance_metrics`) reportan recaudación del mes corriente, cartera vencida, saldo pendiente y tasa de cobranza (`totalMes / (totalMes + carteraVencida + totalPendiente) × 100`).

---

## RN-08 · Control de Acceso en Caseta, Visitas, Paquetería y Bitácora Forense

1. **Aislamiento de Caseta (`caseta.html`)**:
   - El rol `GUARDIA` es redirigido automáticamente a `caseta.html` si intenta acceder a `admin.html` o iniciar sesión en el portal de residentes; su botón `Panel Admin` permanece inhabilitado.
   - El guardia solo puede consultar visitas, verificar pases, registrar paquetería y asentar cruces de **su fraccionamiento asignado** (`id_se`).
   - `GuardModel::verifyPass()` exige que tanto residentes (`serviciosusuarios.id_se`) como visitas (`appvisitasprogramadas.id_se`) pertenezcan al fraccionamiento de la caseta que escanea (cuando se opera en un `id_se` específico).
2. **Formatos y Vigencia de los 3 Tipos de Pase**:
   - **QR Dinámico de Residente (`HLX-RES|{id_u}|{tokenqr_u}|{expiresAt}`)**: vigencia de **180 segundos (3 minutos)** con auto-renovación en el Portal; Caseta valida la expiración del timestamp con margen de tolerancia de reloj de ±15 segundos y licencia SaaS activa del fraccionamiento.
   - **Pase QR de Visitante / Paquetería generado por Residente (`HLX-VISIT-XXXXXXXX`)**: modalidad `vehicular` o `peatonal`; vigencia **`unica`** (un solo uso: se marca `'usado'` automáticamente al registrar la primera entrada permitida) o **`periodo`** (24 horas / Fin de semana 48 horas / rango de fechas: permanece reutilizable dentro de su ventana `[valid_from, valid_to]` y **no** se quema al primer ingreso). El residente puede cancelarlo en cualquier momento (`DELETE /invitations` → `estado_vp = 'cancelado'`), descargar la tarjeta visual PNG (`640×940`) y compartirla por Web Share / WhatsApp.
   - **Registro Exprés de Paquetería / Proveedor en Caseta (`POST /register_delivery`)**: exige placas del vehículo y unidad/lote destino (búsqueda de residente restringida al mismo `id_se`), genera token `HLX-DELIV-XXXXXX` con origen `'caseta'` y vigencia de 4 horas, y asienta de inmediato el ingreso en bitácora.
3. **Protocolo de Apertura Manual de Emergencia**:
   - Disponible para ambulancia, bomberos, policía o falla mecánica; **exige obligatoriamente un motivo justificado** y queda registrado en `apphistorialaccesos` con prefijo `[PROTOCOLO DE EMERGENCIA]` firmado con el `id_uguardia_ha` del oficial en turno.
4. **Bitácora Forense (`apphistorialaccesos`)**:
   - Inmutable desde la interfaz; cada cruce registra tipo (`residente`/`visita`), movimiento (`entrada`/`salida`), resultado (`permitido`/`denegado`), motivo, fecha/hora y `id_uguardia_ha`. Las consultas (`action=access_logs`) están acotadas a `1..500` registros por fraccionamiento.
5. **Validación por Enlace Público (`verify_qr_link`)**:
   - Escanear un QR con la cámara nativa abre `caseta.html?qr=...`. Sin sesión de guardia, devuelve únicamente validez (`valid`), tipo, titular (`holderName`), vigencia (`validUntil`) y motivo, **sin exponer nunca teléfonos, domicilios completos ni montos de adeudo**. Con sesión de guardia/admin, ejecuta la verificación completa de caseta.

---

## RN-09 · Seguridad, Baja Lógica, Producción, PWA y Semillas SQL

1. **Autenticación, Contraseñas y Secretos**:
   - Contraseñas en **Bcrypt** (coste 12; migración transparente desde MD5 legacy en primer login).
   - Tokens **JWT** firmados exclusivamente con **HS256** (rechaza `alg: none` o algoritmos distintos), vigencia por defecto de **30 días** (`2592000s`, configurable vía `HEYLEX_JWT_TTL`) y secreto obligatorio `HEYLEX_JWT_SECRET` de al menos 32 caracteres.
   - Prioridad de configuración fuera de Git (`backend/config/env.php`): `backend/config/env.local.php` → `../heylex.env.php` (sobrevive a Git Deploy en Hostinger) → variables de entorno del sistema.
   - Las migraciones (`backend/migrate.php`) solo pueden ejecutarse por **CLI** (`HTTP 403` si se invocan por navegador).
2. **Baja Lógica Universal (Soft Delete)**:
   - Ninguna entidad operativa (usuarios, fraccionamientos, planes, licencias, códigos de invitación, amenidades) se elimina físicamente desde la API; se desactivan con `activo_* = 'n'` para preservar la integridad forense de pagos y bitácora.
3. **Higiene en Producción y PWA**:
   - Cajas de cuentas demo, valores prellenados y botones de "Pruebas Rápidas" en Caseta se ocultan automáticamente en producción (visibles solo en `localhost`, `127.0.0.1` o con `?demo=1`).
   - Service Worker (`sw.js`) con estrategia *Network First* para recursos estáticos; **prohibido cachear** respuestas de `/backend/api.php` o peticiones `POST`.
4. **Integridad Obligatoria de los 3 Scripts SQL Oficiales**:
   - [database/heylex_xampp_install.sql](file:///c:/xampp/htdocs/heylexOpcion2/database/heylex_xampp_install.sql), [database/heylex_hostinger_install.sql](file:///c:/xampp/htdocs/heylexOpcion2/database/heylex_hostinger_install.sql) y [backend/sync_master_data.sql](file:///c:/xampp/htdocs/heylexOpcion2/backend/sync_master_data.sql) **deben incluir siempre**:
     - Al menos **1 `ADMINISTRADOR_GENERAL`** (`id_ro = 6`, `admingeneral@heylex.mx`) con **0 filas** en `serviciosusuarios`.
     - **Exactamente 1 `ADMINISTRADOR` local (`id_ro = 4`) por cada fraccionamiento semilla** (`admin@heylex.mx` → Cumbres `id_se = 2`; `admin.altavista@heylex.mx` → Altavista `id_se = 1`), cada uno con **1 sola fila** en `serviciosusuarios`.
     - El catálogo `appplanes` (4 planes semilla), `applicencias.id_plan` y licencias vinculadas con `activacionesactuales_lic` sincronizado.
     - La cuota `'pendiente'` del residente demo activo (`residente@heylex.mx`, `1665`) con vencimiento futuro relativo (`DATE_ADD(CURDATE(), INTERVAL 15 DAY)`) para no vencerlo automáticamente al instalar.

---

## RN-10 · Seguridad de Esquema en Transacciones MySQL

- **Prohibido ejecutar sentencias DDL** (`CREATE TABLE`, `ALTER TABLE`, `DROP TABLE`) dentro de `$pdo->inTransaction()`, porque MySQL/MariaDB ejecutan un *implicit commit* que rompe el bloque transaccional y lanza `PDOException: There is no active transaction`.
- Toda rutina `ensureSchema()` debe verificar `if ($pdo->inTransaction()) return;` e invocarse **antes** de `beginTransaction()`.

---

## RN-11 · Fraccionamientos y Multitenancy (`servicios` + `appcomunidades`)

1. **Catálogo y Unicidad**:
   - Solo un `ADMINISTRADOR_GENERAL` puede crear, editar o dar de baja fraccionamientos (`POST/PUT/DELETE /communities`).
   - Tipos permitidos: `fraccionamiento`, `condominio`, `estacionamiento`, `fabrica`, `residencial`, `edificio`.
   - El nombre del fraccionamiento (`nombre_se`) es único (`HTTP 409` en duplicados).
2. **Continuidad Operativa**:
   - Siempre debe permanecer al menos **1 fraccionamiento activo** en la plataforma (`CommunityModel::deleteCommunity()` rechaza eliminar el último con `HTTP 400`).
3. **Resolución de Identificadores**:
   - Los alias legacy de interfaz se mapean consistentemente en backend y frontend: `com_001 ↔ 2` (*Residencial Cumbres Del Ángel*), `com_002 ↔ 1` (*Torre Altavista Condominios*) y cualquier fraccionamiento adicional usa su `id_se` numérico.

---

## RN-12 · Comunicados y Amenidades (`appcomunicados`, `adjuntos`, `apprecursos`)

1. **Aislamiento Multitenant**:
   - Tanto comunicados (`action=comunicados`) como amenidades (`action=amenidades`) se filtran estrictamente por el `id_se` resuelto desde el JWT/permisos del usuario autenticado.
2. **Reglas de Publicación y Disponibilidad**:
   - Solo se exponen comunicados con `estado_com = 'activo'`, ordenados del más reciente al más antiguo e incluyendo su archivo adjunto (`adjuntos`) si existe. Soportan tipos (`general`, `aviso`, `finanzas`, `seguridad`), prioridades (`baja`, `normal`, `alta`, `urgente`) y audiencias (`todos`, `residentes`, `administradores`, `personal`).
   - Solo se exponen amenidades con `activo_rec = 'y'`, ordenadas alfabéticamente, con estado operativo (`disponible`, `mantenimiento`), capacidad y costo de reserva.

---

## RN-13 · Estándares Obligatorios de Interfaz (UI/UX)

- **Diálogos y Modales**: Prohibido `alert/confirm/prompt` nativos; usar `HeylexUI` con formularios alineados (`maxWidth: 'max-w-2xl'`, `items-end`, `h-10`, etiquetas de una línea) → ver [.gemini/rules/ui-modals.md](file:///c:/xampp/htdocs/heylexOpcion2/.gemini/rules/ui-modals.md).
- **Insignia de Usuario en Header**: Nombre y rol abreviado del usuario autenticado visibles en la esquina superior izquierda del `<header>` en todos los módulos → ver [.gemini/rules/ui-header-user-badge.md](file:///c:/xampp/htdocs/heylexOpcion2/.gemini/rules/ui-header-user-badge.md).
- **Mobile-First y Rendimiento**: Diseño `320px–480px` primero, cero desbordamiento horizontal, tablas `.mobile-card-table`, áreas táctiles `≥44px` y Tailwind CSS compilado estáticamente (`dist/landing.min.css`, `dist/app.min.css`) sin CDN en runtime → ver [.gemini/rules/responsive-mobile-first.md](file:///c:/xampp/htdocs/heylexOpcion2/.gemini/rules/responsive-mobile-first.md).
