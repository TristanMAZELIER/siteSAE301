/**
 * Client des API REST du site (réponses JSON { ok, … }).
 *
 * - ajoute le jeton CSRF (en-tête X-CSRF-Token) à toute requête qui modifie des données ;
 * - transforme les réponses d'erreur en exceptions ErreurApi (statut, message, erreurs par champ) ;
 * - n'utilise que fetch et navigator.sendBeacon : aucune bibliothèque, aucun appel hors du site.
 */
import { urlBase } from './ui.js';

export class ErreurApi extends Error {
    /**
     * @param {string} message message lisible, affichable tel quel
     * @param {number} statut code HTTP (0 : serveur injoignable)
     * @param {Record<string, string>} erreurs erreurs de validation par champ (statut 422)
     * @param {object|null} donnees corps complet de la réponse
     */
    constructor(message, statut, erreurs = {}, donnees = null) {
        super(message);
        this.name = 'ErreurApi';
        this.statut = statut;
        this.erreurs = erreurs && typeof erreurs === 'object' ? erreurs : {};
        this.donnees = donnees;
    }

    get estValidation() {
        return this.statut === 422 && Object.keys(this.erreurs).length > 0;
    }
}

/** Jeton anti-CSRF de la session, publié par le serveur dans une balise <meta>. */
export function jetonCsrf() {
    const meta = document.querySelector('meta[name="csrf-token"]');

    return meta ? meta.content : '';
}

/** URL d'un point d'entrée de l'API (« salle.php », « admin/lien.php »…) avec ses paramètres. */
export function urlApi(chemin, parametres = {}) {
    const url = new URL(`${urlBase()}api/${String(chemin).replace(/^\/+/, '')}`, window.location.origin);
    for (const [cle, valeur] of Object.entries(parametres || {})) {
        if (valeur !== null && valeur !== undefined && valeur !== '') {
            url.searchParams.set(cle, typeof valeur === 'boolean' ? (valeur ? '1' : '0') : String(valeur));
        }
    }

    return url.toString();
}

/**
 * Appel générique.
 *
 * @param {string} chemin
 * @param {{methode?: string, parametres?: object, corps?: object|FormData|null, signal?: AbortSignal}} options
 * @returns {Promise<object>} corps JSON de la réponse (ok === true)
 * @throws {ErreurApi|DOMException} DOMException « AbortError » si la requête a été annulée
 */
export async function requete(chemin, { methode = 'GET', parametres = {}, corps = null, signal = undefined } = {}) {
    const options = {
        method: methode,
        headers: { Accept: 'application/json' },
        credentials: 'same-origin',
        signal,
    };
    if (methode !== 'GET' && methode !== 'HEAD') {
        options.headers['X-CSRF-Token'] = jetonCsrf();
        if (corps instanceof FormData) {
            options.body = corps; // le navigateur fixe lui-même l'en-tête multipart
        } else if (corps !== null && corps !== undefined) {
            options.headers['Content-Type'] = 'application/json';
            options.body = JSON.stringify(corps);
        }
    }

    let reponse;
    try {
        reponse = await fetch(urlApi(chemin, parametres), options);
    } catch (erreur) {
        if (erreur && erreur.name === 'AbortError') {
            throw erreur;
        }
        throw new ErreurApi('Impossible de joindre le serveur. Vérifie la connexion internet, puis réessaie.', 0);
    }

    let donnees = null;
    try {
        donnees = await reponse.json();
    } catch {
        donnees = null;
    }

    if (!reponse.ok || !donnees || donnees.ok === false) {
        const message = donnees && typeof donnees.message === 'string' && donnees.message !== ''
            ? donnees.message
            : messageParDefaut(reponse.status);
        throw new ErreurApi(message, reponse.status, donnees ? donnees.erreurs : {}, donnees);
    }

    return donnees;
}

function messageParDefaut(statut) {
    switch (statut) {
        case 401:
            return 'Ta session a expiré : recharge la page.';
        case 403:
            return 'Action non autorisée. Recharge la page puis réessaie.';
        case 404:
            return 'Élément introuvable.';
        case 429:
            return 'Trop de demandes en peu de temps : patiente un instant.';
        default:
            return statut >= 500 ? 'Le service est momentanément indisponible. Réessaie dans un instant.' : `Erreur ${statut}.`;
    }
}

export const lire = (chemin, parametres = {}, options = {}) => requete(chemin, { ...options, parametres });

export const envoyer = (chemin, corps = {}, options = {}) => requete(chemin, { ...options, methode: 'POST', corps });

export const modifier = (chemin, corps = {}, options = {}) => requete(chemin, { ...options, methode: 'PUT', corps });

export const supprimer = (chemin, parametres = {}, options = {}) => requete(chemin, { ...options, methode: 'DELETE', parametres });

/**
 * Envoi « au départ de la page » (fermeture d'onglet, lien externe) : sendBeacon survit au
 * déchargement de la page, contrairement à fetch. Le jeton CSRF voyage dans le champ _csrf.
 *
 * @returns {boolean} true si le navigateur a accepté l'envoi
 */
export function balise(chemin, donnees) {
    const formulaire = new FormData();
    formulaire.append('_csrf', jetonCsrf());
    for (const [cle, valeur] of Object.entries(donnees || {})) {
        if (valeur !== null && valeur !== undefined) {
            formulaire.append(cle, String(valeur));
        }
    }
    const url = urlApi(chemin);
    if (navigator.sendBeacon && navigator.sendBeacon(url, formulaire)) {
        return true;
    }
    // Repli : fetch keepalive (même garantie sur les navigateurs sans sendBeacon).
    fetch(url, { method: 'POST', body: formulaire, credentials: 'same-origin', keepalive: true }).catch(() => {});

    return false;
}

/** Objet simple à partir d'un formulaire (les cases non cochées sont absentes, comme en HTML). */
export function formulaireVersObjet(formulaire) {
    const objet = {};
    for (const [cle, valeur] of new FormData(formulaire).entries()) {
        if (cle === '_csrf') {
            continue;
        }
        objet[cle] = typeof valeur === 'string' ? valeur : valeur.name;
    }

    return objet;
}
