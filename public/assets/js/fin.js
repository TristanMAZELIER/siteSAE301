/**
 * Fin de visite (D08) :
 * - réponse à « Cette visite t’a-t-elle aidé·e ? » sans rechargement (RG10) ;
 * - partage du lien de la visite (menu de partage du téléphone, sinon copie du lien).
 * Sans JavaScript, le formulaire est envoyé normalement à fin.php et le lien reste affiché, à copier.
 */
import { qs, afficherRetour, changerIcone } from './ui.js';
import { envoyer } from './api.js';

const lienPartage = qs('[data-lien-partage]');
const boutonPartage = qs('[data-bouton-partage]');
const retourPartage = qs('[data-retour-partage]');

if (lienPartage && boutonPartage && retourPartage) {
    const peutPartager = typeof navigator.share === 'function';
    // L'API presse-papiers n'existe que sur une page sécurisée (HTTPS ou localhost).
    const peutCopier = Boolean(navigator.clipboard && window.isSecureContext);

    const selectionner = () => {
        lienPartage.focus();
        lienPartage.select();
    };

    const copier = async () => {
        try {
            await navigator.clipboard.writeText(lienPartage.value);
            afficherRetour(retourPartage, 'Lien copié : tu peux le coller dans un message.', 'succes');
        } catch {
            selectionner();
            afficherRetour(retourPartage, 'Copie automatique impossible : le lien est sélectionné, copie-le avec Ctrl + C (ou un appui long).', 'info');
        }
    };

    if (peutPartager || peutCopier) {
        if (!peutPartager) {
            qs('[data-libelle-partage]', boutonPartage).textContent = 'Copier le lien';
            changerIcone(boutonPartage, 'copier');
        }
        boutonPartage.hidden = false;
        boutonPartage.addEventListener('click', async () => {
            afficherRetour(retourPartage, '');
            if (!peutPartager) {
                await copier();

                return;
            }
            try {
                await navigator.share({
                    title: 'Visite virtuelle de l’IUT du Puy-en-Velay',
                    text: 'Découvre l’IUT du Puy-en-Velay en visite virtuelle à 360°.',
                    url: lienPartage.value,
                });
            } catch (erreur) {
                // Partage fermé par la personne : rien à signaler. Autre échec : copie du lien.
                if (!erreur || erreur.name !== 'AbortError') {
                    if (peutCopier) {
                        await copier();
                    } else {
                        selectionner();
                    }
                }
            }
        });
    }
    // Le focus dans le champ (clic ou clavier) sélectionne tout le lien, prêt à copier.
    lienPartage.addEventListener('focus', () => lienPartage.select());
}

const formulaire = qs('[data-formulaire-avis]');
const retour = qs('[data-retour-avis]');

if (formulaire && retour) {
    formulaire.addEventListener('submit', async (evenement) => {
        const bouton = evenement.submitter;
        if (!bouton || bouton.name !== 'aide') {
            return; // envoi classique si le navigateur ne connaît pas le bouton utilisé
        }
        evenement.preventDefault();
        const boutons = formulaire.querySelectorAll('button');
        boutons.forEach((b) => {
            b.disabled = true;
        });
        try {
            const reponse = await envoyer('visite.php', { action: 'avis', aide: bouton.value });
            afficherRetour(retour, reponse.message || 'Merci pour ton avis !', 'succes');
            formulaire.hidden = true;
            const aide = formulaire.nextElementSibling;
            if (aide && aide.classList.contains('aide')) {
                aide.hidden = true;
            }
            // Le bouton utilisé disparaît : le focus va sur le message de remerciement.
            retour.tabIndex = -1;
            retour.focus();
        } catch (erreur) {
            if (erreur.statut === 409) {
                afficherRetour(retour, erreur.message, 'succes');
                formulaire.hidden = true;
                retour.tabIndex = -1;
                retour.focus();
            } else {
                afficherRetour(retour, erreur.message, 'erreur');
                boutons.forEach((b) => {
                    b.disabled = false;
                });
            }
        }
    });
}
