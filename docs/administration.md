# Administration et publication des missions

Cette évolution complète l’accès Personnel ajouté sur `main`. Elle ne crée ni compte administrateur public, ni mot de passe par défaut. Les modifications de données sont exécutées uniquement à la demande d’un utilisateur autorisé.

## Mise en service sur la base de l’équipe

Le développement et les tests utilisent une base SQLite éphémère. Après accord du responsable, la migration a ensuite été appliquée sur la base PostgreSQL partagée et sept comptes fictifs de recette ont été créés. Leurs adresses ont été remplacées par les alias de la boîte Gmail du groupe ; leurs droits et mots de passe sont conservés. Les étapes ci-dessous restent la procédure pour une autre base.

1. Récupérer la branche de cette évolution et disposer d’une sauvegarde de la base avant toute migration.
2. À la racine du projet, appliquer ces migrations ciblées :

```powershell
npm.cmd run artisan -- migrate --path=database/migrations/2026_12_09_000001_create_administration_tables.php
npm.cmd run artisan -- migrate --path=database/migrations/2026_12_10_000001_allow_refused_and_deleted_account_statuses.php
npm.cmd run artisan -- migrate --path=database/migrations/2026_12_10_000002_add_video_presentation_to_missions.php
npm.cmd run artisan -- migrate --path=database/migrations/2026_12_10_000003_allow_association_logos.php
```

Elle ajoute `parametre_plateforme`, `validation_compte` et `journal_administration`. Elle ne supprime ni ne réécrit les comptes, les missions ou les abonnements existants. La table Laravel `migrations` peut être créée si elle n’existe pas encore. Les anciennes migrations de démonstration `users`, etc., ne sont pas exécutées par cette commande ciblée.

La seconde migration étend la contrainte PostgreSQL `ck_compte_statut` avec `REFUSE` et `SUPPRIME`, en conservant `EN_ATTENTE`, `ACTIF`, `SUSPENDU` et `DESACTIVE`. Sans elle, PostgreSQL refuse la suppression et le refus d’un compte : la transaction est annulée et une erreur 500 apparaît. Aucun compte n’est modifié par cette migration. Un retour arrière est refusé si des comptes utilisent déjà les nouveaux statuts.

3. Créer le premier responsable avec une adresse encore inutilisée :

```powershell
npm.cmd run artisan -- personnel:creer admin@example.test --service=Administration --nom=Martin --prenom=Camille
```

Remplacer ces valeurs par celles du responsable. Le lanceur demande d’abord la phrase secrète de la configuration, puis la commande demande deux fois le nouveau mot de passe de connexion. Il n’est écrit ni dans la commande ni dans le dépôt. Le hachage du compte est effectué par le modèle `Compte`.

4. Lancer `npm start`, ouvrir `/connexion?espace=personnel`, se connecter puis cliquer sur « Ouvrir l’administration ». Adresse directe : `/administration`.
5. Depuis « Accès du personnel », créer les comptes nominatifs des collaborateurs et choisir leur service. Les comptes existants « Diffusion », « Engagement », « Juridique » et « Comptabilite » sont reconnus sans changement de leur nom de service. Un service inconnu n’obtient aucun droit métier.

Un cache Laravel `bootstrap/cache/config.php` doit être supprimé avec `php artisan config:clear` avant l’utilisation du lanceur chiffré. Les identifiants PostgreSQL ne sont pas à recopier dans le `.env`. Aucune migration n’est exécutée par `npm start` ou `npm run setup`.

En cas d’erreur de migration, arrêter la mise en service et vérifier les droits du rôle PostgreSQL sur son schéma. Ne pas exécuter un script de recréation de la base. Un retour arrière supprimant les trois nouvelles tables ferait perdre les demandes de validation et leur historique : les sauvegarder avant toute décision de rollback.

## Droits des services

| Service | Fonctions disponibles dans cette évolution |
| --- | --- |
| Administration générale | Toutes les rubriques ci-dessous, réglages des inscriptions, création/suspension des accès du personnel et journal général. |
| Engagement | Liste et profils bénévoles, approbation/refus des nouveaux bénévoles, corrections de profil, suspension/rétablissement des comptes. |
| Diffusion | Vérification des associations et de leur inscription, corrections du profil de structure, examen des annonces, publication/demande de correction/refus. |
| Juridique | Dossiers d’annonces sensibles en attente d’avis, définition des justificatifs requis, avis favorable ou défavorable. |
| Comptabilité | Formules, périodes d’abonnement, quotas et enregistrement des droits après contrôle comptable. Pas d’accès aux profils bénévoles. |

Le sujet distingue les quatre services internes en page 22. L’affectation des validations de bénévoles à Engagement et des structures à Diffusion est un choix de conception. « Administration générale » est un rôle technique ajouté pour gérer les réglages et les habilitations, distinct de l’administrateur d’une association. L’organisme judiciaire externe n’a pas de compte personnel Benevolt.

Les droits sont vérifiés sur les routes et lors des décisions métier. Masquer un lien dans le menu ne suffit pas : une URL directe d’un autre service renvoie également 403. Une suspension bloque les requêtes suivantes d’une session déjà ouverte. Aucun accès du personnel ne peut être créé depuis un formulaire d’inscription public. Un administrateur général ne peut pas désactiver son propre compte ; le dernier administrateur général actif est protégé.

Les habilitations aux futurs écrans de candidatures sensibles, de recommandations ou de support ne sont pas créées artificiellement : ces fonctions restent à développer, comme indiqué dans le bilan.

## Modifier le statut d’un bénévole

L’administration générale et le service Engagement disposent du même accès : **Bénévoles → Gérer le bénévole → Modifier le statut du bénévole**. Le nouveau statut et un motif sont obligatoires. Les autres services et les administrateurs associatifs n’ont pas ce droit.

- **Actif** : autorise l’accès et approuve explicitement l’inscription, y compris après un refus. Si l’adresse e-mail n’est pas confirmée, le personnel doit cocher **J’autorise l’activation manuelle sans e-mail confirmé**. Sans cette autorisation, le serveur refuse l’activation. Le champ `emailvalide` reste faux : l’activation ne prétend pas prouver la possession de la boîte mail. Une action `ACTIVATION_MANUELLE_SANS_EMAIL` conserve la dérogation et son motif dans l’historique.
- **En attente** : bloque l’accès et rouvre l’examen de l’inscription, même pour un ancien compte sans dossier. Une confirmation d’e-mail seule ne suffit plus : une nouvelle approbation est nécessaire.
- **Suspendu** : bloque l’accès, y compris depuis une session ouverte, sans modifier la décision d’inscription.
- **Refusé** : bloque l’accès et enregistre le refus de l’inscription. Le personnel habilité peut réexaminer le compte ultérieurement.

Chaque changement est enregistré avec son auteur, sa date et son motif ; le bénévole est notifié selon le transport mail configuré. Renvoyer le statut déjà en place ne crée pas de doublon. Les comptes du personnel sont protégés de ces actions, même s’ils ont aussi un profil bénévole. Cette extension des changements de statut est une demande de gestion de l’équipe, distincte de la validation initiale prévue au sprint précédent.

## Supprimer un compte bénévole

Sur la même fiche, **Supprimer le compte bénévole** demande un motif et une case de confirmation. Cette action est réservée à l’administration générale et au service Engagement. Elle concerne les comptes bénévoles ; elle ne supprime pas les associations ni les accès du personnel.

La suppression est **logique** : le compte passe à `SUPPRIME`, son mot de passe est retiré et sa disponibilité est désactivée. Il disparaît des listes et compteurs de gestion, ne peut plus se connecter ni utiliser sa session pour accéder à l’espace bénévole. Les anciennes URL de gestion et de vérification d’e-mail ne permettent pas de le réactiver. La suppression reste journalisée ; le formulaire de statut n’autorise pas à revenir de `SUPPRIME` à un autre état.

Les données, messages, engagements et participations sont conservés avec leurs liens existants. L’adresse e-mail reste réservée au compte. Ce mécanisme n’effectue donc pas un effacement définitif ni une anonymisation des données ; ces opérations nécessiteraient un traitement distinct. Aucune nouvelle colonne n’est nécessaire, mais la migration des statuts ci-dessus doit être appliquée sur PostgreSQL.

Les comptes du personnel et les comptes possédant une adhésion associative, même inactive, sont protégés. Pour ces derniers, le service Diffusion doit d’abord traiter les accès et responsabilités de la structure. Aucun compte de la base partagée n’a été supprimé pendant les tests : ceux-ci utilisent SQLite en mémoire.

## Validation des nouvelles inscriptions

Deux interrupteurs séparés se trouvent dans « Validation des inscriptions ». Ils sont activés par défaut et modifiables uniquement par l’administration générale. Le motif, la date et l’auteur du changement sont enregistrés.

- **Bénévole :** création du compte et du profil, confirmation de l’e-mail, approbation par Engagement. L’ordre des deux dernières actions est libre ; elles sont toutes deux nécessaires dans le parcours normal si le contrôle est activé. L’activation manuelle décrite ci-dessus constitue une dérogation explicite du personnel habilité. Cliquer sur le lien e-mail ne réactive pas un compte suspendu, refusé ou supprimé.
- **Association :** création de la structure et de son représentant en attente, contrôle de son identité RNA/SIREN par Diffusion, approbation ou refus. Dès l’inscription, le représentant dispose d’une session limitée à `/association/en-attente` ; il peut se reconnecter dans l’espace Association pour suivre la vérification. Cela ne rend pas son compte actif et ne donne aucun droit de gestion des missions. L’approbation active le représentant et marque la structure comme vérifiée. Elle ne prétend pas confirmer son adresse e-mail.
- **Contrôle désactivé :** les futures inscriptions ne nécessitent plus de décision manuelle. Pour les bénévoles, la confirmation de l’e-mail demeure obligatoire. Pour les associations, la structure est autorisée automatiquement. Une ligne `NON_REQUISE` conserve la règle appliquée lors de l’inscription.

Les réglages ne sont pas rétroactifs : les comptes existants ne sont pas bloqués et une demande déjà en attente n’est pas approuvée en désactivant l’interrupteur. Un refus exige un motif. Une décision déjà enregistrée ne peut pas être remplacée par un second clic.

La validation manuelle généralisée des bénévoles et la possibilité de désactiver ces contrôles sont des demandes supplémentaires de cette revue de sprint. Le sujet impose déjà un contrôle humain des structures ; conserver l’interrupteur associations activé pour respecter cette exigence. L’API publique de vérification RNA/SIREN n’est pas encore intégrée : la case de contrôle correspond à une vérification humaine, pas à une consultation automatique.

## Page d’attente des associations

Une association non vérifiée dispose d’une page de suivi sans liens de création ou de gestion des missions. Les accès directs à `/espace-asso`, `/mes-missions`, `/missions/create` et aux actions d’écriture renvoient vers cette attente quand le compte ne possède aucune association vérifiée. Les bénévoles en attente et les comptes suspendus, refusés ou supprimés n’obtiennent pas de droit supplémentaire par ce parcours.

L’identité de la structure reste à vérifier par Diffusion. Après approbation, « Actualiser mon statut » conduit à l’espace associatif habituel, sans nouvelle inscription. Si une structure perd sa vérification pendant une session, ses droits de gestion sont bloqués dès la requête suivante. La page affiche la situation d’une structure refusée ou suspendue lorsque son représentant possède encore un compte actif.

Pour un compte rattaché à plusieurs associations, seules les structures vérifiées apparaissent dans le formulaire de création et la liste de gestion des missions. Les cartes des autres structures proposent « Suivre la vérification ». Une requête manuelle visant une autre association du même compte ne contourne pas cette restriction. Les vérifications sont répétées sous verrou lors de la création et de la modification ; elles s’appliquent aussi aux brouillons. La page d’attente ne montre que les structures auxquelles le compte est encore rattaché par une adhésion active.

Les photos, logos et vidéos sont décrits dans [le guide des médias](medias.md). La troisième migration ajoute uniquement le lien vidéo facultatif de la mission ; la quatrième autorise le type `LOGO` dans la table métier `media_association` existante.

## Quotas et modération des missions

Référence : sujet, pages 15 et 17, puis III.1 page 22.

**Interrupteur de modération** : le réglage `moderation_annonces` de `parametre_plateforme` (migration `2026_12_10_000007`) pilote la soumission des annonces. Espace admin → `/administration/parametres` (droit `parametres`), section « Modération des annonces », interrupteur « Valider les nouvelles annonces avant publication » : activé, chaque nouvelle soumission passe en `EN_ATTENTE_MODERATION` (ou `EN_ATTENTE_JURIDIQUE` si la mission est sensible) et ouvre un dossier de contrôle ; désactivé, une annonce non sensible soumise est publiée immédiatement (`PUBLIEE`). Une mission **sensible reste toujours** soumise à l’avis juridique, même interrupteur désactivé. Le réglage ne s’applique qu’aux futures soumissions ; les annonces déjà en attente restent à traiter. Tant que la migration n’est pas appliquée, la modération reste active par défaut (sûr). Chaque changement est journalisé avec son motif.

| Formule applicable | Quota simultané | Missions en présentiel |
| --- | ---: | --- |
| Découverte | 3 | Au siège de l’association. |
| Basique | 3 | Autres lieux autorisés. |
| Confort | 9 | Autres lieux autorisés. |

Seul un abonnement `ACTIF`, commencé et non terminé, donne accès à une formule payante. Sinon, Découverte s’applique. Les limites 3/3/9 viennent du sujet ; une valeur erronée du catalogue ne donne pas un quota supérieur. Une mission à distance n’a pas de lieu imposé : la restriction du siège est appliquée aux missions en présentiel. Cette interprétation des missions à distance en Découverte pourra être confirmée par le Product Owner.

Un **brouillon** peut être conservé même si le quota est atteint. En revanche, la soumission est contrôlée côté serveur. Les annonces publiées, en modération, en avis juridique ou en attente de correction réservent une place. Réserver les demandes en cours est un choix de conception pour empêcher plusieurs soumissions de dépasser le quota pendant leur traitement. Les brouillons, les annonces refusées et les annonces archivées n’en réservent pas.

La ligne de l’association est verrouillée dans une transaction pour les créations/soumissions, publications, réactivations et changements d’abonnement. Le contrôle est répété au moment de publier, afin de tenir compte d’une expiration ou d’un changement de formule. Les verrous sont effectifs sur PostgreSQL ; SQLite sert à tester les règles mais ne reproduit pas ces verrous de ligne.

Parcours normal :

1. L’association prépare un brouillon ou soumet l’annonce.
2. Une annonce ordinaire passe en `EN_ATTENTE_MODERATION`. Une annonce sensible passe d’abord en `EN_ATTENTE_JURIDIQUE`.
3. Le service juridique rend un avis défavorable (refus) ou favorable (transmission à Diffusion). La publication d’une annonce sensible exige l’avis favorable de sa soumission actuelle.
4. Diffusion publie, refuse ou demande une correction avec un motif. Une seule demande de correction est autorisée pour une annonce.
5. L’association consulte le retour dans « Mes missions » et peut modifier puis soumettre sa version corrigée. Modifier une annonce publiée la retire du public et relance sa modération.
6. Archiver libère une place. Réactiver une annonce archivée revérifie le quota et repasse par la modération.

Un référent ne modifie que l’annonce qui lui est confiée ; les propriétaires et administrateurs associatifs gèrent celles de leur structure. Les annonces d’une structure non vérifiée ou suspendue ne sont ni listées ni consultables publiquement ; les engagements sont également bloqués sur ces annonces.

Les décisions utilisent les tables existantes `dossier_controle` et `etape_controle` : date, auteur, décision et motif. Les notifications au référent sont tentées après validation de la transaction. Par défaut, le lanceur dirige les e-mails vers les logs. Un SMTP Gmail de recette peut être activé avec un destinataire unique ; voir [le guide e-mail](emails-recette.md). Une panne d’envoi ne supprime pas une décision déjà enregistrée et laisse une alerte technique.

Les échéances de 5 jours pour l’avis juridique, 2 jours de semaine pour Diffusion et 7 jours pour les corrections sont affichées. Les jours fériés ne sont pas déduits. Les relances, retours automatiques au brouillon et archivages planifiés restent à développer ; l’affichage d’une date ne les exécute pas.

## Comptabilité

L’écran permet d’enregistrer un abonnement annuel après vérification d’un règlement, d’un contrat ou d’une formule gratuite. L’ancien abonnement reste dans l’historique avec l’état `REMPLACE`. Un passage à une formule inférieure est refusé si des annonces actives dépassent son quota ou ses lieux autorisés.

Cet écran ne simule pas un paiement : il ne débite rien, ne fabrique pas une facture et ne prouve pas qu’un règlement a eu lieu. Le paiement carte/SEPA, les webhooks, la facturation, le prorata et les contrats réseau restent des développements distincts. En attendant, seuls les collaborateurs autorisés du service comptable peuvent enregistrer des droits après leur contrôle.

## Vérification avant la revue

```powershell
php artisan test --compact
npm.cmd run test:secrets
npm.cmd run test:setup
npm.cmd run build
```

Les tests Laravel forcent SQLite en mémoire. Ils couvrent les accès directs par service, les refus d’écriture, la validation des comptes dans les deux ordres, les toggles non rétroactifs, les quotas, les abonnements expirés/futurs, les brouillons, la réactivation, les créations ponctuelles, l’isolation des associations et les avis juridiques.

Le schéma SQLite de test impose également une contrainte sur les statuts. Le test d’intégration `php tests/Postgres/validation_statuts.php` reproduit le refus de `REFUSE` et `SUPPRIME` avec l’ancienne contrainte, applique la correction, puis exécute la route HTTP de suppression. Il vérifie aussi le journal, l’invalidation du mot de passe, le rejet des valeurs inconnues et le retour arrière. Il accepte seulement un serveur PostgreSQL local, crée un schéma isolé et annule ses données en fin de test. Les paramètres de connexion se configurent avec `BENEVOLT_TEST_PG_HOST`, `BENEVOLT_TEST_PG_PORT`, `BENEVOLT_TEST_PG_DATABASE`, `BENEVOLT_TEST_PG_USER` et `BENEVOLT_TEST_PG_PASSWORD` ; les valeurs par défaut visent `127.0.0.1:55487`, la base `postgres` et le rôle local `benevolt_test`. Ce test reste distinct de la suite SQLite et ne doit pas viser la base partagée.

Recette d’équipe après activation : créer un bénévole, confirmer son e-mail, l’approuver avec Engagement ; créer et approuver une association avec Diffusion ; soumettre une mission puis la publier avec Diffusion ; vérifier le refus de la quatrième annonce en Découverte. Vérifier également l’accès refusé aux rubriques d’un autre service.
