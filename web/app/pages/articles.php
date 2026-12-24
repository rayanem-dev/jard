<?php
declare(strict_types=1);
$u = exiger(JARD_ROLES); $c = (int)$u['client_id']; $gere = peut_gerer($u);

if ($post) {
    if (!$gere) refuser();
    try { $id = article_enregistrer($c, $_POST); message(t('enregistre')); aller('article', ['id' => $id]); }
    catch (Refus $r) { message(t($r->getMessage()), 'erreur'); aller('articles'); }
}
$qr = propre(is_string($_GET['q'] ?? null) ? $_GET['q'] : '', 80);
$like = '%' . addcslashes($qr, '%_\\') . '%';
$liste = rows('SELECT a.*, COALESCE((SELECT SUM(IF(m.vers_id IS NOT NULL, m.quantite, 0) - IF(m.de_id IS NOT NULL, m.quantite, 0)) FROM mouvements m WHERE m.client_id = a.client_id AND m.article_id = a.id), 0) AS stock
    FROM articles a WHERE a.client_id = ?' . ($qr !== '' ? ' AND (a.designation LIKE ? OR a.code LIKE ? OR a.code_barres LIKE ? OR a.categorie LIKE ? OR a.serie LIKE ?)' : '') . ' ORDER BY a.actif DESC, a.designation LIMIT 500',
    $qr !== '' ? [$c, $like, $like, $like, $like, $like] : [$c]);
$alertes = array_filter($liste, fn($a) => $a['actif'] && $a['seuil'] !== null && (float)$a['stock'] <= (float)$a['seuil']);
ob_start(); ?>
<form method="get" action="./" class="ligne"><input type="hidden" name="p" value="articles">
  <input type="search" name="q" value="<?= e($qr) ?>" placeholder="<?= e(t('rechercher')) ?>" aria-label="<?= e(t('rechercher')) ?>"><button><?= e(t('rechercher')) ?></button></form>
<?php if ($alertes): ?><p class="message erreur"><?= e(t('sous_seuil', ['n' => count($alertes)])) ?></p><?php endif; ?>
<?php if (!$liste): ?><p><?= e(t('aucun_article')) ?></p><?php else: ?>
<div class="tableau cartes"><table><thead><tr><th><?= e(t('designation')) ?></th><th><?= e(t('code')) ?></th><th><?= e(t('categorie')) ?></th><th><?= e(t('stock')) ?></th></tr></thead><tbody>
<?php foreach ($liste as $a): $bas = $a['seuil'] !== null && (float)$a['stock'] <= (float)$a['seuil']; ?>
  <tr<?= $a['actif'] ? '' : ' class="inactif"' ?>><td data-l="<?= e(t('designation')) ?>"><a href="./?p=article&amp;id=<?= (int)$a['id'] ?>"><?= e($a['designation']) ?></a></td>
  <td data-l="<?= e(t('code')) ?>"><bdi><?= e($a['code']) ?></bdi></td><td data-l="<?= e(t('categorie')) ?>"><?= e($a['categorie']) ?></td>
  <td data-l="<?= e(t('stock')) ?>"><span<?= $bas ? ' class="bas"' : '' ?>><bdi><?= e(qte($a['stock'])) ?></bdi> <?= e(t('unite_' . $a['unite'])) ?></span></td></tr>
<?php endforeach; ?></tbody></table></div>
<?php endif; ?>
<?php if ($gere): ?><details class="carte"><summary><?= e(t('nouvel_article')) ?></summary>
<form method="post" action="./?p=articles" class="champs"><?= champ_csrf() ?><?= champs_article(null) ?><button><?= e(t('ajouter')) ?></button></form></details>
<?php endif;
page(t('articles'), (string)ob_get_clean());
