<?php
// Para probar en local sin Apache: php -S 127.0.0.1:8000 bin/router.php (imita el .htaccess).
$ruta = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (preg_match('#^/(lib|bin|\.)#', $ruta)) { http_response_code(403); exit; }
$archivo = __DIR__ . '/..' . $ruta;
if ($ruta !== '/' && is_file($archivo) && !str_ends_with($ruta, '.php')) return false;
chdir(__DIR__ . '/..');
require preg_match('#^/api(/|$)#', $ruta) ? __DIR__ . '/../api.php' : __DIR__ . '/../index.php';
