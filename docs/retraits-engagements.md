# Désinscription et retrait de candidature

Référence : sujet Benevolt, pages 9–10 et 23–24. La désinscription libère la place avant la mission ; le retrait d’une candidature conserve son historique et archive sa conversation.

## Utilisation

- Bénévole : **Mon espace → Mes engagements**, puis **Me désinscrire** ou **Retirer ma candidature** et confirmation. La désinscription est aussi proposée sur le créneau réservé, même complet. Le retrait est proposé dans le détail d’une mission et dans sa conversation.
- **Voir la conversation** permet de relire les messages, y compris après archivage. Cet écran est en lecture seule ; il ne constitue pas encore une messagerie complète.
- Association : **Mon espace → Suivi des engagements**. Les responsables voient les retraits des missions de leur association ; un référent voit seulement les annonces dont il est référent. Aucune candidature sensible encore en instruction n’est révélée par ce suivi.

## Règles et protections

La désinscription est réservée au propriétaire d’une inscription `CONFIRMEE`, strictement avant le jour du créneau (désinscription possible « jusqu’à la veille » de la mission, sujet p. 9). Une fois commencé, le créneau n’accepte plus non plus de nouvelle inscription. Une participation accomplie reste dans l’historique. Une annonce devenue non publique n’empêche pas d’annuler une réservation future depuis « Mes engagements ».

Le service verrouille l’offre puis l’engagement. Il met ensemble l’inscription à `ANNULEE` et sa date d’annulation : elle ne consomme plus de place. Il ne supprime ni l’engagement ni son sous-type. Le compteur est recalculé au chargement ; l’inscription contrôle toujours à nouveau la capacité côté serveur.

Une candidature en cours ou acceptée peut être retirée tant que la participation n’est pas accomplie. Elle devient `ARCHIVEE`, avec un motif ; sa conversation est archivée et fermée, ses messages sont conservés. Une vérification empêche d’archiver une conversation appartenant à un autre bénévole ou à une autre association. Une demande répétée reste sans effet supplémentaire.

Les actions utilisent des POST protégés par session, CSRF, confirmation explicite, contrôle du compte actif et limitation des requêtes. Les accès à un engagement d’un autre bénévole sont refusés. Les événements sont enregistrés dans la même transaction : un échec d’enregistrement annule la transition entière.

Le suivi associatif est durable. Une notification par mail est tentée après validation de la transaction, à destination des responsables actifs et du référent de l’annonce. Une panne de mail ne rétablit pas une inscription annulée. La configuration de développement utilise encore `MAIL_MAILER=log` : sans prestataire configuré, aucun mail n’arrive dans une boîte de réception. Il n’y a pas encore de file de reprise automatique.

## Installation

Appliquer uniquement la migration ajoutée avec la configuration de l’environnement cible :

```powershell
npm run artisan -- migrate --path=database/migrations/2026_12_10_000005_create_evenements_engagement.php --force
```

Elle ajoute `evenement_engagement` avec ses clés étrangères et une unicité par engagement et type de retrait. Elle ne modifie pas les inscriptions, candidatures, conversations ou comptes existants. Un retour arrière est refusé si des événements existent, afin de ne pas perdre l’historique. Sans cette migration, les retraits et le suivi associatif renvoient 503.

La création d’une candidature n’écrit plus dans `conversation.archivee2`, colonne absente de la base partagée. Le champ utilisé est `archivee`. Le retrait renseigne aussi `candidature.motif_archivage` et les dates de fermeture exigées par ses contraintes.

## Vérifications réalisées

- Suite Laravel : 212 tests réussis, dont 19 tests ciblés sur ce parcours. Ils couvrent les droits, la confirmation, le délai exact, la place libérée, la répétition, la réinscription, l’archivage, les messages, les candidatures sensibles et les pannes.
- `php tests/Postgres/validation_retraits.php` : test PostgreSQL local dans un schéma temporaire, annulé par transaction. Il reproduit les contraintes réelles sur les statuts, dates et motifs et vérifie aussi la création d’une candidature sans `archivee2`.
- Base partagée : recette de désinscription, de retrait et de lecture des écrans entièrement annulée par transaction ; inscriptions de démonstration conservées et notifications simulées.
- Affichage : historique avant/après retrait, confirmation, conversation archivée et suivi associatif contrôlés à 320, 390 et 1440 pixels, sans débordement horizontal.

## Limites distinctes

L’instruction des candidatures sensibles avant transmission, la réponse aux messages, les rappels et la validation complète des participations restent à développer. Le décalage déjà identifié entre les statuts de modération du code et les contraintes PostgreSQL partagées peut encore faire échouer la soumission d’une annonce ; ce parcours de retrait ne le corrige pas.
