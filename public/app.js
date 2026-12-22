/*
 * TOUT CE QUI BOUGE dans la page, sans bibliothèque.
 *
 *   1. Fenêtres (suppression, aide) et bulle des graphiques — sur toutes les pages
 *   2. La feuille « Suivi » :
 *        a. plier / déplier, niveaux 1 2 3 4, recherche et filtre par famille
 *        b. la sélection comme dans un tableur (flèches, Maj, glisser, Ctrl + C) et la bulle du calcul
 *        c. la saisie de l'avancement, enregistrée aussitôt sur le serveur
 *
 * Le navigateur ne calcule rien : il envoie la saisie au serveur (public/index.php),
 * qui répond avec les nouveaux chiffres déjà mis en forme.
 */

// ---------- 1. Fenêtres et bulle ----------

document.addEventListener('click', (evenement) => {
    const ouvre = evenement.target.closest('[data-ouvre]');
    if (ouvre) document.getElementById(ouvre.dataset.ouvre).showModal();

    const ferme = evenement.target.closest('[data-ferme]');
    if (ferme) ferme.closest('dialog').close();
});

// La bulle suit le doigt ou la souris au-dessus d'un élément qui porte « data-info ».
const bulle = document.getElementById('bulle');
document.addEventListener('pointermove', (evenement) => {
    const cible = evenement.target.closest ? evenement.target.closest('[data-info]') : null;
    if (!cible) {
        bulle.hidden = true;
        return;
    }
    bulle.textContent = cible.dataset.info;
    bulle.hidden = false;
    // On garde la bulle dans l'écran.
    const gauche = Math.min(evenement.clientX + 12, window.innerWidth - bulle.offsetWidth - 8);
    bulle.style.left = Math.max(8, gauche) + 'px';
    bulle.style.top = Math.max(8, evenement.clientY - bulle.offsetHeight - 10) + 'px';
});
document.addEventListener('pointerleave', () => (bulle.hidden = true));

// ---------- 2. La feuille « Suivi » ----------

const grille = document.getElementById('grille');
if (grille) preparerLeSuivi();

function preparerLeSuivi() {
    const rangees = Array.from(grille.tBodies[0].rows);
    const recherche = document.getElementById('recherche');
    const choixFamille = document.getElementById('famille');
    const boutonsNiveau = Array.from(document.querySelectorAll('.niveaux button'));
    const etat = document.getElementById('etat');

    // ----- a. Ce qui est visible -----

    /**
     * Décide, de haut en bas, quelles rangées sont affichées. Une rangée est visible si
     * ses parents sont dépliés et si son groupe passe la recherche et le filtre de famille.
     */
    function afficher() {
        const texte = recherche.value.trim().toLowerCase();
        const famille = choixFamille.value;
        // Pendant une recherche, tout ce qui correspond est déplié d'office.
        const estOuvert = (rangee) => texte !== '' || !rangee.classList.contains('replie');

        let familleGardee = false;
        let familleOuverte = false;
        let groupeVisible = false;
        let groupeOuvert = false;
        let ligneVisible = false;
        let ligneDepliee = false;
        let nombreDeGroupes = 0;

        for (const rangee of rangees) {
            switch (rangee.dataset.niveau) {
                case '1':
                    familleGardee = (famille === '' || rangee.dataset.famille === famille) && rangee.dataset.texte.includes(texte);
                    familleOuverte = estOuvert(rangee);
                    rangee.hidden = !familleGardee;
                    break;
                case '2':
                    groupeVisible = familleGardee && rangee.dataset.texte.includes(texte);
                    groupeOuvert = estOuvert(rangee);
                    if (groupeVisible) nombreDeGroupes++;
                    rangee.hidden = !(groupeVisible && familleOuverte);
                    break;
                case '3':
                    ligneVisible = groupeVisible && familleOuverte && groupeOuvert;
                    ligneDepliee = rangee.classList.contains('deplie');
                    rangee.hidden = !ligneVisible;
                    break;
                case '4':
                    rangee.hidden = !(ligneVisible && ligneDepliee);
                    break;
            }
        }
        document.getElementById('aucun-resultat').hidden = nombreDeGroupes > 0;
        verifierLaSelection();
    }

    /** Plie ou déplie une rangée (famille, groupe ou ligne). */
    function basculer(rangee) {
        // Une ligne est repliée au départ (classe « deplie » quand ouverte) ; famille et groupe sont ouverts (classe « replie » quand fermés).
        const ouverte = rangee.dataset.niveau === '3' ? rangee.classList.toggle('deplie') : !rangee.classList.toggle('replie');
        rangee.querySelector('button.plie').setAttribute('aria-expanded', ouverte);
        afficher();
    }

    /** Boutons 1 2 3 4 : déplie toute la feuille jusqu'au niveau demandé. */
    function allerAuNiveau(niveau) {
        for (const rangee of rangees) {
            const bouton = rangee.querySelector('button.plie');
            if (!bouton) continue;
            const ouverte = Number(rangee.dataset.niveau) < niveau;
            rangee.classList.toggle(rangee.dataset.niveau === '3' ? 'deplie' : 'replie', rangee.dataset.niveau === '3' ? ouverte : !ouverte);
            bouton.setAttribute('aria-expanded', ouverte);
        }
        for (const bouton of boutonsNiveau) bouton.classList.toggle('actif', Number(bouton.dataset.niveau) === niveau);
        afficher();
    }

    recherche.addEventListener('input', afficher);
    choixFamille.addEventListener('change', afficher);
    for (const bouton of boutonsNiveau) {
        bouton.addEventListener('click', () => allerAuNiveau(Number(bouton.dataset.niveau)));
    }

    // ----- b. La sélection et la bulle du calcul -----

    const calcul = document.getElementById('calcul');
    const euros = (valeur) => Number(valeur).toLocaleString('fr-FR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' €';
    const pourcent = (valeur) => Number(valeur).toLocaleString('fr-FR', { maximumFractionDigits: 2 }) + ' %';
    const texteDe = (rangee, colonne) => rangee.querySelector(`[data-col="${colonne}"]`).textContent.trim();

    /**
     * Le calcul d'une case, avec ses vrais chiffres : [la règle, les chiffres].
     * Renvoie null pour une case qui n'est pas calculée (un nom, un chiffre repris du chiffrage).
     */
    function calculDe(rangee, colonne) {
        const { base, realise, pourcent: avancement } = rangee.dataset;
        if (base === undefined) return null;
        const estUneLigne = rangee.dataset.niveau === '3';

        switch (colonne) {
            case 'pourcent':
                return estUneLigne
                    ? [`Avancement saisi : ${pourcent(avancement)}`, `Réalisé = ${euros(base)} × ${pourcent(avancement)} = ${euros(realise)}`]
                    : ['Avancement = Réalisé ÷ Base', `${euros(realise)} ÷ ${euros(base)} = ${pourcent(avancement)}`];
            case 'realise':
                return estUneLigne
                    ? ['Réalisé = Base × Avancement', `${euros(base)} × ${pourcent(avancement)} = ${euros(realise)}`]
                    : ['Réalisé = somme des réalisés de ses lignes', `= ${euros(realise)}`];
            case 'reste':
                return ['Reste à faire = Base − Réalisé', `${euros(base)} − ${euros(realise)} = ${euros(base - realise)}`];
            case 'base':
                return estUneLigne
                    ? ['Base = Total + Montage', `${texteDe(rangee, 'total') || '0,00 €'} + ${texteDe(rangee, 'montage') || '0,00 €'} = ${euros(base)}`]
                    : ['Base = somme des bases (total + montage) de ses lignes', `= ${euros(base)}`];
            case 'part':
                return ['Part = Base ÷ Base de l’affaire', `${euros(base)} ÷ ${euros(rangees[0].dataset.base)} = ${texteDe(rangee, 'part')}`];
            default:
                return null;
        }
    }

    // La sélection, comme dans un tableur : une case active (cadre vert) et, quand on
    // l'étend (Maj + flèches, Maj + clic ou glisser), une plage qui va de l'ancre à la case active.
    const nombreDeColonnes = grille.tHead.rows[1].cells.length - 1;
    let rangeeActive = null;
    let colonneActive = 1;
    let ancreRangee = null;
    let ancreColonne = 1;
    /** La case active elle-même (celle de rangeeActive dans colonneActive). */
    let caseChoisie = null;

    const rangeesVisibles = () => rangees.filter((rangee) => !rangee.hidden);
    /** La case d'une rangée dans une colonne. Un article n'a qu'une case, qui occupe toute la largeur. */
    const caseDe = (rangee, colonne) => rangee.cells[Math.min(colonne, rangee.cells.length - 1)];

    /** Choisit une case. Avec « etendre », l'ancre ne bouge pas : la plage s'agrandit. */
    function choisir(rangee, colonne, etendre = false) {
        if (!etendre || ancreRangee === null) {
            ancreRangee = rangee;
            ancreColonne = colonne;
        }
        rangeeActive = rangee;
        colonneActive = colonne;
        caseChoisie = caseDe(rangee, colonne);
        dessinerLaSelection();
    }

    /** Les cases de la plage, rangée par rangée (les rangées repliées ou filtrées n'en font pas partie). */
    function casesDeLaPlage() {
        const visibles = rangeesVisibles();
        const active = visibles.indexOf(rangeeActive);
        const depart = visibles.includes(ancreRangee) ? visibles.indexOf(ancreRangee) : active;
        const gauche = Math.min(ancreColonne, colonneActive);
        const droite = Math.max(ancreColonne, colonneActive);

        return visibles.slice(Math.min(depart, active), Math.max(depart, active) + 1).map((rangee) => {
            const cases = [];
            for (let colonne = gauche; colonne <= droite; colonne++) {
                const cellule = caseDe(rangee, colonne);
                if (!cases.includes(cellule)) cases.push(cellule);
            }
            return cases;
        });
    }

    function dessinerLaSelection() {
        for (const cellule of grille.querySelectorAll('.selection, .plage')) cellule.classList.remove('selection', 'plage');
        if (caseChoisie === null) return;

        const cases = casesDeLaPlage().flat();
        if (cases.length > 1) cases.forEach((cellule) => cellule.classList.add('plage'));
        caseChoisie.classList.add('selection');
        amenerALEcran();

        // Une seule case : on montre son calcul. Plusieurs : on montre leur somme, en bas à droite.
        if (cases.length > 1) {
            cacherLeCalcul();
            direLaSomme(cases);
        } else {
            montrerLeCalcul();
        }
    }

    /**
     * Fait défiler la feuille juste assez pour voir la case active. On le fait à la main :
     * les en-têtes et la colonne A restent collés au bord et cacheraient la case.
     */
    function amenerALEcran() {
        const feuille = grille.parentElement;
        const cadreFeuille = feuille.getBoundingClientRect();
        const cadre = caseChoisie.getBoundingClientRect();

        // De haut en bas : sous les deux rangées d'en-tête, au-dessus du bas de la feuille.
        const haut = cadreFeuille.top + grille.tHead.offsetHeight;
        const bas = cadreFeuille.top + feuille.clientHeight;
        if (cadre.top < haut) feuille.scrollTop -= haut - cadre.top;
        else if (cadre.bottom > bas) feuille.scrollTop += cadre.bottom - bas;

        // De gauche à droite : la colonne A ramène tout à gauche ; les autres passent à droite de ce qui est collé.
        if (colonneActive === 1 || caseChoisie.colSpan > 1) {
            feuille.scrollLeft = 0;
            return;
        }
        const colonneA = rangeeActive.cells[1];
        const collee = getComputedStyle(colonneA).position === 'sticky' ? colonneA : rangeeActive.cells[0];
        const gauche = collee.getBoundingClientRect().right;
        const droite = cadreFeuille.left + feuille.clientWidth;
        if (cadre.left < gauche) feuille.scrollLeft -= gauche - cadre.left;
        else if (cadre.right > droite) feuille.scrollLeft += cadre.right - droite;
    }

    /** Après un filtre ou un pliage : si la case active n'est plus affichée, il n'y a plus de sélection. */
    function verifierLaSelection() {
        if (rangeeActive === null || !rangeeActive.hidden) return;
        rangeeActive = ancreRangee = caseChoisie = null;
        cacherLeCalcul();
        dessinerLaSelection();
    }

    /** Le texte d'une case : ce qui est saisi dans son champ, sinon ce qui est écrit. */
    function texteDeLaCase(cellule) {
        const champ = cellule.querySelector('input');
        const texte = champ ? champ.value + ' %' : cellule.textContent.trim().replace(/\s+/g, ' ');
        // Un nombre est copié sans espace de milliers (« 1234,56 € »), pour qu'un tableur le reconnaisse.
        return cellule.classList.contains('n') ? texte.replace(/\s/g, '').replace('€', ' €') : texte;
    }

    /** Barre d'état : la somme et la moyenne des nombres de la plage, comme dans un tableur. */
    function direLaSomme(cases) {
        const nombres = [];
        for (const cellule of cases) {
            if (!cellule.classList.contains('n')) continue;
            const chiffres = texteDeLaCase(cellule).replace(/[^0-9,-]/g, '');
            if (chiffres !== '') nombres.push(Number(chiffres.replace(',', '.')));
        }
        const ecrire = (valeur) => valeur.toLocaleString('fr-FR', { maximumFractionDigits: 2 });

        if (nombres.length < 2) {
            direEtat(`${cases.length} cases`);
            return;
        }
        const somme = nombres.reduce((total, valeur) => total + valeur, 0);
        direEtat(`Somme : ${ecrire(somme)} · Moyenne : ${ecrire(somme / nombres.length)} · Nb : ${nombres.length}`);
    }

    /** Affiche la bulle sous la case choisie (ou au-dessus s'il n'y a pas la place). */
    function montrerLeCalcul() {
        const rangee = caseChoisie ? caseChoisie.parentElement : null;
        const lignes = rangee ? calculDe(rangee, caseChoisie.dataset.col) : null;
        if (lignes === null) {
            calcul.hidden = true;
            return;
        }

        // On écrit avec textContent : un nom venu du fichier ne peut pas être pris pour du HTML.
        const paragraphes = [['calcul-titre', texteDe(rangee, 'nom').replace(/\s+/g, ' ')], ['calcul-regle', lignes[0]], ['calcul-chiffres', lignes[1]]];
        calcul.replaceChildren(...paragraphes.map(([classe, texte]) => {
            const paragraphe = document.createElement('p');
            paragraphe.className = classe;
            paragraphe.textContent = texte;
            return paragraphe;
        }));
        calcul.hidden = false;

        const cadre = caseChoisie.getBoundingClientRect();
        const feuille = grille.parentElement.getBoundingClientRect();
        if (cadre.bottom < feuille.top + 52 || cadre.top > feuille.bottom) {
            calcul.hidden = true;
            return;
        }
        const dessous = cadre.bottom + 6;
        const tientDessous = dessous + calcul.offsetHeight < window.innerHeight - 8;
        calcul.style.top = (tientDessous ? dessous : cadre.top - calcul.offsetHeight - 6) + 'px';
        calcul.style.left = Math.max(8, Math.min(cadre.left, window.innerWidth - calcul.offsetWidth - 8)) + 'px';
    }

    function cacherLeCalcul() {
        calcul.hidden = true;
    }

    // --- La souris : clic, Maj + clic, glisser ---

    grille.tabIndex = 0;   // la grille peut recevoir le clavier
    let glisse = false;

    grille.addEventListener('mousedown', (evenement) => {
        if (evenement.target.closest('button.plie')) return;
        const cellule = evenement.target.closest('tbody td');
        if (!cellule) return;

        choisir(cellule.parentElement, cellule.cellIndex, evenement.shiftKey);
        glisse = true;
        // Hors d'un champ de saisie, le clavier va à la grille : les flèches déplacent la sélection.
        if (!evenement.target.matches('input')) {
            evenement.preventDefault();
            grille.focus();
        }
    });
    grille.addEventListener('mouseover', (evenement) => {
        const cellule = glisse ? evenement.target.closest('tbody td') : null;
        if (cellule && cellule !== caseChoisie) choisir(cellule.parentElement, cellule.cellIndex, true);
    });
    document.addEventListener('mouseup', () => (glisse = false));

    grille.addEventListener('click', (evenement) => {
        const bouton = evenement.target.closest('button.plie');
        if (bouton) basculer(bouton.closest('tr'));
    });
    // Un champ qui reçoit le clavier (clic ou touche) : sa case devient la case active, son contenu est sélectionné.
    grille.addEventListener('focusin', (evenement) => {
        if (!evenement.target.matches('.c-pourcent input')) return;
        const cellule = evenement.target.closest('td');
        if (cellule !== caseChoisie) choisir(cellule.parentElement, cellule.cellIndex);
        evenement.target.select();
    });

    // --- Le clavier ---

    /** Déplace la case active d'un cran. Renvoie false si on est déjà au bord. */
    function deplacer(versLeBas, versLaDroite, etendre = false) {
        const visibles = rangeesVisibles();
        const rang = Math.max(0, Math.min(visibles.length - 1, visibles.indexOf(rangeeActive) + versLeBas));
        const colonne = Math.max(1, Math.min(nombreDeColonnes, colonneActive + versLaDroite));
        if (visibles[rang] === rangeeActive && colonne === colonneActive) return false;

        choisir(visibles[rang], colonne, etendre);
        return true;
    }

    const FLECHES = { ArrowUp: [-1, 0], ArrowDown: [1, 0], ArrowLeft: [0, -1], ArrowRight: [0, 1] };

    grille.addEventListener('keydown', (evenement) => {
        if (rangeeActive === null) return;
        const touche = evenement.key;

        // 1. On est en train de saisir dans un champ.
        if (evenement.target.matches('.c-pourcent input')) {
            if (touche === 'Escape') {
                // On annule la saisie : la case reprend sa valeur enregistrée.
                evenement.target.value = Number(rangeeActive.dataset.pourcent).toLocaleString('fr-FR', { maximumFractionDigits: 2 });
                evenement.preventDefault();
                grille.focus();
                return;
            }
            const sortie = { Enter: [1, 0], ArrowDown: [1, 0], ArrowUp: [-1, 0], Tab: [0, evenement.shiftKey ? -1 : 1] }[touche];
            if (!sortie) return;   // les autres touches (chiffres, flèches gauche / droite…) restent dans le champ

            evenement.preventDefault();
            grille.focus();        // quitter le champ enregistre la saisie
            deplacer(...sortie);
            return;
        }

        // 2. On se promène dans la grille.
        const champ = caseChoisie.querySelector('input');

        if (FLECHES[touche]) {
            evenement.preventDefault();
            deplacer(...FLECHES[touche], evenement.shiftKey);
        } else if (touche === 'Tab') {
            // Au bord de la grille, Tab reprend son rôle normal et sort de la grille.
            if (deplacer(0, evenement.shiftKey ? -1 : 1)) evenement.preventDefault();
        } else if (touche === 'Enter' || touche === 'F2') {
            evenement.preventDefault();
            if (champ) champ.focus();
            else if (touche === 'Enter') deplacer(1, 0);
        } else if (touche === 'Home' || touche === 'End') {
            evenement.preventDefault();
            choisir(rangeeActive, touche === 'Home' ? 1 : nombreDeColonnes, evenement.shiftKey);
        } else if (touche === ' ') {
            evenement.preventDefault();
            if (rangeeActive.querySelector('button.plie')) basculer(rangeeActive);
        } else if (touche === 'Escape') {
            cacherLeCalcul();
        } else if (champ && /^[0-9]$/.test(touche) && !evenement.ctrlKey && !evenement.metaKey) {
            // Taper un chiffre sur une case d'avancement commence la saisie : le chiffre remplace l'ancienne valeur.
            champ.focus();
        }
    });

    // Ctrl + C : la plage est copiée avec des tabulations, prête à coller dans Excel.
    document.addEventListener('copy', (evenement) => {
        if (caseChoisie === null || document.activeElement !== grille) return;
        evenement.clipboardData.setData('text/plain', casesDeLaPlage().map((cases) => cases.map(texteDeLaCase).join('\t')).join('\n'));
        evenement.preventDefault();
        direEtat('Copié');
    });

    // La bulle suit sa case quand on fait défiler, et se ferme quand on clique hors de la grille.
    grille.parentElement.addEventListener('scroll', () => {
        if (!calcul.hidden) montrerLeCalcul();
    });
    document.addEventListener('click', (evenement) => {
        if (!evenement.target.closest('#grille tbody')) cacherLeCalcul();
    });

    // ----- c. La saisie de l'avancement -----

    function direEtat(texte, erreur = false) {
        etat.textContent = texte;
        etat.classList.toggle('erreur', erreur);
    }

    /** Recopie dans une rangée les chiffres renvoyés par le serveur. */
    function appliquer(rangee, chiffres) {
        if (!rangee) return;
        rangee.dataset.realise = chiffres.realise;
        rangee.dataset.pourcent = chiffres.pourcent;
        rangee.classList.toggle('termine', chiffres.termine);

        rangee.querySelector('[data-c="realise"]').textContent = chiffres.realiseTexte;
        rangee.querySelector('[data-c="reste"]').textContent = chiffres.resteTexte;
        rangee.querySelector('.c-pourcent').style.setProperty('--p', chiffres.pourcent + '%');

        const texte = rangee.querySelector('[data-c="pourcent"]');
        if (texte) texte.textContent = chiffres.pourcentTexte;
    }

    /** Envoie l'avancement d'une ligne au serveur, puis met la page à jour. */
    async function enregistrer(rangee, saisie) {
        const champ = rangee.querySelector('.c-pourcent input');
        direEtat('Enregistrement…');

        try {
            const reponse = await fetch('./', {
                method: 'POST',
                body: new URLSearchParams({ action: 'avancement', affaire: grille.dataset.affaire, ligne: rangee.dataset.id, pourcent: saisie }),
            });
            const resultat = await reponse.json();
            if (!reponse.ok) throw new Error(resultat.erreur);

            champ.value = resultat.saisie;
            for (const [cle, chiffres] of Object.entries(resultat.rangees)) {
                appliquer(document.getElementById(cle), chiffres);
            }

            // La barre d'état en bas de page reprend le total de l'affaire.
            const total = resultat.rangees.affaire;
            document.getElementById('resume').textContent =
                `Avancement : ${total.pourcentTexte} · Réalisé : ${total.realiseTexte} · Reste : ${total.resteTexte}`;
            direEtat('Enregistré à ' + new Date().toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' }));
        } catch (erreur) {
            // Rien n'a été enregistré : on remet dans la case la dernière valeur connue.
            champ.value = Number(rangee.dataset.pourcent).toLocaleString('fr-FR', { maximumFractionDigits: 2 });
            direEtat(erreur instanceof TypeError ? 'Non enregistré : serveur injoignable' : 'Non enregistré : ' + erreur.message, true);
        }
        // Si la bulle du calcul est ouverte, elle reprend les nouveaux chiffres.
        if (!calcul.hidden) montrerLeCalcul();
    }

    grille.addEventListener('change', (evenement) => {
        if (evenement.target.matches('.c-pourcent input')) enregistrer(evenement.target.closest('tr'), evenement.target.value);
    });
}
