# Configuration de développement chiffrée

Le lancement avec `npm start` lit `secrets/dev.enc.json` avec SOPS, puis transmet
les variables déchiffrées au processus PHP. Il ne recopie aucune valeur dans
`.env`. Le fichier chiffré est partagé par Git ; les clés privées restent sur
les postes des collaborateurs. Il n'y a pas de retour aux anciens accès si le
fichier ou une clé manque.

Cette branche ne fournit pas de nouveaux accès à une base. Le mot de passe qui
figurait dans le code doit être remplacé côté serveur de façon coordonnée.
Utiliser une base de développement et des données fictives, distinctes de la
production. La rotation et le nettoyage de l'historique ne sont pas exécutés par
les scripts de cette branche.

## Installation initiale sur un poste

1. Exécuter `setup.ps1` pour PHP, Node et les dépendances, comme auparavant.
   Un `.env` existant est conservé. Sa clé `APP_KEY` reste locale ; ne pas la
   régénérer après les pulls.
2. Installer [SOPS](https://github.com/getsops/sops/releases) et
   [age](https://github.com/FiloSottile/age/releases) depuis leurs distributions
   officielles. Rendre `sops` et `age-keygen` accessibles dans le PATH.
   Le test de cette branche utilise SOPS 3.13.3 et age 1.4.0 sous Windows.
3. Créer une clé **hors du dépôt**, par exemple dans PowerShell :

   ```powershell
   $keyDirectory = Join-Path $env:APPDATA 'sops/age'
   New-Item -ItemType Directory -Force -Path $keyDirectory | Out-Null
   $keyFile = Join-Path $keyDirectory 'keys.txt'
   if (Test-Path -LiteralPath $keyFile) { throw "Une clé existe déjà : ne pas l’écraser." }
   age-keygen -o $keyFile
   age-keygen -y $keyFile
   ```

   Protéger ce fichier avec les permissions du compte Windows et conserver une
   sauvegarde sécurisée. Transmettre uniquement la clé publique `age1...` au
   responsable de la configuration. La clé privée ne doit pas être partagée.
   SOPS retrouve ce chemin Windows par défaut. Pour un autre emplacement, définir
   `SOPS_AGE_KEY_FILE` vers le fichier privé, sans placer son contenu dans Git.

## Préparation du fichier partagé par un responsable

1. Copier `.sops.yaml.example` vers `.sops.yaml`, remplacer les valeurs du modèle
   par les clés **publiques** des collaborateurs autorisés et supprimer les
   entrées inutilisées. `.sops.yaml` peut être suivi par Git.
2. Chiffrer le modèle en remplaçant les deux références suivantes :

   ```powershell
   sops encrypt --age "CLE_PUBLIQUE_1,CLE_PUBLIQUE_2" --output secrets/dev.enc.json secrets/dev.example.json
   sops edit secrets/dev.enc.json
   ```

   Dans l'éditeur, renseigner la base de développement et un mot de passe long
   et aléatoire (au moins 16 octets). Garder `APP_ENV=local`. Les mots de passe
   Unicode et les caractères spéciaux sont transmis sans interpolation de shell.
   Ne pas placer le vrai mot de passe dans le modèle public. SOPS utilise un
   fichier temporaire pour l'édition ; le démarrage, lui, ne crée aucun fichier
   déchiffré. Choisir un éditeur qui ne conserve pas de copie ou sauvegarde de ce
   fichier temporaire.
3. Pour une base distante, utiliser `DB_SSLMODE=verify-full` et le certificat
   approprié. `DB_SSLROOTCERT` facultatif peut désigner une autorité de
   certification publique disponible sur chaque poste. Les chemins de certificat
   doivent être valides sur les machines concernées. Les modes moins stricts ne
   sont autorisés par le lanceur que pour localhost/127.0.0.1/::1.
4. Exécuter `npm run secrets:check`. Cette commande compare les variables
   chargées par Laravel avec celles de SOPS, sans ouvrir de connexion SQL.
5. Ajouter à Git uniquement `.sops.yaml` et `secrets/dev.enc.json`, après revue.
   Ni la clé privée ni une copie claire ne doivent être ajoutées. Le fichier
   `dev.enc.json` n'est volontairement pas ignoré : il doit pouvoir être partagé.

## Utilisation quotidienne

```powershell
git pull
npm start
```

Le serveur écoute uniquement sur `http://127.0.0.1:6210`. Le `.env` n'est pas
réécrit. Les changements de variables arrivent avec le fichier chiffré et sont
pris en compte au prochain démarrage ; redémarrer un serveur déjà lancé.
Les variables externes ont priorité sur le `.env` existant. Une ancienne
`DATABASE_URL` est neutralisée pour éviter qu'elle remplace les paramètres SOPS.
Le lanceur force aussi le mode local, le débogage désactivé et l'envoi des e-mails
dans les logs : aucun message réel n'est envoyé par ce lancement de développement.
Les logs peuvent contenir des liens de vérification ; ne pas les partager.

Un ancien cache `bootstrap/cache/config.php` provoque un refus de démarrage :
le supprimer explicitement avec `php artisan config:clear`, puis relancer.
Le lanceur ne supprime pas de fichier silencieusement et ne lance ni migration,
ni import, ni insertion de données.

```powershell
npm run secrets:check
npm start -- --port 6211
npm start -- --secrets chemin/vers/dev.enc.json
```

Si les exécutables ne sont pas dans le PATH, utiliser les variables locales
`BENEVOLT_SOPS_BINARY` et `BENEVOLT_PHP_BINARY` pour leurs chemins complets.
Sous Windows, le lanceur reconnaît aussi une installation portable de SOPS dans
`%LOCALAPPDATA%/Benevolt/Tools/sops.exe`. Pour l'essai sur ce poste, les outils
portables et une clé privée age ont été préparés hors du dépôt.
Ne pas ajouter les secrets de la base aux variables `VITE_*` : elles sont
destinées au navigateur. La compilation front-end reste séparée et ne reçoit
pas les secrets déchiffrés par ce lanceur.

## Ajout d'une variable ou d'un collaborateur

- Variable : mettre à jour le modèle, la liste autorisée dans `scripts/secrets.mjs`
  et le fichier chiffré avec `sops edit secrets/dev.enc.json`. Si c'est une
  variable Laravel supplémentaire, compléter aussi le contrôle PHP si nécessaire.
  Les collaborateurs reçoivent ces changements par pull, sans modifier `.env`.
- Collaborateur : ajouter sa clé publique à `.sops.yaml`, puis exécuter
  `sops updatekeys secrets/dev.enc.json`. Modifier seulement la liste ne met pas
  à jour les destinataires du fichier déjà chiffré.
- Départ : retirer sa clé publique et mettre à jour les destinataires. Remplacer
  aussi les secrets auxquels il avait accès : les anciennes versions du fichier
  restent déchiffrables avec son ancienne clé privée.

Un poste compromis peut lire les secrets du processus autorisé. Ce mécanisme
protège la distribution par Git, pas un ordinateur déjà compromis. Le lanceur
est réservé au développement, sans être un outil de déploiement en production.

## Tests

```powershell
npm run test:secrets
```

Les tests unitaires vérifient les refus de configuration, les caractères
spéciaux et la gestion du cache. Pour le test d'intégration avec de vrais outils :

```powershell
$env:BENEVOLT_TEST_SOPS_BINARY = 'CHEMIN_VERS_SOPS_EXE'
$env:BENEVOLT_TEST_AGE_KEYGEN = 'CHEMIN_VERS_AGE_KEYGEN_EXE'
npm run test:secrets
```

Le test crée trois clés temporaires : deux collaborateurs autorisés et un tiers.
Il chiffre des identifiants fictifs, vérifie les accès et le refus d'une
modification du fichier, charge la configuration dans PHP, puis ouvre la page
d'accueil sur un port local libre. Il vérifie que `.env` reste identique.
Le serveur utilise un compte fictif et un port PostgreSQL local inutilisable,
sans identifiant de production. Les clés temporaires sont supprimées à la fin.
Sans les deux chemins d'outils, le test réel est explicitement marqué ignoré.

Pour les tests Laravel métier : `php artisan test`. La suite utilise SQLite en
mémoire grâce à `phpunit.xml`, sans accès à la base partagée. L'extension PHP
`pdo_sqlite` doit être activée ; `setup.ps1` l'inclut désormais.

## Vérification de cette branche

Les 19 tests du mécanisme, y compris le test avec SOPS et age réels, ont réussi
sous Windows. La suite Laravel a donné 81 réussites sur 82. L'échec restant a
aussi été reproduit sur le commit de départ `f2fea43` : le profil bénévole
appelle `format()` sur une date qui est encore une chaîne dans
`resources/views/benevole/compte.blade.php`. Ce défaut métier préexistant est
indépendant du chargement des secrets et reste à corriger séparément.


## Essai après clonage sur ce poste

Pour cette démonstration locale, `secrets/dev.enc.json` contient les paramètres
existants de la base, chiffrés pour la clé publique de ce poste. La clé privée
reste dans `%APPDATA%/sops/age/keys.txt`, hors du dépôt. Les valeurs réelles n'ont
été ni affichées ni écrites dans un fichier de configuration clair.

La récupération a été vérifiée en mémoire, sans connexion à PostgreSQL. Pour
rejouer le parcours depuis un clone sans dépendances ni `.env` :

```powershell
npm.cmd run download
npm.cmd run secrets:check
```

La première commande installe les dépendances et crée une clé Laravel locale,
comme pour une première installation. La seconde récupère les valeurs chiffrées
et vérifie leur prise en compte par Laravel sans ouvrir la base. Le `.env` ne
reçoit pas le mot de passe de la base. Après cette première installation, un
nouveau pull ne nécessite pas de refaire cette configuration.

`BENEVOLT_ALLOW_LEGACY_DB=true` est une option explicite du fichier chiffré pour
cet essai : elle autorise les paramètres existants malgré un mot de passe court
et un mode TLS historique. Les contrôles normaux restent actifs sans cette
option. Cela ne renforce pas ces accès et ne nettoie pas l'historique Git.

Le lancement optionnel `npm.cmd start` utilise ces mêmes accès existants et
active les fonctionnalités normales du site : les actions métier peuvent écrire
dans la base. Pour vérifier uniquement la distribution des secrets, rester sur
`secrets:check`. Aucun accès SQL n'est nécessaire pour cette vérification.

Un autre collaborateur ne récupère pas sa clé privée en clonant : il doit faire
l'installation initiale, créer sa propre clé et fournir sa clé publique pour
être ajouté aux destinataires du fichier partagé.
