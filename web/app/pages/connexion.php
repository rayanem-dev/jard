<?php
declare(strict_types=1);
if (moi()) aller('');
$erreur = '';
if ($post) {
    $erreur = connecter(poste('code', 20), poste('email'), (string)($_POST['mdp'] ?? ''));
    if ($erreur === '') aller('');
}
ob_start(); ?>
<?php if ($erreur): ?><p class="message erreur" role="alert"><?= e(t($erreur)) ?></p><?php endif; ?>
<form method="post" action="./?p=connexion" class="carte">
  <?= champ_csrf() ?>
  <label><?= e(t('code_societe')) ?><input name="code" required maxlength="20" autocapitalize="characters" autocomplete="organization" value="<?= e(poste('code', 20)) ?>"></label>
  <label><?= e(t('email')) ?><input name="email" inputmode="email" autocapitalize="none" required maxlength="150" autocomplete="username" dir="ltr" value="<?= e(poste('email')) ?>"></label>
  <label><?= e(t('mot_de_passe')) ?><input name="mdp" type="password" required autocomplete="current-password" dir="ltr"></label>
  <button><?= e(t('se_connecter')) ?></button>
</form>
<p class="discret"><a href="https://jawladev.com/#jard/essai"><?= e(t('essayer')) ?></a></p>
<?php
page(t('connexion'), (string)ob_get_clean());
