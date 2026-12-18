import { qs, qsa, urlSite, ouvrirDialogue, fermerDialogue, annoncer } from './ui.js';

const SVG_NS = 'http://www.w3.org/2000/svg';

export class Minimap {
    /**
     * @param {HTMLElement} racine
     * @param {object} options
     * @param {Array<object>} options.niveaux
     * @param {Array<object>} options.lieux
     * @param {number} options.idCourant
     * @param {number[]} [options.etapes]
     */
    constructor(racine, { niveaux, lieux, idCourant, etapes = [] }) {
        this.racine = racine;
        this.niveaux = niveaux;
        this.lieux = new Map(lieux.map((lieu) => [Number(lieu.id), lieu]));
        this.idCourant = Number(idCourant);
        this.etapes = etapes.map(Number);
        this.masques = new Set();
        this.vue = qs('[data-minimap-vue]', racine);
        this.groupeNiveaux = qs('[data-minimap-niveaux]', racine);
        this.boutonAgrandir = qs('[data-minimap-agrandir]', racine);
        this.legende = qs('.minimap__legende', racine);
        this.dialogue = document.querySelector('[data-dialogue-plan]');
        this.figures = new Map();
        qsa('[data-niveau]', this.vue).forEach((figure) => this.figures.set(Number(figure.dataset.niveau), figure));
        const courant = this.lieux.get(this.idCourant);
        this.etageAffiche = courant ? Number(courant.etage) : (this.figures.keys().next().value ?? 0);

        this.initialiserNiveaux();
        this.initialiserFiltres();
        this.initialiserAgrandissement();
        this.actualiser();
    }


    construireNiveau(niveau) {
        const figure = document.createElement('figure');
        figure.className = 'minimap__niveau';
        figure.dataset.niveau = String(niveau.etage);

        const cadre = document.createElement('div');
        cadre.className = 'minimap__plan-cadre';
        const image = document.createElement('img');
        image.className = 'minimap__plan';
        image.width = niveau.largeur;
        image.height = niveau.hauteur;
        image.alt = '';
        image.decoding = 'async';
        image.src = niveau.plan;

        const calque = document.createElementNS(SVG_NS, 'svg');
        calque.setAttribute('class', 'minimap__calque');
        calque.setAttribute('viewBox', `0 0 ${niveau.largeur} ${niveau.hauteur}`);
        calque.setAttribute('role', 'group');
        calque.setAttribute('aria-label', `Lieux du niveau : ${niveau.nom}`);
        for (const lieu of this.lieux.values()) {
            if (Number(lieu.etage) !== Number(niveau.etage) || lieu.plan_x === null || lieu.plan_y === null) {
                continue;
            }
            calque.append(this.creerPoint(lieu, niveau));
        }
        cadre.append(image, calque);

        const legende = document.createElement('figcaption');
        legende.className = 'minimap__legende-niveau';
        legende.textContent = niveau.nom;
        figure.append(cadre, legende);

        return figure;
    }

    creerPoint(lieu, niveau) {
        const lien = document.createElementNS(SVG_NS, 'a');
        lien.setAttribute('href', urlSite(`visite.php?salle=${lieu.id}`));
        lien.setAttribute('class', `minimap__lieu dep-${lieu.departement}${lieu.type === 'couloir' ? ' minimap__lieu--passage' : ''}`);
        lien.dataset.aller = String(lieu.id);
        lien.dataset.lieu = String(lieu.id);
        const cercle = document.createElementNS(SVG_NS, 'circle');
        cercle.setAttribute('class', 'minimap__point');
        cercle.setAttribute('cx', String(Math.round((Number(lieu.plan_x) / 100) * niveau.largeur * 10) / 10));
        cercle.setAttribute('cy', String(Math.round((Number(lieu.plan_y) / 100) * niveau.hauteur * 10) / 10));
        cercle.setAttribute('r', lieu.type === 'couloir' ? '9' : '13');
        lien.append(cercle);

        return lien;
    }


    numeroEtape(id) {
        const index = this.etapes.indexOf(Number(id));

        return index === -1 ? null : index + 1;
    }

    actualiserPoint(lien) {
        const id = Number(lien.dataset.lieu);
        const lieu = this.lieux.get(id);
        if (!lieu) {
            return;
        }
        const courant = id === this.idCourant;
        const numero = this.numeroEtape(id);
        const horsParcours = this.etapes.length > 0 && numero === null && lieu.type !== 'couloir';
        lien.classList.toggle('est-courant', courant);
        lien.classList.toggle('est-hors-parcours', horsParcours);
        lien.classList.toggle('est-masque', !courant && this.masques.has(lieu.departement));
        if (courant) {
            lien.setAttribute('aria-current', 'location');
        } else {
            lien.removeAttribute('aria-current');
        }
        lien.setAttribute('aria-label', `${lieu.nom}${courant ? ' (tu es ici)' : ''}${numero !== null ? `, étape ${numero} du parcours` : ''}${horsParcours ? ', hors parcours' : ''}`);

        let texte = lien.querySelector('.minimap__numero');
        if (numero === null) {
            texte?.remove();
        } else {
            if (!texte) {
                const cercle = lien.querySelector('circle');
                texte = document.createElementNS(SVG_NS, 'text');
                texte.setAttribute('class', 'minimap__numero');
                texte.setAttribute('x', cercle.getAttribute('cx'));
                texte.setAttribute('y', String(Number(cercle.getAttribute('cy')) + 5));
                texte.setAttribute('text-anchor', 'middle');
                lien.append(texte);
            }
            texte.textContent = String(numero);
        }
        if (courant && lien.parentNode && lien.parentNode.lastElementChild !== lien) {
            lien.parentNode.append(lien);
        }
    }

    actualiser() {
        for (const figure of this.figures.values()) {
            qsa('[data-lieu]', figure).forEach((lien) => this.actualiserPoint(lien));
        }
    }

    definirCourant(id) {
        this.idCourant = Number(id);
        const lieu = this.lieux.get(this.idCourant);
        if (lieu && Number(lieu.etage) !== this.etageAffiche) {
            this.afficherNiveau(Number(lieu.etage));
        }
        this.actualiser();
    }

    definirParcours(etapes) {
        this.etapes = etapes.map(Number);
        this.actualiser();
    }

    initialiserNiveaux() {
        if (!this.groupeNiveaux || this.niveaux.length < 2) {
            return;
        }
        qsa('[data-niveau-bouton]', this.groupeNiveaux).forEach((bouton) => {
            bouton.addEventListener('click', () => {
                const etage = Number(bouton.dataset.niveauBouton);
                this.afficherNiveau(etage);
                const niveau = this.niveaux.find((n) => Number(n.etage) === etage);
                if (niveau) {
                    annoncer(`Plan affiché : ${niveau.nom}.`);
                }
            });
        });
        this.groupeNiveaux.hidden = false;
    }

    afficherNiveau(etage) {
        const niveau = this.niveaux.find((n) => Number(n.etage) === Number(etage));
        if (!niveau) {
            return;
        }
        if (!this.figures.has(niveau.etage)) {
            const figure = this.construireNiveau(niveau);
            this.figures.set(Number(niveau.etage), figure);
            this.vue.append(figure);
            qsa('[data-lieu]', figure).forEach((lien) => this.actualiserPoint(lien));
        }
        for (const [cle, figure] of this.figures) {
            figure.hidden = cle !== Number(niveau.etage);
        }
        this.etageAffiche = Number(niveau.etage);
        qsa('[data-niveau-bouton]', this.racine.ownerDocument).forEach((bouton) => {
            bouton.setAttribute('aria-pressed', String(Number(bouton.dataset.niveauBouton) === this.etageAffiche));
        });
    }

    initialiserFiltres() {
        if (!this.legende) {
            return;
        }
        qsa('.minimap__legende-item', this.legende).forEach((element) => {
            const classe = [...element.classList].find((c) => c.startsWith('dep-'));
            if (!classe) {
                return;
            }
            const departement = classe.slice(4);
            const bouton = document.createElement('button');
            bouton.type = 'button';
            bouton.className = 'minimap__filtre';
            bouton.setAttribute('aria-pressed', 'true');
            const prefixe = document.createElement('span');
            prefixe.className = 'visuellement-cache';
            prefixe.textContent = 'Afficher : ';
            bouton.append(prefixe, ...element.childNodes);
            element.append(bouton);
            bouton.addEventListener('click', () => {
                const visible = this.masques.has(departement);
                if (visible) {
                    this.masques.delete(departement);
                } else {
                    this.masques.add(departement);
                }
                bouton.setAttribute('aria-pressed', String(visible));
                this.actualiser();
                const nom = bouton.textContent.replace('Afficher : ', '').trim();
                annoncer(visible ? `Lieux affichés : ${nom}.` : `Lieux masqués : ${nom}.`);
            });
        });
        this.legende.setAttribute('aria-label', 'Légende du plan : active ou désactive un département pour afficher ou masquer ses lieux');
    }

    initialiserAgrandissement() {
        if (!this.boutonAgrandir || !(this.dialogue instanceof HTMLDialogElement)) {
            return;
        }
        const corps = qs('[data-dialogue-plan-corps]', this.dialogue);
        this.boutonAgrandir.title = 'Agrandir le plan';
        this.boutonAgrandir.addEventListener('click', () => {
            this.ancreVue = document.createComment('plan');
            this.vue.before(this.ancreVue);
            const conteneur = document.createElement('div');
            conteneur.className = 'minimap minimap--agrandie';
            if (this.groupeNiveaux && !this.groupeNiveaux.hidden) {
                this.ancreNiveaux = document.createComment('niveaux');
                this.groupeNiveaux.before(this.ancreNiveaux);
                const barre = document.createElement('div');
                barre.className = 'minimap__barre';
                barre.append(this.groupeNiveaux);
                conteneur.append(barre);
            }
            conteneur.append(this.vue);
            corps.replaceChildren(conteneur);
            ouvrirDialogue(this.dialogue, this.boutonAgrandir);
        });
        this.dialogue.addEventListener('close', () => {
            if (this.ancreVue) {
                this.ancreVue.replaceWith(this.vue);
                this.ancreVue = null;
            }
            if (this.ancreNiveaux) {
                this.ancreNiveaux.replaceWith(this.groupeNiveaux);
                this.ancreNiveaux = null;
            }
            corps.replaceChildren();
        });
        this.boutonAgrandir.hidden = false;
    }

    fermerAgrandissement() {
        fermerDialogue(this.dialogue);
    }
}
