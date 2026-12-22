/* La tienda antigua dejó este archivo instalado en los celulares de quienes la visitaron.
   Esta versión borra su copia guardada y se desinstala. No eliminar. */
self.addEventListener("install", () => self.skipWaiting());
self.addEventListener("activate", e => e.waitUntil(
  caches.keys()
    .then(ks => Promise.all(ks.filter(k => k.startsWith("redondito")).map(k => caches.delete(k))))
    .then(() => self.registration.unregister())
));
