# Regla Obligatoria: Cumplimiento de Reglas de Negocio HEYLEX

Antes de modificar lógica de autenticación, roles, usuarios, planes, licencias, códigos de invitación, fraccionamientos o scripts SQL de instalación/semilla, **consulta y respeta estrictamente** [docs/REGLAS_DE_NEGOCIO.md](file:///c:/xampp/htdocs/heylexOpcion2/docs/REGLAS_DE_NEGOCIO.md).

## Invariantes Críticas (Nunca Violar)

1. **Cardinalidad de Administradores**:
   - **`ADMINISTRADOR_GENERAL` (`id_ro = 6`)**: Pueden existir **1 a N** cuentas globales para controlar todos los fraccionamientos. Nunca llevan filas en `serviciosusuarios`, nunca tienen inmueble/licencia propia (`community: null`), deben ser visibles/administrables para otros `ADMINISTRADOR_GENERAL` en `GET /users`, y **nunca** se puede eliminar ni degradar al último `ADMINISTRADOR_GENERAL` activo.
   - **`ADMINISTRADOR` local (`id_ro = 4`)**: **Máximo 1 activo por fraccionamiento** (estricto `1:1`), asignado exclusivamente a **1** `id_se` en `serviciosusuarios`. Intentar crear o canjear (`ADM-`) un segundo administrador activo en el mismo fraccionamiento debe devolver `HTTP 409`.
2. **Planes, Licencias `1:1` y Cupo Fijo solo para Residentes**:
   - Toda licencia (`applicencias`) debe estar ligada a un Plan (`appplanes.id_plan`) y hereda su cupo **fijo** de residentes sin override manual.
   - Exclusividad estricta: **1 código de licencia = 1 fraccionamiento activo** (`HTTP 409` en duplicados).
   - **Solo Residentes (`id_ro = 5`) consumen activaciones** del cupo de la licencia; Guardias (`id_ro = 3`) y Administradores (`id_ro = 4, 6`) no descuentan cupo.
3. **Códigos de Invitación (`INV-` / `ADM-`)**:
   - `ADMINISTRADOR` local (con licencia activa) puede emitir códigos `INV-` solo para residentes de su propio fraccionamiento y topados a los cupos libres del Plan (`availableActivations`).
   - Códigos `ADM-` son exclusivos de `ADMINISTRADOR_GENERAL`, de 1 uso y bloqueados si el fraccionamiento ya tiene un `ADMINISTRADOR` activo.
   - Residentes al corriente generan pases QR propios y para invitados o paquetería/delivery.
4. **Integridad de Scripts SQL Semilla (`database/heylex_xampp_install.sql` y `backend/sync_master_data.sql`)**:
   - Siempre deben incluir al menos **1 `ADMINISTRADOR_GENERAL`** (`admingeneral@heylex.mx`, `id_ro = 6`, sin filas en `serviciosusuarios`) y **1 `ADMINISTRADOR` local (`id_ro = 4`) por cada fraccionamiento semilla**, cada uno asignado exclusivamente a su fraccionamiento.
5. **Seguridad de Esquema en Transacciones MySQL**:
   - Nunca ejecutar sentencias DDL (`CREATE TABLE` / `ALTER TABLE`) dentro de `$pdo->inTransaction()` porque causan *implicit commit* en MySQL/MariaDB.
