<?php
declare(strict_types=1);
require __DIR__ . '/../sauvegarde_hote.php';
$u = exiger(['proprietaire']); $c = (int)$u['client_id']; $demo = est_demo($u);
$code = (string)$u['code'];

if ($post) {
    if ($demo) { message(t('interdit_demo'), 'erreur'); aller('reglages'); }
    $action = poste('action', 20);
    try {
        if ($action === 'stock') {
            q('UPDATE clients SET stock_negatif = ? WHERE id = ?', [poste('stock_negatif', 10) === 'refuser' ? 'refuser' : 'signaler', $c]);
            message(t('enregistre'));
        } elseif ($action === 'cle') {
            $app = strtolower(poste('app', 40));
            if (!preg_match('/^[a-z0-9-]{2,40}$/', $app)) throw new Refus('champs_invalides');
            $kid = 'jk_' . bin2hex(random_bytes(8)); $secret = bin2hex(random_bytes(32));
            q('INSERT INTO cles_api (client_id, cle_id, secret_chiffre, app) VALUES (?,?,?,?)', [$c, $kid, chiffrer($secret), $app]);
            journal('cle_creee', $app, $c, (int)$u['id']);
            $_SESSION['cle_neuve'] = [$kid, $secret];   // affiché une seule fois
        } elseif ($action === 'revoquer') {
            q('UPDATE cles_api SET actif = 0 WHERE id = ? AND client_id = ?', [(int)poste('id', 12), $c]);
            message(t('enregistre'));
        } elseif ($action === 'sauvegarder') {
            Sauvegardes::creer($code, 'manuelle', $u['nom']);
            message(t('enregistre'));
        } elseif ($action === 'restaurer') {
            Sauvegardes::restaurer(poste('id', 40), $code, poste('confirme'), $u['nom']);
            journal('restauration', poste('id', 40), $c, (int)$u['id']);
            message(t('restauration_faite'));
        } elseif ($action === 'telecharger') {
            $f = Sauvegardes::fichier(poste('id', 40), $code);   // refuse un identifiant d'un autre espace
            header('Content-Type: application/octet-stream'); header('Content-Disposition: attachment; filename="' . $f['nom'] . '"');
            echo base64_decode($f['base64']); exit;
        }
    } catch (Refus $r) { message(t($r->getMessage()), 'erreur'); }
    catch (SauvegardesErreur $r) { message(langue() === 'fr' ? $r->getMessage() : t('sauvegarde_refusee'), 'erreur'); }
    aller('reglages');
}
$cl = row('SELECT * FROM clients WHERE id = ?', [$c]);
$neuve = $_SESSION['cle_neuve'] ?? null; unset($_SESSION['cle_neuve']);
ob_start(); ?>
<form method="post" action="./?p=reglages" class="carte"><?= champ_csrf() ?><h2><?= e(t('stock_negatif')) ?></h2>
  <label><?= e(t('stock_negatif')) ?><select name="stock_negatif"><option value="signaler"><?= e(t('signaler')) ?></option><option value="refuser"<?= $cl['stock_negatif'] === 'refuser' ? ' selected' : '' ?>><?= e(t('refuser')) ?></option></select></label>
  <button name="action" value="stock"><?= e(t('enregistrer')) ?></button></form>
<div class="carte"><h2><?= e(t('cles_echange')) ?></h2>
  <?php if ($neuve): ?><p class="message erreur"><?= e(t('cle_une_fois')) ?></p><p><bdi>X-JD-Key : <?= e($neuve[0]) ?></bdi></p><p style="overflow-wrap:anywhere"><bdi><?= e($neuve[1]) ?></bdi></p><?php endif; ?>
  <?php foreach (rows('SELECT * FROM cles_api WHERE client_id = ? AND actif = 1', [$c]) as $k): ?>
    <form method="post" action="./?p=reglages"><?= champ_csrf() ?><input type="hidden" name="id" value="<?= (int)$k['id'] ?>"><bdi><?= e($k['app']) ?> · <?= e($k['cle_id']) ?></bdi> <button class="lien" name="action" value="revoquer"><?= e(t('revoquer')) ?></button></form>
  <?php endforeach; ?>
  <form method="post" action="./?p=reglages" class="ligne"><?= champ_csrf() ?><input name="app" required pattern="[a-z0-9\-]{2,40}" placeholder="<?= e(t('nom_application')) ?>" aria-label="<?= e(t('nom_application')) ?>" dir="ltr"><button name="action" value="cle"><?= e(t('creer')) ?></button></form></div>
<div class="carte"><h2><?= e(t('sauvegardes')) ?></h2>
  <form method="post" action="./?p=reglages"><?= champ_csrf() ?><button name="action" value="sauvegarder"><?= e(t('sauvegarder_maintenant')) ?></button></form>
  <?php foreach ($demo ? [] : array_slice(Sauvegardes::lister($code), 0, 30) as $s): ?>
    <div class="histo"><p><bdi><?= e(substr($s['date'], 0, 16)) ?></bdi> · <?= e(t('sauv_' . $s['type'])) ?></p>
      <form method="post" action="./?p=reglages"><?= champ_csrf() ?><input type="hidden" name="id" value="<?= e($s['id']) ?>"><button class="lien" name="action" value="telecharger"><?= e(t('telecharger')) ?></button></form>
      <details><summary><?= e(t('restaurer')) ?></summary><form method="post" action="./?p=reglages" class="ligne"><?= champ_csrf() ?><input type="hidden" name="id" value="<?= e($s['id']) ?>"><input name="confirme" required placeholder="<?= e(t('retaper', ['nom' => $code])) ?>" aria-label="<?= e(t('retaper', ['nom' => $code])) ?>"><button name="action" value="restaurer"><?= e(t('restaurer')) ?></button></form></details></div>
  <?php endforeach; ?></div>
<?php
page(t('reglages'), (string)ob_get_clean());
