<?php
// Buscar en la tienda: si un kit no está en el catálogo, Explorar lo busca también en Geosan Battle (la API pública de su
// tienda WooCommerce, sin clave) y se añade de un toque. Lo hace el servidor: no gasta tokens de ninguna IA.
// Geosan no da el JAN; lo completan después las IAs o la ficha.
declare(strict_types=1);
require_once __DIR__ . '/imagenes.php';

const GEOSAN_API = 'https://geosanbattle.com/wp-json/wc/store/v1/products';
const GEOSAN_CACHE = RAIZ . '/.data/tienda';
const GEOSAN_HORAS = 12;   // lo que se guarda una búsqueda antes de volver a preguntar a la tienda
// Categorías de la tienda que no son kits aunque cuelguen de «model kit».
const GEOSAN_FUERA = ['decals', 'customizacion', 'delpi-decal', 'rifas-y-subastas', 'prueba-tu-suerte', 'pinturas', 'herramientas', 'blokees'];
// Categoría de la tienda → gama, de la más concreta a la más general.
const GEOSAN_GAMAS = ['mgex' => 'MGEX', 'mgsd' => 'MGSD', 'mg' => 'MG', 'pg' => 'PG', 'rg' => 'RG', '1-100-full-mechanics' => 'Full Mechanics',
	'eg' => 'EG', 'hg' => 'HG', '30-minutes-missions' => '30MM', '30-minutes-sisters' => '30MS', 'figure-rise-standard-amplified' => 'Figure-rise Amplified',
	'figure-rise-standard' => 'Figure-rise Standard', 'sd' => 'SD'];

/** Pide a la tienda y guarda la respuesta unas horas, para que buscar lo mismo dos veces no la moleste. */
function geosan_pedir(string $url): ?array {
	$archivo = GEOSAN_CACHE . '/' . md5($url) . '.json';
	if (is_file($archivo) && filemtime($archivo) > time() - GEOSAN_HORAS * 3600) {
		$d = json_decode((string)file_get_contents($archivo), true);
		if (is_array($d)) return $d;
	}
	$d = http_json($url, 8.0, 2000000);
	if ($d === null) return null;
	if (!is_dir(GEOSAN_CACHE)) @mkdir(GEOSAN_CACHE, 0770, true);
	@file_put_contents($archivo, json_encode($d, JSON_UNESCAPED_UNICODE));
	return $d;
}

/** Los kits de la tienda que encajan con lo buscado, ya convertidos a campos del catálogo. */
function geosan_buscar(string $texto, string $gama = ''): array {
	$texto = trim($texto);
	if (mb_strlen($texto) < 2 || preg_match('/^\d{8,13}$/', $texto)) return [];   // la tienda no busca por JAN
	$d = geosan_pedir(GEOSAN_API . '?per_page=40&search=' . urlencode($texto));
	$out = [];
	foreach ($d ?? [] as $p) {
		$k = geosan_a_kit($p);
		if ($k && ($gama === '' || $k['gama'] === $gama)) $out[] = $k;
	}
	return $out;
}

/** Un producto concreto de la tienda, por su id. */
function geosan_producto(int $id): ?array {
	if ($id <= 0) return null;
	$p = geosan_pedir(GEOSAN_API . '/' . $id);
	return $p ? geosan_a_kit($p) : null;
}

/** «HGUC 1/144 RX-78-2 GUNDAM VER 2.0 – Nº 191» → los campos del kit. Devuelve null si el producto no es un kit. */
function geosan_a_kit(array $p): ?array {
	$cats = $p['categories'] ?? [];
	$slugs = array_column($cats, 'slug');
	$titulo = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string)($p['name'] ?? '')), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
	if ($titulo === '' || !in_array('model-kit', $slugs, true) || array_intersect($slugs, GEOSAN_FUERA)
		|| preg_match('/\b(DECAL|RIFAR|PINTURA|SPRAY|EXPANSION SET|OPTION PARTS|ACTION BASE)\b/iu', $titulo)) return null;
	$T = mb_strtoupper($titulo);

	// Gama: primero por cómo empieza el título, si no por las categorías.
	$gama = match (true) {
		(bool)preg_match('/^MGEX\b/', $T) => 'MGEX',
		(bool)preg_match('/^MGSD\b/', $T) => 'MGSD',
		(bool)preg_match('/^MG\b/', $T) => 'MG',
		(bool)preg_match('/^PG\b/', $T) => 'PG',
		(bool)preg_match('/^RG\b/', $T) => 'RG',
		(bool)preg_match('#^RE(/| )100\b#', $T) => 'RE/100',
		(bool)preg_match('/^(FM|FULL MECHANICS)\b/', $T) => 'Full Mechanics',
		(bool)preg_match('/^(EG|ENTRY GRADE)\b/', $T) => 'EG',
		(bool)preg_match('/^MEGA SIZE\b/', $T) => 'Mega Size',
		(bool)preg_match('/^HG/', $T) => 'HG',
		(bool)preg_match('/^30MM\b/', $T) => '30MM',
		(bool)preg_match('/^30MS\b/', $T) => '30MS',
		(bool)preg_match('/FIGURE[- ]RISE.*AMPLIFIED/', $T) => 'Figure-rise Amplified',
		(bool)preg_match('/FIGURE[- ]RISE/', $T) => 'Figure-rise Standard',
		(bool)preg_match('/^(SD|BB)\b/', $T) => 'SD',
		default => null,
	};
	if (!$gama) foreach (GEOSAN_GAMAS as $slug => $g) if (in_array($slug, $slugs, true)) { $gama = $g; break; }
	if (!$gama) return null;   // sin gama no es un kit de Bandai que sepamos tratar (cartas, bustos, otras marcas...)

	$escala = preg_match('#\b1/(\d{2,3})\b#', $T, $m) ? "1/$m[1]" : null;
	$num = preg_match('/N[º°o]\.?\s*([A-Z]?\d+)\s*$/u', $T, $m) ? $m[1] : null;

	// El nombre: sin el número de catálogo, sin la gama ni la línea de delante y sin «Figure-rise».
	$n = preg_replace('/\s*[–—-]?\s*N[º°]\.?\s*\S+\s*$/u', '', $titulo);
	if (preg_match('#^(.*?)\b1/\d{2,3}\b\s*(.+)$#u', $n, $m)) $n = $m[2];   // todo lo de antes de la escala es gama y línea
	else $n = preg_replace('#^(MGEX|MGSD|MG|PG(\s+UNLEASHED)?|RG|RE/100|FM|FULL MECHANICS|ENTRY GRADE|EG|MEGA SIZE( MODEL)?|HG\w*|SDCS|SDEX|SDW HEROES|SD( GUNDAM)?( EX-STANDARD| CROSS SILHOUETTE| WORLD( HEROES)?| HEROES)?|BB SENSHI|30MM|30MS)\s+#iu', '', $n);
	$n = trim(preg_replace('/\bFIGURE[- ]RISE( STANDARD)?( AMPLIFIED)?\b/iu', '', $n));

	// La serie: la subcategoría de la línea («HG The Witch From Mercury») o la franquicia («Digimon»), que además sale del nombre.
	$serie = null;
	foreach ($cats as $c) {
		$nom = trim(html_entity_decode((string)($c['name'] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
		if (str_starts_with($c['slug'], 'hg-') && !$serie) $serie = trim(preg_replace('/^HG\s+/i', '', $nom));
	}
	foreach ($cats as $c) {
		$nom = trim(html_entity_decode((string)($c['name'] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
		if (in_array($c['slug'], ['digimon', 'pokemon', 'dragon-ball', 'yu-gi-oh', 'one-piece', 'ultraman', 'kamen-rider', 'evangelion', 'macross'], true)) {
			$serie = $serie ?: $nom;
			$n = trim(preg_replace('/^' . preg_quote(mb_strtoupper($nom), '/') . '\s+/u', '', $n));
		}
	}

	// «VER KA», «VER. 2.0» → variante aparte, como en el resto del catálogo.
	$variante = null;
	if (preg_match('/\s*\bVER(?:SION|\.)?\s*(KA|\d\.\d)\b/iu', $n, $m)) {
		$variante = 'Ver.' . (ctype_alpha($m[1]) ? ucfirst(strtolower($m[1])) : $m[1]);
		$n = trim(str_replace($m[0], '', $n));
	}
	$n = geosan_mayusculas($n);
	if ($n === '') return null;

	// El número de catálogo como lo da la tienda en su referencia («HGUC 191», «HG WITCH 19»), si encaja con el del título.
	$sku = trim((string)($p['sku'] ?? ''));
	$numero = ($num && preg_match('/^(.*?\D)\s*0*' . preg_quote(ltrim($num, '0') ?: '0', '/') . '$/u', $sku)) ? $sku : ($num ? ltrim($num, '0') : null);

	$pr = $p['prices'] ?? [];
	$precio = isset($pr['price']) && is_numeric($pr['price']) ? (int)$pr['price'] / 10 ** (int)($pr['currency_minor_unit'] ?? 2) : null;
	$reserva = in_array('reservas-preorders', $slugs, true);

	return [
		'nombre' => $n, 'gama' => $gama, 'escala' => $escala, 'serie' => $serie, 'numero' => $numero, 'variante' => $variante,
		'imagen_url' => $p['images'][0]['src'] ?? null, 'origen' => 'Geosan Battle',
		'tienda' => ['id' => (int)($p['id'] ?? 0), 'titulo' => $titulo, 'url' => (string)($p['permalink'] ?? ''), 'precio' => $precio ?: null,
			'stock' => $reserva ? 'preventa' : (!empty($p['is_in_stock']) ? 'en stock' : 'agotado')],
	];
}

/** El kit del catálogo que es el mismo que el de la tienda: igual JAN o nombre, o el mismo nombre sin el código de delante
 *  («MSN-04 Sazabi» = «Sazabi»), con la misma gama y variante. */
function kit_parecido(array $k): ?array {
	if ($dup = kit_duplicado($k)) return $dup;
	$limpio = fn(string $n) => mb_strtolower(trim(preg_replace('/^(?=\S*\d)[A-Z0-9][A-Z0-9\/()\[\]-]*\s+/u', '', trim($n))));
	$bajo = fn(string $n) => mb_strtolower(trim($n));
	$a = (string)$k['nombre'];
	foreach (filas("SELECT * FROM kits WHERE IFNULL(gama,'') = ? AND IFNULL(variante,'') = ?", [$k['gama'] ?? '', $k['variante'] ?? '']) as $c) {
		$b = (string)$c['nombre'];   // el código se quita solo de un lado: «RX-78-2 Gundam» y «RX-78-5 Gundam» no son el mismo
		if ($limpio($a) === $bajo($b) || $bajo($a) === $limpio($b)) return $c;
	}
	return null;
}

/** «RX-78-2 GUNDAM AERIAL (UNICORN MODE)» → «RX-78-2 Gundam Aerial (Unicorn Mode)»: los códigos con cifras se quedan en mayúsculas. */
function geosan_mayusculas(string $t): string {
	return implode(' ', array_map(function ($w) {
		if (preg_match('/\d/', $w) || preg_match('/^\W*[A-Z]{1,2}\W*$/u', $w) && !preg_match('/^\W*(OF|VS|EX)\W*$/', $w)) return $w;
		return preg_replace_callback('/\p{L}[\p{L}\']*/u', fn($m) => mb_strtoupper(mb_substr($m[0], 0, 1)) . mb_strtolower(mb_substr($m[0], 1)), $w);
	}, preg_split('/\s+/u', trim($t), -1, PREG_SPLIT_NO_EMPTY)));
}

/** Los resultados de la tienda en tarjetas, con «Añadir» o, si ya está, el enlace a su ficha. */
function tienda_html(string $texto, string $gama = ''): string {
	$kits = geosan_buscar($texto, $gama);
	if (!$kits) return '<p class="vacio">Tampoco hay nada en Geosan Battle.</p>';
	$vistos = []; $html = '';
	foreach ($kits as $k) {
		$clave = mb_strtolower("{$k['gama']}|{$k['nombre']}|{$k['variante']}");
		if (isset($vistos[$clave])) continue;
		$vistos[$clave] = true;
		$t = $k['tienda'];
		$ya = kit_parecido($k);
		$precio = $t['precio'] ? number_format($t['precio'], 2, ',', '.') . ' €' : '';
		ob_start(); ?>
		<article class="kit">
			<a href="<?= h($t['url']) ?>" class="kit-img" target="_blank" rel="noopener"><?= plano($k) ?><?php if ($k['imagen_url']): ?><img src="<?= h($k['imagen_url']) ?>" alt="" loading="lazy" referrerpolicy="no-referrer" onerror="this.remove()"><?php endif ?><span class="gama"><?= h($k['gama']) ?><?= $k['escala'] ? '<small>' . h($k['escala']) . '</small>' : '' ?></span></a>
			<div class="kit-txt">
				<span class="kit-nombre"><?= h($k['nombre']) ?><?= $k['variante'] ? ' <em>' . h($k['variante']) . '</em>' : '' ?></span>
				<div class="kit-sub"><?= h($k['numero'] ?: ($k['serie'] ?? '')) ?></div>
				<div class="kit-pie">
					<small class="gris"><?= h(trim("$precio {$t['stock']}")) ?></small>
					<?php if ($ya): ?><a class="btn mini" href="/kit/<?= (int)$ya['id'] ?>">Ver</a>
					<?php else: ?><form method="post" action="/accion"><?= csrf() ?><input type="hidden" name="a" value="kit_tienda"><input type="hidden" name="producto" value="<?= $t['id'] ?>"><button class="btn mini primario">Añadir</button></form><?php endif ?>
				</div>
			</div>
		</article>
		<?php $html .= ob_get_clean();
	}
	return '<div class="rejilla">' . $html . '</div>';
}
