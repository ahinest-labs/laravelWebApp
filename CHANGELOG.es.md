# Laravel Web App — Historial de cambios

[English](CHANGELOG.md) | [Español](CHANGELOG.es.md)

## 2.0.0 - 2026-12-19

### Cambios incompatibles

- El nombre del paquete de Composer cambia de `edwinylil1/laravelwebapp` a `ahinest/laravelwebapp`. Composer obtiene la versión de Git. La sustitución usa `self.version`, por lo que se debe cambiar expresamente cualquier requisito 1.x.
- Se requiere PHP `^8.1` y Laravel 10, 11, 12 o 13, respetando el mínimo de PHP de cada rama del framework.
- Los valores inválidos en campos conocidos y los datos incompatibles con JSON impiden generar el manifiesto. Las extensiones públicas van en `manifest.custom`. El Worker usa un aviso público independiente y deja de almacenar páginas y recursos compilados de la aplicación.

Seguir la [guía de actualización](README.es.md#actualización-desde-100) para integrar los cambios en archivos publicados y regenerar el manifiesto estático.

### Novedades

- Se añadió el HTML sin conexión autocontenido y un aviso integrado cuando el almacenamiento no está disponible.
- Se incorporaron pruebas de integración con un consumidor Composer de producción, arranques con caché, fallos del sistema de archivos, Node y Chromium, además de flujos de CI principal e histórico separados.

### Cambios

- La configuración se carga antes de las rutas y completa claves ausentes sin mezclar listas. El middleware raíz tiene prioridad sobre la opción histórica del manifiesto.
- Blade selecciona iconos de forma determinista y admite colecciones parciales o vacías. Las URL de aplicación y los recursos incluidos siguen la base de instalación independientemente del CDN de recursos compilados.
- La distribución excluye archivos privados, infraestructura de desarrollo y resultados locales. Se mantienen el namespace PHP, el descubrimiento, las etiquetas de publicación y los archivos históricos del módulo.

### Correcciones

- Se evitaron rutas duplicadas y directorios de vistas ausentes al generar cachés. Se conserva el despliegue con Artisan después del arranque HTTP.
- Se corrigieron la detección MIME, los accesos directos sin icono y el PNG de 96 × 96. Los errores dinámicos devuelven JSON genérico con estado 500.
- El despliegue comprueba la codificación y escritura completa antes de renombrar un temporal cerrado. Si falla, conserva el archivo anterior.

### Seguridad

- Se limitaron los campos públicos y se validan las sobrescrituras de `custom`, los datos anidados, el origen de navegación y el ámbito del manifiesto.
- El Worker solo almacena un documento público sin conexión. Durante la activación retira únicamente versiones anteriores de la caché del paquete en su ámbito.
- Se aislaron las excepciones de compatibilidad para versiones concretas de Laravel 10, Laravel 11 y Carbon. Las auditorías muestran los avisos conocidos y rechazan los nuevos.

## [1.0.0](https://github.com/ahinest-labs/laravelWebApp/tree/1.0.0)

Primera versión estable bajo `edwinylil1/laravelwebapp` con ruta y comando del manifiesto, directiva Blade, imágenes publicables, ruta sin conexión y Service Worker.
