<?php

declare(strict_types=1);

require dirname(__DIR__).'/app/Domain/Acceso/Contrasena.php';

fwrite(STDERR, "DNI de 8 dígitos y nombre en los argumentos. Envía la contraseña por entrada estándar.\n");
if ($argc !== 3 || !preg_match('/\A[0-9]{8}\z/', $argv[1]) || mb_strlen(trim($argv[2])) < 1 || mb_strlen($argv[2]) > 100) {
    exit(1);
}
$password = rtrim((string) fgets(STDIN), "\r\n");
if (mb_strlen($password) < 12 || mb_strlen($password) > 128) {
    fwrite(STDERR, "La contraseña debe tener entre 12 y 128 caracteres.\n");
    exit(1);
}
$hash = App\Domain\Acceso\Contrasena::crear($password);
$name = bin2hex(trim($argv[2]));
echo "INSERT INTO usuarios (rol_id, nombre, numero_documento, password, activo) ";
echo "SELECT id, CONVERT(UNHEX('$name') USING utf8mb4), '$argv[1]', '$hash', 1 FROM roles WHERE nombre='admin';\n";
