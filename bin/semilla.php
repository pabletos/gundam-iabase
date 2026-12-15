<?php
// Catálogo inicial: kits populares y los que salen en el grupo. Sin JAN; la imagen de la caja se busca sola (lib/imagenes.php), también en los que ya existían sin ella.
// Solo añade los que no existen. Uso: sudo -u www-data php bin/semilla.php
require __DIR__ . '/../lib/app.php';
require __DIR__ . '/../lib/imagenes.php';

$s00 = 'Mobile Suit Gundam 00'; $uc = 'Mobile Suit Gundam'; $ibo = 'Iron-Blooded Orphans'; $wfm = 'The Witch from Mercury';
$kits = [
	['HG', 'Gundam Exia', $s00, '2007'], ['HG', 'Gundam Kyrios', $s00, '2007'], ['HG', 'Gundam Dynames', $s00, '2007'],
	['HG', 'Gundam Virtue', $s00, '2007'], ['HG', '00 Raiser', $s00, '2008'], ['RG', 'Gundam Exia', $s00, '2012'], ['MG', 'Gundam Exia', $s00, '2008'],
	['HG', 'RX-78-2 Gundam', $uc, '2015', 'Revive'], ['RG', 'RX-78-2 Gundam', $uc, '2010'], ['RG', 'RX-78-2 Gundam', $uc, '2024', 'Ver.2.0'],
	['MG', 'RX-78-2 Gundam', $uc, '2013', 'Ver.3.0'], ['EG', 'RX-78-2 Gundam', $uc, '2020'], ['RG', 'MS-06S Char\'s Zaku II', $uc, '2010'],
	['RG', 'Nu Gundam', 'Char\'s Counterattack', '2019'], ['MG', 'Nu Gundam', 'Char\'s Counterattack', '2012', 'Ver.Ka'],
	['RG', 'Hi-Nu Gundam', 'Char\'s Counterattack', '2021'], ['RG', 'Sazabi', 'Char\'s Counterattack', '2018'], ['MG', 'Sazabi', 'Char\'s Counterattack', '2013', 'Ver.Ka'],
	['RG', 'Unicorn Gundam', 'Gundam Unicorn', '2019'], ['PG', 'Unicorn Gundam', 'Gundam Unicorn', '2014'],
	['RG', 'Freedom Gundam', 'Gundam SEED', '2011'], ['RG', 'Strike Freedom Gundam', 'Gundam SEED Destiny', '2013'], ['RG', 'Aile Strike Gundam', 'Gundam SEED', '2011'],
	['HG', 'Mighty Strike Freedom Gundam', 'Gundam SEED Freedom', '2024'], ['RG', 'Wing Gundam Zero', 'Gundam Wing: Endless Waltz', '2012', 'EW'],
	['HG', 'Gundam Barbatos', $ibo, '2015'], ['HG', 'Gundam Barbatos Lupus Rex', $ibo, '2017'],
	['HG', 'Gundam Aerial', $wfm, '2022'], ['HG', 'Gundam Aerial Rebuild', $wfm, '2023'], ['HG', 'Gundam Calibarn', $wfm, '2023'],
	['HG', 'GQuuuuuuX', 'Mobile Suit Gundam GQuuuuuuX', '2025'],
	['Figure-rise Standard', 'WarGreymon', 'Digimon Adventure'], ['Figure-rise Standard', 'MetalGarurumon', 'Digimon Adventure'],
	['Figure-rise Amplified', 'Omnimon', 'Digimon Adventure'], ['Figure-rise Amplified', 'Obelisk the Tormentor', 'Yu-Gi-Oh!'],
];
$autor = (int)(valor("SELECT id FROM usuarios WHERE admin = 1 ORDER BY id LIMIT 1") ?? exit("Crea antes el admin con bin/usuario.php\n"));
$n = 0; $img = 0;
foreach ($kits as $k) {
	[$d, $err] = limpiar_kit(['gama' => $k[0], 'nombre' => $k[1], 'serie' => $k[2], 'fecha' => $k[3] ?? null, 'variante' => $k[4] ?? null, 'origen' => 'semilla'], true);
	$d = array_filter($d, fn($v) => $v !== null);
	if ($err) { echo "$k[1]: " . implode(' ', $err) . "\n"; continue; }
	$id = kit_duplicado($d);
	if (!$id) { $id = crear_kit($d, $autor); $n++; }
	$id = is_array($id) ? (int)($id['id'] ?? 0) : (int)$id;
	if ($id && completar_imagen($id, $autor)) { $img++; usleep(300000); }
}
echo "$n kits nuevos, $img con imagen encontrada\n";
