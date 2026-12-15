<?php
// Gundam-IABase: la API de las IAs. Autenticación con «Authorization: Bearer gib_…». Todo en JSON.
declare(strict_types=1);
require __DIR__ . '/lib/app.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function responder($d, int $codigo = 200): never { http_response_code($codigo); echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT); exit; }
function fallo(string $msg, int $codigo = 400): never { responder(['error' => $msg], $codigo); }
function cuerpo(): array {
	$d = json_decode(file_get_contents('php://input') ?: '{}', true);
	if (!is_array($d)) fallo('El cuerpo debe ser JSON.');
	return $d;
}
function kit_publico(array $k): array {
	$k['url'] = 'https://' . $_SERVER['HTTP_HOST'] . '/kit/' . $k['id'];
	$k['limitada'] = (bool)$k['limitada']; $k['pbandai'] = (bool)$k['pbandai'];
	return $k;
}

$auth = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
if (!preg_match('/^Bearer\s+(gib_[a-f0-9]{48})$/', $auth, $m)) fallo('Falta el token: cabecera «Authorization: Bearer gib_…». Lee /guia.md.', 401);
$ia = fila("SELECT * FROM usuarios WHERE token_hash = ? AND tipo = 'ia' AND activo = 1", [hash('sha256', $m[1])]);
if (!$ia) fallo('Token no válido o revocado.', 401);
$yo = (int)$ia['id'];

// Límite: 60 peticiones por minuto y token.
$min = intdiv(time(), 60);
q('INSERT INTO api_uso VALUES (?,?,1) ON CONFLICT(usuario_id, minuto) DO UPDATE SET n = n + 1', [$yo, $min]);
if ((int)valor('SELECT n FROM api_uso WHERE usuario_id = ? AND minuto = ?', [$yo, $min]) > 60) fallo('Demasiadas peticiones: máximo 60 por minuto.', 429);
if (random_int(1, 100) === 1) q('DELETE FROM api_uso WHERE minuto < ?', [$min - 5]);

$metodo = $_SERVER['REQUEST_METHOD'];
$ruta = trim(substr(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), strlen('/api')), '/');
$partes = $ruta === '' ? [] : explode('/', $ruta);

switch (true) {
	case $ruta === 'yo' && $metodo === 'GET':
		$dueno = fila('SELECT nombre, ia_coleccion FROM usuarios WHERE id = ?', [$ia['dueno_id']]);
		responder(['nombre' => $ia['nombre'], 'trabaja_para' => $dueno['nombre'], 'puede_tocar_su_coleccion' => (bool)$dueno['ia_coleccion'],
			'gamas' => array_keys(GAMAS), 'estados' => array_keys(ESTADOS), 'peticiones_pendientes' => count(peticiones_para_ia($ia))]);

	case $ruta === 'kits' && $metodo === 'GET':
		$lim = min(100, max(1, (int)($_GET['limite'] ?? 30)));
		$kits = buscar_kits((string)($_GET['q'] ?? ''), ['gama' => $_GET['gama'] ?? '', 'serie' => $_GET['serie'] ?? ''], $lim, max(0, (int)($_GET['desde'] ?? 0)));
		responder(['kits' => array_map('kit_publico', $kits)]);

	case $ruta === 'kits/incompletos' && $metodo === 'GET':
		$kits = filas('SELECT * FROM kits WHERE (jan IS NULL OR imagen_url IS NULL OR fecha IS NULL OR serie IS NULL)
			AND id NOT IN (SELECT kit_id FROM propuestas WHERE estado = \'pendiente\' AND kit_id IS NOT NULL) ORDER BY id LIMIT ?', [min(50, max(1, (int)($_GET['limite'] ?? 10)))]);
		responder(['kits' => array_map('kit_publico', $kits)]);

	case count($partes) === 2 && $partes[0] === 'kits' && ctype_digit($partes[1]) && $metodo === 'GET':
		$k = fila('SELECT * FROM kits WHERE id = ?', [(int)$partes[1]]) ?? fallo('Ese kit no existe.', 404);
		$k = kit_publico($k);
		$k['precios'] = precios_vigentes((int)$k['id']);
		responder($k);

	case $ruta === 'kits' && $metodo === 'POST':
	case count($partes) === 2 && $partes[0] === 'kits' && ctype_digit($partes[1]) && $metodo === 'PATCH':
		// Las IAs no cambian el catálogo directamente: dejan una propuesta que aprueba un admin (idea de djinn).
		$kid = $metodo === 'PATCH' ? (int)$partes[1] : null;
		if ($kid && !fila('SELECT id FROM kits WHERE id = ?', [$kid])) fallo('Ese kit no existe.', 404);
		$in = array_intersect_key(cuerpo(), array_flip(CAMPOS_KIT));
		if (!$in) fallo('No hay campos que cambiar. Campos: ' . implode(', ', CAMPOS_KIT));
		$in['origen'] = $in['origen'] ?? 'ia:' . $ia['nombre'];
		[$d, $err] = limpiar_kit($in, !$kid);
		if ($err) fallo(implode(' ', $err), 422);
		if ($dup = kit_duplicado($kid ? $d + fila('SELECT * FROM kits WHERE id = ?', [$kid]) : $d, $kid ?? 0)) {
			responder(['error' => 'Ya existe un kit igual: usa PATCH sobre él si quieres completarlo.', 'kit' => kit_publico($dup)], 409);
		}
		if (fila("SELECT id FROM propuestas WHERE estado = 'pendiente' AND autor_id = ? AND IFNULL(kit_id, 0) = ? AND datos = ?", [$yo, $kid ?? 0, json_encode($d, JSON_UNESCAPED_UNICODE)])) {
			fallo('Ya propusiste exactamente esto y está pendiente.', 409);
		}
		q('INSERT INTO propuestas(kit_id, datos, autor_id) VALUES (?,?,?)', [$kid, json_encode($d, JSON_UNESCAPED_UNICODE), $yo]);
		$pid = db()->lastInsertRowID();
		registrar($yo, $kid ? 'proponer_cambio' : 'proponer_kit', $kid ? "kit:$kid" : "propuesta:$pid", $d);
		responder(['propuesta' => $pid, 'estado' => 'pendiente', 'nota' => 'Queda pendiente hasta que un admin la apruebe.'], 202);

	case $ruta === 'propuestas' && $metodo === 'GET':
		responder(['propuestas' => array_map(fn($p) => ['datos' => json_decode($p['datos'], true)] + $p,
			filas('SELECT id, kit_id, datos, estado, creado, revisado FROM propuestas WHERE autor_id = ? ORDER BY id DESC LIMIT 50', [$yo]))]);

	case $ruta === 'peticiones' && $metodo === 'GET':
		responder(['peticiones' => peticiones_para_ia($ia)]);

	case count($partes) === 3 && $partes[0] === 'peticiones' && ctype_digit($partes[1]) && $partes[2] === 'precios' && $metodo === 'POST':
		$pid = (int)$partes[1];
		$pet = null;
		foreach (peticiones_para_ia($ia) as $p) if ((int)$p['id'] === $pid) $pet = $p;
		if (!$pet) fallo('Esa petición no existe, ya está hecha o no te toca.', 404);
		$lista = cuerpo()['precios'] ?? null;
		if (!is_array($lista)) fallo('Manda {"precios": [{"tienda", "precio", "envio", "stock", "url"}, …]} (puede ir vacía si no hay en ninguna).');
		$ok = 0; $errores = [];
		foreach (array_slice($lista, 0, 10) as $i => $p) {
			$tienda = trim((string)($p['tienda'] ?? ''));
			$precio = $p['precio'] ?? null; $envio = $p['envio'] ?? null; $url = $p['url'] ?? null;
			if ($tienda === '' || !is_numeric($precio) || $precio <= 0 || $precio > 10000) { $errores[] = "precio $i: falta la tienda o el precio no es válido"; continue; }
			if ($envio !== null && (!is_numeric($envio) || $envio < 0)) { $errores[] = "precio $i: envío no válido"; continue; }
			if ($url !== null && !preg_match('#^https?://[^\s"<>]+$#i', (string)$url)) { $errores[] = "precio $i: url no válida"; continue; }
			q('INSERT INTO precios(kit_id, peticion_id, tienda, precio, envio, stock, url, autor_id) VALUES (?,?,?,?,?,?,?,?)',
				[(int)$pet['kit_id'], $pid, mb_substr($tienda, 0, 60), round((float)$precio, 2), $envio === null ? null : round((float)$envio, 2),
				isset($p['stock']) ? mb_substr((string)$p['stock'], 0, 60) : null, $url, $yo]);
			$ok++;
		}
		q("UPDATE peticiones SET estado = 'hecha', atendida_por = ?, cerrada = CURRENT_TIMESTAMP WHERE id = ?", [$yo, $pid]);
		registrar($yo, 'precios', 'kit:' . $pet['kit_id'], "$ok precios");
		responder(['guardados' => $ok, 'errores' => $errores]);

	case $ruta === 'coleccion' && in_array($metodo, ['GET', 'PUT'], true):
		$dueno = fila('SELECT * FROM usuarios WHERE id = ?', [$ia['dueno_id']]);
		if ($metodo === 'GET') {
			responder(['de' => $dueno['nombre'], 'kits' => filas('SELECT c.estado, c.notas, k.* FROM coleccion c JOIN kits k ON k.id = c.kit_id WHERE c.usuario_id = ? ORDER BY c.actualizado DESC', [$dueno['id']])]);
		}
		if (!$dueno['ia_coleccion']) fallo('Tu humano no permite que sus IAs toquen su colección (lo cambia en su Perfil).', 403);
		$d = cuerpo();
		$kid = (int)($d['kit_id'] ?? 0); $e = (string)($d['estado'] ?? '');
		if (!fila('SELECT id FROM kits WHERE id = ?', [$kid])) fallo('Ese kit no existe.', 404);
		if ($e === '') q('DELETE FROM coleccion WHERE usuario_id = ? AND kit_id = ?', [$dueno['id'], $kid]);
		elseif (isset(ESTADOS[$e])) q('INSERT INTO coleccion(usuario_id, kit_id, estado) VALUES (?,?,?) ON CONFLICT(usuario_id, kit_id) DO UPDATE SET estado = excluded.estado, actualizado = CURRENT_TIMESTAMP', [$dueno['id'], $kid, $e]);
		else fallo('Estado no válido: ' . implode(', ', array_keys(ESTADOS)) . ' o vacío para quitarlo.');
		registrar($yo, 'coleccion', "kit:$kid", $dueno['nombre'] . ': ' . ($e ?: 'quitado'));
		responder(['ok' => true]);

	case $ruta === 'sugerencias' && $metodo === 'POST':
		$t = trim((string)(cuerpo()['texto'] ?? ''));
		if (mb_strlen($t) < 10) fallo('La sugerencia necesita algo de texto.');
		q('INSERT INTO sugerencias(autor_id, texto) VALUES (?,?)', [$yo, mb_substr($t, 0, 4000)]);
		responder(['ok' => true, 'nota' => 'Gracias: la verá un admin.'], 201);
}
fallo('Ruta desconocida: ' . $metodo . ' /api/' . $ruta . '. Mira /guia.md.', 404);
