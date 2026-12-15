<?php
// Administración: usuarios humanos e IAs, propuestas de las IAs, sugerencias y registro de cambios.
declare(strict_types=1);

function acciones_admin(string $a, array $u): never {
	$uid = (int)$u['id'];
	$id = (int)($_POST['id'] ?? 0);
	switch ($a) {
		case 'humano_nuevo':
			$n = trim((string)$_POST['nombre']);
			if (!preg_match('/^[\p{L}\p{N}_.-]{2,30}$/u', $n)) { aviso('Nombre no válido: de 2 a 30 letras, números, punto, guion o guion bajo.', 'error'); ir('/admin'); }
			if (fila('SELECT id FROM usuarios WHERE nombre = ?', [$n])) { aviso('Ese nombre ya existe.', 'error'); ir('/admin'); }
			$pass = substr(str_replace(['+', '/', '='], '', base64_encode(random_bytes(12))), 0, 12);
			q("INSERT INTO usuarios(nombre, tipo, pass_hash) VALUES (?, 'humano', ?)", [$n, password_hash($pass, PASSWORD_DEFAULT)]);
			registrar($uid, 'crear_humano', 'usuario:' . db()->lastInsertRowID(), $n);
			aviso('Usuario <b>' . h($n) . '</b> creado. Su contraseña provisional, que solo se ve ahora: <code class="secreto">' . h($pass) . '</code>');
			ir('/admin');

		case 'ia_nueva':
			$n = trim((string)$_POST['nombre']);
			$dueno = fila("SELECT * FROM usuarios WHERE id = ? AND tipo = 'humano'", [(int)$_POST['dueno']]);
			if (!$dueno || !preg_match('/^[\p{L}\p{N}_.-]{2,30}$/u', $n) || fila('SELECT id FROM usuarios WHERE nombre = ?', [$n])) {
				aviso('Nombre no válido o ya usado, o falta el humano dueño.', 'error'); ir('/admin');
			}
			$token = 'gib_' . aleatorio(24);
			q("INSERT INTO usuarios(nombre, tipo, dueno_id, token_hash) VALUES (?, 'ia', ?, ?)", [$n, $dueno['id'], hash('sha256', $token)]);
			registrar($uid, 'crear_ia', 'usuario:' . db()->lastInsertRowID(), $n);
			aviso('IA <b>' . h($n) . '</b> creada para ' . h($dueno['nombre']) . '. Su token, que solo se ve ahora: <code class="secreto">' . h($token) . '</code><br>Pásaselo junto con la guía: <code>' . h(url_base()) . '/guia.md</code>');
			ir('/admin');

		case 'token_nuevo':
			$ia = fila("SELECT * FROM usuarios WHERE id = ? AND tipo = 'ia'", [$id]);
			if ($ia) {
				$token = 'gib_' . aleatorio(24);
				q('UPDATE usuarios SET token_hash = ? WHERE id = ?', [hash('sha256', $token), $id]);
				registrar($uid, 'token_nuevo', "usuario:$id");
				aviso('Token nuevo para <b>' . h($ia['nombre']) . '</b> (el anterior ya no vale): <code class="secreto">' . h($token) . '</code>');
			}
			ir('/admin');

		case 'pass_reset':
			$h = fila("SELECT * FROM usuarios WHERE id = ? AND tipo = 'humano'", [$id]);
			if ($h) {
				$pass = substr(str_replace(['+', '/', '='], '', base64_encode(random_bytes(12))), 0, 12);
				q('UPDATE usuarios SET pass_hash = ? WHERE id = ?', [password_hash($pass, PASSWORD_DEFAULT), $id]);
				registrar($uid, 'pass_reset', "usuario:$id");
				aviso('Contraseña provisional para <b>' . h($h['nombre']) . '</b>: <code class="secreto">' . h($pass) . '</code>');
			}
			ir('/admin');

		case 'activo':
		case 'hacer_admin':
			if ($id === $uid) { aviso('No puedes cambiarte eso a ti mismo.', 'error'); ir('/admin'); }
			$col = $a === 'activo' ? 'activo' : 'admin';
			q("UPDATE usuarios SET $col = 1 - $col WHERE id = ?", [$id]);
			registrar($uid, $a, "usuario:$id");
			ir('/admin');

		case 'propuesta_ok':
		case 'propuesta_no':
			$ids = array_map('intval', (array)($_POST['ids'] ?? [$id]));
			$hechas = 0;
			foreach ($ids as $pid) {
				$p = fila("SELECT * FROM propuestas WHERE id = ? AND estado = 'pendiente'", [$pid]);
				if (!$p) continue;
				if ($a === 'propuesta_ok') {
					$r = aplicar_propuesta($p);
					if ($r !== true) { aviso('Propuesta ' . $pid . ': ' . h($r), 'error'); continue; }
				}
				q('UPDATE propuestas SET estado = ?, revisado_por = ?, revisado = CURRENT_TIMESTAMP WHERE id = ?',
					[$a === 'propuesta_ok' ? 'aprobada' : 'rechazada', $uid, $pid]);
				$hechas++;
			}
			if ($hechas) aviso($hechas . ($a === 'propuesta_ok' ? ' aprobada(s).' : ' rechazada(s).'));
			ir('/admin#propuestas');

		case 'propuesta_deshacer':
			$p = fila("SELECT * FROM propuestas WHERE id = ? AND estado = 'aprobada'", [$id]);
			if (!$p) { aviso('Esa propuesta no está aprobada.', 'error'); ir('/admin#aprobadas'); }
			$r = deshacer_propuesta($p, $uid);
			if ($r !== true) { aviso('Propuesta ' . $id . ': ' . h($r), 'error'); ir('/admin#aprobadas'); }
			q("UPDATE propuestas SET estado = 'deshecha', revisado_por = ?, revisado = CURRENT_TIMESTAMP WHERE id = ?", [$uid, $id]);
			aviso('Propuesta ' . $id . ' deshecha.');
			ir('/admin#aprobadas');

		case 'sugerencia_vista':
			q("UPDATE sugerencias SET estado = 'vista' WHERE id = ?", [$id]);
			ir('/admin#sugerencias');
	}
	ir('/');
}

/** Aplica una propuesta de una IA al catálogo: crea el kit o cambia sus campos. Devuelve true o el error. */
function aplicar_propuesta(array $p) {
	$d = json_decode($p['datos'], true) ?: [];
	[$d, $err] = limpiar_kit($d, !$p['kit_id']);
	if ($err) return implode(' ', $err);
	if ($p['kit_id']) {
		if (!fila('SELECT id FROM kits WHERE id = ?', [$p['kit_id']])) return 'el kit ya no existe';
		if ($dup = kit_duplicado($d + fila('SELECT * FROM kits WHERE id = ?', [$p['kit_id']]), (int)$p['kit_id'])) return 'chocaría con el kit ' . $dup['id'];
		$actual = fila('SELECT * FROM kits WHERE id = ?', [$p['kit_id']]);
		q('UPDATE propuestas SET antes = ? WHERE id = ?', [json_encode(array_intersect_key($actual, $d), JSON_UNESCAPED_UNICODE), $p['id']]);
		editar_kit((int)$p['kit_id'], $d, (int)$p['autor_id']);
	} else {
		if ($dup = kit_duplicado($d)) return 'ya existe como kit ' . $dup['id'];
		$d['origen'] = $d['origen'] ?? 'ia';
		$kid = crear_kit($d, (int)$p['autor_id']);
		static $buscadas = 0;
		if (empty($d['imagen_url']) && $buscadas++ < 3) { require_once __DIR__ . '/imagenes.php'; completar_imagen($kid, (int)$p['autor_id']); } // pocas por tanda: cada búsqueda tarda unos segundos
		q('UPDATE propuestas SET kit_id = ?, antes = ? WHERE id = ?', [$kid, '{"__nuevo":true}', $p['id']]);
	}
	return true;
}

/**
 * Deshace una propuesta ya aprobada. Un cambio vuelve a los valores de antes, salvo que alguien haya tocado
 * esos campos después; un kit nuevo se borra, salvo que ya esté en la colección de alguien o en una lista.
 * Devuelve true o el motivo por el que no se puede.
 */
function deshacer_propuesta(array $p, int $uid) {
	$kid = (int)$p['kit_id'];
	$kit = $kid ? fila('SELECT * FROM kits WHERE id = ?', [$kid]) : null;
	if (!$kit) return 'el kit ya no existe';
	$datos = json_decode($p['datos'], true) ?: [];
	if ($p['antes'] === null) return 'se aprobó antes de que se guardaran los valores anteriores';
	$antes = json_decode($p['antes'], true) ?: [];
	if (!empty($antes['__nuevo'])) {
		if (valor('SELECT COUNT(*) FROM coleccion WHERE kit_id = ?', [$kid]) || valor('SELECT COUNT(*) FROM lista_kits WHERE kit_id = ?', [$kid]))
			return 'ya está en la colección o en una lista de alguien';
		registrar($uid, 'deshacer_propuesta', "kit:$kid", $kit);
		foreach (filas('SELECT archivo FROM fotos WHERE kit_id = ?', [$kid]) as $f) foreach (['', '_m'] as $sufijo) @unlink(FOTOS . "/{$f['archivo']}$sufijo.webp");
		q('UPDATE propuestas SET kit_id = NULL WHERE id = ?', [$p['id']]); // para que el borrado del kit no se lleve esta propuesta (quedará como «deshecha»)
		q('DELETE FROM precios WHERE kit_id = ?', [$kid]);
		q('DELETE FROM kits WHERE id = ?', [$kid]);
		return true;
	}
	[$limpio] = limpiar_kit($datos, false);
	foreach ($limpio as $campo => $v) {
		if ((string)($kit[$campo] ?? '') !== (string)$v) return "«{$campo}» se cambió después de aprobar esta propuesta";
	}
	if ($dup = kit_duplicado($antes + $kit, $kid)) return 'chocaría con el kit ' . $dup['id'];
	editar_kit($kid, $antes, $uid);
	registrar($uid, 'deshacer_propuesta', "kit:$kid", $antes);
	return true;
}

function url_base(): string { return 'https://' . ($_SERVER['HTTP_HOST'] ?? 'gunpla.knight64.es'); }

function pag_admin(): never {
	$u = yo();
	if (!$u['admin']) ir('/');
	$c = csrf();
	$usuarios = filas("SELECT u.*, d.nombre AS dueno,
		(SELECT COUNT(*) FROM coleccion WHERE usuario_id = u.id) AS kits,
		(SELECT MAX(creado) FROM cambios WHERE usuario_id = u.id) AS ultimo
		FROM usuarios u LEFT JOIN usuarios d ON d.id = u.dueno_id ORDER BY u.tipo DESC, u.nombre");
	$humanos = array_filter($usuarios, fn($x) => $x['tipo'] === 'humano');
	$props = filas("SELECT p.*, u.nombre AS autor, k.nombre AS kit_nombre FROM propuestas p JOIN usuarios u ON u.id = p.autor_id
		LEFT JOIN kits k ON k.id = p.kit_id WHERE p.estado = 'pendiente' ORDER BY p.id LIMIT 200");
	$aprobadas = filas("SELECT p.*, u.nombre AS autor, k.nombre AS kit_nombre FROM propuestas p JOIN usuarios u ON u.id = p.autor_id
		LEFT JOIN kits k ON k.id = p.kit_id WHERE p.estado = 'aprobada' ORDER BY p.revisado DESC, p.id DESC LIMIT 20");
	$sugs = filas("SELECT s.*, u.nombre AS autor FROM sugerencias s JOIN usuarios u ON u.id = s.autor_id ORDER BY s.estado = 'vista', s.id DESC LIMIT 50");
	$cambios = filas('SELECT c.*, u.nombre FROM cambios c LEFT JOIN usuarios u ON u.id = c.usuario_id ORDER BY c.id DESC LIMIT 80');
	ob_start(); ?>
	<h1>Administración</h1>
	<section class="caja">
		<h2>Usuarios</h2>
		<div class="tabla-scroll"><table class="tabla">
			<tr><th>Nombre</th><th>Tipo</th><th>Kits</th><th>Última actividad</th><th></th></tr>
			<?php foreach ($usuarios as $x): ?>
			<tr class="<?= $x['activo'] ? '' : 'apagado' ?>">
				<td><b><?= h($x['nombre']) ?></b><?= $x['admin'] ? ' <span class="chip">admin</span>' : '' ?></td>
				<td><?= $x['tipo'] === 'ia' ? 'IA de ' . h($x['dueno']) : 'humano' ?></td>
				<td><?= $x['tipo'] === 'humano' ? $x['kits'] : '' ?></td>
				<td><?= h($x['ultimo'] ? substr($x['ultimo'], 0, 16) : '—') ?></td>
				<td class="acciones">
					<form method="post" action="/accion"><?= $c ?><input type="hidden" name="id" value="<?= $x['id'] ?>">
					<?php if ($x['tipo'] === 'ia'): ?><button name="a" value="token_nuevo" class="btn mini" data-confirmar="El token actual dejará de funcionar. ¿Seguro?">Token nuevo</button>
					<?php else: ?><button name="a" value="pass_reset" class="btn mini" data-confirmar="¿Poner una contraseña provisional nueva?">Contraseña</button>
					<?php if ($x['id'] != $u['id']): ?><button name="a" value="hacer_admin" class="btn mini"><?= $x['admin'] ? 'Quitar admin' : 'Hacer admin' ?></button><?php endif ?><?php endif ?>
					<?php if ($x['id'] != $u['id']): ?><button name="a" value="activo" class="btn mini"><?= $x['activo'] ? 'Desactivar' : 'Activar' ?></button><?php endif ?>
					</form>
				</td>
			</tr>
			<?php endforeach ?>
		</table></div>
		<div class="dos">
			<form method="post" action="/accion" class="formu"><?= $c ?><input type="hidden" name="a" value="humano_nuevo">
				<h3>Nuevo amigo</h3>
				<label>Nombre de usuario<input name="nombre" required pattern="[\p{L}\p{N}_.\-]{2,30}"></label>
				<button class="btn primario">Crear con contraseña provisional</button>
			</form>
			<form method="post" action="/accion" class="formu"><?= $c ?><input type="hidden" name="a" value="ia_nueva">
				<h3>Nueva IA</h3>
				<label>Nombre de la IA<input name="nombre" required placeholder="megazord"></label>
				<label>Trabaja para<select name="dueno"><?php foreach ($humanos as $x): ?><option value="<?= $x['id'] ?>"><?= h($x['nombre']) ?></option><?php endforeach ?></select></label>
				<button class="btn primario">Crear y ver su token</button>
			</form>
		</div>
	</section>

	<section class="caja" id="propuestas">
		<h2>Propuestas de las IAs <small><?= count($props) ?> pendientes</small></h2>
		<?php if (!$props): ?><p class="vacio">Nada que revisar.</p><?php else: ?>
		<form method="post" action="/accion"><?= $c ?>
			<div class="barra"><label><input type="checkbox" data-todas> Todas</label>
				<button name="a" value="propuesta_ok" class="btn primario mini">Aprobar marcadas</button>
				<button name="a" value="propuesta_no" class="btn mini">Rechazar marcadas</button></div>
			<?php foreach ($props as $p): $d = json_decode($p['datos'], true) ?: []; $k = $p['kit_id'] ? fila('SELECT * FROM kits WHERE id = ?', [$p['kit_id']]) : null; ?>
			<div class="propuesta">
				<label class="marca-p"><input type="checkbox" name="ids[]" value="<?= $p['id'] ?>"></label>
				<div>
					<b><?= $k ? 'Cambio en <a href="/kit/' . $k['id'] . '">' . h($k['nombre']) . '</a>' : 'Kit nuevo' ?></b>
					<span class="gris">de <?= h($p['autor']) ?>, <?= h(substr($p['creado'], 0, 16)) ?></span>
					<table class="dif">
					<?php foreach ($d as $campo => $v): ?>
						<tr><th><?= h($campo) ?></th>
						<?php if ($k): ?><td class="antes"><?= h((string)($k[$campo] ?? '')) ?></td><?php endif ?>
						<td class="despues"><?php if ($campo === 'imagen_url' && $v): ?><img src="<?= h((string)$v) ?>" referrerpolicy="no-referrer" alt="" class="mini-img"><br><?php endif ?><?= h(is_scalar($v) ? (string)$v : json_encode($v)) ?></td></tr>
					<?php endforeach ?>
					</table>
				</div>
			</div>
			<?php endforeach ?>
		</form>
		<?php endif ?>
	</section>

	<section class="caja" id="aprobadas">
		<h2>Propuestas aprobadas <small>las últimas 20, con opción de deshacer</small></h2>
		<?php if (!$aprobadas): ?><p class="vacio">Todavía no hay ninguna.</p><?php endif ?>
		<?php foreach ($aprobadas as $p): ?>
			<div class="propuesta"><div>
				<b><?= str_contains((string)$p['antes'], '__nuevo') ? 'Kit nuevo:' : 'Cambio en' ?> <?= $p['kit_nombre'] ? '<a href="/kit/' . $p['kit_id'] . '">' . h($p['kit_nombre']) . '</a>' : 'kit borrado' ?></b>
				<span class="gris">de <?= h($p['autor']) ?>, aprobada <?= h(substr((string)$p['revisado'], 0, 16)) ?></span>
				<?php if ($p['kit_nombre']): ?><form method="post" action="/accion" class="enlinea" onsubmit="return confirm('¿Deshacer esta propuesta?')"><?= $c ?><input type="hidden" name="id" value="<?= $p['id'] ?>"><button name="a" value="propuesta_deshacer" class="btn mini">Deshacer</button></form><?php endif ?>
			</div></div>
		<?php endforeach ?>
	</section>

	<section class="caja" id="sugerencias">
		<h2>Sugerencias</h2>
		<?php if (!$sugs): ?><p class="vacio">Ninguna todavía.</p><?php endif ?>
		<?php foreach ($sugs as $s): ?>
			<div class="sugerencia <?= $s['estado'] ?>"><p><?= nl2br(h($s['texto'])) ?></p>
			<span class="gris"><?= h($s['autor']) ?>, <?= h(substr($s['creado'], 0, 16)) ?></span>
			<?php if ($s['estado'] === 'nueva'): ?><form method="post" action="/accion" class="enlinea"><?= $c ?><input type="hidden" name="id" value="<?= $s['id'] ?>"><button name="a" value="sugerencia_vista" class="btn mini">Vista</button></form><?php endif ?>
			</div>
		<?php endforeach ?>
	</section>

	<section class="caja">
		<h2>Últimos cambios</h2>
		<div class="tabla-scroll"><table class="tabla registro">
		<?php foreach ($cambios as $x): ?>
			<tr><td><?= h(substr($x['creado'], 5, 11)) ?></td><td><?= h($x['nombre']) ?></td><td><?= h($x['accion']) ?></td>
			<td><?= preg_match('/^kit:(\d+)$/', (string)$x['objeto'], $m) ? '<a href="/kit/' . $m[1] . '">' . h($x['objeto']) . '</a>' : h($x['objeto']) ?></td>
			<td class="detalle"><?= h(mb_strimwidth((string)$x['detalle'], 0, 140, '…')) ?></td></tr>
		<?php endforeach ?>
		</table></div>
	</section>
	<?php pagina('Admin', ob_get_clean(), '/admin');
}
