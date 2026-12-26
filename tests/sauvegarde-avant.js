// La publication n'est bloquée que si l'application est installée et que la sauvegarde échoue.
const http = require('http');
const { execFile } = require('child_process');
const assert = require('assert');
const cas = [
  ['réussie', 200, { ok: true, sauvegardes: [{}], echecs: [] }, 0],
  ['partielle', 200, { ok: true, sauvegardes: [{}], echecs: [{ espace: 'A' }] }, 1],
  ['tout en échec', 500, { ok: false, err: 'echec', echecs: [{ espace: 'ADMIN' }] }, 1],
  ['réponse inattendue', 409, { ok: false }, 1],
  ['base vide', 500, { ok: false, err: 'erreur' }, 0],
  ['erreur PHP vide', 500, null, 0],
  ['base injoignable', 503, null, 0],
  ['pas de route', 404, null, 0],
  ['clé différente', 401, null, 0],
  ['interdit', 403, null, 0],
];
const lancer = (url) => new Promise((r) => execFile('node', ['tools/sauvegarde-avant.js', url], { env: { ...process.env, JAWLA_ADMIN_KEY: 'x'.repeat(32) } }, (e, s) => r({ code: e ? e.code : 0, s })));
(async () => {
  for (const [nom, statut, corps, attendu] of cas) {
    const s = http.createServer((q, r) => { r.writeHead(statut); r.end(corps ? JSON.stringify(corps) : ''); });
    await new Promise((r) => s.listen(0, '127.0.0.1', r));
    const res = await lancer(`http://127.0.0.1:${s.address().port}`);
    s.close();
    assert.strictEqual(res.code, attendu, nom + ' : ' + res.s);
    console.log('ok', nom);
  }
  assert.strictEqual((await lancer('http://127.0.0.1:1')).code, 0, 'injoignable');
  console.log(`${cas.length + 1} cas réussis`);
})().catch((e) => { console.error(e.message); process.exit(1); });
