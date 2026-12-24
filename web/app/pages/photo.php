<?php
declare(strict_types=1);
$u = exiger(JARD_ROLES);
$f = photo_chemin((int)$u['client_id'], is_string($_GET['f'] ?? null) ? $_GET['f'] : '');   // dossier du client connecté seulement
if (!$f || !is_file($f)) introuvable();
header('Content-Type: image/jpeg');
header('Cache-Control: private, max-age=86400');
readfile($f);
