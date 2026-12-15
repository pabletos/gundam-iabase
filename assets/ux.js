// Gundam-IABase: la capa de experiencia (va con ux.css). Paleta de comandos, avisos con «Deshacer», confeti, tarjetas con inclinación,
// el anillo del hangar, atajos de teclado y el morphing del kit entre páginas. No hace falta para usar la web: si falla, queda la web de siempre.
'use strict';
(() => {
	const sinMovimiento = matchMedia('(prefers-reduced-motion: reduce)').matches;
	const conPuntero = matchMedia('(hover: hover) and (pointer: fine)').matches;
	const h = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
	const vibrar = (ms) => { try { navigator.vibrate && navigator.vibrate(ms); } catch (e) { /* sin vibración */ } };
	const NOMBRES = { deseado: 'Deseado', sin_montar: 'Sin montar', montando: 'Montando', montado: 'Montado', pintado: 'Pintado' };
	const COLORES = { deseado: '#e0402f', sin_montar: '#2c5ce0', montando: '#ff9a1f', montado: '#2fbf71', pintado: '#8b5cf6' };

	/* ---------- avisos ---------- */
	let pila = null;
	function aviso(texto, { deshacer, color, ms = 5000 } = {}) {
		pila ||= Object.assign(document.createElement('div'), { className: 'avisos-ux', role: 'status' });
		if (!pila.isConnected) document.body.append(pila);
		const a = document.createElement('div');
		a.className = 'aviso-ux';
		a.style.setProperty('--c', color || '#2fbf71'); a.style.setProperty('--dur', ms + 'ms');
		a.innerHTML = `<i></i><span>${h(texto)}</span>${deshacer ? '<button type="button">Deshacer</button>' : ''}<div class="barra-t"></div>`;
		const quitar = () => { a.classList.add('sale'); setTimeout(() => a.remove(), 260); };
		if (deshacer) a.querySelector('button').onclick = () => { quitar(); deshacer(); };
		pila.append(a);
		while (pila.children.length > 3) pila.firstChild.remove();
		setTimeout(quitar, ms);
	}
	window.avisoUx = aviso;
	// Los alert() de la web antigua se convierten en avisos (sin bloquear la página).
	window.alert = (t) => aviso(String(t), { color: '#e0402f', ms: 6500 });

	/* ---------- confeti ---------- */
	function confeti(x, y, colores) {
		if (sinMovimiento) return;
		const lienzo = Object.assign(document.createElement('canvas'), { className: 'confeti' });
		lienzo.width = innerWidth; lienzo.height = innerHeight;
		document.body.append(lienzo);
		const c = lienzo.getContext('2d');
		const pieza = Array.from({ length: 70 }, () => {
			const ang = Math.random() * Math.PI * 2, v = 4 + Math.random() * 9;
			return { x, y, vx: Math.cos(ang) * v, vy: Math.sin(ang) * v - 6, g: .32, w: 5 + Math.random() * 6, h: 3 + Math.random() * 5, r: Math.random() * 6, vr: (Math.random() - .5) * .5, c: colores[(Math.random() * colores.length) | 0], vida: 1 };
		});
		let t0 = performance.now();
		(function cuadro(t) {
			const dt = Math.min((t - t0) / 16, 2); t0 = t;
			c.clearRect(0, 0, lienzo.width, lienzo.height);
			let vivas = 0;
			for (const p of pieza) {
				p.vy += p.g * dt; p.vx *= .985; p.x += p.vx * dt; p.y += p.vy * dt; p.r += p.vr * dt; p.vida -= .011 * dt;
				if (p.vida <= 0) continue;
				vivas++;
				c.save(); c.globalAlpha = Math.max(p.vida, 0); c.translate(p.x, p.y); c.rotate(p.r); c.fillStyle = p.c; c.fillRect(-p.w / 2, -p.h / 2, p.w, p.h); c.restore();
			}
			vivas ? requestAnimationFrame(cuadro) : lienzo.remove();
		})(t0);
	}

	/* ---------- estado de un kit: aviso, vibración, confeti y deshacer ---------- */
	// Se anota el estado de antes del envío (app.js ya se ocupa de enviar y de pintar los botones).
	let previoUltimo = '';
	document.addEventListener('submit', (ev) => {
		const f = ev.target;
		if (!f.classList || !f.classList.contains('ajax')) return;
		const previo = (f.closest('.kit')?.querySelector('.estado-mio .chip') || f.querySelector('button.on'))?.className.match(/e-(\w+)/);
		previoUltimo = previo ? previo[1] : '';
	}, true);
	function anunciarEstado({ kit, nuevo, previo, nombre, csrf }) {
		vibrar(nuevo ? 12 : 6);
		aviso(nuevo ? `${nombre} → ${NOMBRES[nuevo]}` : `${nombre}: fuera de tu hangar`, {
			color: COLORES[nuevo] || '#93a0c4',
			deshacer: () => {
				const d = new FormData(); d.set('csrf', csrf); d.set('a', 'estado'); d.set('kit', kit); d.set('estado', previo || '');
				nativoFetch('/accion', { method: 'POST', body: d, headers: { 'X-Requested-With': 'fetch' } }).then(() => location.reload());
			},
		});
		if (nuevo === 'montado' || nuevo === 'pintado') {
			const caja = (document.querySelector(`.kit[data-kit="${kit}"]`) || document.querySelector('.estados'))?.getBoundingClientRect();
			confeti(caja ? caja.left + caja.width / 2 : innerWidth / 2, caja ? Math.min(caja.top + caja.height / 2, innerHeight * .7) : innerHeight / 2, ['#ffcc1a', '#2fbf71', '#8b5cf6', '#2c5ce0', '#fff']);
		}
	}
	const nativoFetch = window.fetch.bind(window);
	window.fetch = async (url, opts = {}) => {
		const r = await nativoFetch(url, opts);
		try {
			if (String(url).includes('/accion') && opts.body instanceof FormData && opts.body.get('a') === 'estado' && r.ok) {
				const kit = opts.body.get('kit');
				const datos = { kit, nuevo: opts.body.get('estado') || '', previo: previoUltimo, csrf: opts.body.get('csrf'),
					nombre: (document.querySelector(`.kit[data-kit="${kit}"] .kit-nombre`) || document.querySelector('.ficha h1'))?.textContent.trim() || 'Kit' };
				// En la ficha la página se recarga justo después: el aviso se enseña ya recargada.
				if (document.querySelector('.ficha')) sessionStorage.setItem('ux-estado', JSON.stringify(datos)); else anunciarEstado(datos);
			}
		} catch (e) { /* el aviso es un extra */ }
		return r;
	};
	function avisoPendiente() {
		const g = sessionStorage.getItem('ux-estado');
		if (!g) return;
		sessionStorage.removeItem('ux-estado');
		try { anunciarEstado(JSON.parse(g)); } catch (e) { /* nada */ }
	}

	/* ---------- onda al pulsar ---------- */
	document.addEventListener('pointerdown', (ev) => {
		const b = ev.target.closest('.btn, .estados button, .ico');
		if (!b || sinMovimiento) return;
		const r = b.getBoundingClientRect(), d = Math.max(r.width, r.height) * 2;
		const o = Object.assign(document.createElement('span'), { className: 'onda' });
		o.style.cssText = `width:${d}px;height:${d}px;left:${ev.clientX - r.left - d / 2}px;top:${ev.clientY - r.top - d / 2}px`;
		b.append(o); setTimeout(() => o.remove(), 600);
	});

	/* ---------- tarjetas: aparición escalonada, imágenes, inclinación y brillo ---------- */
	function prepararTarjetas(raiz = document) {
		raiz.querySelectorAll('.rejilla > .kit').forEach((k, i) => { k.style.setProperty('--i', i); });
		raiz.querySelectorAll('.kit-img > img, .ficha-img img').forEach((img) => {
			const lista = () => img.classList.add('lista');
			img.complete && img.naturalWidth ? lista() : img.addEventListener('load', lista, { once: true });
		});
	}
	if (conPuntero && !sinMovimiento) {
		document.addEventListener('pointermove', (ev) => {
			const k = ev.target.closest && ev.target.closest('.rejilla:not(.compacta) > .kit');
			document.querySelector('.cielo')?.style.setProperty('--px', (ev.clientX / innerWidth - .5).toFixed(3));
			document.querySelector('.cielo')?.style.setProperty('--py', (ev.clientY / innerHeight - .5).toFixed(3));
			if (!k) return;
			const r = k.getBoundingClientRect(), x = (ev.clientX - r.left) / r.width, y = (ev.clientY - r.top) / r.height;
			k.classList.add('moviendo');
			k.style.setProperty('--ry', ((x - .5) * 10).toFixed(2) + 'deg'); k.style.setProperty('--rx', ((.5 - y) * 8).toFixed(2) + 'deg');
			k.style.setProperty('--mx', (x * 100).toFixed(1) + '%'); k.style.setProperty('--my', (y * 100).toFixed(1) + '%');
		}, { passive: true });
		document.addEventListener('pointerout', (ev) => {
			const k = ev.target.closest && ev.target.closest('.kit');
			if (k && !k.contains(ev.relatedTarget)) { k.classList.remove('moviendo'); k.style.removeProperty('--rx'); k.style.removeProperty('--ry'); }
		});
	}

	/* ---------- el kit crece desde su tarjeta a la ficha ---------- */
	addEventListener('pageswap', (ev) => {
		if (!ev.viewTransition) return;
		const url = ev.activation?.entry?.url;
		const id = url && new URL(url).pathname.match(/^\/kit\/(\d+)$/)?.[1];
		const origen = id && document.querySelector(`.kit[data-kit="${id}"] .kit-img`);
		if (origen) origen.style.viewTransitionName = 'kit-hero';
	});

	/* ---------- el anillo del hangar ---------- */
	function anillo() {
		const stats = document.querySelector('.stats');
		if (!stats || document.querySelector('.cabina')) return;
		const valores = [...stats.querySelectorAll('b')].map((b) => +b.textContent || 0);
		if (valores.length < 4) return;
		const partes = [['sin_montar', valores[0] - 0], ['montando', valores[1]], ['montado', valores[2]], ['deseado', valores[3]]];
		// «en el hangar» ya incluye lo que se está montando y lo terminado: el anillo reparte la colección por estado.
		const base = [...document.querySelectorAll('.chips .chip-f small')].map((s) => +s.textContent || 0);
		const tramos = base.length === 4 ? [['sin_montar', base[0]], ['montando', base[1]], ['montado', base[2]], ['pintado', base[3]], ['deseado', valores[3]]] : partes;
		const total = tramos.reduce((s, [, n]) => s + n, 0) || 1, R = 52, L = 2 * Math.PI * R;
		let acum = 0;
		const arcos = tramos.filter(([, n]) => n > 0).map(([e, n], i) => {
			const largo = (n / total) * L, desfase = -acum; acum += largo;
			return `<circle class="tramo e-${e}" cx="66" cy="66" r="${R}" data-largo="${Math.max(largo - 2, 0.1).toFixed(2)}" style="stroke-dashoffset:${desfase.toFixed(2)};--retraso:${(i * .12).toFixed(2)}s"/>`;
		}).join('');
		const caja = document.createElement('section');
		caja.className = 'cabina caja';
		caja.innerHTML = `<div class="anillo" role="img" aria-label="Tu hangar por estados"><svg viewBox="0 0 132 132"><circle class="pista" cx="66" cy="66" r="${R}"/>${arcos}</svg><div class="centro"><span data-cuenta="${valores[0]}">0</span><small>kits</small></div></div>`;
		stats.replaceWith(caja); caja.append(stats);
		requestAnimationFrame(() => requestAnimationFrame(() => caja.querySelectorAll('.tramo').forEach((c) => { c.style.strokeDasharray = `${c.dataset.largo} 999`; })));
		cuenta(caja);
	}
	function cuenta(raiz = document) {
		raiz.querySelectorAll('[data-cuenta], .stats b').forEach((el) => {
			const fin = +(el.dataset.cuenta ?? el.textContent) || 0;
			if (sinMovimiento || fin === 0) { el.textContent = fin; return; }
			const t0 = performance.now(), dur = 700 + Math.min(fin, 30) * 8;
			(function paso(t) {
				const p = Math.min((t - t0) / dur, 1);
				el.textContent = Math.round(fin * (1 - Math.pow(1 - p, 3)));
				if (p < 1) requestAnimationFrame(paso);
			})(t0);
		});
	}

	/* ---------- la paleta de comandos ---------- */
	const ICONO_BUSCAR = '<svg viewBox="0 0 24 24"><circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4"/></svg>';
	let paleta, entrada, lista, opciones = [], sel = 0, temporizador, ultimo = 0;
	const ACCIONES = [
		{ t: 'Ir al hangar', s: 'Tu colección', u: '/', k: 'g h' }, { t: 'Explorar el catálogo', s: 'Todos los kits', u: '/explorar', k: 'g e' },
		{ t: 'Añadir un kit', s: 'Escanea o escribe el JAN', u: '/nuevo', k: 'g a' }, { t: 'Ver a los amigos', s: 'Sus hangares', u: '/amigos', k: 'g m' },
		{ t: 'Mi perfil', s: 'Contraseña, IAs y listas', u: '/perfil', k: 'g p' }, { t: 'Guía para IAs', s: 'Cómo trabajan las IAs aquí', u: '/guia' },
	];
	function crearPaleta() {
		paleta = Object.assign(document.createElement('div'), { className: 'paleta', hidden: true });
		paleta.innerHTML = `<div class="paleta-caja" role="dialog" aria-modal="true" aria-label="Buscar">
			<div class="paleta-entrada">${ICONO_BUSCAR}<input type="search" placeholder="Busca un kit, un número o ve a cualquier sitio…" autocomplete="off" spellcheck="false" enterkeyhint="go" aria-controls="paleta-lista"><kbd>Esc</kbd></div>
			<div class="paleta-lista" id="paleta-lista" role="listbox"></div>
			<div class="paleta-pie"><span><kbd>↑</kbd> <kbd>↓</kbd> moverse</span><span><kbd>↵</kbd> abrir</span><span><kbd>?</kbd> atajos</span></div></div>`;
		document.body.append(paleta);
		entrada = paleta.querySelector('input'); lista = paleta.querySelector('.paleta-lista');
		paleta.addEventListener('pointerdown', (ev) => { if (ev.target === paleta) cerrarPaleta(); });
		entrada.addEventListener('input', () => { clearTimeout(temporizador); temporizador = setTimeout(buscar, 110); });
		entrada.addEventListener('keydown', (ev) => {
			if (ev.key === 'ArrowDown' || ev.key === 'ArrowUp') { ev.preventDefault(); mover(ev.key === 'ArrowDown' ? 1 : -1); }
			else if (ev.key === 'Enter') { ev.preventDefault(); const o = opciones[sel]; if (o) location.href = o.u; }
			else if (ev.key === 'Escape') cerrarPaleta();
		});
		lista.addEventListener('pointermove', (ev) => { const i = ev.target.closest('[data-i]')?.dataset.i; if (i !== undefined && +i !== sel) marcar(+i); });
	}
	function abrirPaleta(texto = '') {
		if (!paleta) crearPaleta();
		paleta.hidden = false; document.body.style.overflow = 'hidden';
		entrada.value = texto; buscar(); setTimeout(() => entrada.focus(), 10);
	}
	function cerrarPaleta() { if (paleta) { paleta.hidden = true; document.body.style.overflow = ''; } }
	function mover(d) { marcar((sel + d + opciones.length) % (opciones.length || 1)); lista.querySelector(`[data-i="${sel}"]`)?.scrollIntoView({ block: 'nearest' }); }
	function marcar(i) { sel = i; lista.querySelectorAll('[data-i]').forEach((e) => e.setAttribute('aria-selected', +e.dataset.i === sel ? 'true' : 'false')); }
	async function buscar() {
		const q = entrada.value.trim(), mi = ++ultimo;
		const acciones = ACCIONES.filter((a) => !q || (a.t + ' ' + a.s).toLowerCase().includes(q.toLowerCase())).slice(0, q ? 3 : 6);
		let kits = [];
		if (q.length >= 1) {
			try { kits = await fetch('/buscar.json?q=' + encodeURIComponent(q)).then((r) => r.json()); } catch (e) { kits = []; }
			if (mi !== ultimo) return;
		}
		opciones = [...kits.map((k) => ({ u: '/kit/' + k.id, kit: k })), ...acciones.map((a) => ({ u: a.u, a }))];
		sel = 0;
		let i = 0, html = '';
		if (kits.length) html += '<h3>Kits</h3>' + kits.map((k) => `<a class="paleta-op" role="option" href="/kit/${k.id}" data-i="${i++}" aria-selected="false"><span class="mini">${k.img ? `<img src="${h(k.img)}" alt="" loading="lazy" referrerpolicy="no-referrer" onerror="this.remove()">` : h(k.gama || 'KIT')}</span><span class="ctx"><b>${h(k.nombre)}${k.variante ? ' <small>' + h(k.variante) + '</small>' : ''}</b><small>${h([k.gama, k.escala, k.serie].filter(Boolean).join(' · '))}</small></span></a>`).join('');
		if (acciones.length) html += '<h3>Ir a</h3>' + acciones.map((a) => `<a class="paleta-op" role="option" href="${a.u}" data-i="${i++}" aria-selected="false"><span class="ctx"><b>${h(a.t)}</b><small>${h(a.s)}</small></span>${a.k ? `<span class="tecla">${a.k}</span>` : ''}</a>`).join('');
		if (!html) html = `<div class="paleta-vacia">Nada con «${h(q)}». <a href="/nuevo?nombre=${encodeURIComponent(q)}">Añádelo al catálogo</a>.</div>`;
		lista.innerHTML = html; marcar(0);
	}
	function botonBuscar() {
		if (!document.querySelector('.lateral')) return;
		const b = Object.assign(document.createElement('button'), { type: 'button', className: 'boton-buscar', title: 'Buscar (Ctrl+K o /)' });
		b.innerHTML = `${ICONO_BUSCAR}<span class="solo-pc">Buscar</span><kbd>Ctrl K</kbd>`;
		b.setAttribute('aria-label', 'Buscar');
		b.onclick = () => abrirPaleta();
		document.body.append(b);
	}

	/* ---------- atajos de teclado ---------- */
	let esperaG = 0, foco = -1;
	const enCampo = (el) => el && (el.matches('input, textarea, select') || el.isContentEditable);
	document.addEventListener('keydown', (ev) => {
		if (ev.key === 'Escape' && !paleta?.hidden) { cerrarPaleta(); return; }
		if ((ev.ctrlKey || ev.metaKey) && ev.key.toLowerCase() === 'k') { ev.preventDefault(); paleta && !paleta.hidden ? cerrarPaleta() : abrirPaleta(); return; }
		if (enCampo(ev.target) || ev.ctrlKey || ev.metaKey || ev.altKey || !document.querySelector('.lateral')) return;
		if (ev.key === '/') { ev.preventDefault(); abrirPaleta(); return; }
		if (ev.key === '?') { ayuda(); return; }
		if (Date.now() < esperaG) {
			const destino = { h: '/', e: '/explorar', a: '/nuevo', m: '/amigos', p: '/perfil' }[ev.key];
			esperaG = 0; if (destino) { ev.preventDefault(); location.href = destino; } return;
		}
		if (ev.key === 'g') { esperaG = Date.now() + 1200; return; }
		const kits = [...document.querySelectorAll('.rejilla > .kit')];
		if (!kits.length) return;
		if (ev.key === 'j' || ev.key === 'k' || ev.key === 'ArrowRight' || ev.key === 'ArrowLeft') {
			const d = ev.key === 'j' || ev.key === 'ArrowRight' ? 1 : -1;
			foco = Math.min(Math.max(foco + d, 0), kits.length - 1);
			kits.forEach((k, i) => k.classList.toggle('foco', i === foco));
			kits[foco].scrollIntoView({ block: 'center', behavior: sinMovimiento ? 'auto' : 'smooth' });
		} else if (foco >= 0 && ev.key === 'Enter') kits[foco].querySelector('.kit-nombre')?.click();
		else if (foco >= 0 && ev.key.toLowerCase() === 'f') kits[foco].querySelector('.ico')?.click();
	});
	function ayuda() {
		aviso('Ctrl+K o /: buscar · g h / e / a / m / p: ir a Hangar, Explorar, Añadir, Amigos, Perfil · j k: moverte por los kits · Intro: abrir · f: lo quiero', { color: '#ffcc1a', ms: 9000 });
	}

	/* ---------- arranque ---------- */
	function iniciar() {
		prepararTarjetas(); anillo(); botonBuscar(); avisoPendiente();
		if (!document.querySelector('.cabina')) cuenta();
	}
	document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', iniciar) : iniciar();
	// el botón «Ver lista» de app.js añade/quita .compacta: las tarjetas se quedan sin inclinación en la lista
	addEventListener('pageshow', (ev) => { if (ev.persisted) prepararTarjetas(); });
})();
