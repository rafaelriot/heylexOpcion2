# Regla Obligatoria de Diseño Responsivo Mobile-First

Estándar obligatorio para **todos los módulos nuevos** y **refactorización de módulos existentes**:

1. **Enfoque Mobile-First y Layouts (`320px–480px` -> `768px` -> `1024px+`)**:
   - Diseñar primero para pantallas pequeñas (`320px - 480px`) y escalar con breakpoints `sm:`, `md:`, `lg:`, `xl:`.
   - Evitar cualquier desbordamiento horizontal (`overflow-x-hidden` en `body`/`main`, `min-w-0` en contenedores flex/grid).

2. **Tablas de Datos (DataTables)**:
   - Nunca romper ni aplastar texto en móvil: envolver todas las tablas en `overflow-x-auto` con `min-w-[...]` apropiado o transformar filas en tarjetas apiladas (`Card View`) en pantallas pequeñas.
   - Apilar verticalmente (`flex-col sm:flex-row`) los controles de búsqueda, filtros y paginación en móvil.

3. **Botones y Elementos Interactivos**:
   - En móvil, los botones principales y de acción en formularios o encabezados deben ocupar ancho completo (`w-full sm:w-auto`) o agruparse ordenadamente sin salirse del contenedor.
   - Área táctil mínima de `44px` (`min-h-[44px]` / `h-11` o `min-w-[44px]`) y espaciado suficiente (`gap-2` o `gap-3`).

4. **Tipografía, Títulos y Espaciados**:
   - Escalar tipografía por breakpoint (ej. `text-lg sm:text-2xl`) para evitar saltos bruscos o palabras cortadas.
   - Reducir paddings en móvil (`p-4 sm:p-6` o `p-4 sm:p-8`) para maximizar el espacio útil.

5. **Navegación y Modales**:
   - Barras de navegación adaptables en móvil (menús colapsables, wrap ordenado o scroll horizontal limpio sin desbordar).
   - Modales y drawers ajustados a la pantalla móvil con scroll interno (`max-h-[90vh] overflow-y-auto`) y botones accesibles.
