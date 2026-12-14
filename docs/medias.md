# Photos, logos et vidéos

## Utilisation

- **Bénévole :** ajouter sa photo dans « Mon profil ». Elle apparaît ensuite dans l’en-tête, sur l’accueil, dans le tableau de bord, sur « Mon compte » et sur la fiche consultée par le personnel. Sans photo exploitable, les initiales restent affichées.
- **Association :** dans « Espace Asso », le propriétaire ou l’administrateur d’une structure vérifiée peut ouvrir « Modifier le logo ». Formats acceptés : JPEG, PNG et WebP, jusqu’à 5 Mo. Le logo apparaît sur la carte de l’association, sa page d’attente si elle perd sa vérification, les résultats de recherche et le détail des missions. Les référents peuvent gérer leurs missions, mais ne peuvent pas changer le logo de la structure.
- **Mission :** renseigner le champ facultatif « Vidéo de présentation » à la création ou à la modification. Les liens YouTube standards, courts, Shorts et Live sont reconnus. Le lecteur apparaît sur le détail de la mission après un clic sur « Charger la vidéo YouTube ». Sans vidéo de mission, la vidéo de présentation de l’association peut être affichée avec un titre distinct.

La vidéo n’est pas téléchargée sur le serveur. Seul son lien est enregistré. Aucun lecteur ni miniature YouTube n’est chargé avant le clic ; le lecteur est créé sur le domaine `youtube-nocookie.com`, selon la [documentation YouTube](https://support.google.com/youtube/answer/171780). Cela ne remplace pas une politique de confidentialité ni un gestionnaire global des choix de l’utilisateur. Une vidéo privée, supprimée ou dont l’intégration est interdite peut rester illisible : son accessibilité n’est pas vérifiée par une API.

## Données et déploiement

Les photos existantes utilisent `benevole.photo`. Les logos utilisent la table métier existante `media_association`, avec `type = LOGO` et sans rapport de mission. Les vidéos générales de l’association utilisent `type = VIDEO`, également sans rapport ; les photos de rapports ne sont pas prises pour des logos.

La vidéo propre à une mission nécessite cette migration additive :

```powershell
npm.cmd run artisan -- migrate --path=database/migrations/2026_12_10_000002_add_video_presentation_to_missions.php
npm.cmd run artisan -- migrate --path=database/migrations/2026_12_10_000003_allow_association_logos.php
npm.cmd run artisan -- migrate --path=database/migrations/2026_12_10_000010_relax_statut_constraints.php
npm.cmd run artisan -- migrate --path=database/migrations/2026_12_10_000011_media_contenu_en_base.php
npm.cmd run artisan -- migrate --path=database/migrations/2026_12_10_000013_photo_contenu_en_base.php
```

La migration `000010` assouplit sur PostgreSQL les contraintes CHECK de type liste sur `mission.statut`, `candidature.statut`, `dossier_controle.statut` et `etape_controle.decision` : sans elle, la base partagée refuse `PARTICIPATION_VALIDEE` (validation de participation → erreur 500, rien n'est enregistré) et `EN_ATTENTE_JURIDIQUE`/`MODIFICATIONS_DEMANDEES` (soumission d'annonce → erreur 500, publication annulée). La règle « archivée ⇒ motif obligatoire » est conservée. La migration `000011` ajoute `media_association.contenu` / `contenu_mime` (logos). La migration `000013` ajoute `benevole.photo_contenu` / `photo_mime` : **les photos de bénévoles sont elles aussi écrites en base** et servies d'abord depuis la base. Plafond d'upload relevé à 5 Mo (labels et `max:5120`) ; le serveur de dev a `upload_max_filesize=10M`, et un fichier rejeté par PHP remonté en erreur de validation visible au lieu d'être ignoré silencieusement.

La première ajoute `mission.videopresentation`, facultatif, sans modifier les données existantes. La seconde étend la contrainte PostgreSQL `ck_media_association_type` pour autoriser `LOGO`, en conservant `PHOTO`, `VIDEO` et `DOCUMENT`. Sans cet ajustement, le serveur refuserait l’enregistrement d’un logo. Ne pas exécuter les migrations historiques de création de toutes les tables sur une base déjà remplie.

Les fichiers téléversés sont enregistrés dans `storage/app/public/photos` ou `storage/app/public/logos`. **Les logos d'association sont en plus écrits en base** (`media_association.contenu` + `contenu_mime`, migration `000011`) et la route `/medias/images/{chemin}` sert **d'abord la copie en base**, le fichier disque n'étant qu'un repli : la base partagée suffit donc à afficher les logos sur tous les postes, même après un `git clone`. La route sert uniquement les images autorisées : aucun lien symbolique `public/storage` n’est nécessaire. Les anciennes références locales commençant par `storage/` et les URL HTTPS externes restent lisibles. Un fichier absent ou une URL qui ne se charge pas laisse place aux initiales ; aucun logo fictif n’est inséré dans la base.

Les fichiers téléversés ne sont pas dans Git. Une base partagée ne partage pas automatiquement les fichiers des postes : il faut conserver ces dossiers sur le serveur de l’application et les inclure dans les sauvegardes. Copier seulement la base sur un autre ordinateur ne transfère pas les photos et logos. **Médias de démonstration :** les images de démo (ex. le logo « kirby » référencé par la base partagée) sont suivies dans Git sous `database/demo/` ; après un `git clone`, exécutez `npm.cmd run artisan -- benevolt:medias-demo` pour les réinstaller dans `storage/app/public` **et recopier leurs octets en base** (`media_association.contenu`) — les références `logos/...` sont alors servies par la base seule, fichier ou non. Le serveur de développement est lancé avec `upload_max_filesize=10M` / `post_max_size=12M` (`scripts/start.mjs`) : un fichier trop gros atteint ainsi la validation Laravel (erreur affichée) au lieu d’être abandonné silencieusement par PHP. Les photos et logos de ce disque sont des ressources publiques, comme avec le disque Laravel public habituel.

Les tests vérifient l’affichage, les droits, les formats, les échecs d’enregistrement des logos, les liens YouTube et l’absence de lecteur avant interaction. Les tests de lecteur côté navigateur contrôlent la création de l’iframe ; ils ne prouvent pas qu’une vidéo particulière est lisible chez YouTube.

Le test `php tests/Postgres/validation_medias.php` utilise uniquement un PostgreSQL local et un schéma temporaire. Il reproduit la contrainte initiale, applique les migrations et téléverse un logo par la route HTTP ; les types historiques et les données de mission sont contrôlés. Les paramètres `BENEVOLT_TEST_PG_*` sont les mêmes que dans le [guide d’administration](administration.md).
