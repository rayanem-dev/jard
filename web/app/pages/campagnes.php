<?php
declare(strict_types=1);
$u = exiger(JARD_ROLES); $c = (int)$u['client_id']; $gere = peut_gerer($u);
if ($post) {
    if (!$gere) refuser();
    try { $id = campagne_creer($c, poste('nom', 120), $u['nom']); journal('campagne_ouverte', poste('nom', 120), $c, (int)$u['id']); aller('campagne', ['id' => $id]); }
    catch (Refus $r) { message(t($r->getMessage()), 'erreur'); aller('campagnes'); }
}
ob_start();
$l = rows('SELECT k.*, (SELECT COUNT(DISTINCT article_id) FROM campagne_lignes WHERE campagne_id = k.id) AS n, (SELECT COUNT(DISTINCT article_id) FROM campagne_lignes WHERE campagne_id = k.id AND compte IS NOT NULL) AS faits FROM campagnes k WHERE k.client_id = ? ORDER BY k.etat, k.id DESC', [$c]);
if (!$l): ?><p><?= e(t('aucune_campagne')) ?></p><?php endif;
foreach ($l as $k): ?>
<a class="carte lien-carte" href="./?p=campagne&amp;id=<?= (int)$k['id'] ?>"><strong><?= e($k['nom']) ?></strong>
  <span><?= e(t('etat_' . $k['etat'])) ?> · <bdi><?= (int)$k['faits'] ?> / <?= (int)$k['n'] ?></bdi></span>
  <progress max="<?= max(1, (int)$k['n']) ?>" value="<?= (int)$k['faits'] ?>"></progress></a>
<?php endforeach;
if ($gere): ?>
<form method="post" action="./?p=campagnes" class="carte"><?= champ_csrf() ?><h2><?= e(t('nouvelle_campagne')) ?></h2>
  <label><?= e(t('nom')) ?><input name="nom" required maxlength="120"></label><button><?= e(t('ouvrir_campagne')) ?></button></form>
<?php endif;
page(t('campagnes'), (string)ob_get_clean());
