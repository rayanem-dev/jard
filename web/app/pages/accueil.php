<?php
declare(strict_types=1);
$u = exiger(JARD_ROLES);
ob_start(); ?>
<p><?= e(t('bonjour', ['nom' => $u['nom']])) ?></p>
<div class="carte">
  <p><strong><?= e($u['societe']) ?></strong></p>
  <p><?= e(t('votre_profil')) ?> : <?= e(t('role_' . $u['role'])) ?></p>
  <p class="discret"><?= e(t('bientot')) ?></p>
</div>
<?php
page(t('accueil'), (string)ob_get_clean());
