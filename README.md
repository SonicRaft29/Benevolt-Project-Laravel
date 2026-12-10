## Installation locale sous Windows

Depuis la racine du projet, lancez cette commande dans PowerShell avec Node.js et npm installés :

```powershell
npm.cmd run setup
```

`setup` remplace l’ancienne commande `download`. Le script installe PHP 8.4 s’il est absent, active les extensions PHP, installe Composer, age et les dépendances verrouillées, puis compile les ressources avec Vite.

Si Node.js et npm ne sont pas encore installés, lancez directement le script ci-dessous. Il utilise WinGet pour installer les outils manquants, y compris Node.js LTS :

```powershell
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\setup.ps1
```

Lors d’une première installation, le script crée le `.env` depuis `.env.example` et génère `APP_KEY` si elle est vide. Un fichier `.env` existant est conservé ; seule une clé Laravel manquante est générée. Les paramètres PostgreSQL sont récupérés depuis `secrets/dev.age`, chiffré par mot de passe : il n’y a aucun identifiant de base à recopier dans le `.env` et aucune clé privée à installer. Le mot de passe partagé est à demander à l’équipe, hors de Git. Voir [le guide de configuration](docs/secrets.md).

Dans un nouveau terminal ouvert à la racine du projet, vérifiez la configuration puis lancez le serveur :

```powershell
npm.cmd run secrets:check
npm.cmd start
```

Chaque commande demande le mot de passe dans le terminal, sans l’afficher. Ouvrez ensuite [la liste des missions](http://127.0.0.1:6210/missions). Le contrôle `secrets:check` ne se connecte pas à la base ; le site utilise ensuite la base de développement partagée.

### Après un git pull

Arrêtez le serveur avec `Ctrl+C`, puis lancez :

```powershell
git pull
npm.cmd start
```

Saisissez le mot de passe partagé : le serveur charge la configuration chiffrée reçue par Git sans réécrire le `.env`. Si les dépendances ont changé, relancez `npm.cmd run setup` avant le démarrage.

Pour les tests du chargement chiffré, utilisez `npm run test:secrets`. Pour les tests Laravel, utilisez `php artisan test` : la suite impose SQLite en mémoire.

## Administration et quotas de publication

L’espace équipe est accessible depuis **Connexion → Personnel Benevolt**, puis **Ouvrir l’administration**. Les droits dépendent du service du collaborateur. La création d’un compte associatif ne donne jamais accès à l’administration de la plateforme.

Pour activer cette évolution sur une base existante, appliquer une seule fois la migration dédiée puis créer le premier administrateur général. Les commandes ci-dessous utilisent la configuration chiffrée, sans modifier le `.env` :

```powershell
npm.cmd run artisan -- migrate --path=database/migrations/2026_12_09_000001_create_administration_tables.php
npm.cmd run artisan -- personnel:creer admin@example.test --service=Administration --nom=Martin --prenom=Camille
```

Remplacer l’adresse et le nom par ceux du responsable. La deuxième commande demande un nouveau mot de passe de connexion, sans l’afficher. Celui-ci est distinct du mot de passe qui déchiffre la configuration. Aucune migration n’est exécutée automatiquement au démarrage ou pendant `setup`.

Le [guide d’administration](docs/administration.md) détaille les droits, la mise en service et les règles de quota. Le [bilan de l’existant](docs/bilan-existant-sprint.md) recense les contraintes déjà traitées et les développements encore nécessaires.

## E-mails de recette

Le lancement conserve les e-mails dans les logs par défaut. Un envoi réel par Gmail peut être activé avec un mot de passe d’application conservé dans la configuration chiffrée. Tous les destinataires sont alors remplacés par la seule boîte de recette du groupe, y compris les copies et copies cachées.

Le [guide des e-mails de recette](docs/emails-recette.md) décrit les paramètres et les alias Gmail. Après configuration, `npm.cmd run mail:test` envoie un message technique à cette seule boîte.

Sous Windows, `npm run test:setup` vérifie l'installation d'age avec des archives de test, notamment lorsque `Get-FileHash` et `Expand-Archive` sont indisponibles. L'installateur utilise .NET pour les empreintes et l'extraction ZIP ; l'empreinte SHA-256 officielle d'age reste obligatoire.


## Recherche des missions par mots-clés (US 6)

Le champ « Mots-clés » est disponible sur l’accueil et la liste des missions. Exemple : http://localhost:6210/missions?recherche=lac%20Annecy.

La recherche porte sur le titre et la description des missions publiées. Les mots sont séparés par des espaces (y compris les espaces répétés), leur ordre et la casse n’ont pas d’importance. Tous les mots sont exigés, chacun pouvant apparaître dans l’un ou l’autre des deux champs. Ainsi, `lac Annecy` correspond à `(titre contient lac OU description contient lac) ET (titre contient Annecy OU description contient Annecy)`.

La correspondance porte sur des fragments de texte : `lac` peut aussi correspondre à un mot plus long contenant ces lettres. Les accents restent significatifs. Les caractères de regex ne sont pas interprétés ; les jokers SQL `%` et `_` sont échappés et les valeurs passent par des paramètres SQL.

La recherche se combine avec les filtres géographiques, la catégorie, l’activité, la modalité et la disponibilité. La pagination conserve les critères ; les missions restent triées par date de publication. Une recherche vide conserve le comportement habituel. La saisie est limitée à 200 caractères et un message explicite est affiché en l’absence de résultat.

Les tests `RechercheMissionTest` utilisent une base SQLite en mémoire et ne modifient pas la base partagée. Ils vérifient les deux champs, les mots multiples, la casse, les caractères spéciaux, les missions non publiées, les filtres, la pagination et le formulaire.

## Inscription d’une association (US 11)

Ouvrir http://localhost:6210/inscription/association ou utiliser le lien « Inscrire mon association ».

Le formulaire demande le numéro RNA (W suivi de 9 chiffres), les informations de l’association (nom, domaine, ville, code postal, adresse facultative), les coordonnées du représentant et un mot de passe confirmé. Le numéro RNA est saisi manuellement : son format est vérifié, sans consultation d’un registre public.

Le mot de passe doit comporter au moins 12 caractères avec une majuscule, une minuscule, un chiffre et un caractère spécial. La limite de 72 octets de bcrypt est contrôlée côté serveur. Les mots de passe et leur confirmation ne sont pas réaffichés après une erreur.

Une transaction crée le `compte`, le `lieu`, l’`association`, son `adhesion_membre` active au rôle `ADMINISTRATEUR` et la demande de validation. Par défaut, le compte et l’association restent en attente jusqu’à la décision du service diffusion. Ce rôle de membre concerne uniquement son association ; aucun administrateur de la plateforme n’est créé. Si l’administration générale a désactivé le contrôle des futures associations, l’inscription est automatiquement autorisée et le représentant est connecté à l’Espace Asso. L’e-mail du représentant n’est pas marqué comme vérifié par cette validation administrative.

Un RNA déjà enregistré ou un e-mail déjà utilisé est refusé. Un numéro RNA existant ne donne jamais accès à une association. Sous PostgreSQL, des verrous transactionnels par RNA et e-mail protègent aussi les inscriptions simultanées à travers ce formulaire, sans modifier le schéma de la base.

Les inscriptions réelles écrivent dans la base fournie au processus PHP ; avec `npm start`, il s’agit de la configuration chiffrée de développement. La migration d’administration doit avoir été appliquée avant de rouvrir les inscriptions. Les tests `InscriptionAssociationTest` vérifient le parcours sans contrôle manuel ; `AdministrationTest` vérifie le parcours contrôlé, les droits des services et les quotas. Ils utilisent SQLite en mémoire. Exécuter `php artisan test` avec `pdo_sqlite` activé.

La publication d’annonces reste gérée par les fonctionnalités de missions du projet ; cette US ajoute la création du compte et son rattachement à l’association.

## Connexion bénévole et Espace Asso (US 12)

- Formulaire : http://localhost:6210/connexion ; accès Asso présélectionné : http://localhost:6210/connexion?espace=association.
- Authentification par session Laravel sur la table `compte`, clé `idcompte`, e-mail `emailconnexion`, mot de passe `motdepassehache`.
- Le hachage est bcrypt, configuré dans `config/hashing.php`. Le modèle `Compte` hache aussi automatiquement un mot de passe affecté en clair à `motdepassehache`.
- Un compte doit avoir le statut `ACTIF` et un profil `benevole` pour ouvrir l’espace bénévole, ou une ligne `adhesion_membre` active pour ouvrir l’Espace Asso. Un compte disposant des deux profils peut choisir son espace.
- Les tableaux de bord sont protégés, y compris par accès direct à leur URL. L’Espace Asso affiche uniquement les associations dont l’utilisateur est membre actif.
- Après cinq tentatives échouées pour un même e-mail et une même IP, les nouvelles tentatives sont bloquées jusqu’à expiration du délai de 60 secondes. La connexion renouvelle la session ; la déconnexion par POST invalide la session et renouvelle le jeton CSRF.

### Préparer un compte de test

L’export fourni contient 69 comptes sans mot de passe et un seul compte avec un hash bcrypt, au statut `EN_ATTENTE`. Il ne permet donc pas de se connecter immédiatement avec un compte actif. Pour un compte de test existant et actif, définir son mot de passe avec :

```powershell
php artisan compte:mot-de-passe "adresse-du-compte@example.test"
```

Remplacer l’adresse par celle du compte choisi. La commande demande le nouveau mot de passe et sa confirmation sans les afficher. Elle écrit uniquement un hash bcrypt et ne modifie ni le statut ni les droits du compte. Cette commande agit sur la base configurée dans `.env` : utiliser une copie locale ou un compte de test autorisé.

### Vérifier la connexion

Activer `pdo_sqlite` dans le PHP utilisé pour les tests, puis exécuter `php artisan test`. Les tests `ConnexionTest` construisent une base SQLite en mémoire et ne modifient pas la base PostgreSQL. Ils couvrent les deux profils, les refus d’accès, les comptes inactifs, les mots de passe absents ou incorrects, la limitation des tentatives, les sessions, la déconnexion et la commande bcrypt.

<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

## About Laravel

Laravel is a web application framework with expressive, elegant syntax. We believe development must be an enjoyable and creative experience to be truly fulfilling. Laravel takes the pain out of development by easing common tasks used in many web projects, such as:

- [Simple, fast routing engine](https://laravel.com/docs/routing).
- [Powerful dependency injection container](https://laravel.com/docs/container).
- Multiple back-ends for [session](https://laravel.com/docs/session) and [cache](https://laravel.com/docs/cache) storage.
- Expressive, intuitive [database ORM](https://laravel.com/docs/eloquent).
- Database agnostic [schema migrations](https://laravel.com/docs/migrations).
- [Robust background job processing](https://laravel.com/docs/queues).
- [Real-time event broadcasting](https://laravel.com/docs/broadcasting).

Laravel is accessible, powerful, and provides tools required for large, robust applications.

## Learning Laravel

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework.

You may also try the [Laravel Bootcamp](https://bootcamp.laravel.com), where you will be guided through building a modern Laravel application from scratch.

If you don't feel like reading, [Laracasts](https://laracasts.com) can help. Laracasts contains thousands of video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

## Laravel Sponsors

We would like to extend our thanks to the following sponsors for funding Laravel development. If you are interested in becoming a sponsor, please visit the [Laravel Partners program](https://partners.laravel.com).

### Premium Partners

- **[Vehikl](https://vehikl.com/)**
- **[Tighten Co.](https://tighten.co)**
- **[WebReinvent](https://webreinvent.com/)**
- **[Kirschbaum Development Group](https://kirschbaumdevelopment.com)**
- **[64 Robots](https://64robots.com)**
- **[Curotec](https://www.curotec.com/services/technologies/laravel/)**
- **[Cyber-Duck](https://cyber-duck.co.uk)**
- **[DevSquad](https://devsquad.com/hire-laravel-developers)**
- **[Jump24](https://jump24.co.uk)**
- **[Redberry](https://redberry.international/laravel/)**
- **[Active Logic](https://activelogic.com)**
- **[byte5](https://byte5.de)**
- **[OP.GG](https://op.gg)**

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).
