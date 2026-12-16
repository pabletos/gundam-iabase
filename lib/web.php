<?php
// Sesión, permisos y plantilla de la web.
declare(strict_types=1);
require_once __DIR__ . '/app.php';

function iniciar_sesion(): void {
	$dir = RAIZ . '/.data/sesiones';
	if (!is_dir($dir)) mkdir($dir, 0770, true);
	$dura = 90 * 86400;
	// Carpeta propia: el cron de Debian borra las de /var/lib/php/sessions a los 24 minutos.
	ini_set('session.save_path', $dir);
	ini_set('session.gc_maxlifetime', (string)$dura);
	ini_set('session.gc_probability', '1');
	ini_set('session.gc_divisor', '200');
	session_name('gib');
	session_set_cookie_params(['lifetime' => $dura, 'path' => '/', 'secure' => !empty($_SERVER['HTTPS']), 'httponly' => true, 'samesite' => 'Lax']);
	session_start();
	if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = aleatorio(16);
}

function yo(): ?array {
	static $u = false;
	if ($u === false) {
		$u = empty($_SESSION['uid']) ? null : fila("SELECT * FROM usuarios WHERE id = ? AND activo = 1 AND tipo = 'humano'", [$_SESSION['uid']]);
	}
	return $u;
}

function csrf(): string { return '<input type="hidden" name="csrf" value="' . h($_SESSION['csrf']) . '">'; }
function aviso(string $texto, string $tipo = 'ok'): void { $_SESSION['avisos'][] = [$tipo, $texto]; }
function ir(string $a): never { header('Location: ' . $a, true, 303); exit; }
function es_ajax(): bool { return ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch'; }
function json(array $d, int $codigo = 200): never { http_response_code($codigo); header('Content-Type: application/json'); echo json_encode($d, JSON_UNESCAPED_UNICODE); exit; }
function volver(string $defecto = '/'): string {
	$v = $_POST['volver'] ?? '';
	return is_string($v) && preg_match('#^/[^/\\\\]#', $v . 'x') ? $v : $defecto;
}

function fecha_corta(?string $f): string {
	if (!$f) return '';
	if (preg_match('/^\d{4}$/', $f)) return $f;
	$t = strtotime($f . (strlen($f) <= 7 ? '-01' : ''));
	if (!$t) return h($f);
	$meses = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
	return (strlen($f) > 7 ? date('j', $t) . ' ' : '') . $meses[(int)date('n', $t) - 1] . ' ' . date('Y', $t);
}

/** El plano técnico que se ve cuando un kit no tiene foto: la cabeza de un mobile suit en líneas sobre papel azul. */
function plano(array $k, string $clase = ''): string {
	$rotulo = h(trim(($k['gama'] ?? '') . ' ' . ($k['escala'] ?? '')));
	return '<div class="plano ' . $clase . '" aria-hidden="true"><svg viewBox="0 0 120 84">'
		. '<path d="M60 40 L20 8 L29 7 L60 31 L91 7 L100 8 Z"/>'
		. '<path class="cresta" d="M56 24 L64 24 L63 33 L57 33 Z"/>'
		. '<path d="M42 40 L45 27 L60 21 L75 27 L78 40 L74 62 L60 71 L46 62 Z"/>'
		. '<path class="ojo" d="M47 44 L57 47 L56 51 L47 49 Z"/><path class="ojo" d="M73 44 L63 47 L64 51 L73 49 Z"/>'
		. '<path d="M53 57 H67 M54 61 H66 M55 65 H65 M42 40 H78"/>'
		. '<path d="M18 79 H102 M18 76 V82 M102 76 V82" opacity=".6"/>'
		. '</svg>' . ($rotulo !== '' ? "<span>$rotulo</span>" : '') . '</div>';
}

function img_kit(array $k, string $clase = ''): string {
	$foto = valor('SELECT archivo FROM fotos WHERE kit_id = ? ORDER BY id LIMIT 1', [$k['id']]);
	$src = $foto ? '/fotos/' . $foto . '_m.webp' : ($k['imagen_url'] ?: null);
	// El plano queda debajo: si la imagen enlazada falla, se quita y se ve el plano.
	return plano($k, $clase) . ($src ? '<img src="' . h($src) . '" alt="" loading="lazy" referrerpolicy="no-referrer" onerror="this.remove()">' : '');
}

function chip_estado(?string $e): string {
	return $e ? '<span class="chip e-' . h($e) . '">' . h(ESTADOS[$e] ?? $e) . '</span>' : '';
}

function tarjeta(array $k, ?string $mio = null, string $extra = ''): string {
	$sub = (string)$k['serie'];
	$quiero = $mio === 'deseado';
	$tengo = $mio && $mio !== 'deseado';
	ob_start(); ?>
	<article class="kit" data-kit="<?= $k['id'] ?>">
		<a href="/kit/<?= $k['id'] ?>" class="kit-img"><?= img_kit($k) ?><?php if ($k['gama']): ?><span class="gama"><?= h($k['gama']) ?><?= $k['escala'] ? '<small>' . h($k['escala']) . '</small>' : '' ?></span><?php endif ?></a>
		<div class="kit-txt">
			<a href="/kit/<?= $k['id'] ?>" class="kit-nombre"><?= h($k['nombre']) ?><?= $k['variante'] ? ' <em>' . h($k['variante']) . '</em>' : '' ?></a>
			<div class="kit-sub"><?= h($sub) ?></div>
			<div class="kit-pie">
				<span class="estado-mio"><?= chip_estado($mio) ?></span>
				<form method="post" action="/accion" class="ajax rapido">
					<?= csrf() ?><input type="hidden" name="a" value="estado"><input type="hidden" name="kit" value="<?= $k['id'] ?>">
					<button name="estado" value="<?= $quiero ? '' : 'deseado' ?>" class="ico<?= $quiero ? ' on' : '' ?>" title="Lo quiero" <?= $tengo ? 'hidden' : '' ?>>♥</button>
					<button name="estado" value="<?= $tengo ? '' : 'sin_montar' ?>" class="ico<?= $tengo ? ' on' : '' ?>" title="<?= $tengo ? 'Quitar de mi colección' : 'Lo tengo' ?>">✓</button>
				</form>
			</div>
			<?= $extra ?>
		</div>
	</article>
	<?php return ob_get_clean();
}

function estados_mios(array $kits): array {
	if (!$kits || !yo()) return [];
	$ids = implode(',', array_map(fn($k) => (int)$k['id'], $kits));
	$out = [];
	foreach (filas("SELECT kit_id, estado FROM coleccion WHERE usuario_id = ? AND kit_id IN ($ids)", [yo()['id']]) as $f) $out[$f['kit_id']] = $f['estado'];
	return $out;
}

function rejilla(array $kits, string $vacio = 'No hay kits.'): string {
	if (!$kits) return '<p class="vacio">' . $vacio . '</p>';
	$m = estados_mios($kits);
	return '<div class="rejilla">' . implode('', array_map(fn($k) => tarjeta($k, $m[$k['id']] ?? null), $kits)) . '</div>';
}

function pagina(string $titulo, string $cuerpo, string $activo = ''): never {
	$u = yo();
	$avisos = $_SESSION['avisos'] ?? []; unset($_SESSION['avisos']);
	$pend = $u && $u['admin'] ? (int)valor("SELECT COUNT(*) FROM propuestas WHERE estado = 'pendiente'") + (int)valor("SELECT COUNT(*) FROM sugerencias WHERE estado = 'nueva'") : 0;
	$i = fn($d) => '<svg viewBox="0 0 24 24" aria-hidden="true">' . $d . '</svg>';
	$nav = [
		'/' => ['Hangar', $i('<path d="M3 20V10l9-6 9 6v10"/><path d="M8 20v-6h8v6"/><path d="M3 20h18"/>')],
		'/explorar' => ['Explorar', $i('<circle cx="12" cy="12" r="8.5"/><circle cx="12" cy="12" r="4"/><path d="M12 12l5.5-5.5"/>')],
		'/nuevo' => ['Añadir', $i('<path d="M12 3l8 4.5v9L12 21l-8-4.5v-9z"/><path d="M12 8.5v7M8.5 12h7"/>')],
		'/amigos' => ['Amigos', $i('<circle cx="9" cy="8.5" r="3.2"/><path d="M3 19.5c.8-4 11.2-4 12 0"/><circle cx="17" cy="9.5" r="2.4"/><path d="M15.5 14.6c2.6-.6 5 .6 5.5 4.4"/>')],
		'/perfil' => ['Perfil', $i('<path d="M5 12a7 7 0 0 1 14 0v4l-3 4H8l-3-4z"/><path d="M7.5 12.5h9l-1.5 3h-6z"/>')],
	];
	if ($u && $u['admin']) $nav['/admin'] = ['Admin' . ($pend ? " <b class=\"badge\">$pend</b>" : ''), $i('<circle cx="12" cy="12" r="3.5"/><path d="M12 2.5v3M12 18.5v3M2.5 12h3M18.5 12h3M5.3 5.3l2.1 2.1M16.6 16.6l2.1 2.1M5.3 18.7l2.1-2.1M16.6 7.4l2.1-2.1"/>')];
	$guia = $i('<path d="M12 21v-9"/><circle cx="12" cy="10" r="1.6"/><path d="M8 6.5a5.5 5.5 0 0 1 8 0M5 3.5a9.5 9.5 0 0 1 14 0"/><path d="M8.5 21h7"/>');
	header('Content-Type: text/html; charset=utf-8');
	?><!DOCTYPE html>
<html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title><?= h($titulo) ?></title>
<meta name="theme-color" content="#0b1330">
<link rel="preload" href="/assets/fuentes/chakra-700.woff2" as="font" type="font/woff2" crossorigin><link rel="manifest" href="/manifest.webmanifest"><link rel="icon" href="/assets/icono.svg">
<link rel="apple-touch-icon" href="/assets/icono-192.png">
<link rel="stylesheet" href="/assets/app.css?v=<?= filemtime(RAIZ . '/assets/app.css') ?>">
<link rel="stylesheet" href="/assets/ux.css?v=<?= filemtime(RAIZ . '/assets/ux.css') ?>">
<link rel="stylesheet" href="/assets/panel.css?v=<?= filemtime(RAIZ . '/assets/panel.css') ?>">
<script src="/assets/app.js?v=<?= filemtime(RAIZ . '/assets/app.js') ?>" defer></script>
<script src="/assets/ux.js?v=<?= filemtime(RAIZ . '/assets/ux.js') ?>" defer></script>
</head><body>
<?php if ($u): ?>
<nav class="lateral">
	<a href="/" class="marca"><img src="/assets/icono.svg" alt=""><span>Gundam-IABase</span></a>
	<?php foreach ($nav as $href => [$txt, $ico]): ?>
		<a href="<?= $href ?>" class="<?= $activo === $href ? 'activo' : '' ?>"><?= $ico ?><span><?= $txt ?></span></a>
	<?php endforeach ?>
	<a href="/guia" class="guia <?= $activo === '/guia' ? 'activo' : '' ?>"><?= $guia ?><span>Guía para IAs</span></a>
</nav>
<?php endif ?>
<main class="<?= $u ? '' : 'solo' ?>">
	<?php foreach ($avisos as [$t, $txt]): ?><div class="aviso <?= h($t) ?>"><?= $txt ?></div><?php endforeach ?>
	<?= $cuerpo ?>
</main>
</body></html><?php
	exit;
}
