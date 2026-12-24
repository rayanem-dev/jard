# Format universel d'inventaire Jard (`jard.inventaire`), version 1.0 (projet)

Statut : **proposition**, à valider avant tout développement.

Ce format permet à Sila, Madar, Nadi, Lamsa, Masar, Boutika, Horeca et aux autres applications de lire et d'écrire un inventaire sans recoder un moteur.

## 1. Principes

1. **Rien n'est écrasé ni effacé.** Le stock est la somme des mouvements. Une erreur se corrige par un nouveau mouvement qui annule le précédent.
2. **Identifiants stables et uniques** (ULID ou UUID), créés par l'application émettrice. Réenvoyer le même objet ne crée pas de doublon.
3. **Quantités et montants en texte décimal** (`"2.5"`, jamais un nombre flottant).
4. **Dates** en ISO 8601 UTC (`2026-03-14T09:30:00Z`).
5. **Aucun prix inventé** : `prix_achat` et `devise` (ISO 4217) sont absents tant que personne ne les a saisis.
6. **Libellés** : texte simple, ou objet `{"fr": "…", "en": "…", "ar": "…"}`. Le français sert de repli.

## 2. Enveloppe

```json
{
  "format": "jard.inventaire",
  "version": "1.0",
  "source": { "app": "jard", "organisation": "org_demo" },
  "genere_le": "2026-03-14T09:30:00Z",
  "articles": [
    {
      "id": "art_01", "code": "A-001", "designation": { "fr": "Farine 25 kg", "ar": "دقيق 25 كغ" },
      "categorie": "matieres", "unite": "sac", "suivi": "quantite",
      "codes_barres": ["0000000000017"], "seuil_alerte": "4", "actif": true,
      "maj_le": "2026-03-01T08:00:00Z"
    }
  ],
  "emplacements": [
    { "id": "emp_01", "code": "DEP", "nom": "Dépôt", "parent": null, "alias": ["Depot"], "actif": true }
  ],
  "mouvements": [
    {
      "id": "mvt_01", "date": "2026-03-10T10:00:00Z", "type": "entree", "article": "art_01",
      "quantite": "10", "de": null, "vers": "emp_01", "motif": "Réception",
      "par": "usr_demo", "origine": { "app": "boutika", "ref": "BL-12" }, "annule": null
    }
  ],
  "comptages": [
    {
      "id": "cpt_01", "nom": "Inventaire de mars", "emplacement": "emp_01", "etat": "valide",
      "ouvert_le": "2026-03-14T08:00:00Z", "cloture_le": "2026-03-14T09:00:00Z",
      "lignes": [
        { "article": "art_01", "theorique": "10", "compte": "9", "ecart": "-1",
          "compte_par": "usr_demo", "mouvement_ajustement": "mvt_02" }
      ]
    }
  ]
}
```

L'exemple est abrégé : le mouvement `mvt_02` (l'ajustement issu du comptage) n'y figure pas.

Chaque tableau est facultatif : une application peut n'envoyer que des mouvements.

## 3. Objets

### Article
| Champ | Obligatoire | Description |
|---|---|---|
| `id` | oui | identifiant stable |
| `code` | non | référence interne, unique dans l'organisation |
| `designation` | oui | libellé |
| `categorie` | non | code de catégorie |
| `unite` | oui | `piece`, `kg`, `g`, `l`, `ml`, `m`, `sac`, `carton`… |
| `suivi` | oui | `quantite` (stock compté) ou `unitaire` (un objet numéroté : matériel, outil) |
| `serie` | non | numéro de série, pour le suivi unitaire |
| `pieces_par_unite` | non | conditionnement : nombre de pièces dans une `unite` (ex. `"24"` par carton) |
| `codes_barres` | non | liste (EAN, Code 128, QR) |
| `seuil_alerte` | non | quantité sous laquelle alerter |
| `actif` | oui | on désactive, on ne supprime pas |
| `prix_achat`, `devise` | non | réservé à la valorisation ; jamais prérempli |
| `lot`, `peremption` (sur un mouvement) | non | réservés, hors version 1 |
| `ext` | non | champs propres à une application : `{"horeca": {…}}` |

### Emplacement
`id`, `nom`, `actif` obligatoires ; `code`, `parent` (arborescence), `alias` (anciennes écritures reconnues à l'import). Une fusion désactive l'ancien emplacement, ajoute son nom aux alias et crée des mouvements `transfert`.

### Mouvement
| `type` | `de` | `vers` | `quantite` |
|---|---|---|---|
| `entree` | vide | requis | positive |
| `sortie` | requis | vide | positive |
| `transfert` | requis | requis | positive |
| `ajustement` | un seul des deux | | positive |
| `annulation` | `vers` d'origine | `de` d'origine | celle du mouvement annulé |

Champs du mouvement :

| Champ | Obligatoire | Description |
|---|---|---|
| `id`, `date`, `type`, `article`, `quantite` | oui | `quantite` toujours positive : le sens vient de `de` et `vers` |
| `de`, `vers` | selon le type | tableau ci-dessus |
| `nature` | non | précision métier : `reception`, `expedition`, `retour`, `casse`, `inventaire`, `production`, `consommation` |
| `motif`, `par` | non | texte libre ; identifiant de l'auteur |
| `origine` | non | `{app, ref}` : document à l'origine (bon de livraison, réception) |
| `annule` | pour `annulation` | identifiant du mouvement annulé |

`annulation` porte dans `annule` l'identifiant du mouvement visé. Un mouvement ne peut être annulé qu'une fois. Pour un article `unitaire`, la quantité vaut toujours `"1"`.

### Comptage et écart
Comptage : `id`, `emplacement`, `etat`, `ouvert_le`, `lignes` obligatoires ; `nom`, `cloture_le` facultatifs. Ligne : `article`, `theorique`, `compte` (ou `null`) obligatoires ; `ecart` recalculable ; `compte_par`, `mouvement_ajustement` facultatifs. Une application qui ne conserve que l'écart n'envoie **pas** de comptage : elle envoie le mouvement `ajustement` avec `nature: "inventaire"`. On n'invente jamais un `theorique` ou un `compte` après coup.

`etat` : `ouvert`, `clos`, `valide`, `abandonne`. `ecart` = `compte` − `theorique`. La validation crée un mouvement `ajustement` par écart non nul. Une ligne non comptée a `compte: null` (« non trouvé » pour un article unitaire) et ne change pas le stock sans décision explicite.

## 4. Calcul du stock

Stock d'un article dans un emplacement = somme des quantités arrivées (`vers`) − somme des quantités parties (`de`). Une sortie qui rend le stock négatif est signalée ; le refus ou l'acceptation est un réglage de l'organisation.

### Correspondance pour une application à quantité signée

| Mouvement de l'application | `type` | `nature` |
|---|---|---|
| réception (+) | `entree` | `reception` |
| expédition (−) | `sortie` | `expedition` |
| retour d'un client (+) | `entree` | `retour` |
| retour au fournisseur (−) | `sortie` | `retour` |
| casse (−) | `sortie` | `casse` |
| écart d'inventaire (±) | `ajustement` | `inventaire` |

`quantite` = valeur absolue ; positive : `vers` = emplacement ; négative : `de` = emplacement.

## 5. Versions

- `1.x` : ajouts de champs facultatifs seulement. Un lecteur **ignore les champs inconnus** et les conserve s'il réécrit l'objet.
- `2.0` : changement incompatible ; Jard continue d'accepter `1.x` pendant une période annoncée.
- Un fichier d'une version majeure inconnue est refusé en entier.

## 6. CSV et Excel

Un fichier CSV (UTF-8 avec BOM, séparateur `;`) par objet : `articles`, `emplacements`, `mouvements`, `comptages` (une ligne par ligne comptée). Excel : un classeur, une feuille par objet. En-têtes = noms des champs JSON ; libellés en colonnes `designation_fr`, `designation_en`, `designation_ar`. Les cellules commençant par `=`, `+`, `-` ou `@` sont neutralisées à l'export (injection de formules), sauf les nombres.

## 7. Échange entre applications (API signée)

- `GET /api/v1/inventaire?depuis=<curseur>` : objets modifiés, paginés.
- `POST /api/v1/inventaire` : envoi d'une enveloppe ; réponse objet par objet (`cree`, `deja_recu`, `refuse` + raison).
- Signature : voir ci-dessous.
- Une clé distincte par application et par organisation, révocable, jamais dans le dépôt.
- Un mouvement reçu avec un `id` connu mais un contenu différent est refusé : l'historique ne se réécrit pas.

### Signature (identique à la console)

| En-tête | Contenu |
|---|---|
| `X-JD-Time` | heure Unix en secondes ; tolérance ±120 s |
| `X-JD-Nonce` | 16 à 64 caractères hexadécimaux, à usage unique (conservés 5 minutes) |
| `X-JD-Sig` | `hex(HMAC-SHA256(clé, chaîne))`, en minuscules |
| `X-JD-Idem` | écritures seulement : 16 à 64 hexadécimaux, le même à chaque nouvel essai |
| `X-JD-Key` | **propre à l'échange entre applications (proposition)** : identifiant public de la clé, pour que le serveur la retrouve ; hors signature |

Chaîne signée, cinq éléments séparés par un saut de ligne `\n`, sans saut de ligne final :

1. méthode en majuscules ;
2. chemin tel que reçu, sans domaine, paramètres compris (`/api/v1/inventaire?depuis=abc`) ;
3. valeur de `X-JD-Time` ;
4. valeur de `X-JD-Nonce` ;
5. SHA-256 hexadécimal du corps brut (corps vide pour un `GET`).

La clé est utilisée telle quelle (octets UTF-8). Comparaison en temps constant (`hash_equals`). Réponse `401` sans détail en cas d'échec.

Cas de test (clé publique, uniquement pour les tests) :

| Élément | Valeur |
|---|---|
| clé | `cle-de-test-publique-ne-pas-utiliser` |
| méthode, chemin | `POST`, `/api/v1/inventaire` |
| heure, nonce | `1800000000`, `0123456789abcdef` |
| corps | `{"format":"jard.inventaire","version":"1.0"}` |
| SHA-256 du corps | `aa1e91f1346213d73920103d91233f78dad69438973d56301201d21c8998f9e7` |
| `X-JD-Sig` | `58ba4b5ed1c4dc81030589ecea6a04d5cbb3faaea37bc28aeb05f0a7c238e778` |

## 8. Prise en charge partielle

Une application peut ne gérer que `suivi: "quantite"`. Elle refuse alors chaque article `unitaire` avec la raison `suivi_non_pris_en_charge`, ainsi que ses mouvements, sans jamais le convertir en quantité, et importe le reste.
