# E-mails de recette

## Une boîte, plusieurs comptes de test

Gmail accepte des variantes de l’adresse avec un suffixe `+role`. Par exemple,
`adresse+benevole@gmail.com` et `adresse+association@gmail.com` arrivent dans
la boîte `adresse@gmail.com`. Les alias de réception ne nécessitent pas la
création de nouveaux comptes Google. [Documentation Google](https://support.google.com/a/users/answer/9282734).

L’application conserve ces variantes comme identifiants distincts. Les sept
comptes de démonstration utilisent les suffixes `benevole`, `association`, `admin`,
`engagement`, `diffusion`, `juridique` et `comptabilite`. Leurs mots de passe et
droits ne sont pas modifiés par le changement d’adresse. Les comptes de
démonstration étant déjà validés, utiliser une nouvelle variante, par exemple
`+inscription1`, pour tester le parcours complet d’une nouvelle inscription.

## Tester uniquement la confirmation bénévole sous Windows

Quand le transport est `log` et qu’aucun destinataire de recette global n’est
défini, un profil local facultatif permet de tester une seule adresse. Les
identifiants sont chiffrés par Windows pour l’utilisateur courant. Le fichier
`%LOCALAPPDATA%\Benevolt\confirmation.json` contient aussi l’adresse autorisée
en clair. Ne pas le partager. Supprimer ce fichier pour désactiver le profil
et révoquer le mot de passe d’application chez Google si besoin.

Seul le lien de confirmation pour cette adresse emprunte Gmail en TLS sur le
port 465. Les autres messages restent dans le journal. Le mode de recette
global décrit ci-dessous reste prioritaire. Ouvrir le lien sur le PC qui fait
tourner Benevolt dans l’heure qui suit. La page de connexion permet de demander
un nouveau lien sans réinscription, au maximum une fois par minute par adresse.

## Activer l’envoi réel pour la boîte de recette du groupe

Sans paramètres SMTP chiffrés, `npm start` conserve le transport `log` : les
messages sont écrits localement et ne sont pas envoyés à Gmail. L’existence
des alias ne configure pas à elle seule le serveur d’envoi.

Le responsable du compte Google doit fournir un mot de passe d’application,
créé depuis son propre compte. Les étapes de connexion et de sécurité Google
sont réalisées par son propriétaire. Le mot de passe principal du compte Google
n’est pas utilisé dans l’application.

Les variables suivantes peuvent être ajoutées à `secrets/dev.age`, en suivant
la procédure du [guide des secrets](secrets.md). Aucun secret SMTP n’est à ajouter
au code ou au `.env`.

| Variable | Valeur de recette |
| --- | --- |
| `MAIL_MAILER` | `smtp` |
| `MAIL_HOST` | `smtp.gmail.com` |
| `MAIL_PORT` | `587` |
| `MAIL_ENCRYPTION` | `tls` |
| `MAIL_USERNAME` | Adresse Gmail principale du groupe, sans suffixe. |
| `MAIL_PASSWORD` | Mot de passe d’application Google de 16 lettres, sans espaces. |
| `MAIL_FROM_ADDRESS` | Même adresse que `MAIL_USERNAME`. |
| `MAIL_FROM_NAME` | Nom d’expéditeur, par exemple `Benevolt - Recette`. |
| `MAIL_TEST_RECIPIENT` | Même adresse Gmail principale, destinataire de tous les tests. |

La configuration refuse un autre serveur, l’absence de TLS, une URL de
transport alternative ou un destinataire différent du compte de recette.
Le lanceur neutralise aussi une ancienne `MAIL_URL` présente sur le poste.

En environnement local, les e-mails sont adressés à `MAIL_TEST_RECIPIENT`.
Les destinataires initiaux, copies et copies cachées sont remplacés ou retirés
avant l’envoi, y compris pour un mailer explicitement nommé. Une décision
concernant un compte existant ne déclenche donc pas un envoi vers sa véritable
boîte pendant cette recette. Ce mode reste réservé au développement.

## Tester

Après configuration, arrêter et relancer l’application pour recharger le fichier
chiffré. Depuis la racine du projet :

```powershell
npm.cmd run secrets:check
npm.cmd run mail:test
```

La première commande ne contacte aucun serveur SMTP. La seconde envoie un
seul message technique au destinataire de recette. Elle refuse de fonctionner
sans configuration de recette cohérente. Un message accepté par le serveur SMTP
ne prouve pas sa présence dans la boîte de réception : vérifier également Gmail
et les indésirables.

Les tests automatisés utilisent un transport mémoire et n’envoient aucun mail :

```powershell
npm.cmd run test:secrets
php artisan test --filter=MailRecetteTest
```
