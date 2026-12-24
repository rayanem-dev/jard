<?php
declare(strict_types=1);
$u = exiger(JARD_ROLES);
ob_start(); ?>
<p><?= e(t('bonjour', ['nom' => $u['nom']])) ?></p>
<?php $c = (int)$u['client_id'];
$n = fn(string $sql) => (int)q($sql, [$c])->fetchColumn();
$alertes = rows('SELECT a.id, a.designation, a.seuil, COALESCE(SUM(IF(m.vers_id IS NOT NULL, m.quantite, 0) - IF(m.de_id IS NOT NULL, m.quantite, 0)), 0) AS stock FROM articles a LEFT JOIN mouvements m ON m.article_id = a.id AND m.client_id = a.client_id WHERE a.client_id = ? AND a.actif = 1 AND a.seuil IS NOT NULL GROUP BY a.id, a.designation, a.seuil HAVING stock <= a.seuil LIMIT 20', [$c]); ?>
<div class="kpis">
  <div><span><?= e(t('articles')) ?></span><b><?= $n('SELECT COUNT(*) FROM articles WHERE client_id = ? AND actif = 1') ?></b></div>
  <div><span><?= e(t('emplacements')) ?></span><b><?= $n('SELECT COUNT(*) FROM emplacements WHERE client_id = ? AND actif = 1') ?></b></div>
  <div><span><?= e(t('campagnes_ouvertes')) ?></span><b><?= $n("SELECT COUNT(*) FROM campagnes WHERE client_id = ? AND etat = 'ouverte'") ?></b></div>
</div>
<?php if ($alertes): ?><div class="carte"><h2><?= e(t('alertes_seuil')) ?></h2><?php foreach ($alertes as $a): ?><p><a href="./?p=article&amp;id=<?= (int)$a['id'] ?>"><?= e($a['designation']) ?></a> : <span class="bas"><bdi><?= e(qte($a['stock'])) ?></bdi></span></p><?php endforeach; ?></div><?php endif; ?>
<?php $derniers = rows('SELECT m.date, m.type, m.quantite, m.par, a.id, a.designation FROM mouvements m JOIN articles a ON a.id = m.article_id WHERE m.client_id = ? ORDER BY m.id DESC LIMIT 8', [$c]);
if ($derniers): ?><div class="carte"><h2><?= e(t('derniers_mouvements')) ?></h2><?php foreach ($derniers as $m): ?><p><bdi><?= e(substr($m['date'], 0, 16)) ?></bdi> · <?= e(t('type_' . $m['type'])) ?> <bdi><?= e(qte($m['quantite'])) ?></bdi> · <a href="./?p=article&amp;id=<?= (int)$m['id'] ?>"><?= e($m['designation']) ?></a> · <?= e($m['par']) ?></p><?php endforeach; ?></div><?php endif; ?>
<p class="discret"><?= e($u['societe']) ?> · <?= e(t('votre_profil')) ?> : <?= e(t('role_' . $u['role'])) ?></p>
<?php
page(t('accueil'), (string)ob_get_clean());
