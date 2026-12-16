<?php

declare(strict_types=1);

$raiz = dirname(__DIR__);
$errores = [];
if (PHP_VERSION_ID < 80200) {
    $errores[] = 'Se requiere PHP 8.2 o posterior.';
}
foreach (['curl', 'dom', 'fileinfo', 'gd', 'mbstring', 'openssl', 'pdo_mysql', 'session', 'zlib'] as $extension) {
    if (!extension_loaded($extension)) {
        $errores[] = "Falta la extensión {$extension}.";
    }
}
if (!is_file($raiz.'/vendor/autoload.php')) {
    $errores[] = 'Ejecuta composer install --no-dev --prefer-dist.';
}
foreach (['storage/framework/cache/data', 'storage/framework/sessions', 'storage/framework/views', 'storage/logs', 'bootstrap/cache'] as $carpeta) {
    if (!is_dir($raiz.'/'.$carpeta) || !is_writable($raiz.'/'.$carpeta)) {
        $errores[] = "Se requieren permisos de escritura en {$carpeta}.";
    }
}
foreach (['app', 'bootstrap', 'config', 'public', 'routes', 'vendor'] as $carpeta) {
    $ruta = $raiz.'/'.$carpeta;
    if (!is_dir($ruta)) {
        continue;
    }
    $archivos = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($ruta, FilesystemIterator::SKIP_DOTS));
    foreach ($archivos as $archivo) {
        if (!$archivo->isFile() || $archivo->isLink()) {
            continue;
        }
        $extension = strtolower($archivo->getExtension());
        $limite = $archivo->getFilename() === '.htaccess' ? 10000 : (in_array($extension, ['html', 'php', 'js'], true) ? 1000000 : 10000000);
        if ($archivo->getSize() > $limite) {
            $errores[] = 'Supera el máximo de carga: '.substr($archivo->getPathname(), strlen($raiz) + 1);
        }
    }
}
$recursos = require $raiz.'/config/assets.php';
foreach ($recursos as $grupo => $elementos) {
    foreach ($elementos as $nombre => $integridad) {
        $archivo = $raiz."/public/{$grupo}/{$nombre}.{$grupo}";
        if (!is_file($archivo) || 'sha384-'.base64_encode(hash_file('sha384', $archivo, true)) !== $integridad) {
            $errores[] = "Integrity no coincide para {$grupo}/{$nombre}.{$grupo}.";
        }
    }
}
if ($errores !== []) {
    foreach ($errores as $error) {
        fwrite(STDERR, $error.PHP_EOL);
    }
    exit(1);
}

echo "Verificación local aprobada: PHP, extensiones, permisos, tamaños de archivo e integridad de recursos.\n";
