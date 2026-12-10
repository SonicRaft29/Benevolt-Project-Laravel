# Cycle de vie des engagements : échéances automatiques et instruction

Référence : sujet III.1 p. 23 (archivage auto), III.2 p. 23–24 (fermeture sans réponse, J+15, instruction des candidatures sensibles), p. 9 (rappels J-3/J-1). **Aucun e-mail réel n'est envoyé** : les notifications passent par le canal `mail` du lanceur (`MAIL_MAILER=log` en local) ; la livraison réelle dépend d'un SMTP configuré (hors périmètre).

Migration : `2026_12_10_000008` ajoute `candidature.avis_juridique` + `date_avis_juridique` (décision seule, jamais les antécédents) et la table `rappel_engagement`.

## Commande planifiée `benevolt:echeances` (toutes les heures, `app/Console/Kernel.php`)

Idempotente (table `rappel_engagement`, unicité idengagement/type) :

1. **Fermeture sans réponse** : candidature `EN_COURS`/`ACCEPTEE` transmise, conversation non archivée, aucun message d'un membre actif de l'association → au-delà de **24 h** si la formule active de l'association est Découverte, **14 jours** sinon : candidature `ARCHIVEE` + motif, conversation archivée/fermée, notification au bénévole.
2. **Rappels J-3 / J-1** : inscription `CONFIRMEE` dont le créneau approche → rappels `RAPPEL_J3`/`RAPPEL_J1` + notification au bénévole.
3. **Archivage auto** : mission `PONCTUELLE` publiée dont tous les créneaux sont passés (lendemain du dernier créneau) → `ARCHIVEE`.
4. **Rappel J+15** : candidature avec `date_premier_echange` ≥ 15 jours et sans participation → rappel `RAPPEL_J15` + notification aux responsables/référent de l'annonce.

## Validation de participation à J+15 (Espace Asso)

Sur la page d'une conversation (`/associations/{association}/mises-en-relation/{conversation}`), 15 jours après le premier échange, un formulaire propose : **Oui (participation validée)** → `participation.date_validation` + candidature `PARTICIPATION_VALIDEE` ; **Encore en discussion** → question reposée 15 jours plus tard (`reprogrammee_le`) ; **Non** → candidature archivée + conversation fermée. Le bénévole est notifié dans tous les cas.

**US37 — confirmation à l'initiative du référent** : en plus de la question automatique à J+15, le référent de l'annonce (ou un propriétaire/administrateur de l'association) peut confirmer **à tout moment**, depuis la conversation, que le bénévole a rejoint la structure (bouton « Confirmer que le bénévole a rejoint l'association », réponse `REJOINT`) : `participation.date_validation` (+ `debuteffectif` = date du premier échange, ou now() s'il n'y en a pas encore) et candidature `PARTICIPATION_VALIDEE`, avec notification au bénévole. Les réponses `DISCUSSION`/`NON` ne sont proposées que dans le formulaire J+15 et sont rejetées par l'API (422) avant 15 jours.

## Instruction des candidatures sensibles (Espace admin → Candidatures sensibles)

- Une candidature à une mission **sensible** est créée avec `date_transmise = null` : invisible de l'association et non notifiée tant que l'instruction n'est pas `TRAITEE`.
- `/administration/candidatures` (service **Engagement**, droit `candidatures`) : liste les candidatures des missions sensibles avec leur état. Décisions journalisées :
  - **Avis juridique** (service **Juridique**, droit `juridique`) : `FAVORABLE`/`DEFAVORABLE` + date, rien d'autre n'est conservé.
  - **Retenir et transmettre** (Engagement) : exige un avis favorable ; passe `etat_instruction = TRAITEE`, `date_transmise = now()` ; la candidature devient visible dans les mises en relation de l'association et notifiée.
  - **Refuser** (Engagement) : `REFUSEE` + `TRAITEE`, le bénévole est notifié.

## Tests

`tests/Feature/CycleVieEngagementTest.php` (12 tests) : fermeture 24 h/14 j et avec réponse, rappels J-3/J-1, archivage auto, rappel J+15 + les trois réponses de participation, instruction sensible (invisible avant transmission, avis défavorable bloque, avis favorable + transmission, refus notifié, droits), US37 (confirmation par le référent à tout moment, `DISCUSSION`/`NON` refusés avant J+15, périmètre référent de l'annonce). Suite complète : 239 tests OK.

## Échéances des annonces (ajout du 10/12/2026, migration 000009 `rappel_annonce`)

La commande `benevolt:echeances` gère désormais aussi (sujet p. 22-23) :
- **Relance juridique** : annonce sensible `EN_ATTENTE_JURIDIQUE` sans avis depuis 5 jours → `dossier_controle.datederniererelance` renseigné et notification aux services Juridique et Diffusion.
- **Retour en brouillon** : `MODIFICATIONS_DEMANDEES` sans correction sous 7 jours (`datelimitetraitement`) → annonce `BROUILLON`, rappel `RETOUR_BROUILLON`, notification au référent.
- **Confirmation trimestrielle** : annonce régulière `PUBLIEE` dont `derniereconfirmation` date de plus de 3 mois → rappel `CONFIRMATION_TRIMESTRIELLE` + notification au référent avec le bouton « Confirmer que l'annonce est toujours d'actualité » dans « Mes missions » (`POST /missions/{mission}/confirmer`) ; sans réponse sous 15 jours → annonce `ARCHIVEE` et notification.
