// Parcours du socle. Base MariaDB / MySQL VIDE de test :
//   JARD_TEST_DSN='mysql:unix_socket=/chemin.sock;dbname=jard_test;charset=utf8mb4' JARD_TEST_USER=… JARD_TEST_PASS=… node tests/socle.js
const { chromium, request } = require('playwright');
const { spawn } = require('child_process');
const assert = require('assert');
const fs = require('fs'), os = require('os'), path = require('path');

const PORT = 8765, BASE = `http://127.0.0.1:${PORT}/`;
const CLE = 'cle-installation-de-test-0123456789abcdef', MDP = 'motdepasse-de-test';
const captures = process.env.JARD_CAPTURES || '';
const conf = path.join(fs.mkdtempSync(path.join(os.tmpdir(), 'jard-')), 'config.php');
const php = (s) => "'" + String(s || '').replace(/\\/g, '\\\\').replace(/'/g, "\\'") + "'";
fs.writeFileSync(conf, `<?php return ['db_dsn'=>${php(process.env.JARD_TEST_DSN)},'db_user'=>${php(process.env.JARD_TEST_USER)},'db_pass'=>${php(process.env.JARD_TEST_PASS)},'install_key'=>${php(CLE)}];`);

let ok = 0;
const test = async (nom, f) => { await f(); ok++; console.log('ok', nom); };

(async () => {
  const serveur = spawn('php', ['-S', `127.0.0.1:${PORT}`, '-t', 'web'], { env: { ...process.env, JARD_CONFIG: conf }, stdio: ['ignore', 'ignore', 'pipe'] });
  let journal = ''; serveur.stderr.on('data', (d) => { journal += d; });
  const navigateur = await chromium.launch();
  const erreurs = [];
  const ouvrir = async (opt = {}) => {
    const c = await navigateur.newContext({ baseURL: BASE, serviceWorkers: 'block', ...opt });
    const p = await c.newPage();
    p.on('pageerror', (e) => erreurs.push(e.message));
    p.on('console', (m) => { if (m.type() === 'error' && !/status of 40[34]/.test(m.text())) erreurs.push(m.text()); });
    return p;
  };
  const connexion = async (p, code, email, mdp = MDP) => {
    await p.goto('?p=connexion');
    await p.fill('[name=code]', code); await p.fill('[name=email]', email); await p.fill('[name=mdp]', mdp);
    await p.click('main button');
  };
  const texte = (p) => p.textContent('main');
  const creerClient = async (p, code) => {
    const f = p.locator('form').filter({ has: p.locator('[name=societe]') });
    await f.locator('[name=code]').fill(code); await f.locator('[name=societe]').fill(`Société Démo ${code}`);
    await f.locator('[name=nom]').fill(`Gérant ${code}`); await f.locator('[name=email]').fill(`gerant@${code.toLowerCase()}.test`);
    await f.locator('[name=mdp]').fill(MDP); await f.locator('button[value=creer]').click();
  };
  const creerUtil = async (p, email, role) => {
    const f = p.locator('form').filter({ has: p.locator('[name=role]') });
    await f.locator('[name=nom]').fill(email.split('@')[0]); await f.locator('[name=email]').fill(email);
    await f.locator('[name=role]').selectOption(role); await f.locator('[name=mdp]').fill(MDP);
    await f.locator('button[value=creer]').click();
  };

  try {
    await new Promise((r) => setTimeout(r, 700));
    const api = await request.newContext({ baseURL: BASE });

    await test('installation : refusée sans clé, puis crée le schéma et le compte éditeur', async () => {
      assert.strictEqual((await api.get('install.php')).status(), 404);
      assert.strictEqual((await api.post('install.php', { form: { key: 'x'.repeat(40) } })).status(), 404);
      const r = await (await api.post('install.php', { form: { key: CLE, email: 'editeur@jard.test', mdp: MDP } })).text();
      assert.match(r, /Schéma à jour/); assert.match(r, /éditeur créé/);
      const r2 = await (await api.post('install.php', { form: { key: CLE, email: 'autre@jard.test', mdp: MDP } })).text();
      assert.doesNotMatch(r2, /éditeur créé/);
    });

    const ed = await ouvrir();
    await test('éditeur : connexion (code ADMIN) et création de deux sociétés', async () => {
      await connexion(ed, 'admin', 'editeur@jard.test');
      assert.match(ed.url(), /p=console/);
      await creerClient(ed, 'ALFA'); await creerClient(ed, 'BETA');
      assert.match(await texte(ed), /ALFA[\s\S]*BETA/);
      await creerClient(ed, 'ALFA'); assert.match(await texte(ed), /déjà pris/);
    });

    const a = await ouvrir(), b = await ouvrir();
    await test('propriétaire : connexion, ajout des trois autres profils', async () => {
      await connexion(a, 'ALFA', 'gerant@alfa.test'); assert.match(a.url(), /p=accueil/);
      await a.goto('?p=utilisateurs');
      await creerUtil(a, 'gestion@alfa.test', 'gestionnaire'); await creerUtil(a, 'magasin@alfa.test', 'magasinier'); await creerUtil(a, 'lecture@alfa.test', 'lecteur');
      assert.strictEqual(await a.locator('table tr').count(), 5);
      await creerUtil(a, 'lecture@alfa.test', 'lecteur'); assert.match(await texte(a), /déjà un compte/);
    });

    await test('isolation : une société ne voit ni ne modifie les comptes d’une autre', async () => {
      await connexion(b, 'BETA', 'gerant@beta.test'); await b.goto('?p=utilisateurs');
      assert.doesNotMatch(await texte(b), /alfa\.test/);
      const idAlfa = await a.locator('table input[name=id]').first().inputValue();
      const jeton = await b.locator('input[name=csrf]').first().inputValue();
      const r = await b.context().request.post(BASE + '?p=utilisateurs', { form: { csrf: jeton, id: idAlfa, action: 'basculer' } });
      assert.match(await r.text(), /introuvable/i);
      await a.reload(); assert.doesNotMatch(await a.textContent('table'), /Désactivé/);
    });

    await test('droits : magasinier sans gestion des comptes, propriétaire sans console, éditeur sans pages métier', async () => {
      const m = await ouvrir(); await connexion(m, 'ALFA', 'magasin@alfa.test');
      for (const page of ['utilisateurs', 'console']) assert.strictEqual((await m.goto('?p=' + page)).status(), 403);
      assert.strictEqual((await a.goto('?p=console')).status(), 403);
      assert.strictEqual((await ed.goto('?p=utilisateurs')).status(), 403);
    });

    await test('CSRF : un envoi sans jeton est refusé', async () => {
      const r = await a.context().request.post(BASE + '?p=utilisateurs', { form: { action: 'creer', nom: 'x', email: 'x@alfa.test', role: 'lecteur', mdp: MDP } });
      assert.strictEqual(r.status(), 400);
    });

    await test('désactivation : effet immédiat sur la session ouverte', async () => {
      const m = await ouvrir(); await connexion(m, 'ALFA', 'lecture@alfa.test'); assert.match(m.url(), /p=accueil/);
      await a.goto('?p=utilisateurs');
      await a.locator('tr', { hasText: 'lecture@alfa.test' }).locator('button').click();
      await m.reload(); assert.match(m.url(), /p=connexion/);
    });

    const carteAlfa = () => ed.locator('form').filter({ hasText: 'Société Démo ALFA' });
    await test('limite d’utilisateurs (fixée par l’éditeur) : création et réactivation bloquées', async () => {
      await ed.goto('?p=console');
      await carteAlfa().locator('[name=limite]').fill('3'); await carteAlfa().locator('button').click();
      await a.goto('?p=utilisateurs'); await creerUtil(a, 'trop@alfa.test', 'lecteur');
      assert.match(await texte(a), /limite d’utilisateurs/); assert.doesNotMatch(await a.textContent('table'), /trop@/);
      await a.locator('tr', { hasText: 'lecture@alfa.test' }).locator('button').click();
      assert.match(await texte(a), /limite d’utilisateurs/);
    });

    await test('suspension puis date dépassée : session coupée et connexion refusée', async () => {
      await carteAlfa().locator('[name=statut]').selectOption('suspendu'); await carteAlfa().locator('button').click();
      await a.reload(); assert.match(a.url(), /p=connexion/);
      await connexion(a, 'ALFA', 'gerant@alfa.test'); assert.match(await texte(a), /accès de votre société est fermé/);
      await carteAlfa().locator('[name=statut]').selectOption('actif'); await carteAlfa().locator('[name=fin]').fill('2020-01-01'); await carteAlfa().locator('button').click();
      await connexion(a, 'ALFA', 'gerant@alfa.test'); assert.match(await texte(a), /fermé/);
      await carteAlfa().locator('[name=fin]').fill(''); await carteAlfa().locator('button').click();
      await connexion(a, 'ALFA', 'gerant@alfa.test'); assert.match(a.url(), /p=accueil/);
    });

    await test('mot de passe : changement par l’utilisateur', async () => {
      await b.goto('?p=compte');
      await b.fill('[name=actuel]', MDP); await b.fill('[name=nouveau]', MDP + '-bis'); await b.click('main button');
      assert.match(await texte(b), /Enregistré/);
      await b.click('nav button'); await connexion(b, 'BETA', 'gerant@beta.test', MDP + '-bis'); assert.match(b.url(), /p=accueil/);
    });

    await test('force brute : blocage après 5 échecs, même avec le bon mot de passe ensuite', async () => {
      const x = await ouvrir();
      for (let i = 0; i < 5; i++) await connexion(x, 'BETA', 'gerant@beta.test', 'faux-mot-de-passe');
      assert.match(await texte(x), /incorrect/);
      await connexion(x, 'BETA', 'gerant@beta.test', MDP + '-bis'); assert.match(await texte(x), /Trop d’essais/);
    });

    await test('trois langues, arabe de droite à gauche, choix mémorisé', async () => {
      const x = await ouvrir();
      await x.goto('?p=connexion');
      for (const [l, mot, dir] of [['en', 'Sign in', 'ltr'], ['ar', 'تسجيل الدخول', 'rtl'], ['fr', 'Connexion', 'ltr']]) {
        await Promise.all([x.waitForURL('**lang=' + l + '**'), x.selectOption('.bdp-prefs select', l)]);
        assert.strictEqual(await x.getAttribute('html', 'dir'), dir);
        assert.strictEqual((await x.textContent('h1')).trim(), mot);
      }
      await x.goto('?p=connexion'); assert.strictEqual(await x.getAttribute('html', 'lang'), 'fr');
      const cles = (l) => [...fs.readFileSync(`web/app/lang/${l}.php`, 'utf8').matchAll(/^\s*'(\w+)' =>/gm)].map((m) => m[1]);
      assert.deepStrictEqual(cles('en'), cles('fr')); assert.deepStrictEqual(cles('ar'), cles('fr'));
    });

    await test('téléphone 390 px : ni débordement ni boutons superposés (3 langues, clair et sombre)', async () => {
      const x = await ouvrir({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2 });
      const controle = async (nom) => {
        const r = await x.evaluate(() => {
          const fixes = [...document.querySelectorAll('body *')].filter((e) => { const s = getComputedStyle(e); return (s.position === 'fixed' || s.position === 'sticky') && s.pointerEvents !== 'none' && e.getBoundingClientRect().width > 0; }).map((e) => e.getBoundingClientRect());
          let n = 0;
          for (let i = 0; i < fixes.length; i++) for (let j = i + 1; j < fixes.length; j++) { const p = fixes[i], q = fixes[j]; if (p.left < q.right && q.left < p.right && p.top < q.bottom && q.top < p.bottom) n++; }
          return { n, large: document.documentElement.scrollWidth - innerWidth };
        });
        assert.strictEqual(r.n, 0, nom + ' : superposition'); assert.ok(r.large <= 0, nom + ' : débordement de ' + r.large);
      };
      for (const lang of ['fr', 'en', 'ar']) for (const theme of ['light', 'dark']) {
        await x.context().clearCookies(); await x.goto('?p=connexion');
        await x.evaluate(([l, t]) => { localStorage.setItem('jard-lang', l); localStorage.setItem('jard-theme', t); }, [lang, theme]);
        await x.goto('?p=connexion&lang=' + lang); await controle(`connexion ${lang} ${theme}`);
        const select = await x.locator('.bdp-prefs select').boundingBox(), globe = await x.locator('.bdp-prefs label svg').boundingBox();
        assert.ok(select.height <= 28 && Math.abs((select.y + select.height / 2) - (globe.y + globe.height / 2)) < 4, 'sélecteur de langue déformé');
        if (lang === 'ar') assert.doesNotMatch(await x.textContent('.bdp-foot'), /Tous droits|Actualiser/);
        if (captures && theme === 'light' && lang !== 'en') await x.screenshot({ path: `${captures}/connexion-${lang}.png` });
        await connexion(x, 'ALFA', 'gerant@alfa.test');
        for (const page of ['accueil', 'utilisateurs', 'compte']) { await x.goto('?p=' + page); await controle(`${page} ${lang} ${theme}`); }
        if (captures && lang === 'ar' && theme === 'dark') { await x.goto('?p=utilisateurs'); await x.screenshot({ path: `${captures}/utilisateurs-ar.png`, fullPage: true }); }
      }
    });

    await test('aucune erreur JavaScript ni avertissement PHP', async () => {
      assert.deepStrictEqual(erreurs, []); assert.doesNotMatch(journal, /PHP (Warning|Fatal|Notice|Deprecated|Parse)/);
    });
    console.log(`\n${ok} tests réussis`);
  } catch (e) {
    console.error(e.message); console.error(journal.split('\n').filter((l) => /PHP/.test(l)).join('\n')); process.exitCode = 1;
  } finally {
    await navigateur.close(); serveur.kill();
  }
})();
