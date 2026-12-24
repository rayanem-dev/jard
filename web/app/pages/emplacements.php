<?php
declare(strict_types=1);
$u = exiger(JARD_ROLES); $c = (int)$u['client_id']; $gere = peut_gerer($u);
if ($post) {
    if (!$gere) refuser();
    $action = poste('action', 20);
    try {
        if ($action === 'ajouter') emplacement_creer($c, poste('nom'));
        elseif ($action === 'renommer') emplacement_renommer($c, (int)poste('id', 12), poste('nom'));
        elseif ($action === 'fusionner') {
            $ids = array_map('intval', is_array($_POST['ids'] ?? null) ? $_POST['ids'] : []);
            if (count($ids) < 2) throw new Refus('choisir_deux');
            fusionner($c, $ids, (int)poste('cible', 12) ?: $ids[0], $u['nom']);
        }
        journal('emplacement_' . $action, propre(poste('nom') ?: implode(',', array_map('intval', is_array($_POST['ids'] ?? null) ? $_POST['ids'] : []))), $c, (int)$u['id']);
        message(t('enregistre'));
    } catch (Refus $r) { message(t($r->getMessage()), 'erreur'); }
    aller('emplacements');
}
$emps = emplacements($c);
$n = []; foreach (stock_par_emplacement($c) as $s) $n[$s['emplacement_id']] = ($n[$s['emplacement_id']] ?? 0) + 1;
ob_start();
foreach ($gere ? suggestions_emplacements($c) : [] as $g): ?>
<form method="post" action="./?p=emplacements" class="carte suggestion"><?= champ_csrf() ?><p><strong><?= e(t('se_ressemblent')) ?></strong></p>
  <?php foreach ($g as $e): ?><input type="hidden" name="ids[]" value="<?= (int)$e['id'] ?>"><?php endforeach; ?>
  <label><?= e(t('garder_nom')) ?><select name="cible"><?php foreach ($g as $e): ?><option value="<?= (int)$e['id'] ?>"><?= e($e['nom']) ?> (<?= $n[$e['id']] ?? 0 ?>)</option><?php endforeach; ?></select></label>
  <button name="action" value="fusionner"><?= e(t('fusionner')) ?></button></form>
<?php endforeach; ?>
<?php if (!$emps): ?><p><?= e(t('aucun_emplacement')) ?></p><?php endif; ?>
<?php foreach ($emps as $e): ?>
<div class="carte"><p><?php if ($gere): ?><input type="checkbox" form="fus" name="ids[]" value="<?= (int)$e['id'] ?>" aria-label="<?= e($e['nom']) ?>"> <?php endif; ?><strong><?= e($e['nom']) ?></strong> · <?= e(t('n_articles', ['n' => $n[$e['id']] ?? 0])) ?></p>
  <?php if (alias_de($e)): ?><p class="discret"><?= e(t('autres_ecritures')) ?> : <?= e(implode(' | ', alias_de($e))) ?></p><?php endif; ?>
  <?php if ($gere): ?><details><summary><?= e(t('renommer')) ?></summary><form method="post" action="./?p=emplacements" class="ligne"><?= champ_csrf() ?><input type="hidden" name="id" value="<?= (int)$e['id'] ?>"><input name="nom" value="<?= e($e['nom']) ?>" required maxlength="150" aria-label="<?= e(t('nom')) ?>"><button name="action" value="renommer"><?= e(t('enregistrer')) ?></button></form></details><?php endif; ?>
</div>
<?php endforeach; ?>
<?php if ($gere): ?>
<form method="post" action="./?p=emplacements" id="fus" class="ligne"><?= champ_csrf() ?><button name="action" value="fusionner"><?= e(t('fusionner_selection')) ?></button></form>
<form method="post" action="./?p=emplacements" class="ligne"><?= champ_csrf() ?><input name="nom" required maxlength="150" placeholder="<?= e(t('nouvel_emplacement')) ?>" aria-label="<?= e(t('nouvel_emplacement')) ?>"><button name="action" value="ajouter"><?= e(t('ajouter')) ?></button></form>
<?php endif;
page(t('emplacements'), (string)ob_get_clean());
