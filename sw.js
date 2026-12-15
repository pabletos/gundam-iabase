// Service worker mínimo para que la web se pueda instalar como app. No guarda nada en caché: los datos son siempre los del servidor.
self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (e) => e.waitUntil(self.clients.claim()));
self.addEventListener('fetch', () => {});
