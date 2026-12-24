# Cahier des charges : Jard / جرد (inventaire et stock)

Statut : **proposition de cadrage**, à valider. Règles générales : `docs/NOUVELLE-APPLICATION.md`. Format d'échange : `docs/FORMAT-INVENTAIRE.md`.

## 1. Objet
Inventaire et stock pour tout métier, à la fois application autonome et socle d'inventaire de l'écosystème JawlaDev. Adresse : `https://jard.jawladev.com/`. Interface FR (source), EN, AR (RTL).

## 2. Métiers visés
| Métier | Besoin principal | Suivi |
|---|---|---|
| Commerce | entrées / sorties, seuils, codes-barres | quantité |
| Atelier | pièces et outillage | quantité + unitaire |
| Dépôt | plusieurs emplacements, transferts | quantité |
| Cuisine | unités au poids / volume, seuils | quantité |
| Club, association | matériel prêté ou affecté | unitaire |
| Salon | produits consommés et vendus | quantité |

Un seul logiciel : le métier choisi à l'ouverture ne règle que les catégories et unités proposées.

## 3. Profils
| Profil | Droits |
|---|---|
| Propriétaire | tout : réglages, utilisateurs, clés d'échange |
| Gestionnaire | articles, emplacements, mouvements, validation des comptages, import / export |
| Magasinier | entrées, sorties, transferts, saisie de comptage |
| Lecteur | consultation et export |
| Éditeur (console distincte) | clients, licences ; aucune donnée métier |

## 4. Écrans
1. Connexion (avec le lien « Pas encore client ? Essayer gratuitement » ; aucun accès démo public).
2. Tableau de bord : alertes de seuil, comptages ouverts, derniers mouvements.
3. Articles : liste, recherche, fiche avec stock par emplacement et historique.
4. Catégories et unités.
5. Emplacements : arbre, fusion de doublons (suggestions reprises du moteur de référence).
6. Mouvements : entrée, sortie, transfert, annulation ; saisie par scan.
7. Comptage : ouvrir, compter (téléphone, scan), écarts, valider.
8. Import / export CSV et Excel, avec aperçu avant application.
9. Étiquettes QR / codes-barres à imprimer.
10. Utilisateurs, réglages, clés d'échange, aide (Naïm).

## 5. Modèle de données multisite (MySQL)
Proposition : **base commune avec une colonne `client_id`** sur chaque table métier, comme Mahd (`docs/reference/mahd/`). Le filtre par client passe par une seule couche d'accès, testée pour l'isolation entre clients.

- Commun : `clients`, `licences`, `editeurs`, `journal_admin`.
- Métier (avec `client_id`) : `utilisateurs`, `categories`, `articles`, `codes_barres`, `emplacements`, `mouvements`, `stocks`, `comptages`, `comptage_lignes`, `cles_api`, `journal`.

Règles :
- `mouvements` : ajout seul (aucun `UPDATE` ni `DELETE` dans le code) ; correction par annulation.
- `stocks` : cache recalculable à tout moment à partir de `mouvements`.
- Écriture d'un mouvement et mise à jour du cache dans une même transaction.
- Articles et emplacements : désactivés, jamais supprimés ; leurs modifications vont au `journal`.
- Quantités en `DECIMAL(18,3)`.

## 6. Reprise du moteur de référence
`reference/inventaire-moteur.js` suit des objets unitaires et leur position. À garder : historique sans écrasement, annulation tracée, fusion d'emplacements avec alias, analyse d'un import avant application. À ajouter : quantités, unités, comptages avec écarts. À retirer : structure, imputation, code SH, indice, format « amortissable ».

Le moteur final sera écrit en PHP (serveur, fait foi) avec un module JavaScript pur pour l'aperçu, les deux vérifiés par les mêmes cas de test.

Note : les 21 tests de référence passent, à condition de corriger le chemin d'import (`reference/inventaire.test.js` pointe vers `../../../js/`, absent ici).

## 7. Réutilisation de `rayanem-dev/lib`
`basdepage`, `boutoninstaller`, `naim` (avec `naim-kb.json`), `themedynamique`, modèle `hebergement/`, sauvegardes multisites. Copiées telles quelles. Aucun chevauchement de boutons flottants (contrôle par mesure à 390 px et sur ordinateur).

Brique `inventaire` à proposer ensuite à la session « Librairie » : module JavaScript, classes PHP, schéma SQL, cas de test, format.

## 8. API
- **Échange entre applications** : voir `FORMAT-INVENTAIRE.md`, § 7.
- **Console JawlaDev** (contrat : `docs/reference/API-ADMIN-APPS.md`) : `GET /jawla-admin/v1/ping` et `/clients` ; `POST /evaluation` et `/licence` (prolonger, fin, suspendre, réactiver, convertir). Signature `X-JD-Time` (±120 s), `X-JD-Nonce` à usage unique, `X-JD-Sig` ; `X-JD-Idem` pour les actions. Aucune suppression, aucun mot de passe ni donnée métier.
- **Sauvegardes** (`docs/reference/SAUVEGARDES-MULTISITES.md`) : routes `sauvegardes`, `sauvegarde`, `restauration` ; 7 quotidiennes + 12 mensuelles, fichiers chiffrés hors du dossier web, manifeste par espace, sauvegarde automatique avant restauration.

## 9. Android (TWA)
Application web installable d'abord (`manifest.json`, `sw.js`), puis enveloppe TWA `com.jawladev.jard` avec `/.well-known/assetlinks.json`, sur le modèle `docs/reference/pompa-android/` (Bubblewrap, construit par GitHub Actions). Scan par la caméra dans la page. Hors ligne en version 1 : consultation seulement (à confirmer, voir questions).

## 10. Contrat vitrine et qualité
`version.json`, `icon-512.png`, `nouveautes.json`, `naim-kb.json`, `.htaccess` de `lib`, version `AAAA.MM.JJ.n`, démo « Société Démo » (données fictives, remise à zéro chaque nuit), parcours de test complet FR / EN / AR, clair / sombre, 390 px. Kit commercial propre à Jard.

## 11. Lots proposés
1. Socle : multisite, connexion, profils, trois langues.
2. Articles, emplacements, mouvements, seuils.
3. Comptage et écarts.
4. Scan, étiquettes, import / export.
5. API d'échange et console.
6. Démo, contrat vitrine, TWA, brique `lib`.

## 12. Questions au propriétaire
1. Comptage **hors ligne** sur téléphone dès la version 1 ? (cela change nettement l'effort)
2. Stock négatif : refusé ou signalé par défaut ?
3. Valorisation du stock (prix d'achat, valeur totale) en version 1, ou quantités seules ?
4. Lots et dates de péremption (cuisine, salon) en version 1 ?
5. Quelle application branchée en premier sur le format : Boutika, Horeca ou une autre ?
6. Offres et limites (utilisateurs, articles, emplacements) : à saisir par le propriétaire.
