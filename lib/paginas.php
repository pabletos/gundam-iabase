<?php
// Las páginas de la web.
declare(strict_types=1);

function opciones(array $valores, ?string $sel, string $vacio = ''): string {
	$o = $vacio !== '' ? '<option value="">' . h($vacio) . '</option>' : '';
	foreach ($valores as $v => $t) $o .= '<option value="' . h((string)$v) . '"' . ((string)$v === (string)$sel ? ' selected' : '') . '>' . h($t) . '</option>';
	return $o;
}
function series(): array { $s = array_column(filas('SELECT DISTINCT serie FROM kits WHERE serie IS NOT NULL ORDER BY serie'), 'serie'); return array_combine($s, $s); }
function gamas_usadas(): array { $g = array_column(filas('SELECT DISTINCT gama FROM kits WHERE gama IS NOT NULL ORDER BY gama'), 'gama'); return array_combine($g, $g); }

function pag_biblioteca(): never {
	$uid = yo()['id'];
	$tab = $_GET['tab'] ?? 'mis';
	$filtro = $_GET['estado'] ?? '';
	$cuentas = ['deseado' => 0, 'sin_montar' => 0, 'montando' => 0, 'montado' => 0, 'pintado' => 0];
	foreach (filas('SELECT estado, COUNT(*) n FROM coleccion WHERE usuario_id = ? GROUP BY estado', [$uid]) as $f) $cuentas[$f['estado']] = $f['n'];
	$tengo = array_sum($cuentas) - $cuentas['deseado'];
	ob_start(); ?>
	<header class="cabeza"><h1>Mi hangar</h1><a href="/nuevo" class="btn primario">Añadir un kit</a></header>
	<nav class="pestanas">
		<a href="/" class="<?= $tab === 'mis' ? 'on' : '' ?>">Mis kits <small><?= $tengo ?></small></a>
		<a href="/?tab=deseos" class="<?= $tab === 'deseos' ? 'on' : '' ?>">Lista de deseos <small><?= $cuentas['deseado'] ?></small></a>
		<a href="/?tab=listas" class="<?= $tab === 'listas' ? 'on' : '' ?>">Listas</a>
	</nav>
	<?php if ($tab === 'mis'): ?>
		<div class="chips">
			<a href="/" class="chip-f <?= $filtro === '' ? 'on' : '' ?>">Todos</a>
			<?php foreach (['sin_montar', 'montando', 'montado', 'pintado'] as $e): ?>
				<a href="/?estado=<?= $e ?>" class="chip-f e-<?= $e ?> <?= $filtro === $e ? 'on' : '' ?>"><?= ESTADOS[$e] ?> <small><?= $cuentas[$e] ?></small></a>
			<?php endforeach ?>
		</div>
		<?php
		$kits = isset(ESTADOS[$filtro]) && $filtro !== 'deseado'
			? filas('SELECT k.* FROM coleccion c JOIN kits k ON k.id = c.kit_id WHERE c.usuario_id = ? AND c.estado = ? ORDER BY c.actualizado DESC', [$uid, $filtro])
			: filas("SELECT k.* FROM coleccion c JOIN kits k ON k.id = c.kit_id WHERE c.usuario_id = ? AND c.estado != 'deseado' ORDER BY c.actualizado DESC", [$uid]);
		echo rejilla($kits, 'El hangar está vacío. Busca tus kits en <a href="/explorar">Explorar</a> o <a href="/nuevo">escanea una caja</a>.');
		?>
	<?php elseif ($tab === 'deseos'): ?>
		<?php
		$kits = filas("SELECT k.*, (SELECT MIN(precio + IFNULL(envio,0)) FROM precios p WHERE p.kit_id = k.id AND p.visto >= datetime('now','-" . DIAS_PRECIO . " days')) AS mejor
			FROM coleccion c JOIN kits k ON k.id = c.kit_id WHERE c.usuario_id = ? AND c.estado = 'deseado' ORDER BY c.actualizado DESC", [$uid]);
		if (!$kits) echo '<p class="vacio">No deseas nada todavía. Pulsa ♥ en cualquier kit.</p>';
		else {
			echo '<div class="rejilla">';
			foreach ($kits as $k) echo tarjeta($k, 'deseado', $k['mejor'] ? '<div class="mejor">desde <b>' . number_format((float)$k['mejor'], 2, ',', '.') . ' €</b></div>' : '');
			echo '</div>';
		}
		?>
	<?php else: ?>
		<?php $listas = filas('SELECT l.*, COUNT(lk.kit_id) n FROM listas l LEFT JOIN lista_kits lk ON lk.lista_id = l.id WHERE l.usuario_id = ? GROUP BY l.id ORDER BY l.nombre', [$uid]); ?>
		<div class="listas">
			<?php foreach ($listas as $l): ?><a href="/lista/<?= $l['id'] ?>" class="lista"><b><?= h($l['nombre']) ?></b><span><?= $l['n'] ?> kits</span></a><?php endforeach ?>
			<form method="post" action="/accion" class="lista nueva"><?= csrf() ?><input type="hidden" name="a" value="lista_nueva"><input type="hidden" name="volver" value="/?tab=listas">
				<input name="nombre" placeholder="Nueva lista" required><button class="btn">Crear</button></form>
		</div>
	<?php endif ?>
	<?php pagina('Hangar', ob_get_clean(), '/');
}

function pag_explorar(): never {
	$texto = trim((string)($_GET['q'] ?? ''));
	$gama = (string)($_GET['gama'] ?? ''); $serie = (string)($_GET['serie'] ?? '');
	$pagina = max(0, (int)($_GET['p'] ?? 0));
	$kits = buscar_kits($texto, ['gama' => $gama, 'serie' => $serie], 61, $pagina * 60);
	$mas = count($kits) > 60; $kits = array_slice($kits, 0, 60);
	ob_start(); ?>
	<header class="cabeza"><h1>Explorar</h1></header>
	<form class="buscador" method="get" action="/explorar">
		<input type="search" name="q" value="<?= h($texto) ?>" placeholder="Nombre, gama o JAN" autofocus>
		<button type="button" class="btn escanear" data-escanear="q" >Escanear</button>
		<select name="gama" onchange="this.form.submit()"><?= opciones(gamas_usadas(), $gama, 'Todas las gamas') ?></select>
		<select name="serie" onchange="this.form.submit()"><?= opciones(series(), $serie, 'Todas las series') ?></select>
		<button class="btn primario">Buscar</button>
	</form>
	<?= rejilla($kits, $texto !== '' ? 'No hay nada con «' . h($texto) . '». <a href="/nuevo?nombre=' . urlencode($texto) . '">Añádelo al catálogo</a>.' : 'El catálogo está vacío. <a href="/nuevo">Añade el primero</a>.') ?>
	<?php if ($pagina || $mas): $base = '/explorar?' . http_build_query(['q' => $texto, 'gama' => $gama, 'serie' => $serie]); ?>
	<nav class="paginas"><?php if ($pagina): ?><a class="btn" href="<?= h($base) ?>&p=<?= $pagina - 1 ?>">Anteriores</a><?php endif ?>
	<?php if ($mas): ?><a class="btn" href="<?= h($base) ?>&p=<?= $pagina + 1 ?>">Siguientes</a><?php endif ?></nav>
	<?php endif ?>
	<?php if ($texto !== '' && !$pagina && !preg_match('/^\d{8,13}$/', $texto)): $t = '/explorar/tienda?' . http_build_query(['q' => $texto, 'gama' => $gama]); ?>
	<section class="tienda" data-tienda="<?= h($t) ?>">
		<h2>En Geosan Battle</h2>
		<p class="vacio"><a href="<?= h($t) ?>">Buscar «<?= h($texto) ?>» en la tienda</a></p>
	</section>
	<?php endif ?>
	<?php pagina('Explorar', ob_get_clean(), '/explorar');
}

/** Los kits de la tienda para lo buscado en Explorar: la página los pide por fetch; sin JavaScript, se ve como página. */
function pag_tienda(): never {
	require_once __DIR__ . '/tienda.php';
	$texto = trim((string)($_GET['q'] ?? '')); $gama = (string)($_GET['gama'] ?? '');
	$html = tienda_html($texto, $gama);
	if (es_ajax()) { header('Content-Type: text/html; charset=utf-8'); echo $html; exit; }
	pagina('En Geosan Battle', '<header class="cabeza"><h1>«' . h($texto) . '» en Geosan Battle</h1></header>' . $html, '/explorar');
}

function pag_kit(int $id): never {
	$k = fila('SELECT k.*, c.nombre AS creador, e.nombre AS editor FROM kits k LEFT JOIN usuarios c ON c.id = k.creado_por LEFT JOIN usuarios e ON e.id = k.editado_por WHERE k.id = ?', [$id]);
	if (!$k) { http_response_code(404); pagina('No existe', '<h1>Ese kit no existe</h1>'); }
	$u = yo(); $c = csrf();
	$mio = fila('SELECT * FROM coleccion WHERE usuario_id = ? AND kit_id = ?', [$u['id'], $id]);
	$otros = filas("SELECT u.nombre, c.estado FROM coleccion c JOIN usuarios u ON u.id = c.usuario_id WHERE c.kit_id = ? AND u.id != ? AND u.activo = 1 ORDER BY c.estado, u.nombre", [$id, $u['id']]);
	$precios = precios_vigentes($id);
	$viejos = filas("SELECT tienda, precio, envio, visto FROM precios WHERE kit_id = ? AND visto < datetime('now', ?) ORDER BY visto DESC LIMIT 5", [$id, '-' . DIAS_PRECIO . ' days']);
	$pet = fila("SELECT * FROM peticiones WHERE kit_id = ? AND estado = 'pendiente' ORDER BY id DESC LIMIT 1", [$id]);
	$fotos = filas('SELECT f.*, u.nombre FROM fotos f JOIN usuarios u ON u.id = f.usuario_id WHERE f.kit_id = ? ORDER BY f.id', [$id]);
	$listas = filas('SELECT l.id, l.nombre, EXISTS(SELECT 1 FROM lista_kits WHERE lista_id = l.id AND kit_id = ?) AS dentro FROM listas l WHERE l.usuario_id = ? ORDER BY l.nombre', [$id, $u['id']]);
	$props = (int)valor("SELECT COUNT(*) FROM propuestas WHERE kit_id = ? AND estado = 'pendiente'", [$id]);
	$eur = fn($n) => number_format((float)$n, 2, ',', '.') . ' €';
	ob_start(); ?>
	<article class="ficha">
		<div class="ficha-img">
			<?php if ($fotos): ?><a href="/fotos/<?= h($fotos[0]['archivo']) ?>.webp"><img src="/fotos/<?= h($fotos[0]['archivo']) ?>.webp" alt=""></a>
			<?php else: ?><?= img_kit($k, 'grande') ?><?php endif ?>
		</div>
		<div class="ficha-datos">
			<div class="etiquetas"><?php if ($k['gama']): ?><span class="gama"><?= h($k['gama']) ?></span><?php endif ?>
				<?= $k['pbandai'] ? '<span class="chip pb">P-Bandai</span>' : '' ?><?= $k['limitada'] ? '<span class="chip lim">Limitada</span>' : '' ?></div>
			<h1><?= h($k['nombre']) ?></h1>
			<?php if ($k['variante'] || $k['nombre_ja']): ?><p class="sub"><?php if ($k['variante']): ?><span><?= h($k['variante']) ?></span><?php endif ?><?php if ($k['nombre_ja']): ?><span lang="ja"><?= h($k['nombre_ja']) ?></span><?php endif ?></p><?php endif ?>
			<dl class="datos">
				<?php foreach (['Serie' => $k['serie'], 'Escala' => $k['escala'], 'Número' => $k['numero'], 'Salida' => fecha_corta($k['fecha']),
					'PVP Japón' => $k['pvp_yen'] ? number_format((int)$k['pvp_yen'], 0, ',', '.') . ' ¥' : '', 'JAN' => $k['jan']] as $t => $v): if (!$v) continue; ?>
					<div><dt><?= $t ?></dt><dd><?= $t === 'Salida' ? $v : h((string)$v) ?></dd></div>
				<?php endforeach ?>
			</dl>
			<?php if (!$k['imagen_url'] && !$fotos): ?>
			<form method="post" action="/accion" class="enlinea"><?= $c ?><input type="hidden" name="a" value="kit_imagen"><input type="hidden" name="kit" value="<?= $id ?>"><button class="btn mini">Buscar imagen</button></form>
			<?php endif ?>
			<p class="enlaces">
				<?php if ($k['url_oficial']): ?><a href="<?= h($k['url_oficial']) ?>" target="_blank" rel="noopener noreferrer">Ficha oficial ↗</a><?php endif ?>
				<?php if ($k['url_dalong']): ?><a href="<?= h($k['url_dalong']) ?>" target="_blank" rel="noopener noreferrer">Dalong ↗</a><?php endif ?>
			</p>

			<form method="post" action="/accion" class="estados ajax"><?= $c ?><input type="hidden" name="a" value="estado"><input type="hidden" name="kit" value="<?= $id ?>">
				<?php foreach (ESTADOS as $e => $t): ?><button name="estado" value="<?= $e ?>" class="e-<?= $e ?> <?= ($mio['estado'] ?? '') === $e ? 'on' : '' ?>"><?= $t ?></button><?php endforeach ?>
				<?php if ($mio): ?><button name="estado" value="" class="quitar" title="Quitar de mi colección">✕</button><?php endif ?>
			</form>
			<?php if ($mio): ?>
			<form method="post" action="/accion" class="nota"><?= $c ?><input type="hidden" name="a" value="nota"><input type="hidden" name="kit" value="<?= $id ?>">
				<textarea name="notas" rows="2" placeholder="Notas"><?= h($mio['notas']) ?></textarea><button class="btn mini">Guardar nota</button></form>
			<?php endif ?>

			<details class="en-listas"><summary>Añadir a una lista</summary>
				<?php foreach ($listas as $l): ?>
					<form method="post" action="/accion" class="enlinea"><?= $c ?><input type="hidden" name="kit" value="<?= $id ?>"><input type="hidden" name="lista" value="<?= $l['id'] ?>"><input type="hidden" name="volver" value="/kit/<?= $id ?>">
					<button name="a" value="<?= $l['dentro'] ? 'lista_quitar' : 'lista_add' ?>" class="chip-f <?= $l['dentro'] ? 'on' : '' ?>"><?= $l['dentro'] ? '✓ ' : '+ ' ?><?= h($l['nombre']) ?></button></form>
				<?php endforeach ?>
				<form method="post" action="/accion" class="enlinea"><?= $c ?><input type="hidden" name="a" value="lista_nueva"><input type="hidden" name="kit" value="<?= $id ?>"><input type="hidden" name="volver" value="/kit/<?= $id ?>">
					<input name="nombre" placeholder="Lista nueva" required><button class="btn mini">Crear</button></form>
			</details>
		</div>
	</article>

	<div class="columnas">
	<section class="caja precios">
		<h2>Precios</h2>
		<?php if ($precios): ?>
		<table class="tabla">
			<?php foreach ($precios as $i => $p): ?>
			<tr class="<?= $i ? '' : 'mejor-fila' ?>">
				<td><?php if ($p['url']): ?><a href="<?= h($p['url']) ?>" target="_blank" rel="noopener noreferrer nofollow"><?= h($p['tienda']) ?> ↗</a><?php else: ?><?= h($p['tienda']) ?><?php endif ?>
					<?php if ($p['stock']): ?><br><small class="gris"><?= h($p['stock']) ?></small><?php endif ?></td>
				<td class="num"><b><?= $eur($p['precio'] + ($p['envio'] ?? 0)) ?></b><br><small class="gris"><?= $p['envio'] === null ? 'envío ¿?' : ($p['envio'] > 0 ? $eur($p['precio']) . ' + ' . $eur($p['envio']) . ' envío' : 'envío gratis') ?></small></td>
				<td class="gris"><small>visto el <?= fecha_corta(substr($p['visto'], 0, 10)) ?><br>por <?= h($p['autor']) ?></small></td>
			</tr>
			<?php endforeach ?>
		</table>
		<?php else: ?><p class="vacio">Sin precios de los últimos <?= DIAS_PRECIO ?> días.</p><?php endif ?>
		<?php if ($viejos && !$precios): ?><p class="gris"><small>Antes: <?= implode(', ', array_map(fn($p) => h($p['tienda']) . ' ' . $eur($p['precio'] + ($p['envio'] ?? 0)) . ' (' . fecha_corta(substr($p['visto'], 0, 10)) . ')', $viejos)) ?></small></p><?php endif ?>
		<?php if ($pet): ?><p class="pendiente">Precios pedidos el <?= fecha_corta(substr($pet['creado'], 0, 10)) ?></p>
		<?php else: ?><form method="post" action="/accion"><?= $c ?><input type="hidden" name="a" value="peticion"><input type="hidden" name="kit" value="<?= $id ?>"><button class="btn primario">Buscar precios con mi IA</button></form><?php endif ?>
	</section>

	<section class="caja">
		<h2>En el grupo</h2>
		<?php if (!$otros): ?><p class="vacio">Nadie más lo tiene ni lo quiere todavía.</p><?php endif ?>
		<ul class="gente"><?php foreach ($otros as $o): ?><li><a href="/amigos/<?= urlencode($o['nombre']) ?>"><?= h($o['nombre']) ?></a> <?= chip_estado($o['estado']) ?></li><?php endforeach ?></ul>
	</section>
	</div>

	<section class="caja">
		<h2>Fotos</h2>
		<div class="fotos">
			<?php foreach ($fotos as $f): ?>
			<figure><a href="/fotos/<?= h($f['archivo']) ?>.webp"><img src="/fotos/<?= h($f['archivo']) ?>_m.webp" alt="" loading="lazy"></a>
				<figcaption><?= h($f['nombre']) ?>
				<?php if ($f['usuario_id'] == $u['id'] || $u['admin']): ?><form method="post" action="/accion" class="enlinea"><?= $c ?><input type="hidden" name="a" value="foto_borrar"><input type="hidden" name="foto" value="<?= $f['id'] ?>"><button class="x" data-confirmar="¿Borrar esta foto?">✕</button></form><?php endif ?>
				</figcaption></figure>
			<?php endforeach ?>
			<form method="post" action="/accion" enctype="multipart/form-data" class="subir"><?= $c ?><input type="hidden" name="a" value="foto"><input type="hidden" name="kit" value="<?= $id ?>">
				<label><input type="file" name="foto" accept="image/*" onchange="this.form.submit()" hidden><span>Subir foto</span></label></form>
		</div>
	</section>

	<details class="caja" id="editar"><summary><h2>Editar ficha</h2></summary>
		<?php if ($props): ?><p class="pendiente"><?= $props ?> cambio(s) propuesto(s) por IAs esperando revisión<?= $u['admin'] ? ' en <a href="/admin#propuestas">Admin</a>' : '' ?>.</p><?php endif ?>
		<?= form_kit($k, 'kit_editar') ?>
		<p class="gris"><small>Añadido por <?= h($k['creador'] ?? '¿?') ?> (<?= h($k['origen'] ?? '') ?>) el <?= fecha_corta(substr($k['creado'], 0, 10)) ?><?= $k['editado'] ? ', editado por ' . h($k['editor']) . ' el ' . fecha_corta(substr($k['editado'], 0, 10)) : '' ?></small></p>
		<?php if ($u['admin']): ?><form method="post" action="/accion"><?= $c ?><input type="hidden" name="a" value="kit_borrar"><input type="hidden" name="kit" value="<?= $id ?>"><button class="btn peligro mini" data-confirmar="Se borra el kit del catálogo, con sus fotos y precios, y de todas las colecciones. ¿Seguro?">Borrar kit</button></form><?php endif ?>
	</details>
	<?php pagina($k['nombre'], ob_get_clean(), '/explorar');
}

function form_kit(array $k, string $accion): string {
	$c = csrf();
	$v = fn($c) => h((string)($k[$c] ?? ''));
	$gamas = array_combine(array_keys(GAMAS), array_keys(GAMAS));
	ob_start(); ?>
	<form method="post" action="/accion" enctype="multipart/form-data" class="formu kit-form"><?= $c ?>
		<input type="hidden" name="a" value="<?= $accion ?>"><?php if (!empty($k['id'])): ?><input type="hidden" name="kit" value="<?= (int)$k['id'] ?>"><?php endif ?>
		<label class="ancho">Código JAN (el de barras de la caja)
			<span class="con-boton"><input name="jan" value="<?= $v('jan') ?>" inputmode="numeric" pattern="\d{13}" placeholder="4573102…" data-jan>
			<button type="button" class="btn escanear" data-escanear="jan">Escanear</button></span>
			<small class="jan-ok"></small></label>
		<label class="ancho">Nombre<input name="nombre" value="<?= $v('nombre') ?>" required placeholder="Gundam Exia"></label>
		<label>Gama<select name="gama" data-gama><?= opciones($gamas, $k['gama'] ?? '', '—') ?></select></label>
		<label>Escala<input name="escala" value="<?= $v('escala') ?>" placeholder="1/144" data-escala></label>
		<label>Serie<input name="serie" value="<?= $v('serie') ?>" list="series" placeholder="Mobile Suit Gundam 00"></label>
		<label>Número<input name="numero" value="<?= $v('numero') ?>" placeholder="HG 00 #01"></label>
		<label>Variante<input name="variante" value="<?= $v('variante') ?>" placeholder="Revive, Clear Color, Ver.Ka…"></label>
		<label>Nombre japonés<input name="nombre_ja" value="<?= $v('nombre_ja') ?>"></label>
		<label>Salida<input name="fecha" value="<?= $v('fecha') ?>" placeholder="2007-11"></label>
		<label>PVP en yenes<input name="pvp_yen" value="<?= $v('pvp_yen') ?>" inputmode="numeric"></label>
		<label class="check"><input type="checkbox" name="limitada" value="1" <?= !empty($k['limitada']) ? 'checked' : '' ?>> Edición limitada</label>
		<label class="check"><input type="checkbox" name="pbandai" value="1" <?= !empty($k['pbandai']) ? 'checked' : '' ?>> P-Bandai</label>
		<label class="ancho">Imagen (enlace a la ficha oficial)<input name="imagen_url" value="<?= $v('imagen_url') ?>" type="url"></label>
		<label>Ficha oficial<input name="url_oficial" value="<?= $v('url_oficial') ?>" type="url"></label>
		<label>Ficha de Dalong<input name="url_dalong" value="<?= $v('url_dalong') ?>" type="url"></label>
		<?php if ($accion === 'kit_nuevo'): ?>
			<label>Tu foto<input type="file" name="foto" accept="image/*"></label>
			<label>En mi colección<select name="estado"><?= opciones(ESTADOS, $k['estado'] ?? '', 'No') ?></select></label>
		<?php endif ?>
		<datalist id="series"><?php foreach (series() as $s): ?><option value="<?= h($s) ?>"><?php endforeach ?></datalist>
		<button class="btn primario ancho"><?= $accion === 'kit_nuevo' ? 'Añadir al catálogo' : 'Guardar cambios' ?></button>
	</form>
	<?php return ob_get_clean();
}

function pag_nuevo(): never {
	$k = $_SESSION['form'] ?? array_intersect_key($_GET, array_flip(['nombre', 'jan'])); unset($_SESSION['form']);
	$cuerpo = '<header class="cabeza"><h1>Añadir un kit</h1></header>
		<div class="caja">' . form_kit($k, 'kit_nuevo') . '</div>';
	pagina('Añadir', $cuerpo, '/nuevo');
}

function pag_amigos(): never {
	$gente = filas("SELECT u.nombre,
		SUM(c.estado NOT IN ('deseado')) AS tiene, SUM(c.estado IN ('montado','pintado')) AS hechos, SUM(c.estado = 'deseado') AS quiere,
		(SELECT GROUP_CONCAT(nombre, ', ') FROM usuarios i WHERE i.dueno_id = u.id AND i.tipo = 'ia' AND i.activo = 1) AS ias
		FROM usuarios u LEFT JOIN coleccion c ON c.usuario_id = u.id WHERE u.tipo = 'humano' AND u.activo = 1 GROUP BY u.id ORDER BY tiene DESC, u.nombre");
	$ultimos = filas("SELECT u.nombre, c.estado, c.actualizado, k.id, k.nombre AS kit, k.gama FROM coleccion c JOIN usuarios u ON u.id = c.usuario_id
		JOIN kits k ON k.id = c.kit_id WHERE u.activo = 1 ORDER BY c.actualizado DESC LIMIT 15");
	$deseados = filas("SELECT k.*, GROUP_CONCAT(u.nombre, ', ') AS quieren, COUNT(*) AS n FROM coleccion c JOIN usuarios u ON u.id = c.usuario_id
		JOIN kits k ON k.id = c.kit_id WHERE c.estado = 'deseado' AND u.tipo = 'humano' AND u.activo = 1 GROUP BY k.id ORDER BY n DESC, MAX(c.actualizado) DESC");
	$mios = estados_mios($deseados);
	ob_start(); ?>
	<header class="cabeza"><h1>Amigos</h1></header>
	<div class="amigos">
	<?php foreach ($gente as $g): ?>
		<a href="/amigos/<?= urlencode($g['nombre']) ?>" class="amigo">
			<span class="avatar"><?= h(mb_strtoupper(mb_substr($g['nombre'], 0, 1))) ?></span>
			<b><?= h($g['nombre']) ?></b>
			<span><?= (int)$g['tiene'] ?> en el hangar, <?= (int)$g['hechos'] ?> terminados, <?= (int)$g['quiere'] ?> deseados</span>
			<?php if ($g['ias']): ?><small class="gris">IA: <?= h($g['ias']) ?></small><?php endif ?>
		</a>
	<?php endforeach ?>
	</div>
	<h2 class="seccion">Lo que quiere el grupo <small><?= count($deseados) ?></small></h2>
	<?php if (!$deseados): ?><p class="vacio">Nadie ha marcado deseos todavía. Pulsa ♥ en cualquier kit.</p>
	<?php else: ?><div class="rejilla"><?php foreach ($deseados as $k) echo tarjeta($k, $mios[$k['id']] ?? null, '<div class="quieren">' . ($k['n'] > 1 ? 'Lo quieren ' : 'Lo quiere ') . h($k['quieren']) . '</div>') ?></div><?php endif ?>
	<section class="caja"><h2>Lo último</h2><ul class="actividad">
		<?php foreach ($ultimos as $x): ?><li><b><?= h($x['nombre']) ?></b> <?= chip_estado($x['estado']) ?> <a href="/kit/<?= $x['id'] ?>"><?= h(trim($x['gama'] . ' ' . $x['kit'])) ?></a> <small class="gris"><?= fecha_corta(substr($x['actualizado'], 0, 10)) ?></small></li><?php endforeach ?>
	</ul></section>
	<?php pagina('Amigos', ob_get_clean(), '/amigos');
}

function pag_amigo(string $nombre): never {
	$a = fila("SELECT * FROM usuarios WHERE nombre = ? AND tipo = 'humano' AND activo = 1", [$nombre]);
	if (!$a) ir('/amigos');
	ob_start(); ?>
	<header class="cabeza"><h1>La colección de <?= h($a['nombre']) ?></h1><a href="/amigos" class="btn">Amigos</a></header>
	<?php foreach (['montando' => 'Montando', 'sin_montar' => 'En la estantería', 'montado' => 'Montados', 'pintado' => 'Pintados', 'deseado' => 'Quiere'] as $e => $t):
		$kits = filas('SELECT k.* FROM coleccion c JOIN kits k ON k.id = c.kit_id WHERE c.usuario_id = ? AND c.estado = ? ORDER BY c.actualizado DESC', [$a['id'], $e]);
		if (!$kits) continue; ?>
		<h2 class="seccion"><?= $t ?> <small><?= count($kits) ?></small></h2>
		<?= rejilla($kits) ?>
	<?php endforeach ?>
	<?php pagina($a['nombre'], ob_get_clean(), '/amigos');
}

function pag_lista(int $id): never {
	$l = fila('SELECT l.*, u.nombre AS dueno FROM listas l JOIN usuarios u ON u.id = l.usuario_id WHERE l.id = ?', [$id]);
	if (!$l) ir('/?tab=listas');
	$mia = $l['usuario_id'] == yo()['id'];
	$kits = filas('SELECT k.* FROM lista_kits lk JOIN kits k ON k.id = lk.kit_id WHERE lk.lista_id = ? ORDER BY k.nombre', [$id]);
	$c = csrf();
	$cuerpo = '<header class="cabeza"><h1>' . h($l['nombre']) . '</h1>' . ($mia ? '<form method="post" action="/accion">' . $c . '<input type="hidden" name="a" value="lista_borrar"><input type="hidden" name="lista" value="' . $id . '"><button class="btn mini" data-confirmar="¿Borrar la lista? Los kits siguen en tu colección.">Borrar lista</button></form>' : '<span class="gris">de ' . h($l['dueno']) . '</span>') . '</header>'
		. rejilla($kits, 'Lista vacía. Añade kits desde su ficha.');
	pagina($l['nombre'], $cuerpo, '/');
}

function pag_perfil(): never {
	$u = yo(); $c = csrf();
	$ias = filas("SELECT nombre, (SELECT MAX(creado) FROM cambios WHERE usuario_id = usuarios.id) AS ultimo FROM usuarios WHERE dueno_id = ? AND tipo = 'ia' AND activo = 1", [$u['id']]);
	ob_start(); ?>
	<header class="cabeza"><h1><?= h($u['nombre']) ?></h1>
		<form method="post" action="/accion"><?= $c ?><input type="hidden" name="a" value="salir"><button class="btn">Salir</button></form></header>
	<div class="columnas">
	<section class="caja"><h2>Tus IAs</h2>
		<?php if (!$ias): ?><p class="vacio">No tienes ninguna. Pídele a Nai un usuario para la tuya: le dará un token y la <a href="/guia">guía</a>.</p><?php endif ?>
		<ul class="gente"><?php foreach ($ias as $i): ?><li><b><?= h($i['nombre']) ?></b> <small class="gris">última actividad: <?= h($i['ultimo'] ? substr($i['ultimo'], 0, 16) : 'ninguna') ?></small></li><?php endforeach ?></ul>
		<form method="post" action="/accion" class="formu"><?= $c ?><input type="hidden" name="a" value="ia_coleccion">
			<label class="check"><input type="checkbox" name="si" value="1" <?= $u['ia_coleccion'] ? 'checked' : '' ?> onchange="this.form.submit()"> Mis IAs pueden apuntar kits en mi colección</label></form>
	</section>
	<?php if (is_file(CORREO)): ?>
	<section class="caja"><h2>Correo</h2>
		<?php if (!empty($_SESSION['correo'])): ?>
		<form method="post" action="/accion" class="formu"><?= $c ?><input type="hidden" name="a" value="correo_ok">
			<p>Código enviado a <b><?= h($_SESSION['correo']) ?></b></p>
			<label>Código<input name="codigo" inputmode="numeric" autocomplete="one-time-code" pattern="\d{6}" maxlength="6" required></label>
			<button class="btn primario">Guardar correo</button></form>
		<?php else: ?>
		<form method="post" action="/accion" class="formu"><?= $c ?><input type="hidden" name="a" value="codigo">
			<label>Correo<input name="correo" type="email" autocomplete="email" value="<?= h($u['correo']) ?>" required></label>
			<button class="btn primario">Enviarme un código</button></form>
		<?php endif ?>
	</section>
	<?php endif ?>
	<?php if ($u['pass_hash']): ?>
	<section class="caja"><h2>Cambiar contraseña</h2>
		<form method="post" action="/accion" class="formu"><?= $c ?><input type="hidden" name="a" value="pass">
			<label>Actual<input type="password" name="actual" autocomplete="current-password" required></label>
			<label>Nueva<input type="password" name="nueva" autocomplete="new-password" minlength="8" required></label>
			<button class="btn primario">Cambiar</button></form>
	</section>
	<?php endif ?>
	</div>
	<?php pagina('Perfil', ob_get_clean(), '/perfil');
}

function pag_entrar(): never {
	if (isset($_GET['otro'])) { unset($_SESSION['correo']); ir('/entrar'); }
	$correo = $_SESSION['correo'] ?? '';
	$c = csrf();
	ob_start(); ?>
	<div class="entrar">
		<img src="/assets/icono.svg" alt="" width="72">
		<h1>Gundam-IABase</h1>
		<?php if ($correo): ?>
		<form method="post" action="/accion" class="formu"><?= $c ?><input type="hidden" name="a" value="entrar_codigo">
			<p>Código enviado a <b><?= h($correo) ?></b></p>
			<label>Código<input name="codigo" inputmode="numeric" autocomplete="one-time-code" pattern="\d{6}" maxlength="6" required autofocus></label>
			<?php if (!fila('SELECT id FROM usuarios WHERE correo = ?', [$correo])): ?>
			<label>Tu nombre<input name="nombre" autocomplete="nickname" minlength="2" maxlength="30" required></label>
			<?php endif ?>
			<button class="btn primario">Entrar</button>
			<a href="/entrar?otro">Usar otro correo</a>
		</form>
		<?php elseif (is_file(CORREO)): ?>
		<form method="post" action="/accion" class="formu"><?= $c ?><input type="hidden" name="a" value="codigo">
			<label>Correo<input name="correo" type="email" autocomplete="email" required autofocus></label>
			<button class="btn primario">Enviarme un código</button>
		</form>
		<details><summary>Con usuario y contraseña</summary><?= form_entrar($c, 'btn') ?></details>
		<?php else: ?>
		<?= form_entrar($c, 'btn primario') ?>
		<?php endif ?>
	</div>
	<?php pagina('Entrar', ob_get_clean());
}

function form_entrar(string $c, string $boton): string {
	return '<form method="post" action="/accion" class="formu">' . $c . '<input type="hidden" name="a" value="entrar">
		<label>Usuario<input name="nombre" autocomplete="username" required></label>
		<label>Contraseña<input name="pass" type="password" autocomplete="current-password" required></label>
		<button class="' . $boton . '">Entrar</button></form>';
}

function pag_guia(): never {
	$md = file_get_contents(__DIR__ . '/guia.md');
	$md = str_replace('{BASE}', 'https://' . ($_SERVER['HTTP_HOST'] ?? 'gunpla.knight64.es'), $md);
	$html = h($md);
	$html = preg_replace('/^### (.*)$/m', '<h3>$1</h3>', $html);
	$html = preg_replace('/^## (.*)$/m', '<h2>$1</h2>', $html);
	$html = preg_replace('/^# (.*)$/m', '<h1>$1</h1>', $html);
	$html = preg_replace_callback('/```\w*\n(.*?)```/s', fn($m) => '<pre>' . $m[1] . '</pre>', $html);
	$html = preg_replace('/`([^`\n]+)`/', '<code>$1</code>', $html);
	$html = preg_replace('/\*\*([^*]+)\*\*/', '<b>$1</b>', $html);
	$html = preg_replace('/^- (.*)$/m', '<li>$1</li>', $html);
	$html = preg_replace('/\n\n+/', "\n<p></p>\n", $html);
	pagina('Guía para IAs', '<div class="guia-md"><p class="gris">También en texto plano, para pasársela a tu IA: <a href="/guia.md">/guia.md</a></p>' . $html . '</div>', '/guia');
}

function pag_admin_cargar(): never { require __DIR__ . '/admin.php'; pag_admin(); }
