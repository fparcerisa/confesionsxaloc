/* Activar / desactivar les notificacions al mòbil en aquest dispositiu. */
(function () {
  if ('serviceWorker' in navigator) {
    navigator.serviceWorker.register('sw.js').catch(function () {});
  }
  var caixes = document.querySelectorAll('[data-avisos]');
  if (!caixes.length) return;
  var cfg = document.body.dataset;

  var ios = /iphone|ipad|ipod/i.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
  var instalada = window.matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
  var suporta = 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;

  function clau(b64) {
    var p = '='.repeat((4 - b64.length % 4) % 4), s = atob((b64 + p).replace(/-/g, '+').replace(/_/g, '/'));
    return Uint8Array.from(s, function (c) { return c.charCodeAt(0); });
  }
  function api(accio, dades) {
    dades = dades || {}; dades.csrf = cfg.csrf;
    return fetch('push.php?a=' + accio, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(dades), credentials: 'same-origin' })
      .then(function (r) { return r.json().then(function (j) { if (!r.ok) throw new Error(j.error || 'Error'); return j; }); });
  }
  function pinta(html) { caixes.forEach(function (c) { c.innerHTML = html; c.hidden = false; }); }
  function amaga() { caixes.forEach(function (c) { if (c.dataset.avisos === 'banner') c.hidden = true; }); }

  function estat() {
    if (!suporta) {
      if (ios && !instalada) {
        pinta('<strong>📱 Avisos al mòbil</strong><p>A l’iPhone, primer cal afegir l’aplicació a la pantalla d’inici: toca <b>Compartir</b> <span aria-hidden="true">⬆︎</span> → <b>Afegir a la pantalla d’inici</b>. Després obre-la des de la icona nova i torna a aquesta pàgina per activar els avisos.</p>');
      } else {
        pinta('<strong>📱 Avisos al mòbil</strong><p class="nota">Aquest navegador no permet notificacions. Al mòbil, fes servir Chrome (Android) o Safari (iPhone).</p>');
      }
      return;
    }
    if (Notification.permission === 'denied') {
      pinta('<strong>📱 Avisos al mòbil</strong><p class="nota">Les notificacions estan bloquejades per a aquesta web. Activa-les a la configuració del navegador (o del mòbil) i recarrega la pàgina.</p>');
      return;
    }
    navigator.serviceWorker.ready.then(function (reg) { return reg.pushManager.getSubscription(); }).then(function (sub) {
      if (sub) {
        api('alta', { sub: sub.toJSON() }).catch(function () {});
        if ([].every.call(caixes, function (c) { return c.dataset.avisos === 'banner'; })) { amaga(); return; }
        pinta('<strong>📱 Avisos al mòbil: activats ✓</strong><p class="nota">Rebràs una notificació el dia abans de cada missa on estiguis apuntat.</p>' +
          '<div class="botones"><button type="button" class="btn btn-sec btn-peq" data-fer="prova">Envia’m una prova</button>' +
          '<button type="button" class="btn btn-sec btn-peq" data-fer="baixa">Desactivar en aquest dispositiu</button></div><p class="nota" data-msg></p>');
      } else {
        pinta('<strong>📱 Avisos al mòbil</strong><p>Activa les notificacions per rebre l’avís el dia abans de cada missa on t’apuntis.</p>' +
          '<button type="button" class="btn" data-fer="alta">Activar els avisos</button><p class="nota" data-msg></p>');
      }
    });
  }

  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-fer]');
    if (!b) return;
    var msg = b.closest('[data-avisos]').querySelector('[data-msg]');
    function diu(t) { if (msg) msg.textContent = t; }
    b.disabled = true;
    var fer = b.dataset.fer, p;
    if (fer === 'alta') {
      p = Notification.requestPermission().then(function (perm) {
        if (perm !== 'granted') throw new Error('No has donat permís per a les notificacions.');
        return navigator.serviceWorker.ready;
      }).then(function (reg) {
        return reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: clau(cfg.vapid) });
      }).then(function (sub) { return api('alta', { sub: sub.toJSON() }); })
        .then(function () { return api('prova'); });
    } else if (fer === 'prova') {
      p = api('prova').then(function () { diu('Enviada. Hauria d’arribar en uns segons.'); });
    } else if (fer === 'baixa') {
      p = navigator.serviceWorker.ready.then(function (reg) { return reg.pushManager.getSubscription(); })
        .then(function (sub) { if (!sub) return; return api('baixa', { endpoint: sub.endpoint }).then(function () { return sub.unsubscribe(); }); });
    }
    p.then(function () { if (fer !== 'prova') estat(); })
     .catch(function (err) { diu(err.message || 'No s’ha pogut fer.'); })
     .then(function () { b.disabled = false; });
  });

  estat();
})();
