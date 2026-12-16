# E-mails informatifs et préférences de notification

Réponse au reproche fait sur l'US18 : un e-mail informatif est envoyé à chaque étape
clef du parcours, et chaque compte peut désactiver ces e-mails type par type dans ses
paramètres (`PUT /mon-compte/notifications`, affiché sur « Mon compte » (bénévole),
l'Espace Asso et l'espace personnel).

## Mécanisme

- Table `preference_notification` (migration `2026_12_11_000014`) : une ligne par
  `(idcompte, type)`, `actif` booléen. **Par défaut tout est actif** (opt-out) : aucune
  ligne = e-mails envoyés.
- `Compte::accepteNotification($type)` lit la préférence (cache par requête, fail-open
  si la table n'existe pas encore). `NotificationAvecPreference::via()` renvoie `['mail']`
  ou `[]` selon la préférence : aucun mail n'est envoyé si le type est désactivé.
- Canal unique : `mail` (`MAIL_MAILER=log` en local, aucun envoi réel sans SMTP).

## Types de notification (`PreferenceNotification::TYPES`)

| Type | Événement déclencheur |
| --- | --- |
| `inscription` | Création du compte (bénévole ou association) — `BienvenueInscription` |
| `connexion` | Connexion réussie (date, IP, navigateur) — `ConnexionEffectuee` |
| `profil` | Modification du profil / téléphone / photo — `ProfilModifie` |
| `candidature` | Nouvelle candidature reçue (espace asso) — `CandidatureRecue` |
| `engagement` | Confirmation au bénévole après enregistrement de sa candidature (`CandidatureEnregistree`), mise en relation et suivi des participations (`AlerteEngagement`) |
| `accomplie` | Mission déclarée accomplie, attestation disponible — `AlerteEngagement` |
| `message` | Nouveau message dans la messagerie — `NouveauMessage` |
| `retrait` | Retrait de candidature, désinscription, archivage — `EngagementRetire` |
| `rappel` | Rappels d'échéance J-3/J-1/J+15, relances d'annonce — `AlerteEngagement` |
| `decision` | Décisions administratives, alertes aux services internes — `DecisionAdministrative` / `AlerteEngagement` |

## Tests

`tests/Feature/PreferencesNotificationsTest.php` : envoi par défaut, opt-out par type,
`via()` vide quand désactivé, enregistrement des préférences via la route, rejet d'un
type inconnu, mails de bienvenue / connexion / profil.
