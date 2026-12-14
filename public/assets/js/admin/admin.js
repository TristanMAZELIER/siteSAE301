/**
 * Socle JavaScript du back-office, chargé sur toutes les pages d'administration (connexion comprise).
 *
 * Amélioration progressive : chaque formulaire fonctionne sans JavaScript (envoi classique puis
 * redirection, motif Post/Redirect/Get). Ce module ajoute :
 * - le menu latéral repliable sur petit écran (et le lien d'évitement « Aller au menu ») ;
 * - une boîte de confirmation accessible avant les actions sensibles ([data-confirmer]),
 *   à la place de la fenêtre native confirm() qui ne peut être ni mise en forme ni traduite ;
 * - le bouton « Afficher / Masquer » des champs de mot de passe ;
 * - des outils partagés par les modules de page (données de la page, compteurs du menu, angles).
 *
 * Les modules de page importent ce fichier : une même URL donne une même instance de module,
 * l'initialisation n'a donc lieu qu'une fois.
 */
import { qs, qsa, icone, changerIcone, ouvrirDialogue, annoncer, afficherErreurs, toast } from '../ui.js';
import { ErreurApi } from '../api.js';

/* -------------------------------------------------------------------------
   Outils partagés
   ------------------------------------------------------------------------- */

/** Données publiées par le serveur dans <script type="application/json" id="donnees-page">. */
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

/** Nombre au format français (espace fine comme séparateur de milliers). */
export const nombre = (valeur) => formatNombre.format(Number(valeur) || 0);

/** Degrés (formulaires) → radians (API), arrondis au millième comme le fait le serveur. */
export const versRadians = (degres) => Math.round((Number(degres) || 0) * (Math.PI / 180) * 1000) / 1000;

/** Radians (API) → degrés affichés dans les formulaires, arrondis au dixième. */
export const versDegres = (radians) => Math.round((Number(radians) || 0) * (180 / Math.PI) * 10) / 10;

/**
 * Met à jour un compteur du menu latéral (« Contributions 3 en attente »).
 * Le compteur est masqué à zéro, comme le fait le gabarit côté serveur.
 */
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
 * Affiche l'erreur d'un appel d'API : messages sous les champs (statut 422) ou notification.
 * Les blocs repliés qui contiennent un champ en erreur sont dépliés pour que le focus puisse s'y poser.
 *
 * @param {HTMLFormElement} formulaire
 * @param {unknown} erreur
 * @param {Record<string, string>} [correspondances] nom d'erreur de l'API → nom du champ du formulaire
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

/** Texte visible d'un bouton (sans les icônes ni les compléments réservés aux lecteurs d'écran). */
function texteVisible(element) {
    if (!element) {
        return '';
    }
    const copie = element.cloneNode(true);
    qsa('svg, .visuellement-cache', copie).forEach((noeud) => noeud.remove());

    return copie.textContent.replace(/\s+/g, ' ').trim();
}

/* -------------------------------------------------------------------------
   Menu latéral repliable (petits écrans)
   ------------------------------------------------------------------------- */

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
        // Échap ferme d'abord un dialogue ouvert (géré par le navigateur), pas le menu.
        if (document.querySelector('dialog[open]')) {
            return;
        }
        basculer(false);
        if (menu.contains(document.activeElement)) {
            bouton.focus();
        }
    });

    // Le lien d'évitement « Aller au menu du back-office » ouvre le tiroir avant d'y placer le focus.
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

/* -------------------------------------------------------------------------
   Confirmation des actions sensibles
   ------------------------------------------------------------------------- */

let dialogueConfirmation = null;

function creerDialogueConfirmation() {
    const dialogue = document.createElement('dialog');
    dialogue.className = 'dialogue dialogue--confirmation';
    dialogue.id = 'dialogue-confirmation';
    dialogue.setAttribute('role', 'alertdialog');
    dialogue.setAttribute('aria-labelledby', 'titre-confirmation');
    dialogue.setAttribute('aria-describedby', 'texte-confirmation');

    // method="dialog" : le bouton utilisé ferme le dialogue et devient sa valeur de retour.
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
    // « Annuler » vient en premier : c'est lui qui reçoit le focus à l'ouverture (choix le plus sûr).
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
 * Demande une confirmation dans un dialogue modal.
 *
 * @param {{message: string, libelle?: string, danger?: boolean, declencheur?: HTMLElement|null}} options
 * @returns {Promise<boolean>} true si l'utilisateur confirme (Échap, « Annuler » ou clic à côté : false)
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

/** Formulaires dont l'envoi vient d'être confirmé : le prochain événement submit passe. */
const confirmes = new WeakSet();

function initialiserConfirmations() {
    // Phase de capture : le dialogue s'interpose avant les modules de page (envoi en AJAX)
    // comme avant l'envoi classique du navigateur.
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
            // Si la validation native a bloqué l'envoi, la prochaine tentative redemandera confirmation.
            confirmes.delete(formulaire);
        });
    }, true);
}

/* -------------------------------------------------------------------------
   Afficher / masquer un mot de passe
   ------------------------------------------------------------------------- */

function initialiserMotsDePasse() {
    qsa('[data-afficher-mot-de-passe]').forEach((bouton) => {
        const champ = document.getElementById(bouton.dataset.afficherMotDePasse);
        if (!(champ instanceof HTMLInputElement)) {
            return;
        }
        // Le texte visible (« Afficher ») est le premier nœud texte ; le complément masqué reste.
        const texte = Array.from(bouton.childNodes).find((noeud) => noeud.nodeType === Node.TEXT_NODE && noeud.textContent.trim() !== '');
        if (!texte) {
            return;
        }
        // Un mot de passe affiché ne doit partir ni vers un correcteur orthographique en ligne
        // ni être modifié par la majuscule automatique des claviers mobiles.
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

/* -------------------------------------------------------------------------
   Champs invalides dans un bloc replié
   ------------------------------------------------------------------------- */

/**
 * Un champ invalide placé dans un <details> fermé ne peut pas recevoir le focus : le navigateur
 * bloquerait alors l'envoi sans rien afficher. Le bloc est déplié avant que l'erreur soit signalée.
 */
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

/* -------------------------------------------------------------------------
   Initialisation
   ------------------------------------------------------------------------- */

initialiserMenu();
initialiserConfirmations();
initialiserMotsDePasse();
initialiserChampsReplies();

