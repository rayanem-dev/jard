# Jard / جرد : inventaire et stock

Application de l'écosystème JawlaDev. Voir `CLAUDE.md`.

## Lot 1 (socle)
- `web/` : ce qui est publié (PHP ; `web/app/` est interdit au public par `.htaccess`). Configuration : copier `web/app/config.example.php` en `config.php`, puis `POST install.php` avec la clé d'installation.
- Briques de `rayanem-dev/lib` copiées telles quelles : `basdepage` 3.33.1, `boutoninstaller` 1.3.0, `.htaccess` modèle.
- Tests (base de test vide) : `JARD_TEST_DSN=… JARD_TEST_USER=… JARD_TEST_PASS=… node tests/socle.js`.
- Pas encore : publication (aucun workflow tant que le propriétaire n'a pas donné son accord), Naïm, thème de saison, routes console et sauvegardes.
