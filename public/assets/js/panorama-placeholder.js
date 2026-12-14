/**
 * Panorama provisoire, dessiné dans un <canvas> tant que la vraie photo à 360° n'a pas été prise.
 *
 * L'image est équirectangulaire (rapport 2:1, comme une vraie photo sphérique) : ciel, sol,
 * bande horizontale à la couleur du département et quadrillage pour sentir la rotation.
 * Le nom du lieu est répété quatre fois autour de l'horizon pour rester lisible dans toutes
 * les directions. Aucune image n'est téléchargée : la page reste légère (écoconception).
 */

export const COULEURS_DEPARTEMENTS = {
    chimie: '#2e7d32',
    mmi: '#c62828',
    info: '#1565c0',
    inspe: '#7b1fa2',
    commun: '#575756',
};

const POLICE = 'DIN, Calibri, "Segoe UI", Arial, sans-serif';

/** Taille de police maximale pour qu'un texte tienne dans la largeur donnée. */
function ajusterPolice(contexte, texte, taille, graisse, largeurMax) {
    let corps = taille;
    contexte.font = `${graisse} ${corps}px ${POLICE}`;
    while (corps > 14 && contexte.measureText(texte).width > largeurMax) {
        corps -= 2;
        contexte.font = `${graisse} ${corps}px ${POLICE}`;
    }

    return corps;
}

/**
 * @param {{nom?: string, departement?: string, niveau?: string}} lieu
 * @param {number} largeur largeur du panorama en pixels (puissance de deux : 1024, 2048…)
 * @returns {HTMLCanvasElement}
 */
export function dessinerPanoramaProvisoire({ nom = 'Lieu de l’IUT', departement = 'commun', niveau = '' } = {}, largeur = 2048) {
    const hauteur = largeur / 2;
    const toile = document.createElement('canvas');
    toile.width = largeur;
    toile.height = hauteur;
    const ctx = toile.getContext('2d');
    const couleur = COULEURS_DEPARTEMENTS[departement] || COULEURS_DEPARTEMENTS.commun;
    const horizon = hauteur / 2;

    // Ciel (moitié haute) et sol (moitié basse)
    const ciel = ctx.createLinearGradient(0, 0, 0, horizon);
    ciel.addColorStop(0, '#062a32');
    ciel.addColorStop(1, '#2f7380');
    ctx.fillStyle = ciel;
    ctx.fillRect(0, 0, largeur, horizon);

    const sol = ctx.createLinearGradient(0, horizon, 0, hauteur);
    sol.addColorStop(0, '#e4dfd6');
    sol.addColorStop(1, '#8f877c');
    ctx.fillStyle = sol;
    ctx.fillRect(0, horizon, largeur, hauteur - horizon);

    // Quadrillage : méridiens tous les 30°, parallèles tous les 15°
    ctx.lineWidth = Math.max(1, largeur / 1024);
    for (let i = 0; i <= 12; i += 1) {
        const x = (i * largeur) / 12;
        ctx.strokeStyle = i % 3 === 0 ? 'rgba(255, 255, 255, 0.32)' : 'rgba(255, 255, 255, 0.14)';
        ctx.beginPath();
        ctx.moveTo(x, 0);
        ctx.lineTo(x, hauteur);
        ctx.stroke();
    }
    for (let j = 1; j < 12; j += 1) {
        const y = (j * hauteur) / 12;
        ctx.strokeStyle = j < 6 ? 'rgba(255, 255, 255, 0.14)' : 'rgba(0, 0, 0, 0.12)';
        ctx.beginPath();
        ctx.moveTo(0, y);
        ctx.lineTo(largeur, y);
        ctx.stroke();
    }

    // Bande du département sur l'horizon (de -7° à +7°)
    const bande = hauteur * (14 / 180);
    ctx.fillStyle = couleur;
    ctx.fillRect(0, horizon - bande / 2, largeur, bande);
    ctx.fillStyle = 'rgba(255, 255, 255, 0.85)';
    ctx.fillRect(0, horizon - bande / 2 - 3, largeur, 3);
    ctx.fillRect(0, horizon + bande / 2, largeur, 3);

    // Textes répétés tous les 90°, centrés sur 45°, 135°, 225° et 315°
    const quart = largeur / 4;
    ctx.textAlign = 'center';
    ctx.textBaseline = 'middle';
    for (let k = 0; k < 4; k += 1) {
        const x = quart * k + quart / 2;
        ajusterPolice(ctx, nom, Math.round(hauteur * 0.042), 700, quart * 0.86);
        ctx.fillStyle = '#ffffff';
        ctx.fillText(nom, x, horizon + 1);

        const sousTitre = niveau ? `${niveau} · photo 360° à venir` : 'Photo 360° à venir';
        ajusterPolice(ctx, sousTitre, Math.round(hauteur * 0.026), 400, quart * 0.8);
        ctx.fillStyle = 'rgba(255, 255, 255, 0.92)';
        ctx.fillText(sousTitre, x, horizon - bande / 2 - hauteur * 0.035);
    }

    // Assombrissement près du nadir (bas de l'image) pour marquer le sol
    ctx.fillStyle = 'rgba(0, 0, 0, 0.16)';
    ctx.fillRect(0, hauteur - hauteur * 0.04, largeur, hauteur * 0.04);

    return toile;
}
