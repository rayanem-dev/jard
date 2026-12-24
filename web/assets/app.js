(function () {
  document.querySelectorAll('[data-imprimer]').forEach(function (b) { b.addEventListener('click', function () { window.print(); }); });
  var html = document.documentElement, serveur = html.lang, version = html.getAttribute('data-version');
  var url = new URL(location.href);
  function allerLangue(code) { url.searchParams.set('lang', code); location.replace(url.toString()); }
  // La langue choisie est mémorisée par basdepage ; le serveur, lui, traduit la page : on les aligne.
  try {
    if (url.searchParams.get('lang') === serveur) localStorage.setItem('jard-lang', serveur);
    var garde = localStorage.getItem('jard-lang');
    if (garde && garde !== serveur && ['fr', 'en', 'ar'].indexOf(garde) >= 0) { allerLangue(garde); return; }
  } catch (e) { /* stockage indisponible : la langue du serveur reste */ }
  var textes = {
    en: { 'version': 'version', 'nouveautés': 'what’s new', 'Actualiser': 'Refresh' },
    ar: { 'version': 'الإصدار', 'nouveautés': 'الجديد', 'Actualiser': 'تحديث' }
  };
  BasDePage.monter({
    nom: 'Jard', version: version, versionLien: 'nouveautes.json', comparer: { urlSite: 'version.json' },
    copyright: { fr: '© 2026 JawlaDev — Tous droits réservés', en: '© 2026 JawlaDev — All rights reserved', ar: '© 2026 JawlaDev — جميع الحقوق محفوظة' }[serveur], copyrightLien: { texte: 'JawlaDev', href: 'https://jawladev.com' },
    actualiser: function () { location.reload(); },
    langues: [['fr', 'Français'], ['ar', 'العربية'], ['en', 'English']], langue: serveur, surLangue: allerLangue, cle: 'jard',
    t: function (x) { return (textes[serveur] || {})[x] || x; }
  });
  BoutonInstaller.monter({ cible: '#installer', icone: 'icon-192.png', langue: serveur, serviceWorker: 'sw.js' });
})();

// Assistant d'aide (bas à gauche ; le bas de droite est à basdepage) et décor des fêtes.
if (window.Naim) window.Naim.monter({ app: 'jard', nomApp: 'Jard' });
if (window.ThemeDynamique) window.ThemeDynamique.monter({ mode: document.querySelector('.barre nav') ? 'travail' : 'accueil', entete: '.barre' });
