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

## Instruction des candidatures sensibles (Espace admin → Candidatures sensibles)

- Une candidature à une mission **sensible** est créée avec `date_transmise = null` : invisible de l'association et non notifiée tant que l'instruction n'est pas `TRAITEE`.
- `/administration/candidatures` (service **Engagement**, droit `candidatures`) : liste les candidatures des missions sensibles avec leur état. Décisions journalisées :
  - **Avis juridique** (service **Juridique**, droit `juridique`) : `FAVORABLE`/`DEFAVORABLE` + date, rien d'autre n'est conservé.
  - **Retenir et transmettre** (Engagement) : exige un avis favorable ; passe `etat_instruction = TRAITEE`, `date_transmise = now()` ; la candidature devient visible dans les mises en relation de l'association et notifiée.
  - **Refuser** (Engagement) : `REFUSEE` + `TRAITEE`, le bénévole est notifié.

## Tests

`tests/Feature/CycleVieEngagementTest.php` (9 tests) : fermeture 24 h/14 j et avec réponse, rappels J-3/J-1, archivage auto, rappel J+15 + les trois réponses de participation, instruction sensible (invisible avant transmission, avis défavorable bloque, avis favorable + transmission, refus notifié, droits). Suite complète : 236 tests OK.
