# Jard / جرد : inventaire et stock

Application de l'écosystème JawlaDev. Voir `CLAUDE.md`.

## Contenu
- `web/` : ce qui est publié (PHP / MySQL, sans dépendance). `web/app/` est interdit au public par `.htaccess`.
- `docs/` : cahier des charges (état au § 13), format d'échange `jard.inventaire` 1.0 (brouillon à valider).
- `android/`, `.github/workflows/` : application Android et publication FTPS.
- `kit/` : manuel, présentation, flyer, dépliant et e-mails FR / EN / AR (`node tools/kit.js`).

## Installer
Copier `web/app/config.example.php` en `config.php`, puis `POST install.php` avec la clé d'installation. En ligne, le workflow de publication écrit la configuration depuis les secrets GitHub.

## Tester (base MariaDB de test VIDE pour chaque fichier)
```bash
JARD_TEST_DSN=… JARD_TEST_USER=… JARD_TEST_PASS=… node tests/socle.js
```
```bash
JARD_TEST_DSN=… JARD_TEST_USER=… JARD_TEST_PASS=… node tests/lots.js
```
```bash
JARD_TEST_DSN=… JARD_TEST_USER=… JARD_TEST_PASS=… node tests/parcours.js
```
`node tests/sauvegarde-avant.js` (sans base) vérifie quand la publication s'arrête.
Tous tournent aussi sur GitHub à chaque envoi (workflow « Tests »).

## Mise en ligne
`docs/MISE-EN-LIGNE.md`.

## À chaque livraison
1. Incrémenter `web/version.json` et ajouter l'entrée en tête de `web/nouveautes.json`.
2. `php tools/naim-kb.php` (l'aide est dans `web/app/aide_source.php`).
3. Rejouer les trois tests.

Briques de `rayanem-dev/lib` copiées telles quelles : `basdepage` 3.33.1, `boutoninstaller` 1.3.0, `naim`, `themedynamique`, `sauvegardes` (seul `JawlaAdmin.php` est complété).
