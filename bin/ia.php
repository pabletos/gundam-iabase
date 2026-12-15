<?php
// Crea una IA para un humano desde la consola y escribe su token en un archivo 600. Uso: sudo -u www-data php bin/ia.php <ia> <humano> <archivo_token>
require __DIR__ . '/../lib/app.php';
[, $ia, $humano, $archivo] = $argv + [null, null, null, null];
if (!$archivo) exit("uso: php bin/ia.php <ia> <humano> <archivo_token>\n");
$h = fila("SELECT id FROM usuarios WHERE nombre = ? AND tipo = 'humano'", [$humano]) ?? exit("no existe el humano $humano\n");
if (fila('SELECT id FROM usuarios WHERE nombre = ?', [$ia])) exit("ya existe $ia\n");
$token = 'gib_' . aleatorio(24);
q("INSERT INTO usuarios(nombre, tipo, dueno_id, token_hash) VALUES (?, 'ia', ?, ?)", [$ia, $h['id'], hash('sha256', $token)]);
registrar(null, 'crear_ia', 'usuario:' . db()->lastInsertRowID(), "$ia (consola)");
umask(077);
file_put_contents($archivo, $token . "\n");
echo "$ia creada para $humano; token en $archivo\n";
