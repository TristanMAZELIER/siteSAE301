/**
 * A03 — Éditeur de parcours d'une formation (RG02, RG03, scénario de Marc).
 *
 * Sans JavaScript, la page est un formulaire unique : position saisie à la main, case « Retirer »,
 * bouton « Enregistrer le brouillon ». Avec JavaScript :
 * - réordonnancement par glisser-déposer (poignée), boutons Monter / Descendre ou Alt + flèches ;
 * - ajout d'un lieu et retrait d'une étape sans rechargement (retrait annulable quelques secondes) ;
 * - brouillon enregistré automatiquement (PUT admin/etape.php) : vérifications et durées recalculées ;
 * - publication refusée tant qu'un point bloquant subsiste (lieu sans photo 360°, texte guide vide…) ;
 * - abandon du brouillon : retour à la version en ligne.
 */
import { qs, qsa, toast, annoncer, cloner, remplir, icone, pluriel, formatDuree, effacerErreurs, afficherErreurs, pendantEnvoi, defilement, mouvementReduit } from '../ui.js';
import { modifier, envoyer, supprimer, ErreurApi } from '../api.js';
import { donneesPage } from './admin.js';

const donnees = donneesPage();
const formulaire = qs('[data-formulaire-parcours]');
const liste = qs('[data-etapes]');
const idFormation = donnees.formation ? Number(donnees.formation.id) : 0;
const lieux = new Map((donnees.lieux || []).map((lieu) => [Number(lieu.id), lieu]));
const NIVEAUX = Array.isArray(donnees.niveaux) ? donnees.niveaux : Object.values(donnees.niveaux || {});
const API = 'admin/etape.php';
const DELAI_SAISIE = 900;
const DELAI_ANNULATION = 8000;

const nomNiveau = (etage) => NIVEAUX[Number(etage)] || (Number(etage) < 0 ? `Sous-sol ${-Number(etage)}` : `${etage}e étage`);
const heure = new Intl.DateTimeFormat('fr-FR', { hour: '2-digit', minute: '2-digit' });
const champ = (element, nom) => qs(`[data-nom="${nom}"]`, element);
const etapes = () => (liste ? qsa(':scope > li[data-etape]', liste) : []);
const nomEtape = (element) => (lieux.get(Number(element.dataset.etape)) || {}).nom || 'Lieu supprimé';

/* -------------------------------------------------------------------------
   Rendu des étapes
   ------------------------------------------------------------------------- */

/** Prépare une étape pour l'édition enrichie : outils visibles, champs de repli masqués. */
function enrichir(element) {
    const outils = qs('[data-outils]', element);
    if (outils) {
        outils.hidden = false;
    }
    qsa('[data-champ-position], [data-case-retirer]', element).forEach((bloc) => {
        bloc.hidden = true;
    });
}

/** Crée une étape à partir du gabarit <template id="tpl-etape">. */
function creerEtape(etape) {
    const idSalle = Number(etape.id_salle);
    const element = cloner('tpl-etape');
    for (const noeud of [element, ...element.querySelectorAll('*')]) {
        for (const attribut of Array.from(noeud.attributes)) {
            if (attribut.value.includes('__ID__')) {
                noeud.setAttribute(attribut.name, attribut.value.replaceAll('__ID__', String(idSalle)));
            }
        }
    }
    const lieu = lieux.get(idSalle) || null;
    const nom = lieu ? lieu.nom : 'Lieu supprimé';
    remplir(element, {
        nom,
        nom_monter: nom,
        nom_descendre: nom,
        nom_retirer: nom,
        lieu_meta: lieu ? `${lieu.departement_libelle} · ${lieu.niveau || nomNiveau(lieu.etage)}` : '',
    });
    const pastille = qs('[data-pastille]', element);
    if (pastille && lieu) {
        pastille.classList.replace('dep-commun', `dep-${lieu.departement}`);
    }
    qsa('[data-badge-photo]', element).forEach((badge) => {
        badge.hidden = !lieu || lieu.photo !== badge.dataset.badgePhoto;
    });
    const pmr = qs('[data-badge-pmr]', element);
    if (pmr) {
        pmr.hidden = !lieu || lieu.accessible_pmr;
    }
    element.classList.toggle('est-en-erreur', !lieu);
    champ(element, 'priorite').value = etape.priorite || 'essentielle';
    champ(element, 'duree').value = String(etape.duree || 60);
    champ(element, 'texte_guide').value = etape.texte_guide || '';
    enrichir(element);

    return element;
}

/** Numéros affichés, noms des champs (etapes[i][…]) et champ « Position » suivent l'ordre de la liste. */
function renumeroter() {
    const elements = etapes();
    elements.forEach((element, index) => {
        remplir(element, { numero: index + 1, numero_cache: index + 1 });
        qsa('[data-nom]', element).forEach((champForm) => {
            champForm.name = `etapes[${index}][${champForm.dataset.nom}]`;
        });
        const ordre = champ(element, 'ordre');
        if (ordre) {
            ordre.value = String(index + 1);
        }
    });
    const nombre = qs('[data-nombre-etapes]');
    if (nombre) {
        nombre.textContent = String(elements.length);
    }
    const vide = qs('[data-vide-etapes]');
    if (vide) {
        vide.hidden = elements.length > 0;
    }
}

/** Liste « Ajouter un lieu » : tous les lieux absents du parcours, groupés par niveau. */
function majAjout() {
    const choix = qs('[data-ajout]');
    if (!choix) {
        return;
    }
    const presents = new Set(etapes().map((element) => Number(element.dataset.etape)));
    const selection = choix.value;
    const groupes = new Map();
    [...lieux.values()]
        .filter((lieu) => !presents.has(Number(lieu.id)))
        .sort((a, b) => Number(a.etage) - Number(b.etage) || a.nom.localeCompare(b.nom, 'fr'))
        .forEach((lieu) => {
            if (!groupes.has(Number(lieu.etage))) {
                groupes.set(Number(lieu.etage), []);
            }
            groupes.get(Number(lieu.etage)).push(lieu);
        });
    const premiere = document.createElement('option');
    premiere.value = '';
    premiere.textContent = 'Choisir un lieu…';
    const options = [premiere];
    for (const [etage, liste_] of groupes) {
        const groupe = document.createElement('optgroup');
        groupe.label = nomNiveau(etage);
        liste_.forEach((lieu) => {
            const option = document.createElement('option');
            option.value = String(lieu.id);
            option.textContent = `${lieu.nom} (${lieu.departement_libelle})${lieu.photo === 'manquante' ? ' — sans photo 360°' : ''}`;
            groupe.append(option);
        });
        options.push(groupe);
    }
    choix.replaceChildren(...options);
    choix.value = presents.has(Number(selection)) ? '' : selection;
}

function rendreListe(liste_) {
    liste.replaceChildren(...liste_.map((etape) => creerEtape(etape)));
    renumeroter();
    majAjout();
}

/* -------------------------------------------------------------------------
   État renvoyé par le serveur : statut, vérifications, durées, version en ligne
   ------------------------------------------------------------------------- */

const statut = qs('[data-statut-brouillon]');
if (statut) {
    // Le statut change à chaque enregistrement automatique : il n'est pas lu à chaque fois (bruit),
    // les étapes importantes sont annoncées explicitement.
    statut.removeAttribute('role');
}

function afficherStatut(type, details = '') {
    if (!statut) {
        return;
    }
    const icones = { enligne: 'succes', modifie: 'horloge', enregistrement: 'horloge', enregistre: 'crayon', erreur: 'alerte' };
    const textes = {
        enligne: 'Vous modifiez le parcours en ligne : vos changements seront enregistrés en brouillon.',
        modifie: 'Modifications en cours…',
        enregistrement: 'Enregistrement du brouillon…',
        enregistre: `Brouillon enregistré à ${details} : pas encore visible par les visiteurs.`,
        erreur: `Le brouillon n’a pas pu être enregistré (${details}). Vos modifications restent sur cette page : réessayez avec « Enregistrer le brouillon ».`,
    };
    const texte = document.createElement('span');
    texte.textContent = textes[type];
    statut.replaceChildren(icone(icones[type]), texte);
    statut.classList.toggle('est-en-erreur', type === 'erreur');
}

function elementProbleme(probleme, nomIcone) {
    const element = document.createElement('li');
    const texte = document.createElement('span');
    texte.textContent = probleme.message;
    if (probleme.id_salle) {
        const lien = document.createElement('a');
        const id = Number(probleme.id_salle);
        if (probleme.cible === 'etape') {
            // Le texte guide se corrige ici même : le lien mène au champ de l’étape.
            lien.href = `#etape-${id}-texte`;
            lien.textContent = 'Compléter le texte guide';
        } else {
            const ancre = probleme.cible === 'informations' ? 'informations' : 'medias';
            lien.href = `${donnees.urls && donnees.urls.lieu ? donnees.urls.lieu : 'lieu.php'}?id=${id}#${ancre}`;
            lien.textContent = 'Ouvrir la fiche du lieu';
        }
        texte.append(' ', lien);
    }
    element.append(icone(nomIcone), texte);

    return element;
}

function afficherVerification(verification) {
    const section = qs('[data-verification]');
    if (!section || !verification) {
        return;
    }
    const bloquants = verification.bloquants || [];
    const avertissements = verification.avertissements || [];
    const resume = qs('[data-verification-resume]', section);
    if (resume) {
        const texte = document.createElement('span');
        texte.textContent = bloquants.length === 0
            ? 'Aucun problème bloquant : le parcours peut être publié.'
            : `${pluriel(bloquants.length, 'problème bloque', 'problèmes bloquent')} la publication.`;
        resume.replaceChildren(icone(bloquants.length === 0 ? 'succes' : 'alerte'), texte);
        resume.classList.toggle('est-bloquee', bloquants.length > 0);
    }
    const listeBloquants = qs('[data-bloquants]', section);
    if (listeBloquants) {
        listeBloquants.replaceChildren(...bloquants.map((p) => elementProbleme(p, 'alerte')));
        listeBloquants.hidden = bloquants.length === 0;
    }
    const listeAvertissements = qs('[data-avertissements]', section);
    if (listeAvertissements) {
        listeAvertissements.replaceChildren(...avertissements.map((p) => elementProbleme({ message: p.message }, 'info')));
        listeAvertissements.hidden = avertissements.length === 0;
    }
    const titre = qs('[data-titre-avertissements]', section);
    if (titre) {
        titre.hidden = avertissements.length === 0;
    }
    // Les étapes concernées par un point bloquant sont encadrées en rouge.
    const enErreur = new Set(bloquants.map((p) => Number(p.id_salle)).filter(Boolean));
    etapes().forEach((element) => {
        element.classList.toggle('est-en-erreur', enErreur.has(Number(element.dataset.etape)) || !lieux.has(Number(element.dataset.etape)));
    });
}

function afficherApercu(apercu) {
    qsa('[data-apercu-cle]').forEach((cellule) => {
        const valeurs = apercu && apercu[cellule.dataset.apercuCle];
        if (valeurs) {
            cellule.textContent = `${pluriel(Number(valeurs.nb_etapes), 'étape')} · ${formatDuree(valeurs.duree)}`;
        }
    });
}

function afficherEnLigne(publiees) {
    const section = qs('[data-en-ligne]');
    if (!section) {
        return;
    }
    const titre = qs('h2', section);
    let contenu;
    if (!publiees || publiees.length === 0) {
        contenu = document.createElement('p');
        contenu.textContent = 'Aucun parcours publié pour l’instant : les visiteurs de cette formation suivent la navigation libre.';
    } else {
        contenu = document.createElement('ol');
        contenu.className = 'liste-compacte liste-compacte--numerotee';
        publiees.forEach((etape) => {
            const element = document.createElement('li');
            element.className = 'liste-compacte__element';
            const meta = document.createElement('span');
            meta.className = 'liste-compacte__meta';
            meta.textContent = `${formatDuree(etape.duree)}${etape.priorite === 'facultative' ? ' · facultative' : ''}`;
            element.append(`${(lieux.get(Number(etape.id_salle)) || {}).nom || 'Lieu supprimé'} `, meta);
            contenu.append(element);
        });
    }
    section.replaceChildren(titre, contenu);
}

function appliquerEtat(etat, { liste: rendre = false } = {}) {
    if (rendre) {
        rendreListe(etat.etapes || []);
    }
    afficherVerification(etat.verification);
    afficherApercu(etat.apercu);
    const abandon = qs('[data-bouton-abandonner]');
    if (abandon) {
        abandon.hidden = !etat.brouillon;
    }
    if (etat.brouillon) {
        afficherStatut('enregistre', etat.maj_le ? heure.format(new Date(etat.maj_le)) : heure.format(new Date()));
    } else {
        afficherStatut('enligne');
    }
}

/* -------------------------------------------------------------------------
   Enregistrement automatique du brouillon
   ------------------------------------------------------------------------- */

let version = 0;
let versionEnregistree = 0;
let minuterie = 0;
let enCours = null;

/** Étapes telles qu'elles apparaissent à l'écran (ordre et champs). */
function lireEtapes() {
    return etapes().map((element) => ({
        id_salle: Number(element.dataset.etape),
        priorite: champ(element, 'priorite').value,
        duree: Number(champ(element, 'duree').value) || 60,
        texte_guide: champ(element, 'texte_guide').value,
    }));
}

function planifierSauvegarde(delai = DELAI_SAISIE) {
    version += 1;
    afficherStatut('modifie');
    window.clearTimeout(minuterie);
    minuterie = window.setTimeout(() => {
        sauvegarder();
    }, delai);
}

/** Envoie le brouillon ; un seul envoi à la fois, un nouvel envoi suit si la page a changé entre-temps. */
async function sauvegarder() {
    window.clearTimeout(minuterie);
    if (enCours) {
        await enCours;

        return version === versionEnregistree ? true : sauvegarder();
    }
    const versionEnvoyee = version;
    enCours = (async () => {
        afficherStatut('enregistrement');
        try {
            const etat = await modifier(API, { etapes: lireEtapes() }, { parametres: { formation: idFormation } });
            versionEnregistree = Math.max(versionEnregistree, versionEnvoyee);
            appliquerEtat(etat);
            if (version !== versionEnregistree) {
                afficherStatut('modifie');
            }

            return true;
        } catch (erreur) {
            afficherStatut('erreur', erreur.message || 'erreur inconnue');
            annoncer(`Le brouillon n’a pas pu être enregistré : ${erreur.message}`, { assertif: true });

            return false;
        } finally {
            enCours = null;
        }
    })();
    const resultat = await enCours;
    if (resultat && version !== versionEnregistree) {
        window.clearTimeout(minuterie);
        minuterie = window.setTimeout(() => {
            sauvegarder();
        }, 300);
    }

    return resultat;
}

const modificationsEnAttente = () => version !== versionEnregistree;

/* -------------------------------------------------------------------------
   Réordonnancement : boutons, clavier, glisser-déposer
   ------------------------------------------------------------------------- */

function signalerDeplacement(element) {
    element.classList.remove('est-deplacee');
    if (!mouvementReduit()) {
        void element.offsetWidth; // relance l'animation de mise en évidence
        element.classList.add('est-deplacee');
    }
}

/** Déplace une étape d'un rang ; le focus reste sur l'élément actif (bouton ou champ). */
function deplacer(element, sens) {
    const elements = etapes();
    const index = elements.indexOf(element);
    const cible = index + sens;
    if (index < 0) {
        return;
    }
    if (cible < 0 || cible >= elements.length) {
        annoncer(sens < 0 ? `« ${nomEtape(element)} » est déjà la première étape.` : `« ${nomEtape(element)} » est déjà la dernière étape.`);

        return;
    }
    const actif = document.activeElement;
    if (sens < 0) {
        liste.insertBefore(element, elements[cible]);
    } else {
        liste.insertBefore(element, elements[cible].nextElementSibling);
    }
    if (actif instanceof HTMLElement && element.contains(actif)) {
        actif.focus({ preventScroll: true });
        actif.scrollIntoView({ behavior: defilement(), block: 'nearest' });
    }
    renumeroter();
    signalerDeplacement(element);
    annoncer(`« ${nomEtape(element)} » déplacée en position ${cible + 1} sur ${elements.length}.`);
    planifierSauvegarde(300);
}

/** Glisser-déposer à la souris, au stylet ou au doigt, par la poignée de l'étape. */
function initialiserGlisser() {
    liste.addEventListener('pointerdown', (evenement) => {
        const poignee = evenement.target.closest('[data-poignee]');
        if (!poignee || evenement.button !== 0) {
            return;
        }
        evenement.preventDefault();
        const element = poignee.closest('li[data-etape]');
        const indexDepart = etapes().indexOf(element);
        let origine = evenement.pageY;
        poignee.setPointerCapture(evenement.pointerId);
        element.classList.add('est-glissee');
        liste.classList.add('est-en-glisse');

        const bouger = (e) => {
            const dy = e.pageY - origine;
            element.style.transform = `translateY(${dy}px)`;
            const rect = element.getBoundingClientRect();
            const centre = rect.top + rect.height / 2;
            const avantDeplacement = element.offsetTop;
            const suivant = element.nextElementSibling;
            const precedent = element.previousElementSibling;
            if (suivant) {
                const r = suivant.getBoundingClientRect();
                if (centre > r.top + r.height / 2) {
                    liste.insertBefore(suivant, element);
                }
            }
            if (precedent && element.offsetTop === avantDeplacement) {
                const r = precedent.getBoundingClientRect();
                if (centre < r.top + r.height / 2) {
                    liste.insertBefore(element, precedent);
                }
            }
            // L'étape a changé de place dans la liste : la translation est recalculée depuis sa nouvelle position.
            origine += element.offsetTop - avantDeplacement;
            element.style.transform = `translateY(${e.pageY - origine}px)`;
            // Défilement automatique près des bords de la fenêtre.
            if (e.clientY < 60) {
                window.scrollBy(0, -12);
            } else if (e.clientY > window.innerHeight - 60) {
                window.scrollBy(0, 12);
            }
        };
        const finir = () => {
            poignee.removeEventListener('pointermove', bouger);
            poignee.removeEventListener('pointerup', finir);
            poignee.removeEventListener('pointercancel', finir);
            element.style.transform = '';
            element.classList.remove('est-glissee');
            liste.classList.remove('est-en-glisse');
            const indexFinal = etapes().indexOf(element);
            if (indexFinal !== indexDepart) {
                renumeroter();
                signalerDeplacement(element);
                annoncer(`« ${nomEtape(element)} » déplacée en position ${indexFinal + 1} sur ${etapes().length}.`);
                planifierSauvegarde(300);
            }
        };
        poignee.addEventListener('pointermove', bouger);
        poignee.addEventListener('pointerup', finir);
        poignee.addEventListener('pointercancel', finir);
    });
}

/* -------------------------------------------------------------------------
   Ajout et retrait d'étapes
   ------------------------------------------------------------------------- */

function ajouter() {
    const choix = qs('[data-ajout]');
    const id = Number(choix ? choix.value : 0);
    effacerErreurs(qs('#ajout') || formulaire);
    if (!id || !lieux.has(id)) {
        afficherErreurs(formulaire, { ajout: 'Choisissez le lieu à ajouter au parcours.' });

        return;
    }
    const element = creerEtape({ id_salle: id, priorite: 'essentielle', duree: 60, texte_guide: '' });
    liste.append(element);
    renumeroter();
    majAjout();
    signalerDeplacement(element);
    const texte = champ(element, 'texte_guide');
    texte.focus({ preventScroll: true });
    element.scrollIntoView({ behavior: defilement(), block: 'center' });
    annoncer(`« ${nomEtape(element)} » ajoutée en position ${etapes().length}. Rédigez son texte guide.`);
    planifierSauvegarde(300);
}

function retirer(element) {
    const elements = etapes();
    const index = elements.indexOf(element);
    const suivant = elements[index + 1] || elements[index - 1] || null;
    const nom = nomEtape(element);
    element.remove();
    renumeroter();
    majAjout();
    if (suivant) {
        const titre = qs('.etape-parcours__titre', suivant);
        titre.tabIndex = -1;
        titre.focus();
    } else {
        liste.focus();
    }
    planifierSauvegarde(300);
    toast(`Étape « ${nom} » retirée du parcours.`, {
        type: 'succes',
        duree: DELAI_ANNULATION,
        barre: true,
        action: {
            libelle: 'Annuler',
            surClic: () => {
                const reference = etapes()[index] || null;
                liste.insertBefore(element, reference);
                renumeroter();
                majAjout();
                signalerDeplacement(element);
                qs('[data-retirer]', element)?.focus();
                annoncer(`« ${nom} » remise en position ${etapes().indexOf(element) + 1}.`);
                planifierSauvegarde(300);
            },
        },
    });
}

/* -------------------------------------------------------------------------
   Actions du formulaire : enregistrer, ajouter, publier, abandonner
   ------------------------------------------------------------------------- */

async function publier() {
    if (modificationsEnAttente() && !(await sauvegarder())) {
        toast('Le brouillon doit être enregistré avant la publication : réessayez.', { type: 'erreur' });

        return;
    }
    try {
        const reponse = await envoyer(API, { action: 'publier' }, { parametres: { formation: idFormation } });
        appliquerEtat(reponse);
        afficherEnLigne(reponse.publiees);
        toast(reponse.message, { type: 'succes' });
        annoncer(reponse.message);
    } catch (erreur) {
        if (erreur instanceof ErreurApi && erreur.donnees && erreur.donnees.verification) {
            afficherVerification(erreur.donnees.verification);
            toast(erreur.message, { type: 'erreur' });
            const section = qs('[data-verification]');
            if (section) {
                section.tabIndex = -1;
                section.focus({ preventScroll: true });
                section.scrollIntoView({ behavior: defilement(), block: 'start' });
            }

            return;
        }
        toast(erreur.message || 'La publication a échoué.', { type: 'erreur' });
    }
}

async function abandonner() {
    window.clearTimeout(minuterie);
    if (enCours) {
        await enCours;
    }
    try {
        const reponse = await supprimer(API, { formation: idFormation });
        version = 0;
        versionEnregistree = 0;
        appliquerEtat(reponse, { liste: true });
        toast(reponse.message, { type: 'succes' });
        liste.focus();
    } catch (erreur) {
        toast(erreur.message || 'Le brouillon n’a pas pu être abandonné.', { type: 'erreur' });
    }
}

function initialiserActions() {
    formulaire.addEventListener('submit', (evenement) => {
        evenement.preventDefault();
        const action = evenement.submitter && evenement.submitter.value ? evenement.submitter.value : 'enregistrer';
        if (action === 'ajouter') {
            ajouter();

            return;
        }
        pendantEnvoi(formulaire, async () => {
            if (action === 'publier') {
                await publier();
            } else if (action === 'abandonner') {
                await abandonner();
            } else if (await sauvegarder()) {
                annoncer('Brouillon enregistré.');
            }
        });
    });

    liste.addEventListener('click', (evenement) => {
        const bouton = evenement.target.closest('button');
        const element = bouton ? bouton.closest('li[data-etape]') : null;
        if (!element) {
            return;
        }
        if (bouton.hasAttribute('data-deplacer')) {
            deplacer(element, Number(bouton.dataset.deplacer));
        } else if (bouton.hasAttribute('data-retirer')) {
            retirer(element);
        }
    });

    // Alt + flèche haut / bas depuis n'importe quel élément d'une étape.
    liste.addEventListener('keydown', (evenement) => {
        if (!evenement.altKey || (evenement.key !== 'ArrowUp' && evenement.key !== 'ArrowDown')) {
            return;
        }
        const element = evenement.target.closest('li[data-etape]');
        if (element) {
            evenement.preventDefault();
            deplacer(element, evenement.key === 'ArrowUp' ? -1 : 1);
        }
    });

    liste.addEventListener('input', (evenement) => {
        if (evenement.target.matches('[data-nom="texte_guide"], [data-nom="duree"]')) {
            planifierSauvegarde();
        }
    });
    liste.addEventListener('change', (evenement) => {
        const cible = evenement.target;
        if (cible.matches('[data-nom="duree"]')) {
            const valeur = Number(cible.value);
            const borne = Math.min(1800, Math.max(10, Number.isFinite(valeur) && cible.value !== '' ? Math.round(valeur) : 60));
            if (String(borne) !== cible.value) {
                cible.value = String(borne);
                annoncer(`Durée ramenée à ${borne} secondes : elle doit être comprise entre 10 et 1 800 secondes.`);
            }
            planifierSauvegarde(300);
        } else if (cible.matches('[data-nom="priorite"]')) {
            planifierSauvegarde(300);
        }
    });

    // Avant de quitter la page avec des modifications non enregistrées : envoi immédiat et avertissement.
    window.addEventListener('beforeunload', (evenement) => {
        if (modificationsEnAttente()) {
            sauvegarder();
            evenement.preventDefault();
            evenement.returnValue = '';
        }
    });
}

/* -------------------------------------------------------------------------
   Initialisation
   ------------------------------------------------------------------------- */

if (formulaire && liste && idFormation > 0) {
    etapes().forEach(enrichir);
    const aide = qs('[data-aide-deplacement]');
    if (aide) {
        aide.hidden = false;
    }
    renumeroter();
    initialiserGlisser();
    initialiserActions();
}
