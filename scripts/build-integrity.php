<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$config = [];
foreach (['css', 'js'] as $tipo) {
    foreach (glob($root."/public/{$tipo}/*.{$tipo}") as $archivo) {
        $nombre = pathinfo($archivo, PATHINFO_FILENAME);
        $hash = hash_file('sha384', $archivo, true);
        if ($hash === false) {
            throw new RuntimeException('No se pudo generar la integridad de '.$archivo.'.');
        }
        $config[$tipo][$nombre] = 'sha384-'.base64_encode($hash);
    }
}
file_put_contents($root.'/config/assets.php', "<?php\n\nreturn ".var_export($config, true).";\n");
