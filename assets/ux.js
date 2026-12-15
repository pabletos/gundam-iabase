// Gundam-IABase: la capa de experiencia (va con ux.css). Paleta de comandos, avisos con «Deshacer», atajos de teclado
// y el kit que crece desde su tarjeta al abrir su ficha. No hace falta para usar la web: si falla, queda la web de siempre.
'use strict';
(() => {
	const sinMovimiento = matchMedia('(prefers-reduced-motion: reduce)').matches;
	const h = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
	const NOMBRES = { deseado: 'Deseado', sin_montar: 'Sin montar', montando: 'Montando', montado: 'Montado', pintado: 'Pintado' };

	/* ---------- avisos ---------- */
	let pila = null;
	function aviso(texto, { deshacer, error, ms = 5000 } = {}) {
		pila ||= Object.assign(document.createElement('div'), { className: 'avisos-ux', role: 'status' });
		if (!pila.isConnected) document.body.append(pila);
		const a = document.createElement('div');
		a.className = 'aviso-ux' + (error ? ' error' : '');
		a.innerHTML = `<span>${h(texto)}</span>${deshacer ? '<button type="button">Deshacer</button>' : ''}`;
		const quitar = () => { a.classList.add('sale'); setTimeout(() => a.remove(), 260); };
		if (deshacer) a.querySelector('button').onclick = () => { quitar(); deshacer(); };
		pila.append(a);
		while (pila.children.length > 3) pila.firstChild.remove();
		setTimeout(quitar, ms);
	}
	window.avisoUx = aviso;
	// Los alert() de la web antigua se convierten en avisos (sin bloquear la página).
	window.alert = (t) => aviso(String(t), { error: true, ms: 6500 });

	/* ---------- estado de un kit: aviso y deshacer ---------- */
	// Se anota el estado de antes del envío (app.js ya se ocupa de enviar y de pintar los botones).
	let previoUltimo = '';
	document.addEventListener('submit', (ev) => {
		const f = ev.target;
		if (!f.classList || !f.classList.contains('ajax')) return;
		const previo = (f.closest('.kit')?.querySelector('.estado-mio .chip') || f.querySelector('button.on'))?.className.match(/e-(\w+)/);
		previoUltimo = previo ? previo[1] : '';
	}, true);
	function anunciarEstado({ kit, nuevo, previo, nombre, csrf }) {
		aviso(nuevo ? `${nombre}: ${NOMBRES[nuevo]}` : `${nombre}: fuera de tu hangar`, {
			deshacer: () => {
				const d = new FormData(); d.set('csrf', csrf); d.set('a', 'estado'); d.set('kit', kit); d.set('estado', previo || '');
				nativoFetch('/accion', { method: 'POST', body: d, headers: { 'X-Requested-With': 'fetch' } }).then(() => location.reload());
			},
		});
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

	/* ---------- el kit crece desde su tarjeta a la ficha ---------- */
	addEventListener('pageswap', (ev) => {
		if (!ev.viewTransition) return;
		const url = ev.activation?.entry?.url;
		const id = url && new URL(url).pathname.match(/^\/kit\/(\d+)$/)?.[1];
		const origen = id && document.querySelector(`.kit[data-kit="${id}"] .kit-img`);
		if (origen) origen.style.viewTransitionName = 'kit-hero';
	});

	/* ---------- la paleta de comandos ---------- */
	const ICONO_BUSCAR = '<svg viewBox="0 0 24 24"><circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4"/></svg>';
	let paleta, entrada, lista, opciones = [], sel = 0, temporizador, ultimo = 0;
	const ACCIONES = [
		{ t: 'Hangar', u: '/', k: 'g h' }, { t: 'Explorar', u: '/explorar', k: 'g e' }, { t: 'Añadir', u: '/nuevo', k: 'g a' },
		{ t: 'Amigos', u: '/amigos', k: 'g m' }, { t: 'Perfil', u: '/perfil', k: 'g p' }, { t: 'Guía para IAs', u: '/guia' },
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
		const acciones = ACCIONES.filter((a) => !q || a.t.toLowerCase().includes(q.toLowerCase())).slice(0, q ? 3 : 6);
		let kits = [];
		if (q.length >= 1) {
			try { kits = await fetch('/buscar.json?q=' + encodeURIComponent(q)).then((r) => r.json()); } catch (e) { kits = []; }
			if (mi !== ultimo) return;
		}
		opciones = [...kits.map((k) => ({ u: '/kit/' + k.id, kit: k })), ...acciones.map((a) => ({ u: a.u, a }))];
		sel = 0;
		let i = 0, html = '';
		if (kits.length) html += '<h3>Kits</h3>' + kits.map((k) => `<a class="paleta-op" role="option" href="/kit/${k.id}" data-i="${i++}" aria-selected="false"><span class="mini">${k.img ? `<img src="${h(k.img)}" alt="" loading="lazy" referrerpolicy="no-referrer" onerror="this.remove()">` : h(k.gama || 'KIT')}</span><span class="ctx"><b>${h(k.nombre)}${k.variante ? ' <small>' + h(k.variante) + '</small>' : ''}</b>${k.serie ? `<small>${h(k.serie)}</small>` : ''}</span></a>`).join('');
		if (acciones.length) html += '<h3>Ir a</h3>' + acciones.map((a) => `<a class="paleta-op" role="option" href="${a.u}" data-i="${i++}" aria-selected="false"><span class="ctx"><b>${h(a.t)}</b></span>${a.k ? `<span class="tecla">${a.k}</span>` : ''}</a>`).join('');
		if (!html) html = `<div class="paleta-vacia">Nada con «${h(q)}». <a href="/nuevo?nombre=${encodeURIComponent(q)}">Añádelo al catálogo</a>.</div>`;
		lista.innerHTML = html; marcar(0);
	}
	function botonBuscar() {
		if (!document.querySelector('.lateral')) return;
		const b = Object.assign(document.createElement('button'), { type: 'button', className: 'boton-buscar', title: 'Buscar (Ctrl+K o /)' });
		b.innerHTML = `${ICONO_BUSCAR}<span class="solo-pc">Buscar</span>`;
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
		aviso('Ctrl+K o /: buscar. g h, e, a, m, p: ir a Hangar, Explorar, Añadir, Amigos, Perfil. j k: moverte por los kits. Intro: abrir. f: lo quiero.', { ms: 9000 });
	}

	/* ---------- arranque ---------- */
	function iniciar() {
		botonBuscar(); avisoPendiente();
	}
	document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', iniciar) : iniciar();
})();
