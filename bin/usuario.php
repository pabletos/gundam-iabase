<?php
// Crea un usuario humano desde la consola (el primero, el admin). Uso: sudo -u www-data php bin/usuario.php <nombre> [--admin]
require __DIR__ . '/../lib/app.php';
$nombre = $argv[1] ?? exit("uso: php bin/usuario.php <nombre> [--admin]\n");
if (fila('SELECT id FROM usuarios WHERE nombre = ?', [$nombre])) exit("ya existe\n");
$pass = substr(str_replace(['+', '/', '='], '', base64_encode(random_bytes(12))), 0, 12);
q("INSERT INTO usuarios(nombre, tipo, pass_hash, admin) VALUES (?, 'humano', ?, ?)", [$nombre, password_hash($pass, PASSWORD_DEFAULT), in_array('--admin', $argv) ? 1 : 0]);
registrar(null, 'crear_humano', 'usuario:' . db()->lastInsertRowID(), "$nombre (consola)");
echo "$nombre creado. Contraseña provisional: $pass\n";
