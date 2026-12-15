<?php
// Dibuja con GD los iconos PNG de la app (los mismos trazos que assets/icono.svg). Uso: php bin/iconos.php
foreach ([192, 512] as $t) {
	$k = $t / 64;
	$im = imagecreatetruecolor($t, $t);
	imagesavealpha($im, true);
	$c = fn($hex) => imagecolorallocate($im, ...sscanf($hex, '%02x%02x%02x'));
	imagefill($im, 0, 0, $c('14161c'));
	$p = fn(array $pts) => array_map(fn($v) => (int)round($v * $k), $pts);
	imagefilledpolygon($im, $p([32, 40, 10, 12, 18, 12, 32, 30, 46, 12, 54, 12]), $c('f6c400'));
	$r = fn($x, $y, $w, $h, $col) => imagefilledrectangle($im, (int)($x * $k), (int)($y * $k), (int)(($x + $w) * $k), (int)(($y + $h) * $k), $c($col));
	$r(26, 34, 12, 18, 'f5f6f8'); $r(29, 38, 6, 3, 'd92d2d'); $r(22, 44, 4, 8, '1d4ed8'); $r(38, 44, 4, 8, '1d4ed8');
	imagepng($im, __DIR__ . "/../assets/icono-$t.png");
}
echo "ok\n";
