<?php
declare(strict_types=1);
$u = exiger(['editeur']);   // aucune donnée métier ici : clients, état et limites seulement

if ($post) {
    $action = poste('action', 20);
    if ($action === 'creer') {
        $code = strtoupper(poste('code', 20));
        $nom = poste('societe');
        $email = mb_strtolower(poste('email'));
        $mdp = (string)($_POST['mdp'] ?? '');
        if (!preg_match('/^[A-Z0-9]{3,20}$/', $code) || $code === 'ADMIN' || $code === 'DEMO' || $nom === '' || poste('nom', 120) === '' || !email_valide($email)) message(t('champs_invalides'), 'erreur');
        elseif (!mdp_valide($mdp)) message(t('mdp_court', ['n' => JARD_MDP_MIN]), 'erreur');
        else {
            try {
                db()->beginTransaction();
                q('INSERT INTO clients (code, nom) VALUES (?,?)', [$code, $nom]);
                $id = (int)db()->lastInsertId();
                q('INSERT INTO utilisateurs (client_id, email, nom, role, mot_de_passe) VALUES (?,?,?,?,?)', [$id, $email, poste('nom', 120), 'proprietaire', password_hash($mdp, PASSWORD_DEFAULT)]);
                journal('client_cree', $code, $id, (int)$u['id']);
                db()->commit();
                message(t('enregistre'));
            } catch (PDOException $ex) {
                db()->rollBack();
                if ($ex->getCode() !== '23000') throw $ex;
                message(t('code_pris'), 'erreur');
            }
        }
    } else {
        $c = row('SELECT id, code FROM clients WHERE id = ?', [(int)poste('id', 12)]);
        $statut = poste('statut', 10);
        $fin = poste('fin', 10);
        $limite = poste('limite', 6);
        $d = $fin === '' ? null : DateTimeImmutable::createFromFormat('!Y-m-d', $fin);
        if (!$c || !in_array($statut, ['essai', 'actif', 'suspendu'], true) || ($fin !== '' && (!$d || $d->format('Y-m-d') !== $fin)) || ($limite !== '' && !preg_match('/^[1-9]\d{0,4}$/', $limite))) {
            message(t('champs_invalides'), 'erreur');
        } else {
            q('UPDATE clients SET statut = ?, fin = ?, limite_utilisateurs = ? WHERE id = ?', [$statut, $fin ?: null, $limite === '' ? null : (int)$limite, $c['id']]);
            journal('client_modifie', "$statut fin=$fin limite=$limite", (int)$c['id'], (int)$u['id']);
            message(t('enregistre'));
        }
    }
    aller('console');
}

$clients = rows("SELECT c.*, (SELECT COUNT(*) FROM utilisateurs u WHERE u.client_id = c.id AND u.actif = 1) AS comptes FROM clients c WHERE c.code <> 'DEMO' ORDER BY c.code");
ob_start(); ?>
<?php if (!$clients): ?><p><?= e(t('aucun_client')) ?></p><?php endif; ?>
<?php foreach ($clients as $c): ?>
<form method="post" action="./?p=console" class="carte">
  <?= champ_csrf() ?><input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
  <p><strong><bdi><?= e($c['code']) ?></bdi></strong> · <?= e($c['nom']) ?> · <?= e(t('comptes_actifs', ['n' => $c['comptes']])) ?></p>
  <label><?= e(t('etat')) ?><select name="statut"><?php foreach (['essai', 'actif', 'suspendu'] as $s): ?><option value="<?= $s ?>"<?= $c['statut'] === $s ? ' selected' : '' ?>><?= e(t('statut_' . $s)) ?></option><?php endforeach; ?></select></label>
  <label><?= e(t('fin_licence')) ?><input type="date" name="fin" value="<?= e($c['fin']) ?>"></label>
  <label><?= e(t('limite_utilisateurs')) ?><input type="number" name="limite" min="1" max="99999" value="<?= e((string)$c['limite_utilisateurs']) ?>" placeholder="<?= e(t('sans_limite')) ?>"></label>
  <button name="action" value="modifier"><?= e(t('enregistrer')) ?></button>
</form>
<?php endforeach; ?>
<h2><?= e(t('nouveau_client')) ?></h2>
<form method="post" action="./?p=console" class="carte">
  <?= champ_csrf() ?>
  <label><?= e(t('code_societe')) ?><input name="code" required pattern="[A-Za-z0-9]{3,20}" maxlength="20"></label>
  <label><?= e(t('societe')) ?><input name="societe" required maxlength="150"></label>
  <label><?= e(t('nom_proprietaire')) ?><input name="nom" required maxlength="120"></label>
  <label><?= e(t('email')) ?><input name="email" type="email" required maxlength="150" autocomplete="off" dir="ltr"></label>
  <label><?= e(t('mdp_initial')) ?><input name="mdp" type="password" required minlength="<?= JARD_MDP_MIN ?>" autocomplete="new-password" dir="ltr"></label>
  <button name="action" value="creer"><?= e(t('creer')) ?></button>
</form>
<?php
page(t('clients'), (string)ob_get_clean());
