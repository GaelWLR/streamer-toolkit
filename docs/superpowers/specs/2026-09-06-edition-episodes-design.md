# Édition des épisodes — design

Date : 2026-09-06

Complète `2026-08-26-generateur-miniatures-design.md`, qui reste l'autorité sur
les trois vocabulaires, le moteur de rendu et la publication YouTube.

## Problème

L'épisode est aujourd'hui un objet qu'on crée et qu'on supprime, rien de plus.
Il naît d'un dépôt d'images, reçoit un numéro attribué automatiquement, et plus
rien n'est modifiable ensuite. Changer une image impose de supprimer l'épisode
et de le réimporter, ce qui détruit son rendu et lui donne un nouveau numéro.

Cela interdit le cas d'usage réel : reprendre une série en cours de route.
Gérer les épisodes 13 à 15 d'une série dont les douze premiers ont été faits à
la main demande de choisir les numéros, pas de les subir.

## Périmètre

Dans le périmètre :

- création d'un épisode à l'unité, sans image ;
- édition d'un épisode : image, cadrage, numéro, métadonnées vidéo ;
- éditeur de cadrage par manipulation directe ;
- gabarits de titre et de description au niveau série, surchargeables par
  épisode, avec variables ;
- identifiant de la vidéo YouTube, saisi à la main.

Hors périmètre, remis à la tranche suivante : la connexion OAuth à la chaîne, le
registre de quota, l'appariement automatique des vidéos, et les deux boutons de
synchronisation (un par sens, aux niveaux épisode et série).

Conséquence assumée : à la fin de cette tranche, l'application ne pousse encore
rien vers YouTube. Les métadonnées saisies y sont préparées, pas envoyées.

## Modèle de données

### Le piège de nommage

`series.title` est le texte **peint sur la miniature** — « BLUE PRINCE ». Il est
consommé par `RenderContext::values()` et alimente la zone `title` du layout.

Les nouveaux champs sont des **métadonnées de la vidéo YouTube**. Ils
n'apparaissent jamais sur l'image. Ils portent donc un préfixe explicite, et
`series.title` garde son sens actuel :

| Table | Colonne | Rôle |
|---|---|---|
| `series` | `video_title_template` (nullable) | gabarit du titre de vidéo |
| `series` | `video_description_template` (nullable) | gabarit de la description |
| `episodes` | `video_title` (nullable) | surcharge du gabarit, pour cet épisode |
| `episodes` | `video_description` (nullable) | surcharge du gabarit |
| `episodes` | `youtube_video_id` (nullable) | identifiant de la vidéo cible |

`episodes.background_path` est déjà nullable : rien à migrer de ce côté.

### Pourquoi la cible vidéo est sur l'épisode

La spec initiale plaçait le `videoId` sur `publications`. C'est une erreur de
durée de vie. « Cet épisode est la vidéo `abc123` » est une correspondance
stable, connue avant toute publication, unique par épisode. « Ce rendu a été
poussé vers `abc123` le 6 septembre » est un événement, répété à chaque
republication.

Si l'identifiant ne vit que dans `publications`, il n'existe nulle part avant le
premier envoi et doit être ressaisi à chaque fois. La cible appartient donc à
l'épisode ; `publications` gardera l'historique de ce qui a réellement été poussé.

Bénéfice immédiat, sans OAuth : renseigner l'identifiant donne un lien direct
vers la vidéo dans YouTube Studio depuis chaque épisode.

### Saisie de l'identifiant

Le champ accepte une URL complète ou un identifiant nu. Une seule forme est
stockée : l'identifiant. Les formes reconnues sont `youtube.com/watch?v=<id>`,
`youtu.be/<id>` et `youtube.com/shorts/<id>`. Une saisie non reconnue est
refusée avec un message explicite plutôt que stockée telle quelle.

## Gabarits de métadonnées

Même principe que les rôles de couleur : la série porte le gabarit, l'épisode
peut le surcharger.

La résolution suit une règle unique : si l'épisode porte une valeur, elle gagne
telle quelle, sans interpolation ; sinon le gabarit de la série est interpolé.
Une surcharge est une valeur finale, pas un second gabarit — c'est ce qui rend
la règle lisible depuis l'interface, où le champ affiche soit un texte figé,
soit le résultat du gabarit.

Une seule variable pour l'instant : `{{ number }}`, le numéro de l'épisode. Le
résolveur est écrit pour en accepter d'autres, mais aucune autre n'est déclarée —
en ajouter une sans besoin réel serait de la complexité gratuite.

Une variable inconnue dans un gabarit est une erreur de validation à
l'enregistrement de la série, pas un trou silencieux au moment de publier.

## Versionnement sélectif — correction d'un défaut

`Episode::booted()` et `Series::booted()` incrémentent `version` à **chaque**
mise à jour, et `version` entre dans le `source_hash`. C'est correct aujourd'hui
par accident : tous les champs modifiables changent l'image.

Les métadonnées vidéo cassent cette coïncidence. Corriger une faute dans une
description périmerait la miniature et relancerait un rendu Chrome pour rien.
Sur vingt épisodes retouchés, vingt rendus inutiles.

Chaque modèle déclare donc explicitement les attributs qui comptent pour
l'image, et n'incrémente `version` que si l'un d'eux est modifié :

- `Episode` : `number`, `background_path`, `focal_x`, `focal_y`, `zoom` ;
- `Series` : `title`, `layout_slug`, `color_roles`, `font_roles`.

Cela corrige au passage une sur-invalidation existante : renommer une série
(`name`, une étiquette d'administration jamais peinte) périme aujourd'hui toutes
ses miniatures.

## Épisode sans image

Un épisode peut être créé vide, puis complété. Il doit rester rendable :
l'aperçu est le moyen de juger de la mise en page avant d'avoir choisi la photo.

`RenderContext::backgroundUri()` lève actuellement `MissingBackgroundException`
dans les deux cas. Il faut les séparer :

- **aucun chemin enregistré** — intentionnel. Le rendu se fait sur le fond du
  layout, sans balise `<img>`. Les surfaces, le cadre, le titre et le numéro
  suffisent à produire un PNG valide ;
- **chemin enregistré mais fichier absent du disque** — corruption. L'exception
  reste, et le rendu échoue franchement.

Cette distinction est la raison d'être du changement : un épisode incomplet est
un état de travail normal, un fichier disparu ne l'est pas.

## Aperçu et éditeur de cadrage

### Le principe

Le layout est une vue Blade rendue par Chrome. Le réimplémenter en Vue pour
l'aperçu ferait exister la géométrie en double, et les deux copies divergeraient
sans que rien ne le signale avant qu'une miniature sorte fausse.

L'aperçu charge donc **la vue réelle** dans un `<iframe>`, sur une route
authentifiée `GET /episodes/{episode}/preview` autorisée par la série
propriétaire. L'iframe est mise à l'échelle par un `transform: scale()` sur son
conteneur ; le document interne reste en 1280×720, donc fidèle au pixel.

Un nouveau layout n'exige aucun code d'aperçu.

### La manipulation

Le glissement et le zoom ne rechargent rien. La page Vue envoie les valeurs
courantes par `postMessage`, et un script minimal dans l'iframe met à jour trois
variables CSS. La vue passe donc de valeurs interpolées à des variables :

```
--focal-x, --focal-y, --zoom
```

consommées par `object-position`, `transform-origin` et `transform: scale()`,
qui sont déjà les trois seuls endroits où le cadrage intervient.

Le script de l'iframe possède la conversion pixels → pourcentages, parce qu'il
est le seul à connaître les dimensions naturelles de l'image. Un déplacement
n'a pas le même effet selon le débordement réel de l'image sur le canevas :
faire ce calcul côté Vue exigerait de dupliquer cette connaissance.

`zoom` est borné entre 1,00 et 3,00 à la validation. En dessous de 1, l'image ne
couvre plus le canevas et laisse apparaître le fond.

### Conséquence à assumer

Modifier `diagonal.blade.php` change son empreinte de fichier, donc le
`source_hash` de tous les épisodes. **Tous les rendus existants deviennent
périmés une fois**, et la première régénération après déploiement refait tout.
C'est le fonctionnement voulu de la régénération sélective, pas un incident,
mais il faut le savoir avant de le constater.

## Écrans

**Page d'une série** — un bouton « Ajouter un épisode » crée une fiche vide et
ouvre son formulaire. Le dépôt d'images groupé existant est conservé tel quel :
il reste le chemin rapide quand on part d'un lot de captures. Chaque ligne
d'épisode mène à son édition.

**Formulaire d'un épisode** — une page dédiée, comme le formulaire de série.
L'aperçu occupe la place principale, avec le cadrage manipulable dessus. À côté :
numéro, image, titre et description de la vidéo, identifiant YouTube. Les champs
de métadonnées affichent le résultat du gabarit de la série tant qu'aucune
surcharge n'est saisie.

**Formulaire d'une série** — deux champs de gabarit s'ajoutent, avec la liste
des variables disponibles.

La création reste **à l'unité**. Ni plage de numéros, ni liste collée : le
besoin ne le justifie pas et chacune ajoute une syntaxe à apprendre.

## Ce qui est retiré

Le ZIP de série et son `manifest.txt` disparaissent : `RenderDownloadController::series`,
la route `series.renders.download`, le bouton correspondant, et leurs tests.

Le téléchargement d'un PNG à l'unité est **conservé**. Il coûte quelques lignes,
et il reste la seule sortie de l'application tant que la publication YouTube
n'existe pas.

## À vérifier au moment d'implémenter

- Le comportement de `object-fit: cover` combiné à `transform: scale()` quand
  l'image est plus étroite que le canevas : la conversion pixels → pourcentages
  doit être vérifiée sur une image portrait autant que paysage.
- L'index unique `(series_id, number)` : renuméroter vers un numéro déjà pris
  doit produire un message lisible, pas une violation de contrainte remontée
  brute.
- `fitSignature()` suppose que seule une zone à largeur maximale peut déborder.
  Cette hypothèse tient tant que le numéro reste borné ; la rendre saisissable
  ne la remet pas en cause, mais elle mérite un test.
