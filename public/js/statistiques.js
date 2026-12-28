import { preparer } from './statistiques-modele.js';
import { vues } from './statistiques-vues.js';

const racine = document.querySelector('#statistiques');
const etat = document.querySelector('#etat-stats');
const filtres = document.querySelector('#filtres-stats');
const resultats = document.querySelector('#resultats-stats');
const liens = [...racine.querySelectorAll('nav a')];
let donnees, minuterie, lectureEnCours = false, prochaine = 0;
let selection = {};

function onglet() {
    const cle = location.hash.slice(1);
    return Object.hasOwn(vues, cle) ? cle : 'missions';
}

function afficher() {
    const page = onglet();
    for (const lien of liens) {
        if (lien.hash === '#' + page) lien.setAttribute('aria-current', 'page');
        else lien.removeAttribute('aria-current');
    }
    if (!donnees) return;
    const actif = document.activeElement?.name;
    filtres.replaceChildren();
    function filtre(nom, titre, choix, tous) {
        const label = document.createElement('label');
        label.textContent = titre;
        const liste = document.createElement('select');
        liste.name = nom;
        liste.add(new Option(tous, ''));
        for (const [valeur, texte] of choix) liste.add(new Option(texte, valeur));
        liste.value = selection[nom] || '';
        if (!liste.value) {
            liste.selectedIndex = 0;
            delete selection[nom];
        }
        label.append(liste);
        filtres.append(label);
        if (actif === nom) liste.focus({preventScroll: true});
    }
    if (page !== 'abonnements') filtre('domaine', 'Domaine', donnees.Domaine, 'Tous les domaines');
    if (page === 'missions') filtre('activite', 'Activité', donnees.Activite, 'Toutes les activités');
    if (page === 'participations') {
        filtre('mois', 'Mois de validation', [...donnees.Periode].reverse(), 'Tout l’historique');
        filtre('departement', 'Département', donnees.Departement, 'Tous les départements');
    }
    if (page === 'abonnements') {
        filtre('formule', 'Formule', donnees.Formule, 'Toutes les formules');
        filtre('territoire', 'Département', new Map(donnees.Territoire.map(l => [l[1],l[3]])), 'Tous les départements');
        filtre('ville', 'Ville', donnees.Territoire.filter(l => !selection.territoire || l[1] === selection.territoire)
            .map(([cle, dep, nom]) => [cle, nom + ' (' + dep + ')']).sort((a,b) => a[1].localeCompare(b[1], 'fr')), 'Toutes les villes');
    }
    const bouton = document.createElement('button');
    bouton.textContent = 'Réinitialiser';
    bouton.disabled = !Object.keys(selection).length;
    bouton.onclick = () => { selection = {}; afficher(); };
    filtres.append(bouton);
    resultats.innerHTML = vues[page](donnees, selection);
}

filtres.addEventListener('change', ({target}) => {
    selection[target.name] = target.value;
    afficher();
});
window.addEventListener('hashchange', () => { selection = {}; afficher(); });

async function actualiser() {
    if (lectureEnCours || document.hidden) return;
    clearTimeout(minuterie);
    lectureEnCours = true;
    let delai = 60;
    try {
        const reponse = await fetch(racine.dataset.source, {
            headers: {Accept: 'application/json'}, cache: 'no-store', signal: AbortSignal.timeout(40000),
        });
        if ([401,403].includes(reponse.status) || reponse.redirected) {
            donnees = null;
            resultats.replaceChildren();
            filtres.replaceChildren();
            etat.dataset.etat = 'erreur';
            etat.textContent = 'Accès interrompu. Reconnectez-vous pour consulter les statistiques.';
            prochaine = Infinity;
            return;
        }
        if (!reponse.ok) throw Error();
        const data = await reponse.json();
        if (donnees?.actualisation !== data.actualisation) {
            donnees = preparer(data, data.departements);
            afficher();
        }
        const heure = new Date(data.actualisation * 1000).toLocaleString('fr-FR', {dateStyle:'short', timeStyle:'short'});
        etat.textContent = `Données du ${heure} · Actualisation automatique toutes les 5 min`;
        etat.dataset.etat = 'ok';
        delai = data.prochaineLecture;
    } catch {
        etat.dataset.etat = 'erreur';
        const dernier = donnees ? 'Dernières données conservées du ' + new Date(donnees.actualisation * 1000).toLocaleString('fr-FR') + '. ' : '';
        etat.textContent = dernier + 'Actualisation indisponible. Nouvel essai dans une minute.';
    } finally {
        lectureEnCours = false;
    }
    prochaine = Date.now() + delai * 1000;
    minuterie = setTimeout(actualiser, delai * 1000);
}
document.addEventListener('visibilitychange', () => {
    if (!document.hidden && Date.now() >= prochaine) actualiser();
});
afficher();
actualiser();
