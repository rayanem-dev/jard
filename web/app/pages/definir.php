<?php
declare(strict_types=1);
$t = is_string($_GET['t'] ?? null) ? $_GET['t'] : '';
$j = preg_match('/^[a-f0-9]{64}$/', $t) ? row('SELECT * FROM jetons WHERE h = ? AND expire > ?', [hash('sha256', $t), time()]) : null;
if (!$j) introuvable();
if ($post) {
    $m = (string)($_POST['nouveau'] ?? '');
    if (!mdp_valide($m)) { message(t('mdp_court', ['n' => JARD_MDP_MIN]), 'erreur'); header('Location: ./?p=definir&t=' . $t); exit; }
    q('UPDATE utilisateurs SET mot_de_passe = ? WHERE id = ?', [password_hash($m, PASSWORD_DEFAULT), $j['utilisateur_id']]);
    q('DELETE FROM jetons WHERE utilisateur_id = ?', [$j['utilisateur_id']]);
    message(t('enregistre')); aller('connexion');
}
$x = row('SELECT u.email, c.code FROM utilisateurs u LEFT JOIN clients c ON c.id = u.client_id WHERE u.id = ?', [$j['utilisateur_id']]);
ob_start(); ?>
<form method="post" action="./?p=definir&amp;t=<?= e($t) ?>" class="carte"><?= champ_csrf() ?>
  <p><?= e(t('code_societe')) ?> : <strong><bdi><?= e($x['code'] ?? 'ADMIN') ?></bdi></strong> · <bdi><?= e($x['email']) ?></bdi></p>
  <label><?= e(t('mdp_nouveau')) ?><input name="nouveau" type="password" required minlength="<?= JARD_MDP_MIN ?>" autocomplete="new-password" dir="ltr"></label>
  <button><?= e(t('enregistrer')) ?></button></form>
<?php
page(t('choisir_mdp'), (string)ob_get_clean());
