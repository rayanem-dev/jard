# Cahier des charges : Jard / جرد (inventaire et stock)

Statut : **proposition de cadrage**, à valider. Règles générales : `docs/NOUVELLE-APPLICATION.md`. Format d'échange : `docs/FORMAT-INVENTAIRE.md`.

## 1. Objet
Inventaire et stock pour tout métier, à la fois application autonome et socle d'inventaire de l'écosystème JawlaDev. Adresse : `https://jard.jawladev.com/`. Interface FR (source), EN, AR (RTL).

## 1 bis. Modèle : l'inventaire de DashBoard-Infra-v2

Le propriétaire veut que Jard s'inspire de l'inventaire de cette application interne. Son déroulé est la référence du comptage de Jard (généralisé, sans vocabulaire ni donnée d'origine).

| Dans l'application d'origine | Dans Jard |
|---|---|
| Exercice annuel, ouvert puis clôturé | **Campagne d'inventaire** : nom libre, ouverte puis clôturée, en lecture seule ensuite |
| Import Excel : fichier global ou liste d'écarts, avec aperçu et positions à confirmer | Même assistant d'import, colonnes à associer librement |
| Onglets Articles, Importer, Positions, Statistiques, Rapport, Exporter | Mêmes onglets dans une campagne |
| Chiffres en tête : articles, positions, trouvés (%), non trouvés, valeur | Mêmes tuiles ; la valeur seulement si des prix d'achat sont saisis |
| « Trouvé : où ? » par tout utilisateur, motif et photo facultatifs | Idem, plus le scan du code et le comptage en quantité |
| La saisie ordinaire ne change que l'emplacement et le statut | Même règle côté serveur ; le reste est réservé au gestionnaire |
| Positions qui se ressemblent, fusion, renommage, écritures mémorisées | Idem pour les emplacements |
| Historique par article, annulation tracée | Idem |
| Fiche téléphone : une carte par article | Idem (390 px) |
| Rapport imprimable avec photos ; Excel coloré (vert trouvé, orange non trouvé) | Idem, à l'en-tête de la société cliente |
| Retrouvés par jour, rythme, fin estimée, podium | Idem (suivi de campagne) |
| Réinjection des emplacements dans le fichier global | Réexport du fichier importé, emplacements mis à jour, colonne « Inventaire » |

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
2. Articles, emplacements (fusion comprise), historique, import Excel avec aperçu.
3. Campagne d'inventaire sur le modèle du § 1 bis : « Trouvé : où ? », photos, comptage en quantité, hors ligne, clôture.
4. Statistiques, suivi de campagne, rapport, exports ; mouvements de stock et seuils.
5. Scan, étiquettes, API d'échange et console.
6. Démo, contrat vitrine, TWA, brique `lib`.

## 12. Décisions transmises par JawlaDev (réponses du propriétaire, 24/12)
1. Comptage hors ligne sur téléphone dès la v1, sans double comptage.
2. Stock négatif signalé par défaut ; « refuser » au choix de chaque société.
3. Quantités d'abord ; prix d'achat facultatif par article ; valeur totale plus tard.
4. Lots et péremption hors v1 ; champs réservés dans le format.
5. Première application branchée : Sila, puis Tamwin (ex-Horeca).
6. Offres et limites non fixées : limites configurables, sans valeur par défaut.

## 13. État de réalisation (24/12, version 2026.12.24.2)

Fait et vérifié par les tests : lots 1 à 4, étiquettes QR, API d'échange, console, sauvegardes, démo, aide et `naim-kb.json`, thème de saison, kit (`kit/`).

Écrit mais non exécuté (demande les réglages du propriétaire) : publication FTPS, application Android.

Écarts avec ce cahier, à faire plus tard :
- catégories en texte libre (pas d'écran dédié) et pas de réglage par métier ;
- scan sur la page de comptage seulement (pas pour saisir un mouvement), et seulement dans les navigateurs qui le proposent ;
- import : colonnes reconnues par leur nom, sans association manuelle ;
- moteur en PHP seulement (pas de module JavaScript) ; brique `lib` « inventaire » non proposée ;
- valeur totale du stock et lots / péremption : hors v1 (§ 12).
