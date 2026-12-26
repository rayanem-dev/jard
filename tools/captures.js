// Captures pour la vitrine, depuis la « Société Démo » (données fictives). Base MariaDB VIDE de test :
//   JARD_TEST_DSN=… JARD_TEST_USER=… JARD_TEST_PASS=… node tools/captures.js   → kit/captures/
const { chromium, request } = require('playwright');
const { spawn } = require('child_process');
const fs = require('fs'), os = require('os'), path = require('path');
const PORT = 8768, BASE = `http://127.0.0.1:${PORT}/`, CLE = 'cle-installation-de-test-0123456789abcdef';
const sortie = path.join(__dirname, '..', 'kit', 'captures');
const tmp = fs.mkdtempSync(path.join(os.tmpdir(), 'jard-'));
const php = (s) => "'" + String(s || '').replace(/\\/g, '\\\\').replace(/'/g, "\\'") + "'";
const conf = path.join(tmp, 'config.php'), routeur = path.join(tmp, 'r.php');
fs.writeFileSync(conf, `<?php return ['db_dsn'=>${php(process.env.JARD_TEST_DSN)},'db_user'=>${php(process.env.JARD_TEST_USER)},'db_pass'=>${php(process.env.JARD_TEST_PASS)},'install_key'=>${php(CLE)},'data_dir'=>${php(path.join(tmp, 'data'))}];`);
// décor des fêtes coupé : les captures servent toute l'année
fs.writeFileSync(routeur, `<?php if (parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) === '/themedynamique.json') { header('Content-Type: application/json'); echo '{"actif":false}'; return true; } return false;`);
(async () => {
  const serveur = spawn('php', ['-S', `127.0.0.1:${PORT}`, '-t', 'web', routeur], { cwd: path.join(__dirname, '..'), env: { ...process.env, JARD_CONFIG: conf }, stdio: 'ignore' });
  const nav = await chromium.launch();
  try {
    await new Promise((r) => setTimeout(r, 700));
    await (await request.newContext({ baseURL: BASE })).post('install.php', { form: { key: CLE, email: 'editeur@jard.test', mdp: 'motdepasse-de-test' } });
    fs.mkdirSync(sortie, { recursive: true });
    for (const [nom, viewport] of [['telephone', { width: 390, height: 844 }], ['ordinateur', { width: 1280, height: 800 }]]) {
      const c = await nav.newContext({ baseURL: BASE, viewport, deviceScaleFactor: 2 }), p = await c.newPage();
      await p.goto('?p=connexion'); await p.fill('[name=code]', 'DEMO'); await p.fill('[name=email]', 'demo'); await p.fill('[name=mdp]', 'demo'); await p.click('main button');
      await p.goto('?p=articles'); const art = await p.locator('main td a').first().getAttribute('href');
      await p.goto('?p=campagnes'); const camp = await p.locator('a.lien-carte').first().getAttribute('href'), id = camp.match(/id=(\d+)/)[1];
      for (const langue of ['fr', 'ar']) {
        await c.addCookies([{ name: 'jard_lang', value: langue, url: BASE }]);
        await p.evaluate((l) => localStorage.setItem('jard-lang', l), langue);
        for (const [titre, u] of [['accueil', '?p=accueil'], ['articles', '?p=articles'], ['article', art], ['inventaire', camp], ['comptage', 'compter.html#' + id]]) {
          await p.goto(u); await p.waitForLoadState('networkidle');
          await p.screenshot({ path: path.join(sortie, `${titre}-${nom}-${langue}.png`) });
        }
      }
      await c.close();
    }
    console.log(fs.readdirSync(sortie).join(' '));
  } finally { await nav.close(); serveur.kill(); }
})().catch((e) => { console.error(e.message); process.exit(1); });
