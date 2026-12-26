// Parcours complet : chaque profil × chaque page × FR / EN / AR × clair / sombre × téléphone / ordinateur.
// Base MariaDB VIDE de test (mêmes variables que tests/socle.js).
const { chromium, request } = require('playwright');
const { spawn } = require('child_process');
const assert = require('assert');
const fs = require('fs'), os = require('os'), path = require('path');

const PORT = 8767, BASE = `http://127.0.0.1:${PORT}/`;
const CLE = 'cle-installation-de-test-0123456789abcdef', MDP = 'motdepasse-de-test';
const captures = process.env.JARD_CAPTURES || '';
const tmp = fs.mkdtempSync(path.join(os.tmpdir(), 'jard-'));
const conf = path.join(tmp, 'config.php');
const php = (s) => "'" + String(s || '').replace(/\\/g, '\\\\').replace(/'/g, "\\'") + "'";
const reglages = { db_dsn: process.env.JARD_TEST_DSN, db_user: process.env.JARD_TEST_USER, db_pass: process.env.JARD_TEST_PASS, install_key: CLE, app_key: CLE, data_dir: path.join(tmp, 'data'), app_url: BASE.slice(0, -1) };
fs.writeFileSync(conf, `<?php return [${Object.entries(reglages).map(([k, v]) => `${php(k)}=>${php(v)}`).join(',')}];`);
// le serveur intégré de PHP ignore .htaccess : ce routeur reproduit la réécriture de themedynamique.json
const routeur = path.join(tmp, 'routeur.php');
fs.writeFileSync(routeur, `<?php if (parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) === '/themedynamique.json') { header('Content-Type: application/json'); readfile(${php(path.resolve('web/themedynamique-defaut.json'))}); return true; } return false;`);

(async () => {
  const serveur = spawn('php', ['-S', `127.0.0.1:${PORT}`, '-t', 'web', routeur], { env: { ...process.env, JARD_CONFIG: conf, PHP_CLI_SERVER_WORKERS: '4' }, stdio: ['ignore', 'ignore', 'pipe'] });
  let journal = ''; serveur.stderr.on('data', (d) => { journal += d; });
  const navigateur = await chromium.launch();
  const defauts = [];
  const contexte = async (viewport) => navigateur.newContext({ baseURL: BASE, viewport, serviceWorkers: 'block' });
  const connexion = async (p, code, email) => {
    await p.goto('?p=connexion');
    await p.fill('[name=code]', code); await p.fill('[name=email]', email); await p.fill('[name=mdp]', MDP);
    await p.click('main button');
  };
  try {
    await new Promise((r) => setTimeout(r, 700));
    const http = await request.newContext({ baseURL: BASE });
    await http.post('install.php', { form: { key: CLE, email: 'editeur@jard.test', mdp: MDP } });
    // préparation par les écrans : une société, ses quatre profils, un article, un mouvement, un inventaire
    const c = await contexte({ width: 1200, height: 900 }), p = await c.newPage();
    await connexion(p, 'ADMIN', 'editeur@jard.test');
    let f = p.locator('form').filter({ has: p.locator('[name=societe]') });
    for (const [n, v] of [['code', 'ALFA'], ['societe', 'Société Test ALFA'], ['nom', 'Gérant'], ['email', 'proprietaire@alfa.test'], ['mdp', MDP]]) await f.locator(`[name=${n}]`).fill(v);
    await f.locator('button[value=creer]').click();
    await c.clearCookies(); await connexion(p, 'ALFA', 'proprietaire@alfa.test');
    for (const role of ['gestionnaire', 'magasinier', 'lecteur']) {
      await p.goto('?p=utilisateurs'); f = p.locator('form').filter({ has: p.locator('[name=role]') });
      await f.locator('[name=nom]').fill(role); await f.locator('[name=email]').fill(`${role}@alfa.test`); await f.locator('[name=role]').selectOption(role); await f.locator('[name=mdp]').fill(MDP);
      await f.locator('button[value=creer]').click();
    }
    await p.goto('?p=articles'); await p.click('details summary'); await p.fill('details [name=designation]', 'Article de démonstration au nom assez long pour un téléphone'); await p.fill('details [name=code]', 'T-1'); await p.fill('details [name=seuil]', '5'); await p.click('details button');
    const art = p.url().split('/').pop();
    await p.selectOption('[name=type]', 'entree'); await p.fill('[name=quantite]', '3'); await p.fill('[name=nouveau]', 'Réserve'); await p.click('button[value=mouvement]');
    await p.goto('?p=campagnes'); await p.fill('main [name=nom]', 'Inventaire annuel'); await p.click('main form button');
    const camp = p.url().split('/').pop(), idCamp = camp.match(/id=(\d+)/)[1];
    await c.close();

    const metier = ['?p=accueil', '?p=articles', art, '?p=emplacements', '?p=campagnes', camp, camp + '&o=suivi', camp + '&o=rapport', camp + '&o=exporter', '?p=echanges', '?p=etiquettes', '?p=compte', '?p=aide'];
    const profils = [
      { nom: 'visiteur', pages: ['?p=connexion', '?p=aide'], interdites: [] },
      { nom: 'editeur', code: 'ADMIN', pages: ['?p=console', '?p=compte', '?p=aide'], interdites: ['?p=articles', '?p=reglages', camp] },
      { nom: 'proprietaire', code: 'ALFA', pages: [...metier, '?p=utilisateurs', '?p=reglages', 'compter.html#' + idCamp], interdites: ['?p=console'] },
      { nom: 'gestionnaire', code: 'ALFA', pages: [...metier, 'compter.html#' + idCamp], interdites: ['?p=console', '?p=utilisateurs', '?p=reglages'] },
      { nom: 'magasinier', code: 'ALFA', pages: [...metier, 'compter.html#' + idCamp], interdites: ['?p=console', '?p=utilisateurs', '?p=reglages'] },
      { nom: 'lecteur', code: 'ALFA', pages: metier, interdites: ['?p=console', '?p=utilisateurs', '?p=reglages'] },
    ];
    let vues = 0;
    for (const profil of profils) {
      for (const [appareil, viewport] of [['téléphone', { width: 390, height: 844 }], ['ordinateur', { width: 1280, height: 800 }]]) {
        const ctx = await contexte(viewport), q = await ctx.newPage();
        let ou = '', attendu403 = false;
        q.on('pageerror', (e) => defauts.push(`${ou} : ${e.message}`));
        q.on('console', (m) => { if (m.type() === 'error' && !attendu403) defauts.push(`${ou} : ${m.text()}`); });
        q.on('response', (r) => { if (r.status() >= 400 && !attendu403) defauts.push(`${ou} : appel refusé ${r.status()} ${r.url()}`); });
        if (profil.code) await connexion(q, profil.code, `${profil.nom}@${profil.nom === 'editeur' ? 'jard' : 'alfa'}.test`); else await q.goto('?p=connexion');
        for (const langue of ['fr', 'en', 'ar']) for (const theme of ['light', 'dark']) {
          await ctx.addCookies([{ name: 'jard_lang', value: langue, url: BASE }]);
          await q.evaluate(([l, t]) => { localStorage.setItem('jard-lang', l); localStorage.setItem('jard-theme', t); }, [langue, theme]);
          for (const u of profil.pages) {
            ou = `${profil.nom} ${appareil} ${langue} ${theme} ${u}`;
            await q.goto(u); await q.waitForLoadState('networkidle'); vues++;
            const r = await q.evaluate(() => {
              const fixes = [...document.querySelectorAll('.naim-racine, .bdp-prefs, #installer button')].filter((e) => e.offsetWidth).map((e) => e.getBoundingClientRect());
              let n = 0;
              fixes.forEach((a, i) => fixes.slice(i + 1).forEach((b) => { if (a.left < b.right && b.left < a.right && a.top < b.bottom && b.top < a.bottom) n++; }));
              return { n, large: document.documentElement.scrollWidth - innerWidth, langue: document.documentElement.lang, sens: document.documentElement.dir, theme: document.documentElement.getAttribute('data-theme'), html: document.body.innerHTML };
            });
            if (r.n) defauts.push(ou + ' : boutons superposés');
            if (r.large > 0) defauts.push(`${ou} : débordement de ${r.large} px`);
            if (r.langue !== langue || (langue === 'ar') !== (r.sens === 'rtl')) defauts.push(`${ou} : langue ${r.langue} ${r.sens}`);
            if ((theme === 'dark') !== (r.theme === 'dark')) defauts.push(`${ou} : thème ${r.theme}`);
            if (/(Fatal error|Warning|Notice|Deprecated)<\/b>/.test(r.html)) defauts.push(ou + ' : avertissement PHP');
            if (profil.nom === 'lecteur' && u !== '?p=compte' && await q.locator('main form[method=post]').count()) defauts.push(ou + ' : formulaire de saisie pour un lecteur');
            if (captures && theme === 'dark' && appareil === 'téléphone' && profil.nom === 'proprietaire' && langue === 'fr') await q.screenshot({ path: path.join(captures, 'sombre-' + u.replace(/\W+/g, '_') + '.png') });
          }
          // tous les liens du menu du profil s'ouvrent
          if (profil.code && langue === 'fr' && theme === 'light') {
            await q.goto(profil.pages[0]);
            for (const lien of await q.locator('.barre nav a').evaluateAll((l) => l.map((a) => a.getAttribute('href')))) { ou = `${profil.nom} menu ${lien}`; await q.goto(lien); }
          }
        }
        attendu403 = true;
        for (const u of profil.interdites) { const r = await q.goto(u); if (r.status() !== 403) defauts.push(`${profil.nom} ${u} : ${r.status()} au lieu de 403`); }
        await ctx.close();
      }
      console.log('parcouru', profil.nom);
    }
    if (/PHP (Fatal|Warning|Notice|Deprecated)/.test(journal)) defauts.push('journal PHP : ' + journal.split('\n').filter((l) => /PHP (Fatal|Warning|Notice|Deprecated)/.test(l)).slice(0, 5).join(' | '));
    assert.strictEqual(defauts.length, 0, `${defauts.length} défauts\n` + [...new Set(defauts)].slice(0, 30).join('\n'));
    console.log(`${vues} écrans vérifiés, aucun défaut`);
  } catch (e) { console.error(e.message || e); process.exitCode = 1; }
  finally { await navigateur.close(); serveur.kill(); }
})();
