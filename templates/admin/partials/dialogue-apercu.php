<?php
/**
 * Aperçu à 360° « en contexte » : le modérateur vérifie le lieu concerné sans quitter la file.
 * La visionneuse n'est créée qu'à la première ouverture (aucun coût si le dialogue n'est pas utilisé).
 */
?>
<dialog class="dialogue dialogue--apercu" id="dialogue-apercu" aria-labelledby="titre-apercu">
    <div class="dialogue__entete">
        <h2 id="titre-apercu"><?= icone('vue-360') ?><span data-apercu-titre>Vue à 360°</span></h2>
        <button type="button" class="bouton-icone" data-fermer-dialogue><?= icone('fermer') ?><span class="visuellement-cache">Fermer l’aperçu</span></button>
    </div>
    <div class="dialogue__corps">
        <div class="visionneuse">
            <div class="visionneuse__cadre" data-apercu-cadre>
                <div class="visionneuse__repli" data-visionneuse-repli></div>
                <div class="visionneuse__commandes" role="toolbar" aria-label="Commandes de l’aperçu à 360°" data-commandes hidden>
                    <button type="button" class="bouton-icone" data-commande="zoom-plus"><?= icone('plus') ?><span class="visuellement-cache">Zoomer</span></button>
                    <button type="button" class="bouton-icone" data-commande="zoom-moins"><?= icone('moins') ?><span class="visuellement-cache">Dézoomer</span></button>
                    <button type="button" class="bouton-icone" data-commande="recentrer"><?= icone('recentrer') ?><span class="visuellement-cache">Recentrer la vue</span></button>
                    <button type="button" class="bouton-icone" data-commande="plein-ecran" aria-pressed="false"><?= icone('plein-ecran') ?><span class="visuellement-cache">Plein écran</span></button>
                </div>
            </div>
            <p class="visionneuse__aide" id="aide-apercu"><?= icone('info') ?><span>Faites glisser ou utilisez les flèches du clavier pour regarder autour. Les flèches de la vue mènent aux lieux voisins.</span></p>
        </div>
        <p class="dialogue__note" data-apercu-note hidden></p>
    </div>
    <div class="dialogue__actions">
        <a class="bouton" href="#" data-apercu-lien target="_blank" rel="noopener"><?= icone('lien-externe') ?>Ouvrir la page du lieu<span class="visuellement-cache"> (nouvel onglet)</span></a>
        <button type="button" class="bouton bouton--principal" data-fermer-dialogue>Fermer</button>
    </div>
</dialog>
