<?php
// Copia de la base en caliente con la API de backup de SQLite (con WAL no basta copiar el archivo; idea de Shodan).
// Guarda una por día en .data/copias y borra las de más de 14 días. Cron: 20 3 * * * php bin/backup.php
require __DIR__ . '/../lib/app.php';
$dir = RAIZ . '/.data/copias';
if (!is_dir($dir)) mkdir($dir, 0770, true);
$destino = new SQLite3("$dir/gunpla-" . date('Ymd') . '.db');
db()->backup($destino);
$destino->close();
foreach (glob("$dir/gunpla-*.db") as $f) if (filemtime($f) < time() - 14 * 86400) unlink($f);
