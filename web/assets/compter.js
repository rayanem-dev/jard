/* Comptage : « Trouvé : où ? ». Fonctionne sans réseau : la liste est gardée sur l'appareil, les saisies
   attendent dans IndexedDB et partent au retour du réseau. Chaque saisie a un identifiant : pas de double comptage. */
(function () {
  'use strict';
  var $ = function (id) { return document.getElementById(id); };
  var campagne = parseInt(location.hash.slice(1), 10) || 0, d = null, file = [], courant = null, envoi = false;
  try { var th = localStorage.getItem('jard-theme'); if (th) document.documentElement.setAttribute('data-theme', th); } catch (e) { /* rien */ }

  var base = new Promise(function (ok, ko) {
    var r = indexedDB.open('jard', 1);
    r.onupgradeneeded = function () { r.result.createObjectStore('file', { keyPath: 'op' }); r.result.createObjectStore('donnees'); };
    r.onsuccess = function () { ok(r.result); }; r.onerror = function () { ko(r.error); };
  });
  function tx(magasin, mode, f) {
    return base.then(function (b) { return new Promise(function (ok, ko) { var t = b.transaction(magasin, mode), r = f(t.objectStore(magasin)); t.oncomplete = function () { ok(r && r.result); }; t.onerror = function () { ko(t.error); }; }); });
  }
  function T(c) { return (d && d.textes[c]) || c; }
  function el(n, c, x) { var e = document.createElement(n); if (c) e.className = c; if (x != null) e.textContent = x; return e; }
  function info(m) { $('info').textContent = m || ''; $('info').hidden = !m; }

  function appliquerTextes() {
    var h = document.documentElement; h.lang = d.langue; h.dir = d.langue === 'ar' ? 'rtl' : 'ltr';
    $('titre').textContent = d.campagne.nom; document.title = d.campagne.nom + ' · Jard';
    document.querySelectorAll('[data-t]').forEach(function (e) { e.textContent = T(e.getAttribute('data-t')); });
    $('q').placeholder = T('rechercher'); $('q').setAttribute('aria-label', T('rechercher')); $('scan').textContent = T('scanner');
    etatReseau();
  }
  function etatReseau() {
    if (!d) return;
    $('reseau').textContent = T(navigator.onLine ? 'en_ligne' : 'hors_ligne');
    var n = file.filter(function (s) { return s.campagne === campagne; }).length;
    $('attente').hidden = !n; $('attente').textContent = T('en_attente').replace('{n}', n);
  }
  /* quantité comptée affichée : saisie en attente, sinon valeur du serveur */
  function comptes(article) {
    var m = {};
    d.lignes.forEach(function (l) { if (l[0] === article) m[l[1]] = l[2]; });
    file.forEach(function (s) { if (s.campagne === campagne && s.article === article && s.emplacement) m[s.emplacement] = s.quantite; });
    return m;
  }
  function statut(a) {
    var m = comptes(a.id), v = Object.keys(m).map(function (k) { return m[k]; });
    if (v.some(function (x) { return x !== null && Number(String(x).replace(',', '.')) > 0; }) || file.some(function (s) { return s.campagne === campagne && s.article === a.id && Number(String(s.quantite).replace(',', '.')) > 0; })) return 'statut_trouve';
    return v.some(function (x) { return x !== null; }) ? 'statut_absent' : 'statut_attente';
  }
  function cle(s) { return String(s || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase(); }
  function liste() {
    var q = cle($('q').value), z = $('liste'); z.textContent = '';
    var l = d.articles.filter(function (a) { return !q || cle([a.designation, a.code, a.code_barres, a.serie, a.uid].join(' ')).indexOf(q) >= 0; });
    if (!l.length) z.appendChild(el('p', 'discret', T('aucun_article')));
    l.slice(0, 100).forEach(function (a) {
      var s = statut(a), b = el('button', 'carte article st-' + s.replace('statut_', '')); b.type = 'button';
      b.appendChild(el('strong', null, a.designation));
      b.appendChild(el('span', 'discret', [a.code, a.serie].filter(Boolean).join(' · ')));
      b.appendChild(el('span', 'pastille', T(s)));
      b.addEventListener('click', function () { ouvrir(a); }); z.appendChild(b);
    });
  }
  function ouvrir(a) {
    courant = a; info('');
    $('f-titre').textContent = a.designation + ' — ' + T('ou_est_il');
    var s = $('f-emp'), m = comptes(a.id); s.textContent = '';
    var o0 = el('option', null, T('choisir')); o0.value = ''; s.appendChild(o0);
    d.emplacements.forEach(function (e) { var o = el('option', null, e.nom + (m[e.id] != null ? ' (' + m[e.id] + ')' : '')); o.value = e.id; s.appendChild(o); });
    var n = el('option', null, '+ ' + T('nouvel_emplacement')); n.value = 'nouveau'; s.appendChild(n);
    var habituel = d.lignes.filter(function (l) { return l[0] === a.id && l[1]; }); if (habituel.length === 1) s.value = habituel[0][1];
    $('f-nouveau-l').hidden = true; $('f-nouveau').value = ''; $('f-motif').value = ''; $('f-photo').value = '';
    $('f-qte').value = a.suivi === 'unitaire' ? '1' : '';
    $('liste-zone').hidden = true; $('fiche').hidden = false; window.scrollTo(0, 0);
  }
  function fermer() { $('fiche').hidden = true; $('liste-zone').hidden = false; liste(); }
  function compresser(f) {
    if (!f) return Promise.resolve('');
    return new Promise(function (ok) {
      var img = new Image(), u = URL.createObjectURL(f);
      img.onload = function () { var r = Math.min(1, 1000 / Math.max(img.width, img.height)), c = document.createElement('canvas'); c.width = Math.max(1, Math.round(img.width * r)); c.height = Math.max(1, Math.round(img.height * r)); c.getContext('2d').drawImage(img, 0, 0, c.width, c.height); URL.revokeObjectURL(u); ok(c.toDataURL('image/jpeg', 0.7)); };
      img.onerror = function () { URL.revokeObjectURL(u); ok(''); }; img.src = u;
    });
  }
  function identifiant() { var a = new Uint8Array(16); crypto.getRandomValues(a); return Array.prototype.map.call(a, function (x) { return ('0' + x.toString(16)).slice(-2); }).join(''); }
  function ajouter(quantite) {
    var v = $('f-emp').value, nouveau = v === 'nouveau' ? $('f-nouveau').value.trim() : '';
    if (!v || (v === 'nouveau' && !nouveau)) return info(T('emplacement_requis'));
    if (!/^\d+([.,]\d+)?$/.test(quantite)) return info(T('nombre_invalide'));
    var s = { op: identifiant(), campagne: campagne, article: courant.id, emplacement: nouveau ? 0 : Number(v), nouvel_emplacement: nouveau, quantite: quantite, motif: $('f-motif').value.trim(), le: new Date().toISOString() };
    compresser($('f-photo').files[0]).then(function (p) {
      s.photo = p; return tx('file', 'readwrite', function (m) { return m.put(s); });
    }).then(function () { file.push(s); fermer(); etatReseau(); envoyer(); });
  }
  function relireFile() { return tx('file', 'readonly', function (m) { return m.getAll(); }).then(function (l) { file = l || []; etatReseau(); }); }
  function charger() {
    return fetch('index.php?p=saisie&id=' + campagne, { credentials: 'same-origin', cache: 'no-store' }).then(function (r) {
      if (r.status === 401) { info(T('reconnectez') === 'reconnectez' ? 'Session expirée : reconnectez-vous.' : T('reconnectez')); if (!d) location.href = './?p=connexion'; throw new Error('session'); }
      if (!r.ok) throw new Error('http');
      return r.json();
    }).then(function (j) { d = j; return tx('donnees', 'readwrite', function (m) { return m.put(j, campagne); }); });
  }
  function envoyer() {
    if (envoi || !navigator.onLine || !d) return Promise.resolve();
    var lot = file.filter(function (s) { return s.campagne === campagne; }).sort(function (a, b) { return a.le < b.le ? -1 : 1; }).slice(0, 10);
    if (!lot.length) return Promise.resolve();
    envoi = true;
    return charger().then(function () {   // jeton à jour avant l'envoi
      return fetch('index.php?p=saisie&id=' + campagne, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-CSRF': d.csrf }, body: JSON.stringify({ saisies: lot }) });
    }).then(function (r) { if (!r.ok) throw new Error('http'); return r.json(); }).then(function (j) {
      var refus = j.resultats.filter(function (x) { return x.statut === 'refuse'; });
      return tx('file', 'readwrite', function (m) { j.resultats.forEach(function (x) { m.delete(x.op); }); }).then(relireFile).then(charger).then(function () {
        envoi = false; if (refus.length) info(refus[0].raison); if (!$('liste-zone').hidden) liste(); etatReseau();
        if (file.some(function (s) { return s.campagne === campagne; })) return envoyer();
      });
    }).catch(function () { envoi = false; etatReseau(); });
  }
  function scanner() {
    var v = $('video'), flux = null, det = new window.BarcodeDetector();
    function stop() { if (flux) flux.getTracks().forEach(function (t) { t.stop(); }); flux = null; v.hidden = true; }
    if (!v.hidden) { v.srcObject.getTracks().forEach(function (t) { t.stop(); }); v.hidden = true; return; }
    navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } }).then(function (s) {
      flux = s; v.srcObject = s; v.hidden = false; return v.play();
    }).then(function lire() {
      if (v.hidden) return stop();
      return det.detect(v).then(function (r) {
        if (!r.length) return setTimeout(lire, 250);
        var x = r[0].rawValue; stop();
        var a = d.articles.filter(function (a) { return a.code_barres === x || a.code === x || a.uid === x; })[0];
        if (a) ouvrir(a); else { $('q').value = x; liste(); }
      });
    }).catch(function (e) { stop(); info(e.message); });
  }

  $('q').addEventListener('input', liste);
  $('f-emp').addEventListener('change', function () { $('f-nouveau-l').hidden = this.value !== 'nouveau'; });
  $('fiche').addEventListener('submit', function (e) { e.preventDefault(); ajouter($('f-qte').value.trim()); });
  $('f-absent').addEventListener('click', function () { ajouter('0'); });
  $('f-retour').addEventListener('click', fermer);
  $('scan').addEventListener('click', scanner);
  window.addEventListener('online', function () { etatReseau(); envoyer(); });
  window.addEventListener('offline', etatReseau);
  setInterval(envoyer, 30000);
  if ('serviceWorker' in navigator) navigator.serviceWorker.register('sw.js');
  if ('BarcodeDetector' in window) $('scan').hidden = false;

  relireFile().then(function () { return tx('donnees', 'readonly', function (m) { return m.get(campagne); }); }).then(function (memo) {
    if (memo) { d = memo; montrer(); }
    return charger().then(montrer, function () { if (!d) info('Hors ligne : ouvrez cette campagne une première fois avec du réseau.'); });
  }).then(envoyer);
  function montrer() {
    appliquerTextes();
    var ouverte = d.campagne.etat === 'ouverte';
    if (!ouverte) info(T('campagne_cloturee'));
    if ($('fiche').hidden) { $('liste-zone').hidden = !ouverte; liste(); }
  }
})();
