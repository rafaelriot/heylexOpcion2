# HEYLEX — Manual de Usuario de Pagos y Pasarela de Pagos (Stripe)

> **Guía Operativa y de Configuración** · Versión 2.0 · Actualizada: 2026-12-18  
> Aplica para pagos en línea de **Cuotas Condominales (Residentes)** y **Licencias SaaS (Administradores de Fraccionamiento)** mediante **Stripe Payment Element**.

---

## Tabla de Contenido

- [1. Visión General de la Pasarela de Pagos](#1-visión-general-de-la-pasarela-de-pagos)
- [2. Guía para el Residente: Pagar Cuotas en Línea (`index.html`)](#2-guía-para-el-residente-pagar-cuotas-en-línea-indexhtml)
- [3. Guía para el Administrador Local: Pagar o Renovar Licencia SaaS (`admin.html`)](#3-guía-para-el-administrador-local-pagar-o-renovar-licencia-saas-adminhtml)
- [4. Guía Técnica / Administrador General: Configurar Stripe (Pruebas y Producción)](#4-guía-técnica--administrador-general-configurar-stripe-pruebas-y-producción)
- [5. Tarjetas Oficiales de Prueba y Solución de Problemas](#5-tarjetas-oficiales-de-prueba-y-solución-de-problemas)

---

## 1. Visión General de la Pasarela de Pagos

HEYLEX integra pagos en línea directamente dentro de la plataforma (**sin redirigir fuera del sitio**) mediante una pantalla de pago propia impulsada por **Stripe Payment Element**:

- **Seguridad bancaria (PCI-DSS):** los datos de tarjeta viajan cifrados directamente del navegador hacia Stripe; HEYLEX nunca almacena números de tarjeta ni códigos CVC.
- **Monto protegido en servidor:** el importe a cobrar siempre se calcula en el servidor desde MySQL (`appcuotas.monto_cuo` o `appplanes.precio_plan`), evitando cualquier alteración desde el navegador.
- **Activación automática e idempotente:** al confirmarse el pago (vía Webhook firmado `HMAC-SHA256` o conciliación directa servidor-a-servidor), el sistema actualiza el estado de cuenta y desbloquea los accesos **en cuestión de segundos**, sin duplicar recibos.

| Nivel de Pago | Quién paga | Qué liquida | Efecto inmediato tras pagar |
|---|---|---|---|
| **Licencia Individual (Cuota)** | **Residente** (`index.html`) | Cuota `pendiente` o `vencida` (`appcuotas`) | Genera recibo `REC-YYYY-XXXXX`, marca la cuota `PAGADA` y **reactiva QR propio e invitaciones** (`ACTIVO`) si ya no tiene adeudos vencidos |
| **Licencia General (SaaS)** | **Administrador Local** o **General** (`admin.html`) | Licencia inactiva o por renovar (`applicencias`) | Activa `estado_lic = 'activo'`, extiende la vigencia según el plan (`appplanes.duracion_meses_plan`) y **desbloquea `admin.html` y `caseta.html`** |

```mermaid
flowchart LR
  U["Residente o Administrador"] -->|Pulsa Pagar en Línea| M["Modal Pago Seguro HEYLEX"]
  M -->|Crea PaymentIntent en servidor| ST["Stripe Payment Element"]
  ST -->|Confirma tarjeta sin salir de la app| WH["Webhook HMAC + Conciliación"]
  WH -->|Si es Cuota| REC["Recibo REC-... + QR Reactivado"]
  WH -->|Si es Licencia| LIC["Licencia Activa + Vigencia Extendida"]
```

---

## 2. Guía para el Residente: Pagar Cuotas en Línea (`index.html`)

Si tienes una cuota **pendiente** o **vencida** (y tu acceso QR aparece **SUSPENDIDO por mora**), puedes regularizarte en menos de un minuto:

### Paso 1 · Ubicar tu cuota pendiente o vencida
1. Inicia sesión en **`index.html` → Acceso Residentes**.
2. Si tu cuenta está suspendida por mora, en la pestaña **Mi Pase QR** verás el botón verde **Pagar Cuota en Línea**, que te lleva directo a tu estado de cuenta.
3. También puedes entrar manualmente a la pestaña **Datos del Inmueble** y bajar a **Estado de Cuenta & Cuotas Condominales**.

![Datos del inmueble, estado de cuenta y cuotas](images/manual/05_portal_inmueble_spei.png)

### Paso 2 · Capturar tu pago dentro del Modal HEYLEX
1. En la cuota que deseas liquidar (`PENDIENTE` o `VENCIDA`), pulsa el botón verde **Pagar**.
2. Se abrirá el modal **Pago Seguro HEYLEX** mostrando:
   - Concepto de la cuota y nombre del fraccionamiento.
   - Monto exacto en **MXN**.
   - Formulario seguro de tarjeta (número, vencimiento y CVC).
3. Ingresa los datos de tu tarjeta y pulsa **Pagar $X,XXX.XX MXN**.

![Pantalla de Pago Propia HEYLEX](images/manual/16_pago_modal_heylex.png)

### Paso 3 · Confirmación, recibo y reactivación inmediata
1. En cuanto el banco autoriza el cargo, verás la pantalla verde **¡Pago Confirmado!** con tu **Folio de recibo oficial (`REC-YYYY-XXXXX`)**.
2. Pulsa **Continuar**:
   - La cuota cambia inmediatamente a **`PAGADA`** y habilita el botón **Ver Recibo** (imprimible/PDF).
   - Si ya no tienes cuotas vencidas, tu barra superior cambia automáticamente de **`SUSPENDIDO`** a **`ACTIVO`** y se desbloquean de inmediato tu **Mi Pase QR** y **Invitados y Paquetería** *(no necesitas cerrar sesión)*.

> [!TIP]
> **¿Prefieres pagar por transferencia bancaria SPEI?** Justo debajo de tus cuotas siguen visibles los **Datos de Transferencia SPEI** (Banco, Beneficiario, CLABE y Concepto). En pagos SPEI manuales, el administrador valida el depósito y registra tu recibo desde `admin.html`.

---

## 3. Guía para el Administrador Local: Pagar o Renovar Licencia SaaS (`admin.html`)

Cuando un fraccionamiento es nuevo (licencia pendiente de pago), está próximo a vencer o su licencia expiró:

### Caso A · Fraccionamiento bloqueado por licencia inactiva o vencida
1. Al iniciar sesión en **`admin.html`**, verás el **banner superior amarillo** (*"Licencia del Fraccionamiento Inactiva"*).
2. Tienes dos opciones:
   - **Activar con clave:** si ya pagaste offline y el Administrador General te entregó una clave `HLX-...`, escríbela y pulsa **Activar Licencia**.
   - **Pagar en Línea:** pulsa el botón verde **Pagar en Línea** para contratar o activar tu plan con tarjeta de inmediato.

### Caso B · Renovar o mejorar tu Plan activo
1. En la **Tarjeta de Plan y Cupo de Residentes** (parte superior del panel), pulsa el botón verde **Pagar / Renovar** junto a la fecha de vigencia.
2. Elige el **Plan SaaS** deseado (ej. *Plan Piloto 15*, *Plan Residencial Básico 50*, *Plan Residencial Pro 200*, *Plan Enterprise 500*) verificando precio, duración en meses y cupo de residentes.
3. Pulsa **Ir a Pagar en Línea**, completa la tarjeta en el modal **Pago Seguro HEYLEX** y pulsa **Pagar**.
4. Al confirmarse el pago:
   - El sistema activa `estado_lic = 'activo'` y suma los meses del plan a tu vigencia.
   - Se desbloquean automáticamente todas las herramientas de **`admin.html`** y **`caseta.html`**.

---

## 4. Guía Técnica / Administrador General: Configurar Stripe (Pruebas y Producción)

Esta sección aplica únicamente para el responsable técnico o **Administrador General** que conecta la cuenta de **Stripe** en el servidor (Hostinger o XAMPP).

### 4.1 Requisitos previos en Base de Datos
Asegúrate de que la tabla **`apppagos_intentos`** exista en tu base de datos MySQL (incluida en `backend/sync_master_data.sql`, `database/heylex_hostinger_install.sql` y `database/heylex_xampp_install.sql`).

### 4.2 Obtener las llaves en el Dashboard de Stripe
1. Inicia sesión en [dashboard.stripe.com](https://dashboard.stripe.com).
   - Para pruebas sin dinero real, activa **Entorno de prueba / Test mode** (barra superior).
   - Para cobros reales, cambia a **Modo activo / Live mode** (requiere completar la verificación fiscal y cuenta bancaria en Stripe).
2. Ve a **Desarrolladores → Claves de API** y copia:
   - **Clave publicable:** `pk_test_...` (o `pk_live_...`)
   - **Clave secreta:** `sk_test_...` (o `sk_live_...`)

### 4.3 Registrar el Webhook en Stripe
1. Ve a **Desarrolladores → Webhooks** (o **Workbench → Webhooks**) y pulsa **+ Agregar destino**.
2. Configura:
   - **Ámbito:** `Tu cuenta`
   - **Estilo de la carga útil:** **`Snapshot` (Instantánea)** *(muy importante: NO elegir `thin`)*.
   - **Eventos a escuchar:**
     - `payment_intent.succeeded` *(obligatorio para la pantalla propia)*
     - `payment_intent.payment_failed` *(recomendado)*
     - `checkout.session.completed` y `checkout.session.async_payment_succeeded` *(compatibilidad)*
   - **Endpoint URL:**
     ```text
     https://tu-dominio.com/backend/api.php?action=payment_webhook
     ```
3. Guarda el destino, pulsa **Revelar** en **Secreto de firma** y copia el valor **`whsec_...`**.

### 4.4 Configurar las variables en el servidor
Edita tu archivo privado de entorno (`../heylex.env.php` en Hostinger o `backend/config/env.local.php` en XAMPP — **nunca subirlo a GitHub**):

```php
'PAYMENT_PROVIDER'       => 'stripe',
'STRIPE_PUBLISHABLE_KEY' => 'pk_test_...',   // pk_live_... en producción
'STRIPE_SECRET_KEY'      => 'sk_test_...',   // sk_live_... en producción
'STRIPE_WEBHOOK_SECRET'  => 'whsec_...',     // secreto del webhook activo
'APP_PUBLIC_URL'         => 'https://tu-dominio.com',
```

> [!NOTE]
> **Modo Sandbox local automático:** si en tu entorno local de desarrollo aún no colocas `STRIPE_PUBLISHABLE_KEY` / `STRIPE_SECRET_KEY` (o defines `'PAYMENT_PROVIDER' => 'sandbox'`), el modal propio de HEYLEX funciona automáticamente en **Modo Prueba Local (Sandbox)** para probar todo el flujo sin conexión a Stripe.

---

## 5. Tarjetas Oficiales de Prueba y Solución de Problemas

### Tarjetas de prueba de Stripe (solo en Entorno de Prueba / Sandbox)
> [!WARNING]
> En **Entorno de Prueba**, Stripe rechaza cualquier tarjeta bancaria real. Usa exclusivamente estas tarjetas de prueba (con cualquier fecha futura, ej. `12/28`, y cualquier CVC de 3 dígitos, ej. `123`):

| Escenario | Número de tarjeta | Resultado esperado |
|---|---|---|
| **Pago aprobado** | `4242 4242 4242 4242` | Pago exitoso, recibo `REC-...` y reactivación inmediata |
| **Tarjeta rechazada (genérico)** | `4000 0000 0000 0002` | Mensaje rojo en español dentro del modal, sin alterar BD |
| **Fondos insuficientes** | `4000 0000 0000 9995` | Mensaje *"Fondos insuficientes en la tarjeta"* |

### Solución de problemas frecuentes
- **Pagué mi cuota vencida pero el estatus aún decía Suspendido:**
  - Verifica que no tengas otra cuota adicional en estado `VENCIDA` en **Datos del Inmueble**. La reactivación automática ocurre cuando tu saldo de cuotas vencidas llega a `$0.00 MXN`.
- **En el modal aparece "Modo Prueba Local (Sandbox)" en lugar de Stripe:**
  - Falta configurar `'STRIPE_PUBLISHABLE_KEY'` (`pk_test_...` o `pk_live_...`) o `'STRIPE_SECRET_KEY'` en `heylex.env.php` / `env.local.php`.
- **Error `401 Firma de webhook inválida` en los registros de Stripe:**
  - El `whsec_...` guardado en `STRIPE_WEBHOOK_SECRET` no corresponde al destino creado en ese modo (recuerda que *Test mode* y *Live mode* tienen secretos `whsec_...` distintos).
- **No aparecen los botones de "Pagar" tras desplegar una actualización:**
  - Presiona **`Ctrl + Shift + R`** para limpiar el caché del navegador/PWA.

---

> **¿Necesitas soporte técnico o comercial?**  
> Teléfono / WhatsApp: **+52 993 378 4115** · Correo: **ventas@heylex.mx**
