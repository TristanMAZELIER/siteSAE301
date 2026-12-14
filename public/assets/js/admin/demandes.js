/**
 * Demandes de modification proposées par les visiteurs, traitées sans rechargement de page.
 *
 * - « Accepter » envoie la valeur retenue (champ valeur_retenue du MLD), éventuellement retouchée ;
 *   pour un point d'information : titre, texte et position (degrés dans le formulaire, radians pour l'API) ;
 * - la position d'un point proposé se vérifie et s'ajuste directement sur la vue à 360° ;
 * - « Refuser » ouvre le dialogue de refus (motif obligatoire, communiqué à l'auteur) ;
 * - l'élément traité quitte la file, le focus passe au suivant, les compteurs suivent ;
 * - une notification propose « Annuler la décision » pendant quelques secondes (scénario de Marc) :
 *   la demande revient dans la file et le lieu retrouve son état d'avant.
 */
import { qs, qsa, toast, pendantEnvoi, effacerErreurs, annoncer } from '../ui.js';
import { envoyer, ErreurApi } from '../api.js';
import { donneesPage, mettreAJourCompteur, versRadians, versDegres } from './admin.js';
import { FileModeration, signalerErreur, extraitTexte } from './file-moderation.js';
import { ouvrirApercu, apercuDisponible, webglDisponible } from './apercu360.js';

const API = 'admin/demande.php';
const donnees = donneesPage();
const DELAI = Math.max(3, Number(donnees.delai) || 10);
const file = new FileModeration({ nom: 'demande', etat: donnees.etat || new URLSearchParams(window.location.search).get('etat') || 'en_attente' });

const estPoint = (element) => element.dataset.champDemande === 'point_info';

/** Point d'information tel qu'il est saisi dans le formulaire d'acceptation (angles en radians). */
function pointDuFormulaire(formulaire) {
    const valeur = (nom) => {
        const champ = formulaire.elements.namedItem(nom);

        return champ ? champ.value : '';
    };

    return {
        titre: valeur('titre').trim(),
        contenu: valeur('contenu').trim(),
        yaw: versRadians(valeur('yaw')),
        pitch: versRadians(valeur('pitch')),
    };
}

/* -------------------------------------------------------------------------
   Décisions
   ------------------------------------------------------------------------- */

function decisionPrise(element, demande, message) {
    const etatDecision = demande.etat;
    const retablir = file.retirer(element);
    const enAttente = file.ajusterOnglet('en_attente', -1);
    file.ajusterOnglet(etatDecision, 1);
    mettreAJourCompteur('demandes', enAttente);
    toast(`${message} Vous pouvez annuler pendant ${DELAI} secondes.`, {
        type: 'succes',
        duree: DELAI * 1000,
        barre: true,
        action: {
            libelle: 'Annuler la décision',
            surClic: () => annulerDecision(element, etatDecision, retablir),
        },
        surExpiration: () => file.oublier(element),
    });
}

async function annulerDecision(element, etatDecision, retablir) {
    try {
        const reponse = await envoyer(API, { action: 'annuler', id: Number(element.dataset.demande) });
        retablir();
        file.ajusterOnglet('en_attente', 1);
        file.ajusterOnglet(etatDecision, -1);
        mettreAJourCompteur('demandes', reponse.en_attente);
        toast(reponse.message, { type: 'succes' });
    } catch (erreur) {
        file.oublier(element);
        toast(erreur.message || 'La décision n’a pas pu être annulée.', { type: 'erreur' });
    }
}

async function accepter(formulaire, element) {
    const id = Number(element.dataset.demande);
    const valeur = estPoint(element) ? pointDuFormulaire(formulaire) : formulaire.elements.namedItem('valeur_retenue').value;
    try {
        const reponse = await envoyer(API, { action: 'accepter', id, valeur_retenue: valeur });
        decisionPrise(element, reponse.demande, reponse.message);
    } catch (erreur) {
        // Règle métier non respectée (longueur…) : message rattaché au champ de la valeur retenue.
        if (erreur instanceof ErreurApi && erreur.statut === 409 && !estPoint(element)) {
            throw new ErreurApi(erreur.message, 422, { valeur_retenue: erreur.message });
        }
        throw erreur;
    }
}

function initialiserDecisions() {
    if (!file.liste) {
        return;
    }
    file.liste.addEventListener('submit', (evenement) => {
        const formulaire = evenement.target.closest('form[data-decision]');
        const element = formulaire ? formulaire.closest('li[data-demande]') : null;
        if (!formulaire || !element || !['accepter', 'refuser'].includes(formulaire.dataset.decision)) {
            return;
        }
        evenement.preventDefault();
        effacerErreurs(formulaire);
        pendantEnvoi(formulaire, async () => {
            file.marquerEnvoi(element, true);
            try {
                if (formulaire.dataset.decision === 'accepter') {
                    await accepter(formulaire, element);
                } else {
                    const reponse = await envoyer(API, {
                        action: 'refuser',
                        id: Number(element.dataset.demande),
                        motif: formulaire.elements.namedItem('motif').value,
                        message: formulaire.elements.namedItem('message').value,
                    });
                    decisionPrise(element, reponse.demande, reponse.message);
                }
            } catch (erreur) {
                file.marquerEnvoi(element, false);
                // Les erreurs de validation du lieu (nom, description…) concernent la valeur retenue.
                const correspondances = estPoint(element) ? {} : { nom: 'valeur_retenue', description: 'valeur_retenue', video_description: 'valeur_retenue' };
                signalerErreur(formulaire, erreur, correspondances);
            }
        });
    });
}

/* -------------------------------------------------------------------------
   Points d'information : vérification et ajustement de la position sur la vue à 360°
   ------------------------------------------------------------------------- */

function initialiserPositions() {
    if (!file.liste || !apercuDisponible()) {
        return;
    }
    const placementPossible = webglDisponible();

    qsa('li[data-demande]', file.liste).forEach((element) => {
        const bouton = qs('[data-repositionner]', element);
        const formulaire = qs('form[data-decision="accepter"]', element);
        if (!bouton || !formulaire) {
            return;
        }
        bouton.hidden = !placementPossible;
        bouton.addEventListener('click', () => {
            const point = pointDuFormulaire(formulaire);
            ouvrirApercu({
                idSalle: Number(element.dataset.salle),
                nom: qs('.moderation__titre', element)?.textContent.replace(/^\s*Demande sur\s*/, '').trim() || '',
                point: { ...point, titre: point.titre || 'Point proposé' },
                declencheur: bouton,
                surPlacement: (position) => {
                    formulaire.elements.namedItem('yaw').value = String(versDegres(position.yaw));
                    formulaire.elements.namedItem('pitch').value = String(versDegres(position.pitch));
                    annoncer('Angles du formulaire mis à jour.');
                },
            });
        });
    });
}

/* -------------------------------------------------------------------------
   Initialisation
   ------------------------------------------------------------------------- */

initialiserDecisions();
initialiserPositions();
// « Voir le point sur la vue 360° » montre la position actuellement saisie dans le formulaire.
file.activerApercus((lien) => {
    if (!lien.hasAttribute('data-apercu-point')) {
        return {};
    }
    const formulaire = qs('form[data-decision="accepter"]', lien.closest('li'));

    return formulaire ? { point: pointDuFormulaire(formulaire) } : {};
});
file.activerDialogueRefus({
    extrait: (element) => {
        if (estPoint(element)) {
            const titre = qs('.comparaison__colonne--proposee strong', element);

            return `Point d’information proposé : ${extraitTexte(titre ? titre.textContent : '')}`;
        }
        const proposition = qs('.comparaison__colonne--proposee p', element);

        return `Proposition : ${extraitTexte(proposition ? proposition.textContent : '')}`;
    },
    refuser: async (element, { motif, message }) => {
        const reponse = await envoyer(API, { action: 'refuser', id: Number(element.dataset.demande), motif, message });

        return () => decisionPrise(element, reponse.demande, reponse.message);
    },
});
