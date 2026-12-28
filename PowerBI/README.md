# Benevolt · Tableau de bord de direction

**[Ouvrir le rapport autonome](Benevolt_BI.pbix)** pour consulter les quatre pages hors ligne. Les données du 28 décembre 2026 sont intégrées. Les filtres, sélections et calculs s'exécutent sur le PC.

## Vérification des user stories

| US | Lecture du rapport | Contrôle du 28 décembre 2026 |
| --- | --- | --- |
| 59 · Missions | Comparer les domaines par ordre croissant, puis croiser les missions publiées avec les activités. | 62 missions distinctes dans 10 domaines. Humanitaire, Santé, Solidarité et insertion, Sport et Vivre ensemble ont chacun 3 missions. Aucune activité n'est précisée pour 4 missions. |
| 60 · Suivi mensuel | Comparer les engagements créés et les participations validées sur 12 mois calendaires, mois en cours inclus. | De janvier à septembre, les deux séries valent zéro. Octobre compte 60 mises en relation et 10 validations, novembre 6 et 0, décembre 17 et 1 au 28 du mois. Total de 83 et 11. |
| 61 · Territoires | Croiser les domaines et les départements sur tout l'historique disponible. Sélectionner une barre mensuelle pour isoler un mois. | 11 participations validées, dont une par département dans 10 départements identifiés et une sans département. Les départements connus sont à égalité. |
| 62 · Revenus | Lire les contrats et le CA par formule, département et ville. Sélectionner une formule pour filtrer les territoires, puis cliquer de nouveau pour annuler. | 16 contrats, tous actifs. Basique regroupe 6 contrats et 195 € encaissés, Confort 5 et 495 €, Découverte 5 et 0 €. Annecy totalise 3 contrats et 99 €. |

### Règles de calcul

- Le domaine provient de l'association. Une mission peut avoir plusieurs activités. Le décompte distinct évite les doublons dans les totaux. La matrice conserve les domaines à zéro.
- Une mise en relation correspond à un engagement, inscriptions comprises. L'axe temporel utilise la date de création pour l'engagement et la date de validation pour la participation. Le ratio de 13,3 % compare deux volumes et ne suit pas une cohorte.
- La fenêtre de l'US 60 se termine à la date d'extraction. L'US 61 conserve aussi les mois plus anciens. Le département provient du lieu de l'offre, ou du siège quand l'offre n'a pas de lieu.
- Pour les abonnements, le territoire est celui du siège. Le CA de 690 € additionne les paiements au statut `VALIDE`. Les 729 € correspondent aux tarifs annuels cumulés des contrats actifs. Les contrats et les paiements sont agrégés séparément.

## Statistiques dans le site

Avec un compte actif du service Administration générale, ouvrir **Administration → Statistiques**. Les onglets [Missions](http://localhost:6210/administration/statistiques#missions), [Mises en relation](http://localhost:6210/administration/statistiques#relations), [Participations](http://localhost:6210/administration/statistiques#participations) et [Abonnements et CA](http://localhost:6210/administration/statistiques#abonnements) reprennent le rapport dans Laravel. La page et ses données exigent les mêmes droits. Aucun fichier PBIX ni identifiant SQL n'est envoyé au navigateur.

Le site réutilise [la requête PostgreSQL du rapport](instantane.sql) et [la préparation des données](../public/js/statistiques-modele.js). La lecture est limitée à 30 secondes. Le cache Laravel partage chaque extraction pendant cinq minutes sur ce poste. Les filtres fonctionnent dans le navigateur. Un onglet masqué attend son retour à l'écran pour vérifier la fraîcheur des données. Si une lecture échoue, l'heure des derniers chiffres reste affichée et le site réessaie après une minute.

## Actualisation automatique dans Desktop

Sur ce PC, démarrer le site avec `npm start` et la phrase de passe habituelle, puis ouvrir directement `PowerBI/.local/Benevolt_Local.pbix`. Le site fonctionne aussi quand Desktop est fermé.

Sur Windows, le lanceur détecte la copie locale à son démarrage et lance [le suivi](suivi.mjs) pour la durée de la session. Il cherche la fenêtre toutes les minutes. À l'ouverture du rapport puis à l'expiration du cache, il consulte les statistiques via la commande Laravel `benevolt:statistiques`. À la première lecture et lorsque les données changent, il renouvelle le JSON et [déclenche Actualiser](actualiser-desktop.ps1) dans le ruban de cette fenêtre. Il ne valide aucune boîte de dialogue et n'enregistre pas le PBIX. Le fichier autonome `Benevolt_BI.pbix` reste figé.

Le [mode Import](https://learn.microsoft.com/fr-fr/power-bi/create-reports/desktop-automatic-page-refresh) nécessite ici une automatisation locale. Laisser le ruban Accueil accessible, vérifier les erreurs éventuelles dans Desktop et dans le terminal. En cas de changement du ruban ou de blocage PowerShell, utiliser la procédure manuelle ci-dessous. Sur un nouveau poste, créer la copie locale avant de relancer `npm start`.

## Mise à jour manuelle de secours sans SSH

**Sur le PC équipé**, double-cliquer sur [Actualiser.cmd](Actualiser.cmd), saisir la phrase de passe du projet, puis ouvrir `.local/Benevolt_Local.pbix` et cliquer sur **Accueil → Actualiser**. Enregistrer pour conserver les nouveaux chiffres. Le fichier autonome de diffusion reste inchangé.

**Sur une autre machine**, installer Node.js, age et psql avec la [configuration chiffrée du dépôt](../docs/secrets.md). Le script cherche psql dans le dossier standard de PostgreSQL 18 sur Windows ou dans le PATH. La variable `PSQL` peut aussi indiquer son chemin. Depuis la racine du dépôt, exécuter la commande suivante.

```powershell
node PowerBI/actualiser.mjs --local
```

La première exécution crée `PowerBI/.local/Benevolt_Local.pbip`. L'ouvrir dans Power BI Desktop, cliquer sur **Actualiser**, puis enregistrer sous `Benevolt_Local.pbix` dans le même dossier. Les exécutions suivantes remplacent uniquement le fichier statistique après les contrôles. Le projet local contient un chemin propre au PC. En cas de déplacement ou de nouvelle version du modèle, renommer le dossier `.local` pour garder une sauvegarde et recréer la copie locale.

### Charge et sécurité

Le [script](actualiser.mjs) lance une seule [requête statistique](instantane.sql) dans une transaction PostgreSQL en lecture seule. La requête est limitée à 30 secondes. Aucun service permanent, tunnel, montage SSHFS ou changement de schéma n'est nécessaire. Les 11 tables Power Query lisent ensuite le même fichier JSON local. Le bouton **Actualiser** de Desktop seul ne contacte jamais PostgreSQL.

Le script impose au minimum TLS avec `sslmode=require` et conserve les modes plus stricts configurés. Le serveur a présenté un certificat autosigné non reconnu sur ce PC. Le chiffrement seul ne garantit pas son identité. Pour la valider, obtenir auprès de l'IUT le certificat de confiance et le nom de serveur correspondant, puis utiliser `verify-full` avec `DB_SSLROOTCERT`. Voir la [documentation PostgreSQL](https://www.postgresql.org/docs/current/libpq-ssl.html).

Le [connecteur PostgreSQL natif de Power BI](https://learn.microsoft.com/fr-fr/power-query/connectors/postgresql) permet aussi un import direct si l'IUT l'autorise et si Windows reconnaît le certificat. Le mode [Import](https://learn.microsoft.com/fr-fr/power-bi/connect-data/desktop-directquery-about) limite les appels à la source aux actualisations. Le rapport livré n'utilise pas DirectQuery.

## Maintenance de la version autonome

Le [projet PBIP](Benevolt_BI.pbip) est modifiable avec ses deux dossiers voisins. Depuis la racine du dépôt, exécuter `node PowerBI/actualiser.mjs` sans option pour renouveler les valeurs intégrées aux tables M. Ouvrir le PBIP, cliquer sur **Accueil → Actualiser** puis enregistrer sous **Benevolt_BI.pbix**. Le PBIX autonome peut être déplacé seul.

Cinq tables de faits partagent six dimensions avec onze relations à sens unique. Les tables ne contiennent ni coordonnées individuelles, ni identifiants de bénévoles, ni références de paiement. La clé des missions est locale à chaque extraction. Les [noms de départements](departements.json) sont issus du [référentiel géographique de l'État](https://geo.api.gouv.fr/departements?fields=nom,code) et sont lus hors ligne.

Lancer `node --test PowerBI/actualiser.test.mjs` pour vérifier la préparation des données sans accès à la base. Pour contrôler le rapport dans Desktop, comparer les résultats des quatre pages aux agrégats de la même extraction. Les chiffres ci-dessus décrivent l'instantané du 28 décembre 2026.
