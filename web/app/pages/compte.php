<?php
declare(strict_types=1);
$u = exiger([...JARD_ROLES, 'editeur']);
if ($post) {
    if (est_demo($u)) { message(t('interdit_demo'), 'erreur'); aller('compte'); }
    $h = q('SELECT mot_de_passe FROM utilisateurs WHERE id = ?', [$u['id']])->fetchColumn();
    $nouveau = (string)($_POST['nouveau'] ?? '');
    if (!password_verify((string)($_POST['actuel'] ?? ''), (string)$h)) message(t('mdp_actuel_faux'), 'erreur');
    elseif (!mdp_valide($nouveau)) message(t('mdp_court', ['n' => JARD_MDP_MIN]), 'erreur');
    else {
        q('UPDATE utilisateurs SET mot_de_passe = ? WHERE id = ?', [password_hash($nouveau, PASSWORD_DEFAULT), $u['id']]);
        session_regenerate_id(true);
        journal('mot_de_passe', '', $u['client_id'] === null ? null : (int)$u['client_id'], (int)$u['id']);
        message(t('enregistre'));
    }
    aller('compte');
}
ob_start(); ?>
<form method="post" action="./?p=compte" class="carte">
  <?= champ_csrf() ?>
  <p><?= e($u['nom']) ?> · <bdi><?= e($u['email']) ?></bdi></p>
  <label><?= e(t('mdp_actuel')) ?><input name="actuel" type="password" required autocomplete="current-password" dir="ltr"></label>
  <label><?= e(t('mdp_nouveau')) ?><input name="nouveau" type="password" required minlength="<?= JARD_MDP_MIN ?>" autocomplete="new-password" dir="ltr"></label>
  <button><?= e(t('enregistrer')) ?></button>
</form>
<?php
page(t('mon_compte'), (string)ob_get_clean());
