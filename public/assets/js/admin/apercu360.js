/**
 * Aperçu à 360° « en contexte » dans le dialogue #dialogue-apercu (modération des contributions et
 * des demandes de modification) : le modérateur vérifie le lieu concerné sans quitter la file.
 *
 * - la visionneuse WebGL n'est créée qu'à la première ouverture (aucun coût si l'aperçu n'est pas utilisé) ;
 * - les flèches de la vue mènent aux lieux voisins, les points d'information affichent leur texte ;
 * - un point d'information proposé est montré à sa position (marqueur provisoire) ;
 * - en mode placement, un clic sur la photo (ou la visée au clavier puis Entrée) renvoie la position choisie.
 *
 * Les données viennent de l'API d'administration (admin/salle.php), sans effet sur les statistiques de visite.
 * Fournit aussi les conversions communes (lieu → options de la visionneuse, liens et points → marqueurs).
 */
import { qs, urlSite, annoncer, toast, ouvrirDialogue } from '../ui.js';
import { lire } from '../api.js';
import { Viewer360 } from '../viewer360.js';
import { versDegres } from './admin.js';

const NIVEAUX = { 0: 'Rez-de-chaussée', 1: '1er étage', 2: '2e étage', 3: '3e étage' };

/** Nom d'un niveau, identique à la configuration du serveur pour les niveaux 0 à 3. */
export function nomNiveau(etage) {
    const n = Number(etage);
    if (Object.prototype.hasOwnProperty.call(NIVEAUX, n)) {
        return NIVEAUX[n];
    }

    return n < 0 ? `Sous-sol ${-n}` : `${n}e étage`;
}

/** Options de Viewer360.charger() pour le détail d'un lieu renvoyé par admin/salle.php. */
export function optionsPanorama(detail, vue = null) {
    const panorama = detail.panorama || {};

    return {
        url: panorama.disponible ? panorama.url : null,
        urlMobile: panorama.disponible ? panorama.url_mobile : null,
        nom: detail.salle.nom,
        departement: detail.salle.departement,
        niveau: nomNiveau(detail.salle.etage),
        vue,
    };
}

/** Marqueurs de la visionneuse pour les flèches et les points d'information d'un lieu. */
export function marqueursLieu(detail) {
    const etage = Number(detail.salle.etage);
    const liens = (detail.liens || []).map((lien) => {
        const ecart = Number(lien.etage_arrivee) - etage;
        const classes = [];
        if (ecart > 0) {
            classes.push('marqueur--etage-haut');
        } else if (ecart < 0) {
            classes.push('marqueur--etage-bas');
        }

        return {
            id: `lien-${lien.id}`,
            type: 'lien',
            yaw: Number(lien.yaw),
            pitch: Number(lien.pitch),
            libelle: `Aller vers : ${lien.nom_arrivee}${ecart !== 0 ? ` (${nomNiveau(lien.etage_arrivee)})` : ''}`,
            etiquette: lien.nom_arrivee,
            classes,
            donnees: lien,
        };
    });
    const points = (detail.points || []).map((point) => ({
        id: `info-${point.id}`,
        type: 'info',
        yaw: Number(point.yaw),
        pitch: Number(point.pitch),
        libelle: `Information : ${point.titre}`,
        etiquette: point.titre,
        donnees: point,
    }));

    return [...liens, ...points];
}

let webgl = null;

/** Le navigateur sait-il afficher la vue à 360° (WebGL) ? Résultat mémorisé. */
export function webglDisponible() {
    if (webgl === null) {
        try {
            const toile = document.createElement('canvas');
            const contexte = toile.getContext('webgl') || toile.getContext('experimental-webgl');
            webgl = Boolean(contexte);
            contexte?.getExtension('WEBGL_lose_context')?.loseContext();
        } catch {
            webgl = false;
        }
    }

    return webgl;
}

/* -------------------------------------------------------------------------
   Dialogue d'aperçu
   ------------------------------------------------------------------------- */

const CONSIGNE = 'Cliquez sur la photo à l’endroit voulu, ou visez avec les flèches du clavier puis appuyez sur Entrée.';

let visionneuse = null;
let session = null;
let numeroChargement = 0;

function elements() {
    const boite = document.getElementById('dialogue-apercu');
    if (!(boite instanceof HTMLDialogElement)) {
        return null;
    }

    return {
        boite,
        cadre: qs('[data-apercu-cadre]', boite),
        titre: qs('[data-apercu-titre]', boite),
        note: qs('[data-apercu-note]', boite),
        lien: qs('[data-apercu-lien]', boite),
    };
}

/** L'aperçu est présent sur la page (dialogue rendu par le serveur). */
export const apercuDisponible = () => elements() !== null;

function afficherNote(el, texte) {
    if (!el.note) {
        return;
    }
    el.note.textContent = texte || '';
    el.note.hidden = !texte;
}

function surMarqueur(el, marqueur) {
    const donnees = marqueur.donnees || {};
    if (marqueur.type === 'info') {
        afficherNote(el, `${donnees.titre} — ${donnees.contenu}`);
        annoncer(`Information : ${donnees.titre}. ${donnees.contenu}`);

        return;
    }
    if (session && typeof session.surPlacement === 'function') {
        annoncer('Placement en cours : la navigation vers les autres lieux est désactivée.');

        return;
    }
    afficherLieu(el, Number(donnees.id_arrivee)).then((detail) => {
        if (detail) {
            annoncer(`Vous êtes dans : ${detail.salle.nom}.`);
        }
    });
}

function preparer(el) {
    if (visionneuse) {
        return visionneuse;
    }
    visionneuse = new Viewer360(el.cadre, {
        libelle: '',
        idAide: 'aide-apercu',
        surMarqueur: (marqueur) => surMarqueur(el, marqueur),
    });
    visionneuse.lierCommandes(qs('[data-commandes]', el.cadre), {
        surErreur: (message) => toast(message, { type: 'erreur' }),
    });
    el.boite.addEventListener('close', () => {
        numeroChargement += 1; // un chargement encore en cours est abandonné
        visionneuse.desactiverChoix();
        if (visionneuse.estPleinEcran()) {
            visionneuse.quitterPleinEcran();
        }
        session = null;
    });

    return visionneuse;
}

/** Charge un lieu dans l'aperçu ; null si le chargement a échoué ou a été remplacé par un autre. */
async function afficherLieu(el, idSalle, { vue = null } = {}) {
    const numero = ++numeroChargement;
    let detail;
    try {
        detail = await lire('admin/salle.php', { id: idSalle });
    } catch (erreur) {
        if (numero === numeroChargement) {
            afficherNote(el, erreur.message || 'Impossible de charger ce lieu.');
        }

        return null;
    }
    if (numero !== numeroChargement) {
        return null;
    }
    el.titre.textContent = detail.salle.nom;
    if (el.lien) {
        el.lien.href = urlSite(`visite.php?salle=${detail.salle.id}`);
    }
    await visionneuse.charger({ ...optionsPanorama(detail, vue), marqueurs: marqueursLieu(detail) });
    if (numero !== numeroChargement) {
        return null;
    }
    afficherNote(el, detail.panorama && detail.panorama.disponible
        ? ''
        : 'Photo 360° à venir : la vue affichée est provisoire (le quadrillage sert de repère pour les positions).');

    return detail;
}

function activerPlacement(el, consigne = CONSIGNE) {
    if (!session || typeof session.surPlacement !== 'function') {
        return;
    }
    const { surPlacement, libelle } = session;
    const actif = visionneuse.activerChoix({
        consigne,
        surChoix: (position) => {
            visionneuse.definirBrouillon(position, libelle);
            surPlacement(position);
            // Le mode reste actif pour ajuster la position jusqu'à la fermeture de l'aperçu.
            window.setTimeout(() => {
                if (el.boite.open && session) {
                    activerPlacement(el, `Position retenue : ${versDegres(position.yaw)}° horizontalement, ${versDegres(position.pitch)}° verticalement. Cliquez ailleurs pour l’ajuster, ou fermez l’aperçu.`);
                }
            }, 0);
        },
        surAnnulation: () => {
            if (session) {
                session.surPlacement = null;
            }
            afficherNote(el, 'Placement terminé : les angles du formulaire contiennent la dernière position choisie.');
        },
    });
    if (!actif) {
        afficherNote(el, 'Ce navigateur ne permet pas de viser sur la vue à 360° (WebGL indisponible) : saisissez les angles dans le formulaire.');
    }
}

/**
 * Ouvre l'aperçu d'un lieu.
 *
 * @param {object} options
 * @param {number} options.idSalle
 * @param {string} [options.nom] nom affiché pendant le chargement
 * @param {{titre?: string, contenu?: string, yaw: number, pitch: number}|null} [options.point] point à montrer (radians)
 * @param {((position: {yaw: number, pitch: number}) => void)|null} [options.surPlacement] active le mode placement
 * @param {HTMLElement|null} [options.declencheur] élément qui reprend le focus à la fermeture
 * @returns {Promise<boolean>} false si l'aperçu n'a pas pu être affiché
 */
export async function ouvrirApercu({ idSalle, nom = '', point = null, surPlacement = null, declencheur = document.activeElement } = {}) {
    const el = elements();
    if (!el || !el.cadre) {
        return false;
    }
    session = {
        surPlacement: typeof surPlacement === 'function' ? surPlacement : null,
        libelle: point && point.titre ? point.titre : 'Position choisie',
    };
    el.titre.textContent = nom || 'Vue à 360°';
    afficherNote(el, '');
    ouvrirDialogue(el.boite, declencheur);
    preparer(el);

    const vue = point ? { yaw: Number(point.yaw), pitch: Math.max(-0.6, Math.min(0.6, Number(point.pitch))) } : null;
    const detail = await afficherLieu(el, idSalle, { vue });
    if (!detail || !el.boite.open) {
        return false;
    }
    if (point) {
        visionneuse.definirBrouillon({ yaw: Number(point.yaw), pitch: Number(point.pitch) }, session.libelle);
        if (point.contenu) {
            const provisoire = !(detail.panorama && detail.panorama.disponible);
            afficherNote(el, `Point proposé — ${point.titre} : ${point.contenu}${provisoire ? ' (Photo 360° à venir : vue provisoire.)' : ''}`);
        }
    }
    if (session && session.surPlacement) {
        activerPlacement(el);
    }

    return true;
}
