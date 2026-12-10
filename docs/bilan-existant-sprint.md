# Benevolt - Bilan de l’existant après la revue de sprint

Analyse réalisée le 9 décembre 2026 à partir du sujet **SAE3.01 - Sujet 5 - Benevolt**, des routes, contrôleurs, modèles, vues, scripts et tests du dépôt. Le point de départ est `main` au commit `e8d0319`. Les corrections de la branche `codex/admin-validation-quotas` sont prises en compte séparément ci-dessous.

Il s’agit d’une revue du code et des règles du sujet, accompagnée de tests locaux. La base partagée, le serveur de déploiement, les réglages réels des prestataires et le board Azure DevOps n’ont pas été audités. Une table présente dans le MCD ou dans un export SQL ne prouve pas qu’une fonctionnalité correspondante est développée dans l’application.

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
| Engagements | Inscription directe avec contrôle de capacité et candidature avec création d’une conversation présentes. Le reste du suivi métier est incomplet. |
| Configuration | Identifiants PostgreSQL chiffrés, déchiffrement en mémoire, lancement par `npm start`, installation par `npm run setup`, commande Artisan avec configuration chiffrée. |

À la rédaction initiale, les nouveaux développements étaient testés mais non activés sur PostgreSQL. Après accord du responsable, la migration a été appliquée et sept comptes de démonstration ont été créés, puis associés aux alias de la boîte Gmail de recette. Le [guide d’administration](administration.md) décrit la procédure pour les autres environnements. L’envoi SMTP réel reste conditionné à la fourniture du mot de passe d’application Google.

## 2. Écarts à traiter en priorité

**P0** : corriger avant d’annoncer ce parcours comme utilisable avec de vrais utilisateurs. **P1** : compléter pour respecter les règles métier du sujet. **P2** : consolider l’expérience, la qualité ou l’exploitation. Les priorités suivantes ne remplacent pas le choix des user stories du sprint : elles rendent visibles leurs dépendances.

### P0 - Candidatures aux missions sensibles transmises sans instruction

**Sujet :** pages 9-10 et III.2, page 23. Une candidature sensible doit être étudiée par Engagement, puis éventuellement par le service juridique, avant transmission à l’association. Seules la décision judiciaire et sa date peuvent être conservées.

**Constat :** [EngagementController](../app/Http/Controllers/EngagementController.php), méthode `candidater`, crée la conversation et le message pour l’association sans branche spécifique à `sensible`. La candidature reçoit immédiatement `date_transmise`. L’avis juridique ajouté dans ce sprint concerne **l’annonce**, pas **le candidat** ; il ne remplace donc pas cette instruction.

**À faire :** créer la candidature sans la transmettre à l’association lorsqu’elle est sensible ; ajouter les dossiers Engagement, les demandes de complément et leurs échéances ; permettre la transmission seulement après décision favorable. Pour le contrôle judiciaire, enregistrer uniquement un résultat favorable/défavorable et sa date, sans pièce ni récit d’antécédents. Prévoir des tests d’accès de l’association avant et après transmission et des tests de décisions successives.

### P0 - Mise en service des inscriptions et des notifications à préparer

**Sujet :** validation e-mail page 5 ; notifications pages 9-11 ; décisions aux référents page 22.

**Constat :** [le lanceur local](../scripts/secrets.mjs) utilise `MAIL_MAILER=log` par défaut. La préparation SMTP ajoutée ensuite accepte Gmail uniquement avec un mot de passe d’application chiffré et un destinataire de recette unique. Sans ce paramétrage, les notifications n’arrivent pas dans une boîte mail. La migration et le premier compte d’administration ne sont pas appliqués automatiquement. Si le nouveau code est déployé sans ses tables, les inscriptions sont bloquées avec une réponse 503 plutôt que créées sans contrôle.

**À faire :** appliquer la migration dédiée, créer les comptes internes et faire une recette sur une base de test. Pour le déploiement réel, configurer un envoi SMTP ou un prestataire, tester la réception des liens signés et des décisions et prévoir la reprise des envois échoués. Ne pas utiliser le lanceur local comme procédure de production. Vérifier également l’URL publique et HTTPS pour les liens envoyés.

## 3. Règles métier encore incomplètes

### P1 - Lieu et créneau ignorés lors d’une candidature

**Sujet :** pages 8-9 : chaque couple lieu/créneau est une offre distincte ; le bénévole doit choisir l’offre qui lui correspond.

**Constat :** [le détail de mission](../resources/views/mission-detail.blade.php) transmet le lieu choisi, mais `candidater` dans [EngagementController](../app/Http/Controllers/EngagementController.php) sélectionne la première offre de la mission. Le lieu choisi n’est ni validé ni utilisé pour sélectionner cette offre.

**À faire :** transmettre un identifiant `idoffremission`, contrôler son appartenance à la mission et sa cohérence avec le lieu/créneau choisi, puis enregistrer l’engagement sur cette offre. Refuser les identifiants d’une autre mission. Tester une annonce avec deux lieux et plusieurs créneaux.

### P1 - Cycle de vie des candidatures et messagerie incomplets

**Sujet :** pages 9-10, 15-16 et 23-24 : réponse, archive, participation, réalisation, délai Découverte, échanges et suivi nominatif.

**Constat :** les modèles de conversation et de message existent, mais [les routes](../routes/web.php) n’offrent pas de messagerie de lecture/réponse, ni de transitions complètes de candidature. `candidater` utilise `EN_COURS` et `A_VERIFIER` sans réaliser les étapes décrites dans le sujet. Le tableau de bord bénévole ne montre pas les mises en relation.

**À faire :** définir les transitions autorisées et centraliser leur exécution ; construire les écrans de messagerie des deux espaces ; contrôler les participants à chaque lecture et écriture. Ajouter archive motivée, retrait, réponse, validation de participation à J+15, mission accomplie et attestation. Les coordonnées ne doivent pas apparaître publiquement. Mettre les statuts et libellés de l’interface en cohérence avec ce cycle.

### P1 - Automatisations et délais non exécutés

**Sujet :** rappels J-3/J-1 et réponse aux candidatures pages 9-11 ; correction sous 7 jours, archivage des annonces, confirmation trimestrielle pages 22-24.

**Constat :** [Console/Kernel](../app/Console/Kernel.php) ne planifie aucun traitement. Les nouveaux dossiers affichent des échéances, mais aucune tâche ne relance le juridique, ne remet une annonce non corrigée en brouillon ou n’archive les missions terminées. Les décisions administratives sont notifiées après transaction, sans file de reprise dédiée.

**À faire :** ajouter des commandes idempotentes, un planificateur et une file de tâches ; calculer chaque date à partir de l’événement prévu par le sujet ; éviter les doubles envois et tracer les relances. Couvrir les changements de jour, les délais, les reprises et la distinction jours calendaires/jours ouvrés. Définir aussi le calendrier des jours fériés : les deux jours de Diffusion sont actuellement comptés hors week-end uniquement.

### P1 - Désinscription absente

**Sujet :** pages 9 et 23 : désinscription avant la mission et libération de la place.

**Constat :** l’inscription directe contrôle la capacité, mais aucun endpoint de désinscription n’apparaît dans les routes. La présence d’un modèle `Inscription` ne suffit pas à réaliser cette action.

**À faire :** proposer l’annulation par le bénévole propriétaire de l’engagement, avant la limite définie dans le sujet ; verrouiller l’offre pendant la transition, conserver l’historique et prévenir l’association. Tester l’annulation à la limite du délai et le retour d’une place disponible.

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

**Constat :** le formulaire de profil est développé, mais le tableau de bord reste composé de liens vers le compte, la recherche et le profil. Le taux de complétion, les suggestions personnalisées, les alertes et le suivi des mises en relation ne sont pas calculés. Aucun parcours associatif de recherche de bénévoles n’est disponible pour vérifier le masquage des indisponibles.

**À faire :** définir les champs qui comptent dans la complétion ; construire les indicateurs et suggestions ; appliquer l’indisponibilité dans toutes les futures recherches et prises de contact. Ajouter les plafonds de contacts quotidiens par formule et le bandeau « nouveau bénévole ».

### P2 - Localisation du bénévole et cohérence des données

**Constat :** `trouverOuCreerLieu` dans [ProfilBenevoleController](../app/Http/Controllers/ProfilBenevoleController.php) réutilise le premier lieu de même ville/code postal sans vérifier que sa rue est vide ou que ses coordonnées sont suffisamment arrondies. Le commentaire promet donc une précision limitée que la réutilisation ne garantit pas. Les suppressions de photos sont effectuées pendant une transaction SQL alors que le système de fichiers ne participe pas à son rollback.

**À faire :** distinguer un lieu de commune d’une adresse de structure ou de mission ; imposer la règle de précision aux lieux réutilisés ; déplacer les suppressions de fichiers après commit et tester les échecs. Ne pas réécrire en masse les lieux existants, qui peuvent être partagés.

### P2 - Créneaux, activités et modification d’annonces à enrichir

**Sujet :** pages 4, 9 et 13-15 : plusieurs activités, plusieurs lieux et créneaux.

**Constat :** la création gère plusieurs activités et plusieurs créneaux pour l’inscription directe, mais un seul lieu. Les activités ne sont pas obligatoires alors que le sujet caractérise une mission par un ou plusieurs types. Le formulaire de modification protège les inscriptions en conservant nature, lieux et créneaux, mais ne couvre donc pas une édition complète.

**À faire :** proposer la création d’offres lieu/créneau explicites, rendre au moins une activité obligatoire à la soumission et valider les chevauchements/horaires utiles. Prévoir une édition des créneaux avec traitement des inscrits et notifications, plutôt que modifier silencieusement les conditions d’un engagement. Le caractère sensible et les justificatifs doivent suivre le même circuit de revalidation.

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
