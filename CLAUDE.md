Lire d'abord docs/NOUVELLE-APPLICATION.md (règles du propriétaire, briques de `rayanem-dev/lib`, contrat avec la vitrine). Logo : `assets/logo-jard.jpg`.

# Jard / جرد : inventaire et stock (vague 1, application socle de l'écosystème)

Répondre et écrire les commits en français. Interface en français (source), anglais, arabe (RTL). PHP / MySQL multisite comme Mahd et Sijil ; servie sur `https://jard.jawladev.com/` (sous-domaine, base, boîte `jard@` : créés par le propriétaire). Dépôt privé ; la session « JawlaDev » (vitrine) coordonne et active la fiche quand tu annonces « prête pour la vitrine ». Prix et offres : saisis par le propriétaire, jamais inventés ; aucune donnée réelle dans la démo ni les captures.

## Mission
1. Application à part entière : **inventaire et stock pour tout métier** (commerce, atelier, dépôt, cuisine, club, salon…). Articles, catégories, emplacements, entrées / sorties, seuils d'alerte, comptage (inventaire) avec écarts, historique sans effacement (chaque changement ajoute une ligne), codes-barres / QR, import-export.
2. **Format universel d'inventaire** : un schéma JSON versionné et documenté (`docs/FORMAT-INVENTAIRE.md`) — article, emplacement, mouvement, comptage, écart — que les autres applications (Sila, Madar, Nadi, Lamsa, Masar, Boutika, Horeca…) lisent et écrivent par leurs API signées, sans recoder un inventaire. Import / export CSV et Excel dans ce format.
3. **Brique `lib`** : ensuite, proposer une brique `inventaire` (moteur + format) pour `rayanem-dev/lib` ; la session « Librairie » l'intègre, ne modifie pas `lib` toi-même sans accord.
4. **Origine du code** : le moteur d'inventaire vient de `DashBoard-Infra-v2` (usage interne). La copie `reference/` (moteur pur + test) a été retirée de l'arborescence le 25/12, le dépôt ayant été public (elle reste dans l'historique Git) : généralise-la (retire le vocabulaire de l'entreprise d'origine), garde la règle « une position n'est jamais écrasée sans trace ». Aucune donnée réelle d'origine ne doit entrer dans ce dépôt.

## Première tâche (cadrage, sans lourd développement)
Écris `docs/CAHIER-DES-CHARGES.md` (métiers, profils, écrans, modèle de données multisite, réutilisation de `lib`, API d'échange signée pour la console JawlaDev, Android TWA) et `docs/FORMAT-INVENTAIRE.md`. Puis envoie-moi un résumé court avec tes questions au propriétaire. Dès l'accord : socle, démo « Société Démo », contrat vitrine, plan Android.

## Tenue du code
Tests, livraison et version : voir `README.md`. Interface FR (source) / EN / AR, mêmes clés dans `web/app/lang/`.

## Fusion (décision du propriétaire, 25/12)
Chaque livraison est fusionnée directement sur `main`, sans redemander, une fois les tests réussis. La publication (workflow FTPS) reste à lancement manuel.
