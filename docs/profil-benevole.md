# Compléter le profil bénévole — US 14

Référence : sujet Benevolt, II.1.1 pages 5–6 ; consultation par les associations, II.2.3 page 15 ; protection des coordonnées, IV page 24.

## Parcours bénévole

Depuis « Mon espace bénévole », ouvrir « Compléter mon profil ». Le formulaire permet d’enregistrer une photo JPEG/PNG de 2 Mo maximum, un téléphone français, une adresse (rue, ville, code postal), une présentation, les motivations, plusieurs domaines et activités, ainsi que les six combinaisons journée/soirée × semaine/week-end/vacances.

L’autocomplétion utilise le géocodage IGN ; la saisie manuelle reste possible en cas d’indisponibilité du service. Modifier la rue, la ville ou le code postal efface les anciennes coordonnées GPS. Le serveur contrôle les deux coordonnées ensemble et leurs plages, mais ne certifie pas la véracité d’une adresse saisie manuellement.

Les champs restent facultatifs. Le pourcentage repose sur huit rubriques de même poids : photo exploitable, adresse complète, téléphone, présentation, motivations, au moins un domaine, au moins une activité, au moins une disponibilité. Le sujet impose le taux sans préciser de pondération ; ce choix est une règle de conception. Le pourcentage est arrondi à l’entier, sans stockage redondant, et apparaît dans le profil et le tableau de bord. Chaque rubrique manquante renvoie vers le bon champ. Être indisponible n’abaisse pas le taux : cela règle séparément la visibilité.

Décocher « Je suis disponible pour de nouvelles missions », puis enregistrer, retire le profil de la communauté et des suggestions. Son URL associative renvoie également 404. La réactivation rétablit l’accès si le compte est actif. Les anciennes conversations et engagements ne sont pas supprimés.

## Parcours associatif

Une association vérifiée dispose du bouton « Trouver des bénévoles » sur son tableau de bord. L’accès exige un compte actif, une adhésion active et un rôle propriétaire, administrateur ou référent de la structure consultée.

La communauté est paginée et filtrable par ville exacte ou code postal, domaine, activité et disponibilités. Lorsque journée et jours sont précisés, ils doivent correspondre à la même disponibilité. Le bandeau « Nouveau bénévole » identifie les inscriptions du dernier mois.

Dans « Gérer mes missions », le bouton « Bénévoles suggérés » retient les profils dont une activité correspond à l’annonce et dont la commune correspond à un lieu de la mission. Sans offre localisée, le siège sert de référence, comme pour le détail d’annonce existant. Les missions à distance n’imposent pas de commune. Sans activité renseignée sur la mission, aucune correspondance n’est inventée.

Les fiches affichent la photo, le prénom et l’initiale du nom, la commune, la présentation, les motivations, les envies et les disponibilités. Les requêtes destinées aux vues ne chargent ni téléphone, ni e-mail, ni rue, ni coordonnées GPS.

Ce parcours couvre la consultation nécessaire à l’US 14. Il n’ajoute pas de prise de contact : les quotas quotidiens de contacts, favoris, filtres d’âge/distance et échanges relèvent des autres stories de recrutement. Aucun bouton ne contourne ces restrictions.

## Sauvegarde et protection des lieux

La nouvelle migration additive doit être appliquée **avant** d’utiliser cette version :

```powershell
npm.cmd run artisan -- migrate --path=database/migrations/2026_12_10_000004_protect_volunteer_locations.php
```

Elle ajoute `lieu.adresse_benevole_privee`, initialement faux, sans réécrire les adresses ou les rattachements existants. Un nouvel enregistrement du profil crée son propre lieu privé si son lieu précédent est public, partagé ou différent ; il ne réutilise jamais l’adresse d’un autre bénévole ou d’une structure sur le seul critère ville/code postal. Un lieu privé inchangé est réutilisé. Effacer l’adresse détache le lieu. Les anciens lieux sont conservés pour ne pas supprimer un historique ou un rattachement partagé ; leur classification passée n’est pas devinée.

Les lieux privés sont exclus des listes de villes de la recherche publique, des références géographiques publiques et du sélecteur de lieu des missions. Une requête de création d’annonce ne peut pas forcer leur identifiant. Le retour arrière de la migration est refusé si des lieux privés existent, y compris détachés, pour ne pas les rendre publics.

Les sélections en double sont dédoublonnées. Après une erreur, les cases volontairement décochées restent décochées dans le formulaire, sans écriture partielle en base.

Le profil est verrouillé sous son compte pendant l’enregistrement. La nouvelle photo est supprimée en cas d’échec SQL. L’ancienne n’est nettoyée qu’après validation de la transaction et seulement si aucun autre profil ne la référence. Une suppression de photo est proposée. Les fichiers restent sur le disque public existant : l’URL d’un fichier n’est pas un mécanisme d’autorisation ; les liens externes restent sous le contrôle de leur hébergeur. La protection de visibilité concerne les pages et résultats du profil.

## Recette

1. Utiliser un bénévole actif et enregistrer tous les champs ; recharger le profil et vérifier le taux, la photo, les choix et l’adresse.
2. Se connecter avec un référent/administrateur d’une association vérifiée ; rechercher ce bénévole avec ses critères et ouvrir sa fiche. Les coordonnées privées ne doivent pas apparaître.
3. Rendre le bénévole indisponible ; relancer la recherche, les suggestions et l’ancienne URL de fiche : le profil doit disparaître. Le rendre disponible et vérifier son retour.
4. Vider la localisation et les choix ; enregistrer et recharger pour vérifier leur effacement.
5. Vérifier les refus avec un compte suspendu, un membre non habilité ou une autre association.

Tests automatisés : `php vendor/phpunit/phpunit/phpunit --filter ProfilBenevoleTest` ; PostgreSQL local isolé : `php tests/Postgres/validation_profil.php` avec les variables `BENEVOLT_TEST_PG_*` du guide d’administration. Les tests PostgreSQL ne se connectent jamais à la base partagée et annulent leur schéma temporaire.
