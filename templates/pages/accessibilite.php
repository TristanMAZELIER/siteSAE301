<?php
/**
 * Déclaration d'accessibilité (modèle RGAA 4.1.2). Les résultats d'audit sont à compléter après la recette.
 *
 * @var array<string, string> $legal
 */
?>
<article class="section texte-long" aria-labelledby="titre-accessibilite">
    <div class="conteneur conteneur--etroit">
        <h1 id="titre-accessibilite" class="titre-page">Déclaration d’accessibilité</h1>
        <p class="chapo">L’IUT Clermont Auvergne s’engage à rendre ses services numériques accessibles, conformément à l’article 47 de la loi n° 2005-102 du 11 février 2005. Cette déclaration s’applique à la visite virtuelle de l’IUT du Puy-en-Velay.</p>

        <h2>État de conformité</h2>
        <p>La visite virtuelle est <strong>partiellement conforme</strong> au référentiel général d’amélioration de l’accessibilité (RGAA), version 4.1.2, au regard de l’auto-évaluation réalisée par l’équipe projet (grille de recette fournie avec le code source, <code>tests/RECETTE.md</code>). Taux de conformité et date de l’audit : [à compléter après l’audit de recette].</p>

        <h2>Ce que nous avons mis en place</h2>
        <ul>
            <li>Toute la visite est utilisable au clavier, y compris la vue à 360° (flèches pour regarder, <kbd>+</kbd> et <kbd>−</kbd> pour zoomer, <kbd>0</kbd> pour recentrer) ; des liens d’évitement mènent directement à la vue, aux déplacements et au plan.</li>
            <li>Chaque lieu dispose d’une description textuelle qui remplace la photo 360°, et tous les déplacements existent sous forme de boutons sous la vue.</li>
            <li>Les points d’intérêt sont listés en texte sous la vue ; le plan interactif est doublé d’une <a href="<?= e(url('plan-du-site.php#lieux')) ?>">liste de tous les lieux</a>.</li>
            <li>Les vidéos ne démarrent jamais seules, sont sous-titrées (WebVTT) et accompagnées d’une description texte.</li>
            <li>La rotation automatique de la vue est désactivée si ton système demande de réduire les animations.</li>
            <li>Un parcours adapté aux personnes en fauteuil roulant masque les lieux non accessibles et les escaliers.</li>
            <li>Les contrastes de couleurs respectent le niveau AA ; les couleurs des départements sont toujours accompagnées d’un texte.</li>
            <li>Les formulaires ont des étiquettes visibles, des messages d’erreur reliés aux champs et aucune limite de temps.</li>
        </ul>

        <h2>Contenus non accessibles ou limites connues</h2>
        <ul>
            <li>Les photographies à 360° elles-mêmes sont des contenus visuels : leur équivalent est la description textuelle du lieu et la liste des points d’intérêt.</li>
            <li>Les vidéos ne disposent pas encore d’audiodescription ; leur description texte en présente le contenu.</li>
            <li>Le mode gyroscope (téléphone) est une option complémentaire et n’est pas nécessaire à la visite.</li>
            <li>Les contributions des visiteurs sont publiées telles qu’écrites (après relecture) et peuvent comporter des imperfections.</li>
        </ul>

        <h2>Technologies utilisées</h2>
        <p>HTML5, CSS3, JavaScript (WebGL pour la vue à 360°, avec une image fixe de remplacement si WebGL est indisponible), PHP et MySQL / MariaDB.</p>
        <p>Environnements de test : [à compléter : navigateurs et lecteurs d’écran utilisés lors de la recette, par exemple Firefox avec NVDA, Safari avec VoiceOver].</p>

        <h2>Retour d’information et contact</h2>
        <p>Si tu n’arrives pas à accéder à un contenu ou à un service, contacte-nous pour obtenir une alternative accessible : <?= e($legal['contact'] ?? '') ?>. Tu peux aussi utiliser le formulaire « Signaler un problème » présent sur chaque lieu de la visite.</p>

        <h2>Voies de recours</h2>
        <p>Si tu constates un défaut d’accessibilité qui t’empêche d’accéder à un contenu, que tu nous l’as signalé et que tu n’as pas obtenu de réponse satisfaisante, tu peux :</p>
        <ul>
            <li>écrire un message au <a href="https://formulaire.defenseurdesdroits.fr/" rel="noopener">Défenseur des droits</a> ;</li>
            <li>contacter le délégué du Défenseur des droits dans ta région ;</li>
            <li>envoyer un courrier par la poste (gratuit, ne pas mettre de timbre) : Défenseur des droits, Libre réponse 71120, 75342 Paris CEDEX 07.</li>
        </ul>
    </div>
</article>
