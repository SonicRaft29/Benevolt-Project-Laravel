import { readFileSync, writeFileSync, mkdirSync } from 'node:fs';
import { spawnSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';
import { loadPasswordSecrets } from '../scripts/password-secrets.mjs';
import assert from 'node:assert/strict';

process.chdir(fileURLToPath(new URL('.', import.meta.url)));

function extraire() {
    const db = loadPasswordSecrets('../secrets/dev.age');
    const env = {
        ...process.env, PGHOST: db.DB_HOST, PGPORT: db.DB_PORT, PGDATABASE: db.DB_DATABASE,
        PGUSER: db.DB_USERNAME, PGPASSWORD: db.DB_PASSWORD, PGSSLMODE: db.DB_SSLMODE,
        PGCLIENTENCODING: 'UTF8', PGCONNECT_TIMEOUT: '10',
        PGOPTIONS: '-c default_transaction_read_only=on -c statement_timeout=30000',
    };
    if (db.DB_SSLROOTCERT) env.PGSSLROOTCERT = db.DB_SSLROOTCERT;
    const sql = readFileSync('instantane.sql', 'utf8');
    const result = spawnSync(process.env.PSQL || 'psql', ['-XwAtq', '-v', 'ON_ERROR_STOP=1'], {
        env, encoding: 'utf8', maxBuffer: 32 * 1024 * 1024,
        input: `BEGIN ISOLATION LEVEL REPEATABLE READ READ ONLY;
SET LOCAL search_path TO "${db.DB_SEARCH_PATH}",pg_catalog;
${sql}
ROLLBACK;`,
    });
    if (result.status !== 0) throw new Error('Lecture impossible. Vérifier psql, la connexion et les droits SELECT.');
    return JSON.parse(result.stdout);
}

const schema = {
    Domaine: 'Code Libelle',
    Activite: 'Code Libelle',
    Formule: 'Formule',
    Periode: 'Mois',
    Territoire: 'Cle Departement Ville',
    Departement: 'Departement',
    Missions: 'Mission:int64 Domaine Activite',
    Relations: 'Mois Domaine Statut Nombre:int64',
    Validations: 'Mois Domaine Departement Recent:int64 Nombre:int64',
    Abonnements: 'Formule Cle Nombre:int64 Montant:decimal',
    Paiements: 'Formule Cle Montant:decimal',
};

const liens = {
    'Domaine.Code': ['Missions.Domaine', 'Relations.Domaine', 'Validations.Domaine'],
    'Activite.Code': ['Missions.Activite'],
    'Formule.Formule': ['Abonnements.Formule', 'Paiements.Formule'],
    'Periode.Mois': ['Relations.Mois', 'Validations.Mois'],
    'Territoire.Cle': ['Abonnements.Cle', 'Paiements.Cle'],
    'Departement.Departement': ['Validations.Departement'],
};

const mesures = {
    Missions: {
        'Missions publiées': 'DISTINCTCOUNT(Missions[Mission])',
        'Domaines sans mission': 'COALESCE(COUNTROWS(FILTER(VALUES(Domaine[Code]), ISBLANK([Missions publiées]))), 0)',
    },
    Relations: {
        'Mises en relation': 'SUM(Relations[Nombre])',
        'Candidatures': 'CALCULATE([Mises en relation], KEEPFILTERS(Relations[Statut] <> "SANS_CANDIDATURE"))',
        'Acceptées': 'CALCULATE([Candidatures], Relations[Statut] IN {"ACCEPTEE", "PARTICIPATION_VALIDEE"})',
        'Refusées': 'COALESCE(CALCULATE([Candidatures], Relations[Statut] = "REFUSEE"), 0)',
        'Taux d’acceptation': 'DIVIDE(COALESCE([Acceptées], 0), [Candidatures])',
    },
    Validations: {
        'Participations validées': 'SUM(Validations[Nombre])',
        'Validées sur 12 mois': 'CALCULATE([Participations validées], Validations[Recent] = 1)',
        'Ratio validations / relations': 'DIVIDE([Participations validées], [Mises en relation])',
    },
    Abonnements: {
        'Abonnements actifs': 'SUM(Abonnements[Nombre])',
        'CA théorique': 'SUM(Abonnements[Montant])',
    },
    Paiements: { 'CA encaissé': 'SUM(Paiements[Montant])' },
};

const uniques = values => [...new Set(values)].sort();
const somme = rows => rows.reduce((total, row) => total + row.at(-1), 0);
const cle = (dep, ville) => dep + ' | ' + ville;

function preparer(data) {
    for (const nom of Object.keys(schema)) data[nom] ??= [];
    assert.deepEqual([
        uniques(data.Missions.map(r => r[0])).length, somme(data.Relations), somme(data.Validations),
        somme(data.Abonnements.map(r => r.slice(0, -1))), +somme(data.Paiements).toFixed(2),
        somme(data.Relations.filter(r => r[2] !== 'SANS_CANDIDATURE')),
    ], data.controle.map(v => v ?? 0), 'Totaux incompatibles avec PostgreSQL');
    if (data.Missions.some(r => r[2] === '-')) data.Activite.push(['-', 'Non renseignée']);
    data.Periode = uniques([...data.Relations, ...data.Validations].map(r => r[0])).map(m => [m]);
    data.Departement = uniques(data.Validations.map(r => r[2])).map(d => [d]);
    const lieux = new Map();
    for (const nom of ['Abonnements', 'Paiements']) {
        data[nom] = data[nom].map(([formule, dep, ville, ...reste]) => {
            const id = cle(dep, ville);
            lieux.set(id, [id, dep, ville]);
            return [formule, id, ...reste];
        });
    }
    data.Territoire = [...lieux.values()];
    for (const [dimension, faits] of Object.entries(liens)) {
        const ids = data[dimension.split('.')[0]].map(r => r[0].toUpperCase());
        assert.equal(new Set(ids).size, ids.length, dimension);
        for (const fait of faits) {
            const [table, champ] = fait.split('.');
            const index = schema[table].split(' ').indexOf(champ);
            assert(data[table].every(r => ids.includes(r[index].toUpperCase())), fait);
        }
    }
}

function valeur(v) {
    if (typeof v === 'number') return String(v);
    assert.equal(typeof v, 'string');
    return '"' + v.replaceAll('"', '""').replaceAll('#(', '#(#)(').replace(/[\r\n]/g, ' ') + '"';
}

function table(nom, lignes) {
    const types = { string: 'text', int64: 'Int64.Type', decimal: 'Currency.Type' };
    const champs = schema[nom].split(' ').map(item => item.split(':'));
    let texte = 'table ' + nom + '\n';
    const signature = champs.map(([champ, type = 'string']) => {
        texte += `\n\tcolumn ${champ}\n\t\tdataType: ${type}\n\t\tsummarizeBy: none\n\t\tsourceColumn: ${champ}\n`;
        return champ + ' = ' + types[type];
    });
    for (const [mesure, dax] of Object.entries(mesures[nom] || {})) {
        const format = /^(Taux|Ratio)/.test(mesure) ? '0.0%' : mesure.startsWith('CA ') ? '#,0.00 €' : '#,0';
        texte += `\n\tmeasure '${mesure}' = ${dax}\n\t\tformatString: ${format}\n`;
    }
    const rows = lignes.map(r => '\t\t\t\t{' + r.map(valeur).join(', ') + '}');
    return texte + `\n\tpartition ${nom} = m
\t\tmode: import
\t\tsource =
\t\t\t#table(type table [${signature.join(', ')}], {
${rows.join(',\n')}
\t\t\t})
`;
}

export function generer(data) {
    preparer(data);
    const dir = 'Benevolt_BI.SemanticModel/definition';
    mkdirSync(dir + '/tables', {recursive: true});
    for (const nom of Object.keys(schema)) {
        writeFileSync(dir + '/tables/' + nom + '.tmdl', table(nom, data[nom]));
    }
    const relations = Object.entries(liens).flatMap(([dim, faits]) => faits.map(fait =>
        `relationship ${fait.replace('.', '_')}
\tfromColumn: ${fait}
\ttoColumn: ${dim}\n`));
    writeFileSync(dir + '/relationships.tmdl', relations.join('\n'));
    writeFileSync(dir + '/model.tmdl', `model Model
\tculture: fr-FR
\tdefaultPowerBIDataSourceVersion: powerBI_V3
\tsourceQueryCulture: fr-FR

\tannotation Instantane = ${data.date}

${Object.keys(schema).map(t => 'ref table ' + t).join('\n')}
`);
    console.log('Instantané vérifié', data.date, data.controle);
}

if (process.argv[1] === fileURLToPath(import.meta.url)) generer(extraire());
