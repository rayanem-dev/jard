<?php
declare(strict_types=1);
$u = exiger(['proprietaire']);
$client = (int)$u['client_id'];

if ($post) {
    if (est_demo($u)) { message(t('interdit_demo'), 'erreur'); aller('utilisateurs'); }
    if (poste('action') === 'creer') {
        $err = creer_utilisateur($client, poste('nom', 120), poste('email'), poste('role', 20), (string)($_POST['mdp'] ?? ''));
        $err === '' ? message(t('enregistre')) : message(t($err, ['n' => JARD_MDP_MIN]), 'erreur');
        if ($err === '') journal('utilisateur_cree', mb_strtolower(poste('email')), $client, (int)$u['id']);
    } else {
        // toujours filtré par client_id : un identifiant d'un autre client ne trouve rien ; jamais son propre compte
        $cible = (int)poste('id', 12);
        db()->beginTransaction();
        $x = row('SELECT id, actif, email FROM utilisateurs WHERE id = ? AND client_id = ? AND id <> ? FOR UPDATE', [$cible, $client, $u['id']]);
        if (!$x) message(t('introuvable'), 'erreur');
        elseif (!$x['actif'] && !place_libre($client)) message(t('limite_atteinte'), 'erreur');
        else {
            q('UPDATE utilisateurs SET actif = ? WHERE id = ? AND client_id = ?', [$x['actif'] ? 0 : 1, $x['id'], $client]);
            journal($x['actif'] ? 'utilisateur_desactive' : 'utilisateur_reactive', $x['email'], $client, (int)$u['id']);
            message(t('enregistre'));
        }
        db()->commit();
    }
    aller('utilisateurs');
}

$liste = rows('SELECT id, nom, email, role, actif FROM utilisateurs WHERE client_id = ? ORDER BY actif DESC, nom', [$client]);
ob_start(); ?>
<div class="tableau"><table>
  <tr><th><?= e(t('nom')) ?></th><th><?= e(t('email')) ?></th><th><?= e(t('profil')) ?></th><th><?= e(t('etat')) ?></th><th></th></tr>
  <?php foreach ($liste as $x): ?>
  <tr>
    <td><?= e($x['nom']) ?></td><td><bdi><?= e($x['email']) ?></bdi></td><td><?= e(t('role_' . $x['role'])) ?></td>
    <td><?= e(t($x['actif'] ? 'actif' : 'desactive')) ?></td>
    <td><?php if ((int)$x['id'] !== (int)$u['id']): ?>
      <form method="post" action="./?p=utilisateurs"><?= champ_csrf() ?><input type="hidden" name="id" value="<?= (int)$x['id'] ?>"><button class="lien" name="action" value="basculer"><?= e(t($x['actif'] ? 'desactiver' : 'reactiver')) ?></button></form>
    <?php endif; ?></td>
  </tr>
  <?php endforeach; ?>
</table></div>
<h2><?= e(t('ajouter_utilisateur')) ?></h2>
<form method="post" action="./?p=utilisateurs" class="carte">
  <?= champ_csrf() ?>
  <label><?= e(t('nom')) ?><input name="nom" required maxlength="120"></label>
  <label><?= e(t('email')) ?><input name="email" type="email" required maxlength="150" autocomplete="off" dir="ltr"></label>
  <label><?= e(t('profil')) ?><select name="role"><?php foreach (array_reverse(JARD_ROLES) as $r): ?><option value="<?= $r ?>"><?= e(t('role_' . $r)) ?></option><?php endforeach; ?></select></label>
  <label><?= e(t('mdp_initial')) ?><input name="mdp" type="password" required minlength="<?= JARD_MDP_MIN ?>" autocomplete="new-password" dir="ltr"></label>
  <button name="action" value="creer"><?= e(t('ajouter')) ?></button>
</form>
<?php
page(t('utilisateurs'), (string)ob_get_clean());
