-- Une seule instruction dans une transaction en lecture seule.
-- Les clés des missions sont locales à la photographie. La jointure externe
-- conserve les missions publiées dont l'activité reste à renseigner.
WITH missions AS (
    SELECT dense_rank() OVER (ORDER BY m.idmission) AS mission,
           a.codedomaine AS domaine, coalesce(ma.codeactivite::text, '-') AS activite
    FROM mission m
    JOIN association a USING (idassociation)
    LEFT JOIN mobiliser_activite ma USING (idmission)
    WHERE m.statut = 'PUBLIEE'
), relations AS (
    SELECT to_char(e.date_creation, 'YYYY-MM') AS mois, a.codedomaine AS domaine,
           coalesce(c.statut::text, 'SANS_CANDIDATURE') AS statut, count(*) AS nombre
    FROM engagement e
    JOIN offre_mission o USING (idoffremission)
    JOIN mission m USING (idmission)
    JOIN association a USING (idassociation)
    LEFT JOIN candidature c USING (idengagement)
    GROUP BY 1, 2, 3
), validations AS (
    SELECT to_char(p.date_validation, 'YYYY-MM') AS mois, a.codedomaine AS domaine,
           coalesce(l.departement::text, 'Inconnu') AS departement,
           (p.date_validation::date > current_date - interval '12 months'
            AND p.date_validation::date <= current_date)::int AS recent, count(*) AS nombre
    FROM participation p
    JOIN engagement e USING (idengagement)
    JOIN offre_mission o USING (idoffremission)
    JOIN mission m USING (idmission)
    JOIN association a USING (idassociation)
    LEFT JOIN lieu l ON l.idlieu = coalesce(o.idlieu, a.idlieu)
    WHERE p.date_validation IS NOT NULL
    GROUP BY 1, 2, 3, 4
), contrats AS (
    SELECT ab.idabonnement, ab.codeformule AS formule, ab.statut, f.prix_annuel,
           coalesce(l.departement::text, 'Inconnu') AS departement,
           coalesce(l.ville, 'Inconnue') AS ville
    FROM abonnement ab
    JOIN association a USING (idassociation)
    JOIN formule f USING (codeformule)
    LEFT JOIN lieu l ON l.idlieu = a.idlieu
), abonnements AS (
    SELECT formule, departement, ville, count(*) AS nombre, sum(prix_annuel) AS montant
    FROM contrats WHERE statut = 'ACTIF' GROUP BY 1, 2, 3
), paiements AS (
    SELECT formule, departement, ville, sum(p.montant) AS montant
    FROM paiement p JOIN contrats USING (idabonnement)
    WHERE p.statut = 'VALIDE' GROUP BY 1, 2, 3
)
SELECT json_build_object(
    'date', current_date,
    'Domaine', (SELECT json_agg(json_build_array(codedomaine, libelle) ORDER BY codedomaine) FROM domaine),
    'Activite', (SELECT json_agg(json_build_array(codeactivite, libelle) ORDER BY codeactivite) FROM type_activite),
    'Formule', (SELECT json_agg(json_build_array(codeformule) ORDER BY codeformule) FROM formule),
    'Missions', (SELECT json_agg(json_build_array(mission, domaine, activite) ORDER BY mission, activite) FROM missions),
    'Relations', (SELECT json_agg(json_build_array(mois, domaine, statut, nombre) ORDER BY mois, domaine, statut) FROM relations),
    'Validations', (SELECT json_agg(json_build_array(mois, domaine, departement, recent, nombre) ORDER BY mois, domaine, departement, recent) FROM validations),
    'Abonnements', (SELECT json_agg(json_build_array(formule, departement, ville, nombre, montant) ORDER BY formule, departement, ville) FROM abonnements),
    'Paiements', (SELECT json_agg(json_build_array(formule, departement, ville, montant) ORDER BY formule, departement, ville) FROM paiements),
    'controle', json_build_array(
        (SELECT count(*) FROM mission WHERE statut = 'PUBLIEE'),
        (SELECT count(*) FROM engagement),
        (SELECT count(*) FROM participation WHERE date_validation IS NOT NULL),
        (SELECT count(*) FROM abonnement WHERE statut = 'ACTIF'),
        (SELECT sum(montant) FROM paiement WHERE statut = 'VALIDE'),
        (SELECT count(*) FROM candidature)
    )
);
