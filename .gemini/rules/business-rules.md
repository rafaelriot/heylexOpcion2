# Regla Obligatoria: Cumplimiento de Reglas de Negocio HEYLEX

Antes de modificar lógica de autenticación, roles, usuarios, planes, licencias, códigos de invitación, fraccionamientos, cobranza, caseta, visitas o scripts SQL de instalación/semilla, **consulta y respeta estrictamente** [docs/REGLAS_DE_NEGOCIO.md](file:///c:/xampp/htdocs/heylexOpcion2/docs/REGLAS_DE_NEGOCIO.md) (`RN-01` a `RN-13`).

## Invariantes Críticas (Nunca Violar)

1. **Cardinalidad de Administradores (`RN-01`)**:
   - **`ADMINISTRADOR_GENERAL` (`id_ro = 6`)**: Pueden existir **1 a N** cuentas globales para controlar todos los fraccionamientos. Nunca llevan filas en `serviciosusuarios`, nunca tienen inmueble/licencia propia (`community: null`), deben ser visibles/administrables para otros `ADMINISTRADOR_GENERAL` en `GET /users`, y **nunca** se puede eliminar ni degradar al último `ADMINISTRADOR_GENERAL` activo (`HTTP 400`).
   - **`ADMINISTRADOR` local (`id_ro = 4`)**: **Máximo 1 activo por fraccionamiento** (estricto `1:1`), asignado exclusivamente a **1** `id_se` en `serviciosusuarios`. Intentar crear o canjear (`ADM-`) un segundo administrador activo en el mismo fraccionamiento debe devolver `HTTP 409`.
2. **Planes, Licencias `1:1` y Cupo Fijo solo para Residentes (`RN-03`, `RN-04`, `RN-05`)**:
   - Toda licencia (`applicencias`) debe estar ligada a un Plan (`appplanes.id_plan`) y hereda su cupo **fijo** de residentes sin override manual.
   - Exclusividad estricta: **1 código de licencia = 1 fraccionamiento activo** (`HTTP 409` en duplicados); no se elimina una licencia asignada a un fraccionamiento activo (`HTTP 400`).
   - **Solo Residentes (`id_ro = 5`) consumen activaciones** del cupo de la licencia; Guardias (`id_ro = 3`) y Administradores (`id_ro = 4, 6`) no descuentan cupo.
3. **Códigos de Invitación (`RN-06`)**:
   - `ADMINISTRADOR` local (con licencia activa) puede emitir códigos `INV-` solo para residentes de su propio fraccionamiento y topados a los cupos libres del Plan (`availableActivations`).
   - Códigos `ADM-` son exclusivos de `ADMINISTRADOR_GENERAL`, de `1` uso y bloqueados (`HTTP 409`) si el fraccionamiento ya tiene un `ADMINISTRADOR` activo.
4. **Cobranza Condominal, Mora Automática y Cascada (`RN-07`)**:
   - Toda cuota `'pendiente'` con `fechavencimiento_cuo < CURDATE()` pasa automáticamente a `'vencida'` y suspende al residente (`id_eu = 3`, `qractivo_u = 'n'`).
   - Un residente en mora no puede generar QR propio ni nuevas visitas, y **los pases de sus visitantes ya emitidos se deniegan en caseta**. Al pagar su última cuota vencida, se reactiva automáticamente.
5. **Caseta, Aislamiento y Vigencia de Pases (`RN-08`)**:
   - QR dinámico de residente tiene vigencia de **180 segundos** (validado en caseta con tolerancia ±15s de reloj, licencia SaaS activa y pertenencia al `id_se` de la caseta).
   - Visitas `'unica'` se marcan `'usado'` tras su primer ingreso permitido; visitas `'periodo'` permanecen activas dentro de `[valid_from, valid_to]` y **no** se queman en el primer cruce.
   - `registerDelivery` y `verifyPass` respetan el aislamiento estricto por `id_se`. En `verify_qr_link` nunca se exponen teléfonos, domicilios completos ni montos de adeudo.
6. **Integridad de los 3 Scripts SQL Oficiales (`RN-09`)**:
   - `database/heylex_xampp_install.sql`, `database/heylex_hostinger_install.sql` y `backend/sync_master_data.sql` siempre deben incluir: al menos **1 `ADMINISTRADOR_GENERAL`** (`admingeneral@heylex.mx`, rol 6, 0 filas en `serviciosusuarios`), **1 `ADMINISTRADOR` local** (rol 4) por cada fraccionamiento semilla, `appplanes` + `applicencias.id_plan`, y la cuota `'pendiente'` del residente demo activo con vencimiento futuro (`DATE_ADD(CURDATE(), INTERVAL 15 DAY)`).
7. **Baja Lógica, Continuidad y Transacciones MySQL (`RN-09`, `RN-10`, `RN-11`)**:
   - Baja lógica (`activo_* = 'n'`) en entidades operativas; siempre debe permanecer al menos 1 fraccionamiento activo (`HTTP 400`).
   - Nunca ejecutar sentencias DDL (`CREATE TABLE` / `ALTER TABLE`) dentro de `$pdo->inTransaction()` porque causan *implicit commit* en MySQL/MariaDB.
