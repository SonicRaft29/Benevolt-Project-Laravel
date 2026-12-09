# Configuration chiffrée par mot de passe

Le fichier `secrets/dev.age` contient les paramètres de connexion chiffrés.
Il est suivi par Git. Le mot de passe de déchiffrement ne figure ni dans le code,
ni dans un fichier du dépôt, ni dans les arguments des commandes.
Aucune clé privée n'est nécessaire sur les postes.

## Première installation sur un PC Windows

Depuis le dossier du projet, avec Node.js et npm installés :

```powershell
npm.cmd run setup
npm.cmd run secrets:check
```

La commande `setup` remplace `download`. Si Node.js et npm sont absents, lancer
d’abord le script directement : il installe aussi Node.js LTS avec WinGet.

```powershell
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\setup.ps1
```

Le script installe les dépendances et age si nécessaire, puis crée le `.env`
initial avec une clé Laravel locale si ce fichier n'existe pas. Un `.env` déjà
présent est conservé ; seule une clé Laravel manquante est générée. La commande
`npm.cmd run secrets:check` demande `Enter passphrase:` dans le
terminal. Saisir le mot de passe partagé par l'équipe puis Entrée : la saisie
n'est pas affichée.

Le résultat attendu est :

```text
Configuration chiffrée chargée et vérifiée, sans connexion à la base.
```

Cette commande confirme que Laravel utilise les paramètres déchiffrés. Elle
n'ouvre aucune connexion SQL et ne modifie aucune donnée.

## Après les prochains pulls

```powershell
git pull
npm.cmd start
```

Saisir de nouveau le mot de passe dans le terminal. La configuration est
récupérée depuis le fichier reçu par Git et transmise directement au processus
PHP. Aucun mot de passe de base n'est recopié dans `.env`. Pour prendre en compte
une configuration reçue pendant que le serveur tourne, arrêter et relancer ce
serveur. Le mot de passe est demandé à chaque lancement, sans mémorisation.

Le serveur écoute sur `http://127.0.0.1:6210`. Il s'agit d'un lancement de
développement : débogage désactivé et e-mails dirigés vers les logs par défaut.
Une configuration SMTP Gmail de recette peut être fournie dans le même fichier
chiffré, avec un destinataire unique obligatoire. Voir [le guide e-mail](emails-recette.md).
La compilation front-end ne reçoit pas les secrets du lanceur.

L'installation Windows reconnaît age dans le PATH ou dans
`%LOCALAPPDATA%/Benevolt/Tools/age.exe`. Sur un autre système, installer age depuis
sa distribution officielle. Un chemin particulier peut être indiqué avec
`BENEVOLT_AGE_BINARY`. `BENEVOLT_PHP_BINARY` permet aussi de choisir PHP.
Ces variables désignent des exécutables, pas des mots de passe.

## Mise à jour des paramètres par un responsable

Préparer les nouvelles valeurs dans un fichier JSON UTF-8 privé, par exemple
`secrets/dev.plain.json` (ignoré par Git), en suivant les noms du modèle
`secrets/dev.example.json`, puis lancer :

```powershell
npm.cmd run secrets:encrypt -- secrets/dev.plain.json
```

age demande le mot de passe souhaité et sa confirmation. Ne pas laisser la saisie
vide si l'équipe souhaite conserver son mot de passe existant. Après succès,
supprimer la copie claire et ajouter uniquement `secrets/dev.age` au commit.
Ne jamais ajouter le JSON clair ni inscrire le mot de passe dans la commande.
Les collaborateurs recevront la configuration au prochain pull.

Pour changer uniquement le mot de passe de chiffrement, sans créer de fichier
clair :

```powershell
npm.cmd run secrets:password
```

Saisir l'ancien mot de passe, puis le nouveau et sa confirmation. Le fichier
chiffré existant n'est remplacé qu'après réussite du chiffrement. Communiquer
le nouveau mot de passe hors de Git et publier le nouveau `secrets/dev.age`.
Les anciennes versions restent déchiffrables avec leurs anciens mots de passe.

## Points propres à cet essai

Le fichier chiffré conserve les accès existants. L'option explicite
`BENEVOLT_ALLOW_LEGACY_DB=true` autorise leur mot de passe court et leur mode TLS
historique. Le chiffrement du fichier ne renforce pas ces paramètres du serveur.
La vérification ne contacte pas la base, mais les actions métier du site lancé
avec `npm start` peuvent écrire dans la base configurée.

Le nettoyage de l'ancien historique Git et le remplacement des accès exposés
ne sont pas réalisés par ce mécanisme. Les fichiers SOPS et les listes de clés
publiques ne sont plus utilisés dans cette version. Une ancienne clé privée
présente sur le poste n'est ni lue ni nécessaire au démarrage.

Un cache `bootstrap/cache/config.php` existant provoque un refus de démarrage :
exécuter explicitement `php artisan config:clear` avant de relancer. Le lanceur
ne lance ni migration ni import automatiquement.

## Vérifications

```powershell
npm.cmd run test:secrets
```

Les tests automatisés contrôlent les variables acceptées, les fichiers de
configuration refusés et la gestion du cache. Les essais interactifs ont
également vérifié le bon mot de passe sans clé privée, le refus d'un mauvais
mot de passe et celui d'un fichier chiffré altéré, sans accès SQL.
