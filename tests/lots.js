// Stock, campagne, comptage hors ligne, import / export, API signée, console, sauvegardes, démo.
// Base MariaDB VIDE de test (mêmes variables que tests/socle.js).
const { chromium, request } = require('playwright');
const { spawn } = require('child_process');
const assert = require('assert');
const crypto = require('crypto');
const fs = require('fs'), os = require('os'), path = require('path');

const PORT = 8766, BASE = `http://127.0.0.1:${PORT}/`;
const CLE = 'cle-installation-de-test-0123456789abcdef', ADMIN = 'cle-console-de-test-0123456789abcdef', MDP = 'motdepasse-de-test';
const captures = process.env.JARD_CAPTURES || '';
const tmp = fs.mkdtempSync(path.join(os.tmpdir(), 'jard-'));
const conf = path.join(tmp, 'config.php');
const php = (s) => "'" + String(s || '').replace(/\\/g, '\\\\').replace(/'/g, "\\'") + "'";
const reglages = { db_dsn: process.env.JARD_TEST_DSN, db_user: process.env.JARD_TEST_USER, db_pass: process.env.JARD_TEST_PASS, install_key: CLE,
  app_key: 'cle-application-de-test-0123456789abcdef', jawla_admin_key: ADMIN, jawla_admin_http: '1', api_http: '1', data_dir: path.join(tmp, 'data'), app_url: BASE.slice(0, -1) };
fs.writeFileSync(conf, `<?php return [${Object.entries(reglages).map(([k, v]) => `${php(k)}=>${php(v)}`).join(',')}];`);
// le serveur intégré de PHP ignore .htaccess : ce routeur reproduit les réécritures
const routeur = path.join(tmp, 'routeur.php');
fs.writeFileSync(routeur, `<?php $u = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (str_starts_with($u, '/jawla-admin/v1/')) { require ${php(path.resolve('web/jawla-admin.php'))}; return true; }
if ($u === '/api/v1/inventaire') { require ${php(path.resolve('web/api.php'))}; return true; }
return false;`);

let ok = 0;
const test = async (nom, f) => { await f(); ok++; console.log('ok', nom); };
const hex = (n) => crypto.randomBytes(n).toString('hex');

(async () => {
  const serveur = spawn('php', ['-S', `127.0.0.1:${PORT}`, '-t', 'web', routeur], { env: { ...process.env, JARD_CONFIG: conf, PHP_CLI_SERVER_WORKERS: '4' }, stdio: ['ignore', 'ignore', 'pipe'] });
  let journal = ''; serveur.stderr.on('data', (d) => { journal += d; });
  const navigateur = await chromium.launch();
  const erreurs = [];
  const ouvrir = async (opt = {}) => {
    const c = await navigateur.newContext({ baseURL: BASE, ...opt });
    const p = await c.newPage();
    p.on('pageerror', (e) => erreurs.push(e.message));
    p.on('console', (m) => { if (m.type() === 'error' && !/status of 40[134]|ERR_INTERNET_DISCONNECTED/.test(m.text())) erreurs.push(m.text() + ' @ ' + m.location().url); });
    return p;
  };
  const connexion = async (p, code, email, mdp = MDP) => {
    await p.goto('?p=connexion');
    await p.fill('[name=code]', code); await p.fill('[name=email]', email); await p.fill('[name=mdp]', mdp);
    await p.click('main button');
  };
  const texte = (p) => p.textContent('main');
  const photo = async (p, nom) => { if (captures) await p.screenshot({ path: path.join(captures, nom + '.png'), fullPage: true }); };
  const creerArticle = async (p, c) => {
    await p.goto('?p=articles'); await p.click('details summary');
    for (const [k, v] of Object.entries(c)) { if (k === 'suivi' || k === 'unite') await p.selectOption(`details [name=${k}]`, v); else await p.fill(`details [name=${k}]`, v); }
    await p.click('details button');
  };
  const mouvement = async (p, type, qte, o = {}) => {
    await p.selectOption('[name=type]', type); await p.fill('[name=quantite]', qte);
    if (o.de) await p.selectOption('[name=de]', { label: o.de });
    if (o.vers) await p.selectOption('[name=vers]', { label: o.vers });
    if (o.nouveau) await p.fill('[name=nouveau]', o.nouveau);
    await p.click('button[value=mouvement]');
  };
  // boutons flottants : jamais de superposition (règle du propriétaire)
  const superposes = async (p) => {
    await p.waitForSelector('.naim-racine'); await p.waitForSelector('.bdp-prefs');
    return p.evaluate(() => {
      const l = ['.naim-racine', '.bdp-prefs', '#installer button'].map((s) => [s, document.querySelector(s)]).filter(([, e]) => e && e.offsetWidth).map(([s, e]) => [s, e.getBoundingClientRect()]);
      const o = [];
      l.forEach(([a, r], i) => l.slice(i + 1).forEach(([b, q]) => { if (r.left < q.right && q.left < r.right && r.top < q.bottom && q.top < r.bottom) o.push(a + ' / ' + b); }));
      return o;
    });
  };
  const stock = async (p) => (await p.locator('.kpis b').first().textContent()).trim();

  try {
    await new Promise((r) => setTimeout(r, 700));
    const http = await request.newContext({ baseURL: BASE });
    await http.post('install.php', { form: { key: CLE, email: 'editeur@jard.test', mdp: MDP } });
    const ed = await ouvrir();
    await connexion(ed, 'ADMIN', 'editeur@jard.test');
    for (const code of ['ALFA', 'BETA']) {
      const f = ed.locator('form').filter({ has: ed.locator('[name=societe]') });
      await f.locator('[name=code]').fill(code); await f.locator('[name=societe]').fill(`Société Test ${code}`);
      await f.locator('[name=nom]').fill(`Gérant ${code}`); await f.locator('[name=email]').fill(`gerant@${code.toLowerCase()}.test`);
      await f.locator('[name=mdp]').fill(MDP); await f.locator('button[value=creer]').click();
    }
    const a = await ouvrir({ viewport: { width: 1200, height: 900 } }), b = await ouvrir();
    await connexion(a, 'ALFA', 'gerant@alfa.test'); await connexion(b, 'BETA', 'gerant@beta.test');

    let idArt, urlArt;
    await test('stock : entrée, transfert, sortie, négatif signalé puis refusé, annulation tracée', async () => {
      await creerArticle(a, { code: 'V-1', designation: 'Vis 4 × 40', seuil: '5', unite: 'boite' });
      urlArt = a.url(); idArt = new URL(urlArt).searchParams.get('id'); assert(idArt);
      await mouvement(a, 'entree', '10', { nouveau: 'Réserve' }); assert.strictEqual(await stock(a), '10 boîte');
      await mouvement(a, 'transfert', '4', { de: 'Réserve', nouveau: 'Atelier' }); assert.strictEqual(await stock(a), '10 boîte');
      assert.match(await texte(a), /Réserve : 6/); assert.match(await texte(a), /Atelier : 4/);
      await mouvement(a, 'sortie', '9', { de: 'Atelier' }); assert.match(await texte(a), /négatif/); assert.strictEqual(await stock(a), '1 boîte');
      await a.locator('button[value=annuler]').first().click(); assert.strictEqual(await stock(a), '10 boîte');
      assert.match(await texte(a), /Annulation/);
      await a.goto('?p=reglages'); await a.selectOption('[name=stock_negatif]', 'refuser'); await a.click('button[value=stock]');
      await a.goto(urlArt); await mouvement(a, 'sortie', '99', { de: 'Atelier' });
      assert.match(await texte(a), /insuffisant/i); assert.strictEqual(await stock(a), '10 boîte');
      await mouvement(a, 'entree', '-3', { vers: 'Atelier' }); assert.strictEqual(await stock(a), '10 boîte');
    });

    await test('isolation : une autre société ne voit rien et ne peut rien écrire', async () => {
      await b.goto(urlArt); assert.match(await texte(b) + await b.title(), /introuvable/i);
      await b.goto('?p=articles'); assert.doesNotMatch(await texte(b), /Vis 4/);
      await b.goto('?p=emplacements'); assert.doesNotMatch(await texte(b), /Réserve|Atelier/);
    });

    await test('emplacements : écritures proches proposées puis fusionnées, stock transféré', async () => {
      await a.goto('?p=emplacements'); await a.fill('[name=nom][placeholder]', 'Atelier 1'); await a.click('button[value=ajouter]');
      await a.fill('[name=nom][placeholder]', 'atelier  1.'); await a.click('button[value=ajouter]');
      assert.strictEqual(await a.locator('.carte strong', { hasText: /^Atelier 1$/ }).count(), 1, 'même écriture : pas de doublon');
      await a.locator('.carte').filter({ hasText: /^\s*Atelier · / }).locator('input[type=checkbox]').check();
      await a.locator('.carte').filter({ hasText: /Atelier 1 · / }).locator('input[type=checkbox]').check();
      await a.click('#fus button');
      assert.match(await texte(a), /Autres écritures/);
      await a.goto(urlArt); assert.strictEqual(await stock(a), '10 boîte');
    });

    const csv = path.join(tmp, 'liste.csv');
    fs.writeFileSync(csv, 'Liste du parc;;;\nN° inv;Désignation FR;Position;Quantité\nV-1;Vis 4 × 40;Réserve;8\nP-1;Perceuse de test;Établi;1\nP-2;=HYPERLINK("x");Établi;2\n');
    await test('import CSV : aperçu sans effet, puis application ; réimport sans doublon', async () => {
      const envoyer = async () => { await a.goto('?p=echanges'); await a.locator('input[accept^=".csv"]').setInputFiles(csv); await a.click('button[value=analyser]'); };
      await envoyer();
      assert.match(await texte(a), /3 lignes : 2 nouveaux articles, 1 déjà connus/);
      await a.goto('?p=articles'); assert.doesNotMatch(await texte(a), /Perceuse/);
      await a.goto('?p=echanges'); await a.click('button[value=appliquer]');
      assert.match(await texte(a), /2 créés, 1 mis à jour/);
      await envoyer(); await a.click('button[value=appliquer]'); assert.match(await texte(a), /0 créés, 3 mis à jour, 0 stocks/);
    });

    await test('exports : CSV sans formule active, Excel et JSON au format', async () => {
      const r = await a.context().request.get('?p=echanges&export=articles');
      const t = await r.text(); assert.match(t, /Perceuse de test/); assert.doesNotMatch(t, /(^|;)"?=HYPERLINK/m);
      const x = await (await a.context().request.get('?p=echanges&export=xlsx')).body(); assert.strictEqual(x.slice(0, 2).toString(), 'PK');
      const j = await (await a.context().request.get('?p=echanges&export=json')).json();
      assert.strictEqual(j.format, 'jard.inventaire'); assert.strictEqual(j.version, '1.0'); assert.strictEqual(j.articles.length, 3);
      assert.strictEqual((await b.context().request.get('?p=echanges&export=json').then((r) => r.json())).articles.length, 0);
    });

    let urlCamp, idCamp;
    const tel = await ouvrir({ viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true });
    await test('comptage hors ligne : saisies gardées sur le téléphone puis envoyées une seule fois', async () => {
      await a.goto('?p=campagnes'); await a.fill('main [name=nom]', 'Inventaire de test'); await a.click('main form button');
      urlCamp = a.url(); idCamp = new URL(urlCamp).searchParams.get('id'); assert(idCamp);
      await connexion(tel, 'ALFA', 'gerant@alfa.test');
      await tel.goto('compter.html#' + idCamp);
      await tel.waitForSelector('button.article');
      await tel.evaluate(() => navigator.serviceWorker.ready);
      await tel.reload(); await tel.waitForSelector('button.article');
      await tel.context().setOffline(true);
      await tel.reload(); await tel.waitForSelector('button.article');   // la page s'ouvre sans réseau
      await tel.fill('#q', 'vis'); await tel.locator('button.article').first().click();
      await tel.selectOption('#f-emp', { index: 1 }); await tel.fill('#f-qte', '7');
      const img = path.join(tmp, 'p.png'); await tel.screenshot({ path: img }); await tel.setInputFiles('#f-photo', img);
      await tel.click('#fiche button[data-t=enregistrer]');
      await tel.waitForSelector('#attente:not([hidden])');
      assert.match(await tel.textContent('#attente'), /1 saisie/);
      await photo(tel, 'comptage-hors-ligne');
      await tel.context().setOffline(false);
      await tel.waitForSelector('#attente', { state: 'hidden' });
      await a.goto(urlCamp + '&o=exporter');
      await a.goto(urlCamp); assert.match(await texte(a), /Trouvé/);
      // rejouer la même opération ne compte pas deux fois
      const d = await (await tel.context().request.get('?p=saisie&id=' + idCamp)).json();
      const s = { op: 'operation-rejouee-1', article: d.articles[0].id, emplacement: d.emplacements[0].id, quantite: '1', le: new Date().toISOString() };
      const envoi = () => tel.context().request.post('?p=saisie&id=' + idCamp, { headers: { 'X-CSRF': d.csrf }, data: { saisies: [s] } }).then((r) => r.json());
      assert.strictEqual((await envoi()).resultats[0].statut, 'cree');
      assert.strictEqual((await envoi()).resultats[0].statut, 'deja_recu');
      assert.strictEqual((await tel.context().request.post('?p=saisie&id=' + idCamp, { data: { saisies: [s] } })).status(), 400, 'sans jeton');
      assert.strictEqual((await b.context().request.get('?p=saisie&id=' + idCamp)).status(), 404);
    });

    await test('photo : visible par sa société seulement', async () => {
      await a.goto(urlCamp + '&o=rapport');
      const src = await a.locator('.fiche img').first().getAttribute('src');
      assert.strictEqual((await a.context().request.get(src)).headers()['content-type'], 'image/jpeg');
      assert.strictEqual((await b.context().request.get(src)).status(), 404);
      await photo(a, 'rapport');
    });

    await test('campagne : suivi, Excel coloré, réinjection, clôture avec ajustements', async () => {
      await a.goto(urlCamp + '&o=suivi'); assert.match(await texte(a), /Rythme/);
      const x = await (await a.context().request.get(urlCamp + '&export=xlsx')).body(); assert.strictEqual(x.slice(0, 2).toString(), 'PK');
      await a.goto(urlCamp + '&o=exporter'); await a.locator('input[type=file]').setInputFiles(csv);
      const [dl] = await Promise.all([a.waitForEvent('download'), a.click('button[value=reinjecter]')]);
      assert.match(dl.suggestedFilename(), /xlsx$/);
      await a.goto(urlCamp); await a.check('[name=confirme]'); await a.click('button[value=cloturer]');
      assert.match(await texte(a), /Inventaire clôturé : \d+ ajustement/);
      await a.goto(urlArt); assert.match(await texte(a), /Inventaire : Inventaire de test/);
    });

    const signer = (secret, methode, chemin, corps, t = Math.floor(Date.now() / 1000), nonce = hex(16)) => ({
      'X-JD-Time': String(t), 'X-JD-Nonce': nonce, 'X-JD-Sig': crypto.createHmac('sha256', secret).update([methode, chemin, t, nonce, crypto.createHash('sha256').update(corps).digest('hex')].join('\n')).digest('hex') });

    await test('API signée : lecture, écriture idempotente, rejeu et mauvaise signature refusés', async () => {
      await a.goto('?p=reglages'); await a.fill('[name=app]', 'sila'); await a.click('button[value=cle]');
      const bdi = await a.locator('p bdi').allTextContents();
      const kid = bdi.find((x) => x.startsWith('X-JD-Key')).split(': ')[1], secret = bdi.find((x) => /^[a-f0-9]{64}$/.test(x));
      await a.reload(); assert.doesNotMatch(await a.content(), new RegExp(secret));
      const get = signer(secret, 'GET', '/api/v1/inventaire?depuis=0', '');
      const r = await http.get('api/v1/inventaire?depuis=0', { headers: { ...get, 'X-JD-Key': kid } });
      assert.strictEqual(r.status(), 200); const j = await r.json(); assert.strictEqual(j.articles.length, 3);
      assert.strictEqual((await http.get('api/v1/inventaire?depuis=0', { headers: { ...get, 'X-JD-Key': kid } })).status(), 401, 'rejeu');
      assert.strictEqual((await http.get('api/v1/inventaire?depuis=0', { headers: { ...signer('x'.repeat(64), 'GET', '/api/v1/inventaire?depuis=0', ''), 'X-JD-Key': kid } })).status(), 401);
      const corps = JSON.stringify({ format: 'jard.inventaire', version: '1.0', articles: [{ id: 'sila-art-1', designation: 'Article venu de Sila', unite: 'piece' }] });
      const idem = hex(16);
      const poster = () => http.post('api/v1/inventaire', { headers: { ...signer(secret, 'POST', '/api/v1/inventaire', corps), 'X-JD-Key': kid, 'X-JD-Idem': idem, 'Content-Type': 'application/json' }, data: corps });
      const r1 = await (await poster()).json(); assert.strictEqual(r1.resultats[0].statut, 'cree', JSON.stringify(r1));
      assert.deepStrictEqual(await (await poster()).json(), r1);
      await a.goto('?p=articles'); assert.strictEqual(await a.locator('a', { hasText: 'Article venu de Sila' }).count(), 1);
      await b.goto('?p=articles'); assert.doesNotMatch(await texte(b), /venu de Sila/);
    });

    const console_ = async (methode, chemin, corps = '', idem = methode === 'POST' ? hex(16) : null) => {
      const h = signer(ADMIN, methode, chemin, corps); if (idem) h['X-JD-Idem'] = idem;
      const r = await http.fetch(chemin.slice(1), { method: methode, headers: h, data: corps || undefined });
      const t = await r.text(); return { code: r.status(), j: t ? JSON.parse(t) : null };
    };
    await test('console JawlaDev : ping, clients sans donnée métier, évaluation, licence', async () => {
      assert.strictEqual((await http.get('jawla-admin/v1/ping')).status(), 401);
      assert.strictEqual((await console_('GET', '/jawla-admin/v1/ping')).j.app, 'jard');
      const l = await console_('GET', '/jawla-admin/v1/clients');
      assert.strictEqual(l.j.clients.length, 2); assert.doesNotMatch(JSON.stringify(l.j), /Vis|Perceuse|mot_de_passe/);
      const idem = hex(16), corps = JSON.stringify({ nom: 'Atelier Fictif', contact_email: 'essai@fictif.test', jours: 14 });
      const e = await console_('POST', '/jawla-admin/v1/evaluation', corps, idem);
      assert.strictEqual(e.code, 200, JSON.stringify(e.j)); assert.strictEqual(e.j.client.licence.type, 'essai'); assert.doesNotMatch(JSON.stringify(e.j), /definir|mot_de_passe/);
      assert.deepStrictEqual((await console_('POST', '/jawla-admin/v1/evaluation', corps, idem)).j, e.j);
      assert.strictEqual((await console_('POST', '/jawla-admin/v1/evaluation', corps)).code, 409);
      const lic = (o) => console_('POST', '/jawla-admin/v1/licence', JSON.stringify({ id: e.j.client.id, ...o }));
      assert.strictEqual((await lic({ action: 'suspendre' })).j.client.licence.statut, 'suspendu');
      assert.strictEqual((await lic({ action: 'reactiver' })).j.client.licence.statut, 'essai');
      assert.strictEqual((await lic({ action: 'convertir', type: 'annuel', fin: '2099-01-01', limite_utilisateurs: 3 })).j.client.limite_utilisateurs, 3);
    });

    await test('sauvegardes : création, restauration d’un seul espace avec confirmation, console', async () => {
      await a.goto('?p=reglages'); await a.click('button[value=sauvegarder]');
      await creerArticle(a, { code: 'APRES', designation: 'Créé après la sauvegarde' });
      await a.goto('?p=reglages');
      const restaurer = async (confirme) => { await a.locator('details summary').first().click(); await a.locator('details [name=confirme]').first().fill(confirme); await a.locator('details button[value=restaurer]').first().click(); };
      await restaurer("BETA"); assert.match(await texte(a), /Confirmation incorrecte/);
      await a.goto('?p=reglages'); await restaurer('ALFA'); assert.match(await texte(a), /Restauration faite/, await texte(a));
      await a.goto('?p=articles');
      assert.doesNotMatch(await texte(a), /après la sauvegarde/); assert.match(await texte(a), /Perceuse de test/);
      const s = await console_('POST', '/jawla-admin/v1/sauvegarde', JSON.stringify({ espace: 'tous', type: 'auto' }));
      assert.strictEqual(s.code, 200, JSON.stringify(s.j)); assert.strictEqual(s.j.echecs.length, 0);
      const l = await console_('GET', '/jawla-admin/v1/sauvegardes'); assert(l.j.sauvegardes.length >= 4); assert(!l.j.sauvegardes.some((x) => x.espace === 'DEMO'));
    });

    const demo = await ouvrir({ viewport: { width: 390, height: 844 } });
    await test('démonstration : demo / demo, données fictives, comptes verrouillés', async () => {
      await connexion(demo, 'DEMO', 'demo', 'demo'); assert.match(demo.url(), /p=accueil/);
      await demo.goto('?p=articles'); assert.match(await texte(demo), /Ramette/); await photo(demo, 'demo-articles-390');
      await demo.goto('?p=compte'); await demo.fill('[name=actuel]', 'demo'); await demo.fill('[name=nouveau]', 'autre-mot-de-passe'); await demo.click('main form button');
      assert.match(await texte(demo), /démonstration/);
    });

    await test('toutes les pages : 3 langues, 390 px sans débordement, aucune erreur PHP ni JavaScript', async () => {
      await demo.goto('?p=campagnes'); const k = await demo.locator('a.lien-carte').first().getAttribute('href');
      await demo.goto('?p=articles'); const art = await demo.locator('main td a').first().getAttribute('href');
      const pages = ['?p=accueil', '?p=articles', art, '?p=emplacements', '?p=campagnes', k, k + '&o=suivi', k + '&o=rapport', k + '&o=exporter', '?p=echanges', '?p=reglages', '?p=etiquettes', '?p=aide', 'compter.html#' + k.match(/id=(\d+)/)[1]];
      for (const lg of ['fr', 'en', 'ar']) {
        await demo.context().addCookies([{ name: 'jard_lang', value: lg, url: BASE }]);
        await demo.evaluate((l) => localStorage.setItem('jard-lang', l), lg);
        for (const u of pages) {
          await demo.goto(u); await demo.waitForLoadState('networkidle');
          const c = await demo.content(); assert.doesNotMatch(c, /(Fatal error|Warning|Notice|Deprecated)<\/b>/, lg + ' ' + u);
          const large = await demo.evaluate(() => document.documentElement.scrollWidth); assert(large <= 390, `${lg} ${u} : ${large} px`);
          if (!u.startsWith('compter')) assert.deepStrictEqual(await superposes(demo), [], `${lg} ${u}`);
          if (lg === 'ar') await photo(demo, 'ar-' + u.replace(/\W+/g, '_'));
        }
      }
      await demo.goto('?p=etiquettes'); assert(await demo.locator('[data-qr] img').count() >= 6);
      assert.deepStrictEqual(erreurs, []);
      assert.doesNotMatch(journal, /PHP (Fatal|Warning|Notice|Deprecated)|api : |jawla-admin : /);
    });

    await test('page publique : aide lisible sans connexion, aucun chevauchement, naim-kb.json à jour', async () => {
      const v = await ouvrir({ viewport: { width: 390, height: 844 } });
      for (const u of ['?p=connexion', '?p=aide']) { await v.goto(u); assert.deepStrictEqual(await superposes(v), []); }
      assert.match(await texte(v), /Comment faire un inventaire/); await photo(v, 'aide-publique');
      const kb = JSON.parse(fs.readFileSync('web/naim-kb.json', 'utf8'));
      assert.strictEqual(kb.version, JSON.parse(fs.readFileSync('web/version.json', 'utf8')).version);
      assert.strictEqual(JSON.parse(fs.readFileSync('web/nouveautes.json', 'utf8')).versions[0].version, kb.version);
      for (const x of kb.passages) { assert(x.titre.length >= 3 && x.titre.length <= 120, x.id); assert(x.texte.length >= 40 && x.texte.length <= 1200, x.id + ' ' + x.langue + ' ' + x.texte.length); assert.match(x.id, /^[a-z0-9][a-z0-9._-]{1,79}$/); }
    });

    console.log(`${ok} contrôles réussis`);
  } catch (e) {
    console.error(e); console.error('--- journal PHP ---\n' + journal.split('\n').filter((l) => /PHP |api :|jawla/.test(l)).slice(-15).join('\n')); if (erreurs.length) console.error(erreurs);
    process.exitCode = 1;
  } finally { await navigateur.close(); serveur.kill(); }
})();
