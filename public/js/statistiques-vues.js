const echapper = valeur => String(valeur).replaceAll('&', '&amp;').replaceAll('<', '&lt;')
    .replaceAll('>', '&gt;').replaceAll('"', '&quot;').replaceAll("'", '&#39;');
const entier = new Intl.NumberFormat('fr-FR').format;
const euros = new Intl.NumberFormat('fr-FR', {style: 'currency', currency: 'EUR'}).format;
const somme = lignes => lignes.reduce((total, ligne) => total + ligne.at(-1), 0);
const distincts = lignes => new Set(lignes.map(ligne => ligne[0])).size;
const croissant = (a, b) => a[1] - b[1] || a[0].localeCompare(b[0], 'fr');
const encart = (titre, contenu) => `<section class="stats-carte"><h2>${echapper(titre)}</h2>${contenu}</section>`;
const indicateurs = valeurs => `<dl class="stats-kpi">${valeurs.map(([nom, valeur]) =>
    `<div><dt>${nom}</dt><dd>${typeof valeur === 'number' ? entier(valeur) : valeur}</dd></div>`).join('')}</dl>`;

function tableau(titre, colonnes, lignes) {
    const cellule = (valeur, balise) => `<${balise}>${echapper(valeur)}</${balise.split(' ')[0]}>`;
    return encart(titre, lignes.length ? `<div class="stats-table" tabindex="0" role="region" aria-label="${echapper(titre)}">
        <table><thead><tr>${colonnes.map(nom => cellule(nom, 'th scope="col"')).join('')}</tr></thead>
        <tbody>${lignes.map(ligne => `<tr>${ligne.map((v, i) => cellule(v, i ? 'td' : 'th scope="row"')).join('')}</tr>`).join('')}</tbody></table>
        </div>` : '<p>Aucune donnée pour cette sélection.</p>');
}

function barres(titre, lignes, format = entier) {
    const max = Math.max(1, ...lignes.map(l => l[1]));
    return encart(titre, lignes.map(([nom, valeur]) => `<div class="stats-barre">
        <span>${echapper(nom)}</span><i style="--part:${100 * valeur / max}%"></i><b>${format(valeur)}</b>
    </div>`).join('') || '<p>Aucune donnée pour cette sélection.</p>');
}

function matrice(titre, domaines, colonnes, lignes, compter) {
    const valeurs = domaines.map(([code, nom]) => {
        const groupe = lignes.filter(l => l[1] === code);
        return [nom, ...colonnes.map(([cle]) => compter(groupe.filter(l => l[2] === cle))), compter(groupe)];
    });
    return tableau(titre, ['Domaine', ...colonnes.map(c => c[1]), 'Total'], valeurs);
}

function missions(data, {activite, domaine}) {
    const lignes = data.Missions.filter(([, d, a]) => (!domaine || d === domaine) && (!activite || a === activite));
    const domaines = data.Domaine.filter(([id]) => !domaine || domaine === id);
    const activites = data.Activite.filter(([id]) => !activite || activite === id);
    const repartition = (liste, index) => liste.map(([id, nom]) =>
        [nom, distincts(lignes.filter(l => l[index] === id))]).sort(croissant);
    const couverts = new Set(lignes.map(l => l[1])).size;
    return indicateurs([['Missions publiées', distincts(lignes)], ['Domaines couverts', couverts],
        ['Domaines sans mission', domaines.length - couverts], ['Activité non précisée', distincts(lignes.filter(l => l[2] === '-'))]])
        + `<div class="stats-duo">${barres('Missions par domaine', repartition(domaines, 1))}
            ${barres('Missions par activité', repartition(activites, 2))}</div>`
        + matrice('Domaines et activités', domaines, activites, lignes, distincts)
        + '<p>Une mission peut relever de plusieurs activités. Chaque total la compte une seule fois.</p>';
}

function relations(data, {domaine}) {
    const volume = (lignes, mois) => somme(lignes.filter(l => l[0] === mois && (!domaine || domaine === l[1])));
    const mois = data.Periode.filter(l => l[2]).map(([id, nom]) =>
        [nom, volume(data.Relations, id), volume(data.Validations, id)]);
    const total = mois.reduce((s, l) => s + l[1], 0);
    const validees = somme(mois);
    const ratio = total ? (validees / total).toLocaleString('fr-FR', {style: 'percent', maximumFractionDigits: 1}) : '—';
    const max = Math.max(1, ...mois.flatMap(l => l.slice(1)));
    return indicateurs([['Mises en relation', total], ['Participations validées', validees], ['Validations / relations', ratio]])
        + encart('Les douze derniers mois', `<div class="stats-legende"><span>Mises en relation</span><span>Participations validées</span></div>
        <div class="stats-mois" tabindex="0" role="region" aria-label="Comparaison mensuelle">${mois.map(([nom, a, b]) =>
            `<div><div class="stats-paire">${[a,b].map(n => `<i style="--part:${100*n/max}%"><b>${n}</b></i>`).join('')}</div>
            ${nom.replace(' ', '<br>')}</div>`).join('')}</div>`)
        + '<p>Le mois en cours est inclus. Le ratio compare les volumes créés et validés, même si les validations concernent des engagements antérieurs.</p>'
        + tableau('Détail mensuel', ['Mois', 'Mises en relation', 'Participations validées'], mois);
}

function participations(data, {domaine, mois, departement}) {
    const lignes = data.Validations.filter(([m, d, dep]) =>
        (!mois || mois === m) && (!domaine || domaine === d) && (!departement || departement === dep));
    const domaines = data.Domaine.filter(([id]) => !domaine || domaine === id);
    const deps = data.Departement.filter(([id]) => lignes.some(l => l[2] === id));
    const repartition = (liste, index) => liste.map(([id, nom]) =>
        [nom, somme(lignes.filter(l => l[index] === id))]).sort(croissant).reverse();
    return indicateurs([['Participations validées', somme(lignes)], ['Départements identifiés', deps.filter(d => d[0] !== 'Inconnu').length],
        ['Département inconnu', somme(lignes.filter(l => l[2] === 'Inconnu'))]])
        + `<div class="stats-duo">${barres('Par département', repartition(deps, 2))}${barres('Par domaine', repartition(domaines, 1))}</div>`
        + matrice('Participations par domaine et département', domaines, deps, lignes, somme);
}

function abonnements(data, {formule, territoire, ville}) {
    const lieux = new Map(data.Territoire.map(l => [l[0], l]));
    const formules = new Map(data.Formule);
    const groupes = [new Map(), new Map(), new Map()];
    const total = [0, 0, 0, 0];
    function ajouter(code, cle, mesures) {
        const [, dep, nom, libelle] = lieux.get(cle);
        if ((formule && code !== formule) || (territoire && dep !== territoire) || (ville && cle !== ville)) return;
        const noms = [formules.get(code), libelle, nom + ' (' + dep + ')'];
        mesures.forEach((v, i) => total[i] += v);
        groupes.forEach((g, index) => {
            if (!g.has(noms[index])) g.set(noms[index], [0, 0, 0, 0]);
            const valeurs = g.get(noms[index]);
            mesures.forEach((v, i) => valeurs[i] += v);
        });
    }
    // Addition séparée des contrats et règlements, montants en centimes.
    data.Abonnements.forEach(([f, c, n, a, prix]) => ajouter(f, c, [n, a, Math.round(prix * 100), 0]));
    data.Paiements.forEach(([f, c, montant]) => ajouter(f, c, [0, 0, 0, Math.round(montant * 100)]));
    return indicateurs([['Abonnements', total[0]], ['Contrats actifs', total[1]], ['CA théorique annuel', euros(total[2]/100)], ['CA encaissé', euros(total[3]/100)]])
        + barres('Encaissements par formule', [...groupes[0]].map(([nom, v]) => [nom, v[3]/100]), euros)
        + groupes.map((g, i) => tableau(['Par formule', 'Par département', 'Par ville'][i],
            [['Formule', 'Département', 'Ville'][i], 'Contrats', 'Actifs', 'Tarif annuel', 'CA encaissé'],
            [...g].sort((a,b) => b[1][3] - a[1][3] || a[0].localeCompare(b[0], 'fr'))
                .map(([nom, [n, a, prix, ca]]) => [nom, n, a, euros(prix/100), euros(ca/100)]))).join('')
        + '<p>Le tarif annuel correspond aux contrats actifs. Le CA encaissé cumule les paiements validés au siège de chaque association.</p>';
}

export const vues = {missions, relations, participations, abonnements};
