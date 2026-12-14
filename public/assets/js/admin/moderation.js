/**
 * A04 — Modération des contributions sans rechargement de page (RG11 à RG14).
 *
 * Sans JavaScript, chaque décision est un formulaire classique traité par le serveur (puis redirection).
 * Avec JavaScript, les mêmes formulaires passent par l'API admin/commentaire.php :
 * - valider (avec la correction éventuelle d'une coquille), traiter un signalement, refuser avec motif ;
 * - l'élément quitte la file, le focus passe au suivant et une notification propose « Annuler »
 *   pendant quelques secondes (scénario de Marc : droit à l'erreur) ;
 * - répondre à une question déjà publiée, supprimer définitivement une contribution archivée ;
 * - compteurs du menu et des onglets tenus à jour.
 */
import { qs, toast, pendantEnvoi, effacerErreurs, icone, remplirDate, texteMultiligne, pluriel } from '../ui.js';
import { envoyer, supprimer } from '../api.js';
import { donneesPage, mettreAJourCompteur } from './admin.js';
import { FileModeration, signalerErreur, extraitTexte } from './file-moderation.js';

const API = 'admin/commentaire.php';
const donnees = donneesPage();
const DELAI = Math.max(3, Number(donnees.delai) || 10);
const file = new FileModeration({ nom: 'contribution', etat: donnees.etat || 'en_attente' });

/* -------------------------------------------------------------------------
   Alerte « N signalements à vérifier en priorité »
   ------------------------------------------------------------------------- */

function ajusterSignalements(delta) {
    const alerte = qs('[data-alerte-signalements]');
    const nombre = alerte ? qs('[data-nombre-signalements]', alerte) : null;
    if (!nombre) {
        return;
    }
    const valeur = Math.max(0, (Number(nombre.textContent.replace(/\D+/g, '')) || 0) + delta);
    nombre.textContent = pluriel(valeur, 'signalement');
    alerte.hidden = valeur === 0;
}

/* -------------------------------------------------------------------------
   Décision prise : retrait de la file et annulation possible
   ------------------------------------------------------------------------- */

/**
 * @param {HTMLElement} element élément de la file
 * @param {{contribution: {id: number, etat: string}, en_attente: number}} reponse réponse de l'API
 * @param {string} message texte de la notification
 */
function decisionPrise(element, reponse, message) {
    const etatDecision = reponse.contribution.etat;
    const estSignalement = element.dataset.type === 'signalement';
    const retablir = file.retirer(element);
    mettreAJourCompteur('contributions', reponse.en_attente);
    file.ajusterOnglet('en_attente', -1);
    file.ajusterOnglet(etatDecision, 1);
    if (estSignalement) {
        ajusterSignalements(-1);
    }

    toast(`${message} Vous pouvez annuler pendant ${DELAI} secondes.`, {
        type: 'succes',
        duree: DELAI * 1000,
        barre: true,
        action: {
            libelle: 'Annuler la décision',
            surClic: () => annulerDecision(element, etatDecision, estSignalement, retablir),
        },
        surExpiration: () => file.oublier(element),
    });
}

async function annulerDecision(element, etatDecision, estSignalement, retablir) {
    const id = Number(element.dataset.contribution);
    try {
        const reponse = await envoyer(API, { action: 'annuler', id });
        retablir();
        mettreAJourCompteur('contributions', reponse.en_attente);
        file.ajusterOnglet('en_attente', 1);
        file.ajusterOnglet(etatDecision, -1);
        if (estSignalement) {
            ajusterSignalements(1);
        }
        toast(reponse.message, { type: 'succes' });
    } catch (erreur) {
        file.oublier(element);
        toast(erreur.message || 'La décision n’a pas pu être annulée.', { type: 'erreur' });
    }
}

/* -------------------------------------------------------------------------
   Formulaires de décision
   ------------------------------------------------------------------------- */

async function valider(formulaire, element) {
    const id = Number(element.dataset.contribution);
    const corps = { action: 'valider', id };
    // Le texte corrigé n'est envoyé que s'il a changé : sinon la contribution est publiée telle quelle.
    const contenu = formulaire.elements.namedItem('contenu');
    if (contenu instanceof HTMLTextAreaElement && contenu.value.trim() !== contenu.defaultValue.trim()) {
        corps.contenu = contenu.value;
    }
    const champReponse = formulaire.elements.namedItem('reponse');
    const texteReponse = champReponse instanceof HTMLTextAreaElement ? champReponse.value.trim() : '';

    const reponse = await envoyer(API, corps);
    let message = reponse.message;
    if (texteReponse !== '') {
        try {
            await envoyer(API, { action: 'repondre', id, reponse: texteReponse });
            message = 'Question publiée avec la réponse de l’équipe.';
        } catch (erreur) {
            toast(`La question est publiée, mais la réponse n’a pas été enregistrée : ${erreur.message}`, { type: 'erreur', duree: 0 });
        }
    }
    decisionPrise(element, reponse, message);
}

async function traiter(element) {
    const reponse = await envoyer(API, { action: 'traiter', id: Number(element.dataset.contribution) });
    decisionPrise(element, reponse, reponse.message);
}

/** Refus envoyé depuis le formulaire dépliable (repli si le dialogue de refus est absent). */
async function refuserDepuisFormulaire(formulaire, element) {
    const reponse = await envoyer(API, {
        action: 'refuser',
        id: Number(element.dataset.contribution),
        motif: formulaire.elements.namedItem('motif').value,
        message: formulaire.elements.namedItem('message').value,
    });
    decisionPrise(element, reponse, reponse.message);
}

/** Réponse publiée (ou modifiée) sous une question déjà validée. */
async function repondre(formulaire, element) {
    const texte = formulaire.elements.namedItem('reponse').value.trim();
    const reponse = await envoyer(API, { action: 'repondre', id: Number(element.dataset.contribution), reponse: texte });
    const contribution = reponse.contribution;
    let bloc = qs('.contribution__reponse', element);
    if (!bloc) {
        bloc = document.createElement('div');
        bloc.className = 'contribution__reponse';
        const titre = document.createElement('p');
        titre.className = 'contribution__reponse-titre';
        titre.append(icone('message'), document.createTextNode('Réponse publiée '), document.createElement('time'));
        bloc.append(titre, document.createElement('p'));
        formulaire.before(bloc);
    }
    remplirDate(qs('time', bloc), contribution.repondu_le);
    texteMultiligne(bloc.lastElementChild, contribution.reponse || texte);
    const libelle = qs('label', formulaire);
    if (libelle) {
        libelle.textContent = 'Modifier la réponse publiée';
    }
    formulaire.elements.namedItem('reponse').defaultValue = contribution.reponse || texte;
    toast(reponse.message, { type: 'succes' });
}

async function supprimerDefinitivement(element) {
    const reponse = await supprimer(API, { id: Number(element.dataset.contribution) });
    file.retirer(element);
    file.oublier(element);
    file.ajusterOnglet(file.etat, -1);
    toast(reponse.message, { type: 'succes' });
}

const TRAITEMENTS = {
    valider: (formulaire, element) => valider(formulaire, element),
    traiter: (formulaire, element) => traiter(element),
    refuser: (formulaire, element) => refuserDepuisFormulaire(formulaire, element),
    repondre: (formulaire, element) => repondre(formulaire, element),
    supprimer: (formulaire, element) => supprimerDefinitivement(element),
};

function initialiserDecisions() {
    if (!file.liste) {
        return;
    }
    file.liste.addEventListener('submit', (evenement) => {
        const formulaire = evenement.target.closest('form[data-decision]');
        const traitement = formulaire ? TRAITEMENTS[formulaire.dataset.decision] : null;
        const element = formulaire ? formulaire.closest('li[data-contribution]') : null;
        if (!traitement || !element) {
            return;
        }
        evenement.preventDefault();
        effacerErreurs(formulaire);
        // Une décision qui retire l'élément de la file le grise pendant l'envoi.
        const retire = formulaire.dataset.decision !== 'repondre';
        pendantEnvoi(formulaire, async () => {
            if (retire) {
                file.marquerEnvoi(element, true);
            }
            try {
                await traitement(formulaire, element);
            } catch (erreur) {
                file.marquerEnvoi(element, false);
                signalerErreur(formulaire, erreur);
            }
        });
    });
}

/* -------------------------------------------------------------------------
   Initialisation
   ------------------------------------------------------------------------- */

initialiserDecisions();
file.activerApercus();
file.activerDialogueRefus({
    extrait: (element) => {
        const texte = qs('[data-texte]', element);
        const type = element.dataset.type === 'signalement' ? 'Signalement' : element.dataset.type === 'question' ? 'Question' : 'Commentaire';

        return `${type} : ${extraitTexte(texte ? texte.textContent : '')}`;
    },
    refuser: async (element, { motif, message }) => {
        const reponse = await envoyer(API, { action: 'refuser', id: Number(element.dataset.contribution), motif, message });

        return () => decisionPrise(element, reponse, reponse.message);
    },
});
