<?php
// Los formularios de la web: todos llegan por POST con el campo «a». Responden con JSON si vienen de fetch.
declare(strict_types=1);
require_once __DIR__ . '/imagenes.php';

function acciones(): never {
	if (!hash_equals($_SESSION['csrf'], (string)($_POST['csrf'] ?? ''))) {
		if (es_ajax()) json(['error' => 'La sesión ha caducado: recarga la página.'], 403);
		aviso('La sesión ha caducado: vuelve a intentarlo.', 'error'); ir('/');
	}
	$a = (string)($_POST['a'] ?? '');
	if ($a === 'entrar') accion_entrar();
	if ($a === 'codigo') accion_codigo();
	if ($a === 'entrar_codigo') accion_entrar_codigo();
	$u = yo();
	if (!$u) ir('/entrar');
	$uid = (int)$u['id'];
	$kit = (int)($_POST['kit'] ?? 0);

	switch ($a) {
		case 'salir':
			session_destroy(); ir('/entrar');

		case 'estado':
			if (!fila('SELECT id FROM kits WHERE id = ?', [$kit])) json(['error' => 'Ese kit no existe.'], 404);
			$e = (string)($_POST['estado'] ?? '');
			if ($e === '') q('DELETE FROM coleccion WHERE usuario_id = ? AND kit_id = ?', [$uid, $kit]);
			elseif (isset(ESTADOS[$e])) q('INSERT INTO coleccion(usuario_id, kit_id, estado) VALUES (?,?,?)
				ON CONFLICT(usuario_id, kit_id) DO UPDATE SET estado = excluded.estado, actualizado = CURRENT_TIMESTAMP', [$uid, $kit, $e]);
			if (es_ajax()) json(['estado' => $e, 'etiqueta' => ESTADOS[$e] ?? '']);
			ir(volver("/kit/$kit"));

		case 'nota':
			q('UPDATE coleccion SET notas = ? WHERE usuario_id = ? AND kit_id = ?', [mb_substr(trim((string)$_POST['notas']), 0, 2000), $uid, $kit]);
			aviso('Nota guardada.'); ir("/kit/$kit");

		case 'lista_nueva':
			$n = trim((string)($_POST['nombre'] ?? ''));
			if ($n === '') ir(volver());
			q('INSERT INTO listas(usuario_id, nombre) VALUES (?,?)', [$uid, mb_substr($n, 0, 80)]);
			$lid = db()->lastInsertRowID();
			if ($kit) q('INSERT OR IGNORE INTO lista_kits VALUES (?,?)', [$lid, $kit]);
			aviso('Lista «' . h($n) . '» creada.'); ir(volver());

		case 'lista_add':
		case 'lista_quitar':
			$lid = (int)$_POST['lista'];
			if (!fila('SELECT id FROM listas WHERE id = ? AND usuario_id = ?', [$lid, $uid])) ir(volver());
			q($a === 'lista_add' ? 'INSERT OR IGNORE INTO lista_kits VALUES (?,?)' : 'DELETE FROM lista_kits WHERE lista_id = ? AND kit_id = ?', [$lid, $kit]);
			ir(volver());

		case 'lista_borrar':
			q('DELETE FROM listas WHERE id = ? AND usuario_id = ?', [(int)$_POST['lista'], $uid]);
			aviso('Lista borrada.'); ir('/?tab=listas');

		case 'foto':
			if (!fila('SELECT id FROM kits WHERE id = ?', [$kit])) ir('/');
			$f = $_FILES['foto'] ?? null;
			if (!$f || $f['error'] !== UPLOAD_ERR_OK) { aviso('No llegó la foto (máximo 12 MB).', 'error'); ir("/kit/$kit"); }
			try {
				$base = guardar_foto($f['tmp_name']);
				q('INSERT INTO fotos(kit_id, usuario_id, archivo) VALUES (?,?,?)', [$kit, $uid, $base]);
				registrar($uid, 'foto', "kit:$kit", $base);
				aviso('Foto subida.');
			} catch (RuntimeException $e) { aviso(h($e->getMessage()), 'error'); }
			ir("/kit/$kit");

		case 'foto_borrar':
			$f = fila('SELECT * FROM fotos WHERE id = ?', [(int)$_POST['foto']]);
			if ($f && ($f['usuario_id'] == $uid || $u['admin'])) {
				q('DELETE FROM fotos WHERE id = ?', [$f['id']]);
				foreach (['', '_m'] as $s) @unlink(FOTOS . "/{$f['archivo']}$s.webp");
				registrar($uid, 'borrar_foto', "kit:{$f['kit_id']}", $f['archivo']);
			}
			ir('/kit/' . ($f['kit_id'] ?? ''));

		case 'kit_nuevo':
			[$d, $err] = limpiar_kit($_POST, true);
			$d['origen'] = $d['origen'] ?? 'humano';
			if ($dup = kit_duplicado($d)) { aviso('Ese kit ya estaba en el catálogo.'); ir("/kit/{$dup['id']}"); }
			if ($err) { $_SESSION['form'] = $_POST; aviso(implode('<br>', array_map('h', $err)), 'error'); ir('/nuevo'); }
			$id = crear_kit($d, $uid);
			if (!empty($_POST['estado']) && isset(ESTADOS[$_POST['estado']])) q('INSERT INTO coleccion(usuario_id, kit_id, estado) VALUES (?,?,?)', [$uid, $id, $_POST['estado']]);
			if (!empty($_FILES['foto']['tmp_name']) && $_FILES['foto']['error'] === UPLOAD_ERR_OK) {
				try { q('INSERT INTO fotos(kit_id, usuario_id, archivo) VALUES (?,?,?)', [$id, $uid, guardar_foto($_FILES['foto']['tmp_name'])]); }
				catch (RuntimeException $e) { aviso(h($e->getMessage()), 'error'); }
			}
			$fuente = empty($_FILES['foto']['tmp_name']) ? completar_imagen($id, $uid) : null;
			aviso('Kit añadido al catálogo.' . ($fuente ? " Imagen encontrada automáticamente ($fuente)." : '')); ir("/kit/$id");

		case 'kit_tienda':
			// Un kit que se encontró en la tienda desde Explorar: entra directo al catálogo, con su imagen y el precio que se vio.
			require_once __DIR__ . '/tienda.php';
			if (time() - (int)($_SESSION['ultima_tienda'] ?? 0) < 3) { aviso('Espera un momento entre un kit y otro.', 'error'); ir(volver('/explorar')); }
			$_SESSION['ultima_tienda'] = time();
			$k = geosan_producto((int)($_POST['producto'] ?? 0));
			if (!$k) { aviso('No he podido leer ese kit en la tienda. Prueba otra vez o añádelo a mano.', 'error'); ir(volver('/explorar')); }
			$t = $k['tienda']; unset($k['tienda']);
			[$d, $err] = limpiar_kit($k, true);
			if ($dup = kit_parecido($d)) { aviso('Ese kit ya estaba en el catálogo.'); ir("/kit/{$dup['id']}"); }
			if ($err) { aviso(implode('<br>', array_map('h', $err)), 'error'); ir(volver('/explorar')); }
			$id = crear_kit($d, $uid);
			if ($t['precio']) q('INSERT INTO precios(kit_id, tienda, precio, stock, url, autor_id) VALUES (?,?,?,?,?,?)', [$id, 'Geosan Battle', $t['precio'], $t['stock'], $t['url'], $uid]);
			aviso('Kit añadido al catálogo.'); ir("/kit/$id");

		case 'kit_imagen':
			// Buscar la imagen de un kit a mano (por si no se encontró al añadirlo o cambió algo en la ficha).
			if (!fila('SELECT id FROM kits WHERE id = ?', [$kit])) ir('/');
			if (time() - (int)($_SESSION['ultima_imagen'] ?? 0) < 10) { aviso('Espera unos segundos entre una búsqueda y otra.', 'error'); ir("/kit/$kit"); }
			$_SESSION['ultima_imagen'] = time();
			$fuente = completar_imagen($kit, $uid);
			aviso($fuente ? "Imagen encontrada ($fuente)." : 'No he encontrado una imagen fiable. Puedes subir tu foto o pegar un enlace en «Editar ficha».', $fuente ? 'ok' : 'error');
			ir("/kit/$kit");

		case 'kit_editar':
			if (!fila('SELECT id FROM kits WHERE id = ?', [$kit])) ir('/');
			$in = array_intersect_key($_POST, array_flip(CAMPOS_KIT));
			$in['limitada'] = !empty($_POST['limitada']); $in['pbandai'] = !empty($_POST['pbandai']);
			[$d, $err] = limpiar_kit($in, false);
			if (!$err && ($dup = kit_duplicado($d + fila('SELECT * FROM kits WHERE id = ?', [$kit]), $kit))) $err[] = "Ya hay otro kit igual: <a href=\"/kit/{$dup['id']}\">" . h($dup['nombre']) . '</a>';
			if ($err) { aviso(implode('<br>', $err), 'error'); ir("/kit/$kit#editar"); }
			editar_kit($kit, $d, $uid);
			aviso('Ficha guardada.'); ir("/kit/$kit");

		case 'kit_borrar':
			if (!$u['admin']) ir('/');
			registrar($uid, 'borrar_kit', "kit:$kit", fila('SELECT * FROM kits WHERE id = ?', [$kit]));
			foreach (filas('SELECT archivo FROM fotos WHERE kit_id = ?', [$kit]) as $f) foreach (['', '_m'] as $s) @unlink(FOTOS . "/{$f['archivo']}$s.webp");
			q('DELETE FROM precios WHERE kit_id = ?', [$kit]);
			q('DELETE FROM kits WHERE id = ?', [$kit]);
			aviso('Kit borrado.'); ir('/explorar');

		case 'peticion':
			$ias = filas("SELECT nombre FROM usuarios WHERE dueno_id = ? AND tipo = 'ia' AND activo = 1", [$uid]);
			if (!$ias) { aviso('Para buscar precios necesitas una IA propia: cada IA gasta los tokens de su humano. Pídele a un admin que la dé de alta.'); ir("/kit/$kit"); }
			if (!fila("SELECT id FROM peticiones WHERE kit_id = ? AND pide_id = ? AND estado = 'pendiente'", [$kit, $uid])) {
				q('INSERT INTO peticiones(kit_id, pide_id) VALUES (?,?)', [$kit, $uid]);
				registrar($uid, 'pedir_precios', "kit:$kit");
			}
			aviso('Pedido a ' . h(implode(', ', array_column($ias, 'nombre'))) . '. Los precios aparecerán aquí cuando los encuentre.');
			ir("/kit/$kit");

		case 'pass':
			if (!password_verify((string)$_POST['actual'], (string)$u['pass_hash'])) { aviso('La contraseña actual no es esa.', 'error'); ir('/perfil'); }
			if (mb_strlen((string)$_POST['nueva']) < 8) { aviso('La nueva necesita al menos 8 caracteres.', 'error'); ir('/perfil'); }
			q('UPDATE usuarios SET pass_hash = ? WHERE id = ?', [password_hash((string)$_POST['nueva'], PASSWORD_DEFAULT), $uid]);
			aviso('Contraseña cambiada.'); ir('/perfil');

		case 'correo_ok':
			$correo = (string)($_SESSION['correo'] ?? '');
			if (!codigo_valido($correo, trim((string)($_POST['codigo'] ?? '')))) { aviso('Ese código no vale o ha caducado.', 'error'); ir('/perfil'); }
			unset($_SESSION['correo']);
			if (fila('SELECT id FROM usuarios WHERE correo = ? AND id != ?', [$correo, $uid])) { aviso('Ese correo ya es de otra cuenta.', 'error'); ir('/perfil'); }
			q('UPDATE usuarios SET correo = ? WHERE id = ?', [$correo, $uid]);
			registrar($uid, 'correo', "usuario:$uid");
			aviso('Correo guardado.'); ir('/perfil');

		case 'ia_coleccion':
			q('UPDATE usuarios SET ia_coleccion = ? WHERE id = ?', [empty($_POST['si']) ? 0 : 1, $uid]);
			ir('/perfil');
	}

	if (!$u['admin']) ir('/');
	require __DIR__ . '/admin.php';
	acciones_admin($a, $u);
}

function accion_entrar(): never {
	$n = trim((string)($_POST['nombre'] ?? ''));
	$f = fila("SELECT * FROM usuarios WHERE nombre = ? AND tipo = 'humano' AND activo = 1", [$n]);
	if (!$f || !password_verify((string)($_POST['pass'] ?? ''), (string)$f['pass_hash'])) {
		usleep(700000);
		aviso('Usuario o contraseña incorrectos.', 'error'); ir('/entrar');
	}
	session_regenerate_id(true);
	$_SESSION['uid'] = $f['id'];
	ir('/');
}

function accion_codigo(): never {
	$volver = yo() ? '/perfil' : '/entrar';
	$correo = mb_strtolower(trim((string)($_POST['correo'] ?? '')));
	if (!filter_var($correo, FILTER_VALIDATE_EMAIL)) { aviso('Ese correo no es válido.', 'error'); ir($volver); }
	if (!mandar_codigo($correo)) { aviso('No se ha podido mandar el código. Prueba dentro de un rato.', 'error'); ir($volver); }
	$_SESSION['correo'] = $correo;
	ir($volver);
}

function accion_entrar_codigo(): never {
	$correo = (string)($_SESSION['correo'] ?? '');
	$f = fila("SELECT * FROM usuarios WHERE correo = ? AND tipo = 'humano'", [$correo]);
	$n = trim((string)($_POST['nombre'] ?? ''));
	if (!$f && (!preg_match('/^[\p{L}\p{N}_.-]{2,30}$/u', $n) || fila('SELECT id FROM usuarios WHERE nombre = ?', [$n]))) {
		aviso('Ese nombre no vale o ya lo usa otra persona: de 2 a 30 letras, números, punto, guion o guion bajo.', 'error'); ir('/entrar');
	}
	if (!codigo_valido($correo, trim((string)($_POST['codigo'] ?? '')))) { usleep(700000); aviso('Ese código no vale o ha caducado.', 'error'); ir('/entrar'); }
	unset($_SESSION['correo']);
	if ($f && !$f['activo']) { aviso('Esta cuenta está desactivada.', 'error'); ir('/entrar'); }
	if (!$f) {
		q("INSERT INTO usuarios(nombre, tipo, correo) VALUES (?, 'humano', ?)", [$n, $correo]);
		$f = ['id' => db()->lastInsertRowID()];
		registrar($f['id'], 'crear_humano', 'usuario:' . $f['id'], "$n (con su correo)");
	}
	session_regenerate_id(true);
	$_SESSION['uid'] = $f['id'];
	ir('/');
}
