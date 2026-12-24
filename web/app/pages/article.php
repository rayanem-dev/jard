<?php
declare(strict_types=1);
$u = exiger(JARD_ROLES); $c = (int)$u['client_id']; $gere = peut_gerer($u); $saisit = $u['role'] !== 'lecteur';
$id = (int)($_GET['id'] ?? 0);
$a = article($c, $id);
if (!$a) introuvable();

if ($post) {
    $action = poste('action', 20);
    try {
        if ($action === 'modifier' && $gere) { article_enregistrer($c, $_POST + ['actif' => ''], $id); journal('article_modifie', json_encode($a, JSON_UNESCAPED_UNICODE), $c, (int)$u['id']); message(t('enregistre')); }
        elseif ($action === 'mouvement' && $saisit) {
            $type = poste('type', 20); $de = (int)poste('de', 12); $vers = (int)poste('vers', 12);
            if ($type === 'ajustement' && !$gere) refuser();
            if ($type !== 'sortie' && $type !== 'transfert' && $de && $type === 'entree') $de = 0;
            if ($type === 'entree') $de = 0;
            if ($type === 'sortie') $vers = 0;
            if ($vers === 0 && $type !== 'sortie' && poste('nouveau') !== '') $vers = emplacement_creer($c, poste('nouveau'));
            [, $negatif] = mouvement($c, ['type' => $type, 'article_id' => $id, 'quantite' => poste('quantite', 20), 'de_id' => $de, 'vers_id' => $vers, 'motif' => poste('motif', 255), 'nature' => poste('nature', 20) ?: null, 'par' => $u['nom']]);
            message(t($negatif ? 'enregistre_negatif' : 'enregistre'), $negatif ? 'erreur' : 'ok');
        } elseif ($action === 'annuler' && $gere) {
            $m = row('SELECT id FROM mouvements WHERE id = ? AND client_id = ? AND article_id = ?', [(int)poste('mvt', 12), $c, $id]);
            if (!$m) throw new Refus('introuvable');
            annuler($c, (int)$m['id'], $u['nom']); message(t('enregistre'));
        } else refuser();
    } catch (Refus $r) { message(t($r->getMessage()), 'erreur'); }
    aller('article', ['id' => $id]);
}

$emps = emplacements($c);
$noms = []; foreach (emplacements($c, true) as $e) $noms[$e['id']] = $e['nom'];
$parEmp = stock_par_emplacement($c, null, $id);
$hist = rows('SELECT m.*, (SELECT COUNT(*) FROM mouvements x WHERE x.annule_id = m.id) AS annule FROM mouvements m WHERE m.client_id = ? AND m.article_id = ? ORDER BY m.id DESC LIMIT 200', [$c, $id]);
$options = function () use ($emps) { $h = '<option value="0">—</option>'; foreach ($emps as $e) $h .= '<option value="' . (int)$e['id'] . '">' . e($e['nom']) . '</option>'; return $h; };
ob_start(); ?>
<div class="kpis"><div><span><?= e(t('stock')) ?></span><b><bdi><?= e(qte(stock($c, $id))) ?></bdi> <small><?= e(t('unite_' . $a['unite'])) ?></small></b></div>
<?php if ($a['seuil'] !== null): ?><div><span><?= e(t('seuil')) ?></span><b><?= e(qte($a['seuil'])) ?></b></div><?php endif; ?></div>
<?php if ($parEmp): ?><div class="carte"><?php foreach ($parEmp as $s): ?><p><?= e($noms[$s['emplacement_id']] ?? '—') ?> : <strong><bdi><?= e(qte($s['quantite'])) ?></bdi></strong></p><?php endforeach; ?></div><?php endif; ?>
<?php if ($saisit): ?>
<form method="post" action="./?p=article&amp;id=<?= $id ?>" class="carte"><?= champ_csrf() ?><h2><?= e(t('nouveau_mouvement')) ?></h2>
  <label><?= e(t('type')) ?><select name="type"><?php foreach ($gere ? ['entree', 'sortie', 'transfert', 'ajustement'] : ['entree', 'sortie', 'transfert'] as $ty): ?><option value="<?= $ty ?>"><?= e(t('type_' . $ty)) ?></option><?php endforeach; ?></select></label>
  <label><?= e(t('quantite')) ?><input name="quantite" required inputmode="decimal" value="<?= $a['suivi'] === 'unitaire' ? '1' : '' ?>"></label>
  <label><?= e(t('depuis')) ?><select name="de"><?= $options() ?></select></label>
  <label><?= e(t('vers')) ?><select name="vers"><?= $options() ?></select></label>
  <label><?= e(t('ou_nouvel_emplacement')) ?><input name="nouveau" maxlength="150"></label>
  <label><?= e(t('nature')) ?><select name="nature"><option value="">—</option><?php foreach (JARD_NATURES as $n): ?><option value="<?= $n ?>"><?= e(t('nature_' . $n)) ?></option><?php endforeach; ?></select></label>
  <label><?= e(t('motif')) ?><input name="motif" maxlength="255"></label>
  <button name="action" value="mouvement"><?= e(t('enregistrer')) ?></button></form>
<?php endif; ?>
<h2><?= e(t('historique')) ?></h2>
<?php if (!$hist): ?><p><?= e(t('aucun_mouvement')) ?></p><?php endif; ?>
<?php foreach ($hist as $m): ?>
<div class="histo<?= $m['annule'] ? ' annule' : '' ?>"><p><bdi><?= e(substr($m['date'], 0, 16)) ?></bdi> · <strong><?= e(t('type_' . $m['type'])) ?></strong> · <bdi><?= e(qte($m['quantite'])) ?></bdi>
  · <?= e($m['de_id'] ? $noms[$m['de_id']] ?? '—' : '') ?><?= $m['de_id'] && $m['vers_id'] ? ' → ' : '' ?><?= e($m['vers_id'] ? $noms[$m['vers_id']] ?? '—' : '') ?></p>
  <p class="discret"><?= e(implode(' · ', array_filter([$m['nature'] ? t('nature_' . $m['nature']) : '', $m['motif'], $m['par']]))) ?></p>
  <?php if ($gere && !$m['annule'] && $m['type'] !== 'annulation'): ?><form method="post" action="./?p=article&amp;id=<?= $id ?>"><?= champ_csrf() ?><input type="hidden" name="mvt" value="<?= (int)$m['id'] ?>"><button class="lien" name="action" value="annuler"><?= e(t('annuler_mouvement')) ?></button></form><?php endif; ?>
</div>
<?php endforeach; ?>
<?php if ($gere): ?><details class="carte"><summary><?= e(t('modifier')) ?></summary>
<form method="post" action="./?p=article&amp;id=<?= $id ?>" class="champs"><?= champ_csrf() ?><?= champs_article($a) ?>
<label class="coche"><input type="checkbox" name="actif" value="1"<?= $a['actif'] ? ' checked' : '' ?>> <?= e(t('actif')) ?></label><button name="action" value="modifier"><?= e(t('enregistrer')) ?></button></form></details>
<?php endif; ?>
<p><a href="./?p=etiquettes&amp;id=<?= $id ?>"><?= e(t('imprimer_etiquette')) ?></a></p>
<?php
page($a['designation'], (string)ob_get_clean());
