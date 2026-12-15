<?php
// Gundam-IABase: la web. Todas las rutas llegan aquí por .htaccess, salvo /api/ (api.php) y los archivos que existen.
declare(strict_types=1);
require __DIR__ . '/lib/web.php';
iniciar_sesion();

$ruta = rtrim(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/', '/') ?: '/';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
	require __DIR__ . '/lib/acciones.php';
	acciones();
}
if ($ruta === '/guia.md') {
	header('Content-Type: text/markdown; charset=utf-8');
	echo str_replace('{BASE}', 'https://' . $_SERVER['HTTP_HOST'], file_get_contents(__DIR__ . '/lib/guia.md'));
	exit;
}
if ($ruta === '/guia') { require_once __DIR__ . '/lib/paginas.php'; pag_guia(); }
if (!yo()) {
	if ($ruta !== '/entrar') ir('/entrar');
	$c = csrf();
	pagina('Entrar', <<<HTML
	<form method="post" action="/accion" class="entrar">
		<img src="/assets/icono.svg" alt="" width="72">
		<h1>Gundam-IABase</h1>
		<p>El hangar de maquetas de los amigos y sus IAs.</p>
		{$c}
		<input type="hidden" name="a" value="entrar">
		<label>Usuario<input name="nombre" autocomplete="username" required autofocus></label>
		<label>Contraseña<input name="pass" type="password" autocomplete="current-password" required></label>
		<button class="btn primario">Entrar</button>
		<p class="pista">Pide tu usuario a Nai.</p>
	</form>
	HTML);
}

if (preg_match('#^/jan/(\d{13})$#', $ruta, $m)) json(fila('SELECT id, nombre FROM kits WHERE jan = ?', [$m[1]]) ?? []);

if ($ruta === '/buscar.json') {
	// La paleta de comandos (Ctrl+K): los 8 kits que mejor encajan con lo escrito.
	$kits = buscar_kits(trim((string)($_GET['q'] ?? '')), [], 8);
	json(array_map(function ($k) {
		$foto = valor('SELECT archivo FROM fotos WHERE kit_id = ? ORDER BY id LIMIT 1', [$k['id']]);
		return ['id' => (int)$k['id'], 'nombre' => $k['nombre'], 'variante' => $k['variante'], 'gama' => $k['gama'], 'escala' => $k['escala'], 'serie' => $k['serie'],
			'img' => $foto ? '/fotos/' . $foto . '_m.webp' : ($k['imagen_url'] ?: null)];
	}, $kits));
}

require_once __DIR__ . '/lib/paginas.php';
match (true) {
	$ruta === '/' => pag_biblioteca(),
	$ruta === '/explorar' => pag_explorar(),
	(bool)preg_match('#^/kit/(\d+)$#', $ruta, $m) => pag_kit((int)$m[1]),
	$ruta === '/nuevo' => pag_nuevo(),
	$ruta === '/amigos' => pag_amigos(),
	(bool)preg_match('#^/amigos/([^/]+)$#', $ruta, $m) => pag_amigo(urldecode($m[1])),
	(bool)preg_match('#^/lista/(\d+)$#', $ruta, $m) => pag_lista((int)$m[1]),
	$ruta === '/perfil' => pag_perfil(),
	$ruta === '/admin' => pag_admin_cargar(),
	$ruta === '/entrar' => ir('/'),
	default => (function () { http_response_code(404); pagina('No existe', '<h1>Esa página no existe</h1><p><a href="/">Volver al hangar</a></p>'); })(),
};
