# Pruebas de integración de Laravel Web App

Ejecutar desde la raíz con PHP CLI y Composer en PATH. La suite combina pruebas de Testbench con un consumidor de producción instalado por Composer. Requiere acceso a las distribuciones y los metadatos de Composer. Cada aplicación usa un directorio aleatorio en `.phpunit.cache/`. El lock de desarrollo, las instalaciones y los resultados quedan fuera de Git.

```sh
composer install
composer check-platform-reqs
composer audit --locked
composer test
php Tests/diagnose.php
```

Para guardar JUnit usar `php vendor/bin/phpunit --log-junit .phpunit.cache/results.xml`. Para limitar la ejecución al consumidor usar `php vendor/bin/phpunit --filter ConsumerTest`. El diagnóstico se ejecuta por separado y devuelve un código distinto de cero cuando un caso produce una excepción.

## Combinaciones

Cada fila necesita un intérprete real, un directorio limpio y su propio árbol de dependencias. La caché de descargas se puede compartir. Los flujos `tests.yml` y `tests-legacy.yml` usan Composer 2.11.4 y las mismas comprobaciones que las ejecuciones locales.

| Laravel | PHP en Linux | Testbench | PHPUnit |
| --- | --- | --- | --- |
| 10.x | 8.1, 8.2, 8.3 | 8.x | 10.5.x |
| 11.x | 8.2, 8.3, 8.4 | 9.x | 11.5.x |
| 12.x | 8.2, 8.3, 8.4, 8.5 | 10.x | 11.5.x |
| 13.x | 8.3, 8.4, 8.5 | 11.x | 12.5.x |

Ejemplo en Bash para Laravel 12 y PHP 8.3. La misma fila se ejecuta en Windows para comprobar el atributo de solo lectura. En Linux solo se omite ese caso.

```bash
composer validate --strict
php Tests/matrix.php prepare 12 8.3
COMPOSER=composer.matrix.json composer update --no-interaction --prefer-dist --no-progress --no-scripts --no-plugins
COMPOSER=composer.matrix.json composer check-platform-reqs
php Tests/matrix.php check 12 8.3
php vendor/bin/phpunit --do-not-cache-result --log-junit .phpunit.cache/suite.xml --display-skipped
```

`Tests/matrix.php` comprueba las versiones instaladas. `Tests/Compatibility.php` limita las excepciones de resolución a los identificadores revisados para Laravel 10.50.5 o 11.57.2 y Carbon 2.73.0 en Laravel 10. Se fijan las versiones exactas en los proyectos de prueba. Los identificadores permanecen visibles en `composer audit --locked`. La misma validación se ejecuta en el consumidor y conserva los dos informes y versiones en `.phpunit.cache/`. Un fallo de auditoría, versión imprevista o aviso adicional interrumpe la comprobación.

Los problemas conocidos incluyen inyección, exposición de datos y denegación de servicio. Consultar las referencias del informe de cada lock. Ahinest Labs debe revisar las excepciones al actualizar la matriz y retirarlas al disponer de versiones corregidas o al dejar de probar la rama. Nunca trasladarlas al manifiesto distribuido ni a una aplicación. El flujo de Laravel 10 es manual y semanal.

## Contratos y regresiones

- Testbench registra el proveedor explícitamente. Comprueba el manifiesto, sus traducciones y la precedencia de `custom`, el escape de atributos y la evaluación de la configuración al ejecutar Blade. Las pruebas de consola verifican publicación, conservación de archivos personalizados y generación y sobrescritura del JSON.
- `ConfigurationTest` escribe el archivo del consumidor antes del registro de proveedores. Los valores ausentes se completan en la raíz y dentro de `manifest`. Cada colección explícita sustituye la correspondiente completa, incluso si está vacía. Se comprueba que las rutas comparten la primera opción disponible entre `middleware`, `manifest.middleware` y `['web']`.
- `ConsumerTest` instala una copia local con un repositorio `path`, sin enlaces ni dependencias de desarrollo. Asigna `2.0.0` a `ahinest/laravelwebapp` solo en `options.versions` del repositorio. Requiere la versión de Laravel de la fila. Verifica el lock, el autoload PSR-4, el manifiesto instalado y la procedencia del proveedor y el framework. El consumidor usa su propio autoload y el descubrimiento automático. También compara el JSON estático con el dinámico. El arranque de Laravel 10 incluye sus kernels y configuración en `Fixtures/legacy`.
- Cada escenario del consumidor usa sus propias rutas de configuración, almacenamiento y cachés. El comando y la comprobación HTTP se ejecutan en procesos PHP diferentes. Al probar middleware se altera el archivo de configuración después de generar la caché. El resultado debe seguir reflejando el middleware guardado en ambas rutas.
- Para las vistas se prueba sin publicar, con publicación real y con una vista personalizada. Se comprueba la existencia del archivo compilado antes de renderizar, se ejecuta ese archivo y se compara con el HTML de la vista resuelta por nombre. Se informa por separado si la segunda resolución puede reutilizar la compilación.

## Manifiesto y metadatos

Solo se publican directamente las claves conocidas de `manifest` que usa el servicio, incluido `scope`. Las claves internas adicionales quedan fuera del documento. Para publicar extensiones, declararlas en `manifest.custom`. Los nombres `middleware` y `custom` quedan reservados incluso dentro de las extensiones.

La validación rechaza ciclos y funciones anónimas en listas, arrays, propiedades públicas y datos devueltos por `JsonSerializable`. Se permiten referencias compartidas sin ciclos. Los serializadores deben devolver datos estables porque el servicio valida su salida y después HTTP o Artisan vuelve a codificar el manifiesto.

El servicio aplica `custom` por clave completa y valida el resultado antes de entregarlo a Blade, HTTP y Artisan. Tanto `icons` como `shortcuts` y `splash` admiten listas vacías explícitas. Las extensiones deben poder codificarse como JSON. Se traducen `name`, `short_name` y `description`, incluida la descripción de `custom`. La validación cubre los campos que interpreta el paquete, con comprobación sintáctica de idioma y colores. No equivale a un validador completo de CSS o del estándar de manifiestos.

### URL de la instalación

- En HTTP se usa la raíz de Laravel y en consola se debe configurar `APP_URL` con el origen y subdirectorio reales. En una aplicación situada en `https://webapp.test/shop`, tanto `catalogue` como `/catalogue` apuntan a `/shop/catalogue`. Una ruta que ya incluye `/shop/` conserva ese prefijo una sola vez. Las páginas anidadas y `ASSET_URL` no participan en la resolución.
- `start_url` se publica como URL absoluta. Los destinos de los accesos directos y `scope` relativos se publican desde la raíz del servidor con el prefijo de la aplicación. Las URL absolutas de navegación deben coincidir en esquema HTTP o HTTPS, servidor y puerto efectivo. Se rechazan credenciales, barras inversas y referencias de navegación que empiezan por `//`. Un `custom.scope` explícito debe abarcar el inicio y cada acceso directo después de resolver los segmentos de ruta. Se compara por directorios, de modo que `/shop` no incluye `/shopping`. El ámbito del Worker sigue dependiendo solo de la ubicación de su script.
- Los 19 recursos originales bajo `/images/icons/` se resuelven desde la instalación, también para el icono del acceso directo. Una imagen personalizada `brand/logo.svg` se convierte en `/shop/brand/logo.svg`. Una ruta personalizada `/shared/logo.svg` conserva la raíz del servidor y una URL explícita de un CDN se conserva. No se descargan imágenes ni se exige que existan en el disco local.

### Imágenes, accesos directos y bundles

Los iconos históricos admiten `path` y dimensiones en la clave o en `sizes`. También se admiten descriptores con `src`. Los tamaños explícitos aceptan `any` o pares positivos como `72x72 96x96`. Los propósitos admitidos son `any`, `maskable` y `monochrome`. Si falta `type`, se consulta la extensión de la ruta sin parámetros ni fragmentos. Si se desconoce, se omite. Los accesos directos requieren `name` y `url`, aceptan el descriptor histórico de icono o una lista y omiten `icons` cuando no hay recursos.

La vista elige un icono de uso general si existe y prioriza tamaños escalables o el mayor cuadrado, con desempate por URL. Solo enlaza pantallas de inicio configuradas para las resoluciones conocidas. Para adoptar los cambios, revisar la copia publicada de la vista y del PNG de 96 × 96 antes de actualizarlas. La publicación sin `--force` conserva copias existentes.

`BladeTest` comprueba la directiva sin bundles y con manifiestos mínimos de Vite y Mix escritos en el directorio temporal. Laravel resuelve `@vite` y `mix()` en la plantilla del consumidor, que conserva la responsabilidad de compilar y servir sus recursos. La prueba no ejecuta compiladores ni descarga bundles.

### Generación estática

`php artisan webapp:manifest-deploy` codifica el JSON antes de crear un temporal exclusivo junto al destino. Comprueba los bytes escritos, vacía el búfer y cierra antes de renombrar. La operación requiere permisos para crear y renombrar archivos en el directorio público. Los errores devuelven un código distinto de cero. No hay borrado previo del manifiesto ni copia de respaldo sobre el destino. Un `public/manifest.json` físico puede tener prioridad sobre la ruta de Laravel según el servidor web. Regenerarlo cuando cambien configuración, URL base o traducciones. El archivo fija el idioma de la generación.

La ruta dinámica conserva `application/json` y devuelve un error genérico con estado 500 si falla la generación. `HttpTest` compara el documento con la salida estática bajo el mismo contexto. `HttpArtisanTest` mantiene la comprobación en un proceso nuevo con contexto HTTP. `ConsoleTest` usa archivos reales para la primera escritura, reemplazo, destino ocupado por un directorio y atributo de solo lectura en Windows. Las pruebas de escritura corta, escritura fallida y renombrado fallido simulan únicamente esa operación y comprueban el archivo anterior y la limpieza en disco.

Para repetir la comprobación acotada de la fase 5 con las dependencias instaladas, ejecutar en PowerShell desde la raíz.

```powershell
php vendor/bin/phpunit --do-not-cache-result Tests/ManifestTest.php Tests/ConfigurationTest.php Tests/BladeTest.php Tests/CustomViewTest.php Tests/HttpTest.php Tests/ConsoleTest.php Tests/HttpArtisanTest.php
npm test
$env:PLAYWRIGHT_BROWSERS_PATH = '0'
npm run test:browser -- --grep 'dos ámbitos' --reporter=list --output=.phpunit.cache/phase5/chromium
```

## Diagnósticos

`php Tests/diagnose.php` ejecuta cada caso en un proceso separado y continúa después de las excepciones. Para repetir uno usar, por ejemplo, `php Tests/diagnose.php views-mixed`.

| Caso | Integración y limitación de Windows |
| --- | --- |
| `middleware` | La clave histórica con `auth` protege las rutas cuando falta la clave raíz. |
| `partial` | El nombre local se conserva junto con los ocho iconos predeterminados. |
| `views-mixed` | La combinación de separadores de Windows ya permite ejecutar `view:cache` sin publicar vistas. |
| `views` y `views-control` | Con y sin el proveedor, Windows genera claves diferentes para la ruta real y la obtenida por nombre. La vista se renderiza pero se genera otra compilación. |

### Regresiones corregidas en la fase 5

| Entrada | Antes | Resultado comprobado |
| --- | --- | --- |
| `shortcut` sin icono | Se emitía `"icons":[[]]`. | Se omite el campo opcional. |
| `encoding` con un byte UTF-8 inválido en `custom` | El comando devolvía 0 y truncaba el manifiesto a cero bytes. | Devuelve 1, conserva los bytes anteriores y no deja temporales. |
| `writing` con un directorio en `public/manifest.json` | Laravel lanzaba `ErrorException` en Windows. | Devuelve 1 con un mensaje de consola, conserva el directorio y no deja temporales. |

El diagnóstico termina correctamente cuando observa los fallos controlados previstos. La diferencia de claves de vistas en Windows se sigue mostrando por separado, incluso con el proveedor ausente.

## Service Worker y Chromium

La fase 4 usa el ejecutor nativo de Node para el control de flujo y Playwright con Chromium para el ciclo real del Worker. Ejecutar desde la raíz, con PHP y las dependencias de desarrollo de Composer disponibles. En PowerShell, para que Chromium se instale dentro de `node_modules`, conservar la variable durante ambas operaciones.

```powershell
npm ci
$env:PLAYWRIGHT_BROWSERS_PATH = '0'
npx playwright install chromium --only-shell
npm test
npm run test:browser
php vendor/bin/phpunit Tests/BladeTest.php Tests/CustomViewTest.php Tests/ConsoleTest.php Tests/HttpArtisanTest.php
```

`Tests/Worker/worker.test.mjs` evalúa el archivo distribuido con eventos y almacenamiento simulados. `browser.spec.mjs` sirve ese mismo archivo en la interfaz de bucle local con puerto asignado por el sistema. `render.php` compila y renderiza la directiva real de Blade en aplicaciones temporales con un CDN ficticio. El navegador usa un contexto nuevo por caso y un solo worker. La actualización cambia exclusivamente la constante de versión del script en memoria y el contenido del aviso servido. El informe JUnit de Chromium queda en `.cache/playwright/phase4-browser.xml`.

La prueba de control espera la activación y efectúa otra navegación. También deja un cliente abierto mientras la actualización espera, comprueba el aviso anterior y lo cierra para verificar la activación y la limpieza. La instalación del Worker en Chromium no acredita que la PWA pueda instalarse en un sistema operativo o dispositivo concreto.

### Política y límites

- Solo se interceptan navegaciones GET de documento del mismo origen y ámbito, sin `Authorization`. Se devuelve la respuesta de red, incluidos 404 y 500. El aviso solo interviene ante un fallo de red. Las cancelaciones, recursos, iframes, fetch/XHR y demás métodos quedan fuera del mecanismo de sustitución.
- Se excluyen las navegaciones con consulta para dejar pasar los formularios GET. Esto también afecta a enlaces con parámetros. Se excluye el segmento inicial `api` relativo al ámbito, por ejemplo `/tienda/api/productos`. Una URL arbitraria no identifica todas las API. Revisar los demás prefijos de cada aplicación antes del despliegue.
- El Worker no lee cookies ni guarda navegaciones. Solo intenta guardar `laravelwebapp-offline.html`, sin credenciales, redirecciones ni referencia de la página. Debe ser un HTML público estático con estado 200. Conservar la marca literal `<meta name="laravelwebapp-offline" content="public">`. Se descartan las respuestas privadas, no almacenables o variables salvo `Vary: Accept-Encoding`. Los navegadores pueden ocultar `Set-Cookie`. La marca ayuda a descartar respuestas dinámicas accidentales, pero es responsabilidad del servidor entregar contenido público sin datos personales, sesiones ni tokens.
- Si falta el archivo, se rechaza la respuesta o falla Cache Storage, el Worker dispone de un aviso mínimo integrado con estado 503. No se requieren bundles de Vite o Mix, imágenes ni la ruta dinámica `/offline`.

### Adopción por el consumidor

1. Respaldar y comparar las personalizaciones. Publicar los recursos ausentes con `php artisan vendor:publish --provider="LaravelWebApp\Providers\LaravelWebAppServiceProvider" --tag=serviceworker`. Sin `--force`, los archivos existentes se conservan. Integrar manualmente el script actualizado si ya existe y revisar el bloque de registro de la vista publicada `resources/views/vendor/laravelwebapp/meta.blade.php`. Renovar las vistas compiladas del consumidor si corresponde.
2. Mantener `serviceworker.js` y `laravelwebapp-offline.html` juntos en la base pública real. El registro usa el origen de Laravel y el directorio del script, independiente de la página, de `ASSET_URL` y de `manifest.start_url`. Usar HTTPS o localhost y comprobar que la política de scripts permita el registro. Un registro de otro script en el mismo ámbito se respeta.
3. Personalizar el aviso persistente editando el HTML estático autocontenido. La vista Blade `laravelwebapp::offline` sigue atendiendo `/offline` con el layout del consumidor y no se precarga.
4. Incrementar el entero `CACHE_VERSION` al cambiar el HTML o la política de almacenamiento. Publicar el HTML antes del Worker y conservar estable la URL del script. El navegador activa la nueva versión cuando dejan de existir clientes de la anterior. Solo se retiran versiones numéricas anteriores del mismo prefijo y ámbito.
5. Inventariar registros históricos con ámbito relativo y cachés `webapp-*` antes de cualquier retirada manual. No se puede acreditar su pertenencia a una aplicación por el nombre. El Worker no las lee ni las elimina. La separación por nombre evita interferencias accidentales y no constituye aislamiento de seguridad entre aplicaciones bajo el mismo origen.
