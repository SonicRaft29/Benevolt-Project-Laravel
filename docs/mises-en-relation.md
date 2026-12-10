# Se porter volontaire avec un message — US 18

Référence : sujet Benevolt, II.1.3.2 pages 8–9 (candidature par message, offre lieu/créneau choisie) et III.2 pages 23–24 (état « candidature envoyée », transmission à l’association, messagerie) ; consultation par l’association, II.2.3 pages 15–16.

## Parcours bénévole (déjà en place, complété ici)

Sur le détail d’une mission **régulière** (ou ponctuelle sans inscription directe) publiée par une association vérifiée, le bénévole connecté trouve le panneau « Proposer mon aide ». Le formulaire rappelle que le message part au nom du compte (prénom, nom, e-mail du bénévole) et demande un message de 2000 caractères maximum, plus le choix du lieu et, pour une mission ponctuelle, du créneau souhaité.

`POST /missions/{mission}/candidature` (`EngagementController::candidater`, throttle 20/min) crée en transaction, sous verrou de l’offre : la CONVERSATION, le premier MESSAGE, l’ENGAGEMENT et la CANDIDATURE (`EN_COURS`, transmise). Le doublon par offre est refusé ; un choix ambigu ou un lieu/ créneau étranger est refusé. Le bénévole retrouve la candidature dans « Mes engagements » (libellé « Candidature envoyée ») et lit sa conversation.

## Parcours association (nouveau)

L’association vérifiée voit ses candidatures dans **Espace Asso → Mises en relation** (`GET /associations/{association}/mises-en-relation`) : liste des candidatures transmises avec prénom et initiale du nom du bénévole, annonce, lieu/créneau, statut, date de réception, extrait du message initial et état archivé. Chaque carte ouvre la conversation en lecture seule (`GET /associations/{association}/mises-en-relation/{conversation}`).

- Accès : adhésion active PROPRIETAIRE, ADMINISTRATEUR ou REFERENT sur une association **vérifiée** ; le référent ne voit que les annonces dont il est le référent (`idadhesionmembre`), les autres renvoient 404. Un compte sans adhésion reçoit 403.
- Les coordonnées personnelles (téléphone, e-mail, adresse) ne sont jamais affichées : seules la messagerie interne les met en relation.
- **Candidature sensible non transmise** : une candidature dont `date_transmise` est nulle, ou dont la mission est sensible sans instruction `TRAITEE`, est invisible de l’association (liste et détail → 404) et ne déclenche aucun mail.
- Notification : à la candidature d’une mission **non sensible**, après commit, les responsables actifs (PROPRIETAIRE/ADMINISTRATEUR) et le référent de l’annonce reçoivent la notification `CandidatureRecue` (canal mail ; l’envoi réel dépend du paramétrage SMTP, `MAIL_MAILER=log` en local). Un échec de notification n’annule pas la candidature.

## Messagerie bidirectionnelle (complément)

La conversation n’est plus en lecture seule : chaque partie peut répondre (`POST …/conversation/messages`, throttle 20/min, message requis ≤ 2000 caractères, bloqué si la conversation est archivée). **L’inscription directe ouvre désormais aussi une conversation** (migration `2026_12_10_000006` : `conversation.idengagement`), affichée dans les mises en relation avec le badge « Inscription directe » et côté bénévole via « Voir la conversation ».

Règles : la première réponse de l’association fait passer la candidature à « en cours d’échange » (`ACCEPTEE`) et renseigne `date_premier_echange` (sujet III.2). Chaque nouveau message notifie l’autre partie par mail après commit (`NouveauMessage`) — l’envoi réel dépend toujours du paramétrage SMTP. Les coordonnées personnelles restent confinées à la messagerie. Un échec de notification n’annule pas le message.

## Hors périmètre de cette US (inchangé)

La **réponse** de l’association dans la messagerie, l’archivage par l’association avec motif, la fermeture automatique sans réponse (24 h formule Découverte / 14 jours), la validation de participation à J+15, la mission accomplie et l’attestation restent des parcours séparés. L’instruction complète des candidatures sensibles (service Engagement puis juridique) reste à construire : en l’état, une candidature sensible reste invisible de l’association tant que l’instruction n’est pas marquée `TRAITEE`, mais aucun dossier d’instruction n’est encore créé automatiquement.

## Vérification

- `php vendor/phpunit/phpunit/phpunit --filter MisesEnRelationTest` : 6 tests (visibilité responsable/référent, refus d’accès 403/404, candidature sensible invisible, notification envoyée ou non selon le caractère sensible).
- Suite complète : 218 tests, 1694 assertions, OK. `Pint --dirty` et `git diff --check` sans erreur.

## Archivage des conversations et mission accomplie (ajout du 10/12/2026)

- **Archivage par le bénévole** (sujet p. 10) : depuis sa conversation, bouton « Archiver la conversation » — la conversation est archivée (messages conservés), la candidature n'est pas retirée, et l'association (référent de l'annonce, propriétaires/administrateurs) est notifiée.
- **Archivage par l'association** (sujet p. 23) : sur la conversation, formulaire avec **motif obligatoire** ; la conversation est archivée/fermée avec le motif, la candidature en cours (`EN_COURS`/`ACCEPTEE`) passe `ARCHIVEE` avec ce motif, le bénévole est notifié, et pour une mission sensible le service Engagement est prévenu.
- **Mission accomplie** (sujet p. 24) : sur la conversation, « Déclarer la mission accomplie » (visible après validation de participation ou une fois le créneau terminé) renseigne `participation.date_accomplie` et notifie le bénévole ; celui-ci voit « Mission accomplie » et peut imprimer son **attestation de participation** (`/espace-benevole/engagements/{engagement}/attestation`, page imprimable — aucun PDF généré, aucune librairie PDF n'est installée).
