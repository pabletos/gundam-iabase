<?php
// Busca imagen a los kits que no la tienen (sin enlace ni foto propia). Uso: sudo -u www-data php bin/imagenes.php [máximo=20]
// Hace una pausa entre kits para no abusar de las fuentes; los que no se encuentran se quedan como estaban.
require __DIR__ . '/../lib/app.php';
require __DIR__ . '/../lib/imagenes.php';
$max = max(1, (int)($argv[1] ?? 20));
$kits = filas("SELECT id, nombre, gama FROM kits k WHERE (imagen_url IS NULL OR imagen_url = '') AND NOT EXISTS (SELECT 1 FROM fotos f WHERE f.kit_id = k.id) ORDER BY id LIMIT ?", [$max]);
$ia = valor("SELECT id FROM usuarios WHERE admin = 1 ORDER BY id LIMIT 1") ?: 1;
$bien = 0;
foreach ($kits as $k) {
	$f = completar_imagen((int)$k['id'], (int)$ia);
	echo str_pad("{$k['gama']} {$k['nombre']}", 48), $f ? "✓ $f" : '—', "\n";
	$bien += $f ? 1 : 0;
	sleep(2);
}
echo "$bien de " . count($kits) . " con imagen.\n";
