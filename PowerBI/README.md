# Benevolt · Statistiques hors ligne

Ouvrir **[Benevolt_BI.pbix](Benevolt_BI.pbix)** dans Power BI Desktop. Les données du 28 décembre 2026 sont incluses. Aucun serveur, compte Microsoft ou mot de passe n'est nécessaire pour lire le rapport.

Le [projet PBIP](Benevolt_BI.pbip) sert à modifier le rapport. Conserver les dossiers voisins `.Report` et `.SemanticModel`. Au premier chargement, cliquer sur **Accueil → Actualiser** pour calculer les tables locales. L'actualisation dans Desktop relit uniquement les valeurs intégrées au modèle.

## Périmètre et contrôles au 28 décembre 2026

| Page | Résultat et règle de calcul |
| --- | --- |
| 59 · Missions | 62 missions publiées dans 10 domaines. Chaque mission compte une seule fois dans le total, même si plusieurs activités lui sont associées. Quatre missions publiées n'ont aucune activité renseignée. |
| 60 · Suivi mensuel | 83 engagements, inscriptions comprises, et 11 participations validées. Les mois correspondent respectivement à la création et à la validation. Le ratio de 13,3 % compare les volumes de la période et ne suit pas une cohorte. |
| 61 · Participations | 11 validations du 29 décembre 2025 au 28 décembre 2026 inclus. Le département provient du lieu de l'offre, ou du siège si l'offre n'a pas de lieu. Une validation a un département inconnu. |
| 62 · Abonnements | 16 contrats au statut ACTIF, soit 729 € au tarif annuel cumulé. Le CA encaissé de 690 € additionne uniquement les paiements validés (statut `VALIDE`), indépendamment du statut actuel du contrat. Le territoire est celui du siège. |
| 63 · Candidatures | 35 candidatures dont 6 au statut `ACCEPTEE` et 1 au statut `PARTICIPATION_VALIDEE`, soit 7 sur 35 (20 %). Les 48 engagements sans candidature sont exclus du dénominateur. Les 3 archives ne sont pas assimilées à des refus. Aucune candidature ne porte le statut `REFUSEE`. |

Le taux de la page 63 utilise les candidatures comme indicateur des sollicitations. La base ne distingue pas ici les invitations initiées par les associations. Le passage à une participation validée est compté comme une issue positive.

## Modèle

Cinq tables de faits partagent six dimensions, avec onze relations à sens unique de la dimension vers les faits. Chaque clé de dimension est contrôlée avant écriture.

- Missions contient une ligne par paire mission–activité et une clé de mission locale à l'extraction. Le calcul utilise un décompte distinct.
- Relations regroupe les engagements par mois, domaine et statut de candidature. Validations regroupe les participations par mois, domaine, département et appartenance aux douze derniers mois à la date d'extraction.
- Abonnements et Paiements sont agrégés séparément par formule et territoire pour éviter de multiplier les contrats par le nombre de paiements.
- Les dimensions sont Domaine, Activite, Periode, Departement, Formule et Territoire. Les départements des participations et les territoires des sièges ont des rôles différents.

Les données sont intégrées dans les expressions Power Query M `#table`. L'extrait statistique exclut les noms des personnes, coordonnées, identifiants de bénévoles, références de paiement et secrets de connexion.

## Renouveler la copie

1. Fermer le projet dans Desktop. Utiliser Node.js, age et psql avec la [configuration chiffrée du dépôt](../docs/secrets.md). Si psql est absent du PATH, définir `$env:PSQL = 'C:\Program Files\PostgreSQL\18\bin\psql.exe'` dans PowerShell.
2. Depuis la racine du dépôt, exécuter `node PowerBI/actualiser.mjs` et saisir la phrase de passe dans le terminal. La [requête](instantane.sql) s'exécute dans une transaction PostgreSQL en lecture seule. Elle n'installe aucune vue. Le script contrôle les totaux et régénère les tables TMDL.
3. Ouvrir le PBIP et cliquer sur **Accueil → Actualiser**. Vérifier les chiffres imprimés par le script dans l'ordre missions, engagements, validations, contrats actifs, encaissements et candidatures.
4. Utiliser **Fichier → Enregistrer sous → Parcourir cet appareil** et choisir le format Power BI (.pbix). Mettre à jour le fichier de diffusion et les résultats datés de ce guide ensemble.

## Accès direct éventuel

Le connecteur natif **Base de données PostgreSQL** de Desktop permet l'import ou DirectQuery. Pour utiliser un tunnel SSH, il faut un accès autorisé à l'hôte PostgreSQL. Exemple à adapter si PostgreSQL écoute sur le port 5432 de cet hôte.

```powershell
ssh -N -o ExitOnForwardFailure=yes -L 127.0.0.1:15432:127.0.0.1:5432 utilisateur@serveur
```

Dans une copie du projet destinée aux données en ligne, indiquer `127.0.0.1:15432` et la base cible au connecteur, avec un rôle de lecture. Garder le tunnel ouvert pendant les requêtes. Le tunnel protège le trajet jusqu'à l'hôte SSH. Si le serveur PostgreSQL est sur une autre machine, protéger aussi le dernier trajet. Ne pas désactiver le chiffrement sur un réseau public.

Références — [Connecteur PostgreSQL de Power Query](https://learn.microsoft.com/fr-fr/power-query/connectors/postgresql) et [tunnels SSH pour PostgreSQL](https://www.postgresql.org/docs/current/ssh-tunnels.html).
