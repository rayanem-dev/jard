<?php
// Installation / mise à jour du schéma. POST uniquement, avec la clé d'installation. Usage (depuis le déploiement) :
// curl -X POST https://…/install.php --data-urlencode key=… [--data-urlencode email=… --data-urlencode mdp=…]
declare(strict_types=1);
require __DIR__ . '/app/boot.php';
header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');

$cle = (string)(config()['install_key'] ?? '');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || strlen($cle) < 32 || !hash_equals($cle, (string)($_POST['key'] ?? ''))) { http_response_code(404); exit("Introuvable\n"); }

foreach (array_filter(array_map('trim', explode(';', preg_replace('/^--.*$/m', '', (string)file_get_contents(__DIR__ . '/app/schema.sql'))))) as $sql) db()->exec($sql);
echo "Schéma à jour\n";

if (!row('SELECT id FROM utilisateurs WHERE client_id IS NULL')) {
    $email = mb_strtolower(poste('email'));
    $mdp = (string)($_POST['mdp'] ?? '');
    if (!email_valide($email) || !mdp_valide($mdp)) { echo "Compte éditeur non créé : fournir email et mdp (10 caractères au moins)\n"; exit; }
    q("INSERT INTO utilisateurs (client_id, email, nom, role, mot_de_passe) VALUES (NULL,?,?,'editeur',?)", [$email, 'JawlaDev', password_hash($mdp, PASSWORD_DEFAULT)]);
    echo "Compte éditeur créé\n";
}
