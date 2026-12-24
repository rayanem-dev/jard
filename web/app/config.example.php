<?php
// Copier en config.php (jamais dans le dépôt) ; en production, écrit par le déploiement à partir des secrets.
return [
    'db_dsn' => 'mysql:host=localhost;dbname=jard;charset=utf8mb4',
    'db_user' => '',
    'db_pass' => '',
    'install_key' => '',   // 32 caractères aléatoires au moins
];
