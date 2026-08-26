# Générateur de miniatures — design

Date : 2026-08-26

## Vision et périmètre

Outil de production de miniatures YouTube en série. L'utilisateur définit une présentation
une fois, puis génère les miniatures de tous les épisodes d'une série, et les publie
directement sur sa chaîne.

Usage actuel : personnel / familial. Aucune commercialisation prévue à court terme, mais
l'architecture doit rester multi-utilisateur par construction (voir « Décisions
multi-utilisateur »).

Dans le périmètre :

- séries, épisodes, layouts, rendus, publication YouTube ;
- création de photos de profil et bannières (même moteur de rendu, autres formats) ;
- outil de palette (produit les rôles de couleur d'une série).

Hors périmètre : facturation, paywall, vérificateur de pseudo multi-plateformes.

## Principe central : trois vocabulaires stables

Une miniature n'est pas un fichier, c'est le produit `layout × série × épisode`. Le PNG est
un artefact dérivé, recalculable.

L'objectif est de pouvoir changer de **police**, de **géométrie** ou de **couleurs**
indépendamment, sans jamais perdre le contenu. La réponse est la même sur les trois axes :
le layout ne nomme jamais un contenu concret, il se relie à un vocabulaire stable.

| Axe | Vocabulaire (stable, partagé) | Exemple |
|---|---|---|
| Contenu | clés de champs | `title`, `episode_number`, `background` |
| Couleur | rôles | `primary`, `accent`, `outline`, `text` |
| Police | rôles | `display`, `label` |

Un layout déclare : « ma zone de titre affiche le champ `title`, en police `display`,
en couleur `accent` ; ma forme principale prend `primary` ».

Conséquence recherchée : changer de layout ne casse rien.

- rôle ou champ référencé par le layout mais absent de la série → valeur par défaut ;
- rôle ou champ présent dans la série mais inutilisé par le layout → ignoré.

## Modèle de données

Trois niveaux, correspondant à trois durées de vie différentes.

- **`layouts`** — la présentation structurelle. Géométrie des formes, boîtes des zones,
  emplacement du logo, dimensions du canevas, et la déclaration des rôles utilisés.
  Catalogue : l'utilisateur choisit, il ne dessine pas. Ajouter un layout demande du code.
  Les photos de profil et bannières ne sont pas un sous-système à part : ce sont des layouts
  avec d'autres dimensions de canevas et des zones de sécurité déclarées.
- **`series`** — pointe vers un `layout`. Porte le titre, les valeurs des rôles de couleur
  et de police. Le « template de série » n'est pas une entité distincte : c'est la série
  qui porte son thème.
- **`episodes`** — image de fond, cadrage de l'image, numéro d'épisode. Appartient à une série.
- **`renders`** — dérivé de `épisode × série × layout` : la série porte le thème, elle entre
  donc dans le rendu au même titre que les deux autres. Champs : `episode_id`, `layout_id`,
  `source_hash`, `output_path`, `status`.
- **`channel_connections`** — connexion OAuth vers une chaîne YouTube. Porte le logo de la
  chaîne (le fichier appartient à la chaîne, son emplacement au layout).
- **`publications`** — un `render` poussé vers une vidéo. Porte `render_id` (ce qui a été
  publié, et non seulement pour quel épisode) et le `videoId` YouTube cible, avec son propre
  statut, distinct du statut de rendu. L'appariement épisode ↔ vidéo se lit par le render.

### Régénération sélective

`source_hash = hash(layout_version + series_version + episode_version)`. Quand l'un des trois
change, le hash courant ne correspond plus aux rendus existants : on sait exactement lesquels
sont périmés. « Régénérer » ne relance que ceux-là.

### Pourquoi le titre est au niveau série

Le titre est saisi une fois et vérifié visuellement une fois, puis les N épisodes suivants
sont sûrs. Ce qui varie par épisode est le numéro : un à trois caractères, borné. Cela
supprime le risque de débordement de texte à chaque rendu.

### Ajustement automatique du texte — obligatoire

Puisque police et géométrie sont interchangeables, une zone de texte ne peut pas porter une
taille en dur : chaque changement de police ou de layout casserait le calage. Un layout
définit donc une **boîte** par zone de texte, jamais une taille de police. La taille est
dérivée au rendu.

L'ajustement se fait sur deux contraintes. La hauteur se calcule sans mesure, à partir du
ratio hauteur-de-capitale de la police, constante connue du catalogue (Anton : 0,87). La
**largeur ne se calcule pas** : elle dépend des largeurs d'avance de chaque glyphe, donc du
texte réel et de la police. Elle exige une mesure.

Cette mesure est faite dans la page, en JavaScript, juste avant la capture : le moteur de
rendu est déjà Chrome, la mesure est donc exacte et gratuite. Elle sert aussi à la
prévisualisation, qui tourne dans le même navigateur — même code, même résultat.

## Moteur de rendu

HTML/CSS → Chrome headless → PNG, via Browsershot. Même moteur pour la prévisualisation
navigateur et le rendu serveur, donc fidélité garantie par construction.

Un spike de fidélité a reproduit une miniature existante au pixel exact. Les trois zones de
texte tombent sur des boîtes englobantes identiques à la référence (écart nul).

Techniques validées :

- **Contour de texte** : `-webkit-text-stroke` + `paint-order: stroke fill`. Le
  remplissage est repeint par-dessus le contour, qui reste donc entièrement à l'extérieur du
  glyphe. `-webkit-text-stroke` seul échoue : le contour est centré et ronge la lettre.
  Aucun besoin de basculer les textes en SVG.
- **Formes géométriques** : `clip-path: polygon()`, arêtes nettes, sans anticrénelage parasite.
- **Aplats translucides** : les surfaces colorées sont posées sur l'image plein cadre en
  `rgb(... / alpha)`, pas découpées dans l'image.
- **Cadrage de l'image** : `object-fit: cover` plus `object-position` et un facteur de zoom.
  Deux variables CSS, pas d'éditeur à construire.

### Polices — embarquées, jamais distantes

Les polices doivent être versionnées dans le projet et servies localement. Si Chrome headless
n'atteint pas une police distante pendant un batch, il ne plante pas : il rend avec une police
de repli et produit des miniatures fausses sans aucune erreur. Le rendu doit vérifier que la
famille demandée est bien celle qui a servi.

### Mesures de référence (layout « diagonale », 1280×720)

Extraites de miniatures existantes lors du spike de fidélité, elles constituent la source du
premier layout.

Les tailles de police ci-dessous sont des **valeurs d'étalonnage**, pas des constantes à
recopier dans le layout : elles décrivent ce que l'ajustement automatique doit produire avec
Anton sur ces textes. Le layout définit les boîtes ; les tailles en découlent.

Couleurs et rôles :

| Rôle | Valeur | Utilisé par |
|---|---|---|
| `accent` | `#FF9D5C` | cadre, titre, numéro |
| `primary` | `rgb(43 41 143)` à 94 % d'opacité | les deux surfaces diagonales |
| `outline` | `#000000`, 8 px (4 px visibles hors glyphe) | titre, numéro |
| `text` | `#FFFFFF` | label « ÉPISODE » |

Géométrie, en coordonnées du canevas 1280×720 :

| Élément | Valeur |
|---|---|
| Cadre | 6 px, posé par-dessus le reste |
| Arête de la surface haut-gauche | `x = 769,7 − 1,5254·y` |
| Arête de la surface bas-droite | `x = 1610,5 − 1,5254·y` |
| Boîte titre | origine (27, 32), hauteur de capitale cible 92 px, largeur max 480 px |
| Boîte numéro | origine (183, 165), hauteur de capitale cible 115 px |
| Boîte label | origine (27, 150), hauteur de capitale cible 37 px (accent compris) |
| Zone logo | origine (867, 493), largeur 334 px |

Étalonnage obtenu avec Anton (ratio hauteur-de-capitale 0,87) : titre 105,7 px avec 0,42 px
d'interlettrage, numéro 132,2 px, label 33,6 px. Ces trois valeurs reproduisent la référence
au pixel exact.

## Publication YouTube

- `thumbnails.set` — 50 unités de quota, 2 Mo maximum, JPEG ou PNG. Nécessite un scope
  OAuth `youtube.upload` ou `youtube.force-ssl`, et une **chaîne vérifiée** : sinon 403.
  Ce refus doit être un cas d'erreur explicite et lisible, pas un échec de job.
- `videos.update` — 50 unités. Titre, description, tags.
- `videos.list` — 1 unité. Sert à apparier les épisodes aux vidéos de la chaîne.

Le quota par défaut est de 10 000 unités par jour, **partagé par projet Google Cloud**, donc
entre tous les utilisateurs — soit 200 miniatures publiées par jour pour l'application
entière. Confortable pour l'usage actuel, mais c'est le mur en multi-utilisateur.

### Expiration du jeton de rafraîchissement

Les scopes YouTube sont sensibles. Tant que l'application n'est pas validée par Google, le
jeton de rafraîchissement expire au bout de 7 jours. Il faut donc prévoir une reconnexion
régulière de la chaîne.

Conséquence de conception : `channel_connections` porte un état (`connected` /
`needs_reauth`). Les jobs de publication détectent `invalid_grant`, marquent la connexion et
s'arrêtent proprement. L'interface signale l'état avant de lancer un batch. Jamais d'échec
silencieux au fond d'une file.

## Décisions multi-utilisateur

Le tri se fait sur le coût de rattrapage, pas sur l'utilité future.

À faire dès le départ, parce que brutal à rétro-fitter :

- **Tenancy** — chaque entité appartient à un utilisateur, policies dès le premier modèle,
  aucun accès global.
- **Rendu et publication asynchrones** — en file, jamais en synchrone.
- **Registre de quota YouTube** — unités consommées, par utilisateur et global, avec
  limitation de débit. Le quota étant partagé par projet, l'ajouter après reviendrait à
  réécrire le chemin de publication.
- **Stockage via un disk Laravel** — aucun chemin en dur, pour que le passage vers un
  stockage objet soit une ligne de configuration.

À ne pas faire maintenant, parce que ça se greffe proprement : facturation (Cashier), gating
des fonctionnalités, plans et limites, équipes.

## Pile technique

Laravel + Inertia + Vue + Tailwind, page-based. Browsershot pour le rendu, Laravel Queues
pour le batch. Le développement se fait en conteneur avec Laravel Sail ; l'image Sail est
étendue avec Chromium, que l'image de base ne fournit pas. L'hébergement doit donc fournir un
navigateur headless, ce qui exclut le mutualisé.

L'authentification vient du **starter kit Vue officiel** (Inertia + Vue + Tailwind), et non de
Breeze : sur les versions actuelles de Laravel, les starter kits officiels ont remplacé Breeze
et Jetstream comme point d'entrée.

## À vérifier au moment d'implémenter

- Dimensions exactes et zones de sécurité des photos de profil et bannières Twitch et
  YouTube, à stocker dans un fichier de données versionné plutôt qu'en dur dans les composants.
- Comportement réel de Browsershot sur le rendu des polices embarquées.
- Conditions exactes de la vérification de chaîne YouTube pour les miniatures personnalisées.
