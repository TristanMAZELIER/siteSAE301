/**
 * Visionneuse de photos sphériques (équirectangulaires, rapport 2:1) en WebGL 1, sans bibliothèque.
 *
 * Principe : la photo est plaquée à l'intérieur d'une sphère ; la caméra, placée au centre,
 * pivote selon deux angles :
 *   - yaw   (lacet) : 0 = centre de l'image = nord du plan, positif vers la droite ;
 *   - pitch (tangage) : 0 = horizon, positif vers le haut.
 * Direction d'un point : d(yaw, pitch) = (sin yaw · cos pitch, sin pitch, −cos yaw · cos pitch).
 * Matrice de vue V = Rx(−pitch) · Ry(yaw) ; projection perspective (champ vertical de 30° à 100°).
 *
 * Fonctions :
 *   - glisser (souris, doigt), pincer et molette (si la vue a le focus) pour zoomer, inertie ;
 *   - clavier : flèches, + / −, 0 (recentrer), Entrée en mode « placement » ;
 *   - marqueurs HTML (vrais <button>) projetés sur la vue : déplacements et points d'information ;
 *   - plein écran (API Fullscreen ou repli CSS), gyroscope du téléphone, rotation automatique
 *     (jamais par défaut, désactivée si l'utilisateur limite les animations) ;
 *   - mode « placement » : clic sur la photo → { yaw, pitch } (administration, propositions) ;
 *   - rendu à la demande (aucune image calculée quand rien ne bouge) ;
 *   - écoconception : version 2048 px d'abord, 4096 px seulement en zoom ou en plein écran ;
 *   - repli sans WebGL : photo défilable horizontalement.
 */
import { mouvementReduit, changerIcone, annoncer } from './ui.js';
import { dessinerPanoramaProvisoire } from './panorama-placeholder.js';

const DEG = Math.PI / 180;
const FOV_MIN = 30;
const FOV_MAX = 100;
const FOV_DEFAUT = 75;
const PITCH_MAX = 85 * DEG;
const FOV_HD = 60;
const VITESSE_CLAVIER = 50 * DEG / 1000; // rad/ms touche maintenue
const PAS_CLAVIER = 3 * DEG;
const VITESSE_ROTATION_AUTO = 4 * DEG / 1000;
// Effet « avancer » (façon Street View) : zoom vers la flèche, puis fondu enchaîné vers le lieu suivant.
const FOV_AVANCEE = 45;        // champ visé pendant l'avancée vers la flèche (degrés)
const DUREE_AVANCEE = 380;     // durée du zoom avant le changement de lieu (ms)
const DUREE_FONDU = 480;       // durée du fondu enchaîné entre les deux panoramas (ms)
const ZOOM_ARRIVEE = 0.72;     // le nouveau panorama part de 72 % de son champ puis s'élargit
const SEGMENTS_LONGITUDE = 64;
const SEGMENTS_LATITUDE = 32;

const VERTEX_SHADER = `
attribute vec3 aPosition;
attribute vec2 aUv;
uniform mat4 uMatrice;
varying vec2 vUv;
void main() {
    vUv = aUv;
    gl_Position = uMatrice * vec4(aPosition, 1.0);
}`;

const FRAGMENT_SHADER = `
precision mediump float;
uniform sampler2D uTexture;
uniform float uOpacite;
varying vec2 vUv;
void main() {
    gl_FragColor = vec4(texture2D(uTexture, vUv).rgb, uOpacite);
}`;

/* -------------------------------------------------------------------------
   Outils mathématiques
   ------------------------------------------------------------------------- */

const limiter = (valeur, min, max) => Math.min(max, Math.max(min, valeur));

/** Angle ramené dans ]−π, π]. */
export const normaliserAngle = (angle) => Math.atan2(Math.sin(angle), Math.cos(angle));

/** Plus petit écart signé entre deux angles. */
const ecartAngle = (vers, depuis) => normaliserAngle(vers - depuis);

const estPuissanceDeDeux = (n) => n > 0 && (n & (n - 1)) === 0;

const puissanceDeDeuxInferieure = (n) => 2 ** Math.floor(Math.log2(Math.max(1, n)));

/** Produit de deux matrices 4×4 stockées par colonnes (convention WebGL). */
function multiplier(a, b) {
    const resultat = new Float32Array(16);
    for (let colonne = 0; colonne < 4; colonne += 1) {
        for (let ligne = 0; ligne < 4; ligne += 1) {
            let somme = 0;
            for (let k = 0; k < 4; k += 1) {
                somme += a[k * 4 + ligne] * b[colonne * 4 + k];
            }
            resultat[colonne * 4 + ligne] = somme;
        }
    }

    return resultat;
}

function perspective(fovVertical, rapport, proche, lointain) {
    const f = 1 / Math.tan(fovVertical / 2);
    const inverse = 1 / (proche - lointain);

    return new Float32Array([
        f / rapport, 0, 0, 0,
        0, f, 0, 0,
        0, 0, (lointain + proche) * inverse, -1,
        0, 0, 2 * lointain * proche * inverse, 0,
    ]);
}

function rotationY(angle) {
    const c = Math.cos(angle);
    const s = Math.sin(angle);

    return new Float32Array([c, 0, -s, 0, 0, 1, 0, 0, s, 0, c, 0, 0, 0, 0, 1]);
}

function rotationX(angle) {
    const c = Math.cos(angle);
    const s = Math.sin(angle);

    return new Float32Array([1, 0, 0, 0, 0, c, s, 0, 0, -s, c, 0, 0, 0, 0, 1]);
}

/** Sphère de rayon 1 : sommets, coordonnées de texture et indices des triangles. */
function sphere(segmentsLongitude, segmentsLatitude) {
    const positions = [];
    const uvs = [];
    for (let iy = 0; iy <= segmentsLatitude; iy += 1) {
        const v = iy / segmentsLatitude;
        const pitch = Math.PI / 2 - v * Math.PI;
        for (let ix = 0; ix <= segmentsLongitude; ix += 1) {
            const u = ix / segmentsLongitude;
            const yaw = -Math.PI + u * 2 * Math.PI;
            positions.push(Math.sin(yaw) * Math.cos(pitch), Math.sin(pitch), -Math.cos(yaw) * Math.cos(pitch));
            uvs.push(u, v);
        }
    }
    const indices = [];
    const largeur = segmentsLongitude + 1;
    for (let iy = 0; iy < segmentsLatitude; iy += 1) {
        for (let ix = 0; ix < segmentsLongitude; ix += 1) {
            const a = iy * largeur + ix;
            const b = a + largeur;
            indices.push(a, b, a + 1, b, b + 1, a + 1);
        }
    }

    return {
        positions: new Float32Array(positions),
        uvs: new Float32Array(uvs),
        indices: new Uint16Array(indices),
    };
}

function compilerShader(gl, type, source) {
    const shader = gl.createShader(type);
    gl.shaderSource(shader, source);
    gl.compileShader(shader);
    if (!gl.getShaderParameter(shader, gl.COMPILE_STATUS) && !gl.isContextLost()) {
        const journal = gl.getShaderInfoLog(shader);
        gl.deleteShader(shader);
        throw new Error(`Shader invalide : ${journal}`);
    }

    return shader;
}

function creerProgramme(gl) {
    const programme = gl.createProgram();
    gl.attachShader(programme, compilerShader(gl, gl.VERTEX_SHADER, VERTEX_SHADER));
    gl.attachShader(programme, compilerShader(gl, gl.FRAGMENT_SHADER, FRAGMENT_SHADER));
    gl.linkProgram(programme);
    if (!gl.getProgramParameter(programme, gl.LINK_STATUS) && !gl.isContextLost()) {
        throw new Error(`Programme WebGL invalide : ${gl.getProgramInfoLog(programme)}`);
    }

    return programme;
}

/** Charge et décode une image du site (même origine : aucune requête externe). */
function chargerImage(url) {
    return new Promise((resoudre, rejeter) => {
        const image = new Image();
        image.decoding = 'async';
        image.onload = () => resoudre(image);
        image.onerror = () => rejeter(new Error(`Image indisponible : ${url}`));
        image.src = url;
    }).then(async (image) => {
        if (typeof image.decode === 'function') {
            try {
                await image.decode();
            } catch {
                // image déjà décodée ou décodage différé : sans conséquence
            }
        }

        return image;
    });
}

/** Économie de données demandée par le navigateur (mode « économiseur de données »). */
const economieDonnees = () => Boolean(navigator.connection && navigator.connection.saveData);

/* -------------------------------------------------------------------------
   Visionneuse
   ------------------------------------------------------------------------- */

export class Viewer360 {
    /**
     * @param {HTMLElement} cadre élément .visionneuse__cadre
     * @param {object} [options]
     * @param {string} [options.libelle] nom accessible de la vue
     * @param {string} [options.idAide] id du texte d'aide (aria-describedby)
     * @param {(marqueur: object, evenement: Event) => void} [options.surMarqueur] activation d'un marqueur
     * @param {(vue: {yaw: number, pitch: number, fov: number}) => void} [options.surVue] après chaque rendu
     * @param {(actif: boolean) => void} [options.surPleinEcran]
     * @param {boolean} [options.montrerUneFleche] à l'arrivée dans un lieu, pivoter si besoin pour
     *        qu'au moins une flèche de déplacement soit visible (visite ; pas dans les aperçus)
     */
    constructor(cadre, options = {}) {
        this.cadre = cadre;
        this.options = options;
        this.repli = cadre.querySelector('[data-visionneuse-repli]');
        this.yaw = 0;
        this.pitch = 0;
        this.fov = FOV_DEFAUT;
        this.vueInitiale = { yaw: 0, pitch: 0, fov: FOV_DEFAUT };
        this.marqueurs = [];
        this.marqueursEnAttente = null;
        this.brouillon = null;
        this.source = null;
        this.qualite = null;
        this.chargementEnCours = 0;
        this.chargementHd = null;
        this.texture = null;
        this.rafId = 0;
        this.dernierInstant = 0;
        this.vitesse = { yaw: 0, pitch: 0 };
        this.transition = null;
        this.avancee = null;   // zoom vers une flèche en cours : { promesse, fovAvant }
        this.ancienne = null;  // panorama quitté, gardé le temps du fondu : { texture, yaw, pitch, fov, fovDepart }
        this.fondu = null;     // fondu enchaîné en cours : { debut, duree, fovDepart, fovCible, opacite }
        this.touches = new Set();
        this.toucheRapide = false;
        this.pointeurs = new Map();
        this.pincement = null;
        this.rotationAuto = false;
        this.gyro = null;
        this.choix = null;
        this.pleinEcranSimule = false;
        this.visibleEcran = true;
        this.boutons = {};
        this.abandon = new AbortController();

        this.toile = document.createElement('canvas');
        this.toile.className = 'visionneuse__toile est-en-attente';
        this.toile.tabIndex = 0;
        this.toile.setAttribute('role', 'application');
        if (options.idAide) {
            this.toile.setAttribute('aria-describedby', options.idAide);
        }
        this.definirLibelle(options.libelle || '');

        this.gl = this.creerContexte();
        this.estWebGL = this.gl !== null;
        if (!this.estWebGL) {
            this.preparerRepli();

            return;
        }
        try {
            this.initialiserGL();
        } catch (erreur) {
            console.warn('[Visionneuse] WebGL indisponible :', erreur);
            this.gl = null;
            this.estWebGL = false;
            this.preparerRepli();

            return;
        }

        this.calque = document.createElement('div');
        this.calque.className = 'marqueurs';
        const commandes = cadre.querySelector('[data-commandes]');
        cadre.insertBefore(this.toile, commandes);
        cadre.insertBefore(this.calque, commandes);
        this.ecouter();
    }

    /* ---------- Initialisation WebGL ---------- */

    creerContexte() {
        const attributs = {
            alpha: false,
            antialias: false,
            depth: false,
            stencil: false,
            preserveDrawingBuffer: false,
            powerPreference: 'low-power',
        };
        try {
            return this.toile.getContext('webgl', attributs) || this.toile.getContext('experimental-webgl', attributs);
        } catch {
            return null;
        }
    }

    initialiserGL() {
        const gl = this.gl;
        this.programme = creerProgramme(gl);
        this.attributPosition = gl.getAttribLocation(this.programme, 'aPosition');
        this.attributUv = gl.getAttribLocation(this.programme, 'aUv');
        this.uniformeMatrice = gl.getUniformLocation(this.programme, 'uMatrice');
        this.uniformeTexture = gl.getUniformLocation(this.programme, 'uTexture');
        this.uniformeOpacite = gl.getUniformLocation(this.programme, 'uOpacite');

        const geometrie = sphere(SEGMENTS_LONGITUDE, SEGMENTS_LATITUDE);
        this.tamponPositions = gl.createBuffer();
        gl.bindBuffer(gl.ARRAY_BUFFER, this.tamponPositions);
        gl.bufferData(gl.ARRAY_BUFFER, geometrie.positions, gl.STATIC_DRAW);
        this.tamponUvs = gl.createBuffer();
        gl.bindBuffer(gl.ARRAY_BUFFER, this.tamponUvs);
        gl.bufferData(gl.ARRAY_BUFFER, geometrie.uvs, gl.STATIC_DRAW);
        this.tamponIndices = gl.createBuffer();
        gl.bindBuffer(gl.ELEMENT_ARRAY_BUFFER, this.tamponIndices);
        gl.bufferData(gl.ELEMENT_ARRAY_BUFFER, geometrie.indices, gl.STATIC_DRAW);
        this.nombreIndices = geometrie.indices.length;

        gl.disable(gl.CULL_FACE);
        gl.disable(gl.DEPTH_TEST);
        gl.clearColor(0.11, 0.13, 0.14, 1);
        this.anisotropie = gl.getExtension('EXT_texture_filter_anisotropic')
            || gl.getExtension('WEBKIT_EXT_texture_filter_anisotropic');
        this.tailleMaxTexture = gl.getParameter(gl.MAX_TEXTURE_SIZE) || 2048;
        this.texture = null;
    }

    ecouter() {
        const signal = this.abandon.signal;
        const toile = this.toile;
        toile.addEventListener('pointerdown', (e) => this.surPointeurBas(e), { signal });
        toile.addEventListener('pointermove', (e) => this.surPointeurDeplace(e), { signal });
        toile.addEventListener('pointerup', (e) => this.surPointeurHaut(e), { signal });
        toile.addEventListener('pointercancel', (e) => this.surPointeurHaut(e, true), { signal });
        toile.addEventListener('wheel', (e) => this.surMolette(e), { signal, passive: false });
        toile.addEventListener('keydown', (e) => this.surToucheBas(e), { signal });
        toile.addEventListener('keyup', (e) => this.surToucheHaut(e), { signal });
        toile.addEventListener('blur', () => this.touches.clear(), { signal });
        toile.addEventListener('contextmenu', (e) => e.preventDefault(), { signal });
        toile.addEventListener('webglcontextlost', (e) => {
            e.preventDefault();
            window.cancelAnimationFrame(this.rafId);
            this.rafId = 0;
            this.texture = null;
            // Les textures n'existent plus : on abandonne le fondu sans appeler deleteTexture.
            this.ancienne = null;
            this.fondu = null;
            this.calque.classList.remove('est-masque');
        }, { signal });
        toile.addEventListener('webglcontextrestored', () => {
            this.initialiserGL();
            this.rechargerTexture();
        }, { signal });

        this.cadre.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && this.choix) {
                e.preventDefault();
                this.annulerChoix();
            } else if (e.key === 'Escape' && this.pleinEcranSimule) {
                e.preventDefault();
                this.quitterPleinEcran();
            }
        }, { signal });

        const surChangementPleinEcran = () => this.apresChangementPleinEcran();
        document.addEventListener('fullscreenchange', surChangementPleinEcran, { signal });
        document.addEventListener('webkitfullscreenchange', surChangementPleinEcran, { signal });

        document.addEventListener('visibilitychange', () => {
            if (document.visibilityState === 'visible') {
                this.demanderRendu();
            } else {
                this.touches.clear();
            }
        }, { signal });

        if ('ResizeObserver' in window) {
            this.observateurTaille = new ResizeObserver(() => this.demanderRendu());
            this.observateurTaille.observe(this.cadre);
        } else {
            window.addEventListener('resize', () => this.demanderRendu(), { signal });
        }
        if ('IntersectionObserver' in window) {
            this.observateurVisibilite = new IntersectionObserver((entrees) => {
                this.visibleEcran = entrees.some((entree) => entree.isIntersecting);
                if (this.visibleEcran) {
                    this.demanderRendu();
                }
            });
            this.observateurVisibilite.observe(this.cadre);
        }
        window.matchMedia('(prefers-reduced-motion: reduce)').addEventListener('change', (e) => {
            if (e.matches) {
                this.definirRotationAuto(false);
            }
            this.mettreAJourCommandes();
        }, { signal });
    }

    /* ---------- Accessibilité ---------- */

    definirLibelle(nom) {
        const libelle = nom
            ? `Vue à 360° : ${nom}. Flèches pour regarder autour, plus et moins pour zoomer, zéro pour recentrer.`
            : 'Vue à 360°. Flèches pour regarder autour, plus et moins pour zoomer, zéro pour recentrer.';
        this.toile.setAttribute('aria-label', libelle);
    }

    /* ---------- Chargement des panoramas ---------- */

    /**
     * Affiche un panorama. Les marqueurs fournis remplacent les anciens au moment où la nouvelle
     * photo apparaît (jamais de flèches de la salle B sur la photo de la salle A).
     *
     * @param {{url?: string|null, urlMobile?: string|null, nom?: string, departement?: string, niveau?: string,
     *          vue?: {yaw?: number, pitch?: number, fov?: number}, marqueurs?: object[]}} lieu
     * @returns {Promise<void>}
     */
    async charger({ url = null, urlMobile = null, nom = '', departement = 'commun', niveau = '', vue = null, marqueurs = null } = {}) {
        const numero = ++this.chargementEnCours;
        // Avancée lancée par avancerVers() au clic sur une flèche : ce chargement la termine.
        const avancee = this.avancee;
        this.avancee = null;
        this.source = { url, urlMobile, nom, departement, niveau };
        this.chargementHd = null;
        this.definirLibelle(nom);
        this.desactiverChoix();
        this.definirBrouillon(null);
        const vueCible = {
            yaw: vue && Number.isFinite(vue.yaw) ? vue.yaw : 0,
            pitch: vue && Number.isFinite(vue.pitch) ? vue.pitch : 0,
            fov: vue && Number.isFinite(vue.fov) ? vue.fov : FOV_DEFAUT,
        };

        if (!this.estWebGL) {
            this.vueInitiale = vueCible;
            this.chargerRepli(this.source);

            return;
        }

        this.marqueursEnAttente = marqueurs;
        this.afficherChargement(true);
        let texture = null;
        let qualite = 'provisoire';
        const premiere = urlMobile || url;
        if (premiere) {
            try {
                const image = await chargerImage(premiere);
                if (numero !== this.chargementEnCours) {
                    return;
                }
                texture = image;
                qualite = premiere === url ? 'hd' : 'mobile';
            } catch (erreur) {
                console.warn('[Visionneuse]', erreur.message);
            }
        }
        if (numero !== this.chargementEnCours) {
            return;
        }
        if (texture === null) {
            texture = dessinerPanoramaProvisoire({ nom, departement, niveau });
        }
        // On laisse le zoom vers la flèche se terminer avant de changer de photo.
        if (avancee) {
            await avancee.promesse;
            if (numero !== this.chargementEnCours) {
                return;
            }
        }

        // Un fondu précédent encore en cours est terminé net : une seule ancienne photo à la fois.
        this.terminerFondu();
        const avecFondu = avancee !== null && this.texture !== null && !mouvementReduit();
        if (avecFondu) {
            this.ancienne = { texture: this.texture, yaw: this.yaw, pitch: this.pitch, fov: this.fov, fovDepart: this.fov };
            this.texture = null; // ne pas la supprimer dans definirTexture()
        }
        this.definirTexture(texture, qualite);
        this.afficherProvisoire(qualite === 'provisoire', premiere !== null && qualite === 'provisoire');
        this.afficherChargement(false);
        this.transition = null;
        this.vitesse = { yaw: 0, pitch: 0 };
        const vueDepart = this.options.montrerUneFleche ? this.vueAvecUneFleche(vueCible, this.marqueursEnAttente) : vueCible;
        this.vueInitiale = { ...vueDepart };
        this.appliquerVue(vueDepart);
        if (avecFondu) {
            // Le nouveau lieu apparaît un peu zoomé puis s'élargit, pendant que l'ancien s'efface.
            const fovDepart = Math.max(FOV_MIN, vueDepart.fov * ZOOM_ARRIVEE);
            this.fondu = { debut: performance.now(), duree: DUREE_FONDU, fovDepart, fovCible: vueDepart.fov, opacite: 1 };
            this.appliquerVue({ fov: fovDepart });
            this.calque.classList.add('est-masque'); // flèches du nouveau lieu affichées à la fin du fondu
        } else {
            this.calque.classList.remove('est-masque');
        }
        if (this.gyro) {
            this.gyro.decalage = null; // recalé sur l'orientation d'arrivée au prochain relevé du capteur
        }
        if (this.marqueursEnAttente) {
            this.definirMarqueurs(this.marqueursEnAttente);
            this.marqueursEnAttente = null;
        }
        this.toile.classList.remove('est-en-attente');
        if (this.repli) {
            this.repli.hidden = true;
        }
        this.demanderRendu();
        this.verifierQualite();
    }

    /** Version 4096 px chargée en arrière-plan seulement si elle apporte quelque chose. */
    verifierQualite() {
        const source = this.source;
        if (!this.estWebGL || !source || this.qualite !== 'mobile' || !source.url || source.url === source.urlMobile) {
            return;
        }
        if (this.chargementHd || this.tailleMaxTexture < 4096 || economieDonnees()) {
            return;
        }
        if (this.fov > FOV_HD && !this.estPleinEcran()) {
            return;
        }
        const numero = this.chargementEnCours;
        this.chargementHd = chargerImage(source.url)
            .then((image) => {
                if (numero === this.chargementEnCours) {
                    this.definirTexture(image, 'hd');
                    this.demanderRendu();
                }
            })
            .catch((erreur) => console.warn('[Visionneuse]', erreur.message));
    }

    /** Envoie une image (ou un canvas) dans la carte graphique, en puissance de deux pour les mipmaps. */
    definirTexture(source, qualite) {
        const gl = this.gl;
        if (!gl || gl.isContextLost()) {
            return;
        }
        const largeurSource = source.naturalWidth || source.width;
        const hauteurSource = source.naturalHeight || source.height;
        let image = source;
        const largeurMax = Math.min(this.tailleMaxTexture, 4096);
        if (!estPuissanceDeDeux(largeurSource) || !estPuissanceDeDeux(hauteurSource) || largeurSource > largeurMax) {
            const largeur = Math.min(largeurMax, puissanceDeDeuxInferieure(largeurSource));
            const hauteur = Math.max(1, Math.min(largeurMax, puissanceDeDeuxInferieure(hauteurSource), largeur / 2));
            const toile = document.createElement('canvas');
            toile.width = largeur;
            toile.height = hauteur;
            toile.getContext('2d').drawImage(source, 0, 0, largeur, hauteur);
            image = toile;
        }

        const texture = gl.createTexture();
        gl.bindTexture(gl.TEXTURE_2D, texture);
        gl.pixelStorei(gl.UNPACK_FLIP_Y_WEBGL, false);
        gl.pixelStorei(gl.UNPACK_PREMULTIPLY_ALPHA_WEBGL, false);
        gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGB, gl.RGB, gl.UNSIGNED_BYTE, image);
        gl.generateMipmap(gl.TEXTURE_2D);
        gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MIN_FILTER, gl.LINEAR_MIPMAP_LINEAR);
        gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MAG_FILTER, gl.LINEAR);
        gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_S, gl.REPEAT);
        gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_T, gl.CLAMP_TO_EDGE);
        if (this.anisotropie) {
            const maximum = gl.getParameter(this.anisotropie.MAX_TEXTURE_MAX_ANISOTROPY_EXT) || 1;
            gl.texParameterf(gl.TEXTURE_2D, this.anisotropie.TEXTURE_MAX_ANISOTROPY_EXT, Math.min(4, maximum));
        }
        if (this.texture) {
            gl.deleteTexture(this.texture);
        }
        this.texture = texture;
        this.qualite = qualite;
    }

    /** Après une perte du contexte graphique (veille, pilote) : on renvoie la photo courante. */
    rechargerTexture() {
        if (!this.source) {
            return;
        }
        const { url, urlMobile, nom, departement, niveau } = this.source;
        const adresse = this.qualite === 'hd' ? url : (urlMobile || url);
        const restaurer = (image, qualite) => {
            this.definirTexture(image, qualite);
            this.demanderRendu();
        };
        if (this.qualite === 'provisoire' || !adresse) {
            restaurer(dessinerPanoramaProvisoire({ nom, departement, niveau }), 'provisoire');

            return;
        }
        chargerImage(adresse)
            .then((image) => restaurer(image, adresse === url ? 'hd' : 'mobile'))
            .catch(() => restaurer(dessinerPanoramaProvisoire({ nom, departement, niveau }), 'provisoire'));
    }

    afficherChargement(actif) {
        if (actif && !this.indicateurChargement) {
            const indicateur = document.createElement('p');
            indicateur.className = 'visionneuse__chargement';
            indicateur.setAttribute('aria-hidden', 'true');
            indicateur.textContent = 'Chargement de la vue à 360°…';
            this.indicateurChargement = indicateur;
            // Affiché seulement si le chargement dure : pas de clignotement sur une connexion rapide.
            this.minuterieChargement = window.setTimeout(() => this.cadre.append(indicateur), 250);
        } else if (!actif && this.indicateurChargement) {
            window.clearTimeout(this.minuterieChargement);
            this.indicateurChargement.remove();
            this.indicateurChargement = null;
        }
    }

    afficherProvisoire(actif, enErreur = false) {
        if (!this.etiquetteProvisoire) {
            this.etiquetteProvisoire = document.createElement('p');
            this.etiquetteProvisoire.className = 'visionneuse__provisoire';
            this.cadre.append(this.etiquetteProvisoire);
        }
        this.etiquetteProvisoire.textContent = enErreur
            ? 'Photo 360° indisponible : vue provisoire'
            : 'Vue provisoire : photo 360° à venir';
        this.etiquetteProvisoire.hidden = !actif;
    }

    /* ---------- Repli sans WebGL : photo défilable ---------- */

    preparerRepli() {
        if (!this.repli) {
            return;
        }
        this.repli.classList.add('est-defilant');
        this.repli.tabIndex = 0;
        this.repli.setAttribute('role', 'region');
        this.repli.setAttribute('aria-label', 'Photo panoramique : fais-la défiler horizontalement (flèches gauche et droite)');
        const signal = this.abandon.signal;
        let glisse = null;
        this.repli.addEventListener('pointerdown', (e) => {
            if (e.pointerType === 'mouse' && e.button === 0) {
                glisse = { x: e.clientX, defilement: this.repli.scrollLeft };
                this.repli.setPointerCapture(e.pointerId);
            }
        }, { signal });
        this.repli.addEventListener('pointermove', (e) => {
            if (glisse) {
                this.repli.scrollLeft = glisse.defilement - (e.clientX - glisse.x);
            }
        }, { signal });
        const fin = () => {
            glisse = null;
        };
        this.repli.addEventListener('pointerup', fin, { signal });
        this.repli.addEventListener('pointercancel', fin, { signal });
        const image = this.repli.querySelector('img');
        if (image) {
            const centrer = () => {
                this.repli.scrollLeft = (this.repli.scrollWidth - this.repli.clientWidth) / 2;
            };
            if (image.complete) {
                centrer();
            } else {
                image.addEventListener('load', centrer, { once: true, signal });
            }
        }
    }

    chargerRepli({ url, urlMobile, nom }) {
        if (!this.repli) {
            return;
        }
        this.repli.replaceChildren();
        const adresse = urlMobile || url;
        if (adresse) {
            const image = document.createElement('img');
            image.className = 'visionneuse__image';
            image.width = 2048;
            image.height = 1024;
            image.decoding = 'async';
            image.alt = `Photo panoramique : ${nom}`;
            image.addEventListener('load', () => {
                this.repli.scrollLeft = (this.repli.scrollWidth - this.repli.clientWidth) / 2;
            }, { once: true });
            image.src = adresse;
            this.repli.append(image);
        } else {
            const bloc = document.createElement('div');
            bloc.className = 'visionneuse__a-venir';
            const texte = document.createElement('p');
            const fort = document.createElement('strong');
            fort.textContent = 'Photo 360° bientôt disponible';
            texte.append(fort, document.createElement('br'), document.createTextNode('Les prises de vue sont en cours. La description ci-dessous présente le lieu.'));
            bloc.append(texte);
            this.repli.append(bloc);
        }
    }

    /* ---------- Marqueurs ---------- */

    /**
     * @param {Array<{id: string, type: 'lien'|'info', yaw: number, pitch: number, libelle: string,
     *                etiquette?: string, classes?: string[], donnees?: any}>} liste
     */
    definirMarqueurs(liste) {
        if (!this.estWebGL) {
            return;
        }
        this.calque.replaceChildren();
        const rang = (m) => (m.type === 'lien' ? 0 : 1);
        const tries = [...liste].sort((a, b) => rang(a) - rang(b) || normaliserAngle(a.yaw) - normaliserAngle(b.yaw));
        this.marqueurs = tries.map((marqueur) => {
            const bouton = document.createElement('button');
            bouton.type = 'button';
            bouton.className = ['marqueur', `marqueur--${marqueur.type}`, ...(marqueur.classes || [])].join(' ');
            bouton.setAttribute('aria-label', marqueur.libelle);
            if (marqueur.etiquette) {
                const etiquette = document.createElement('span');
                etiquette.className = 'marqueur__etiquette';
                etiquette.setAttribute('aria-hidden', 'true');
                etiquette.textContent = marqueur.etiquette;
                bouton.append(etiquette);
            }
            bouton.addEventListener('click', (evenement) => {
                if (typeof this.options.surMarqueur === 'function') {
                    this.options.surMarqueur(marqueur, evenement);
                }
            });
            // Au clavier, le marqueur qui reçoit le focus est amené dans le champ de vision.
            bouton.addEventListener('focus', () => {
                if (bouton.matches(':focus-visible')) {
                    this.amenerDansLeChamp(marqueur);
                }
            });
            this.calque.append(bouton);

            return { donnees: marqueur, element: bouton };
        });
        if (this.brouillon) {
            this.calque.append(this.brouillon.element);
        }
        this.demanderRendu();
    }

    /** Marqueur provisoire (point en cours de placement), ou null pour l'effacer. */
    definirBrouillon(position, libelle = 'Point placé ici') {
        if (this.brouillon) {
            this.brouillon.element.remove();
            this.brouillon = null;
        }
        if (!position || !this.estWebGL) {
            return;
        }
        const element = document.createElement('span');
        element.className = 'marqueur marqueur--info marqueur--brouillon';
        element.setAttribute('aria-hidden', 'true');
        const etiquette = document.createElement('span');
        etiquette.className = 'marqueur__etiquette';
        etiquette.textContent = libelle;
        element.append(etiquette);
        this.calque.append(element);
        this.brouillon = { donnees: { yaw: position.yaw, pitch: position.pitch }, element };
        this.demanderRendu();
    }

    /**
     * Vue de départ qui montre au moins une flèche de déplacement. Sur un téléphone tenu
     * verticalement, le champ horizontal est étroit : si aucune flèche n'est visible depuis la vue
     * demandée, la vue pivote juste assez pour faire entrer la plus proche dans le champ, avec une
     * marge pour son étiquette. Le bouton « Recentrer » ramène ensuite à cette vue.
     *
     * @param {{yaw: number, pitch: number, fov: number}} vue
     * @param {Array<{type: string, yaw: number}>|null} marqueurs
     * @returns {{yaw: number, pitch: number, fov: number}}
     */
    vueAvecUneFleche(vue, marqueurs) {
        const largeur = this.toile.clientWidth;
        const hauteur = this.toile.clientHeight;
        const fleches = (marqueurs || []).filter((m) => m.type === 'lien' && Number.isFinite(m.yaw));
        if (fleches.length === 0 || largeur === 0 || hauteur === 0) {
            return vue;
        }
        const demiChamp = Math.atan(Math.tan((limiter(vue.fov, FOV_MIN, FOV_MAX) * DEG) / 2) * (largeur / hauteur));
        const limite = demiChamp * 0.45;
        let plusProche = null;
        for (const fleche of fleches) {
            const ecart = ecartAngle(fleche.yaw, vue.yaw);
            if (Math.abs(ecart) <= limite) {
                return vue;
            }
            if (plusProche === null || Math.abs(ecart) < Math.abs(plusProche)) {
                plusProche = ecart;
            }
        }

        return { ...vue, yaw: normaliserAngle(vue.yaw + plusProche - Math.sign(plusProche) * limite) };
    }

    amenerDansLeChamp(marqueur) {
        const ecran = this.projeter(marqueur.yaw, marqueur.pitch);
        const largeur = this.toile.clientWidth;
        const hauteur = this.toile.clientHeight;
        const centre = ecran && ecran.x > largeur * 0.15 && ecran.x < largeur * 0.85 && ecran.y > hauteur * 0.15 && ecran.y < hauteur * 0.85;
        if (!centre) {
            this.regarder(marqueur.yaw, limiter(marqueur.pitch, -0.6, 0.6), { duree: 450 });
        }
    }

    /** Position à l'écran (pixels CSS) d'une direction, ou null si elle est derrière la caméra. */
    projeter(yaw, pitch) {
        const dx = Math.sin(yaw) * Math.cos(pitch);
        const dy = Math.sin(pitch);
        const dz = -Math.cos(yaw) * Math.cos(pitch);
        const cy = Math.cos(this.yaw);
        const sy = Math.sin(this.yaw);
        const x1 = cy * dx + sy * dz;
        const z1 = -sy * dx + cy * dz;
        const cp = Math.cos(-this.pitch);
        const sp = Math.sin(-this.pitch);
        const y2 = cp * dy - sp * z1;
        const z2 = sp * dy + cp * z1;
        if (z2 > -0.02) {
            return null;
        }
        const largeur = this.toile.clientWidth;
        const hauteur = this.toile.clientHeight;
        const k = (hauteur / 2) / Math.tan((this.fov * DEG) / 2);

        return { x: largeur / 2 + (x1 / -z2) * k, y: hauteur / 2 - (y2 / -z2) * k };
    }

    /** Direction { yaw, pitch } visée par un point de l'écran (pixels CSS relatifs à la vue). */
    depuisEcran(x, y) {
        const largeur = this.toile.clientWidth;
        const hauteur = this.toile.clientHeight;
        const k = (hauteur / 2) / Math.tan((this.fov * DEG) / 2);
        const x2 = (x - largeur / 2) / k;
        const y2 = -(y - hauteur / 2) / k;
        const z2 = -1;
        const cp = Math.cos(this.pitch);
        const sp = Math.sin(this.pitch);
        const y1 = cp * y2 - sp * z2;
        const z1 = sp * y2 + cp * z2;
        const cy = Math.cos(this.yaw);
        const sy = Math.sin(this.yaw);
        const dx = cy * x2 - sy * z1;
        const dz = sy * x2 + cy * z1;

        return { yaw: Math.atan2(dx, -dz), pitch: Math.atan2(y1, Math.hypot(dx, dz)) };
    }

    placerMarqueurs() {
        const largeur = this.toile.clientWidth;
        const hauteur = this.toile.clientHeight;
        const marge = 48;
        const liste = this.brouillon ? [...this.marqueurs, this.brouillon] : this.marqueurs;
        for (const marqueur of liste) {
            const ecran = this.projeter(marqueur.donnees.yaw, marqueur.donnees.pitch);
            const visible = ecran !== null && ecran.x > -marge && ecran.x < largeur + marge && ecran.y > -marge && ecran.y < hauteur + marge;
            if (visible) {
                marqueur.element.style.transform = `translate3d(${ecran.x.toFixed(1)}px, ${ecran.y.toFixed(1)}px, 0)`;
            }
            marqueur.element.classList.toggle('est-hors-champ', !visible);
        }
    }

    /* ---------- Effet « avancer » vers le lieu suivant ---------- */

    /**
     * Au clic sur une flèche : la vue pivote vers elle et zoome, comme si on avançait.
     * À appeler AVANT de demander le lieu suivant : l'animation masque le temps de chargement.
     * Le prochain appel à charger() enchaîne ensuite avec un fondu vers le nouveau panorama.
     *
     * @returns {boolean} false si l'effet n'est pas joué (pas de WebGL, gyroscope, animations réduites)
     */
    avancerVers(yaw, pitch = 0) {
        if (!this.estWebGL || !this.texture || this.gyro || mouvementReduit()) {
            return false;
        }
        const fovAvant = this.avancee ? this.avancee.fovAvant : this.fov;
        this.interrompreAnimations();
        this.calque.classList.add('est-masque');
        this.regarder(yaw, pitch, { fov: Math.min(this.fov, FOV_AVANCEE), duree: DUREE_AVANCEE });
        this.avancee = {
            fovAvant,
            promesse: new Promise((resoudre) => window.setTimeout(resoudre, DUREE_AVANCEE)),
        };

        return true;
    }

    /** Le lieu suivant n'a pas pu être chargé : on revient au champ de départ et on réaffiche les flèches. */
    annulerAvancee() {
        if (!this.avancee) {
            return;
        }
        const { fovAvant } = this.avancee;
        this.avancee = null;
        this.calque.classList.remove('est-masque');
        this.regarder(this.yaw, this.pitch, { fov: fovAvant, duree: 250 });
    }

    /** Fin du fondu : libère l'ancienne photo de la carte graphique et réaffiche les marqueurs. */
    terminerFondu() {
        if (this.ancienne) {
            if (this.gl && !this.gl.isContextLost()) {
                this.gl.deleteTexture(this.ancienne.texture);
            }
            this.ancienne = null;
        }
        if (this.fondu) {
            this.fondu = null;
            this.calque.classList.remove('est-masque');
        }
    }

    /* ---------- Vue : orientation et zoom ---------- */

    appliquerVue({ yaw = this.yaw, pitch = this.pitch, fov = this.fov }) {
        this.yaw = normaliserAngle(yaw);
        this.pitch = limiter(pitch, -PITCH_MAX, PITCH_MAX);
        this.fov = limiter(fov, FOV_MIN, FOV_MAX);
    }

    /** Oriente la vue (en douceur, sauf si l'utilisateur limite les animations). */
    regarder(yaw, pitch, { fov = this.fov, duree = 500 } = {}) {
        const cible = {
            yaw: this.yaw + ecartAngle(yaw, this.yaw),
            pitch: limiter(pitch, -PITCH_MAX, PITCH_MAX),
            fov: limiter(fov, FOV_MIN, FOV_MAX),
        };
        if (this.gyro) {
            // Le capteur pilote l'orientation : on décale simplement sa référence horizontale.
            if (this.gyro.decalage !== null) {
                this.gyro.decalage += ecartAngle(cible.yaw, this.yaw);
            }
            this.transition = null;
            this.appliquerVue({ yaw: cible.yaw, fov: cible.fov });
            this.demanderRendu();

            return;
        }
        if (mouvementReduit() || duree <= 0) {
            this.transition = null;
            this.appliquerVue(cible);
        } else {
            this.transition = { depart: { yaw: this.yaw, pitch: this.pitch, fov: this.fov }, cible, debut: performance.now(), duree };
        }
        this.demanderRendu();
    }

    zoomer(delta) {
        const fov = limiter(this.fov + delta, FOV_MIN, FOV_MAX);
        if (fov === this.fov) {
            annoncer(delta < 0 ? 'Zoom maximal atteint.' : 'Zoom minimal atteint.');

            return;
        }
        this.regarder(this.yaw, this.pitch, { fov, duree: 220 });
    }

    recentrer() {
        this.regarder(this.vueInitiale.yaw, this.vueInitiale.pitch, { fov: this.vueInitiale.fov, duree: 600 });
    }

    tourner(deltaYaw, deltaPitch) {
        if (this.gyro) {
            if (this.gyro.decalage !== null) {
                this.gyro.decalage += deltaYaw;
            }
            this.appliquerVue({ yaw: this.yaw + deltaYaw });
        } else {
            this.appliquerVue({ yaw: this.yaw + deltaYaw, pitch: this.pitch + deltaPitch });
        }
    }

    interrompreAnimations() {
        this.transition = null;
        this.vitesse = { yaw: 0, pitch: 0 };
        if (this.rotationAuto) {
            this.definirRotationAuto(false);
        }
    }

    get vue() {
        return { yaw: this.yaw, pitch: this.pitch, fov: this.fov };
    }

    /* ---------- Boucle de rendu (à la demande) ---------- */

    demanderRendu() {
        if (this.estWebGL && !this.rafId) {
            this.rafId = window.requestAnimationFrame((instant) => this.boucle(instant));
        }
    }

    boucle(instant) {
        this.rafId = 0;
        const dt = this.dernierInstant ? Math.min(64, instant - this.dernierInstant) : 16;
        this.dernierInstant = instant;
        const enMouvement = this.animer(dt, instant);
        this.dessiner();
        this.placerMarqueurs();
        if (typeof this.options.surVue === 'function') {
            this.options.surVue(this.vue);
        }
        if (enMouvement && this.visibleEcran && document.visibilityState === 'visible') {
            this.demanderRendu();
        } else {
            this.dernierInstant = 0;
        }
    }

    animer(dt, instant) {
        let enMouvement = false;
        if (this.fondu && this.ancienne) {
            const fondu = this.fondu;
            const t = limiter((instant - fondu.debut) / fondu.duree, 0, 1);
            const lisse = 1 - (1 - t) ** 3;
            // Nouveau lieu : s'élargit jusqu'au champ normal.
            this.appliquerVue({ fov: fondu.fovDepart + (fondu.fovCible - fondu.fovDepart) * lisse });
            // Ancien lieu : continue d'avancer (zoom) en s'effaçant.
            this.ancienne.fov = this.ancienne.fovDepart + (FOV_MIN - 5 - this.ancienne.fovDepart) * lisse;
            fondu.opacite = 1 - t;
            if (t >= 1) {
                this.terminerFondu();
                this.verifierQualite();
            }
            enMouvement = true;
        }
        if (this.transition) {
            const t = limiter((instant - this.transition.debut) / this.transition.duree, 0, 1);
            const lisse = 1 - (1 - t) ** 3;
            const { depart, cible } = this.transition;
            this.appliquerVue({
                yaw: depart.yaw + (cible.yaw - depart.yaw) * lisse,
                pitch: depart.pitch + (cible.pitch - depart.pitch) * lisse,
                fov: depart.fov + (cible.fov - depart.fov) * lisse,
            });
            if (t >= 1) {
                this.transition = null;
                this.verifierQualite();
            }
            enMouvement = true;
        }
        if (this.touches.size > 0) {
            const pas = VITESSE_CLAVIER * dt * (this.toucheRapide ? 3 : 1);
            const horizontal = (this.touches.has('ArrowRight') ? 1 : 0) - (this.touches.has('ArrowLeft') ? 1 : 0);
            const vertical = (this.touches.has('ArrowUp') ? 1 : 0) - (this.touches.has('ArrowDown') ? 1 : 0);
            this.tourner(horizontal * pas, vertical * pas);
            enMouvement = true;
        }
        if (this.vitesse.yaw !== 0 || this.vitesse.pitch !== 0) {
            this.tourner(this.vitesse.yaw * dt, this.vitesse.pitch * dt);
            const amortissement = 0.94 ** (dt / 16);
            this.vitesse.yaw *= amortissement;
            this.vitesse.pitch *= amortissement;
            if (Math.abs(this.vitesse.yaw) < 0.00002 && Math.abs(this.vitesse.pitch) < 0.00002) {
                this.vitesse = { yaw: 0, pitch: 0 };
            }
            enMouvement = true;
        }
        if (this.rotationAuto && this.pointeurs.size === 0 && !this.choix && !this.gyro) {
            this.tourner(VITESSE_ROTATION_AUTO * dt, 0);
            enMouvement = true;
        }

        return enMouvement;
    }

    ajusterTaille() {
        const ratio = Math.min(window.devicePixelRatio || 1, 2);
        const largeur = Math.max(1, Math.round(this.toile.clientWidth * ratio));
        const hauteur = Math.max(1, Math.round(this.toile.clientHeight * ratio));
        if (this.toile.width !== largeur || this.toile.height !== hauteur) {
            this.toile.width = largeur;
            this.toile.height = hauteur;
        }
    }

    dessiner() {
        const gl = this.gl;
        if (!gl || gl.isContextLost()) {
            return;
        }
        this.ajusterTaille();
        gl.viewport(0, 0, this.toile.width, this.toile.height);
        gl.clear(gl.COLOR_BUFFER_BIT);
        if (!this.texture) {
            return;
        }
        gl.useProgram(this.programme);
        gl.bindBuffer(gl.ARRAY_BUFFER, this.tamponPositions);
        gl.enableVertexAttribArray(this.attributPosition);
        gl.vertexAttribPointer(this.attributPosition, 3, gl.FLOAT, false, 0, 0);
        gl.bindBuffer(gl.ARRAY_BUFFER, this.tamponUvs);
        gl.enableVertexAttribArray(this.attributUv);
        gl.vertexAttribPointer(this.attributUv, 2, gl.FLOAT, false, 0, 0);
        gl.bindBuffer(gl.ELEMENT_ARRAY_BUFFER, this.tamponIndices);
        gl.activeTexture(gl.TEXTURE0);
        gl.uniform1i(this.uniformeTexture, 0);

        this.dessinerSphere(this.texture, this.yaw, this.pitch, this.fov, 1);
        if (this.ancienne && this.fondu) {
            // Pendant le fondu, l'ancien lieu est dessiné par-dessus, de plus en plus transparent.
            gl.enable(gl.BLEND);
            gl.blendFunc(gl.SRC_ALPHA, gl.ONE_MINUS_SRC_ALPHA);
            this.dessinerSphere(this.ancienne.texture, this.ancienne.yaw, this.ancienne.pitch, this.ancienne.fov, this.fondu.opacite);
            gl.disable(gl.BLEND);
        }
    }

    /** Dessine un panorama vu depuis l'orientation donnée. */
    dessinerSphere(texture, yaw, pitch, fov, opacite) {
        const gl = this.gl;
        const rapport = this.toile.width / this.toile.height;
        const vue = multiplier(rotationX(-pitch), rotationY(yaw));
        const matrice = multiplier(perspective(fov * DEG, rapport, 0.1, 10), vue);
        gl.uniformMatrix4fv(this.uniformeMatrice, false, matrice);
        gl.uniform1f(this.uniformeOpacite, opacite);
        gl.bindTexture(gl.TEXTURE_2D, texture);
        gl.drawElements(gl.TRIANGLES, this.nombreIndices, gl.UNSIGNED_SHORT, 0);
    }

    /* ---------- Souris, doigts, molette ---------- */

    surPointeurBas(evenement) {
        if (evenement.pointerType === 'mouse' && evenement.button !== 0) {
            return;
        }
        this.toile.setPointerCapture(evenement.pointerId);
        const maintenant = performance.now();
        this.pointeurs.set(evenement.pointerId, {
            x: evenement.clientX,
            y: evenement.clientY,
            x0: evenement.clientX,
            y0: evenement.clientY,
            instant: maintenant,
        });
        this.interrompreAnimations();
        if (this.pointeurs.size === 2) {
            this.pincement = { distance: this.distancePointeurs(), fov: this.fov };
        }
        if (document.activeElement !== this.toile) {
            this.toile.focus({ preventScroll: true });
        }
    }

    distancePointeurs() {
        const [a, b] = [...this.pointeurs.values()];

        return a && b ? Math.hypot(a.x - b.x, a.y - b.y) : 0;
    }

    surPointeurDeplace(evenement) {
        const pointeur = this.pointeurs.get(evenement.pointerId);
        if (!pointeur) {
            return;
        }
        if (this.pointeurs.size === 1) {
            const dx = evenement.clientX - pointeur.x;
            const dy = evenement.clientY - pointeur.y;
            const radiansParPixel = (this.fov * DEG) / Math.max(1, this.toile.clientHeight);
            const deltaYaw = -dx * radiansParPixel;
            const deltaPitch = dy * radiansParPixel;
            this.tourner(deltaYaw, deltaPitch);
            const maintenant = performance.now();
            const dt = Math.max(1, maintenant - pointeur.instant);
            this.vitesseGlisse = {
                yaw: 0.8 * (deltaYaw / dt) + 0.2 * (this.vitesseGlisse ? this.vitesseGlisse.yaw : 0),
                pitch: 0.8 * (deltaPitch / dt) + 0.2 * (this.vitesseGlisse ? this.vitesseGlisse.pitch : 0),
            };
            pointeur.instant = maintenant;
        }
        pointeur.x = evenement.clientX;
        pointeur.y = evenement.clientY;
        if (this.pointeurs.size === 2 && this.pincement && this.pincement.distance > 0) {
            this.appliquerVue({ fov: this.pincement.fov * (this.pincement.distance / Math.max(1, this.distancePointeurs())) });
        }
        this.demanderRendu();
    }

    surPointeurHaut(evenement, annule = false) {
        const pointeur = this.pointeurs.get(evenement.pointerId);
        this.pointeurs.delete(evenement.pointerId);
        if (this.pointeurs.size < 2) {
            this.pincement = null;
        }
        if (!pointeur || annule) {
            return;
        }
        const deplacement = Math.hypot(evenement.clientX - pointeur.x0, evenement.clientY - pointeur.y0);
        if (this.choix && this.pointeurs.size === 0 && deplacement < 6) {
            const rect = this.toile.getBoundingClientRect();
            this.choisir(this.depuisEcran(evenement.clientX - rect.left, evenement.clientY - rect.top));

            return;
        }
        // Inertie après un glissé rapide (jamais si l'utilisateur limite les animations).
        const recent = performance.now() - pointeur.instant < 60;
        if (this.pointeurs.size === 0 && recent && this.vitesseGlisse && !mouvementReduit() && deplacement > 6) {
            this.vitesse = {
                yaw: limiter(this.vitesseGlisse.yaw, -0.006, 0.006),
                pitch: this.gyro ? 0 : limiter(this.vitesseGlisse.pitch, -0.004, 0.004),
            };
            this.demanderRendu();
        }
        this.vitesseGlisse = null;
        this.verifierQualite();
    }

    surMolette(evenement) {
        // La molette fait défiler la page, sauf si la vue a le focus, est en plein écran ou avec Ctrl.
        const actif = evenement.ctrlKey || this.estPleinEcran() || document.activeElement === this.toile;
        if (!actif) {
            this.afficherIndice('Pour zoomer : clique d’abord dans la vue, ou maintiens Ctrl avec la molette.');

            return;
        }
        evenement.preventDefault();
        this.interrompreAnimations();
        const delta = evenement.deltaMode === 1 ? evenement.deltaY * 16 : evenement.deltaY;
        this.appliquerVue({ fov: this.fov * Math.exp(delta * 0.0012) });
        this.demanderRendu();
        window.clearTimeout(this.minuterieHd);
        this.minuterieHd = window.setTimeout(() => this.verifierQualite(), 250);
    }

    afficherIndice(texte) {
        if (this.indice) {
            return;
        }
        this.indice = document.createElement('p');
        this.indice.className = 'visionneuse__consigne';
        this.indice.setAttribute('aria-hidden', 'true');
        this.indice.textContent = texte;
        this.cadre.append(this.indice);
        window.setTimeout(() => {
            this.indice.remove();
            this.indice = null;
        }, 1800);
    }

    /* ---------- Clavier ---------- */

    surToucheBas(evenement) {
        if (evenement.target !== this.toile || evenement.altKey || evenement.metaKey) {
            return;
        }
        const touche = evenement.key;
        if (['ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown'].includes(touche)) {
            evenement.preventDefault();
            this.transition = null;
            this.vitesse = { yaw: 0, pitch: 0 };
            if (this.rotationAuto) {
                this.definirRotationAuto(false);
            }
            this.toucheRapide = evenement.shiftKey;
            if (!evenement.repeat) {
                const pas = PAS_CLAVIER * (evenement.shiftKey ? 3 : 1);
                const horizontal = touche === 'ArrowRight' ? 1 : touche === 'ArrowLeft' ? -1 : 0;
                const vertical = touche === 'ArrowUp' ? 1 : touche === 'ArrowDown' ? -1 : 0;
                this.tourner(horizontal * pas, vertical * pas);
            }
            this.touches.add(touche);
            this.demanderRendu();
        } else if (touche === '+' || touche === '=' || touche === 'Add') {
            evenement.preventDefault();
            this.zoomer(-10);
        } else if (touche === '-' || touche === '_' || touche === 'Subtract') {
            evenement.preventDefault();
            this.zoomer(10);
        } else if (touche === '0' || touche === 'Home') {
            evenement.preventDefault();
            this.recentrer();
        } else if ((touche === 'Enter' || touche === ' ') && this.choix) {
            evenement.preventDefault();
            this.choisir({ yaw: this.yaw, pitch: this.pitch });
        }
    }

    surToucheHaut(evenement) {
        this.touches.delete(evenement.key);
        if (this.touches.size === 0) {
            this.verifierQualite();
        }
    }

    /* ---------- Rotation automatique ---------- */

    definirRotationAuto(actif) {
        this.rotationAuto = Boolean(actif) && !mouvementReduit();
        if (this.boutons.rotation) {
            this.boutons.rotation.setAttribute('aria-pressed', String(this.rotationAuto));
        }
        if (this.rotationAuto) {
            this.demanderRendu();
        }
    }

    /* ---------- Plein écran ---------- */

    estPleinEcran() {
        return this.pleinEcranSimule
            || document.fullscreenElement === this.cadre
            || document.webkitFullscreenElement === this.cadre;
    }

    async basculerPleinEcran() {
        if (this.estPleinEcran()) {
            await this.quitterPleinEcran();

            return;
        }
        const demande = this.cadre.requestFullscreen || this.cadre.webkitRequestFullscreen;
        if (demande) {
            try {
                await demande.call(this.cadre, { navigationUI: 'hide' });

                return;
            } catch {
                // refusé (iframe, réglage) : repli sur le plein écran simulé en CSS
            }
        }
        this.pleinEcranSimule = true;
        this.cadre.classList.add('est-plein-ecran');
        document.documentElement.classList.add('a-plein-ecran');
        this.apresChangementPleinEcran();
    }

    async quitterPleinEcran() {
        if (this.pleinEcranSimule) {
            this.pleinEcranSimule = false;
            this.cadre.classList.remove('est-plein-ecran');
            document.documentElement.classList.remove('a-plein-ecran');
            this.apresChangementPleinEcran();

            return;
        }
        const sortie = document.exitFullscreen || document.webkitExitFullscreen;
        if (sortie && (document.fullscreenElement || document.webkitFullscreenElement)) {
            try {
                await sortie.call(document);
            } catch {
                // déjà sorti
            }
        }
    }

    apresChangementPleinEcran() {
        const actif = this.estPleinEcran();
        const bouton = this.boutons.pleinEcran;
        if (bouton) {
            bouton.setAttribute('aria-pressed', String(actif));
            const libelle = actif ? 'Quitter le plein écran' : 'Plein écran';
            const texte = bouton.querySelector('.visuellement-cache');
            if (texte) {
                texte.textContent = libelle;
            }
            bouton.title = libelle;
            changerIcone(bouton, actif ? 'quitter-plein-ecran' : 'plein-ecran');
        }
        if (actif) {
            this.toile.focus({ preventScroll: true });
        }
        if (typeof this.options.surPleinEcran === 'function') {
            this.options.surPleinEcran(actif);
        }
        this.demanderRendu();
        this.verifierQualite();
    }

    /* ---------- Gyroscope ---------- */

    static gyroscopePossible() {
        return 'DeviceOrientationEvent' in window && window.matchMedia('(pointer: coarse)').matches;
    }

    /** Active l'orientation par le capteur du téléphone (autorisation demandée sur iOS). */
    async activerGyroscope() {
        if (!Viewer360.gyroscopePossible()) {
            throw new Error('Gyroscope non disponible sur cet appareil.');
        }
        if (typeof DeviceOrientationEvent.requestPermission === 'function') {
            const reponse = await DeviceOrientationEvent.requestPermission();
            if (reponse !== 'granted') {
                throw new Error('Accès aux capteurs de mouvement refusé.');
            }
        }
        this.interrompreAnimations();

        return new Promise((resoudre, rejeter) => {
            const gyro = { decalage: null, recu: false };
            gyro.ecouteur = (evenement) => {
                if (evenement.alpha === null || evenement.beta === null || evenement.gamma === null) {
                    return;
                }
                if (!gyro.recu) {
                    gyro.recu = true;
                    window.clearTimeout(gyro.minuterie);
                    resoudre();
                }
                this.surOrientation(evenement);
            };
            gyro.minuterie = window.setTimeout(() => {
                if (!gyro.recu) {
                    this.desactiverGyroscope();
                    rejeter(new Error('Aucun capteur de mouvement détecté.'));
                }
            }, 1500);
            this.gyro = gyro;
            window.addEventListener('deviceorientation', gyro.ecouteur);
        });
    }

    desactiverGyroscope() {
        if (!this.gyro) {
            return;
        }
        window.removeEventListener('deviceorientation', this.gyro.ecouteur);
        window.clearTimeout(this.gyro.minuterie);
        this.gyro = null;
        if (this.boutons.gyroscope) {
            this.boutons.gyroscope.setAttribute('aria-pressed', 'false');
        }
    }

    /** Direction visée par le dos du téléphone (repère terrestre : x est, y nord, z haut). */
    surOrientation(evenement) {
        const a = evenement.alpha * DEG;
        const b = evenement.beta * DEG;
        const g = evenement.gamma * DEG;
        const ca = Math.cos(a);
        const sa = Math.sin(a);
        const cb = Math.cos(b);
        const sb = Math.sin(b);
        const cg = Math.cos(g);
        const sg = Math.sin(g);
        const fx = -ca * sg - sa * sb * cg;
        const fy = -sa * sg + ca * sb * cg;
        const fz = -cb * cg;
        const cap = Math.atan2(fx, fy);
        const pitch = Math.asin(limiter(fz, -1, 1));
        if (this.gyro.decalage === null) {
            this.gyro.decalage = ecartAngle(this.yaw, cap);
        }
        this.appliquerVue({ yaw: cap + this.gyro.decalage, pitch });
        this.demanderRendu();
    }

    /* ---------- Mode placement : choisir une direction sur la photo ---------- */

    /**
     * @param {{consigne?: string, surChoix: (position: {yaw: number, pitch: number}) => void, surAnnulation?: () => void}} options
     */
    activerChoix({ consigne = 'Clique sur la photo à l’endroit voulu, ou vise avec les flèches puis appuie sur Entrée.', surChoix, surAnnulation = null }) {
        if (!this.estWebGL) {
            return false;
        }
        this.desactiverChoix();
        this.interrompreAnimations();
        this.choix = { surChoix, surAnnulation };
        this.cadre.classList.add('est-en-choix');
        const reticule = document.createElement('span');
        reticule.className = 'visionneuse__reticule';
        reticule.setAttribute('aria-hidden', 'true');
        const bulle = document.createElement('div');
        bulle.className = 'visionneuse__consigne';
        const texte = document.createElement('p');
        texte.textContent = consigne;
        const annuler = document.createElement('button');
        annuler.type = 'button';
        annuler.className = 'bouton bouton--petit';
        annuler.textContent = 'Annuler le placement';
        annuler.addEventListener('click', () => this.annulerChoix());
        bulle.append(texte, annuler);
        this.cadre.append(reticule, bulle);
        this.elementsChoix = [reticule, bulle];
        this.toile.focus({ preventScroll: true });
        annoncer(consigne);

        return true;
    }

    choisir(position) {
        const choix = this.choix;
        this.desactiverChoix();
        if (choix && typeof choix.surChoix === 'function') {
            choix.surChoix({
                yaw: Math.round(normaliserAngle(position.yaw) * 1000) / 1000,
                pitch: Math.round(limiter(position.pitch, -Math.PI / 2, Math.PI / 2) * 1000) / 1000,
            });
        }
    }

    annulerChoix() {
        const choix = this.choix;
        this.desactiverChoix();
        if (choix && typeof choix.surAnnulation === 'function') {
            choix.surAnnulation();
        }
    }

    desactiverChoix() {
        this.choix = null;
        this.cadre.classList.remove('est-en-choix');
        (this.elementsChoix || []).forEach((element) => element.remove());
        this.elementsChoix = null;
    }

    /* ---------- Barre de commandes ---------- */

    /**
     * Relie une barre de boutons [data-commande] à la visionneuse.
     * @param {HTMLElement} barre
     * @param {{surErreur?: (message: string) => void}} [options]
     */
    lierCommandes(barre, { surErreur = null } = {}) {
        if (!barre || !this.estWebGL) {
            return;
        }
        const bouton = (nom) => barre.querySelector(`[data-commande="${nom}"]`);
        this.boutons = {
            zoomPlus: bouton('zoom-plus'),
            zoomMoins: bouton('zoom-moins'),
            recentrer: bouton('recentrer'),
            rotation: bouton('rotation'),
            gyroscope: bouton('gyroscope'),
            pleinEcran: bouton('plein-ecran'),
        };
        for (const element of Object.values(this.boutons)) {
            const texte = element ? element.querySelector('.visuellement-cache') : null;
            if (texte) {
                element.title = texte.textContent.trim();
            }
        }
        const signal = this.abandon.signal;
        const { zoomPlus, zoomMoins, recentrer, rotation, gyroscope, pleinEcran } = this.boutons;
        zoomPlus?.addEventListener('click', () => this.zoomer(-10), { signal });
        zoomMoins?.addEventListener('click', () => this.zoomer(10), { signal });
        recentrer?.addEventListener('click', () => this.recentrer(), { signal });
        rotation?.addEventListener('click', () => this.definirRotationAuto(!this.rotationAuto), { signal });
        pleinEcran?.addEventListener('click', () => this.basculerPleinEcran(), { signal });
        gyroscope?.addEventListener('click', async () => {
            if (this.gyro) {
                this.desactiverGyroscope();
                annoncer('Orientation par le téléphone désactivée.');

                return;
            }
            try {
                gyroscope.setAttribute('aria-pressed', 'true');
                await this.activerGyroscope();
                annoncer('Orientation par le téléphone activée : bouge ton téléphone pour regarder autour de toi.');
            } catch (erreur) {
                gyroscope.setAttribute('aria-pressed', 'false');
                if (typeof surErreur === 'function') {
                    surErreur(erreur.message);
                }
            }
        }, { signal });
        this.mettreAJourCommandes();
        barre.hidden = false;
    }

    mettreAJourCommandes() {
        const { rotation, gyroscope } = this.boutons;
        if (rotation) {
            rotation.hidden = mouvementReduit();
        }
        if (gyroscope) {
            gyroscope.hidden = !Viewer360.gyroscopePossible();
        }
    }

    /* ---------- Fin de vie ---------- */

    detruire() {
        this.abandon.abort();
        window.cancelAnimationFrame(this.rafId);
        this.desactiverGyroscope();
        this.desactiverChoix();
        this.observateurTaille?.disconnect();
        this.observateurVisibilite?.disconnect();
        if (this.gl) {
            if (this.texture) {
                this.gl.deleteTexture(this.texture);
            }
            this.terminerFondu();
            const extension = this.gl.getExtension('WEBGL_lose_context');
            if (extension) {
                extension.loseContext();
            }
        }
        this.toile.remove();
        this.calque?.remove();
        if (this.repli) {
            this.repli.hidden = false;
        }
    }
}
