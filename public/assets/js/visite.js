/**
 * Page de visite (D04 à D07) : prend le relais de la page rendue par le serveur.
 *
 * - vue à 360° WebGL (viewer360.js) avec flèches de déplacement et points d'information ;
 * - navigation entre les lieux SANS rechargement : appel à /api/salle.php, mise à jour du DOM
 *   à partir des <template>, historique du navigateur (boutons Précédent / Suivant) conservé ;
 * - parcours guidé : étape précédente / suivante, « passer l'étape suivante », progression ;
 * - statistiques internes (RG08) : temps d'affichage de chaque lieu, envoyé au site lui-même ;
 * - plan interactif (minimap.js), tiroir des points d'intérêt, contributions envoyées par l'API
 *   (gardées sur l'appareil et envoyées au retour du réseau si la connexion est coupée).
 *
 * Sans JavaScript, chaque lien et chaque formulaire de la page fonctionne normalement.
 */
import {
    qs,
    qsa,
    cloner,
    remplir,
    champ,
    texteMultiligne,
    remplirDate,
    annoncer,
    toast,
    ouvrirDialogue,
    afficherErreurs,
    effacerErreurs,
    afficherRetour,
    pendantEnvoi,
    icone,
    changerIcone,
    urlSite,
    defilement,
    pluriel,
} from './ui.js';
import { lire, envoyer, balise, formulaireVersObjet } from './api.js';
import { mettreEnAttente, envoyerEnAttente } from './envoi-differe.js';
import { Viewer360 } from './viewer360.js';
import { Minimap } from './minimap.js';

const MESSAGE_HORS_LIGNE = 'Pas de connexion pour l’instant : ta contribution est gardée sur cet appareil et partira toute seule dès le retour du réseau.';

const elementDonnees = document.getElementById('donnees-visite');
if (elementDonnees) {
    demarrer(JSON.parse(elementDonnees.textContent));
}

function demarrer(donnees) {
    const etat = {
        lieu: donnees.lieu,
        visite: donnees.visite,
        parcours: donnees.parcours && donnees.parcours.guidee ? donnees.parcours : null,
        vues: new Set((donnees.vues || []).map(Number)),
        restantes: Number(donnees.restantes) || 0,
        navigation: null,
    };
    const niveaux = donnees.niveaux || [];
    const nomNiveau = (etage) => {
        const niveau = niveaux.find((n) => Number(n.etage) === Number(etage));

        return niveau ? niveau.nom : `Niveau ${etage}`;
    };
    const idsEtapes = () => (etat.parcours ? etat.parcours.etapes.map((e) => Number(e.id_salle)) : []);
    const numeroEtape = (id) => {
        const index = idsEtapes().indexOf(Number(id));

        return index === -1 ? null : index + 1;
    };

    const elements = {
        grille: qs('.visite__grille'),
        titre: qs('[data-lieu-nom]'),
        departement: qs('[data-lieu-departement]'),
        niveau: qs('[data-lieu-niveau]'),
        nonPmr: qs('[data-lieu-non-pmr]'),
        cadre: qs('[data-visionneuse-cadre]'),
        aide: qs('[data-aide-visionneuse]'),
        commandes: qs('[data-commandes]'),
        navigationParcours: qs('[data-navigation-parcours]'),
        liens: qs('[data-liens]'),
        texteGuide: qs('[data-texte-guide]'),
        texteGuideContenu: qs('[data-texte-guide-contenu]'),
        description: qs('[data-lieu-description]'),
        video: qs('[data-video]'),
        points: qs('[data-points]'),
        contributions: qs('[data-contributions]'),
        contributionsVide: qs('[data-contributions-vide]'),
        nbContributions: qs('[data-nb-contributions]'),
        lienContributions: qs('[data-lien-contributions]'),
        progressionTexte: qs('[data-progression-texte]'),
        progressionBarre: qs('[data-progression-barre]'),
        tiroir: qs('[data-tiroir-point]'),
        formContribution: qs('[data-formulaire-contribution]'),
        formDemande: qs('[data-formulaire-demande]'),
        departApercu: qs('.visite__actions-globales input[name="depart"]'),
    };

    /* ------------------------------------------------------------------
       Chronomètre d'affichage du lieu (RG08) : seul le temps où la page est visible compte
       ------------------------------------------------------------------ */
    const chrono = {
        cumul: 0,
        depuis: document.visibilityState === 'visible' ? performance.now() : null,
        lire() {
            return this.cumul + (this.depuis !== null ? performance.now() - this.depuis : 0);
        },
        suspendre() {
            if (this.depuis !== null) {
                this.cumul += performance.now() - this.depuis;
                this.depuis = null;
            }
        },
        reprendre() {
            if (this.depuis === null) {
                this.depuis = performance.now();
            }
        },
        remettreAZero() {
            this.cumul = 0;
            this.depuis = document.visibilityState === 'visible' ? performance.now() : null;
        },
    };

    /** Envoi du temps passé sur le lieu courant quand on quitte la page (ou qu'elle passe en arrière-plan). */
    const envoyerDureeCourante = () => {
        if (!etat.visite) {
            return;
        }
        const duree = Math.round(chrono.lire() / 1000);
        if (duree < 1) {
            return;
        }
        chrono.remettreAZero();
        balise('visite.php', { action: 'etape', id_salle: etat.lieu.salle.id, duree });
    };

    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'hidden') {
            chrono.suspendre();
            envoyerDureeCourante();
        } else {
            chrono.reprendre();
        }
    });
    window.addEventListener('pagehide', envoyerDureeCourante);
    window.addEventListener('pageshow', (evenement) => {
        if (evenement.persisted) {
            chrono.remettreAZero();
        }
    });

    /** Navigation sans rechargement : temps passé sur le lieu quitté + arrivée sur le nouveau, en un envoi. */
    const enregistrerPassage = (idPrecedent, idNouveau) => {
        if (!etat.visite) {
            return;
        }
        const duree = Math.round(chrono.lire() / 1000);
        chrono.remettreAZero();
        envoyer('visite.php', {
            action: 'etape',
            id_salle: idNouveau,
            duree: 0,
            id_precedente: idPrecedent,
            duree_precedente: duree,
        }).catch(() => {
            // statistique non critique : la visite continue même si l'envoi échoue
        });
    };

    /* ------------------------------------------------------------------
       Navigation du parcours guidé (même logique que ParcoursService::navigation côté serveur)
       ------------------------------------------------------------------ */
    const calculerNavigation = (idSalle) => {
        const etapes = etat.parcours ? etat.parcours.etapes : [];
        const trouve = etapes.findIndex((e) => Number(e.id_salle) === Number(idSalle));
        const index = trouve === -1 ? null : trouve;
        const vues = new Set(etat.vues);
        if (index !== null) {
            vues.add(Number(idSalle));
        }
        const resultat = {
            index,
            total: etapes.length,
            vues: vues.size,
            precedente: null,
            suivante: null,
            passer: null,
            reprendre: null,
            derniere: false,
        };
        if (etapes.length === 0) {
            return resultat;
        }
        if (index !== null) {
            resultat.precedente = etapes[index - 1] || null;
            resultat.suivante = etapes[index + 1] || null;
            resultat.passer = etapes[index + 2] || null;
            resultat.derniere = index === etapes.length - 1;

            return resultat;
        }
        resultat.reprendre = etapes.find((e) => !vues.has(Number(e.id_salle))) || null;
        resultat.derniere = resultat.reprendre === null;

        return resultat;
    };

    const reglerLienEtape = (lien, etape) => {
        if (!lien) {
            return;
        }
        lien.hidden = etape === null;
        if (etape === null) {
            delete lien.dataset.aller;

            return;
        }
        lien.href = urlSite(`visite.php?salle=${etape.id_salle}`);
        lien.dataset.aller = String(etape.id_salle);
        qsa('[data-nav-nom]', lien).forEach((nom) => {
            nom.textContent = etape.nom;
        });
    };

    const afficherNavigation = () => {
        const navigation = calculerNavigation(etat.lieu.salle.id);
        if (elements.navigationParcours) {
            const bloc = elements.navigationParcours;
            reglerLienEtape(qs('[data-nav="precedente"]', bloc), navigation.precedente);
            const suivante = qs('[data-nav="suivante"]', bloc);
            reglerLienEtape(suivante, navigation.suivante || navigation.reprendre);
            const libelle = suivante ? qs('[data-nav-libelle]', suivante) : null;
            if (libelle) {
                libelle.textContent = navigation.index === null ? 'Reprendre le parcours' : 'Étape suivante';
            }
            const fin = qs('[data-nav="fin"]', bloc);
            if (fin) {
                fin.hidden = !navigation.derniere;
            }
            reglerLienEtape(qs('[data-nav="passer"]', bloc), navigation.passer);
        }
        if (elements.progressionTexte) {
            const vues = elements.progressionTexte.querySelector('.progression__vues');
            elements.progressionTexte.replaceChildren(
                document.createTextNode(navigation.index !== null ? `Étape ${navigation.index + 1} sur ${navigation.total} ` : 'Hors parcours '),
            );
            if (vues) {
                vues.textContent = `· ${pluriel(navigation.vues, 'vue')}`;
                elements.progressionTexte.append(vues);
            }
        }
        if (elements.progressionBarre) {
            elements.progressionBarre.max = Math.max(1, navigation.total);
            elements.progressionBarre.value = navigation.vues;
            elements.progressionBarre.textContent = `${navigation.vues} sur ${navigation.total}`;
        }

        return navigation;
    };

    /* ------------------------------------------------------------------
       Visionneuse et marqueurs
       ------------------------------------------------------------------ */
    let navigationCourante = calculerNavigation(etat.lieu.salle.id);

    const construireMarqueurs = (lieu, navigation) => {
        const prochaine = navigation.suivante || navigation.reprendre;
        const idProchaine = prochaine ? Number(prochaine.id_salle) : null;
        const liens = lieu.liens.map((l) => {
            const numero = numeroEtape(l.cible);
            const classes = [];
            if (l.changement_etage > 0) {
                classes.push('marqueur--etage-haut');
            } else if (l.changement_etage < 0) {
                classes.push('marqueur--etage-bas');
            }
            if (idProchaine !== null && Number(l.cible) === idProchaine) {
                classes.push('marqueur--parcours');
            }
            let libelle = `Aller vers : ${l.nom}`;
            if (l.changement_etage !== 0) {
                libelle += ` (${nomNiveau(l.etage)})`;
            }
            if (numero !== null) {
                libelle += `, étape ${numero} du parcours`;
            }
            if (idProchaine !== null && Number(l.cible) === idProchaine) {
                libelle += ', prochaine étape';
            }

            return {
                id: `lien-${l.id}`,
                type: 'lien',
                yaw: Number(l.position.yaw),
                pitch: Number(l.position.pitch),
                libelle,
                etiquette: l.nom,
                classes,
                donnees: l,
            };
        });
        const points = lieu.points.map((p) => ({
            id: p.id,
            type: 'info',
            yaw: Number(p.position.yaw),
            pitch: Number(p.position.pitch),
            libelle: `Information : ${p.titre}`,
            etiquette: p.titre,
            donnees: p,
        }));

        return [...liens, ...points];
    };

    const optionsPanorama = (lieu, vue = null) => ({
        url: lieu.panorama.disponible ? lieu.panorama.url : null,
        urlMobile: lieu.panorama.disponible ? lieu.panorama.url_mobile : null,
        nom: lieu.salle.nom,
        departement: lieu.salle.departement,
        niveau: lieu.salle.niveau || nomNiveau(lieu.salle.etage),
        vue,
        marqueurs: construireMarqueurs(lieu, navigationCourante),
    });

    let synchronisationPoint = false;

    const ouvrirPoint = (point, declencheur) => {
        if (!elements.tiroir) {
            return;
        }
        qs('[data-tiroir-titre]', elements.tiroir).textContent = point.titre;
        texteMultiligne(qs('[data-tiroir-contenu]', elements.tiroir), point.contenu);
        ouvrirDialogue(elements.tiroir, declencheur);
        const details = qsa('[data-point]', elements.points).find((d) => d.dataset.point === String(point.id));
        if (details && !details.open) {
            synchronisationPoint = true;
            details.open = true;
        }
    };

    const viewer = new Viewer360(elements.cadre, {
        libelle: etat.lieu.salle.nom,
        idAide: 'aide-visionneuse',
        montrerUneFleche: true,
        surMarqueur: (marqueur, evenement) => {
            if (marqueur.type === 'lien') {
                // Effet « avancer » : la vue zoome vers la flèche pendant le chargement du lieu suivant.
                if (Number(marqueur.donnees.cible) !== Number(etat.lieu.salle.id)) {
                    viewer.avancerVers(marqueur.yaw, 0);
                }
                allerVers(marqueur.donnees.cible, {
                    origine: 'vue',
                    vue: { yaw: marqueur.yaw, pitch: 0 },
                });
            } else {
                ouvrirPoint(marqueur.donnees, evenement.currentTarget);
            }
        },
    });

    if (viewer.estWebGL) {
        viewer.lierCommandes(elements.commandes, {
            surErreur: (message) => toast(message, { type: 'erreur' }),
        });
        if (elements.aide) {
            elements.aide.hidden = false;
        }
    }
    viewer.charger(optionsPanorama(etat.lieu));

    /* ------------------------------------------------------------------
       Plan interactif
       ------------------------------------------------------------------ */
    const racineMinimap = qs('[data-minimap]');
    const minimap = racineMinimap
        ? new Minimap(racineMinimap, {
            niveaux,
            lieux: donnees.lieux || [],
            idCourant: etat.lieu.salle.id,
            etapes: idsEtapes(),
        })
        : null;

    /* ------------------------------------------------------------------
       Rendu d'un lieu (après navigation sans rechargement)
       ------------------------------------------------------------------ */
    const creerLien = (lien) => {
        const element = cloner('tpl-lien');
        const ancre = element.querySelector('a');
        ancre.href = urlSite(`visite.php?salle=${lien.cible}`);
        ancre.dataset.aller = String(lien.cible);
        ancre.classList.add(`dep-${lien.departement}`);
        changerIcone(ancre, lien.changement_etage > 0 ? 'escalier-haut' : lien.changement_etage < 0 ? 'escalier-bas' : 'fleche-droite');
        remplir(ancre, { nom: lien.nom });
        if (lien.changement_etage !== 0) {
            const niveau = champ(ancre, 'niveau');
            niveau.textContent = nomNiveau(lien.etage);
            niveau.hidden = false;
        }
        const numero = numeroEtape(lien.cible);
        if (lien.dans_parcours && numero !== null) {
            const etape = champ(ancre, 'etape');
            etape.textContent = `Étape ${numero}`;
            etape.hidden = false;
        }

        return element;
    };

    const afficherLiens = (liens) => {
        elements.liens.replaceChildren();
        if (liens.length === 0) {
            const vide = document.createElement('li');
            vide.className = 'liste-liens__vide';
            vide.textContent = 'Aucun passage direct depuis ce lieu : utilise le plan ci-dessous pour changer de lieu.';
            elements.liens.append(vide);

            return;
        }
        liens.forEach((lien) => elements.liens.append(creerLien(lien)));
    };

    const afficherVideo = (video) => {
        const bloc = elements.video;
        if (!bloc) {
            return;
        }
        qsa('video, [data-video-description]', bloc).forEach((element) => {
            if (element instanceof HTMLMediaElement) {
                element.pause();
            }
            element.remove();
        });
        const disponible = Boolean(video && video.disponible);
        bloc.hidden = !disponible;
        if (!disponible) {
            return;
        }
        const lecteur = document.createElement('video');
        lecteur.className = 'video__lecteur';
        lecteur.controls = true;
        lecteur.preload = 'none'; // aucune lecture ni téléchargement automatique (écoconception)
        lecteur.playsInline = true;
        lecteur.setAttribute('aria-describedby', 'video-description');
        lecteur.dataset.videoLecteur = '';
        if (video.poster) {
            lecteur.poster = video.poster;
        }
        const source = document.createElement('source');
        source.src = video.url;
        source.type = 'video/webm';
        lecteur.append(source);
        if (video.sous_titres) {
            const piste = document.createElement('track');
            piste.kind = 'subtitles';
            piste.srclang = 'fr';
            piste.label = 'Français';
            piste.src = video.sous_titres;
            piste.default = true;
            lecteur.append(piste);
        }
        const secours = document.createElement('p');
        secours.append(document.createTextNode('Ton navigateur ne lit pas cette vidéo. '));
        const telechargement = document.createElement('a');
        telechargement.href = video.url;
        telechargement.textContent = 'Télécharger la vidéo (WebM)';
        secours.append(telechargement, document.createTextNode('.'));
        lecteur.append(secours);

        const description = document.createElement('p');
        description.className = 'video__description';
        description.id = 'video-description';
        description.dataset.videoDescription = '';
        const intitule = document.createElement('strong');
        intitule.textContent = 'Description de la vidéo :';
        description.append(intitule, document.createTextNode(` ${video.description || ''}`));
        bloc.append(lecteur, description);
    };

    const afficherPoints = (points) => {
        elements.points.replaceChildren();
        if (points.length === 0) {
            const vide = document.createElement('li');
            vide.className = 'liste-points__vide';
            vide.textContent = 'Pas encore de point d’intérêt sur ce lieu. Tu peux en proposer un plus bas.';
            elements.points.append(vide);

            return;
        }
        points.forEach((point) => {
            const element = cloner('tpl-point');
            element.querySelector('details').dataset.point = String(point.id);
            remplir(element, { titre: point.titre });
            texteMultiligne(champ(element, 'contenu'), point.contenu);
            elements.points.append(element);
        });
    };

    const creerContribution = (contribution) => {
        const element = cloner('tpl-contribution');
        const question = contribution.type === 'question';
        element.classList.add(`contribution--${contribution.type}`);
        const badge = champ(element, 'type');
        badge.classList.add(question ? 'badge--question' : 'badge--commentaire');
        badge.replaceChildren(icone(question ? 'question' : 'message'), document.createTextNode(contribution.type_libelle));
        remplir(element, { auteur: contribution.nom_auteur, statut: `· ${contribution.statut_auteur}` });
        const auteur = element.querySelector('.contribution__auteur');
        auteur.id = `contribution-${contribution.id}`;
        element.querySelector('article').setAttribute('aria-labelledby', auteur.id);
        remplirDate(champ(element, 'date'), contribution.cree_le);
        texteMultiligne(champ(element, 'contenu'), contribution.contenu);
        if (contribution.reponse) {
            champ(element, 'reponse-bloc').hidden = false;
            texteMultiligne(champ(element, 'reponse'), contribution.reponse);
        } else if (question) {
            const attente = document.createElement('p');
            attente.className = 'contribution__attente';
            attente.textContent = 'L’équipe n’a pas encore répondu à cette question.';
            element.querySelector('article').append(attente);
        }

        return element;
    };

    const afficherContributions = (contributions) => {
        elements.contributions.replaceChildren(...contributions.map(creerContribution));
        elements.contributionsVide.hidden = contributions.length > 0;
        if (elements.nbContributions) {
            elements.nbContributions.textContent = `(${contributions.length})`;
        }
    };

    const afficherEntete = (salle) => {
        elements.titre.textContent = salle.nom;
        elements.departement.className = `badge badge--departement dep-${salle.departement}`;
        elements.departement.textContent = salle.departement_libelle;
        const iconeNiveau = elements.niveau.querySelector('svg');
        elements.niveau.replaceChildren(...(iconeNiveau ? [iconeNiveau] : []), document.createTextNode(salle.niveau || nomNiveau(salle.etage)));
        elements.nonPmr.hidden = Boolean(salle.accessible_pmr);
        document.title = `${salle.nom} — Visite virtuelle de l’IUT du Puy-en-Velay`;
    };

    const afficherLieu = (vue) => {
        const lieu = etat.lieu;
        const salle = lieu.salle;
        afficherEntete(salle);
        navigationCourante = afficherNavigation();
        viewer.charger(optionsPanorama(lieu, vue));
        afficherLiens(lieu.liens);

        const guide = lieu.etape && lieu.etape.texte_guide ? lieu.etape.texte_guide : '';
        elements.texteGuide.hidden = guide === '';
        elements.texteGuideContenu.textContent = guide;
        texteMultiligne(elements.description, salle.description);
        afficherVideo(lieu.video);
        afficherPoints(lieu.points);
        afficherContributions(lieu.contributions || []);
        if (elements.lienContributions) {
            elements.lienContributions.href = urlSite(`contributions.php?salle=${salle.id}`);
        }
        if (elements.departApercu) {
            elements.departApercu.value = String(salle.id);
        }
        if (minimap) {
            minimap.definirCourant(salle.id);
        }
        preparerFormulairesPourLieu(lieu);
    };

    /* ------------------------------------------------------------------
       Aller vers un autre lieu
       ------------------------------------------------------------------ */
    const orientationArrivee = (precedent, idCible) => {
        // Les photos sont orientées sur le nord du plan : on garde la direction du déplacement.
        const lien = precedent.liens.find((l) => Number(l.cible) === Number(idCible));

        return lien ? { yaw: Number(lien.position.yaw), pitch: 0 } : { yaw: viewer.vue.yaw, pitch: 0 };
    };

    const deplacerFocus = (origine) => {
        if (origine === 'vue' && viewer.estWebGL) {
            viewer.toile.focus({ preventScroll: true });

            return;
        }
        elements.titre.focus({ preventScroll: true });
        const rect = elements.titre.getBoundingClientRect();
        if (rect.top < 0 || rect.top > window.innerHeight * 0.6) {
            elements.titre.scrollIntoView({ block: 'start', behavior: defilement() });
        }
    };

    async function allerVers(idCible, { origine = 'liste', historique = 'ajouter', vue = null } = {}) {
        const id = Number(idCible);
        if (!id || id === Number(etat.lieu.salle.id)) {
            return;
        }
        if (etat.navigation) {
            etat.navigation.abort();
        }
        const controleur = new AbortController();
        etat.navigation = controleur;
        elements.grille.setAttribute('aria-busy', 'true');
        let reponse;
        try {
            reponse = await lire('salle.php', { id }, { signal: controleur.signal });
        } catch (erreur) {
            if (erreur.name === 'AbortError') {
                return;
            }
            if (erreur.statut === 0) {
                // Serveur injoignable par l'API : on tente une navigation classique.
                window.location.href = urlSite(`visite.php?salle=${id}`);

                return;
            }
            viewer.annulerAvancee(); // lieu introuvable : la vue revient à son zoom de départ
            toast(erreur.message, { type: 'erreur' });

            return;
        } finally {
            if (etat.navigation === controleur) {
                etat.navigation = null;
                elements.grille.removeAttribute('aria-busy');
            }
        }

        const precedent = etat.lieu;
        enregistrerPassage(precedent.salle.id, id);
        etat.lieu = {
            salle: reponse.salle,
            panorama: reponse.panorama,
            video: reponse.video,
            liens: reponse.liens,
            points: reponse.points,
            etape: reponse.etape,
            contributions: reponse.contributions,
        };
        if (numeroEtape(id) !== null) {
            etat.vues.add(id);
        }
        afficherLieu(vue || orientationArrivee(precedent, id));

        const adresse = urlSite(`visite.php?salle=${id}`);
        if (historique === 'ajouter') {
            window.history.pushState({ salle: id }, '', adresse);
        } else if (historique === 'remplacer') {
            window.history.replaceState({ salle: id }, '', adresse);
        }

        const salle = etat.lieu.salle;
        const etape = navigationCourante.index !== null ? ` Étape ${navigationCourante.index + 1} sur ${navigationCourante.total}.` : '';
        annoncer(`Tu es maintenant dans : ${salle.nom}, ${salle.niveau || nomNiveau(salle.etage)}.${etape} ${pluriel(etat.lieu.liens.length, 'passage')} et ${pluriel(etat.lieu.points.length, 'point')} d’intérêt.`);
        deplacerFocus(origine);
    }

    // Délégation : tous les liens [data-aller] de la page (liste, parcours, plan, plan agrandi).
    document.addEventListener('click', (evenement) => {
        const lien = evenement.target.closest('a[data-aller]');
        if (!lien || evenement.defaultPrevented || evenement.button !== 0
            || evenement.metaKey || evenement.ctrlKey || evenement.shiftKey || evenement.altKey) {
            return; // ouverture dans un nouvel onglet : comportement normal du navigateur
        }
        evenement.preventDefault();
        let origine = 'liste';
        if (lien.closest('[data-dialogue-plan]')) {
            origine = 'plan';
            if (minimap) {
                minimap.fermerAgrandissement();
            }
        } else if (lien.closest('[data-minimap]')) {
            origine = 'plan';
        } else if (lien.closest('[data-navigation-parcours]')) {
            origine = 'parcours';
        }
        allerVers(lien.dataset.aller, { origine });
    });

    window.history.replaceState({ salle: etat.lieu.salle.id }, '', window.location.href);
    window.addEventListener('popstate', (evenement) => {
        const id = evenement.state && evenement.state.salle
            ? Number(evenement.state.salle)
            : Number(new URL(window.location.href).searchParams.get('salle'));
        if (id) {
            allerVers(id, { origine: 'historique', historique: 'aucun' });
        }
    });

    // Points d'intérêt de la liste : à l'ouverture, la vue pivote vers le point.
    elements.points.addEventListener('toggle', (evenement) => {
        const details = evenement.target;
        if (!(details instanceof HTMLDetailsElement) || !details.open) {
            return;
        }
        if (synchronisationPoint) {
            synchronisationPoint = false;

            return;
        }
        const point = etat.lieu.points.find((p) => String(p.id) === details.dataset.point);
        if (point && viewer.estWebGL) {
            viewer.regarder(Number(point.position.yaw), Number(point.position.pitch), { duree: 600 });
        }
    }, true);

    /* ------------------------------------------------------------------
       Contributions : question / avis / signalement, et propositions de correction
       ------------------------------------------------------------------ */
    const afficherQuota = (restantes) => {
        etat.restantes = Math.max(0, Number(restantes) || 0);
        const texte = etat.restantes > 0
            ? `Encore ${etat.restantes} contribution${etat.restantes > 1 ? 's' : ''} possible${etat.restantes > 1 ? 's' : ''} pendant cette visite.`
            : 'Tu as atteint la limite de contributions pour cette visite. Merci !';
        qsa('[data-quota]').forEach((element) => {
            element.textContent = texte;
        });
        [elements.formContribution, elements.formDemande].forEach((formulaire) => {
            const bouton = formulaire ? qs('button[type="submit"]', formulaire) : null;
            if (bouton) {
                bouton.disabled = etat.restantes <= 0;
            }
        });
    };

    const consentementManquant = (formulaire, idCase) => {
        const caseConsentement = formulaire.querySelector(`#${idCase}`);

        return caseConsentement && !caseConsentement.checked;
    };

    if (elements.formContribution) {
        const formulaire = elements.formContribution;
        const retour = qs('[data-retour-formulaire]', formulaire);
        formulaire.addEventListener('submit', async (evenement) => {
            evenement.preventDefault();
            afficherRetour(retour, '');
            const erreurs = {};
            const contenu = formulaire.elements.namedItem('contenu').value.trim();
            const longueur = [...contenu].length;
            if (longueur < 5 || longueur > 500) {
                erreurs.contenu = `Le message doit contenir entre 5 et 500 caractères (actuellement ${longueur}).`;
            }
            if (consentementManquant(formulaire, 'consentement-contribution')) {
                erreurs.consentement = 'Merci d’accepter la charte de modération.';
            }
            if (Object.keys(erreurs).length > 0) {
                afficherErreurs(formulaire, erreurs);

                return;
            }
            await pendantEnvoi(formulaire, async () => {
                const corps = formulaireVersObjet(formulaire);
                delete corps.action;
                try {
                    const reponse = await envoyer('commentaire.php', corps);
                    effacerErreurs(formulaire);
                    formulaire.reset();
                    afficherRetour(retour, reponse.message, 'succes');
                    afficherQuota(reponse.restantes);
                } catch (erreur) {
                    if (erreur.statut === 0 && mettreEnAttente('commentaire.php', corps)) {
                        effacerErreurs(formulaire);
                        formulaire.reset();
                        afficherRetour(retour, MESSAGE_HORS_LIGNE, 'info');
                        afficherQuota(etat.restantes - 1);
                    } else if (erreur.estValidation) {
                        afficherErreurs(formulaire, erreur.erreurs);
                    } else {
                        afficherRetour(retour, erreur.message, 'erreur');
                        if (erreur.statut === 429) {
                            afficherQuota(0);
                        }
                    }
                }
            });
            afficherQuota(etat.restantes);
        });
    }

    /** Réglages propres au formulaire de proposition (défini plus bas s'il est présent). */
    let preparerDemandePourLieu = () => {};

    /** Les formulaires suivent le lieu affiché : champ caché id_salle, messages effacés. */
    function preparerFormulairesPourLieu(lieu) {
        qsa('[data-id-salle]').forEach((champCache) => {
            champCache.value = String(lieu.salle.id);
            champCache.setAttribute('value', String(lieu.salle.id));
        });
        [elements.formContribution, elements.formDemande].forEach((formulaire) => {
            if (formulaire) {
                effacerErreurs(formulaire);
                afficherRetour(qs('[data-retour-formulaire]', formulaire), '');
            }
        });
        preparerDemandePourLieu(lieu);
    }

    if (elements.formDemande) {
        const formulaire = elements.formDemande;
        const retour = qs('[data-retour-formulaire]', formulaire);
        const choix = qs('[data-choix-champ]', formulaire);
        const groupes = qsa('[data-pour-champ]', formulaire);
        const optionVideo = qs('[data-option-video]', formulaire);
        const boutonPlacer = qs('[data-placer-point]', formulaire);
        const placement = qs('[data-placement]', formulaire);
        const etatPlacement = qs('[data-placement-etat]', formulaire);
        const yaw = qs('[data-position-yaw]', formulaire);
        const pitch = qs('[data-position-pitch]', formulaire);
        const texteEtatInitial = etatPlacement ? etatPlacement.textContent : '';
        const libelleBoutonPlacer = boutonPlacer ? qs('span', boutonPlacer) : null;

        const afficherGroupes = () => {
            groupes.forEach((groupe) => {
                groupe.hidden = !groupe.dataset.pourChamp.split(/\s+/).includes(choix.value);
            });
        };

        const reinitialiserPlacement = () => {
            yaw.value = '0';
            pitch.value = '0';
            viewer.definirBrouillon(null);
            if (placement) {
                placement.classList.remove('est-place');
            }
            if (etatPlacement) {
                etatPlacement.textContent = texteEtatInitial;
            }
            if (libelleBoutonPlacer) {
                libelleBoutonPlacer.textContent = 'Placer le point sur la vue 360°';
            }
        };

        choix.addEventListener('change', () => {
            afficherGroupes();
            effacerErreurs(formulaire);
        });
        afficherGroupes();

        if (boutonPlacer && viewer.estWebGL) {
            boutonPlacer.hidden = false;
            boutonPlacer.addEventListener('click', () => {
                qs('#visionneuse').scrollIntoView({ block: 'center', behavior: defilement() });
                viewer.activerChoix({
                    consigne: 'Vise l’endroit du nouveau point : clique sur la photo, ou oriente la vue avec les flèches puis appuie sur Entrée.',
                    surChoix: (position) => {
                        yaw.value = String(position.yaw);
                        pitch.value = String(position.pitch);
                        const titre = formulaire.elements.namedItem('titre').value.trim();
                        viewer.definirBrouillon(position, titre || 'Ton point d’intérêt');
                        if (placement) {
                            placement.classList.add('est-place');
                        }
                        if (etatPlacement) {
                            etatPlacement.textContent = 'Point placé sur la photo. Tu peux le déplacer en cliquant de nouveau sur le bouton.';
                        }
                        if (libelleBoutonPlacer) {
                            libelleBoutonPlacer.textContent = 'Déplacer le point';
                        }
                        boutonPlacer.focus();
                        annoncer('Point placé sur la photo.');
                    },
                    surAnnulation: () => {
                        boutonPlacer.focus();
                        annoncer('Placement annulé.');
                    },
                });
            });
        }

        preparerDemandePourLieu = (lieu) => {
            if (optionVideo) {
                const aVideo = lieu.video !== null && lieu.video !== undefined;
                optionVideo.disabled = !aVideo;
                optionVideo.hidden = !aVideo;
                if (!aVideo && choix.value === 'video_description') {
                    choix.value = 'point_info';
                    afficherGroupes();
                }
            }
            reinitialiserPlacement();
        };

        formulaire.addEventListener('submit', async (evenement) => {
            evenement.preventDefault();
            afficherRetour(retour, '');
            if (consentementManquant(formulaire, 'consentement-demande')) {
                afficherErreurs(formulaire, { consentement: 'Merci d’accepter la charte de modération.' });

                return;
            }
            // Pour un point d'intérêt, l'erreur « valeur_proposee » concerne le titre et l'explication.
            const resoudre = (nom) => {
                if (nom === 'valeur_proposee' && choix.value === 'point_info') {
                    const groupe = qs('.groupe-point', formulaire);

                    return {
                        champs: [formulaire.elements.namedItem('titre'), qs('#contenu-point-demande', formulaire)],
                        conteneur: groupe,
                        id: 'erreur-point-demande',
                    };
                }

                return null;
            };
            await pendantEnvoi(formulaire, async () => {
                const corps = formulaireVersObjet(formulaire);
                delete corps.action;
                try {
                    const reponse = await envoyer('demande_modification.php', corps);
                    effacerErreurs(formulaire);
                    formulaire.reset();
                    afficherGroupes();
                    reinitialiserPlacement();
                    afficherRetour(retour, reponse.message, 'succes');
                    afficherQuota(reponse.restantes);
                } catch (erreur) {
                    if (erreur.statut === 0 && mettreEnAttente('demande_modification.php', corps)) {
                        effacerErreurs(formulaire);
                        formulaire.reset();
                        afficherGroupes();
                        reinitialiserPlacement();
                        afficherRetour(retour, MESSAGE_HORS_LIGNE, 'info');
                        afficherQuota(etat.restantes - 1);
                    } else if (erreur.estValidation) {
                        afficherErreurs(formulaire, erreur.erreurs, resoudre);
                    } else {
                        afficherRetour(retour, erreur.message, 'erreur');
                        if (erreur.statut === 429) {
                            afficherQuota(0);
                        }
                    }
                }
            });
            afficherQuota(etat.restantes);
        });
    }

    afficherNavigation();
    afficherQuota(etat.restantes);

    // Contributions gardées hors ligne : envoi au retour du réseau, ou dès l'ouverture de la page.
    const relancerEnvois = () => envoyerEnAttente((resultat) => {
        if (resultat.ok) {
            toast(`Connexion retrouvée. ${resultat.message}`, { duree: 9000 });
        } else {
            toast(`Une contribution gardée hors ligne n’a pas pu être envoyée : ${resultat.message}`, { type: 'erreur', duree: 12000 });
        }
        if (resultat.restantes !== undefined) {
            afficherQuota(resultat.restantes);
        }
    });
    window.addEventListener('online', relancerEnvois);
    relancerEnvois();
}
