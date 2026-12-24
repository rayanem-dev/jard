<?php
// Copier en config.php (jamais dans le dépôt) ; en production, écrit par le déploiement à partir des secrets.
return [
    'db_dsn' => 'mysql:host=localhost;dbname=jard;charset=utf8mb4',
    'db_user' => '',
    'db_pass' => '',
    'install_key' => '',   // 32 caractères aléatoires au moins
    'app_url' => 'https://jard.jawladev.com',
    'data_dir' => '',        // dossier hors du web de préférence (photos, sauvegardes) ; vide : app/data
    'app_key' => '',         // 32 caractères aléatoires : chiffre les clés d'échange
    'jawla_admin_key' => '', // clé de la console JawlaDev (32 caractères au moins)
    'backup_key' => '',      // clé de chiffrement des sauvegardes
    'mail_from' => '',       // ex. jard@jawladev.com
];
