<?php
declare(strict_types=1);

function page(string $titre, string $contenu): void
{
    $l = langue();
    $u = moi();
    $m = $_SESSION['message'] ?? null;
    unset($_SESSION['message']);
    $version = json_decode((string)file_get_contents(__DIR__ . '/../version.json'), true)['version'];
    ?><!doctype html>
<html lang="<?= $l ?>" dir="<?= $l === 'ar' ? 'rtl' : 'ltr' ?>" data-version="<?= e($version) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= e($titre) ?> · Jard</title>
<meta name="theme-color" content="#16598D">
<link rel="manifest" href="manifest.json">
<link rel="icon" href="icon-192.png">
<link rel="apple-touch-icon" href="apple-touch-icon.png">
<link rel="stylesheet" href="assets/app.css">
<link rel="stylesheet" href="themedynamique.css">
</head>
<body>
<header class="barre">
  <a class="marque" href="./"><img src="icon-192.png" alt="" width="32" height="32"> <strong>Jard</strong> <span lang="ar">جرد</span></a>
  <?php if ($u): ?>
  <span class="espace<?= $u['role'] === 'editeur' ? ' editeur' : '' ?>"><?= e($u['role'] === 'editeur' ? t('editeur') : $u['code']) ?></span>
  <nav>
    <?php if ($u['role'] === 'editeur'): ?>
      <a href="./?p=console"><?= e(t('clients')) ?></a>
    <?php else: ?>
      <a href="./?p=accueil"><?= e(t('accueil')) ?></a>
      <a href="./?p=articles"><?= e(t('articles')) ?></a>
      <a href="./?p=emplacements"><?= e(t('emplacements')) ?></a>
      <a href="./?p=campagnes"><?= e(t('campagnes')) ?></a>
      <a href="./?p=echanges"><?= e(t('echanges')) ?></a>
      <?php if ($u['role'] === 'proprietaire'): ?><a href="./?p=utilisateurs"><?= e(t('utilisateurs')) ?></a> <a href="./?p=reglages"><?= e(t('reglages')) ?></a><?php endif; ?>
    <?php endif; ?>
    <a href="./?p=aide"><?= e(t('aide')) ?></a>
    <a href="./?p=compte"><?= e(t('mon_compte')) ?></a>
    <form method="post" action="./?p=deconnexion"><?= champ_csrf() ?><button class="lien"><?= e(t('deconnexion')) ?></button></form>
  </nav>
  <?php endif; ?>
  <span id="installer"></span>
</header>
<main>
  <h1><?= e($titre) ?></h1>
  <?php if ($m): ?><p class="message <?= e($m[1]) ?>" role="status"><?= e($m[0]) ?></p><?php endif; ?>
  <?= $contenu ?>
  <?php if (!$u): ?><p class="noprint"><a href="./?p=aide"><?= e(t('aide')) ?></a></p><?php endif; ?>
</main>
<script src="basdepage.js"></script>
<script src="boutoninstaller.js"></script>
<script src="naim.js"></script>
<script src="themedynamique.js"></script>
<script src="assets/app.js"></script>
</body>
</html>
<?php
}
