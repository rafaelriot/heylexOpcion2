# Regla Obligatoria: Nombre del Usuario Logueado en Esquina Superior Izquierda

Estándar obligatorio para **todos los módulos actuales y futuros** del ecosistema HEYLEX:

1. **Ubicación fija (Esquina Superior Izquierda del `<header>`)**:
   - Cada módulo debe mostrar una cápsula/badge compacta con el **nombre del usuario logueado** y su **rol abreviado** (`Admin General`, `Admin`, `Guardia`, `Residente`) inmediatamente junto al logotipo de la esquina superior izquierda del `<header>`.
2. **Visibilidad condicionada a sesión**:
   - Oculto (`hidden`) cuando no hay sesión iniciada.
   - Visible y actualizado automáticamente al iniciar sesión, recargar página o cerrar sesión (`logout`).
3. **Diseño Mobile-First (sin desbordamiento horizontal)**:
   - Usar `min-w-0` en el contenedor flex y `truncate max-w-[115px] sm:max-w-[200px]` en el nombre para que nunca rompa el header en pantallas de `320px–480px`.
   - Mantener contraste legible sobre el color de fondo del header de cada módulo y `title` con el nombre completo al pasar el cursor.
