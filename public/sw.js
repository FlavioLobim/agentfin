// AgentFin — service worker: deixa o app instalável e abre mais rápido.
// Arquivos fixos (CSS, JS, ícones) ficam guardados no aparelho.
// Páginas com dados SEMPRE vêm do servidor (nunca ficam salvas); sem internet, mostra offline.html.
const VERSION = 'agentfin-v3';
const STATIC = [
    '/offline.html',
    '/assets/css/style.css',
    '/assets/js/app.js',
    '/assets/js/charts.js',
    '/assets/js/charts-common.js',
    '/assets/js/reports.js',
    '/assets/vendor/bootstrap/bootstrap.min.css',
    '/assets/vendor/bootstrap/bootstrap.bundle.min.js',
    '/assets/vendor/bootstrap-icons/bootstrap-icons.min.css',
    '/assets/vendor/chartjs/chart.umd.js',
    '/assets/icons/icon-192.png',
];

self.addEventListener('install', (event) => {
    event.waitUntil(caches.open(VERSION).then((c) => c.addAll(STATIC)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((keys) => Promise.all(keys.filter((k) => k !== VERSION).map((k) => caches.delete(k))))
            .then(() => self.clients.claim())
    );
});

self.addEventListener('fetch', (event) => {
    const req = event.request;
    if (req.method !== 'GET') return;
    const url = new URL(req.url);
    if (url.origin !== self.location.origin) return;

    // Páginas: sempre da rede; se cair, página offline
    if (req.mode === 'navigate') {
        event.respondWith(fetch(req).catch(() => caches.match('/offline.html')));
        return;
    }

    // Arquivos estáticos: usa o guardado e atualiza em segundo plano
    if (url.pathname.startsWith('/assets/')) {
        event.respondWith(
            caches.open(VERSION).then(async (cache) => {
                const cached = await cache.match(req);
                const network = fetch(req).then((res) => {
                    if (res.ok) cache.put(req, res.clone());
                    return res;
                }).catch(() => cached);
                return cached || network;
            })
        );
    }
});
