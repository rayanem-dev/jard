// Sauvegarde de tous les espaces avant publication (appel signé de la console). Sans application en ligne : on continue.
const crypto = require('crypto');
(async () => {
  const base = process.argv[2], cle = process.env.JAWLA_ADMIN_KEY, chemin = '/jawla-admin/v1/sauvegarde';
  const corps = JSON.stringify({ espace: 'tous', type: 'auto' }), t = Math.floor(Date.now() / 1000), n = crypto.randomBytes(16).toString('hex');
  const sig = crypto.createHmac('sha256', cle).update(['POST', chemin, t, n, crypto.createHash('sha256').update(corps).digest('hex')].join('\n')).digest('hex');
  const r = await fetch(base + chemin, { method: 'POST', body: corps, headers: { 'X-JD-Time': String(t), 'X-JD-Nonce': n, 'X-JD-Sig': sig, 'X-JD-Idem': crypto.randomBytes(16).toString('hex') } }).catch(() => null);
  if (!r || r.status === 404) return console.log('Application pas encore en ligne : pas de sauvegarde.');
  const j = await r.json().catch(() => ({}));
  if (!r.ok || (j.echecs || []).length) { console.error('Sauvegarde en échec (' + r.status + ') : publication arrêtée.'); process.exit(1); }
  console.log('Sauvegardes faites : ' + j.sauvegardes.length);
})();
