// Sauvegarde de tous les espaces avant publication (appel signé de la console).
// La publication n'est arrêtée que si l'application est installée ET que la sauvegarde échoue.
// Application injoignable ou pas encore installée (base vide) : avertissement, et on publie.
const crypto = require('crypto');
const SANS_APPLICATION = [401, 403, 404, 500, 502, 503];
const avertir = (m) => console.log(`::warning::${m} Publication sans sauvegarde préalable.`);
(async () => {
  const base = process.argv[2], cle = process.env.JAWLA_ADMIN_KEY, chemin = '/jawla-admin/v1/sauvegarde';
  const corps = JSON.stringify({ espace: 'tous', type: 'auto' }), t = Math.floor(Date.now() / 1000), n = crypto.randomBytes(16).toString('hex');
  const sig = crypto.createHmac('sha256', cle).update(['POST', chemin, t, n, crypto.createHash('sha256').update(corps).digest('hex')].join('\n')).digest('hex');
  const r = await fetch(base + chemin, { method: 'POST', body: corps, signal: AbortSignal.timeout(120000), headers: { 'X-JD-Time': String(t), 'X-JD-Nonce': n, 'X-JD-Sig': sig, 'X-JD-Idem': crypto.randomBytes(16).toString('hex') } }).catch(() => null);
  if (!r) return avertir('Application injoignable.');
  const j = await r.json().catch(() => ({}));
  if (r.ok && j.ok && !(j.echecs || []).length) return console.log('Sauvegardes faites : ' + j.sauvegardes.length);
  // « echecs » : l'application est installée et au moins une sauvegarde a raté
  if (!(j.echecs || []).length && SANS_APPLICATION.includes(r.status)) return avertir(`Pas de sauvegarde possible (réponse ${r.status} : application pas installée, base injoignable ou clé différente).`);
  console.error(`::error::Sauvegarde en échec (${r.status}) : publication arrêtée.`);
  process.exit(1);
})();
