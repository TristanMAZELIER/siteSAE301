import { qs, qsa, icone, changerIcone, ouvrirDialogue, annoncer, afficherErreurs, toast } from '../ui.js';
import { ErreurApi } from '../api.js';

export function donneesPage() {
    const script = document.getElementById('donnees-page');
    if (!script) {
        return {};
    }
    try {
        return JSON.parse(script.textContent || '{}') || {};
    } catch {
        return {};
    }
}

const formatNombre = new Intl.NumberFormat('fr-FR');

export const nombre = (valeur) => formatNombre.format(Number(valeur) || 0);

export const versRadians = (degres) => Math.round((Number(degres) || 0) * (Math.PI / 180) * 1000) / 1000;

export const versDegres = (radians) => Math.round((Number(radians) || 0) * (180 / Math.PI) * 10) / 10;


export function mettreAJourCompteur(cle, valeur) {
    const total = Math.max(0, Math.round(Number(valeur) || 0));
    qsa(`[data-compteur="${cle}"]`).forEach((compteur) => {
        const cible = qs('[data-compteur-valeur]', compteur);
        if (cible) {
            cible.textContent = nombre(total);
        }
        compteur.hidden = total === 0;
    });
}

/**
 * @param {HTMLFormElement} formulaire
 * @param {unknown} erreur
 * @param {Record<string, string>} [correspondances] 
 */
export function signalerErreur(formulaire, erreur, correspondances = {}) {
    if (erreur instanceof ErreurApi && erreur.estValidation && formulaire) {
        const erreurs = {};
        for (const [cle, message] of Object.entries(erreur.erreurs)) {
            const nom = correspondances[cle] || cle;
            erreurs[nom] = erreurs[nom] ? `${erreurs[nom]} ${message}` : message;
            const champ = formulaire.elements.namedItem(nom);
            const element = champ instanceof RadioNodeList ? champ[0] : champ;
            const details = element instanceof Element ? element.closest('details:not([open])') : null;
            if (details) {
                details.open = true;
            }
        }
        const orphelins = afficherErreurs(formulaire, erreurs);
        if (orphelins.length > 0) {
            toast(orphelins.join(' '), { type: 'erreur' });
        }

        return;
    }
    const message = erreur instanceof Error && erreur.message ? erreur.message : 'L’action n’a pas pu aboutir. Réessayez dans un instant.';
    toast(message, { type: 'erreur' });
}

function texteVisible(element) {
    if (!element) {
        return '';
    }
    const copie = element.cloneNode(true);
    qsa('svg, .visuellement-cache', copie).forEach((noeud) => noeud.remove());

    return copie.textContent.replace(/\s+/g, ' ').trim();
}


function initialiserMenu() {
    const bouton = qs('.admin-entete__bascule');
    const menu = document.getElementById('navigation-admin');
    if (!bouton || !menu) {
        return;
    }
    const grandEcran = window.matchMedia('(min-width: 64em)');
    bouton.hidden = false;

    const basculer = (ouvert) => {
        bouton.setAttribute('aria-expanded', String(ouvert));
        menu.classList.toggle('est-ouvert', ouvert);
    };

    bouton.addEventListener('click', () => basculer(bouton.getAttribute('aria-expanded') !== 'true'));

    document.addEventListener('keydown', (evenement) => {
        if (evenement.key !== 'Escape' || grandEcran.matches || bouton.getAttribute('aria-expanded') !== 'true') {
            return;
        }
        if (document.querySelector('dialog[open]')) {
            return;
        }
        basculer(false);
        if (menu.contains(document.activeElement)) {
            bouton.focus();
        }
    });

    qsa('a[href="#navigation-admin"]').forEach((lien) => {
        lien.addEventListener('click', (evenement) => {
            if (grandEcran.matches) {
                return;
            }
            evenement.preventDefault();
            basculer(true);
            menu.focus();
        });
    });
}

let dialogueConfirmation = null;

function creerDialogueConfirmation() {
    const dialogue = document.createElement('dialog');
    dialogue.className = 'dialogue dialogue--confirmation';
    dialogue.id = 'dialogue-confirmation';
    dialogue.setAttribute('role', 'alertdialog');
    dialogue.setAttribute('aria-labelledby', 'titre-confirmation');
    dialogue.setAttribute('aria-describedby', 'texte-confirmation');

    const formulaire = document.createElement('form');
    formulaire.method = 'dialog';

    const entete = document.createElement('div');
    entete.className = 'dialogue__entete';
    const titre = document.createElement('h2');
    titre.id = 'titre-confirmation';
    titre.append(icone('question'), document.createTextNode('Confirmer l’action'));
    titre.firstChild.dataset.confirmationIcone = '';
    entete.append(titre);

    const corps = document.createElement('div');
    corps.className = 'dialogue__corps';
    const texte = document.createElement('p');
    texte.className = 'dialogue__texte';
    texte.id = 'texte-confirmation';
    corps.append(texte);

    const actions = document.createElement('div');
    actions.className = 'dialogue__actions';
    const annuler = document.createElement('button');
    annuler.type = 'submit';
    annuler.value = 'non';
    annuler.className = 'bouton';
    annuler.textContent = 'Annuler';
    const confirmer = document.createElement('button');
    confirmer.type = 'submit';
    confirmer.value = 'oui';
    confirmer.className = 'bouton bouton--principal';
    confirmer.dataset.confirmationOui = '';
    const libelle = document.createElement('span');
    confirmer.append(icone('valider'), libelle);
    actions.append(annuler, confirmer);

    formulaire.append(entete, corps, actions);
    dialogue.append(formulaire);
    document.body.append(dialogue);

    return dialogue;
}

/**
 * @param {{message: string, libelle?: string, danger?: boolean, declencheur?: HTMLElement|null}} options
 * @returns {Promise<boolean>} 
 */
export function confirmer({ message, libelle = 'Confirmer', danger = false, declencheur = document.activeElement }) {
    if (!dialogueConfirmation) {
        dialogueConfirmation = creerDialogueConfirmation();
    }
    const dialogue = dialogueConfirmation;
    if (dialogue.open) {
        return Promise.resolve(false);
    }
    qs('#texte-confirmation', dialogue).textContent = message;
    const bouton = qs('[data-confirmation-oui]', dialogue);
    bouton.lastElementChild.textContent = libelle;
    bouton.classList.toggle('bouton--danger', danger);
    changerIcone(bouton, danger ? 'poubelle' : 'valider');
    changerIcone(qs('[data-confirmation-icone]', dialogue), danger ? 'alerte' : 'question');
    dialogue.classList.toggle('dialogue--danger', danger);
    dialogue.returnValue = '';

    return new Promise((resoudre) => {
        dialogue.addEventListener('close', () => resoudre(dialogue.returnValue === 'oui'), { once: true });
        ouvrirDialogue(dialogue, declencheur);
    });
}

const confirmes = new WeakSet();

function initialiserConfirmations() {
    document.addEventListener('submit', (evenement) => {
        const formulaire = evenement.target;
        if (!(formulaire instanceof HTMLFormElement)) {
            return;
        }
        const declencheur = evenement.submitter instanceof HTMLElement ? evenement.submitter : null;
        const message = (declencheur && declencheur.dataset.confirmer) || formulaire.dataset.confirmer;
        if (!message) {
            return;
        }
        if (confirmes.has(formulaire)) {
            confirmes.delete(formulaire);

            return;
        }
        evenement.preventDefault();
        evenement.stopImmediatePropagation();

        const danger = [declencheur, formulaire].some((element) => element
            && (element.classList.contains('bouton--danger') || element.classList.contains('bouton-icone--danger')));
        const libelle = (declencheur && declencheur.dataset.confirmerLibelle)
            || formulaire.dataset.confirmerLibelle
            || texteVisible(declencheur)
            || (danger ? 'Supprimer' : 'Confirmer');

        confirmer({ message, libelle, danger, declencheur: declencheur || document.activeElement }).then((accepte) => {
            if (!accepte || !formulaire.isConnected) {
                return;
            }
            confirmes.add(formulaire);
            if (declencheur && declencheur.form === formulaire && !declencheur.disabled) {
                formulaire.requestSubmit(declencheur);
            } else {
                formulaire.requestSubmit();
            }
            confirmes.delete(formulaire);
        });
    }, true);
}


function initialiserMotsDePasse() {
    qsa('[data-afficher-mot-de-passe]').forEach((bouton) => {
        const champ = document.getElementById(bouton.dataset.afficherMotDePasse);
        if (!(champ instanceof HTMLInputElement)) {
            return;
        }
        const texte = Array.from(bouton.childNodes).find((noeud) => noeud.nodeType === Node.TEXT_NODE && noeud.textContent.trim() !== '');
        if (!texte) {
            return;
        }
        champ.setAttribute('spellcheck', 'false');
        champ.setAttribute('autocapitalize', 'none');
        bouton.setAttribute('aria-controls', champ.id);
        bouton.hidden = false;

        const afficher = (visible) => {
            champ.type = visible ? 'text' : 'password';
            texte.textContent = visible ? 'Masquer' : 'Afficher';
        };
        bouton.addEventListener('click', () => {
            const visible = champ.type === 'password';
            afficher(visible);
            annoncer(visible ? 'Le mot de passe est affiché.' : 'Le mot de passe est masqué.');
        });
        // Remis en type « password » avant l'envoi : le gestionnaire de mots de passe le reconnaît.
        champ.form?.addEventListener('submit', () => afficher(false));
        window.addEventListener('pageshow', () => afficher(false));
    });
}

function initialiserChampsReplies() {
    document.addEventListener('invalid', (evenement) => {
        const cible = evenement.target;
        let details = cible instanceof Element ? cible.closest('details:not([open])') : null;
        while (details) {
            details.open = true;
            details = details.parentElement ? details.parentElement.closest('details:not([open])') : null;
        }
    }, true);
}

initialiserMenu();
initialiserConfirmations();
initialiserMotsDePasse();
initialiserChampsReplies();

