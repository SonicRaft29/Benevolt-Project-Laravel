(() => {
    const champ = document.getElementById('recherche-adresse');
    const liste = document.getElementById('adresse-suggestions');
    if (!champ || !liste) return;
    let minuteur;
    let requete;
    let version = 0;
    const ids = ['rue', 'ville', 'codepostal', 'latitude', 'longitude'];
    champ.addEventListener('input', () => {
        clearTimeout(minuteur);
        requete?.abort();
        const generation = ++version;
        const texte = champ.value.trim();
        liste.hidden = true;
        if (texte.length < 3) return;
        minuteur = setTimeout(async () => {
            requete = new AbortController();
            try {
                const reponse = await fetch('https://data.geopf.fr/geocodage/search?limit=5&q=' + encodeURIComponent(texte), { signal: requete.signal });
                if (!reponse.ok) throw new Error('Adresse indisponible');
                const donnees = await reponse.json();
                if (generation !== version) return;
                liste.replaceChildren();
                (donnees.features || []).forEach(resultat => {
                    const p = resultat.properties;
                    const coordonnees = resultat.geometry?.coordinates;
                    if (!p?.city || !p.postcode || !Array.isArray(coordonnees)) return;
                    const item = document.createElement('li');
                    item.textContent = p.label;
                    item.setAttribute('role', 'option');
                    item.tabIndex = 0;
                    const choisir = () => {
                        const valeurs = [p.type === 'municipality' ? '' : (p.name || p.street || ''), p.city, p.postcode, coordonnees[1], coordonnees[0]];
                        ids.forEach((id, i) => { document.getElementById(id).value = valeurs[i]; });
                        champ.value = p.label;
                        liste.hidden = true;
                        document.getElementById('rue').focus();
                    };
                    item.addEventListener('click', choisir);
                    item.addEventListener('keydown', e => {
                        if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); choisir(); }
                    });
                    liste.appendChild(item);
                });
                liste.hidden = liste.children.length === 0;
            } catch (erreur) {
                if (generation === version) liste.hidden = true;
            }
        }, 300);
    });
    ['rue', 'ville', 'codepostal'].forEach(id => {
        document.getElementById(id).addEventListener('input', () => {
            document.getElementById('latitude').value = '';
            document.getElementById('longitude').value = '';
            champ.value = '';
            liste.hidden = true;
            ++version;
            requete?.abort();
        });
    });
    document.addEventListener('click', e => {
        if (e.target !== champ && !liste.contains(e.target)) liste.hidden = true;
    });
    champ.addEventListener('keydown', e => { if (e.key === 'Escape') liste.hidden = true; });
})();
