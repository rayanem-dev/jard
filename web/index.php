<?php
declare(strict_types=1);
require __DIR__ . '/app/boot.php';
demarrer();

$p = is_string($_GET['p'] ?? null) ? $_GET['p'] : '';
$post = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
if ($post && $p !== 'saisie') verifier_csrf();   // saisie (JSON) vérifie son propre jeton

if ($p === '') { $u = moi(); aller(!$u ? 'connexion' : ($u['role'] === 'editeur' ? 'console' : 'accueil')); }
if ($p === 'deconnexion' && $post) { $_SESSION = []; session_regenerate_id(true); aller('connexion'); }

if (!in_array($p, ['connexion', 'accueil', 'utilisateurs', 'compte', 'console', 'articles', 'article', 'emplacements', 'echanges', 'campagnes', 'campagne', 'saisie', 'photo', 'etiquettes', 'reglages', 'definir', 'aide'], true)) {
    http_response_code(404);
    page(t('introuvable'), '<p><a href="./">' . e(t('accueil')) . '</a></p>');
    exit;
}
require __DIR__ . "/app/pages/$p.php";
