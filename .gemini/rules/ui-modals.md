# Regla de Interfaz de Usuario: Ventanas Emergentes, Diálogos y Modales

## Principio General
Toda interacción que requiera confirmación, aviso, alerta de error o captura de datos debe mantener estrictamente la identidad visual, colores y tipografía del sistema de diseño HEYLEX.

## Directrices Obligatorias
1. **Prohibición de Diálogos Nativos:**
   - Queda estrictamente prohibido utilizar `window.alert()`, `window.confirm()` y `window.prompt()`.
   - Estas funciones nativas rompen la experiencia de usuario y muestran encabezados genéricos del navegador como `"localhost dice:"`.

2. **Uso Obligatorio de `HeylexUI`:**
   - Para avisos y errores: Utilizar `HeylexUI.alert({ title, message, type })`.
   - Para confirmaciones destructivas o de acción: Utilizar `await HeylexUI.confirm({ title, message, confirmText, cancelText, isDestructive })`.
   - Para notificaciones efímeras: Utilizar el sistema de Toast flotante (`HeylexUI.toast()` o `window.showToast()`).

3. **Estándares Visuales de los Modales:**
   - **Backdrop:** Fondo translúcido `bg-primary/80` con desenfoque de fondo `backdrop-blur-md`.
   - **Tarjeta:** Fondo blanco `bg-surface-container-lowest`, esquinas redondeadas `rounded-2xl`, borde sutil `border border-outline-variant/30` y sombra profunda `shadow-2xl`.
   - **Cabecera:** Icono distintivo según el tipo de acción (verde lima `#d4f034` para éxito/información, rojo `error-container` para acciones destructivas).
   - **Tipografía:** Familia `Montserrat, sans-serif`.
   - **Botones:** Botón primario con fondo `bg-primary` y texto en `#d4f034`, o `bg-error` para cancelaciones definitivas; botón secundario neutro con borde `border-gray-300`.

4. **Alineación y Presentación de Formularios en Modales:**
   - **Ancho del modal:** Usar `maxWidth: 'max-w-2xl'` en formularios con filas de 2 o 3 columnas para evitar que las etiquetas se partan en dos líneas o los campos se compriman.
   - **Alineación de filas:** Toda fila en grid (`grid-cols-1 sm:grid-cols-2` o `sm:grid-cols-3`) debe llevar `items-end` y `gap-3` para que todos los campos queden alineados horizontalmente por la base.
   - **Etiquetas (Labels):** Redactar etiquetas cortas que quepan en una sola línea (`text-[11px] font-bold uppercase tracking-wide text-gray-700 mb-1.5 leading-none`), sin saltos de línea ni asteriscos sueltos.
   - **Altura uniforme de controles:** Todos los `<input>` y `<select>` dentro de un formulario deben compartir la misma altura (`h-10 px-3 rounded-xl border border-gray-300 text-xs box-border`).
   - **Agrupación visual:** Separar secciones lógicas (por ejemplo, datos generales vs. datos bancarios o ubicación) con `pt-3 border-t border-gray-100` y un subtítulo breve de sección.

