/**
 * A02 — Fiche d'un lieu, édition sans rechargement de page.
 *
 * Sans JavaScript, chaque formulaire est envoyé au serveur et les angles se saisissent en degrés.
 * Avec JavaScript :
 * - la photo 360° du lieu s'affiche avec ses flèches et ses points d'information ; un clic sur un
 *   repère ouvre sa fiche ; « Viser sur la photo » remplit les angles d'un clic (ou au clavier) ;
 * - les angles saisis à la main déplacent un repère provisoire, pour vérifier avant d'enregistrer ;
 * - flèches et points s'ajoutent, se modifient et se suppriment par l'API (degrés → radians) ;
 * - les informations du lieu et sa position sur le plan s'enregistrent sans recharger la page.
 *
 * Les dépôts de fichiers (photo 360°, vidéo) restent des envois classiques : conversion côté serveur.
 */
import { qs, qsa, toast, annoncer, afficherErreurs, effacerErreurs, afficherRetour, pendantEnvoi, cloner, remplir, defilement } from '../ui.js';
import { lire, envoyer, modifier, supprimer } from '../api.js';
import { Viewer360 } from '../viewer360.js';
import { donneesPage, versRadians, versDegres, signalerErreur } from './admin.js';
import { optionsPanorama, marqueursLieu, nomNiveau } from './apercu360.js';

const donnees = donneesPage();
let detail = donnees.lieu || null;
const idSalle = detail ? Number(detail.salle.id) : null;
const CLE_MESSAGE = 'admin-lieu-message';

let visionneuse = null;
/** Formulaire dont le repère provisoire est affiché sur la photo. */
let formulaireBrouillon = null;

const formatPourcentage = new Intl.NumberFormat('fr-FR', { minimumFractionDigits: 1, maximumFractionDigits: 1 });
const limiter = (valeur, min, max) => Math.min(max, Math.max(min, valeur));
const angles = (yaw, pitch) => `${versDegres(yaw)}° / ${versDegres(pitch)}°`;

/** Même coupe que la fonction PHP extrait() : espaces normalisés, points de suspension. */
function extrait(texte, longueur = 140) {
    const propre = String(texte || '').replace(/\s+/g, ' ').trim();

    return propre.length > longueur ? `${propre.slice(0, longueur - 1).trimEnd()}…` : propre;
}

/* -------------------------------------------------------------------------
   Visionneuse 360° de l'éditeur
   ------------------------------------------------------------------------- */

function marqueursEditeur(lieu) {
    return marqueursLieu(lieu).map((marqueur) => ({
        ...marqueur,
        libelle: marqueur.type === 'lien'
            ? `Flèche vers ${marqueur.donnees.nom_arrivee} : ouvrir sa fiche`
            : `Point d’information « ${marqueur.donnees.titre} » : ouvrir sa fiche`,
    }));
}

/** Un clic sur un repère de la photo ouvre sa fiche dans la liste. */
function ouvrirRepere(marqueur) {
    const element = document.getElementById(`${marqueur.type === 'lien' ? 'lien' : 'point'}-${marqueur.donnees.id}`);
    if (!element) {
        return;
    }
    const details = qs('.repere__edition', element);
    if (details) {
        details.open = true;
    }
    marquerActif(element);
    element.scrollIntoView({ behavior: defilement(), block: 'center' });
    qs('.repere__edition > summary', element)?.focus({ preventScroll: true });
}

function marquerActif(element) {
    qsa('.repere.est-actif').forEach((autre) => {
        if (autre !== element) {
            autre.classList.remove('est-actif');
        }
    });
    element?.classList.add('est-actif');
}

function initialiserVisionneuse() {
    const editeur = qs('[data-editeur]');
    const cadre = qs('[data-editeur-cadre]');
    if (!editeur || !cadre) {
        return;
    }
    editeur.hidden = false;
    visionneuse = new Viewer360(cadre, {
        libelle: detail.salle.nom,
        idAide: 'aide-editeur-360',
        surMarqueur: (marqueur) => ouvrirRepere(marqueur),
    });
    if (!visionneuse.estWebGL) {
        // Sans WebGL : photo défilante (ou message « à venir ») ; les angles se saisissent à la main.
        visionneuse.charger(optionsPanorama(detail));

        return;
    }
    visionneuse.lierCommandes(qs('[data-commandes]', cadre), { surErreur: (message) => toast(message, { type: 'erreur' }) });
    visionneuse.charger({ ...optionsPanorama(detail), marqueurs: marqueursEditeur(detail) });
    qsa('[data-viser]').forEach((bouton) => {
        bouton.hidden = false;
    });
}

/** Valeurs d'angle (degrés) d'un formulaire, ou null si l'un des champs est vide ou non numérique. */
function lireAngles(formulaire) {
    const yaw = formulaire.elements.namedItem('yaw');
    const pitch = formulaire.elements.namedItem('pitch');
    if (!yaw || !pitch || yaw.value.trim() === '' || pitch.value.trim() === '') {
        return null;
    }
    const valeurs = { yaw: Number(yaw.value), pitch: Number(pitch.value) };

    return Number.isFinite(valeurs.yaw) && Number.isFinite(valeurs.pitch) ? valeurs : null;
}

/** Repère provisoire à la position saisie dans un formulaire (null : effacé). */
function afficherBrouillon(formulaire, { orienter = false } = {}) {
    if (!visionneuse || !visionneuse.estWebGL) {
        return;
    }
    const valeurs = formulaire ? lireAngles(formulaire) : null;
    if (!valeurs) {
        if (!formulaire || formulaire === formulaireBrouillon) {
            visionneuse.definirBrouillon(null);
            formulaireBrouillon = null;
        }

        return;
    }
    const position = { yaw: versRadians(limiter(valeurs.yaw, -180, 180)), pitch: versRadians(limiter(valeurs.pitch, -90, 90)) };
    const bouton = qs('[data-viser]', formulaire);
    visionneuse.definirBrouillon(position, bouton ? bouton.dataset.viserLibelle : 'Position saisie');
    formulaireBrouillon = formulaire;
    if (orienter) {
        visionneuse.regarder(position.yaw, limiter(position.pitch, -0.6, 0.6), { duree: 400 });
    }
}

function effacerBrouillon(formulaire) {
    if (visionneuse && formulaire === formulaireBrouillon) {
        visionneuse.definirBrouillon(null);
        formulaireBrouillon = null;
    }
}

/** « Viser sur la photo » : le prochain clic (ou Entrée sur la vue) remplit les angles du formulaire. */
function viser(bouton) {
    if (!visionneuse || !visionneuse.estWebGL) {
        return;
    }
    const champYaw = document.getElementById(bouton.dataset.viserYaw);
    const champPitch = document.getElementById(bouton.dataset.viserPitch);
    if (!champYaw || !champPitch) {
        return;
    }
    const libelle = bouton.dataset.viserLibelle || 'Position choisie';
    qs('[data-editeur]')?.scrollIntoView({ behavior: defilement(), block: 'center' });
    const actif = visionneuse.activerChoix({
        consigne: 'Cliquez sur la photo à l’endroit voulu, ou centrez la vue avec les flèches du clavier puis appuyez sur Entrée. Échap pour annuler.',
        surChoix: (position) => {
            champYaw.value = String(versDegres(position.yaw));
            champPitch.value = String(versDegres(position.pitch));
            visionneuse.definirBrouillon(position, libelle);
            formulaireBrouillon = bouton.form;
            bouton.focus();
            annoncer(`Position reportée dans le formulaire : ${champYaw.value}° horizontalement, ${champPitch.value}° verticalement. Enregistrez pour la conserver.`);
        },
        surAnnulation: () => {
            bouton.focus();
            annoncer('Visée annulée : les angles du formulaire sont inchangés.');
        },
    });
    // La vue part de la position déjà saisie (repère existant ou valeurs par défaut).
    const valeurs = bouton.form ? lireAngles(bouton.form) : null;
    if (actif && valeurs) {
        visionneuse.regarder(versRadians(valeurs.yaw), limiter(versRadians(valeurs.pitch), -0.6, 0.6), { duree: 400 });
    }
}

/* -------------------------------------------------------------------------
   Listes des flèches et des points d'information
   ------------------------------------------------------------------------- */

/** Clone un gabarit <template> en remplaçant le jeton __ID__ dans tous les attributs. */
function creerElement(idGabarit, id) {
    const element = cloner(idGabarit);
    for (const noeud of [element, ...element.querySelectorAll('*')]) {
        for (const attribut of Array.from(noeud.attributes)) {
            if (attribut.value.includes('__ID__')) {
                noeud.setAttribute(attribut.name, attribut.value.replaceAll('__ID__', String(id)));
            }
        }
    }

    return element;
}

/** Valeur d'un champ, mémorisée comme valeur initiale (le bouton « réinitialiser » du navigateur y revient). */
function definirValeur(champ, valeur) {
    if (!champ) {
        return;
    }
    if (champ instanceof HTMLSelectElement) {
        champ.value = String(valeur);
        Array.from(champ.options).forEach((option) => {
            option.defaultSelected = option.selected;
        });

        return;
    }
    champ.value = String(valeur);
    champ.defaultValue = String(valeur);
}

function remplirLien(element, lien, creation) {
    remplir(element, {
        nom_arrivee: lien.nom_arrivee,
        niveau_arrivee: lien.etage_arrivee === null ? '' : nomNiveau(lien.etage_arrivee),
        angles: angles(lien.yaw, lien.pitch),
        nom_arrivee_cache: lien.nom_arrivee,
    });
    const badge = qs('[data-changement-etage]', element);
    if (badge) {
        badge.hidden = lien.etage_arrivee === null || Number(lien.etage_arrivee) === Number(detail.salle.etage);
    }
    if (creation) {
        const formulaire = qs('form[data-formulaire-lien="modifier"]', element);
        definirValeur(formulaire.elements.namedItem('id_arrivee'), lien.id_arrivee);
        definirValeur(formulaire.elements.namedItem('yaw'), versDegres(lien.yaw));
        definirValeur(formulaire.elements.namedItem('pitch'), versDegres(lien.pitch));
    }
}

function remplirPoint(element, point, creation) {
    remplir(element, {
        titre: point.titre,
        extrait: extrait(point.contenu),
        angles: angles(point.yaw, point.pitch),
        titre_cache: point.titre,
    });
    if (creation) {
        const formulaire = qs('form[data-formulaire-point="modifier"]', element);
        definirValeur(formulaire.elements.namedItem('titre'), point.titre);
        definirValeur(formulaire.elements.namedItem('contenu'), point.contenu);
        definirValeur(formulaire.elements.namedItem('yaw'), versDegres(point.yaw));
        definirValeur(formulaire.elements.namedItem('pitch'), versDegres(point.pitch));
    }
}

/**
 * Aligne une liste de la page sur les données du serveur : éléments retirés, ajoutés (gabarit),
 * textes mis à jour. Les champs d'un élément existant ne sont pas touchés (saisie en cours préservée).
 */
function synchroniserListe(liste, elements, prefixe, gabarit, remplissage) {
    if (!liste) {
        return;
    }
    const attendus = new Set(elements.map((e) => `${prefixe}-${e.id}`));
    qsa(':scope > li', liste).forEach((li) => {
        if (!attendus.has(li.id)) {
            li.remove();
        }
    });
    elements.forEach((donneesElement, index) => {
        let element = document.getElementById(`${prefixe}-${donneesElement.id}`);
        const creation = !element;
        if (creation) {
            element = creerElement(gabarit, donneesElement.id);
        }
        remplissage(element, donneesElement, creation);
        if (liste.children[index] !== element) {
            liste.insertBefore(element, liste.children[index] || null);
        }
    });
}

function synchroniser(nouveau) {
    detail = nouveau;
    synchroniserListe(qs('[data-liste-liens]'), detail.liens, 'lien', 'tpl-lien', remplirLien);
    synchroniserListe(qs('[data-liste-points]'), detail.points, 'point', 'tpl-point', remplirPoint);
    const nombreLiens = qs('[data-nombre-liens]');
    if (nombreLiens) {
        nombreLiens.textContent = String(detail.liens.length);
    }
    const nombrePoints = qs('[data-nombre-points]');
    if (nombrePoints) {
        nombrePoints.textContent = String(detail.points.length);
    }
    const videLiens = qs('[data-vide-liens]');
    if (videLiens) {
        videLiens.hidden = detail.liens.length > 0;
    }
    const videPoints = qs('[data-vide-points]');
    if (videPoints) {
        videPoints.hidden = detail.points.length > 0;
    }
    if (visionneuse && visionneuse.estWebGL) {
        visionneuse.definirMarqueurs(marqueursEditeur(detail));
    }
}

/** Relit la fiche complète du lieu après une modification (noms des destinations, ordre…). */
async function actualiser() {
    synchroniser(await lire('admin/salle.php', { id: idSalle }));
}

/** Contrôle des angles avant envoi (degrés) ; renvoie les erreurs par nom de champ. */
function verifierAngles(formulaire) {
    const erreurs = {};
    const yaw = formulaire.elements.namedItem('yaw');
    const pitch = formulaire.elements.namedItem('pitch');
    const valeurYaw = Number(yaw.value);
    const valeurPitch = Number(pitch.value);
    if (yaw.value.trim() === '' || !Number.isFinite(valeurYaw) || valeurYaw < -180 || valeurYaw > 180) {
        erreurs.yaw = 'Indiquez un angle horizontal entre −180° et 180° (ou utilisez « Viser sur la photo »).';
    }
    if (pitch.value.trim() === '' || !Number.isFinite(valeurPitch) || valeurPitch < -90 || valeurPitch > 90) {
        erreurs.pitch = 'Indiquez un angle vertical entre −90° et 90°.';
    }

    return erreurs;
}

/** Après une suppression, le focus va au repère suivant ou, à défaut, au titre de la liste. */
function focusApresSuppression(element, section) {
    const suivant = element.nextElementSibling || element.previousElementSibling;
    const cible = suivant ? qs('.repere__edition > summary', suivant) : document.getElementById(section);
    element.remove();
    cible?.focus();
}

async function traiterLien(formulaire, mode) {
    const zone = qs('[data-retour]', formulaire);
    afficherRetour(zone, '');
    if (mode === 'supprimer') {
        const element = formulaire.closest('li');
        const retour = formulaire.elements.namedItem('retour');
        await supprimer('admin/lien.php', { id: Number(formulaire.elements.namedItem('lien').value), retour: retour && retour.checked ? 1 : null });
        focusApresSuppression(element, 'liens');
        await actualiser();
        toast(retour && retour.checked ? 'Flèche et flèche retour supprimées.' : 'Flèche supprimée.', { type: 'succes' });

        return;
    }
    const erreurs = verifierAngles(formulaire);
    const destination = formulaire.elements.namedItem('id_arrivee');
    if (!destination.value) {
        erreurs.id_arrivee = 'Choisissez le lieu de destination de la flèche.';
    }
    if (Object.keys(erreurs).length > 0) {
        afficherErreurs(formulaire, erreurs);

        return;
    }
    const corps = {
        id_arrivee: Number(destination.value),
        yaw: versRadians(formulaire.elements.namedItem('yaw').value),
        pitch: versRadians(formulaire.elements.namedItem('pitch').value),
    };
    const nomDestination = destination.selectedOptions[0] ? destination.selectedOptions[0].textContent.trim() : '';

    if (mode === 'ajouter') {
        const retour = formulaire.elements.namedItem('retour');
        const reponse = await envoyer('admin/lien.php', { ...corps, id_depart: idSalle, retour: retour && retour.checked ? 1 : 0 });
        effacerBrouillon(formulaire);
        formulaire.reset();
        await actualiser();
        const element = document.getElementById(`lien-${reponse.lien.id}`);
        if (element) {
            marquerActif(element);
            const titre = qs('.repere__titre', element);
            titre.tabIndex = -1;
            titre.focus();
        }
        toast(reponse.retour
            ? `Flèche vers « ${nomDestination} » ajoutée, ainsi que la flèche retour (à vérifier depuis sa fiche).`
            : `Flèche vers « ${nomDestination} » ajoutée.`, { type: 'succes' });

        return;
    }
    const id = Number(formulaire.elements.namedItem('lien').value);
    await modifier('admin/lien.php', corps, { parametres: { id } });
    effacerBrouillon(formulaire);
    await actualiser();
    afficherRetour(zone, 'Flèche enregistrée.', 'succes');
}

async function traiterPoint(formulaire, mode) {
    const zone = qs('[data-retour]', formulaire);
    afficherRetour(zone, '');
    if (mode === 'supprimer') {
        const element = formulaire.closest('li');
        const reponse = await supprimer('admin/point_info.php', { id: Number(formulaire.elements.namedItem('point').value) });
        focusApresSuppression(element, 'points');
        await actualiser();
        toast(reponse.message, { type: 'succes' });

        return;
    }
    const erreurs = verifierAngles(formulaire);
    if (Object.keys(erreurs).length > 0) {
        afficherErreurs(formulaire, erreurs);

        return;
    }
    const corps = {
        titre: formulaire.elements.namedItem('titre').value,
        contenu: formulaire.elements.namedItem('contenu').value,
        yaw: versRadians(formulaire.elements.namedItem('yaw').value),
        pitch: versRadians(formulaire.elements.namedItem('pitch').value),
    };
    if (mode === 'ajouter') {
        const reponse = await envoyer('admin/point_info.php', { ...corps, id_salle: idSalle });
        effacerBrouillon(formulaire);
        formulaire.reset();
        await actualiser();
        const element = document.getElementById(`point-${reponse.point.id}`);
        if (element) {
            marquerActif(element);
            const titre = qs('.repere__titre', element);
            titre.tabIndex = -1;
            titre.focus();
        }
        toast(`Point d’information « ${reponse.point.titre} » ajouté.`, { type: 'succes' });

        return;
    }
    const id = Number(formulaire.elements.namedItem('point').value);
    await modifier('admin/point_info.php', corps, { parametres: { id } });
    effacerBrouillon(formulaire);
    await actualiser();
    afficherRetour(zone, 'Point d’information enregistré.', 'succes');
}

function initialiserReperes() {
    const section = document.getElementById('reperes');
    if (!section) {
        return;
    }
    section.addEventListener('click', (evenement) => {
        const bouton = evenement.target.closest('[data-viser]');
        if (bouton) {
            viser(bouton);
        }
    });

    section.addEventListener('submit', (evenement) => {
        const formulaire = evenement.target;
        const lien = formulaire.dataset.formulaireLien;
        const point = formulaire.dataset.formulairePoint;
        if (!lien && !point) {
            return;
        }
        evenement.preventDefault();
        effacerErreurs(formulaire);
        pendantEnvoi(formulaire, async () => {
            try {
                if (lien) {
                    await traiterLien(formulaire, lien);
                } else {
                    await traiterPoint(formulaire, point);
                }
            } catch (erreur) {
                // L'API nomme « position » une erreur sur les deux angles : rattachée au champ horizontal.
                signalerErreur(formulaire, erreur, { position: 'yaw' });
            }
        });
    });

    // Angles saisis au clavier : repère provisoire en direct, vue orientée quand la saisie est validée.
    section.addEventListener('input', (evenement) => {
        if (evenement.target.matches('[data-angle]')) {
            afficherBrouillon(evenement.target.form);
        }
    });
    section.addEventListener('change', (evenement) => {
        if (evenement.target.matches('[data-angle]')) {
            afficherBrouillon(evenement.target.form, { orienter: true });
        }
    });

    // Fiche d'un repère ouverte : la vue se tourne vers lui ; fermée : son repère provisoire disparaît.
    section.addEventListener('toggle', (evenement) => {
        const details = evenement.target;
        if (!(details instanceof HTMLDetailsElement) || !details.classList.contains('repere__edition')) {
            return;
        }
        const element = details.closest('li');
        const formulaire = qs('form', details);
        if (details.open) {
            marquerActif(element);
            const valeurs = lireAngles(formulaire);
            if (visionneuse && visionneuse.estWebGL && valeurs) {
                visionneuse.regarder(versRadians(valeurs.yaw), limiter(versRadians(valeurs.pitch), -0.6, 0.6), { duree: 400 });
            }
        } else {
            element.classList.remove('est-actif');
            effacerBrouillon(formulaire);
        }
    }, true);
}

/* -------------------------------------------------------------------------
   Informations du lieu
   ------------------------------------------------------------------------- */

const LIBELLES_PHOTO = { disponible: 'En ligne', a_venir: 'Fichier à déposer', manquante: 'Aucune photo' };

function mettreAJourEntete(salle, formulaire) {
    const ancien = qs('[data-titre-lieu]')?.textContent || '';
    qsa('[data-titre-lieu], [data-nom-lieu]').forEach((element) => {
        element.textContent = salle.nom;
    });
    if (ancien) {
        document.title = document.title.replace(`« ${ancien} »`, `« ${salle.nom} »`);
    }
    const fil = qs('.fil-ariane [aria-current="page"]');
    if (fil) {
        fil.textContent = salle.nom;
    }
    const type = formulaire.elements.namedItem('type');
    const resume = qs('[data-resume-lieu]');
    if (resume) {
        resume.textContent = `${salle.departement_libelle} · ${nomNiveau(salle.etage)} · ${type.selectedOptions[0] ? type.selectedOptions[0].textContent.trim() : ''}`;
    }
    qsa('[data-pastille-lieu], .position__point').forEach((element) => {
        const classes = Array.from(element.classList).filter((classe) => !classe.startsWith('dep-'));
        element.setAttribute('class', [...classes, `dep-${salle.departement}`].join(' '));
    });
    const suppression = qs('#suppression form[data-confirmer]');
    if (suppression) {
        suppression.dataset.confirmer = `Supprimer définitivement « ${salle.nom} » ? Cette action ne peut pas être annulée.`;
    }
    legendePosition();
}

function initialiserInformations() {
    const formulaire = qs('[data-formulaire-infos]');
    if (!formulaire) {
        return;
    }
    formulaire.addEventListener('submit', (evenement) => {
        evenement.preventDefault();
        effacerErreurs(formulaire);
        qs('[data-resume-erreurs]', formulaire)?.remove();
        const zone = qs('[data-retour]', formulaire);
        afficherRetour(zone, '');
        const champ = (nom) => formulaire.elements.namedItem(nom);
        const corps = {
            nom: champ('nom').value,
            type: champ('type').value,
            departement: champ('departement').value,
            etage: Number(champ('etage').value),
            accessible_pmr: Boolean(qs('#lieu-accessible-pmr', formulaire)?.checked),
            description: champ('description').value,
            panorama: champ('panorama').value.trim(),
        };
        // Description de la vidéo : seulement si le lieu a une vidéo (sinon la valeur en base est gardée).
        if (champ('video_description')) {
            corps.video_description = champ('video_description').value;
        }
        const avant = { etage: Number(detail.salle.etage), panorama: detail.salle.panorama || '' };

        pendantEnvoi(formulaire, async () => {
            try {
                const reponse = await modifier('admin/salle.php', corps, { parametres: { id: idSalle } });
                const salle = reponse.salle;
                // Le niveau et la photo conditionnent le plan, les flèches et les médias : page rechargée.
                if (Number(salle.etage) !== avant.etage || (salle.panorama || '') !== avant.panorama) {
                    window.sessionStorage.setItem(CLE_MESSAGE, `Informations de « ${salle.nom} » enregistrées.`);
                    window.location.reload();

                    return;
                }
                detail.salle = salle;
                mettreAJourEntete(salle, formulaire);
                if (visionneuse) {
                    visionneuse.definirLibelle(salle.nom);
                }
                afficherRetour(zone, 'Informations enregistrées : elles sont en ligne dans la visite.', 'succes');
            } catch (erreur) {
                signalerErreur(formulaire, erreur);
            }
        });
    });
}

/* -------------------------------------------------------------------------
   Position sur le plan du niveau
   ------------------------------------------------------------------------- */

function legendePosition() {
    const legende = qs('[data-legende-position]');
    if (!legende) {
        return;
    }
    const salle = detail.salle;
    const niveau = (donnees.niveaux || []).find((n) => Number(n.etage) === Number(salle.etage));
    const plan = `Plan du ${(niveau ? niveau.nom : nomNiveau(salle.etage)).toLowerCase()}`;
    legende.textContent = salle.plan_x !== null && salle.plan_y !== null
        ? `${plan} : « ${salle.nom} » est placé à ${formatPourcentage.format(salle.plan_x)} % depuis la gauche et ${formatPourcentage.format(salle.plan_y)} % depuis le haut.`
        : `${plan} : « ${salle.nom} » n’est pas encore placé.`;
}

function initialiserPosition() {
    const formulaire = qs('[data-formulaire-position]');
    if (!formulaire) {
        return;
    }
    const retirer = qs('[data-formulaire-position-retirer]');
    const svg = qs('[data-plan]');
    const repere = svg ? qs('[data-repere-plan]', svg) : null;
    const largeur = svg ? Number(svg.dataset.largeur) : 0;
    const hauteur = svg ? Number(svg.dataset.hauteur) : 0;
    const champX = formulaire.elements.namedItem('plan_x');
    const champY = formulaire.elements.namedItem('plan_y');
    const zone = qs('[data-retour]', formulaire);

    const placer = (x, y) => {
        if (!repere) {
            return;
        }
        const visible = Number.isFinite(x) && Number.isFinite(y);
        repere.setAttribute('visibility', visible ? 'visible' : 'hidden');
        if (visible) {
            qsa('circle', repere).forEach((cercle) => {
                cercle.setAttribute('cx', (limiter(x, 0, 100) / 100 * largeur).toFixed(1));
                cercle.setAttribute('cy', (limiter(y, 0, 100) / 100 * hauteur).toFixed(1));
            });
        }
    };

    if (svg && largeur > 0 && hauteur > 0) {
        svg.classList.add('est-cliquable');
        const aide = qs('[data-aide-plan]');
        if (aide) {
            aide.hidden = false;
        }
        svg.addEventListener('click', (evenement) => {
            const matrice = svg.getScreenCTM();
            if (!matrice) {
                return;
            }
            const point = new DOMPoint(evenement.clientX, evenement.clientY).matrixTransform(matrice.inverse());
            const x = Math.round(limiter(point.x / largeur * 100, 0, 100) * 100) / 100;
            const y = Math.round(limiter(point.y / hauteur * 100, 0, 100) * 100) / 100;
            champX.value = x.toFixed(2);
            champY.value = y.toFixed(2);
            placer(x, y);
            afficherRetour(zone, '');
            annoncer(`Position choisie : ${formatPourcentage.format(x)} % depuis la gauche, ${formatPourcentage.format(y)} % depuis le haut. Enregistrez pour la conserver.`);
        });
    }

    formulaire.addEventListener('input', () => {
        placer(Number.parseFloat(champX.value), Number.parseFloat(champY.value));
    });

    formulaire.addEventListener('submit', (evenement) => {
        evenement.preventDefault();
        effacerErreurs(formulaire);
        afficherRetour(zone, '');
        const x = Number.parseFloat(champX.value);
        const y = Number.parseFloat(champY.value);
        const erreurs = {};
        if (!Number.isFinite(x) || x < 0 || x > 100) {
            erreurs.plan_x = 'Indiquez une valeur entre 0 et 100 %, ou cliquez sur le plan.';
        }
        if (!Number.isFinite(y) || y < 0 || y > 100) {
            erreurs.plan_y = 'Indiquez une valeur entre 0 et 100 %, ou cliquez sur le plan.';
        }
        if (Object.keys(erreurs).length > 0) {
            afficherErreurs(formulaire, erreurs);

            return;
        }
        pendantEnvoi(formulaire, async () => {
            try {
                const reponse = await envoyer('admin/plan.php', { id_salle: idSalle, plan_x: x, plan_y: y });
                detail.salle.plan_x = reponse.plan_x;
                detail.salle.plan_y = reponse.plan_y;
                champX.defaultValue = String(reponse.plan_x);
                champY.defaultValue = String(reponse.plan_y);
                placer(reponse.plan_x, reponse.plan_y);
                legendePosition();
                if (retirer) {
                    retirer.hidden = false;
                }
                afficherRetour(zone, reponse.message, 'succes');
            } catch (erreur) {
                signalerErreur(formulaire, erreur, { position: 'plan_x' });
            }
        });
    });

    retirer?.addEventListener('submit', (evenement) => {
        evenement.preventDefault();
        pendantEnvoi(retirer, async () => {
            try {
                const reponse = await envoyer('admin/plan.php', { id_salle: idSalle, retirer: 1 });
                detail.salle.plan_x = null;
                detail.salle.plan_y = null;
                definirValeur(champX, '');
                definirValeur(champY, '');
                placer(Number.NaN, Number.NaN);
                legendePosition();
                retirer.hidden = true;
                afficherRetour(zone, reponse.message, 'succes');
                champX.focus();
            } catch (erreur) {
                signalerErreur(null, erreur);
            }
        });
    });
}

/* -------------------------------------------------------------------------
   Initialisation (fiche d'un lieu existant ; la création reste un envoi classique)
   ------------------------------------------------------------------------- */

if (detail) {
    const message = window.sessionStorage.getItem(CLE_MESSAGE);
    if (message) {
        window.sessionStorage.removeItem(CLE_MESSAGE);
        toast(message, { type: 'succes' });
    }
    initialiserVisionneuse();
    initialiserReperes();
    initialiserInformations();
    initialiserPosition();
}
