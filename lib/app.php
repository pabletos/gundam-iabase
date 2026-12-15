<?php
// Gundam-IABase: núcleo compartido por la web (index.php), la API (api.php) y los scripts de bin/.
declare(strict_types=1);

const RAIZ = __DIR__ . '/..';
const BD = RAIZ . '/.data/gunpla.db';
const FOTOS = RAIZ . '/fotos';

const GAMAS = ['EG' => '1/144', 'HG' => '1/144', 'RG' => '1/144', 'MG' => '1/100', 'MGEX' => '1/100', 'MGSD' => '', 'PG' => '1/60',
	'RE/100' => '1/100', 'Full Mechanics' => '1/100', 'SD' => '', 'Mega Size' => '1/48', '30MM' => '1/144', '30MS' => '',
	'Figure-rise Standard' => '', 'Figure-rise Amplified' => '', 'Otra' => ''];
const ESTADOS = ['deseado' => 'Deseado', 'sin_montar' => 'Sin montar', 'montando' => 'Montando', 'montado' => 'Montado', 'pintado' => 'Pintado'];
const CAMPOS_KIT = ['jan', 'nombre', 'nombre_ja', 'gama', 'escala', 'serie', 'numero', 'fecha', 'pvp_yen', 'limitada', 'pbandai', 'variante',
	'imagen_url', 'url_oficial', 'url_dalong', 'origen'];
const DIAS_PRECIO = 7;
const CORREO = RAIZ . '/.data/correo.php';

function db(): SQLite3 {
	static $db = null;
	if ($db) return $db;
	if (!is_dir(dirname(BD))) mkdir(dirname(BD), 0770, true);
	$db = new SQLite3(BD);
	$db->busyTimeout(5000);
	$db->exec('PRAGMA journal_mode=WAL; PRAGMA foreign_keys=ON; PRAGMA synchronous=NORMAL;');
	migrar($db);
	return $db;
}

function migrar(SQLite3 $db): void {
	$version = (int)$db->querySingle('PRAGMA user_version');
	if ($version >= 1) { migrar_v2($db, $version); return; }
	$db->exec(<<<SQL
	CREATE TABLE usuarios(id INTEGER PRIMARY KEY, nombre TEXT UNIQUE NOT NULL COLLATE NOCASE,
		tipo TEXT NOT NULL CHECK(tipo IN ('humano','ia')), dueno_id INTEGER REFERENCES usuarios(id),
		pass_hash TEXT, token_hash TEXT UNIQUE, admin INTEGER NOT NULL DEFAULT 0, ia_coleccion INTEGER NOT NULL DEFAULT 0,
		activo INTEGER NOT NULL DEFAULT 1, creado TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP);
	CREATE TABLE kits(id INTEGER PRIMARY KEY, jan TEXT UNIQUE, nombre TEXT NOT NULL, nombre_ja TEXT, gama TEXT, escala TEXT,
		serie TEXT, numero TEXT, fecha TEXT, pvp_yen INTEGER, limitada INTEGER NOT NULL DEFAULT 0, pbandai INTEGER NOT NULL DEFAULT 0,
		variante TEXT, imagen_url TEXT, url_oficial TEXT, url_dalong TEXT, origen TEXT,
		creado_por INTEGER REFERENCES usuarios(id), editado_por INTEGER REFERENCES usuarios(id),
		creado TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, editado TEXT);
	CREATE VIRTUAL TABLE kits_fts USING fts5(nombre, nombre_ja, serie, numero, gama, variante, jan,
		content='kits', content_rowid='id', tokenize='unicode61 remove_diacritics 2', prefix='2 3');
	CREATE TRIGGER kits_ai AFTER INSERT ON kits BEGIN
		INSERT INTO kits_fts(rowid, nombre, nombre_ja, serie, numero, gama, variante, jan)
		VALUES (new.id, new.nombre, new.nombre_ja, new.serie, new.numero, new.gama, new.variante, new.jan); END;
	CREATE TRIGGER kits_ad AFTER DELETE ON kits BEGIN
		INSERT INTO kits_fts(kits_fts, rowid, nombre, nombre_ja, serie, numero, gama, variante, jan)
		VALUES ('delete', old.id, old.nombre, old.nombre_ja, old.serie, old.numero, old.gama, old.variante, old.jan); END;
	CREATE TRIGGER kits_au AFTER UPDATE ON kits BEGIN
		INSERT INTO kits_fts(kits_fts, rowid, nombre, nombre_ja, serie, numero, gama, variante, jan)
		VALUES ('delete', old.id, old.nombre, old.nombre_ja, old.serie, old.numero, old.gama, old.variante, old.jan);
		INSERT INTO kits_fts(rowid, nombre, nombre_ja, serie, numero, gama, variante, jan)
		VALUES (new.id, new.nombre, new.nombre_ja, new.serie, new.numero, new.gama, new.variante, new.jan); END;
	CREATE TABLE coleccion(usuario_id INTEGER NOT NULL REFERENCES usuarios(id), kit_id INTEGER NOT NULL REFERENCES kits(id) ON DELETE CASCADE,
		estado TEXT NOT NULL, notas TEXT, actualizado TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY(usuario_id, kit_id));
	CREATE TABLE fotos(id INTEGER PRIMARY KEY, kit_id INTEGER NOT NULL REFERENCES kits(id) ON DELETE CASCADE,
		usuario_id INTEGER NOT NULL REFERENCES usuarios(id), archivo TEXT NOT NULL, creado TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP);
	CREATE TABLE listas(id INTEGER PRIMARY KEY, usuario_id INTEGER NOT NULL REFERENCES usuarios(id), nombre TEXT NOT NULL,
		creado TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP);
	CREATE TABLE lista_kits(lista_id INTEGER NOT NULL REFERENCES listas(id) ON DELETE CASCADE,
		kit_id INTEGER NOT NULL REFERENCES kits(id) ON DELETE CASCADE, PRIMARY KEY(lista_id, kit_id));
	CREATE TABLE propuestas(id INTEGER PRIMARY KEY, kit_id INTEGER REFERENCES kits(id) ON DELETE CASCADE, datos TEXT NOT NULL,
		autor_id INTEGER NOT NULL REFERENCES usuarios(id), estado TEXT NOT NULL DEFAULT 'pendiente',
		creado TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, revisado_por INTEGER REFERENCES usuarios(id), revisado TEXT);
	CREATE TABLE peticiones(id INTEGER PRIMARY KEY, kit_id INTEGER NOT NULL REFERENCES kits(id) ON DELETE CASCADE,
		pide_id INTEGER NOT NULL REFERENCES usuarios(id), estado TEXT NOT NULL DEFAULT 'pendiente',
		atendida_por INTEGER REFERENCES usuarios(id), creado TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, cerrada TEXT);
	CREATE TABLE precios(id INTEGER PRIMARY KEY, kit_id INTEGER NOT NULL REFERENCES kits(id) ON DELETE CASCADE,
		peticion_id INTEGER REFERENCES peticiones(id), tienda TEXT NOT NULL, precio REAL NOT NULL, envio REAL,
		stock TEXT, url TEXT, autor_id INTEGER NOT NULL REFERENCES usuarios(id), visto TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP);
	CREATE TABLE sugerencias(id INTEGER PRIMARY KEY, autor_id INTEGER NOT NULL REFERENCES usuarios(id), texto TEXT NOT NULL,
		estado TEXT NOT NULL DEFAULT 'nueva', creado TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP);
	CREATE TABLE cambios(id INTEGER PRIMARY KEY, usuario_id INTEGER REFERENCES usuarios(id), accion TEXT NOT NULL,
		objeto TEXT, detalle TEXT, creado TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP);
	CREATE TABLE api_uso(usuario_id INTEGER NOT NULL, minuto INTEGER NOT NULL, n INTEGER NOT NULL, PRIMARY KEY(usuario_id, minuto));
	CREATE INDEX coleccion_kit ON coleccion(kit_id);
	CREATE INDEX precios_kit ON precios(kit_id, visto);
	CREATE INDEX peticiones_estado ON peticiones(estado);
	PRAGMA user_version = 1;
	SQL);
	migrar_v2($db, 1);
}

/** Versión 2: las propuestas aprobadas guardan los valores de antes (`antes`) para poder deshacerlas. */
function migrar_v2(SQLite3 $db, int $version): void {
	if ($version < 2) {
		// Dentro de una transacción y releyendo la versión: si dos peticiones llegan a la vez tras desplegar, solo una migra.
		$db->exec('BEGIN IMMEDIATE');
		if ((int)$db->querySingle('PRAGMA user_version') < 2) $db->exec('ALTER TABLE propuestas ADD COLUMN antes TEXT; PRAGMA user_version = 2;');
		$db->exec('COMMIT');
	}
	if ($version < 3) migrar_v3($db);
	if ($version < 4) migrar_v4($db);
}

/** Pone una sola vez las imágenes de la semilla (lib/imagenes_semilla.php) a los kits que no tienen imagen ni fotos. */
function migrar_v3(SQLite3 $db): void {
	$db->exec('BEGIN IMMEDIATE');
	if ((int)$db->querySingle('PRAGMA user_version') < 3) {
		$st = $db->prepare("UPDATE kits SET imagen_url = :u WHERE IFNULL(imagen_url, '') = '' AND nombre = :n COLLATE NOCASE AND IFNULL(gama, '') = :g AND IFNULL(variante, '') = :v
			AND NOT EXISTS (SELECT 1 FROM fotos f WHERE f.kit_id = kits.id)");
		foreach ((require __DIR__ . '/imagenes_semilla.php') as $clave => $url) {
			[$g, $n, $v] = explode('|', $clave, 3);
			foreach ([':u' => $url, ':n' => $n, ':g' => $g, ':v' => $v] as $k => $x) $st->bindValue($k, $x, SQLITE3_TEXT);
			$st->execute();
		}
		$db->exec('PRAGMA user_version = 3');
	}
	$db->exec('COMMIT');
}

/** Versión 4: la gente entra con un código que le llega al correo, sin invitación. */
function migrar_v4(SQLite3 $db): void {
	$db->exec('BEGIN IMMEDIATE');
	if ((int)$db->querySingle('PRAGMA user_version') < 4) $db->exec(<<<SQL
		ALTER TABLE usuarios ADD COLUMN correo TEXT COLLATE NOCASE;
		CREATE UNIQUE INDEX usuarios_correo ON usuarios(correo);
		CREATE TABLE codigos(correo TEXT PRIMARY KEY COLLATE NOCASE, hash TEXT NOT NULL, intentos INTEGER NOT NULL DEFAULT 0,
			creado TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP);
		PRAGMA user_version = 4;
		SQL);
	$db->exec('COMMIT');
}

// ---- utilidades ----

function h(?string $s): string { return htmlspecialchars($s ?? '', ENT_QUOTES); }

function q(string $sql, array $args = []): SQLite3Result {
	$st = db()->prepare($sql);
	if (!$st) throw new RuntimeException(db()->lastErrorMsg());
	foreach (array_values($args) as $i => $v) {
		$st->bindValue($i + 1, $v, is_int($v) ? SQLITE3_INTEGER : (is_float($v) ? SQLITE3_FLOAT : ($v === null ? SQLITE3_NULL : SQLITE3_TEXT)));
	}
	return $st->execute();
}
function filas(string $sql, array $args = []): array {
	$r = q($sql, $args); $out = [];
	while ($f = $r->fetchArray(SQLITE3_ASSOC)) $out[] = $f;
	return $out;
}
function fila(string $sql, array $args = []): ?array { return filas($sql, $args)[0] ?? null; }
function valor(string $sql, array $args = []) { $f = q($sql, $args)->fetchArray(SQLITE3_NUM); return $f ? $f[0] : null; }

/** Comprueba un JAN/EAN-13 con su dígito de control (idea de djinn): un escaneo mal leído no crea kits fantasma. */
function jan_valido(?string $jan): bool {
	if ($jan === null || !preg_match('/^\d{13}$/', $jan)) return false;
	$suma = 0;
	for ($i = 0; $i < 12; $i++) $suma += (int)$jan[$i] * ($i % 2 ? 3 : 1);
	return (10 - $suma % 10) % 10 === (int)$jan[12];
}

function registrar(?int $usuario, string $accion, string $objeto = '', $detalle = null): void {
	q('INSERT INTO cambios(usuario_id, accion, objeto, detalle) VALUES (?,?,?,?)',
		[$usuario, $accion, $objeto, $detalle === null ? null : (is_string($detalle) ? $detalle : json_encode($detalle, JSON_UNESCAPED_UNICODE))]);
}

/** Limpia y valida los datos de un kit. Devuelve [datos, errores]. Solo incluye los campos presentes. */
function limpiar_kit(array $in, bool $nuevo): array {
	$d = []; $err = [];
	foreach (CAMPOS_KIT as $c) {
		if (!array_key_exists($c, $in)) continue;
		$v = is_string($in[$c]) ? trim($in[$c]) : $in[$c];
		if ($v === '') $v = null;
		$d[$c] = $v;
	}
	if (isset($d['jan'])) {
		$d['jan'] = preg_replace('/\D/', '', (string)$d['jan']);
		if (!jan_valido($d['jan'])) $err[] = 'El JAN no es un EAN-13 válido (revisa el dígito de control).';
	}
	if ($nuevo && empty($d['nombre'])) $err[] = 'Falta el nombre.';
	if (array_key_exists('nombre', $d) && $d['nombre'] === null) $err[] = 'El nombre no puede quedar vacío.';
	if (isset($d['gama']) && !isset(GAMAS[$d['gama']])) $err[] = 'Gama desconocida: ' . $d['gama'] . '. Usa una de: ' . implode(', ', array_keys(GAMAS));
	if (isset($d['gama'], GAMAS[$d['gama']]) && empty($d['escala']) && GAMAS[$d['gama']] !== '') $d['escala'] = GAMAS[$d['gama']];
	if (isset($d['fecha']) && !preg_match('/^\d{4}(-\d{2}(-\d{2})?)?$/', (string)$d['fecha'])) $err[] = 'La fecha va como AAAA, AAAA-MM o AAAA-MM-DD.';
	if (isset($d['pvp_yen'])) { if (!is_numeric($d['pvp_yen'])) $err[] = 'El PVP en yenes debe ser un número.'; else $d['pvp_yen'] = (int)$d['pvp_yen']; }
	foreach (['limitada', 'pbandai'] as $b) if (array_key_exists($b, $d)) $d[$b] = $d[$b] ? 1 : 0;
	foreach (['imagen_url', 'url_oficial', 'url_dalong'] as $u) {
		if (!empty($d[$u]) && !preg_match('#^https?://[^\s"<>]+$#i', (string)$d[$u])) $err[] = "La dirección de $u no es válida.";
	}
	foreach ($d as $k => $v) if (is_string($v) && mb_strlen($v) > 500) $err[] = "El campo $k es demasiado largo.";
	return [$d, $err];
}

/** Kit con el mismo JAN, o con el mismo nombre y gama, si ya existe. */
function kit_duplicado(array $d, int $excepto = 0): ?array {
	if (!empty($d['jan'])) { $k = fila('SELECT * FROM kits WHERE jan = ? AND id != ?', [$d['jan'], $excepto]); if ($k) return $k; }
	if (!empty($d['nombre'])) {
		return fila('SELECT * FROM kits WHERE nombre = ? COLLATE NOCASE AND IFNULL(gama,\'\') = ? AND IFNULL(variante,\'\') = ? AND id != ?',
			[$d['nombre'], $d['gama'] ?? '', $d['variante'] ?? '', $excepto]);
	}
	return null;
}

function crear_kit(array $d, int $autor): int {
	$d['creado_por'] = $autor; $d['editado_por'] = $autor;
	$cols = array_keys($d);
	q('INSERT INTO kits(' . implode(',', $cols) . ') VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')', array_values($d));
	$id = db()->lastInsertRowID();
	registrar($autor, 'crear_kit', "kit:$id", $d);
	return $id;
}

function editar_kit(int $id, array $d, int $autor): void {
	if (!$d) return;
	$d['editado_por'] = $autor;
	$set = implode(',', array_map(fn($c) => "$c = ?", array_keys($d))) . ', editado = CURRENT_TIMESTAMP';
	q("UPDATE kits SET $set WHERE id = ?", [...array_values($d), $id]);
	registrar($autor, 'editar_kit', "kit:$id", $d);
}

/** Búsqueda con FTS5 (idea de Shodan): «rx-78 mg» o «barbatos» al instante. */
function buscar_kits(string $texto, array $filtros = [], int $limite = 60, int $desde = 0): array {
	$where = []; $args = [];
	$texto = trim($texto);
	if ($texto !== '') {
		if (preg_match('/^\d{8,13}$/', $texto)) { $where[] = 'k.jan = ?'; $args[] = $texto; }
		elseif (preg_match('/^([A-Za-z][A-Za-z\/]{0,11})?\s*#?\s*(\d{1,4})$/', $texto, $m)) {
			// Número de modelo: «191», «#191», «HGUC 191», «HG191». Con gama o línea delante, solo esa; sin ella, cualquiera.
			$n = (string)(int)$m[2];
			$cola = array_unique([$n, str_pad($n, 2, '0', STR_PAD_LEFT), str_pad($n, 3, '0', STR_PAD_LEFT)]);
			$por_numero = [];
			foreach ($cola as $c) { $por_numero[] = "k.numero = ?"; $args[] = $c; $por_numero[] = "k.numero GLOB ?"; $args[] = "*[ #]$c"; }
			$cond = '(' . implode(' OR ', $por_numero) . ')';
			if (!empty($m[1])) { $cond .= ' AND (k.numero LIKE ? OR k.gama = ?)'; $args[] = $m[1] . '%'; $args[] = strtoupper($m[1]); }
			else { $cond .= ' OR k.id IN (SELECT rowid FROM kits_fts WHERE kits_fts MATCH ?)'; $args[] = '"' . $m[2] . '"*'; } // un número suelto también puede ser parte del nombre o la escala
			$cond = "($cond)";
			$where[] = $cond;
		}
		else {
			$terminos = preg_split('/[^\p{L}\p{N}]+/u', $texto, -1, PREG_SPLIT_NO_EMPTY);
			if ($terminos) {
				$where[] = 'k.id IN (SELECT rowid FROM kits_fts WHERE kits_fts MATCH ?)';
				$args[] = implode(' ', array_map(fn($t) => '"' . str_replace('"', '', $t) . '"*', $terminos));
			}
		}
	}
	if (!empty($filtros['gama'])) { $where[] = 'k.gama = ?'; $args[] = $filtros['gama']; }
	if (!empty($filtros['serie'])) { $where[] = 'k.serie = ?'; $args[] = $filtros['serie']; }
	$sql = 'SELECT k.* FROM kits k' . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY k.fecha DESC NULLS LAST, k.nombre LIMIT ? OFFSET ?';
	return filas($sql, [...$args, $limite, $desde]);
}

function precios_vigentes(int $kit): array {
	return filas("SELECT p.*, u.nombre AS autor FROM precios p JOIN usuarios u ON u.id = p.autor_id
		WHERE p.kit_id = ? AND p.visto >= datetime('now', ?) ORDER BY p.precio + IFNULL(p.envio, 0)", [$kit, '-' . DIAS_PRECIO . ' days']);
}

/** Peticiones de precio que atiende una IA: solo las de su humano, porque cada IA gasta los tokens de su dueño. */
function peticiones_para_ia(array $ia): array {
	return filas("SELECT pe.*, k.nombre, k.gama, k.escala, k.jan, k.variante, u.nombre AS pide
		FROM peticiones pe JOIN kits k ON k.id = pe.kit_id JOIN usuarios u ON u.id = pe.pide_id
		WHERE pe.estado = 'pendiente' AND u.id = ?
		ORDER BY pe.creado", [$ia['dueno_id']]);
}

/** Guarda una foto subida como WebP reducido y miniatura (idea de djinn). Devuelve el nombre base. */
function guardar_foto(string $ruta_tmp): string {
	if (filesize($ruta_tmp) > 12 * 1024 * 1024) throw new RuntimeException('La foto pesa más de 12 MB.');
	$info = @getimagesize($ruta_tmp);
	if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP, IMAGETYPE_GIF], true)) throw new RuntimeException('No es una imagen JPEG, PNG, WebP o GIF.');
	if ($info[0] * $info[1] > 40_000_000) throw new RuntimeException('La foto es demasiado grande.');
	$img = imagecreatefromstring(file_get_contents($ruta_tmp));
	if (!$img) throw new RuntimeException('No se pudo leer la imagen.');
	if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
		$o = @exif_read_data($ruta_tmp)['Orientation'] ?? 1;
		$giro = [3 => 180, 6 => -90, 8 => 90][$o] ?? 0;
		if ($giro) $img = imagerotate($img, $giro, 0);
	}
	if (!is_dir(FOTOS)) mkdir(FOTOS, 0775, true);
	$base = bin2hex(random_bytes(8));
	foreach (['' => 1600, '_m' => 400] as $suf => $max) {
		$w = imagesx($img); $hh = imagesy($img);
		$f = min(1, $max / max($w, $hh));
		$r = imagescale($img, max(1, (int)round($w * $f)), max(1, (int)round($hh * $f)));
		imagewebp($r, FOTOS . "/$base$suf.webp", $suf ? 72 : 82);
	}
	return $base;
}

function aleatorio(int $bytes = 24): string { return bin2hex(random_bytes($bytes)); }

/** Manda un código de 6 cifras a un correo: uno por minuto como mucho a cada correo y 30 por hora en total. */
function mandar_codigo(string $correo): bool {
	if (fila("SELECT 1 FROM codigos WHERE correo = ? AND creado > datetime('now', '-1 minute')", [$correo])) return true;
	if (valor("SELECT COUNT(*) FROM codigos WHERE creado > datetime('now', '-1 hour')") >= 30) return false;
	$codigo = (string)random_int(100000, 999999);
	q('INSERT OR REPLACE INTO codigos(correo, hash) VALUES (?, ?)', [$correo, password_hash($codigo, PASSWORD_DEFAULT)]);
	return enviar_correo($correo, "$codigo es tu código de Gundam-IABase", "<p>Tu código para entrar en Gundam-IABase es <b>$codigo</b>.</p><p>Caduca en 15 minutos.</p>");
}

function codigo_valido(string $correo, string $codigo): bool {
	$f = fila("SELECT hash FROM codigos WHERE correo = ? AND intentos < 5 AND creado > datetime('now', '-15 minutes')", [$correo]);
	if (!$f) return false;
	if (!password_verify($codigo, $f['hash'])) { q('UPDATE codigos SET intentos = intentos + 1 WHERE correo = ?', [$correo]); return false; }
	q('DELETE FROM codigos WHERE correo = ?', [$correo]);
	return true;
}

/** Envía por el mailer configurado en .data/correo.php, que devuelve ['url' => ..., 'pass' => ...]. */
function enviar_correo(string $para, string $asunto, string $html): bool {
	if (!is_file(CORREO)) return false;
	['url' => $url, 'pass' => $pass] = require CORREO;
	$respuesta = file_get_contents($url, false, stream_context_create(['http' => ['method' => 'POST', 'timeout' => 15, 'ignore_errors' => true,
		'header' => 'Content-Type: application/x-www-form-urlencoded',
		'content' => http_build_query(['pass' => $pass, 'from' => 'Gundam-IABase', 'to' => $para, 'subject' => $asunto, 'body' => $html])]]));
	$ok = (bool)(json_decode((string)$respuesta, true)['success'] ?? false);
	if (!$ok) error_log("mailer: no se envió a $para: $respuesta");
	return $ok;
}
