<?php
// Imágenes automáticas: al añadir un kit se busca solo una imagen de su caja y se guarda su ENLACE en imagen_url (nunca se copia el archivo).
// Fuentes, por este orden (la primera que dé una imagen que de verdad exista gana):
//   1. la ficha oficial o de Dalong del kit, si la tiene (su og:image);
//   2. UPCitemdb por JAN (API pública de prueba, con tope diario);
//   3. Geosan Battle (WooCommerce, API pública de la tienda), por nombre y gama;
//   4. UPCitemdb por texto.
// Todo con tiempos cortos, sin dependencias (solo streams de PHP) y sin salir a direcciones privadas.

const IMG_PRESUPUESTO = 12.0;   // segundos como máximo por kit
const IMG_MIN = 70;             // encaje mínimo (0 a 100): mejor ninguna imagen que la de otro kit
const IMG_UA = 'Mozilla/5.0 (compatible; GundamIABase/1.0)';

function url_publica(string $url): bool {
	$p = parse_url($url);
	if (!$p || !in_array($p['scheme'] ?? '', ['http', 'https'], true) || empty($p['host'])) return false;
	$ips = filter_var($p['host'], FILTER_VALIDATE_IP) ? [$p['host']] : (gethostbynamel($p['host']) ?: []);
	if (!$ips) return false;
	foreach ($ips as $ip) if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) return false;
	return true;
}

/** GET con límites: devuelve ['estado' => int, 'tipo' => string, 'cuerpo' => string] o null. Los redireccionamientos se siguen a mano, comprobando cada destino. */
function http_obtener(string $url, int $limite = 600000, float $espera = 5.0, array $cabeceras = []): ?array {
	static $fin = 0.0;
	for ($salto = 0; $salto <= 3; $salto++) {
		if (!url_publica($url)) return null;
		$ctx = stream_context_create(['http' => ['method' => 'GET', 'timeout' => $espera, 'follow_location' => 0, 'ignore_errors' => true,
			'header' => implode("\r\n", array_merge(['User-Agent: ' . IMG_UA, 'Accept: */*'], $cabeceras))], 'ssl' => ['verify_peer' => true]]);
		$f = @fopen($url, 'rb', false, $ctx);
		if (!$f) return null;
		stream_set_timeout($f, (int)ceil($espera));
		$cuerpo = '';
		while (!feof($f) && strlen($cuerpo) < $limite) { $t = fread($f, 65536); if ($t === false || $t === '') break; $cuerpo .= $t; }
		fclose($f);
		$lineas = function_exists('http_get_last_response_headers') ? (http_get_last_response_headers() ?? []) : ($http_response_header ?? []);
		$estado = 0; $tipo = ''; $destino = '';
		foreach ($lineas as $l) {
			if (preg_match('#^HTTP/\S+ (\d{3})#', $l, $m)) { $estado = (int)$m[1]; $tipo = ''; $destino = ''; }
			elseif (stripos($l, 'content-type:') === 0) $tipo = strtolower(trim(substr($l, 13)));
			elseif (stripos($l, 'location:') === 0) $destino = trim(substr($l, 9));
		}
		if ($estado >= 300 && $estado < 400 && $destino) {
			$url = preg_match('#^https?://#i', $destino) ? $destino : (parse_url($url, PHP_URL_SCHEME) . '://' . parse_url($url, PHP_URL_HOST) . '/' . ltrim($destino, '/'));
			continue;
		}
		return ['estado' => $estado, 'tipo' => $tipo, 'cuerpo' => $cuerpo];
	}
	return null;
}

function http_json(string $url, float $espera = 5.0, int $limite = 400000): ?array {
	$r = http_obtener($url, $limite, $espera, ['Accept: application/json']);
	if (!$r || $r['estado'] !== 200) return null;
	$d = json_decode($r['cuerpo'], true);
	return is_array($d) ? $d : null;
}

/** ¿La dirección lleva de verdad a una imagen (JPEG, PNG, WebP o GIF)? Se leen solo los primeros bytes. */
function imagen_existe(string $url): bool {
	if (!preg_match('#^https://#i', $url) || mb_strlen($url) > 500 || !preg_match('#^https?://[^\s"<>]+$#i', $url)) return false;
	$r = http_obtener($url, 20000, 5.0, ['Range: bytes=0-19999']);
	if (!$r || !in_array($r['estado'], [200, 206], true)) return false;
	$b = $r['cuerpo'];
	return str_starts_with($b, "\xFF\xD8\xFF") || str_starts_with($b, "\x89PNG") || str_starts_with($b, 'GIF8') || (str_starts_with($b, 'RIFF') && substr($b, 8, 4) === 'WEBP');
}

/* ---------- ¿este título es de este kit? ---------- */

function pasar_a_palabras(string $t): array {
	$t = mb_strtolower(html_entity_decode($t, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
	$t = strtr($t, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n', 'º' => '', '-' => ' ', '–' => ' ', '/' => ' ']);
	return preg_split('/[^a-z0-9]+/', $t, -1, PREG_SPLIT_NO_EMPTY);
}

const PALABRAS_MALAS = ['carta', 'cartas', 'promocional', 'card', 'led', 'unit', 'stand', 'base', 'display', 'decal', 'decals', 'sticker', 'stickers', 'pegatinas',
	'manual', 'poster', 'caja', 'vacia', 'tool', 'tools', 'case', 'bag', 'shirt', 'camiseta', 'llavero', 'keychain', 'pin', 'plush', 'peluche', 'figura', 'action', 'figure'];

/** Puntuación de 0 a 100 de lo bien que un título de tienda encaja con el kit; 0 si no encaja. */
function encaje_titulo(array $k, string $titulo): int {
	$t = pasar_a_palabras($titulo);
	if (!$t) return 0;
	$nombre = array_values(array_diff(pasar_a_palabras((string)$k['nombre']), ['the', 'of', 'de']));
	if (!$nombre) return 0;
	// Los códigos de modelo se escriben juntos o separados («GF13» y «GF 13», «RX78» y «RX-78»): con cifras, basta con que salgan seguidos.
	$junto = implode('', $t);
	foreach ($nombre as $w) if (!in_array($w, $t, true) && !(preg_match('/\d/', $w) && str_contains($junto, $w))) return 0;
	if (!empty($k['gama'])) {
		$gama = pasar_a_palabras((string)$k['gama']);
		// «HG» también es HGCE, HGUC, HGBF…: la tienda pone la línea detrás.
		// Las tiendas abrevian algunas gamas: «Full Mechanics» es «FM», «Figure-rise Standard» es «FRS», «Real Grade» es «RG»…
		$siglas = ['full mechanics' => 'fm', 'figure rise standard' => 'frs', 'figure rise amplified' => 'fra', 'real grade' => 'rg', 'master grade' => 'mg',
			'perfect grade' => 'pg', 'high grade' => 'hg', 'entry grade' => 'eg', 'super deformed' => 'sd'];
		$sigla = $siglas[implode(' ', $gama)] ?? null;
		if (!($sigla && in_array($sigla, $t, true)))
			foreach ($gama as $w) if (!in_array($w, $t, true) && !($w === 'hg' && array_filter($t, fn($x) => str_starts_with($x, 'hg')))) return 0;
	}
	$variante = array_values(array_diff(pasar_a_palabras((string)($k['variante'] ?? '')), ['ver']));
	foreach ($variante as $w) if (!in_array($w, $t, true)) return 0;
	$gama = pasar_a_palabras((string)($k['gama'] ?? ''));
	foreach (array_intersect($t, PALABRAS_MALAS) as $mala) if (!in_array($mala, $nombre, true) && !in_array($mala, $gama, true)) return 0;
	// Si el kit no es una variante, un título con estas palabras es de otra edición (P-Bandai, Custom, Revive, Clear Color…).
	if (!$variante) foreach (['revive', 'clear', 'metallic', 'titanium', 'repair', 'lighting', 'limited', 'anniversary', 'vol', 'custom', 'exclusive', 'bandai', 'special',
		'premium', 'event', 'coating', 'gold', 'ii', 'iii', 'mode', 'type', 'ex', 'full', 'version', 'ver'] as $w) if (in_array($w, $t, true) && !in_array($w, $nombre, true)) return 0;
	if (!empty($k['escala'])) {
		$esc = pasar_a_palabras((string)$k['escala']);
		if (count($esc) === 2 && in_array($esc[0], $t, true) && !in_array($esc[1], $t, true)) return 0;
	}
	// No penalizan la serie, la escala ni los números de catálogo («1/144», «Nº 03»): los títulos de tienda los llevan casi siempre.
	$conocidas = array_merge($nombre, $gama, $variante, pasar_a_palabras((string)($k['serie'] ?? '')), pasar_a_palabras((string)($k['escala'] ?? '')), ['the', 'of', 'gundam']);
	$extras = count(array_filter(array_diff($t, $conocidas), fn($w) => !ctype_digit($w)));
	return max(1, 100 - $extras * 4);
}

/* ---------- las fuentes ---------- */

function img_de_pagina(string $url): ?string {
	$r = http_obtener($url, 300000, 5.0);
	if (!$r || $r['estado'] !== 200) return null;
	foreach (['og:image', 'twitter:image'] as $nombre) {
		if (preg_match('#<meta[^>]+(?:property|name)=["\']' . preg_quote($nombre, '#') . '["\'][^>]*content=["\']([^"\']+)["\']#i', $r['cuerpo'], $m)
			|| preg_match('#<meta[^>]+content=["\']([^"\']+)["\'][^>]*(?:property|name)=["\']' . preg_quote($nombre, '#') . '["\']#i', $r['cuerpo'], $m)) {
			$u = html_entity_decode($m[1]);
			if (str_starts_with($u, '//')) $u = 'https:' . $u;
			elseif (str_starts_with($u, '/')) $u = parse_url($url, PHP_URL_SCHEME) . '://' . parse_url($url, PHP_URL_HOST) . $u;
			// los logotipos genéricos de la web no valen
			if (!preg_match('#(logo|ogp\.png|favicon|default|placeholder|no[-_]?image)#i', $u)) return $u;
		}
	}
	return null;
}

function img_upc_jan(array $k): ?string {
	if (empty($k['jan'])) return null;
	$d = http_json('https://api.upcitemdb.com/prod/trial/lookup?upc=' . urlencode((string)$k['jan']));
	foreach ($d['items'] ?? [] as $i) foreach ($i['images'] ?? [] as $u) return (string)$u;
	return null;
}

function img_geosan(array $k): ?string {
	// Se busca solo por el nombre (la tienda no encuentra nada si se le da también la gama) y se filtra aquí.
	// Si no sale con el nombre entero, se repite sin el código de modelo («GF13-050NSW Nobell Gundam» → «Nobell Gundam»): la tienda
	// lo escribe a su manera («GF 13-050NSW») y su buscador no lo encuentra; el encaje de abajo sigue exigiendo el código.
	$nombre = (string)$k['nombre'];
	$sin_codigo = trim(preg_replace('/\s+/', ' ', preg_replace('/\S*\d\S*/', '', $nombre)));
	foreach (array_unique(array_filter([$nombre, $sin_codigo])) as $consulta) {
		$d = http_json('https://geosanbattle.com/wp-json/wc/store/v1/products?per_page=30&_fields=name,images&search=' . urlencode($consulta), 8.0, 1500000);
		$mejor = null; $nota = IMG_MIN - 1;
		foreach ($d ?? [] as $p) {
			$n = encaje_titulo($k, (string)($p['name'] ?? ''));
			$u = $p['images'][0]['src'] ?? null;
			if ($u && $n > $nota) { $nota = $n; $mejor = (string)$u; }
		}
		if ($mejor) return $mejor;
	}
	return null;
}

function img_upc_texto(array $k): ?string {
	$consulta = trim(implode(' ', array_filter(['bandai', $k['gama'], $k['nombre'], $k['variante']])));
	$d = http_json('https://api.upcitemdb.com/prod/trial/search?match_mode=0&type=product&s=' . urlencode($consulta));
	$esc = pasar_a_palabras((string)($k['escala'] ?? ''));
	$mejor = null; $nota = IMG_MIN - 1;
	foreach ($d['items'] ?? [] as $i) {
		$t = pasar_a_palabras((string)($i['title'] ?? ''));
		if ($esc && array_diff($esc, $t)) continue; // en esta fuente los títulos son un caos: se exige también la escala
		$n = encaje_titulo($k, (string)($i['title'] ?? ''));
		if ($n > $nota && !empty($i['images'][0])) { $nota = $n; $mejor = (string)$i['images'][0]; }
	}
	return $mejor;
}

/** Busca una imagen para el kit. Devuelve ['url' => ..., 'fuente' => ...] o null. */
function buscar_imagen(array $k): ?array {
	$inicio = microtime(true);
	$fuentes = [
		'ficha oficial' => fn() => ($k['url_oficial'] ?? null) ? img_de_pagina($k['url_oficial']) : null,
		'ficha de Dalong' => fn() => ($k['url_dalong'] ?? null) ? img_de_pagina($k['url_dalong']) : null,
		'UPCitemdb (JAN)' => fn() => img_upc_jan($k),
		'Geosan Battle' => fn() => img_geosan($k),
		'UPCitemdb (texto)' => fn() => img_upc_texto($k),
	];
	foreach ($fuentes as $nombre => $buscar) {
		if (microtime(true) - $inicio > IMG_PRESUPUESTO) break;
		try { $u = $buscar(); } catch (Throwable $e) { $u = null; }
		if ($u && imagen_existe($u)) return ['url' => $u, 'fuente' => $nombre];
	}
	return null;
}

/** Si el kit no tiene imagen (ni enlace ni foto propia), la busca y la guarda. Devuelve la fuente o null. */
function completar_imagen(int $kid, int $autor): ?string {
	$k = fila('SELECT * FROM kits WHERE id = ?', [$kid]);
	if (!$k || !empty($k['imagen_url']) || valor('SELECT COUNT(*) FROM fotos WHERE kit_id = ?', [$kid])) return null;
	$r = buscar_imagen($k);
	if (!$r) return null;
	editar_kit($kid, ['imagen_url' => $r['url']], $autor);
	registrar($autor, 'imagen_auto', "kit:$kid", $r);
	return $r['fuente'];
}
