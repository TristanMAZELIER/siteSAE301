/**
 * Accueil (D01 à D03, M03) : personnalisation de la visite.
 *
 * - les questions sans objet sont désactivées (durée en navigation libre, départ en visite guidée) ;
 * - en mode fauteuil roulant, les lieux de départ non accessibles sont désactivés ;
 * - aperçu du parcours généré, sans rechargement (GET /api/parcours.php) ;
 * - sur petit écran : assistant pas à pas (une question par écran, M03).
 * Le formulaire est ensuite envoyé normalement : la page fonctionne aussi sans JavaScript.
 */
import { qs, qsa, cloner, remplir, formatDuree, pluriel } from './ui.js';
import { lire } from './api.js';

const NIVEAUX = { 0: 'Rez-de-chaussée', 1: '1er étage', 2: '2e étage', 3: '3e étage' };
const nomNiveau = (etage) => NIVEAUX[etage] || `Niveau ${etage}`;

const formulaire = qs('[data-assistant]');
if (formulaire) {
    initialiserPersonnalisation(formulaire);
}

function initialiserPersonnalisation(form) {
    const etapes = qsa('[data-etape]', form);
    const etapeDuree = qs('[data-etape-duree]', form);
    const etapeDepart = qs('[data-etape-depart]', form);
    const progression = qs('[data-assistant-progression]', form);
    const numero = qs('[data-assistant-numero]', form);
    const total = qs('[data-assistant-total]', form);
    const barre = qs('[data-assistant-barre]', form);
    const boutonPrecedent = qs('[data-assistant-precedent]', form);
    const boutonSuivant = qs('[data-assistant-suivant]', form);
    const boutonValider = qs('[data-assistant-valider]', form);
    const apercu = qs('[data-apercu]', form);
    const resume = qs('[data-apercu-resume]', form);
    const liste = qs('[data-apercu-liste]', form);
    const ignorees = qs('[data-apercu-ignorees]', form);
    const casePmr = qs('#pmr', form);
    const depart = qs('#depart', form);
    const ecranEtroit = window.matchMedia('(max-width: 47.99em)');
    let indexCourant = 0;
    let requeteApercu = null;

    const formation = () => {
        const choix = form.querySelector('input[name="formation"]:checked');

        return choix ? choix.value : '';
    };
    const estGuidee = () => formation() !== '';
    const duree = () => {
        const choix = form.querySelector('input[name="duree"]:checked');

        return choix ? choix.value : 'libre';
    };
    const etapesActives = () => etapes.filter((etape) => (etape !== etapeDuree || estGuidee()) && (etape !== etapeDepart || !estGuidee()));

    /* ---------- Cohérence des champs ---------- */
    const mettreAJourChamps = () => {
        if (etapeDuree) {
            etapeDuree.disabled = !estGuidee();
        }
        if (etapeDepart) {
            etapeDepart.disabled = estGuidee();
        }
        if (depart && casePmr) {
            qsa('option[data-pmr="0"]', depart).forEach((option) => {
                option.disabled = casePmr.checked;
            });
            const choisie = depart.selectedOptions[0];
            if (casePmr.checked && choisie && choisie.dataset.pmr === '0') {
                const accessible = qsa('option', depart).find((option) => option.dataset.pmr === '1');
                if (accessible) {
                    depart.value = accessible.value;
                }
            }
        }
    };

    /* ---------- Aperçu du parcours ---------- */
    const afficherApercu = (parcours) => {
        liste.replaceChildren(...parcours.etapes.map((etape, index) => {
            const element = cloner('tpl-apercu-etape');
            element.classList.add(`dep-${etape.departement}`);
            remplir(element, {
                numero: index + 1,
                nom: etape.nom,
                meta: `${nomNiveau(etape.etage)} · ${formatDuree(etape.duree)}`,
            });

            return element;
        }));
        resume.textContent = `${pluriel(parcours.etapes.length, 'étape')} · environ ${formatDuree(parcours.duree_totale)}${parcours.pmr ? ' · parcours adapté au fauteuil roulant' : ''}.`;
        const parDuree = parcours.ignorees.filter((etape) => etape.raison === 'duree').length;
        const parAccessibilite = parcours.ignorees.filter((etape) => etape.raison === 'pmr').length;
        const remarques = [];
        if (parDuree > 0) {
            remarques.push(`${pluriel(parDuree, 'étape')} facultative${parDuree > 1 ? 's' : ''} ou secondaire${parDuree > 1 ? 's' : ''} retirée${parDuree > 1 ? 's' : ''} pour tenir dans le temps choisi`);
        }
        if (parAccessibilite > 0) {
            remarques.push(`${pluriel(parAccessibilite, 'lieu', 'lieux')} non accessible${parAccessibilite > 1 ? 's' : ''} en fauteuil retiré${parAccessibilite > 1 ? 's' : ''}`);
        }
        ignorees.hidden = remarques.length === 0;
        ignorees.textContent = remarques.length > 0 ? `${remarques.join(' ; ')}.` : '';
        apercu.hidden = false;
    };

    const mettreAJourApercu = async () => {
        if (!apercu) {
            return;
        }
        if (requeteApercu) {
            requeteApercu.abort();
            requeteApercu = null;
        }
        if (!estGuidee()) {
            liste.replaceChildren();
            ignorees.hidden = true;
            resume.textContent = 'Navigation libre : tu te déplaces où tu veux, à partir du lieu de départ choisi.';
            apercu.hidden = false;

            return;
        }
        const controleur = new AbortController();
        requeteApercu = controleur;
        try {
            const reponse = await lire('parcours.php', {
                formation: formation(),
                duree: duree(),
                pmr: casePmr && casePmr.checked ? 1 : null,
            }, { signal: controleur.signal });
            afficherApercu(reponse.parcours);
        } catch (erreur) {
            if (erreur.name !== 'AbortError') {
                apercu.hidden = true; // l'aperçu est un plus : le formulaire reste utilisable
            }
        } finally {
            if (requeteApercu === controleur) {
                requeteApercu = null;
            }
        }
    };

    /* ---------- Assistant pas à pas (petits écrans) ---------- */
    /** Numéros des pastilles : suivent l'assistant (1 sur 3…) ou reprennent l'ordre complet (1 à 4). */
    const numeroter = (actives) => {
        etapes.forEach((etape, position) => {
            const pastille = qs('.numero-etape', etape);
            if (pastille) {
                const rang = actives ? actives.indexOf(etape) : position;
                pastille.textContent = String(rang === -1 ? position + 1 : rang + 1);
            }
        });
    };

    const afficherEtape = (index, deplacerFocus = true) => {
        const actives = etapesActives();
        indexCourant = Math.max(0, Math.min(index, actives.length - 1));
        etapes.forEach((etape) => etape.classList.toggle('est-active', etape === actives[indexCourant]));
        numeroter(actives);
        numero.textContent = String(indexCourant + 1);
        total.textContent = String(actives.length);
        barre.style.transform = `scaleX(${(indexCourant + 1) / actives.length})`;
        const derniere = indexCourant === actives.length - 1;
        boutonPrecedent.hidden = indexCourant === 0;
        boutonSuivant.hidden = derniere;
        boutonValider.hidden = !derniere;
        if (apercu) {
            apercu.classList.toggle('est-masque-assistant', !derniere);
        }
        if (deplacerFocus) {
            const etape = actives[indexCourant];
            etape.tabIndex = -1;
            etape.focus();
        }
    };

    const appliquerMode = () => {
        const assistant = ecranEtroit.matches;
        form.classList.toggle('est-assistant', assistant);
        progression.hidden = !assistant;
        if (assistant) {
            afficherEtape(indexCourant, false);
        } else {
            etapes.forEach((etape) => etape.classList.remove('est-active'));
            numeroter(null);
            boutonPrecedent.hidden = true;
            boutonSuivant.hidden = true;
            boutonValider.hidden = false;
            if (apercu) {
                apercu.classList.remove('est-masque-assistant');
            }
        }
    };

    boutonSuivant.addEventListener('click', () => afficherEtape(indexCourant + 1));
    boutonPrecedent.addEventListener('click', () => afficherEtape(indexCourant - 1));

    // En mode assistant, Entrée dans une étape intermédiaire passe à la suivante au lieu d'envoyer.
    form.addEventListener('keydown', (evenement) => {
        if (evenement.key === 'Enter' && form.classList.contains('est-assistant') && !boutonSuivant.hidden
            && evenement.target instanceof HTMLInputElement) {
            evenement.preventDefault();
            afficherEtape(indexCourant + 1);
        }
    });

    form.addEventListener('change', (evenement) => {
        const nom = evenement.target.name;
        mettreAJourChamps();
        if (nom === 'formation' && form.classList.contains('est-assistant')) {
            // Le nombre d'étapes de l'assistant dépend du mode : on garde la question en cours.
            afficherEtape(indexCourant, false);
        }
        if (nom === 'formation' || nom === 'duree' || nom === 'pmr') {
            mettreAJourApercu();
        }
    });

    ecranEtroit.addEventListener('change', appliquerMode);
    mettreAJourChamps();
    appliquerMode();
    mettreAJourApercu();
}
