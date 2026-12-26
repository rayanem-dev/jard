# Mise en ligne de Jard (gestes du propriétaire)

Aucune valeur secrète n'est écrite dans le dépôt ni dans une conversation.

## 1. Hébergement (jawladev.com)
1. Sous-domaine `jard.jawladev.com`, certificat HTTPS actif, PHP 8.1 ou plus (extensions `pdo_mysql`, `mbstring`, `openssl`, `zip`, `simplexml`).
2. Base MySQL / MariaDB vide et son utilisateur.
3. Compte FTP du sous-domaine.
4. Boîte e-mail `jard@jawladev.com`.

## 2. GitHub → dépôt `jard` → Settings → Secrets and variables → Actions
Secrets :

| Nom | Valeur |
|---|---|
| `FTP_USERNAME`, `FTP_PASSWORD` | compte FTP |
| `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS` | base |
| `INSTALL_KEY` | chaîne aléatoire, 32 caractères au moins (`openssl rand -hex 32`) |
| `APP_KEY` | autre chaîne aléatoire ; **ne plus la changer** (elle chiffre les clés d'échange) |
| `BACKUP_KEY` | autre chaîne aléatoire ; **la conserver aussi hors de GitHub** (sans elle, les sauvegardes sont illisibles) |
| `JAWLA_ADMIN_KEY` | clé de la console JawlaDev pour « jard », 32 caractères au moins ; la même dans la console |

Variable : `FTP_DIR` = dossier web du sous-domaine sur le serveur (ex. `jard.jawladev.com/`), obligatoire.

## 3. Publier
1. Actions → « Publier sur jard.jawladev.com (FTPS) » → Run workflow (branche `main`). Le workflow sauvegarde (arrêt seulement si l'application est installée et que la sauvegarde échoue ; sinon simple avertissement), envoie `web/`, met le schéma à jour et vérifie que `index.php` répond 200 et que les fichiers privés répondent 403.
2. Créer le compte éditeur, une seule fois, depuis le navigateur : ajouter les secrets `EDITEUR_EMAIL` et `EDITEUR_MDP` (10 à 72 caractères), puis Actions → « Créer le compte éditeur » → Run workflow. Une fois connecté, ces deux secrets peuvent être supprimés.

   Ou en ligne de commande (remplacer les trois valeurs) :

```bash
curl --data-urlencode "key=VOTRE_INSTALL_KEY" --data-urlencode "email=VOTRE_ADRESSE" --data-urlencode "mdp=VOTRE_MOT_DE_PASSE" https://jard.jawladev.com/install.php
```

Se connecter ensuite avec le code `ADMIN`.

## 4. Vérifier
- `https://jard.jawladev.com/` affiche la connexion ; `version.json`, `naim-kb.json`, `icon-512.png` répondent.
- Démonstration (pour la vitrine) : code `DEMO`, identifiant `demo`, mot de passe `demo`.
- Puis annoncer « prête pour la vitrine » à la session JawlaDev.

## 5. Android (plus tard)
Voir `android/README.md` : clé de signature, secrets `ANDROID_KEYSTORE_B64`, `ANDROID_KEYSTORE_PASSWORD`, `ANDROID_KEY_ALIAS`, `ANDROID_KEY_PASSWORD`, puis `assetlinks.json`, et un essai sur un vrai téléphone avant le Play Store.

## À valider par ailleurs
Cahier des charges, format `jard.inventaire` 1.0, prix et offres.
