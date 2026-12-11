# Benevolt - Bilan de l’existant après la revue de sprint

Analyse réalisée le 9 décembre 2026 à partir du sujet **SAE3.01 - Sujet 5 - Benevolt**, des routes, contrôleurs, modèles, vues, scripts et tests du dépôt. Le point de départ est `main` au commit `e8d0319`. Les corrections de la branche `codex/admin-validation-quotas` sont prises en compte séparément ci-dessous.

Il s’agit d’une revue du code et des règles du sujet, accompagnée de tests locaux. Depuis cette rédaction, des contrôles ciblés du schéma PostgreSQL partagé et des recettes annulées par transaction ont été réalisés pour les profils, les lieux et les retraits. Ce n’est pas un audit complet de cette base, du serveur de déploiement, des prestataires ou du board Azure DevOps. Une table présente dans le MCD ou dans un export SQL ne prouve pas qu’une fonctionnalité correspondante est développée dans l’application.

## 1. Ce qui fonctionne et ce qui a été corrigé

| Périmètre | État observé après cette évolution |
| --- | --- |
| Consultation publique | Recherche et détail disponibles sans compte ; filtres domaine, activité, modalité, nature, mots-clés et recherche géographique présents. Les annonces d’associations non vérifiées sont désormais exclues. |
| Authentification | Comptes nominatifs, hachage bcrypt, limitation des tentatives, renouvellement de session et choix d’espace. Un membre associatif n’est pas assimilé à un administrateur Benevolt. |
| Inscriptions | Attestation de majorité et e-mail pour le bénévole ; inscription RNA de l’association. Validation humaine configurable ajoutée, avec circuit et historique séparés de la confirmation e-mail. |
| Profil bénévole | Photo, présentation, motivations, envies, disponibilités et localisation modifiables. Le défaut de conversion de la date de naissance qui faisait échouer `/mon-compte` est corrigé. |
| Missions associatives | Formulaire régulier/ponctuel, créneaux et activités. Quotas 3/3/9, verrou transactionnel et contrôle de la formule ajoutés. Publication immédiate retirée. Brouillon, archivage, soumission et réactivation disponibles. |
| Modération d’annonces | Dossiers et décisions ajoutés pour Diffusion ; avis juridique préalable des annonces sensibles ; une seule demande de correction ; retours visibles dans « Mes missions ». |
| Administration | Tableau de bord, bénévoles, associations, annonces, avis juridiques, abonnements, personnel, réglages et historique. Accès directs et écritures protégés par service. |
| Engagements | Inscription directe, contrôle de capacité par offre, désinscription avant le début, retrait de candidature et lecture de son historique disponibles. Le cycle complet des échanges et de participation reste incomplet. |
| Configuration | Identifiants PostgreSQL chiffrés, déchiffrement en mémoire, lancement par `npm start`, installation par `npm run setup`, commande Artisan avec configuration chiffrée. |

À la rédaction initiale, les nouveaux développements étaient testés mais non activés sur PostgreSQL. Après accord du responsable, la migration a été appliquée et sept comptes de démonstration ont été créés. Les comptes de la base partagée contrôlés ensuite utilisent les adresses `demo.*@benevolt.example` ; le paramétrage Gmail n’a pas abouti. Le [guide d’administration](administration.md) décrit la procédure pour les autres environnements. L’envoi réel reste conditionné au paramétrage d’un prestataire.

## 2. Écarts à traiter en priorité

**P0** : corriger avant d’annoncer ce parcours comme utilisable avec de vrais utilisateurs. **P1** : compléter pour respecter les règles métier du sujet. **P2** : consolider l’expérience, la qualité ou l’exploitation. Les priorités suivantes ne remplacent pas le choix des user stories du sprint : elles rendent visibles leurs dépendances.

### P0 - Candidatures aux missions sensibles transmises sans instruction

**Sujet :** pages 9-10 et III.2, page 23. Une candidature sensible doit être étudiée par Engagement, puis éventuellement par le service juridique, avant transmission à l’association. Seules la décision judiciaire et sa date peuvent être conservées.

**Constat :** [EngagementController](../app/Http/Controllers/EngagementController.php), méthode `candidater`, crée la conversation et le message pour l’association sans branche spécifique à `sensible`. La candidature reçoit immédiatement `date_transmise`. L’avis juridique ajouté dans ce sprint concerne **l’annonce**, pas **le candidat** ; il ne remplace donc pas cette instruction.

**Correction réalisée :** une candidature sensible n’est plus transmise à la création (`date_transmise` nul) et reste invisible de l’association tant que l’instruction n’est pas `TRAITEE`. L’espace admin « Candidatures sensibles » (service Engagement) permet retenir/transmettre (avis juridique favorable obligatoire) ou refuser, avec avis juridique ne conservant que décision + date. Voir [le guide du cycle de vie](cycle-vie-engagements.md).

**À faire :** les demandes de complément au candidat (8 jours) avec échéances restent à construire.

### P0 - Mise en service des inscriptions et des notifications à préparer

**Sujet :** validation e-mail page 5 ; notifications pages 9-11 ; décisions aux référents page 22.

**Constat :** [le lanceur local](../scripts/secrets.mjs) utilise `MAIL_MAILER=log` par défaut. La préparation SMTP ajoutée ensuite accepte Gmail uniquement avec un mot de passe d’application chiffré et un destinataire de recette unique. Sans ce paramétrage, les notifications n’arrivent pas dans une boîte mail. La migration et le premier compte d’administration ne sont pas appliqués automatiquement. Si le nouveau code est déployé sans ses tables, les inscriptions sont bloquées avec une réponse 503 plutôt que créées sans contrôle.

**À faire :** appliquer la migration dédiée, créer les comptes internes et faire une recette sur une base de test. Pour le déploiement réel, configurer un envoi SMTP ou un prestataire, tester la réception des liens signés et des décisions et prévoir la reprise des envois échoués. Ne pas utiliser le lanceur local comme procédure de production. Vérifier également l’URL publique et HTTPS pour les liens envoyés.

## 3. Règles métier encore incomplètes

### P1 - Lieu et créneau ignorés lors d’une candidature

**Sujet :** pages 8-9 : chaque couple lieu/créneau est une offre distincte ; le bénévole doit choisir l’offre qui lui correspond.

**Correction réalisée :** [le détail de mission](../resources/views/mission-detail.blade.php) transmet l’offre sélectionnée. `candidater` contrôle son appartenance à la mission et sa cohérence avec le lieu et le créneau. Un choix ambigu ou étranger est refusé. Les tests de l’US 8 couvrent les lieux distincts et les doublons par offre ; voir [le guide](choix-lieu-mission.md).

**Limite restante :** le choix correct d’une offre ne réalise pas l’instruction d’une candidature sensible.

### P1 - Cycle de vie des candidatures et messagerie incomplets

**Sujet :** pages 9-10, 15-16 et 23-24 : réponse, archive, participation, réalisation, délai Découverte, échanges et suivi nominatif.

**Constat actualisé :** « Mes engagements » liste les inscriptions et candidatures du bénévole (libellés conformes au sujet : « candidature envoyée », « en cours d’échange »…) et permet de lire sa conversation. Le retrait archive la candidature et la conversation avec un motif, sans supprimer les messages. Le suivi associatif affiche les retraits transmis à la structure. **Nouveau (US 18) :** l’association vérifiée consulte ses candidatures transmises dans « Mises en relation » (lecture seule, référent limité à ses annonces) et reçoit une notification mail pour les missions non sensibles ; une candidature sensible non transmise reste invisible et non notifiée. Voir [le guide](mises-en-relation.md). Il n’y a pas encore de messagerie de réponse complète ni de transitions complètes de participation. `candidater` utilise `EN_COURS` et `A_VERIFIER` sans réaliser l’instruction prévue pour les missions sensibles.

**À faire :** compléter les transitions autorisées ; construire la réponse aux messages dans les deux espaces et contrôler leurs participants. Ajouter la validation de participation à J+15, la mission accomplie, l’attestation et les règles de délai Découverte. Les coordonnées ne doivent pas apparaître publiquement. Le retrait sécurisé est décrit dans [son guide](retraits-engagements.md).

### P1 - Automatisations et délais non exécutés

**Sujet :** rappels J-3/J-1 et réponse aux candidatures pages 9-11 ; correction sous 7 jours, archivage des annonces, confirmation trimestrielle pages 22-24.

**Constat actualisé :** la commande planifiée `benevolt:echeances` (toutes les heures) gère la fermeture des conversations sans réponse (24 h Découverte / 14 j), les rappels J-3/J-1, l’archivage auto des missions ponctuelles terminées et le rappel J+15 ; la validation de participation à J+15 se fait dans la conversation côté association. Les notifications passent par le canal `mail` (log en local) : aucun envoi réel sans SMTP. Voir [le guide](cycle-vie-engagements.md).

**À faire :** la relance du juridique sur les avis en attente, la remise en brouillon d’une annonce non corrigée, la confirmation trimestrielle des annonces régulières et la file de reprise des envois échoués restent à faire ; calculer chaque date à partir de l’événement prévu par le sujet ; définir le calendrier des jours fériés (les deux jours de Diffusion sont comptés hors week-end uniquement).

### Désinscription — correction réalisée

**Sujet :** pages 9 et 23 : désinscription avant la mission et libération de la place.

**Correction :** le bénévole propriétaire peut annuler une inscription confirmée strictement avant le début du créneau, depuis la mission ou « Mes engagements ». L’offre est verrouillée comme lors de l’inscription ; le statut et la date d’annulation sont enregistrés ensemble, l’historique est conservé et le compteur libère la place. Une action répétée ne crée pas de doublon. Une participation accomplie ne peut pas être retirée.

**Vérification :** tests aux limites du délai, droits, historique, places, panne de notification et contraintes PostgreSQL. Le suivi est visible aux responsables associatifs et au référent de l’annonce. Le mail est prévu après validation de la transaction ; sa livraison réelle dépend encore du prestataire. Voir [le guide et les limites](retraits-engagements.md).

### P1 - Vérification RNA/SIREN et connexion sociale manquantes

**Sujet :** pages 5 et 11-12 : Google/Facebook pour les bénévoles, Google pour les associations ; RNA ou SIREN contrôlé par API puis humainement.

**Constat :** [InscriptionAssociationRequest](../app/Http/Requests/InscriptionAssociationRequest.php) ne traite que le format RNA. Le contrôle automatique du registre et OAuth ne sont pas implémentés. La nouvelle validation humaine ne prétend pas effectuer ces appels.

**À faire :** accepter RNA et SIREN avec leurs validations, interroger une API publique choisie et gérer ses erreurs/indisponibilités sans produire de faux résultat positif. Ajouter les connexions sociales avec association explicite des identités externes et contrôle des redirections. Conserver le contrôle Benevolt prévu pour la structure.

### P1 - Souscription et facturation non développées

**Sujet :** pages 17-18 : paiement carte/SEPA, abonnement annuel, reconduction, facture, résiliation, montée de formule au prorata.

**Constat :** les droits de publication et leur enregistrement comptable sont désormais opérationnels, mais il n’y a pas de parcours de paiement, webhook, facture ou gestion du moyen de paiement. Le tableau comptable ne constitue pas un encaissement. Les contrats réseau et antennes ne sont pas gérés par l’interface.

**À faire :** développer le parcours de souscription avec un prestataire ; ouvrir les droits après confirmation fiable et idempotente du paiement ; générer/conserver les factures ; gérer SEPA, reconduction, résiliation et prorata. Les références de carte doivent venir du prestataire, sans stockage du numéro complet ni du cryptogramme. Relier ensuite les contrats réseau aux abonnements des antennes.

### P1 - Expiration d’une formule et annonces existantes

**Sujet :** quota par formule et validité des abonnements, pages 15 et 17-18.

**Constat :** l’expiration fait revenir le calcul à Découverte pour les prochaines opérations. Elle ne modifie pas automatiquement les annonces déjà publiées. Une association anciennement Confort peut donc conserver plus de trois annonces tant qu’aucun traitement complémentaire n’est exécuté.

**À faire :** définir avec le Product Owner quelles annonces conserver, comment prévenir la structure et à quel moment archiver les autres. Ajouter ce traitement à l’expiration et à la résiliation. Ne pas supprimer arbitrairement des annonces ou des engagements existants.

### P1 - Favoris, alertes et recommandations absents des parcours

**Sujet :** pages 6-7, 10-11 et 16-17 : favoris, alertes, « rester informé », recommandations après participation et modération.

**Constat :** aucune route utilisateur ne réalise ces fonctions. Les nouvelles rubriques d’administration couvrent les inscriptions et les annonces, pas la modération des recommandations ou des signalements.

**À faire :** ajouter favoris et alertes avec critères et désactivation, puis les recommandations limitées aux participations réelles. Prévoir leur validation par Diffusion et les signalements authentifiés. Une préférence, un favori ou une note existant seulement dans la base n’est pas un parcours utilisable.

### P1 - Documents d’information et collecte à relier au site

**Sujet :** page 5 et livrable I page 30 : CGU/confidentialité, information cookies et protection des données.

**Constat :** [le formulaire bénévole](../resources/views/auth/inscription.blade.php) mentionne l’acceptation des textes, mais aucune page de ces textes, aucune route cookies/confidentialité et aucun gestionnaire de préférences n’ont été trouvés dans ce dépôt. Les dossiers Word/PDF réalisés précédemment ne remplacent pas ces pages.

**À faire :** publier les textes adaptés aux traitements réellement développés, ajouter les liens dans les formulaires et le pied de page et intégrer la gestion des traceurs effectivement utilisés. Distinguer les fonctions installées des fonctions annoncées. Vérifier les demandes externes du site avant de conclure à l’absence de traceurs.

## 4. Expérience et qualité à consolider

### P2 - Recherche et vignettes partiellement conformes

**Sujet :** pages 2-3 : rayon de 25 km par défaut, dates de mission/publication, informations des vignettes ; page 17 : priorité Confort.

**Constat :** [MissionController](../app/Http/Controllers/MissionController.php) initialise le rayon à `null` si le paramètre est absent, même avec une ville. Il n’expose pas de filtres de dates et trie uniquement par date de publication. [Les vignettes](../resources/views/missions.blade.php) ne présentent pas toutes les informations demandées : type d’activité, logo/nom de structure et créneaux/places restent à compléter. Le lieu affiché est la première offre, pas nécessairement celle qui correspond au filtre géographique.

**À faire :** appliquer un défaut serveur de 25 km, ajouter les filtres de dates et une priorité Confort basée sur un abonnement valide. Afficher l’offre pertinente pour la recherche et ses informations. Tester ces requêtes sur PostgreSQL : les tests SQLite actuels ne valident pas toute la requête géographique spécifique à PostgreSQL.

### P2 - Profil et tableau de bord bénévole à terminer

**Sujet :** pages 5-6 : complétion, indisponibilité, suggestions et mises en relation.

**Mise à jour US 14 :** le profil et le tableau de bord affichent maintenant la complétion et les rubriques manquantes. La communauté associative et les suggestions par mission sont disponibles ; les indisponibles et les comptes inactifs en sont exclus, y compris par URL directe. Voir [le parcours et la recette](profil-benevole.md).

**À faire :** les suggestions de missions dans le tableau de bord bénévole, les alertes et le suivi des mises en relation restent à développer. Le parcours de prise de contact associative devra appliquer les plafonds quotidiens par formule et les contrôles d’indisponibilité. Les favoris et les filtres d’âge/distance de la communauté restent des fonctionnalités de recrutement distinctes.

### P2 - Localisation du bénévole et cohérence des données

**Corrigé dans l’US 14 :** le profil enregistre une adresse complète dans un lieu privé distinct. Il ne réutilise plus une adresse de structure par simple correspondance de commune. Les lieux privés sont exclus des sélecteurs publics. La suppression de l’ancienne photo intervient après commit et la nouvelle est nettoyée en cas d’échec SQL.

**Déploiement :** appliquer la migration de protection des lieux décrite dans [le guide du profil](profil-benevole.md). Les rattachements historiques ne sont pas réécrits en masse ; ils sont remplacés par un lieu privé lors du prochain enregistrement par leur propriétaire.

### P2 - Créneaux, activités et modification d’annonces à enrichir

**Sujet :** pages 4, 9 et 13-15 : plusieurs activités, plusieurs lieux et créneaux.

**Mise à jour US 8 :** la création accepte désormais plusieurs lieux et demande un calendrier pour toute mission ponctuelle. Chaque couple lieu–créneau possède sa propre offre et sa capacité. Le visiteur choisit un lieu identifié par son adresse et ne voit que son calendrier ; les compteurs, annulations, états complets et candidatures sont cohérents avec ce choix. Voir [le parcours et la recette](choix-lieu-mission.md).

**À faire :** rendre au moins une activité obligatoire à la soumission et préciser la politique de chevauchement des créneaux. Le formulaire de modification protège toujours les inscriptions en conservant nature, lieux et créneaux : une édition complète devra traiter les inscrits et les notifications. Le caractère sensible et les justificatifs doivent suivre le même circuit de revalidation. L’incompatibilité des anciens statuts de modération PostgreSQL avec le code reste à corriger séparément.

### P2 - Fonctionnalités associatives, aide et statistiques restantes

**Sujet :** pages 12, 15-17 et 19-21 : rôles par annonce, recrutement, attestations, rapports, statistiques, centre d’aide et chatbot.

**Constat :** les écrans associatifs sont encore centrés sur la liste/création de missions. Gestion des membres, recherche et contacts de bénévoles, rapports, export PDF, attestations, centre d’aide, support et chatbot ne sont pas reliés à des parcours complets. Le back office de ces fonctions reste également à développer.

**À faire :** découper les parcours restants en user stories verticales comprenant interface, autorisation, règle métier et test. Les exports doivent être limités aux membres habilités et à leur propre structure/réseau. Choisir et justifier le chatbot après avoir prévu une transmission vers un interlocuteur humain.

### P2 - Reproductibilité, performances et déploiement à prouver

**Sujet :** exigences non fonctionnelles page 24 et livrables C/D/E pages 29-30.

**Constat :** les nouvelles migrations complètent un schéma métier déjà importé ; elles ne reconstruisent pas les tables métier initiales. Le dépôt ne contient pas une procédure complète de création de toute la base à partir de zéro. Les tests utilisent des schémas SQLite partiels, utiles pour les comportements mais différents du PostgreSQL réel. Le mode de compatibilité des secrets autorise des paramètres historiques ; la configuration TLS réellement utilisée sur le serveur n’a pas été vérifiée ici. Aucun essai de charge, restauration ou déploiement réel n’a été réalisé pendant cette intervention.

**À faire :** versionner une installation reproductible du schéma sans secrets et documenter les mises à niveau ; ajouter une base PostgreSQL isolée en CI pour les contraintes et la concurrence. Vérifier les index des recherches/quotas, les temps de réponse et les requêtes répétées. Définir les procédures de sauvegarde/restauration, les workers, le planificateur, HTTPS, les habilitations de base et le paramétrage de production ; tester la restauration au lieu de seulement l’annoncer. Auditer les dépendances et la présence de secrets dans la chaîne de livraison.

## 5. Ordre de travail proposé

1. **Rendre cette évolution testable par le groupe :** migration additive, premier responsable, comptes des services et recette des validations/quotas. Conserver une base de recette distincte de la base utilisée pour la démonstration.
2. **Sécuriser le parcours d’engagement :** bonne offre sélectionnée, instruction des candidatures sensibles, messagerie et droits de lecture/transmission.
3. **Compléter le cycle de vie :** annulation, réponses, participations, échéances et tâches planifiées ; notifications réelles et reprise sur erreur.
4. **Réaliser les abonnements de bout en bout :** paiement vérifié, ouverture/expiration des droits, factures et contrats réseau.
5. **Terminer les parcours complémentaires :** favoris, alertes, recommandations, recrutement, rapports/statistiques, aide et textes d’information.
6. **Préparer la livraison :** reconstruction de base, tests PostgreSQL, restauration, performances et recette sur téléphone.

Pour chaque user story, ajouter aux critères d’acceptation : qui peut agir, dans quel état, avec quelle formule, sur quelles données, ce qui doit être notifié ou tracé, et ce qui se passe en cas de refus. Cela évite de considérer une fonctionnalité terminée parce que son seul scénario nominal fonctionne.

## 6. Vérifications réalisées et limites

- Les tests Laravel passent sur SQLite en mémoire, notamment les accès de chaque service, les refus d’écriture, la validation e-mail/humaine dans les deux ordres, les toggles non rétroactifs, les quotas, l’expiration/la date future d’un abonnement, les brouillons, la réactivation et la modération juridique des annonces.
- Les tests du chargement chiffré et de l’installation Windows passent ; la compilation Vite réussit.
- Des pages HTML réellement rendues par Laravel sur des données fictives ont été contrôlées sur ordinateur et mobile. Un débordement horizontal du menu a été corrigé. Ce contrôle ne constitue pas une recette navigateur complète avec une vraie connexion et une vraie base PostgreSQL.
- Pendant le développement initial, aucune donnée métier n’a été écrite dans la base PostgreSQL partagée. Les opérations ultérieures de migration, création des sept comptes fictifs et changement de leurs alias ont été autorisées séparément par le responsable. Aucun courriel réel n’a encore été envoyé lors de la préparation SMTP.
- Ce bilan ne conclut pas que tout le cahier des charges est satisfait : les points ci-dessus décrivent précisément ce qui manque encore et ce qui n’a pas pu être vérifié dans l’environnement déployé.

## Mise à jour du 10 décembre 2026 (branche codex/admin-validation-quotas)

Corrections réalisées pour rapprocher les user stories du board du cahier des charges :

- **Désinscription « jusqu’à la veille »** (sujet p. 9) : la règle était « avant le début du créneau » ; elle est désormais « avant le jour du créneau » (`Engagement::peutSeDesinscrire`).
- **Archivage des conversations** (p. 10, 23) : le bénévole peut archiver sa conversation (l’association est notifiée) ; l’association archive avec un motif obligatoire, la candidature en cours passe `ARCHIVEE`, le bénévole est notifié et le service Engagement est prévenu pour une mission sensible.
- **Onglet « Créneaux » de l’annonce** (p. 23) : `/mes-missions/{mission}/creneaux` liste chaque créneau avec ses places, les places restantes et les inscrits.
- **Mission accomplie + attestation** (p. 24) : l’association déclare la mission accomplie (`participation.date_accomplie`) ; le bénévole voit « Mission accomplie » et une attestation imprimable (`/espace-benevole/engagements/{engagement}/attestation`).
- **Favoris** (p. 8, figure 10) : bouton « Ajouter/Retirer de mes favoris » sur la page mission et rubrique « Mes favoris » (`/espace-benevole/favoris`, table `favoriser_mission`).
- **Tableau de bord bénévole** : dernières mises en relation et missions suggérées (annonces publiées proches du lieu du bénévole ou à distance, hors engagements en cours) en plus du taux de complétion du profil.
- **Échéances des annonces** (p. 22-23, migration `2026_12_10_000009`) : relance juridique après 5 jours, retour en brouillon après 7 jours sans correction, confirmation trimestrielle avec archivage sous 15 jours sans réponse.

Restent notamment non faits : demande de complément au candidat (8 jours) pour les candidatures sensibles, relance/refus automatique du juridique sur les candidatures (15 jours / 1 mois), filtre « non lus » de la messagerie, et la contrainte PostgreSQL partagée qui refuse encore certains statuts d’annonce (soumission pouvant échouer en 500).

### Compléments du 10 décembre 2026 (commit suivant 87638ca)

- **Images des associations en base** : migration `000010` (contraintes de statuts assouplies sur PostgreSQL : `PARTICIPATION_VALIDEE`, `EN_ATTENTE_JURIDIQUE`, `MODIFICATIONS_DEMANDEES`… — corrige les erreurs 500 à la validation de participation et à la soumission d'annonce) et migration `000011` (`media_association.contenu`/`contenu_mime` : les logos sont écrits en base et servis d'abord depuis la base, le fichier disque n'étant qu'un repli ; `benevolt:medias-demo` recopie aussi les octets en base).
- **Serveur de dev** : `scripts/start.mjs` lance PHP avec `upload_max_filesize=10M` / `post_max_size=12M` pour ne plus perdre silencieusement les uploads > 2 Mo.

### Audit code × base partagée du 10 décembre 2026 (commit suivant fc3d530)

Contraintes réelles de la base partagée (dump `pg_constraint` du schéma `s325_benevolt`) croisées avec toutes les valeurs écrites par le code :

- **Corrigé par les migrations 000010 / 000011 / 000012 — appliquées sur la base partagée le 10/12/2026 (`migrate` DONE, contraintes revérifiées par dump `pg_constraint`)** : `mission.statut` (EN_ATTENTE_MODERATION/EN_ATTENTE_JURIDIQUE/MODIFICATIONS_DEMANDEES), `candidature.statut` (PARTICIPATION_VALIDEE/ENVOYEE), `dossier_controle.statut` (ACCEPTE/REFUSE/MODIFICATIONS_DEMANDEES), `etape_controle.decision` (PUBLIEE/REFUSEE/AVIS_*/RETENIR_TRANSMETTRE/REFUSER), `abonnement.statut` (+REMPLACE), `disponibilite.periode/jours` (+JOURNEE/SOIREE/SEMAINE/WEEKEND/VACANCES).
- **Corrigé dans le code** : `dossier_controle.type` passe de `MODERATION_ANNONCE` à `ANNONCE` (vocabulaire et cohérence cible de la base) ; à la transmission d'une candidature sensible, `date_premier_echange` est remis à null s'il précède `date_transmise` (règle `ck_candidature_dates`).
- **OK vérifiés** : `compte.statut` (000001), `association.statutverification`, `media_association.type` LOGO (000003), `evenement_engagement.type`, `inscription`, `participation`, `creneau`, `offre_mission.capacite`, `conversation`, `message`, cohérences de dates mission/lieu, `administrateur.service` et `validation_compte.statut` (sans CHECK), `parametre_plateforme` (id=1), tables `rappel_*`.
- **À noter** : `adhesion_membre.role` n'autorise pas `PROPRIETAIRE` en base (l'app ne l'écrit jamais, seulement lu) — les scripts QA doivent utiliser `ADMINISTRATEUR`.

### Complément upload photo du 10 décembre 2026

- `benevole.photo_contenu`/`photo_mime` (migration `000013`) : les photos de bénévoles sont écrites en base comme les logos et servies d'abord depuis la base (reproductible sur un clone via la base partagée) ; `benevolt:medias-demo` recopie aussi ces octets.
- Plafond d'upload 5 Mo (labels + `max:5120`) ; `scripts/start.mjs` : `upload_max_filesize=10M`/`post_max_size=12M`.
- Un upload rejeté par PHP (fichier invalide) produit désormais une **erreur de validation visible** (photo et logo) au lieu d'être ignoré silencieusement.
