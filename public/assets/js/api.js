import { urlBase } from './ui.js';

export class ErreurApi extends Error {
    /**
     * @param {string} message 
     * @param {number} statut
     * @param {Record<string, string>} erreurs
     * @param {object|null} donnees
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

export function jetonCsrf() {
    const meta = document.querySelector('meta[name="csrf-token"]');

    return meta ? meta.content : '';
}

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
 * @param {string} chemin
 * @param {{methode?: string, parametres?: object, corps?: object|FormData|null, signal?: AbortSignal}} options
 * @returns {Promise<object>}
 * @throws {ErreurApi|DOMException}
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
            options.body = corps;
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
 * @returns {boolean}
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
    fetch(url, { method: 'POST', body: formulaire, credentials: 'same-origin', keepalive: true }).catch(() => {});

    return false;
}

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
