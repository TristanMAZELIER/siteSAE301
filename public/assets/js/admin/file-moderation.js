/**
 * Outils communs aux files de modération (contributions des visiteurs et demandes de modification).
 *
 * - retrait d'un élément traité sans rechargement, focus déplacé sur l'élément suivant (RGAA 12.8 / 7.1) ;
 * - rangs « n° 2 sur 5 », résumé de la file, message « file vide », compteurs des onglets ;
 * - dialogue de refus (motif obligatoire) ouvert à la place du formulaire dépliable ;
 * - liens « Voir le lieu à 360° » ouverts dans l'aperçu intégré ;
 * - affichage des erreurs renvoyées par l'API sous les champs concernés.
 */
import { qs, qsa, ouvrirDialogue, fermerDialogue, afficherErreurs, effacerErreurs, pendantEnvoi, pluriel } from '../ui.js';
import { nombre, signalerErreur } from './admin.js';
import { ouvrirApercu, apercuDisponible } from './apercu360.js';

/** Lit un nombre affiché (« 1 234 ») en ignorant les séparateurs. */
const lireNombre = (texte) => Number(String(texte || '').replace(/\D+/g, '')) || 0;

export class FileModeration {
    /**
     * @param {{nom: string, nomPluriel?: string, etat: string, titre?: string}} options
     *        nom : « contribution » ou « demande » ; etat : onglet affiché (« en_attente »…)
     */
    constructor({ nom, nomPluriel = `${nom}s`, etat }) {
        this.nom = nom;
        this.nomPluriel = nomPluriel;
        this.etat = etat;
        this.liste = qs('[data-file]');
        this.vide = qs('[data-file-vide]');
        this.resume = qs('[data-resume]');
    }

    /** Éléments encore visibles dans la file. */
    get elements() {
        return this.liste ? qsa(':scope > li:not([hidden])', this.liste) : [];
    }

    /** Ajoute delta au compteur d'un onglet ; renvoie la nouvelle valeur. */
    ajusterOnglet(etat, delta) {
        const compteur = qs(`[data-compteur-etat="${etat}"]`);
        if (!compteur) {
            return 0;
        }
        const valeur = Math.max(0, lireNombre(compteur.textContent) + delta);
        compteur.textContent = nombre(valeur);

        return valeur;
    }

    /** Valeur actuelle du compteur d'un onglet. */
    valeurOnglet(etat) {
        const compteur = qs(`[data-compteur-etat="${etat}"]`);

        return compteur ? lireNombre(compteur.textContent) : 0;
    }

    /** Rangs, résumé et message « file vide » recalculés après un retrait ou un rétablissement. */
    actualiser() {
        const elements = this.elements;
        const total = elements.length;
        elements.forEach((element, index) => {
            const rang = qs('.moderation__rang', element);
            if (rang) {
                rang.textContent = `n° ${index + 1} sur ${total}`;
            }
        });
        if (this.resume) {
            const ordre = this.etat === 'en_attente' && total > 1 ? ', de la plus ancienne à la plus récente' : '';
            this.resume.textContent = `${pluriel(total, this.nom, this.nomPluriel)}${ordre}.`;
        }
        if (this.vide) {
            this.vide.hidden = total > 0;
        }
    }

    /**
     * Retire un élément traité de la file et place le focus sur le suivant (ou le précédent,
     * ou le message « file vide »). L'élément reste dans la page, masqué, tant qu'il peut être rétabli.
     *
     * @returns {() => void} fonction qui rétablit l'élément à sa place
     */
    retirer(element) {
        const elements = this.elements;
        const index = elements.indexOf(element);
        const voisin = elements[index + 1] || elements[index - 1] || null;
        element.classList.remove('est-sortante');
        element.removeAttribute('aria-busy');
        element.hidden = true;
        this.actualiser();
        if (voisin) {
            qs('.moderation__titre', voisin)?.focus();
        } else if (this.vide) {
            this.vide.setAttribute('tabindex', '-1');
            this.vide.focus();
        }

        return () => {
            element.hidden = false;
            this.actualiser();
            const titre = qs('.moderation__titre', element);
            titre?.focus();
            titre?.scrollIntoView({ block: 'center' });
        };
    }

    /** Supprime définitivement un élément retiré (délai d'annulation écoulé ou suppression). */
    oublier(element) {
        if (element.hidden) {
            element.remove();
        }
    }

    /** Signale visuellement (et aux technologies d'assistance) qu'une décision est en cours d'envoi. */
    marquerEnvoi(element, actif) {
        element.classList.toggle('est-sortante', actif);
        if (actif) {
            element.setAttribute('aria-busy', 'true');
        } else {
            element.removeAttribute('aria-busy');
        }
    }

    /**
     * Les liens « Voir le lieu à 360° » ouvrent l'aperçu intégré (le lien reste utilisable
     * normalement avec Ctrl, Maj ou le clic du milieu : nouvel onglet).
     *
     * @param {(lien: HTMLAnchorElement) => object} [options] options supplémentaires d'ouvrirApercu
     */
    activerApercus(options = () => ({})) {
        if (!this.liste || !apercuDisponible()) {
            return;
        }
        this.liste.addEventListener('click', (evenement) => {
            const lien = evenement.target.closest('a[data-apercu]');
            if (!lien || evenement.button !== 0 || evenement.ctrlKey || evenement.metaKey || evenement.shiftKey || evenement.altKey) {
                return;
            }
            evenement.preventDefault();
            ouvrirApercu({
                idSalle: Number(lien.dataset.apercu),
                nom: lien.dataset.apercuNom || '',
                declencheur: lien,
                ...options(lien),
            });
        });
    }

    /**
     * Remplace les formulaires de refus dépliables par le dialogue #dialogue-refus.
     *
     * @param {object} options
     * @param {(element: HTMLElement) => string} options.extrait texte rappelé en tête du dialogue
     * @param {(element: HTMLElement, valeurs: {motif: string, message: string}) => Promise<() => void>} options.refuser
     *        envoie le refus ; renvoie la suite à exécuter une fois le dialogue fermé
     */
    activerDialogueRefus({ extrait, refuser }) {
        const dialogue = document.getElementById('dialogue-refus');
        const formulaire = dialogue ? qs('[data-formulaire-refus]', dialogue) : null;
        if (!this.liste || !(dialogue instanceof HTMLDialogElement) || !formulaire) {
            return false;
        }
        let cible = null;

        this.liste.addEventListener('click', (evenement) => {
            const resume = evenement.target.closest('details[data-refus] > summary');
            if (!resume) {
                return;
            }
            evenement.preventDefault();
            cible = resume.closest('li');
            formulaire.reset();
            effacerErreurs(formulaire);
            const zone = qs('[data-refus-extrait]', dialogue);
            if (zone) {
                zone.textContent = extrait(cible);
            }
            dialogue.returnValue = '';
            ouvrirDialogue(dialogue, resume);
        });

        formulaire.addEventListener('submit', async (evenement) => {
            evenement.preventDefault();
            if (!cible) {
                fermerDialogue(dialogue);

                return;
            }
            const motif = formulaire.elements.namedItem('motif').value.trim();
            const message = formulaire.elements.namedItem('message').value.trim();
            if (motif === '') {
                afficherErreurs(formulaire, { motif: 'Choisissez un motif de refus : il sera communiqué à l’auteur.' });

                return;
            }
            effacerErreurs(formulaire);
            const element = cible;
            await pendantEnvoi(formulaire, async () => {
                this.marquerEnvoi(element, true);
                try {
                    const suite = await refuser(element, { motif, message });
                    // La suite (retrait, focus sur l'élément suivant) attend la fermeture effective du
                    // dialogue : le navigateur rend d'abord le focus au bouton « Refuser… ».
                    dialogue.addEventListener('close', () => {
                        cible = null;
                        suite();
                    }, { once: true });
                    fermerDialogue(dialogue, 'refuse');
                } catch (erreur) {
                    this.marquerEnvoi(element, false);
                    signalerErreur(formulaire, erreur);
                }
            });
        });

        dialogue.addEventListener('close', () => {
            if (dialogue.returnValue !== 'refuse') {
                cible = null;
            }
        });

        return true;
    }
}

/** Texte court rappelé dans le dialogue de refus (premiers mots du message). */
export function extraitTexte(texte, longueur = 180) {
    const propre = String(texte || '').replace(/\s+/g, ' ').trim();

    return propre.length > longueur ? `« ${propre.slice(0, longueur - 1).trimEnd()}… »` : `« ${propre} »`;
}

export { signalerErreur };
