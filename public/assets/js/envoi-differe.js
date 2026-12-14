/**
 * Envoi différé des contributions quand le réseau est coupé (scénario de Léa, GDP : « si elle est
 * hors ligne, sa contribution est enregistrée dans une file d'attente pour être envoyée ultérieurement »).
 *
 * - Seul un serveur injoignable (statut 0) met une contribution en attente : une erreur de saisie
 *   ou la limite de 3 contributions (RG15) restent signalées tout de suite.
 * - La file est gardée dans le stockage local du navigateur, sur l'appareil de la personne
 *   uniquement, et effacée dès l'envoi (ou au bout de 7 jours) : aucun traceur, aucun tiers.
 * - L'envoi reprend au retour du réseau (événement « online ») ou à la prochaine ouverture de la visite.
 */
import { urlBase } from './ui.js';
import { envoyer } from './api.js';

const CHEMINS_AUTORISES = ['commentaire.php', 'demande_modification.php'];
const DUREE_CONSERVATION = 7 * 24 * 3600 * 1000;

/** Clé propre à l'installation (plusieurs copies du site peuvent partager une même origine). */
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

/** @returns {boolean} false si le stockage local est indisponible (navigation privée stricte, quota plein) */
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
 * Garde une contribution pour l'envoyer plus tard.
 *
 * @param {string} chemin « commentaire.php » ou « demande_modification.php »
 * @param {object} corps données du formulaire, telles qu'elles auraient été envoyées
 * @returns {boolean} true si la contribution est bien gardée sur l'appareil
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

/** Nombre de contributions qui attendent le retour du réseau. */
export function nombreEnAttente() {
    return lireFile().length;
}

let envoiEnCours = false;

/**
 * Envoie, dans l'ordre, les contributions en attente.
 *
 * Une contribution reste dans la file si le serveur est toujours injoignable (0), si le jeton de
 * la page a expiré (403 : nouvel essai au prochain chargement, avec un jeton neuf) ou si le
 * service est indisponible (5xx). Elle est abandonnée, avec un message, en cas de refus définitif
 * (saisie invalide, lieu supprimé, limite de contributions atteinte).
 *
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
