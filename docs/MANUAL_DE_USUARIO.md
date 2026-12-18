# HEYLEX — Manual de Usuario por Roles

> **Guía Operativa Oficial** · Versión 2.0 · Actualizada: 2026-12-01  
> Aplica para todos los fraccionamientos y condominios operados en **HEYLEX**.

---

## Tabla de Contenido

- [0. Visión General y Puertas de Acceso](#0-visión-general-y-puertas-de-acceso)
- [1. Manual del Residente (`index.html`)](#1-manual-del-residente-indexhtml)
- [2. Manual del Guardia de Caseta (`caseta.html`)](#2-manual-del-guardia-de-caseta-casetahtml)
- [3. Manual del Administrador de Fraccionamiento (`admin.html`)](#3-manual-del-administrador-de-fraccionamiento-adminhtml)
- [4. Manual del Administrador General (`admin.html`)](#4-manual-del-administrador-general-adminhtml)
- [5. Mi Cuenta y Cambio de Contraseña (Todos los Roles)](#5-mi-cuenta-y-cambio-de-contraseña-todos-los-roles)

---

## 0. Visión General y Puertas de Acceso

HEYLEX conecta en tiempo real a los **residentes**, la **caseta de vigilancia**, la **administración del fraccionamiento** y la **dirección corporativa** mediante tres pantallas principales:

| Módulo | Archivo / URL | Quién lo utiliza |
|---|---|---|
| **Sitio Web y Portal Residentes** | `index.html` | Público general (cotizaciones B2B) y **Residentes** |
| **Caseta de Seguridad** | `caseta.html` | **Guardias** en turno y **Administradores** (con licencia activa) |
| **Panel Administrativo** | `admin.html` | **Administrador Local** (1 por fraccionamiento) y **Administrador General** (global) |

![Página de inicio y acceso al Portal](images/manual/01_landing_inicio.png)

### Cómo funciona la plataforma en conjunto

```mermaid
flowchart LR
  AG["Administrador General"] -->|Crea Planes y Licencias 1:1| LIC["Licencia Pagada"]
  AG -->|Asigna 1 Admin por fracc. / código ADM-| AL["Administrador Local"]
  LIC -->|Activa el panel con su clave| AL
  AL -->|Registra o invita con INV-| RES["Residentes (consumen cupo)"]
  AL -->|Registra sin consumir cupo| GRD["Guardias de Caseta"]
  AL -->|Emite cuotas y cobra pagos| FIN["Estado de Cuenta"]
  RES -->|Genera QR 180s y Pases de Visita| CAS["Caseta de Seguridad"]
  FIN -.->|Mora bloquea QR propio y visitas| CAS
  GRD -->|Escanea QR, Delivery o Emergencia| BIT["Bitácora Forense"]
  CAS --> BIT
```

---

## 1. Manual del Residente (`index.html`)

El **Portal de Residentes** te permite entrar al fraccionamiento con tu código QR dinámico, autorizar invitados o paquetería, revisar tus cuotas y leer los comunicados oficiales.

### 1.1 Iniciar Sesión o Canjear tu Código de Invitación (`INV-`)

1. En la página principal (`index.html`), pulsa **Acceso Residentes** en el menú superior.
2. Si ya tienes cuenta, escribe tu **Correo Electrónico** y **Contraseña** y pulsa **Ingresar al Portal**.
3. Si es tu primera vez y el administrador te dio un código **`INV-XXXXXX`**:
   - Pulsa **¿Tienes un código de invitación? Crear mi cuenta**.
   - Selecciona tu **Fraccionamiento**, escribe el código `INV-`, tu nombre, correo, contraseña (mínimo 6 caracteres), teléfono y calle/lote.
   - Al confirmar, tu cuenta queda vinculada a tu casa y entras directo al Portal.

![Modal de inicio de sesión del Portal de Residentes](images/manual/02_portal_login.png)

> [!TIP]
> **Instala HEYLEX en tu celular (PWA)**: Al abrir el portal desde Chrome (Android) o Safari (iPhone → *Compartir → Agregar al inicio*), verás un aviso para instalar el acceso directo y abrir tu QR en 1 segundo.

### 1.2 Mi Pase QR Dinámico (Acceso de Residente)

1. Al iniciar sesión, se abre la pestaña **Mi Pase QR**.
2. Presenta el código frente al lector óptico de caseta o muéstralo al guardia en turno.
3. Por seguridad anti-clonación, el código tiene vigencia de **180 segundos (3 minutos)** y se renueva automáticamente al expirar.
4. Botones disponibles:
   - **Regenerar QR**: solicita un código nuevo de inmediato.
   - **Descargar PNG**: guarda tu credencial visual en el celular.
   - **Enviar Pase**: comparte tu pase por WhatsApp o el menú nativo del teléfono.

![Mi Pase QR dinámico de residente](images/manual/03_portal_mi_qr.png)

### 1.3 Invitados y Paquetería / Delivery

1. Entra a la pestaña **Invitados y Paquetería** y pulsa **Abrir Formulario**.
2. Completa los datos del visitante o empresa de entregas:
   - **Visitante o Empresa de Paquetería** *(obligatorio)*: ej. `Roberto Sánchez`, `Amazon`, `Uber Eats`.
   - **Placas de Vehículo / Moto** *(opcional)*.
   - **Tipo de Ingreso**: *Vehicular* o *Peatonal*.
   - **Vigencia de Acceso**:
     - **Un Solo Uso**: se invalida automáticamente tras la primera entrada en caseta.
     - **Pase por 24 Horas** o **Fin de Semana (48 Horas)**: permite múltiples entradas y salidas dentro de ese periodo.
   - **Motivo / Paquetería**: nota visible para el guardia.
3. Pulsa **Crear y Generar Código QR**. Podrás **Descargar PNG** o **Compartir por WhatsApp** una tarjeta digital lista para que tu visita la muestre en caseta.
4. En **Historial de Invitaciones Activas**, puedes volver a abrir cualquier QR con **Ver QR** o anularlo en cualquier momento con el botón rojo de **Eliminar / Revocar**.

![Formulario e historial de Invitados y Paquetería](images/manual/04_portal_invitados.png)

### 1.4 Datos del Inmueble, Estado de Cuenta y Pagos SPEI

1. Abre la pestaña **Datos del Inmueble**.
2. En la parte superior verás tu ubicación registrada y el plan SaaS activo del fraccionamiento.
3. En **Estado de Cuenta & Cuotas Condominales** puedes:
   - Consultar cuotas **Pendientes**, **Vencidas** o **Pagadas**.
   - Pulsar **Ver Recibo** en cualquier cuota pagada para abrir tu comprobante digital.
   - Pulsar **Pagar** en cualquier cuota pendiente o vencida para liquidarla en línea desde la pantalla propia de HEYLEX (ver guía completa en [Manual de Pagos y Pasarela](MANUAL_PASARELA_PAGOS.md)).
   - Copiar los **Datos de Transferencia SPEI** (Banco, Beneficiario, CLABE y Concepto Obligatorio) configurados por tu administración.

![Datos del inmueble, cuotas y transferencia SPEI](images/manual/05_portal_inmueble_spei.png)

> [!WARNING]
> **Suspensión por Mora**: Si tienes al menos una cuota **vencida** (o fuiste suspendido por administración), tu cuenta pasa a **SUSPENDIDO** y quedan bloqueados tanto tu **QR propio** como la **creación o uso de pases de invitados**. Al liquidar tu adeudo con el administrador, tu acceso se reactiva automáticamente.

### 1.5 Avisos (Comunicados) y Amenidades

En la pestaña **Avisos y Amenidades** puedes leer los comunicados oficiales publicados por tu administración (avisos generales, seguridad, finanzas) y consultar el catálogo de amenidades del fraccionamiento (salones, albercas, palapas, capacidad y costo de reserva).

![Comunicados oficiales y amenidades del fraccionamiento](images/manual/06_portal_avisos_amenidades.png)

---

## 2. Manual del Guardia de Caseta (`caseta.html`)

El módulo de **Caseta** está optimizado para tablet, computadora de caseta o celular del oficial de seguridad.

### 2.1 Inicio de Turno y Reglas de Acceso

1. Entra a `caseta.html` e inicia sesión con tu cuenta de **Guardia** (o de Administrador con licencia activa).
2. En el encabezado verás tu nombre, tu rol (`GUARDIA`), el reloj en vivo, el botón de **Sonido** (para alertas auditivas de acceso concedido/denegado) y el fraccionamiento al que estás asignado.
3. El botón **Panel Admin** permanece inhabilitado para guardias, ya que tu operación está aislada exclusivamente al control de accesos de tu fraccionamiento.

![Pantalla principal del escáner en Caseta](images/manual/07_caseta_scanner.png)

### 2.2 Escáner y Verificación de Pases QR

1. En la pestaña **Escanear y Acceso Rápido**, puedes validar de tres maneras:
   - Con lector de código de barras / pistola USB sobre la caja de texto y pulsando **Verificar**.
   - Pulsando **Cámara QR** para escanear en vivo con la cámara del dispositivo.
   - Al abrir un enlace escaneado con cámara nativa (`caseta.html?qr=...`).
2. El sistema responde visual y auditivamente:
   - **ACCESO CONCEDIDO (Verde)**: muestra foto, nombre, lote/privada, placas, modalidad (`VEHICULAR` / `PEATONAL`) y dictamen.
   - **ACCESO DENEGADO (Rojo)**: indica el motivo exacto (residente con cuotas vencidas y monto adeudado, pase de un solo uso ya utilizado, pase expirado, pase cancelado o pase perteneciente a otro fraccionamiento).
3. Pulsa **Confirmar Entrada**, **Registrar Salida** o **Rechazar Cruce** para dejar el movimiento guardado en la bitácora forense.

![Verificación exitosa con Acceso Concedido en Caseta](images/manual/08_caseta_verificacion_ok.png)

### 2.3 Apertura Manual de Emergencia

1. Si llega una ambulancia, bomberos, policía o hay una falla mecánica, pulsa el botón rojo **Emergencia**.
2. El sistema exige escribir obligatoriamente un **motivo justificado** antes de liberar la pluma.
3. El evento queda firmado con tu usuario de guardia y registrado como `[PROTOCOLO DE EMERGENCIA]` en la bitácora.

### 2.4 Visitas del Día

En la pestaña **Visitas del Día**, usa el buscador para localizar por nombre del visitante, placas, residente anfitrión o casa/lote y pulsa **Dar Entrada** directamente cuando el visitante llegue a caseta.

![Listado de Visitas del Día en Caseta](images/manual/09_caseta_visitas_dia.png)

### 2.5 Paquetería y Proveedores Exprés

1. Abre la pestaña **Paquetería y Proveedores**.
2. Selecciona un acceso rápido de empresa (*Amazon, Mercado Libre, DHL, FedEx, Uber Eats, Didi Food*, etc.) o escribe el proveedor.
3. Ingresa **Placas** y **Casa / Lote Destino** *(ambos obligatorios)* y pulsa **Autorizar Ingreso y Registrar**. El sistema genera un pase exprés de 4 horas y asienta la entrada en bitácora.

![Registro rápido de paquetería y proveedores en Caseta](images/manual/10_caseta_paqueteria.png)

### 2.6 Bitácora en Vivo

La pestaña **Bitácora en Vivo** muestra el historial inmutable de entradas, salidas y rechazos de tu fraccionamiento (fecha/hora, tipo, persona, lote, placas, movimiento, resultado y motivo).

---

## 3. Manual del Administrador de Fraccionamiento (`admin.html`)

Cada fraccionamiento tiene **máximo un Administrador Local activo (`1:1`)**, aislado exclusivamente a la operación de su desarrollo.

### 3.1 Activación Inicial de Licencia SaaS

- Si tu fraccionamiento aún no tiene una licencia pagada y activa (por ejemplo, al canjear por primera vez tu código `ADM-`), el panel abrirá con los botones de operación bloqueados y un **banner de alerta superior**.
- Pega la **clave de licencia** entregada por el Administrador General y pulsa **Activar Licencia** para habilitar todas las herramientas del panel y de Caseta.

### 3.2 Dashboard, Tarjeta de Plan y Padrón de Residentes

1. Al iniciar sesión en `admin.html`, verás en la parte superior la **Tarjeta de Plan y Cupo de Residentes**: muestra tu Plan contratado, clave copiable, vigencia y barra de ocupación (`residentes activos / límite fijo del plan`).
2. Recuerda: **solo los Residentes consumen cupo del Plan**; los Guardias y tu cuenta de Administrador no descuentan lugares.
3. En la pestaña **Residentes** puedes:
   - Filtrar por *Todos*, *Al Corriente* o *Morosos / Suspendidos*, buscar por nombre/lote y exportar a **CSV (Excel)**.
   - **Suspender** o **Reactivar** manualmente el acceso QR de un residente (y contactarlo directo por WhatsApp si está en mora).

![Dashboard del Administrador Local con Plan, KPIs y Padrón de Residentes](images/manual/11_admin_local_dashboard.png)

### 3.3 Finanzas y Cobranza Condominal

En la pestaña **Finanzas** cuentas con 4 indicadores del mes (Recaudación, Cartera Vencida, Saldo Pendiente y Tasa de Cobranza) y dos sub-vistas: **Cuotas por Lote** e **Historial de Pagos**.

- **Nueva Cuota** *(individual o masiva)*:
  - Marca **"Aplicar masivamente a todos los residentes activos"** para generar la cuota mensual a todo el fraccionamiento en un solo clic (evita duplicar conceptos en el mismo lote).
  - O selecciona un residente específico, define tipo (*Ordinaria, Extraordinaria, Amenidad, Multa*), monto y fecha de vencimiento.
- **Editar / Cancelar Cuota**:
  - En cuotas pendientes o vencidas puedes usar el botón **Editar** (lápiz) o **Cancelar** (basurero). Si al cancelar una cuota vencida el residente queda sin adeudos vencidos, su acceso QR se reactiva en el acto.
  - Las cuotas ya pagadas no pueden editarse ni cancelarse (`HTTP 409`).
- **Cobrar / Registrar Pago**:
  - Selecciona la cuota, confirma monto, método (*SPEI, Efectivo, Tarjeta, Depósito*) y referencia.
  - El sistema genera un folio único (`REC-YYYY-XXXXX`), reactiva automáticamente al residente si quedó sin cuotas vencidas y habilita su **Recibo Imprimible**.

![Módulo de Finanzas y Cobranza Condominal](images/manual/12_admin_local_finanzas.png)

### 3.4 Monitor de Visitas y Bitácora

- **Bitácora**: consulta entradas, salidas y rechazos de caseta y expórtalos a CSV.
- **Visitas**: supervisa los pases generados por tus residentes y usa **Cancelar** si necesitas anular un pase activo antes de que venza.

### 3.5 Menú Configuración (Operación del Fraccionamiento)

Desde el botón **Configuración** (arriba a la derecha en escritorio, o en la barra inferior en móvil) accedes a:

1. **Usuarios y Personal**:
   - Da de alta, edita o da de baja lógica a **Residentes** y **Guardias** de tu fraccionamiento.
   - Si el cupo de residentes de tu Plan llega al 100 %, el sistema bloquea registrar nuevos Residentes, pero **sí te permite seguir registrando Guardias**.
2. **Códigos de Invitación (`INV-`)**:
   - Genera claves `INV-` para que nuevos residentes se auto-registren desde el Portal.
   - El sistema limita automáticamente el máximo de usos al **cupo disponible de tu Plan**.
   - Puedes **Copiar** o **Revocar** cualquier código activo.

![Gestión de Códigos de Invitación INV-](images/manual/13_admin_local_invitaciones.png)

3. **Comunicados y Avisos**:
   - Crea, edita, publica (`Activo`), guarda en `Borrador` o elimina avisos oficiales con tipo y prioridad. Todo comunicado activo aparece de inmediato en la pestaña *Avisos y Amenidades* del Portal de Residentes.
4. **Amenidades y Espacios**:
   - Da de alta y actualiza salones, albercas, palapas o mobiliario indicando capacidad, costo de renta y estatus (*Disponible*, *Mantenimiento*, *Inactivo*).
5. **Datos SPEI y Contacto**:
   - Actualiza en cualquier momento **Banco, Beneficiario, CLABE Interbancaria, Teléfono/WhatsApp y Dirección** de tu fraccionamiento (los cambios se reflejan al instante en el Portal de tus residentes).

---

## 4. Manual del Administrador General (`admin.html`)

La plataforma permite tener **uno o varios Administradores Generales (`1..N`)** con alcance global sobre todos los fraccionamientos y sin estar atados a ningún inmueble ni licencia residencial.

### 4.1 Selector Global de Fraccionamientos y Caseta

- En la parte superior del panel puedes cambiar libremente entre todos los fraccionamientos dados de alta para revisar sus residentes, finanzas, bitácora, visitas, comunicados o amenidades.
- Desde el botón **Caseta Guardia** puedes operar cualquiera de los fraccionamientos.

### 4.2 Catálogo de Planes y Licencias SaaS (`1:1`)

En **Configuración → Planes y Licencias** dispones de dos sub-vistas:

1. **Catálogo de Planes**:
   - Crea o edita los planes comerciales (ej. `PILOTO` 15 res., `BASICO` 50 res., `PRO` 200 res., `ENTERPRISE` 500 res.).
   - Al editar un Plan, los cambios de nombre y tope fijo se propagan a sus licencias activas (el sistema impide reducir el límite por debajo de los residentes activos actuales de alguna licencia).
2. **Licencias Emitidas**:
   - Emite nuevas licencias eligiendo obligatoriamente un **Plan** (el cupo de residentes se hereda de forma fija).
   - Toda licencia nueva nace **Pendiente de Pago (`inactivo`)**; una vez confirmado el pago, edítala y cámbiala a **Activa (`activo`)** para que el Administrador Local pueda usar la clave.
   - **Exclusividad `1:1`**: cada clave de licencia solo puede estar asignada a **un fraccionamiento activo a la vez**.

![Planes y Licencias SaaS del Administrador General](images/manual/14_admin_general_planes.png)

### 4.3 Fraccionamientos y Administración (`1:1` Locales y `1..N` Globales)

En **Configuración → Fraccionamientos** puedes crear, editar o dar de baja fraccionamientos (debe permanecer al menos 1 fraccionamiento activo) y asignar o cambiar su licencia del catálogo.

![Catálogo de Fraccionamientos del Administrador General](images/manual/15_admin_general_fraccionamientos.png)

- En **Configuración → Usuarios y Personal**:
  - Solo tú puedes crear, editar o dar de baja cuentas de **Administrador Local** (máximo 1 activo por fraccionamiento; el sistema bloquea con `409` intentar crear un segundo) y otros **Administradores Generales** globales (el sistema nunca permite eliminar ni degradar al último Administrador General activo).
- En **Configuración → Códigos de Invitación**:
  - Además de códigos `INV-`, solo tú puedes emitir códigos **`ADM-`** (de **1 uso**) para que el nuevo administrador de un fraccionamiento recién creado se registre y entre a activar su licencia.

### 4.4 Cotizaciones B2B / Leads (Landing Page)

En **Configuración → Cotizaciones B2B (Leads)** visualizas todas las solicitudes enviadas desde el formulario *"Solicitar Cotización Formal"* de la página web (`index.html`), con su folio `HLX-YYYY-XXXXX`, datos de contacto, sector, ciudad y modal de **Seguimiento** para actualizar su estatus (*Nuevo → Contactado → Cotizado → Cerrado*) y notas internas.

---

## 5. Mi Cuenta y Cambio de Contraseña (Todos los Roles)

Cualquier usuario autenticado (**Residente**, **Guardia**, **Administrador Local** o **Administrador General**) puede actualizar su nombre, teléfono móvil y cambiar su contraseña desde su propio módulo:

- **Portal Residentes (`index.html`)**: pulsa el botón **Mi Cuenta** en la barra superior de tu perfil.
- **Caseta (`caseta.html`)**: haz clic sobre tu **nombre y rol** en la esquina superior izquierda del encabezado.
- **Panel Admin (`admin.html`)**: abre **Configuración → Mi Perfil y Contraseña**.

Para cambiar tu contraseña, ingresa tu **Contraseña Actual**, escribe la **Nueva Contraseña** (mínimo 6 caracteres), confírmala y pulsa **Guardar Cambios**.

---

> **¿Necesitas soporte técnico o comercial?**  
> Teléfono / WhatsApp: **+52 993 378 4115** · Correo: **ventas@heylex.mx**
