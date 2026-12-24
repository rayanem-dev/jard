// Kit commercial (manuel, présentation, flyer, dépliant, e-mails FR / EN / AR) → dossier kit/.
// node tools/kit.js  (Playwright + PHP). Aucun prix, aucun numéro, aucune donnée réelle.
const { chromium } = require('playwright');
const { execFileSync } = require('child_process');
const fs = require('fs'), path = require('path');
const racine = path.join(__dirname, '..'), sortie = path.join(racine, 'kit');
const URL_APP = 'https://jard.jawladev.com/', ESSAI = 'https://jawladev.com/#jard/essai';
const aide = JSON.parse(execFileSync('php', ['-r', 'echo json_encode(require "web/app/aide_source.php", JSON_UNESCAPED_UNICODE);'], { cwd: racine }));
const logo = 'data:image/png;base64,' + fs.readFileSync(path.join(racine, 'web/icon-512.png')).toString('base64');
const T = {
  fr: { nom: 'Jard', slogan: 'Inventaire et stock pour tous les métiers', intro: 'Sachez à tout moment ce que vous avez, où c’est rangé et qui l’a déplacé.',
    points: [['Articles et emplacements', 'Vos articles, vos lieux de rangement, des seuils d’alerte.'], ['Entrées et sorties', 'Chaque mouvement est daté et signé ; rien ne s’efface.'], ['Inventaire au téléphone', 'Comptez même sans réseau, avec photos, puis lisez les écarts.'], ['Vos fichiers Excel', 'Importez votre liste, exportez-la à jour.'], ['Trois langues', 'Français, anglais et arabe, sur ordinateur et téléphone.'], ['Vos données protégées', 'Espace séparé par société, profils d’accès et sauvegardes.']],
    pour: 'Commerce · atelier · dépôt · cuisine · club · salon', essai: 'Essai gratuit', manuel: 'Manuel utilisateur', presentation: 'Présentation',
    objet: 'Jard : votre inventaire sans cahier ni tableur perdu', corps: 'Bonjour,\n\nJard est une application d’inventaire et de stock : articles, emplacements, entrées et sorties, comptage au téléphone même sans réseau, import et export Excel.\n\nDécouvrez-la : ' + URL_APP + '\nDemandez un essai gratuit : ' + ESSAI + '\n\nBien cordialement,\nL’équipe Jard — jard@jawladev.com\n' },
  en: { nom: 'Jard', slogan: 'Inventory and stock for every trade', intro: 'Know at any time what you have, where it is stored and who moved it.',
    points: [['Items and locations', 'Your items, your storage places, alert levels.'], ['Stock in and out', 'Every movement is dated and signed; nothing is erased.'], ['Counting on your phone', 'Count even offline, with photos, then review the differences.'], ['Your Excel files', 'Import your list, export it up to date.'], ['Three languages', 'French, English and Arabic, on computer and phone.'], ['Your data protected', 'A separate space per company, user roles and backups.']],
    pour: 'Shop · workshop · warehouse · kitchen · club · salon', essai: 'Free trial', manuel: 'User manual', presentation: 'Presentation',
    objet: 'Jard: stock counts without paper or lost spreadsheets', corps: 'Hello,\n\nJard is an inventory and stock application: items, locations, stock in and out, counting on your phone even offline, Excel import and export.\n\nTake a look: ' + URL_APP + '\nAsk for a free trial: ' + ESSAI + '\n\nKind regards,\nThe Jard team — jard@jawladev.com\n' },
  ar: { nom: 'جرد', slogan: 'الجرد والمخزون لكل المهن', intro: 'اعرفوا في كل وقت ما لديكم وأين وُضع ومن نقله.',
    points: [['المواد والمواقع', 'موادكم وأماكن التخزين وحدود التنبيه.'], ['الدخول والخروج', 'كل حركة مؤرخة وباسم صاحبها ولا يُمحى شيء.'], ['الجرد بالهاتف', 'عدّوا حتى دون شبكة مع الصور ثم راجعوا الفوارق.'], ['ملفات Excel', 'استوردوا قائمتكم وصدّروها محدّثة.'], ['ثلاث لغات', 'العربية والفرنسية والإنجليزية على الحاسوب والهاتف.'], ['بياناتكم محمية', 'فضاء مستقل لكل شركة وصلاحيات ونسخ احتياطية.']],
    pour: 'المحلات · الورشات · المستودعات · المطابخ · النوادي · الصالونات', essai: 'تجربة مجانية', manuel: 'دليل المستعمل', presentation: 'عرض تقديمي',
    objet: 'جرد: مخزونكم دون دفاتر ولا جداول ضائعة', corps: 'السلام عليكم،\n\nجرد تطبيق للجرد والمخزون: المواد والمواقع والدخول والخروج والعدّ بالهاتف حتى دون شبكة واستيراد وتصدير Excel.\n\nاكتشفوه: ' + URL_APP + '\nاطلبوا تجربة مجانية: ' + ESSAI + '\n\nمع خالص التحية،\nفريق جرد — jard@jawladev.com\n' },
};
const e = (s) => String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;');
const page = (l, format, corps) => `<!doctype html><html lang="${l}" dir="${l === 'ar' ? 'rtl' : 'ltr'}"><meta charset="utf-8"><style>
@page{size:${format};margin:0}*{box-sizing:border-box}body{margin:0;font:11pt/1.45 system-ui,"Noto Sans Arabic",Arial,sans-serif;color:#1d2733}
.p{padding:14mm;break-after:page}.p:last-child{break-after:auto}h1{color:#16598D;font-size:22pt;margin:6px 0}h2{color:#16598D;font-size:13pt;margin:10px 0 2px}p{margin:4px 0}
.logo{width:26mm}.qr{display:flex;align-items:center;gap:6mm;margin-top:8mm}.qr img{width:28mm;height:28mm}.bande{background:#16598D;color:#fff;border-radius:4mm;padding:5mm;margin:6mm 0}
.g{display:grid;grid-template-columns:1fr 1fr;gap:5mm}.vol{display:grid;grid-template-columns:1fr 1fr 1fr;height:209mm}.vol>div{padding:12mm;border-inline-end:1px dashed #ccd}
</style><body>${corps}</body></html>`;
const qr = (t) => `<div class="qr"><div data-qr="${URL_APP}"></div><div><strong>${e(t.essai)}</strong><br><bdi>${URL_APP}</bdi><br><bdi>${ESSAI}</bdi></div></div>`;
const tete = (t) => `<img class="logo" src="${logo}" alt=""><h1>${e(t.nom)} — ${e(t.slogan)}</h1><p>${e(t.intro)}</p>`;
const points = (l) => l.map(([a, b]) => `<div><h2>${e(a)}</h2><p>${e(b)}</p></div>`).join('');
(async () => {
  fs.mkdirSync(sortie, { recursive: true });
  const nav = await chromium.launch(), p = await nav.newPage();
  const pdf = async (nom, l, format, corps) => {
    await p.setContent(page(l, format, corps)); await p.addScriptTag({ path: path.join(racine, 'web/assets/qrcode.js') });
    await p.pdf({ path: path.join(sortie, nom + '.pdf'), preferCSSPageSize: true, printBackground: true });
  };
  for (const [l, i] of [['fr', 1], ['en', 2], ['ar', 3]]) {
    const t = T[l];
    await pdf(`flyer-${l}`, l, 'A5', `<div class="p">${tete(t)}<div class="bande">${e(t.pour)}</div><div class="g">${points(t.points.slice(0, 4))}</div>${qr(t)}</div>`);
    await pdf(`depliant-${l}`, l, 'A4 landscape', `<div class="vol"><div>${tete(t)}${qr(t)}</div><div>${points(t.points.slice(0, 3))}</div><div>${points(t.points.slice(3))}<div class="bande">${e(t.pour)}</div></div></div>`);
    await pdf(`presentation-${l}`, l, 'A4 landscape', `<div class="p">${tete(t)}<div class="bande">${e(t.pour)}</div>${qr(t)}</div><div class="p"><h1>${e(t.presentation)}</h1><div class="g">${points(t.points)}</div></div>`);
    await pdf(`manuel-${l}`, l, 'A4', `<div class="p">${tete(t)}<h1>${e(t.manuel)}</h1>${Object.values(aide).map((x) => `<div style="break-inside:avoid"><h2>${e(x[i][0])}</h2><p>${e(x[i][1])}</p></div>`).join('')}${qr(t)}</div>`);
    fs.writeFileSync(path.join(sortie, `email-${l}.txt`), `Objet : ${t.objet}\n\n${t.corps}`.replace(/^Objet : /, l === 'en' ? 'Subject: ' : l === 'ar' ? 'الموضوع: ' : 'Objet : '));
  }
  await nav.close();
  console.log('kit/ :', fs.readdirSync(sortie).join(' '));
})();
