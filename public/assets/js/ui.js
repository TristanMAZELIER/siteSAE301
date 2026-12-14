/**
 * Utilitaires d'interface partagés par toutes les pages (visiteur et administration).
 *
 * Amélioration progressive : chaque page fonctionne sans JavaScript. Ce module se contente
 * d'enrichir l'existant (menu repliable, messages refermables, compteurs de caractères,
 * notifications, dialogues) et fournit des outils aux scripts de page.
 * Aucune bibliothèque externe, aucun traceur.
 */

const SVG_NS = 'http://www.w3.org/2000/svg';

/* -------------------------------------------------------------------------
   Sélecteurs et préférences
   ------------------------------------------------------------------------- */

export const qs = (selecteur, parent = document) => parent.querySelector(selecteur);
export const qsa = (selecteur, parent = document) => Array.from(parent.querySelectorAll(selecteur));

/** L'utilisateur a demandé à limiter les animations (réglage du système). */
export const mouvementReduit = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;

/** Comportement de défilement adapté aux préférences de mouvement. */
export const defilement = () => (mouvementReduit() ? 'auto' : 'smooth');

/** Chemin de base de l'application (« / » ou « /sous-dossier/ »), fourni par le serveur. */
export function urlBase() {
    const meta = document.querySelector('meta[name="url-base"]');
    const base = meta && meta.content ? meta.content : '/';

    return base.endsWith('/') ? base : `${base}/`;
}

/** URL absolue d'une page du site à partir d'un chemin relatif (« visite.php?salle=3 »). */
export function urlSite(chemin = '') {
    return `${urlBase()}${String(chemin).replace(/^\/+/, '')}`;
}

/* -------------------------------------------------------------------------
   Icônes (sprite SVG servi par le site, mis en cache)
   ------------------------------------------------------------------------- */

let spriteMemorise = null;

/** URL du sprite, lue sur une icône rendue par le serveur pour garder son empreinte de version. */
export function urlSprite() {
    if (spriteMemorise === null) {
        const use = document.querySelector('svg use[href*="icones.svg"]');
        const href = use ? use.getAttribute('href') : '';
        spriteMemorise = href ? href.split('#')[0] : urlSite('assets/img/icones.svg');
    }

    return spriteMemorise;
}

/** Crée une icône décorative (masquée aux technologies d'assistance). */
export function icone(nom, classe = 'icone') {
    const svg = document.createElementNS(SVG_NS, 'svg');
    svg.setAttribute('class', classe);
    svg.setAttribute('aria-hidden', 'true');
    svg.setAttribute('focusable', 'false');
    const use = document.createElementNS(SVG_NS, 'use');
    use.setAttribute('href', `${urlSprite()}#${nom}`);
    svg.append(use);

    return svg;
}

/** Change le pictogramme d'une icône existante (ex. plein écran → quitter le plein écran). */
export function changerIcone(conteneur, nom) {
    const use = conteneur ? conteneur.querySelector('use') : null;
    if (use) {
        use.setAttribute('href', `${urlSprite()}#${nom}`);
    }
}

/* -------------------------------------------------------------------------
   Gabarits <template> : clonage et remplissage sûrs (textContent uniquement)
   ------------------------------------------------------------------------- */

/** Clone le premier élément d'un <template id="…">. */
export function cloner(idGabarit) {
    const gabarit = document.getElementById(idGabarit);
    if (!(gabarit instanceof HTMLTemplateElement) || !gabarit.content.firstElementChild) {
        throw new Error(`Gabarit introuvable : ${idGabarit}`);
    }

    return gabarit.content.firstElementChild.cloneNode(true);
}

/** Élément [data-champ="nom"] d'un clone (ou le clone lui-même). */
export function champ(element, nom) {
    if (element.matches && element.matches(`[data-champ="${nom}"]`)) {
        return element;
    }

    return element.querySelector(`[data-champ="${nom}"]`);
}

/**
 * Remplit les éléments [data-champ] d'un clone avec du texte brut : aucun HTML n'est
 * interprété, ce qui écarte toute injection de code par les contributions des visiteurs.
 */
export function remplir(element, valeurs) {
    for (const [nom, valeur] of Object.entries(valeurs)) {
        const cible = champ(element, nom);
        if (cible) {
            cible.textContent = valeur === null || valeur === undefined ? '' : String(valeur);
        }
    }

    return element;
}

/** Texte sur plusieurs lignes : nœuds texte séparés par des <br> (équivalent de nl2br, sans HTML). */
export function texteMultiligne(element, texte) {
    element.replaceChildren();
    String(texte ?? '').split(/\r\n|\r|\n/).forEach((ligne, index) => {
        if (index > 0) {
            element.append(document.createElement('br'));
        }
        element.append(document.createTextNode(ligne));
    });
}

/* -------------------------------------------------------------------------
   Dates (mêmes formulations que les fonctions PHP depuis() et format_date())
   ------------------------------------------------------------------------- */

const formatDateLongue = new Intl.DateTimeFormat('fr-FR', { dateStyle: 'long', timeStyle: 'short' });
const formatDateCourte = new Intl.DateTimeFormat('fr-FR', { day: '2-digit', month: '2-digit', year: 'numeric' });

export function dateLongue(iso) {
    const date = new Date(iso);

    return Number.isNaN(date.getTime()) ? '' : formatDateLongue.format(date);
}

/** « à l’instant », « il y a 3 h », « il y a 2 j », « le 05/01/2027 ». */
export function depuis(iso) {
    const date = new Date(iso);
    if (Number.isNaN(date.getTime())) {
        return '';
    }
    const secondes = Math.max(0, Math.floor((Date.now() - date.getTime()) / 1000));
    if (secondes < 60) {
        return 'à l’instant';
    }
    if (secondes < 3600) {
        return `il y a ${Math.floor(secondes / 60)} min`;
    }
    if (secondes < 86400) {
        return `il y a ${Math.floor(secondes / 3600)} h`;
    }
    if (secondes < 86400 * 30) {
        return `il y a ${Math.floor(secondes / 86400)} j`;
    }

    return `le ${formatDateCourte.format(date)}`;
}

/** Remplit un élément <time> : date relative visible, date complète en info-bulle et en attribut. */
export function remplirDate(time, iso) {
    if (!time) {
        return;
    }
    time.dateTime = iso || '';
    time.textContent = iso ? depuis(iso) : '';
    time.title = iso ? dateLongue(iso) : '';
}

/** Durée lisible, identique à format_duree() en PHP : « 45 s », « 1 min 15 s », « 10 min », « 1 h 05 ». */
export function formatDuree(secondes) {
    const s = Math.max(0, Math.round(Number(secondes) || 0));
    if (s < 60) {
        return `${s} s`;
    }
    const minutes = Math.floor(s / 60);
    const reste = s % 60;
    if (minutes >= 60) {
        return `${Math.floor(minutes / 60)} h ${String(minutes % 60).padStart(2, '0')}`;
    }

    return reste === 0 ? `${minutes} min` : `${minutes} min ${reste} s`;
}

/** Accord simple : pluriel(3, 'lieu', 'lieux') → « 3 lieux ». */
export function pluriel(nombre, singulier, plurielForme = `${singulier}s`) {
    return `${nombre} ${Math.abs(nombre) > 1 ? plurielForme : singulier}`;
}

/* -------------------------------------------------------------------------
   Annonces aux lecteurs d'écran (zones live)
   ------------------------------------------------------------------------- */

const regions = { polite: null, assertive: null };

function regionGlobale(niveau) {
    if (!regions[niveau]) {
        const region = document.createElement('p');
        region.className = 'visuellement-cache';
        region.setAttribute('role', niveau === 'assertive' ? 'alert' : 'status');
        region.setAttribute('aria-live', niveau);
        region.setAttribute('aria-atomic', 'true');
        document.body.append(region);
        regions[niveau] = region;
    }

    return regions[niveau];
}

/**
 * Lit un message aux utilisateurs de lecteur d'écran sans déplacer le focus.
 * La zone est vidée puis remplie au tour suivant, ce qui force la relecture d'un message identique.
 */
export function annoncer(message, { assertif = false } = {}) {
    const locale = assertif ? null : document.querySelector('[data-annonce]');
    const region = locale || regionGlobale(assertif ? 'assertive' : 'polite');
    region.textContent = '';
    window.setTimeout(() => {
        region.textContent = message;
    }, 80);
}

/* -------------------------------------------------------------------------
   Notifications (toasts), avec action facultative (« Annuler ») et minuterie
   ------------------------------------------------------------------------- */

let pileToasts = null;

function pile() {
    if (!pileToasts) {
        pileToasts = document.createElement('div');
        pileToasts.className = 'toasts';
        pileToasts.setAttribute('aria-live', 'polite');
        pileToasts.setAttribute('aria-relevant', 'additions');
        document.body.append(pileToasts);
    }

    return pileToasts;
}

/**
 * Affiche une notification non bloquante.
 * La minuterie se met en pause tant que la souris survole la notification ou que le focus
 * s'y trouve (critère RGAA 13.1 : l'utilisateur garde la maîtrise des délais).
 *
 * @param {string} message
 * @param {{type?: 'info'|'succes'|'erreur', duree?: number, action?: {libelle: string, surClic: Function}, surExpiration?: Function, barre?: boolean}} options
 * @returns {{element: HTMLElement, fermer: Function}}
 */
export function toast(message, { type = 'info', duree = 6000, action = null, surExpiration = null, barre = false } = {}) {
    const element = document.createElement('div');
    element.className = `toast${type === 'erreur' ? ' toast--erreur' : ''}`;
    if (type === 'erreur') {
        element.setAttribute('role', 'alert');
    }

    const texte = document.createElement('p');
    texte.className = 'toast__texte';
    texte.append(document.createTextNode(message));
    let animationBarre = null;
    if (barre && duree > 0) {
        const jauge = document.createElement('span');
        jauge.className = 'toast__barre';
        jauge.setAttribute('aria-hidden', 'true');
        texte.append(jauge);
        if (!mouvementReduit() && jauge.animate) {
            animationBarre = jauge.animate([{ transform: 'scaleX(1)' }, { transform: 'scaleX(0)' }], { duration: duree, fill: 'forwards' });
        }
    }
    element.append(texte);

    let ferme = false;
    let minuterie = 0;
    let restant = duree;
    let debut = 0;

    const fermer = (raison = 'fermeture') => {
        if (ferme) {
            return;
        }
        ferme = true;
        window.clearTimeout(minuterie);
        const avaitFocus = element.contains(document.activeElement);
        element.remove();
        if (avaitFocus) {
            const principal = document.getElementById('contenu');
            if (principal) {
                principal.focus({ preventScroll: true });
            }
        }
        if (raison === 'expiration' && typeof surExpiration === 'function') {
            surExpiration();
        }
    };

    const demarrer = () => {
        if (duree <= 0 || ferme) {
            return;
        }
        debut = Date.now();
        minuterie = window.setTimeout(() => fermer('expiration'), restant);
        if (animationBarre) {
            animationBarre.play();
        }
    };

    const suspendre = () => {
        if (duree <= 0 || ferme) {
            return;
        }
        window.clearTimeout(minuterie);
        restant = Math.max(800, restant - (Date.now() - debut));
        if (animationBarre) {
            animationBarre.pause();
        }
    };

    if (action) {
        const bouton = document.createElement('button');
        bouton.type = 'button';
        bouton.className = 'bouton bouton--petit';
        bouton.textContent = action.libelle;
        bouton.addEventListener('click', () => {
            fermer('action');
            action.surClic();
        });
        element.append(bouton);
    }

    const fermeture = document.createElement('button');
    fermeture.type = 'button';
    fermeture.className = 'bouton-icone bouton-icone--petit';
    fermeture.append(icone('fermer'));
    const libelleFermeture = document.createElement('span');
    libelleFermeture.className = 'visuellement-cache';
    libelleFermeture.textContent = 'Fermer la notification';
    fermeture.append(libelleFermeture);
    fermeture.addEventListener('click', () => fermer(action ? 'expiration' : 'fermeture'));
    element.append(fermeture);

    element.addEventListener('mouseenter', suspendre);
    element.addEventListener('mouseleave', demarrer);
    element.addEventListener('focusin', suspendre);
    element.addEventListener('focusout', (evenement) => {
        if (!element.contains(evenement.relatedTarget)) {
            demarrer();
        }
    });

    pile().append(element);
    demarrer();

    return { element, fermer };
}

/* -------------------------------------------------------------------------
   Dialogues natifs <dialog> (focus piégé et touche Échap gérés par le navigateur)
   ------------------------------------------------------------------------- */

const declencheurs = new WeakMap();

/** Ouvre un dialogue modal et mémorise l'élément à qui rendre le focus à la fermeture. */
export function ouvrirDialogue(dialogue, declencheur = document.activeElement) {
    if (!(dialogue instanceof HTMLDialogElement)) {
        return;
    }
    declencheurs.set(dialogue, declencheur);
    if (!dialogue.open) {
        dialogue.showModal();
    }
}

export function fermerDialogue(dialogue, valeur = '') {
    if (dialogue instanceof HTMLDialogElement && dialogue.open) {
        dialogue.close(valeur);
    }
}

function initialiserDialogues() {
    document.addEventListener('click', (evenement) => {
        const bouton = evenement.target.closest('[data-fermer-dialogue]');
        if (bouton) {
            fermerDialogue(bouton.closest('dialog'));

            return;
        }
        // Clic sur le fond assombri (en dehors du rectangle du dialogue) : fermeture.
        const dialogue = evenement.target;
        if (dialogue instanceof HTMLDialogElement && dialogue.open && evenement.detail > 0) {
            const cadre = dialogue.getBoundingClientRect();
            const dehors = evenement.clientX < cadre.left || evenement.clientX > cadre.right
                || evenement.clientY < cadre.top || evenement.clientY > cadre.bottom;
            if (dehors) {
                fermerDialogue(dialogue);
            }
        }
    });

    // Retour du focus sur le déclencheur (RGAA 7.1) pour tous les dialogues de la page.
    document.addEventListener('close', (evenement) => {
        const dialogue = evenement.target;
        if (!(dialogue instanceof HTMLDialogElement)) {
            return;
        }
        const declencheur = declencheurs.get(dialogue);
        declencheurs.delete(dialogue);
        if (declencheur && declencheur.isConnected && typeof declencheur.focus === 'function') {
            declencheur.focus({ preventScroll: true });
        }
    }, true);
}

/* -------------------------------------------------------------------------
   Erreurs de formulaire (RGAA 11.10 et 11.11 : message lié au champ, champ signalé)
   ------------------------------------------------------------------------- */

function creerMessageErreur(id, message) {
    const p = document.createElement('p');
    p.className = 'champ__erreur';
    p.id = id;
    p.append(icone('alerte'));
    const span = document.createElement('span');
    span.textContent = message;
    p.append(span);

    return p;
}

function ajouterDescription(element, id) {
    const ids = (element.getAttribute('aria-describedby') || '').split(/\s+/).filter(Boolean);
    if (!ids.includes(id)) {
        ids.push(id);
    }
    element.setAttribute('aria-describedby', ids.join(' '));
}

function retirerDescriptionsErreur(element) {
    const ids = (element.getAttribute('aria-describedby') || '').split(/\s+/).filter((id) => id && !id.startsWith('erreur-'));
    if (ids.length > 0) {
        element.setAttribute('aria-describedby', ids.join(' '));
    } else {
        element.removeAttribute('aria-describedby');
    }
}

/** Retire toutes les erreurs affichées (par le serveur ou par JavaScript). */
export function effacerErreurs(formulaire) {
    qsa('.champ__erreur', formulaire).forEach((p) => p.remove());
    qsa('[aria-invalid]', formulaire).forEach((element) => {
        element.removeAttribute('aria-invalid');
        retirerDescriptionsErreur(element);
    });
    const alerte = qs('[data-erreurs-formulaire]', formulaire);
    if (alerte) {
        alerte.hidden = true;
    }
}

function resolutionParDefaut(formulaire, nom) {
    const element = formulaire.elements.namedItem(nom);
    if (!element) {
        return null;
    }
    if (element instanceof RadioNodeList) {
        const champs = Array.from(element).filter((e) => e instanceof HTMLElement);
        if (champs.length === 0) {
            return null;
        }
        const conteneur = champs[0].closest('fieldset') || champs[0].parentElement;

        return { champs, conteneur, id: `erreur-${nom}-${formulaire.dataset.idFormulaire || 'formulaire'}` };
    }
    if (element.type === 'hidden') {
        return null;
    }
    const conteneur = element.closest('.champ, .case-a-cocher, fieldset') || element.parentElement;

    return { champs: [element], conteneur, id: `erreur-${element.id || nom}` };
}

/**
 * Affiche les erreurs de validation renvoyées par l'API ({ champ: message }).
 * Le premier champ en erreur reçoit le focus ; les messages sont reliés aux champs par aria-describedby.
 *
 * @param {HTMLFormElement} formulaire
 * @param {Record<string, string>} erreurs
 * @param {(nom: string) => ({champs: HTMLElement[], conteneur: HTMLElement, id: string}|null)} [resoudre]
 * @returns {string[]} messages qui n'ont pu être rattachés à aucun champ
 */
export function afficherErreurs(formulaire, erreurs, resoudre = null) {
    effacerErreurs(formulaire);
    const orphelins = [];
    let premier = null;
    for (const [nom, message] of Object.entries(erreurs || {})) {
        const resolution = (resoudre && resoudre(nom)) || resolutionParDefaut(formulaire, nom);
        if (!resolution) {
            orphelins.push(message);
            continue;
        }
        resolution.conteneur.append(creerMessageErreur(resolution.id, message));
        for (const element of resolution.champs) {
            element.setAttribute('aria-invalid', 'true');
            ajouterDescription(element, resolution.id);
        }
        if (!premier) {
            premier = resolution.champs[0] || resolution.conteneur;
        }
    }
    const alerte = qs('[data-erreurs-formulaire]', formulaire);
    if (alerte) {
        const texte = qs('.alerte__texte', alerte);
        if (texte) {
            texte.textContent = orphelins.length > 0
                ? orphelins.join(' ')
                : 'Le formulaire contient des erreurs : corrige les champs signalés.';
        }
        alerte.hidden = false;
    }
    if (premier && typeof premier.focus === 'function') {
        premier.focus();
    } else if (alerte) {
        alerte.setAttribute('tabindex', '-1');
        alerte.focus();
    }

    return orphelins;
}

/** Message de retour (succès ou erreur) sous un formulaire, lu par les lecteurs d'écran. */
export function afficherRetour(zone, message, type = 'succes') {
    if (!zone) {
        return;
    }
    zone.replaceChildren();
    if (!message) {
        return;
    }
    const alerte = document.createElement('div');
    alerte.className = `alerte alerte--${type}`;
    const nomIcone = { succes: 'succes', info: 'info' }[type] || 'alerte';
    alerte.append(icone(nomIcone, 'icone alerte__icone'));
    const texte = document.createElement('p');
    texte.className = 'alerte__texte';
    texte.textContent = message;
    alerte.append(texte);
    zone.append(alerte);
}

/**
 * Empêche le double envoi et signale l'attente (aria-busy) pendant un appel réseau.
 * Un bouton désactivé perd le focus : s'il n'a pas été déplacé ailleurs entre-temps, il lui est rendu
 * à la fin de l'envoi (l'utilisateur du clavier reste là où il était).
 */
export async function pendantEnvoi(formulaire, traitement) {
    const boutons = qsa('button[type="submit"], button:not([type])', formulaire);
    if (formulaire.getAttribute('aria-busy') === 'true') {
        return undefined;
    }
    const actif = document.activeElement;
    formulaire.setAttribute('aria-busy', 'true');
    const etatsInitiaux = boutons.map((b) => b.disabled);
    boutons.forEach((b) => {
        b.disabled = true;
    });
    try {
        return await traitement();
    } finally {
        formulaire.removeAttribute('aria-busy');
        boutons.forEach((b, i) => {
            b.disabled = etatsInitiaux[i];
        });
        const perdu = !document.activeElement || document.activeElement === document.body;
        if (perdu && actif instanceof HTMLElement && actif !== document.body && actif.isConnected) {
            actif.focus({ preventScroll: true });
        }
    }
}

/* -------------------------------------------------------------------------
   Compteurs de caractères des zones de texte
   ------------------------------------------------------------------------- */

/** Palier d'annonce du nombre de caractères restants : 50, 20 puis 0 (null au-delà de 50). */
const palierDe = (reste) => [0, 20, 50].find((seuil) => reste <= seuil) ?? null;

export function initialiserCompteurs(racine = document) {
    qsa('[data-compteur-source]', racine).forEach((zone) => {
        if (zone.dataset.compteurActif) {
            return;
        }
        zone.dataset.compteurActif = '1';
        const compteur = document.getElementById(zone.dataset.compteurSource);
        if (!compteur) {
            return;
        }
        const maximum = Number(zone.getAttribute('maxlength')) || 0;
        let palierPrecedent = maximum > 0 ? palierDe(maximum - [...zone.value].length) : null;
        const mettreAJour = () => {
            const longueur = [...zone.value].length;
            compteur.textContent = maximum > 0 ? `${longueur} / ${maximum} caractères` : pluriel(longueur, 'caractère');
            compteur.classList.toggle('est-depasse', maximum > 0 && longueur >= maximum);
            if (maximum === 0) {
                return;
            }
            // Annonce discrète en approchant de la limite (le compteur visible n'est pas une zone live).
            const reste = maximum - longueur;
            const palier = palierDe(reste);
            if (palier !== null && (palierPrecedent === null || palier < palierPrecedent) && document.activeElement === zone) {
                annoncer(reste <= 0 ? 'Nombre maximal de caractères atteint.' : `Encore ${pluriel(reste, 'caractère')} possible${reste > 1 ? 's' : ''}.`);
            }
            palierPrecedent = palier;
        };
        zone.addEventListener('input', mettreAJour);
        zone.form?.addEventListener('reset', () => window.setTimeout(mettreAJour, 0));
        mettreAJour();
    });
}

/* -------------------------------------------------------------------------
   Éléments communs à toutes les pages
   ------------------------------------------------------------------------- */

function initialiserMenu() {
    const bouton = qs('.nav-principale__bascule');
    const liste = bouton ? document.getElementById(bouton.getAttribute('aria-controls')) : null;
    if (!bouton || !liste) {
        return;
    }
    const basculer = (ouvert) => {
        bouton.setAttribute('aria-expanded', String(ouvert));
        liste.classList.toggle('est-ouvert', ouvert);
    };
    bouton.addEventListener('click', () => basculer(bouton.getAttribute('aria-expanded') !== 'true'));
    document.addEventListener('keydown', (evenement) => {
        if (evenement.key === 'Escape' && bouton.getAttribute('aria-expanded') === 'true') {
            basculer(false);
            bouton.focus();
        }
    });
    document.addEventListener('click', (evenement) => {
        if (bouton.getAttribute('aria-expanded') === 'true' && !evenement.target.closest('.nav-principale')) {
            basculer(false);
        }
    });
    // Un lien d'ancre (« Commencer la visite » → #personnaliser) referme le menu.
    liste.addEventListener('click', (evenement) => {
        if (evenement.target.closest('a')) {
            basculer(false);
        }
    });
}

function initialiserAlertes() {
    qsa('[data-fermer-alerte]').forEach((bouton) => {
        bouton.hidden = false;
        bouton.addEventListener('click', () => {
            const alerte = bouton.closest('.alerte');
            if (alerte) {
                alerte.remove();
            }
            const principal = document.getElementById('contenu');
            if (principal) {
                principal.focus({ preventScroll: true });
            }
        });
    });
}

let initialise = false;

/** Initialisation commune, appelée une seule fois quel que soit le nombre de modules importés. */
export function initialiserPage() {
    if (initialise) {
        return;
    }
    initialise = true;
    document.documentElement.classList.remove('no-js');
    document.documentElement.classList.add('js');
    initialiserMenu();
    initialiserAlertes();
    initialiserDialogues();
    initialiserCompteurs();
}

initialiserPage();
