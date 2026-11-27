# Checklist de Pruebas Manuales HEYLEX (Dispositivo Físico y Producción)

## 1. Cuentas de Prueba Oficiales

| Rol | Correo | Contraseña | Módulo Principal |
|---|---|---|---|
| **Administrador General** | `admingeneral@heylex.mx` | `HeylexAdmin2026!` | `admin.html` |
| **Administrador Local** | `admin@heylex.mx` | `admin123` | `admin.html` |
| **Guardia de Seguridad** | `guardia@heylex.mx` | `guardia123` | `caseta.html` |
| **Residente Al Corriente** | `residente@heylex.mx` | `password123` | `index.html` |
| **Residente Moroso / Vencido** | `suspendido@heylex.mx` | `password123` | `index.html` |

---

## 2. Comandos Automatizados (antes y después de cada deploy)

- **Suite local completa (~35 pruebas + `php -l`):**
  ```powershell
  .\tests\run_all.ps1
  ```
- **Smoke Test seguro contra Hostinger (solo lectura):**
  ```powershell
  .\tests\run_all.ps1 -ProdUrl "https://darkgreen-echidna-539072.hostingersite.com"
  ```
- **Consola Visual de QA (Móvil 375px + Escritorio):**
  Abrir `http://localhost/heylexOpcion2/tests/qa-panel.html`

---

## 3. Pruebas en Celular Real (Android Chrome + iOS Safari)

1. **Cámara Web en Caseta (`https://darkgreen-echidna-539072.hostingersite.com/caseta.html`):**
   - Inicia sesión con `guardia@heylex.mx` / `guardia123`.
   - Verifica que en la esquina superior izquierda aparezca el nombre y `GUARDIA`, y que **Panel Admin** esté inhabilitado.
   - Pulsa **Cámara Web**, acepta el permiso de cámara y apunta al QR generado por `residente@heylex.mx` en otra pantalla → debe decodificar automáticamente con `jsQR` y mostrar semáforo verde **ACCESO AUTORIZADO**.
2. **Escaneo QR con Cámara Nativa del Celular (Link `caseta.html?qr=...`):**
   - Sin sesión abierta en el navegador del celular, escanea un QR de `residente@heylex.mx` con la cámara nativa.
   - Debe abrir `caseta.html?qr=...` y mostrar el modal limpio **PASE VÁLIDO** sin exponer teléfono ni montos de adeudo, más el botón **Iniciar Sesión en Caseta**.
3. **Flujo Completo de Licencia Inactiva → Activación por Código:**
   - Como `admingeneral@heylex.mx`, crea una licencia en **Configuración → Planes y Licencias** (nace `Inactiva`).
   - Asigna esa licencia inactiva a un fraccionamiento de prueba o crea uno nuevo con un `ADMINISTRADOR` local.
   - Inicia sesión como ese `ADMINISTRADOR`: debe salir alerta de licencia pendiente, y al aceptar quedan deshabilitados todos los botones (incluido **Caseta Guardia**, **Ver Landing** y selector de fraccionamiento) dejando solo **Salir** y **Activar Licencia**.
   - Ingresa la clave estando `Inactiva` → debe rechazarla; luego márcala `Activa` como `admingeneral@heylex.mx` e ingrésala de nuevo → se desbloquea el panel de inmediato.
4. **Responsividad Móvil y PWA:**
   - Abre `admin.html` en celular vertical: botón **Caseta Guardia** visible, sin scroll horizontal en la página, menú **Configuración** sin recortes, botones táctiles cómodos.
