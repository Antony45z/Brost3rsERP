# Brost3rsERP

ERP de brostería con Laravel 12, vistas Blade y MySQL o MariaDB. La aplicación está en la raíz de esta rama.

## Ejecutar en local

Abre en tu editor la carpeta que contiene `artisan` y `composer.json`. Necesitas PHP 8.2 o posterior con la extensión GD habilitada, Composer y acceso a tu base de datos.

1. Conserva tu `.env` local. Si vienes del diseño anterior, usa la configuración que tenías en `laravel/.env` y colócala en la raíz de tu copia. Mantén tu `APP_KEY` y las variables `DB_*`.
2. Para una base nueva, importa [el script de instalación](database/instalacion.sql). Si tu base ya funciona con el ERP en Laravel, sigue usando esa base.
3. Desde la raíz, ejecuta:

```bash
composer install
php artisan optimize:clear
php artisan serve
```

Abre <http://127.0.0.1:8000>. Composer instala `vendor/` en la raíz. Los estilos y scripts de la aplicación se distribuyen en `public/`.

## Despliegue

Consulta la [guía de InfinityFree](docs/INFINITYFREE.md) para preparar los archivos públicos y configurar el servidor.
