// Gundam-IABase: los botones rápidos sin recargar, el escáner de códigos de barras y las ayudas de los formularios.
'use strict';

const ESTADOS = { deseado: 'Deseado', sin_montar: 'Sin montar', montando: 'Montando', montado: 'Montado', pintado: 'Pintado' };

function janValido(j) {
	if (!/^\d{13}$/.test(j)) return false;
	let s = 0;
	for (let i = 0; i < 12; i++) s += +j[i] * (i % 2 ? 3 : 1);
	return (10 - s % 10) % 10 === +j[12];
}

// Formularios .ajax: el estado de un kit cambia sin recargar la página.
document.addEventListener('submit', async (ev) => {
	const form = ev.target;
	if (!form.classList.contains('ajax')) return;
	ev.preventDefault();
	const boton = ev.submitter;
	const datos = new FormData(form);
	if (boton && boton.name) datos.set(boton.name, boton.value);
	const r = await fetch('/accion', { method: 'POST', body: datos, headers: { 'X-Requested-With': 'fetch' } }).catch(() => null);
	const j = r ? await r.json().catch(() => ({})) : { error: 'Sin conexión.' };
	if (!r || !r.ok) { alert(j.error || 'No se pudo guardar.'); return; }
	const e = j.estado;
	if (form.classList.contains('estados')) { location.reload(); return; }
	const tarjeta = form.closest('.kit');
	const [quiero, tengo] = form.querySelectorAll('button');
	const esTengo = e && e !== 'deseado';
	quiero.classList.toggle('on', e === 'deseado'); quiero.value = e === 'deseado' ? '' : 'deseado'; quiero.hidden = esTengo;
	tengo.classList.toggle('on', esTengo); tengo.value = esTengo ? '' : 'sin_montar';
	tengo.title = esTengo ? 'Quitar de mi colección' : 'Lo tengo';
	tarjeta.querySelector('.estado-mio').innerHTML = e ? `<span class="chip e-${e}">${ESTADOS[e]}</span>` : '';
});

// Confirmación antes de acciones que no se deshacen.
document.addEventListener('click', (ev) => {
	const b = ev.target.closest('[data-confirmar]');
	if (b && !confirm(b.dataset.confirmar)) ev.preventDefault();
	const todas = ev.target.closest('[data-todas]');
	if (todas) todas.closest('form').querySelectorAll('input[name="ids[]"]').forEach(c => c.checked = todas.checked);
});

// La gama rellena la escala, y el JAN se comprueba al escribirlo (y avisa si el kit ya existe).
document.addEventListener('change', (ev) => {
	if (ev.target.matches('[data-gama]')) {
		const escalas = { EG: '1/144', HG: '1/144', RG: '1/144', MG: '1/100', MGEX: '1/100', PG: '1/60', 'RE/100': '1/100', 'Full Mechanics': '1/100', 'Mega Size': '1/48', '30MM': '1/144' };
		const esc = ev.target.form.querySelector('[data-escala]');
		if (esc && !esc.value && escalas[ev.target.value]) esc.value = escalas[ev.target.value];
	}
});
document.addEventListener('input', (ev) => { if (ev.target.matches('[data-jan]')) comprobarJan(ev.target); });

async function comprobarJan(input) {
	const aviso = input.closest('label').querySelector('.jan-ok');
	const j = input.value.replace(/\D/g, '');
	aviso.className = 'jan-ok'; aviso.textContent = '';
	if (j.length < 13) return;
	if (!janValido(j)) { aviso.className = 'jan-ok mal'; aviso.textContent = 'Ese JAN no es válido: revisa los números.'; return; }
	aviso.className = 'jan-ok bien'; aviso.textContent = 'JAN válido.';
	if (!input.form.querySelector('[name=a][value=kit_nuevo]')) return;
	const r = await fetch('/jan/' + j).then(r => r.json()).catch(() => null);
	if (r && r.id) aviso.innerHTML = `Ya está en el catálogo: <a href="/kit/${r.id}">${r.nombre.replace(/</g, '&lt;')}</a>`;
}

// Escáner con la cámara (BarcodeDetector: Chrome en Android y escritorio; en iPhone, Safari aún no lo trae).
document.addEventListener('click', async (ev) => {
	const b = ev.target.closest('[data-escanear]');
	if (!b) return;
	ev.preventDefault();
	const input = b.form.querySelector(`[name="${b.dataset.escanear}"]`);
	if (!('BarcodeDetector' in window)) { alert('Este navegador no sabe leer códigos de barras: escribe los 13 números de debajo del código.'); input.focus(); return; }
	const capa = document.createElement('div');
	capa.className = 'escaner';
	capa.innerHTML = '<video playsinline muted></video><p>Apunta al código de barras de la caja</p><button class="btn">Cancelar</button>';
	document.body.append(capa);
	let stream, parar = false;
	const cerrar = () => { parar = true; stream && stream.getTracks().forEach(t => t.stop()); capa.remove(); };
	capa.querySelector('button').onclick = cerrar;
	try {
		stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } });
		const video = capa.querySelector('video');
		video.srcObject = stream; await video.play();
		const det = new BarcodeDetector({ formats: ['ean_13', 'upc_a'] });
		while (!parar) {
			const codigos = await det.detect(video).catch(() => []);
			const c = codigos.map(c => c.rawValue.length === 12 ? '0' + c.rawValue : c.rawValue).find(janValido);
			if (c) {
				cerrar(); input.value = c;
				if (input.name === 'q') input.form.submit(); else input.dispatchEvent(new Event('input', { bubbles: true }));
				return;
			}
			await new Promise(r => setTimeout(r, 180));
		}
	} catch (e) { cerrar(); alert('No se pudo abrir la cámara: ' + e.message); }
});

if ('serviceWorker' in navigator) navigator.serviceWorker.register('/sw.js').catch(() => {});

// Vista compacta: un botón sobre cada rejilla de kits cambia entre tarjetas y lista, y se acuerda de la elección.
(() => {
	const compacta = () => localStorage.getItem('vista') === 'lista';
	document.querySelectorAll('.rejilla').forEach((rejilla) => {
		const barra = document.createElement('div');
		barra.className = 'vista';
		const boton = document.createElement('button');
		boton.type = 'button';
		barra.append(boton);
		const pintar = () => {
			rejilla.classList.toggle('compacta', compacta());
			boton.textContent = compacta() ? '▦ Ver tarjetas' : '☰ Ver lista';
		};
		boton.addEventListener('click', () => {
			localStorage.setItem('vista', compacta() ? 'tarjetas' : 'lista');
			document.querySelectorAll('.rejilla').forEach((r) => r.classList.toggle('compacta', compacta()));
			document.querySelectorAll('.vista button').forEach((b) => { b.textContent = compacta() ? '▦ Ver tarjetas' : '☰ Ver lista'; });
		});
		rejilla.before(barra);
		pintar();
	});
})();

// Explorar: lo que no está en el catálogo se busca también en la tienda, sin esperar a que cargue.
document.querySelectorAll('[data-tienda]').forEach(async (sec) => {
	const caja = sec.querySelector('.vacio');
	caja.textContent = 'Buscando en la tienda…';
	const r = await fetch(sec.dataset.tienda, { headers: { 'X-Requested-With': 'fetch' } }).catch(() => null);
	if (r && r.ok) caja.outerHTML = await r.text();
	else caja.textContent = 'La tienda no contesta ahora.';
});
