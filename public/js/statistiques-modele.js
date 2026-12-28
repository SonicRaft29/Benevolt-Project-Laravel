const uniques = values => [...new Set(values)].sort();
const somme = rows => rows.reduce((total, row) => total + row.at(-1), 0);
const cle = (dep, ville) => dep + ' | ' + ville;

// Même calendrier, mêmes clés et mêmes libellés pour Laravel et Power BI Desktop.
export function preparer(data, depts) {
    const nomDepartement = code => depts[code] ? code + ' · ' + depts[code] : code;
    for (const nom of ['Domaine','Activite','Formule','Missions','Relations','Validations','Abonnements','Paiements']) {
        data[nom] ??= [];
    }
    const totaux = [
        uniques(data.Missions.map(r => r[0])).length, somme(data.Relations), somme(data.Validations),
        somme(data.Abonnements.map(r => r.slice(0, -1))), +somme(data.Paiements).toFixed(2),
        somme(data.Abonnements.map(r => r.slice(0, -2))),
    ];
    if (data.controle?.length !== totaux.length || totaux.some((v, i) => v !== (data.controle[i] ?? 0))) {
        throw Error('Totaux incompatibles avec PostgreSQL');
    }
    if (data.Missions.some(r => r[2] === '-')) data.Activite.push(['-', 'Non renseignée']);
    if (!/^\d{4}-(0[1-9]|1[012])-\d{2}$/.test(data.date)) throw Error("Date incorrecte");
    const [annee, mois] = data.date.split('-').map(Number);
    const date = data.date.split('-').reverse().join('/');
    const fenetre = Array.from({length: 12}, (_, i) =>
        new Date(Date.UTC(annee, mois - 12 + i, 1)).toISOString().slice(0, 7));
    const historique = [...data.Relations, ...data.Validations].map(r => r[0]);
    const noms = ['Janv.', 'Févr.', 'Mars', 'Avr.', 'Mai', 'Juin', 'Juil.', 'Août', 'Sept.', 'Oct.', 'Nov.', 'Déc.'];
    data.Periode = uniques([...historique, ...fenetre]).map(m =>
        [m, noms[Number(m.slice(5)) - 1] + ' ' + m.slice(0, 4), Number(fenetre.includes(m)), date]);
    const libelles = { Sante: 'Santé', Education: 'Éducation', 'Culture / Loisirs': 'Culture et loisirs',
        'Solidarite / Insertion': 'Solidarité et insertion' };
    data.Domaine = data.Domaine.map(([code, nom]) => [code, libelles[nom] ?? nom]);
    const formules = { DECOUVERTE: 'Découverte', BASIQUE: 'Basique', CONFORT: 'Confort' };
    data.Formule = data.Formule.map(([code]) => [code, formules[code] ?? code]);
    data.Departement = uniques(data.Validations.map(r => r[2])).map(d => [d, nomDepartement(d)]);
    const lieux = new Map();
    for (const nom of ['Abonnements', 'Paiements']) {
        data[nom] = data[nom].map(([formule, dep, ville, ...reste]) => {
            const id = cle(dep, ville);
            lieux.set(id, [id, dep, ville, nomDepartement(dep)]);
            return [formule, id, ...reste];
        });
    }
    data.Territoire = [...lieux.values()];
    return data;
}
