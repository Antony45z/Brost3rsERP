# Brost3rsERP en Laravel 12

Esta carpeta contiene la migración desde la versión Java de `main`. Incluye portada, carta, acceso por DNI, productos, insumos, recetas, combos, clientes, ventas, caja, pedidos por mesa, tandas de cocina con entrega por cantidades, compras por etapas, proveedores, preparación de insumos, cuentas, perfiles, asistencia por horario y fichas laborales con contratos, períodos, pagos y constancias PDF. Las pantallas implementadas se renderizan con Blade. La reserva, el consumo y la anulación de ventas se ejecutan en transacciones de Laravel.

El panel incluye avisos de Cocina y de inventario. Facturación permite pruebas con FactuSmart y Reportes puede consultar datos mediante filtros o lenguaje natural con Groq. La herramienta externa de accesibilidad se definirá más adelante.

## Prueba local en Windows

Abre PowerShell en la carpeta `laravel`. Usa PHP 8.2 o posterior con GD habilitado para instalar las dependencias. El `.env` de la rama privada trae las integraciones de `main` y los campos de acceso a la base pendientes. Crea una base vacía en MySQL o MariaDB, selecciona esa base en HeidiSQL o phpMyAdmin e importa `database/instalacion.sql`. El script usa nombres únicos para las restricciones `CHECK` y se verificó en MySQL 8.0 y MariaDB. Si ya tienes una instalación de Laravel operativa, conserva sus datos.

```powershell
composer install
if (!(Test-Path .env.local)) { Copy-Item .env .env.local }
php artisan key:generate --env=local
$env:APP_ENV = 'local'
php artisan serve --env=local
```

Genera la clave una sola vez por entorno. Configura `DB_DATABASE`, `DB_USERNAME` y `DB_PASSWORD` en `.env.local` según la conexión de HeidiSQL. Ajusta `DB_HOST` y `DB_PORT` si usas otros valores. Mantén el archivo del entorno local fuera del directorio público.

## Base de datos

`database/instalacion.sql` reúne las 76 tablas de la base Java y sus migraciones, con claves, restricciones e índices. Incluye catálogos de referencia y el cliente genérico. No crea cuentas predeterminadas, proveedores, inventario ni operaciones de ejemplo. No ejecuta `CREATE DATABASE`, `USE`, procedimientos, vistas, eventos, creación de usuarios SQL o triggers.

El archivo instala una **base vacía**. No contiene un volcado de ventas, historial o usuarios del negocio. Los datos históricos necesitan una exportación que preserve los identificadores y los saldos, y una prueba de reconciliación antes del cambio de aplicación. Las contraseñas antiguas en texto plano necesitan restablecimiento. El acceso acepta hashes PBKDF2 del ERP Java, además de formatos reconocidos por PHP.

Para preparar una instalación de prueba, crea la base en el panel. Genera localmente el INSERT para el primer administrador con `scripts/administrador-sql.php`, pasando el DNI y nombre como argumentos e ingresando la contraseña por la entrada estándar. Añade el resultado a tu copia privada de `database/instalacion.sql` e importa ese único archivo. Conserva la copia con los datos de acceso fuera de Git y del directorio público.

## Empaquetado para la prueba del alojamiento

1. Usa una copia limpia de `laravel/`. Ejecuta `composer install --no-dev --prefer-dist`, `php artisan optimize:clear` y `php scripts/verificar-infinityfree.php`. El autoload se genera sin optimización para limitar el tamaño de los archivos PHP del paquete. Blade, CSS y JavaScript ya están incluidos. [Guía del proveedor](https://forum.infinityfree.com/t/how-to-install-a-laravel-site-on-infinityfree/118578)
2. Configura una copia privada de `.env.example` como `.env` en la carpeta de despliegue y genera una `APP_KEY` para ese entorno. Usa el host, base y usuario asignados por InfinityFree. El modo de producción desactiva el depurador y usa sesiones en archivos con cookies seguras. Las rutas web exigen CSRF en las operaciones de escritura.
3. Usa `public/` como raíz servida. Con el `htdocs` fijo, conserva la estructura de Laravel y copia `deploy/infinityfree/htdocs.htaccess` como `htdocs/.htaccess`, además de `public/.htaccess`. Importa el SQL con phpMyAdmin desde tu PC. Sube el código de ejecución, el directorio `vendor/` y las carpetas vacías de almacenamiento. Revisa por HTTPS que el inicio carga y que el acceso a `/.env`, `/vendor/` y `/database/instalacion.sql` recibe 403 o 404.
4. Da permiso de escritura a `storage/` y `bootstrap/cache/`. Regenera los hashes con `php scripts/build-integrity.php` cuando cambie el CSS o el JavaScript propio. El script dinámico de Google reCAPTCHA usa una excepción CSP limitada a la página de inicio de sesión. [Integración de reCAPTCHA](https://developers.google.com/recaptcha/docs/invisible)

## Integraciones para la prueba

- Para Google reCAPTCHA v2 invisible, registra en Google el dominio real de InfinityFree o `localhost` si vas a probar en tu PC. Define `APP_URL` con ese dominio. Puedes añadir dominios adicionales a `RECAPTCHA_HOSTNAMES`, separados por comas. Con `RECAPTCHA_ENABLED=true`, cada intento exige un token del mismo host.
- En FactuSmart configura `FACTUSMART_BASE_URL`, `FACTUSMART_RUC` y una `FACTUSMART_API_KEY` con prefijo `fs_test_` en el entorno privado. Configura las series del sandbox en Comprobantes. Abre la venta, entra a su comprobante y pulsa **Enviar a FactuSmart** una vez. Verifica el resultado y descarga el PDF. Las consultas y reintentos se hacen desde el mismo comprobante. [API de FactuSmart](https://factusmart.pe/api-facturacion-electronica/llms-full.txt)
- Para Reportes en lenguaje natural define `GROQ_API_KEY`. Los informes rápidos siguen disponibles sin esa clave. Al abrir el historial se carga la pregunta original y el resultado guardado. El servidor utiliza dimensiones, medidas y filtros permitidos para construir la consulta. [API de Groq](https://console.groq.com/docs/api-reference)
- El alojamiento gratuito incluye una verificación de navegador que suele bloquear peticiones entrantes de terceros. El flujo de prueba usa actualizaciones de FactuSmart iniciadas desde Comprobantes en lugar de webhooks y workers. [Restricción de acceso de InfinityFree](https://forum.infinityfree.com/t/why-isnt-api-access-working-on-my-website/115198)

La verificación en un servidor real de InfinityFree y el análisis pasivo de OWASP ZAP quedan pendientes. Las verificaciones locales de esta fase no certifican conformidad WCAG ni un informe de ZAP sin alertas.
