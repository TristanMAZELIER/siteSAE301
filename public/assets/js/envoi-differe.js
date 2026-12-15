import { urlBase } from './ui.js';
import { envoyer } from './api.js';

const CHEMINS_AUTORISES = ['commentaire.php', 'demande_modification.php'];
const DUREE_CONSERVATION = 7 * 24 * 3600 * 1000;

const cle = () => `visite-iut:${urlBase()}:envois-en-attente`;

function lireFile() {
    try {
        const file = JSON.parse(window.localStorage.getItem(cle()) || '[]');
        if (!Array.isArray(file)) {
            return [];
        }

        return file.filter((envoi) => envoi
            && typeof envoi.id === 'string'
            && CHEMINS_AUTORISES.includes(envoi.chemin)
            && envoi.corps && typeof envoi.corps === 'object'
            && Date.now() - Number(envoi.le) < DUREE_CONSERVATION);
    } catch {
        return [];
    }
}

/** @returns {boolean} */
function ecrireFile(file) {
    try {
        if (file.length === 0) {
            window.localStorage.removeItem(cle());
        } else {
            window.localStorage.setItem(cle(), JSON.stringify(file));
        }

        return true;
    } catch {
        return false;
    }
}

function retirer(id) {
    ecrireFile(lireFile().filter((envoi) => envoi.id !== id));
}

/**
 * @param {string} chemin
 * @param {object} corps
 * @returns {boolean}
 */
export function mettreEnAttente(chemin, corps) {
    if (!CHEMINS_AUTORISES.includes(chemin)) {
        return false;
    }
    const id = typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function'
        ? crypto.randomUUID()
        : `${Date.now()}-${Math.random().toString(36).slice(2)}`;
    const file = lireFile();
    file.push({ id, chemin, corps, le: Date.now() });

    return ecrireFile(file);
}

export function nombreEnAttente() {
    return lireFile().length;
}

let envoiEnCours = false;

/**
 * @param {(resultat: {ok: boolean, message: string, restantes?: number}) => void} surResultat
 */
export async function envoyerEnAttente(surResultat) {
    if (envoiEnCours || navigator.onLine === false) {
        return;
    }
    envoiEnCours = true;
    try {
        for (const envoi of lireFile()) {
            try {
                const reponse = await envoyer(envoi.chemin, envoi.corps);
                retirer(envoi.id);
                surResultat({ ok: true, message: reponse.message, restantes: reponse.restantes });
            } catch (erreur) {
                const statut = erreur && typeof erreur.statut === 'number' ? erreur.statut : 0;
                if (statut === 0 || statut === 403 || statut >= 500) {
                    break;
                }
                retirer(envoi.id);
                surResultat({ ok: false, message: erreur.message, restantes: statut === 429 ? 0 : undefined });
            }
        }
    } finally {
        envoiEnCours = false;
    }
}
