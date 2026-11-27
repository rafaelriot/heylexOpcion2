# HEYLEX — Reglas de Negocio Oficiales

> **Documento Maestro Autorizado** · Última actualización: 2026-11-27  
> Toda nueva funcionalidad, endpoint, cambio de interfaz o script de base de datos **debe cumplir estrictamente** estas reglas.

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

## RN-02 · Matriz de Permisos por Módulo y Endpoint

| Capacidad / Endpoint | `ADMINISTRADOR_GENERAL` | `ADMINISTRADOR` (Local) | `GUARDIA` | `RESIDENTE` |
|---|---|---|---|---|
| **Catálogo de Planes** (`action=plans`) | CRUD completo | `403` Bloqueado | `403` Bloqueado | `403` Bloqueado |
| **Licencias SaaS** (`action=licenses`) | CRUD completo + marcar pago | `403` Bloqueado | `403` Bloqueado | `403` Bloqueado |
| **Activar Licencia con Clave** (`action=activate_license`) | Sí (cualquier fracc.) | Sí (solo su fracc.) | `403` Bloqueado | `403` Bloqueado |
| **Fraccionamientos** (`action=communities`) | CRUD completo (todos) | Solo lectura del propio (1) | `403` Bloqueado | `403` Bloqueado |
| **Usuarios — Ver/Gestionar `ADMINISTRADOR_GENERAL`** | Sí (`1..N`) | Ocultos / `403` | `403` Bloqueado | `403` Bloqueado |
| **Usuarios — Ver/Gestionar `ADMINISTRADOR` local** | Sí (máx. 1 por fracc.) | `403` (ni alta ni baja) | `403` Bloqueado | `403` Bloqueado |
| **Usuarios — Gestionar `GUARDIA` y `RESIDENTE`** | Sí (cualquier fracc.) | Sí (solo su fracc., con licencia activa) | `403` Bloqueado | `403` Bloqueado |
| **Códigos `ADM-` (Invitar Admin)** | Sí (1 uso, si el fracc. no tiene Admin) | `403` Bloqueado | `403` Bloqueado | `403` Bloqueado |
| **Códigos `INV-` (Invitar Residentes)** | Sí (topado a cupo libre) | Sí (solo su fracc., licencia activa y topado a cupo libre) | `403` Bloqueado | `403` Bloqueado |
| **Finanzas (Cuotas y Pagos)** | Todos los fracc. | Solo su fracc. | `403` Bloqueado | Solo propias (lectura) |
| **Caseta (`caseta.html` / `verify_pass`, `record_access`)** | Sí (cualquier fracc.) | Sí (solo su fracc., con licencia activa) | Sí (solo su fracc., botón `Panel Admin` bloqueado) | `403` Bloqueado |
| **Portal Residente (`generate_resident_pass`, `invitations`)** | Acceso corporativo | Acceso panel | Redirigido a `caseta.html` | QR propio + QR para invitados y paquetería (si está al corriente) |

---

## RN-03 · Catálogo Maestro de Planes SaaS (`appplanes`)

1. Todo plan comercial vive en `appplanes` y define:
   - `codigo_plan` (único), `nombre_plan`, `descripcion_plan`
   - `max_activaciones_plan`: **límite fijo de residentes activos** (`id_ro = 5`) por licencia emitida bajo ese plan.
   - `duracion_meses_plan`: vigencia base sugerida en meses.
   - `precio_plan`: precio de referencia.
2. **Planes semilla estándar**:
   - `PILOTO` — *Plan Piloto / Evaluación*: **15** residentes · 1 mes.
   - `BASICO` — *Plan Residencial Básico*: **50** residentes · 12 meses.
   - `PRO` — *Plan Residencial Pro*: **200** residentes · 12 meses.
   - `ENTERPRISE` — *Plan Enterprise / Macro*: **500** residentes · 12 meses.
3. **Propagación y protección de integridad**:
   - El límite de activaciones de una licencia es **fijo según el Plan** (no existe override manual por licencia).
   - Al actualizar el nombre o tope de un Plan, los cambios se propagan a sus licencias activas; no se permite reducir `max_activaciones_plan` por debajo de la cantidad de residentes activos de ninguna licencia vinculada (`HTTP 400`).
   - No se puede eliminar un Plan mientras tenga licencias activas vinculadas (`HTTP 400`).

---

## RN-04 · Códigos de Licencia (`applicencias`) y Exclusividad `1:1`

1. **Vínculo obligatorio a Plan**: Toda licencia (`POST/PUT /licenses`) exige un `planId` válido en `appplanes` y hereda automáticamente `tipo_lic` y `maximasactivaciones_lic`.
2. **Ciclo de vida de pago**:
   - Toda licencia nueva nace con estado **`inactivo`** (*Pendiente de Pago*).
   - Solo un `ADMINISTRADOR_GENERAL` puede cambiarla a **`activo`** una vez confirmado el pago.
   - Si `fechavencimiento_lic < fecha actual`, el estado efectivo pasa a **`expirado`** automáticamente.
3. **Exclusividad estricta (`1 Código de Licencia = 1 Fraccionamiento`)**:
   - Una clave de licencia solo puede estar asignada a **un único fraccionamiento activo** a la vez.
   - Intentar asignar o activar la misma clave en un segundo fraccionamiento devuelve **`HTTP 409 Conflict`**.
   - Al cambiar o desvincular la licencia de un fraccionamiento (o dar de baja el fraccionamiento), la licencia anterior se libera (`id_se = 0`).
4. **Cobertura mínima al activar**:
   - No se puede activar ni asignar una licencia cuyo Plan tenga un límite menor al número de residentes activos que ya existen en ese fraccionamiento (`HTTP 400`).

---

## RN-05 · Activación de Licencia y Conteo de Activaciones

1. **Bloqueo preventivo del Dashboard (`ADMINISTRADOR` local)**:
   - Si el fraccionamiento del `ADMINISTRADOR` local no tiene licencia asignada, está `inactivo` o está `expirado`, el panel (`admin.html`) inicia **bloqueado** (herramientas, navegación a Caseta y acciones inhabilitadas) mostrando únicamente el banner para ingresar la clave de licencia pagada (`POST /activate_license`) y el botón de Cerrar Sesión.
   - Igualmente, un `ADMINISTRADOR` local con licencia inactiva no puede operar `caseta.html`.
2. **Conteo exclusivo de Residentes (`id_ro = 5`)**:
   - Únicamente los usuarios con `activo_u = 'y' AND id_ro = 5` consumen 1 activación del cupo fijo de la licencia.
   - Guardias (`id_ro = 3`), Administradores locales (`id_ro = 4`) y Administradores Generales (`id_ro = 6`) **no consumen cupo**.
   - Alta de `GUARDIA`: requiere licencia activa y vigente, pero procede aunque el cupo de residentes esté al 100%.
   - Alta de `ADMINISTRADOR` local: permitida incluso antes de activar la licencia (para que pueda iniciar sesión y activar su clave).
   - Alta/traslado de `RESIDENTE`: exige licencia activa/vigente y cupo disponible (`used < max`) validado dentro de transacción con bloqueo `FOR UPDATE`.
   - Dar de baja lógica a un `RESIDENTE` (`DELETE /users`) libera automáticamente **1 cupo** y sincroniza `applicencias.activacionesactuales_lic`.

---

## RN-06 · Códigos de Invitación (`appinvitaciones`: `INV-` y `ADM-`)

1. **Códigos `INV-` (Auto-registro de Residentes)**:
   - Pueden ser emitidos por `ADMINISTRADOR_GENERAL` (en cualquier fraccionamiento) o por `ADMINISTRADOR` local (únicamente en su fraccionamiento y solo cuando su licencia esté activa y vigente).
   - El número de `usosmaximos_inv` **no puede exceder los cupos de residentes libres** del Plan (`availableActivations`). Si se solicitan más usos o hay `0` cupos libres, la API responde `HTTP 400`.
   - Al canjearse (`POST /redeem_code`), valida que el fraccionamiento seleccionado coincida con el del código, descuenta 1 uso y consume 1 cupo de residente en la licencia.
2. **Códigos `ADM-` (Auto-registro de Administrador de Fraccionamiento)**:
   - Exclusivos del `ADMINISTRADOR_GENERAL` (`403` para Admin Local).
   - Siempre de **`1` uso máximo** (`usosmaximos_inv = 1`) y bloqueados (`HTTP 409`) si el fraccionamiento ya tiene un `ADMINISTRADOR` activo.
   - Funcionan incluso si la licencia del fraccionamiento aún está pendiente (`inactivo`), y devuelven `communityLicense` en la respuesta para que el nuevo Admin vea el banner de activación al ser redirigido a `admin.html`.

---

## RN-07 · Cobranza Condominal, Mora y Acceso de Residentes

1. **Terminología diferenciada**:
   - *Licencia SaaS*: suscripción del fraccionamiento a la plataforma HEYLEX.
   - *Estatus de Acceso del Residente*: derecho operativo individual (`ACTIVO / AL CORRIENTE` vs `SUSPENDIDO POR MORA`).
2. **Bloqueo automático por mora**:
   - Un residente con adeudos vencidos (`appcuotas.estado_cuo = 'vencida'`), estatus `id_eu = 3` o `qractivo_u = 'n'` queda bloqueado (`HTTP 403`) para generar su QR propio dinámico y para emitir pases QR de invitados o paquetería.
3. **Reactivación automática al pagar**:
   - Al liquidar cuotas mediante `POST /register_payment`, si el residente queda sin cuotas vencidas, su acceso QR se reactiva automáticamente.
4. **Pases QR de Residentes para Invitados y Paquetería**:
   - Todo residente al corriente en un fraccionamiento con licencia activa puede generar desde el Portal (`index.html`) su QR dinámico anti-fraude y pases QR temporales para **invitados, visitas o servicios de paquetería / delivery**.

---

## RN-08 · Control de Acceso en Caseta y Validación Pública (`?qr=`)

1. **Aislamiento de Caseta (`caseta.html`)**:
   - El rol `GUARDIA` es redirigido automáticamente a `caseta.html` si intenta acceder a `admin.html` o iniciar sesión en el portal de residentes; su botón `Panel Admin` permanece inhabilitado.
   - El guardia solo puede consultar visitas, verificar pases y registrar accesos de su fraccionamiento asignado.
2. **Validación por enlace público (`verify_qr_link`)**:
   - Escanear un QR con la cámara nativa del celular abre `caseta.html?qr=...`. Sin sesión de guardia, muestra únicamente validez del pase y titular **sin exponer nunca teléfonos, domicilios completos ni montos de adeudo**. Con sesión de guardia/admin, ejecuta la verificación completa de caseta.

---

## RN-09 · Seguridad, Producción y Semilla de Base de Datos

1. **Contraseñas y Sesiones**:
   - Hash **Bcrypt** (coste 12; migración automática desde MD5 legacy en primer login) y autenticación **JWT** firmado con `HEYLEX_JWT_SECRET` (mínimo 32 caracteres).
   - Configuración sensible fuera de Git (`backend/config/env.local.php` en local, `../heylex.env.php` arriba de `public_html` en Hostinger).
2. **Higiene en Producción**:
   - Las cajas de cuentas demo, valores prellenados y botones de "Pruebas Rápidas" en Caseta se ocultan automáticamente en producción y solo se muestran en `localhost`, `127.0.0.1` o con `?demo=1`.
3. **Integridad Obligatoria de Scripts SQL Semilla (`database/heylex_xampp_install.sql` y `backend/sync_master_data.sql`)**:
   - Todo script de instalación o sincronización **debe incluir siempre**:
     - Al menos **1 `ADMINISTRADOR_GENERAL`** (`id_ro = 6`, ej. `admingeneral@heylex.mx`), **sin** filas en `serviciosusuarios`.
     - **Exactamente 1 `ADMINISTRADOR` local (`id_ro = 4`) por cada fraccionamiento semilla** (ej. `admin@heylex.mx` → Cumbres `id_se = 2`; `admin.altavista@heylex.mx` → Altavista `id_se = 1`), cada uno con **1 sola fila** en `serviciosusuarios`.
     - El catálogo inicial de `appplanes` y licencias vinculadas con `id_plan > 0`.

---

## RN-10 · Estándares Obligatorios de Interfaz (UI/UX)

- **Diálogos y Modales**: Prohibido `alert/confirm/prompt` nativos; usar `HeylexUI` con formularios alineados (`maxWidth: 'max-w-2xl'`, `items-end`, `h-10`, etiquetas de una línea) → ver [.gemini/rules/ui-modals.md](file:///c:/xampp/htdocs/heylexOpcion2/.gemini/rules/ui-modals.md).
- **Insignia de Usuario en Header**: Nombre y rol abreviado del usuario autenticado visibles en la esquina superior izquierda del `<header>` en todos los módulos → ver [.gemini/rules/ui-header-user-badge.md](file:///c:/xampp/htdocs/heylexOpcion2/.gemini/rules/ui-header-user-badge.md).
- **Mobile-First y Rendimiento**: Diseño `320px–480px` primero, cero desbordamiento horizontal, tablas `.mobile-card-table`, áreas táctiles `≥44px` y Tailwind CSS compilado estáticamente (`dist/landing.min.css`, `dist/app.min.css`) sin CDN en runtime → ver [.gemini/rules/responsive-mobile-first.md](file:///c:/xampp/htdocs/heylexOpcion2/.gemini/rules/responsive-mobile-first.md).
