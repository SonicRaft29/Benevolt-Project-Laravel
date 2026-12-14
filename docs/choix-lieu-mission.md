# Choisir un lieu, consulter ses créneaux et ses places — US 8

Référence : sujet Benevolt, pages 4 et 8–9 pour la consultation publique et le choix d’une offre ; pages 13–14 pour la création du calendrier ; pages 17–18 pour les limites des formules.

## Écarts trouvés et corrigés

- Deux lieux de la même ville portaient le même libellé : les boutons indiquent maintenant la rue et le code postal. Le lieu sélectionné est clairement identifié et son adresse est rappelée au-dessus du calendrier.
- Un paramètre de lieu étranger à la mission était silencieusement ignoré : il est désormais refusé. Un lieu unique est présélectionné ; plusieurs lieux demandent un choix explicite. Une adresse bénévole privée ne peut pas devenir un lieu de mission.
- Le badge du dernier inscrit disparaissait lorsque son inscription remplissait le créneau : il reste visible, même lorsque le créneau affiche « Complet · 0 place restante ».
- Une capacité absente était interprétée comme illimitée : elle apparaît désormais comme « Nombre de places non précisé ». Une inscription directe est alors refusée tant que la capacité n’est pas renseignée.
- Une candidature pouvait être rattachée à la première offre de la mission, indépendamment du choix effectué : elle conserve maintenant le couple lieu–créneau sélectionné. Sans choix suffisamment précis, aucune candidature n’est créée. Le doublon est contrôlé par offre ; une candidature sur un lieu ne bloque pas une autre offre de la même mission.
- Une offre ponctuelle sans créneau produisait une liste vide sans explication : seuls les créneaux valides de cette mission sont affichés, avec un état explicite lorsque l’offre est incomplète. Les missions régulières restent décrites par leur durée et leur fréquence, sans inventer de calendrier.
- Le formulaire de création ne proposait qu’un lieu et ne demandait un calendrier qu’en cas d’inscription directe : plusieurs lieux sont maintenant possibles et toute mission ponctuelle doit préciser ses dates et horaires.

## Règles du parcours

Un visiteur peut ouvrir une mission publiée d’une association vérifiée, choisir son lieu et lire le calendrier sans compte. Seule l’action de s’inscrire ou de candidater exige un compte bénévole actif.

Les places restantes sont calculées **par offre**, c’est-à-dire par couple lieu–créneau : capacité moins inscriptions `CONFIRMEE`, avec un minimum de zéro. Une inscription annulée ne consomme plus de place ; une simple candidature ne réserve pas de place automatiquement. Deux lieux peuvent partager un même créneau tout en conservant des capacités et des inscriptions indépendantes.

Le nombre affiché est actualisé à chaque chargement de la page. L’inscription est recontrôlée sous verrou de l’offre : mission et créneau doivent correspondre, le lieu transmis doit être cohérent, le créneau ne doit pas avoir commencé, la capacité doit être connue et une place doit encore être disponible. Les données ne sont pas modifiées par une simple consultation.

Les dates de début et de fin sont affichées, y compris si un créneau se termine le lendemain. Les états complet, terminé et capacité non renseignée sont distincts. À distance, aucun lieu physique n’est demandé ; les créneaux restent consultables. Les comptes d’association ou de personnel sans accès bénévole actif ne reçoivent pas de bouton d’inscription utilisable.

## Création dans plusieurs lieux

Le lieu principal reste dans le sélecteur habituel. « Ajouter d’autres lieux » permet d’en choisir d’autres. Les doublons sont retirés. Le calendrier saisi est appliqué à chaque lieu choisi, avec la capacité du créneau pour **chacun** de ces lieux ; le texte du formulaire l’explicite. Ainsi, deux lieux et deux créneaux créent quatre offres, sans créer quatre annonces ni mutualiser leurs places.

Les missions régulières créent une offre sans créneau par lieu. Les missions à distance conservent uniquement des offres sans lieu. La formule Découverte refuse toute offre hors siège lors de la soumission ; Basique et Confort autorisent les autres lieux publics. Les brouillons et les quotas d’annonces gardent leur fonctionnement existant. Les lieux et créneaux d’une annonce déjà créée ne sont pas réécrits par le formulaire de modification, afin de préserver ses engagements.

## Recette

1. Préparer une mission ponctuelle publiée avec deux lieux et plusieurs créneaux, éventuellement deux adresses dans la même ville. Utiliser une association vérifiée et une formule autorisant ces lieux.
2. Se déconnecter, ouvrir la mission et choisir chaque lieu. Seuls ses créneaux doivent apparaître, avec les compteurs correspondants.
3. Confirmer une inscription sur une offre ; recharger les deux lieux. Seul le compteur de l’offre réservée diminue. Annuler l’inscription dans une fixture de test et vérifier que la place redevient disponible.
4. Réserver la dernière place : le compteur indique zéro et l’inscrit conserve son badge. Une nouvelle inscription est refusée.
5. Vérifier un créneau terminé, une capacité inconnue, une mission régulière et une mission à distance. Vérifier aussi les refus de lieu étranger et de couple lieu–créneau incohérent.
6. Sur une mission sans inscription directe, envoyer une candidature depuis le second lieu et vérifier son `idoffremission`, puis contrôler le refus d’un doublon sur cette offre.

Tests fonctionnels : `php vendor/phpunit/phpunit/phpunit --filter ChoixLieuMissionTest`. Le test `php tests/Postgres/validation_lieux.php` utilise exclusivement un PostgreSQL local et annule son schéma temporaire ; il vérifie les requêtes de consultation, les compteurs, les annulations et les refus d’inscription sous verrou. Ce test n’est pas un essai de charge ou de concurrence à deux processus. Les paramètres `BENEVOLT_TEST_PG_*` sont décrits dans le guide d’administration.

Cette US concerne la consultation des offres et la conservation du choix. La désinscription est maintenant disponible dans [le parcours de retrait](retraits-engagements.md). Les mails de confirmation d’inscription, rappels et le circuit des candidatures sensibles restent des parcours distincts à compléter. Le décalage déjà identifié entre les statuts de modération du code et les contraintes de la base partagée reste une limite séparée pour soumettre de nouvelles annonces : les tests de création/soumission de cette évolution sont réalisés dans la base SQLite isolée, pas par publication réelle dans la base partagée.
