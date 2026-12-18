<?php
/**
 * Mentions légales (loi n° 2004-575 du 21 juin 2004 pour la confiance dans l'économie numérique, art. 6).
 *
 * @var array<string, string> $legal
 * @var array<string, string> $liens
 */
?>
<article class="section texte-long" aria-labelledby="titre-mentions">
    <div class="conteneur conteneur--etroit">
        <h1 id="titre-mentions" class="titre-page">Mentions légales</h1>
        <p class="chapo">Dernière mise à jour : <?= e(format_date(new DateTimeImmutable($legal['date_maj'] ?? 'now'), false)) ?>.</p>

        <h2>Éditeur du site</h2>
        <p><?= e($legal['editeur'] ?? '') ?></p>
        <p><?= e($legal['projet'] ?? '') ?>.</p>
        <p>Contact : <?= e($legal['contact'] ?? '') ?></p>

        <h2>Direction de la publication</h2>
        <p><?= e($legal['directeur_publication'] ?? '') ?></p>

        <h2>Conception et réalisation</h2>
        <p><?= e($legal['equipe'] ?? '') ?>, dans le cadre de la SAÉ 301 « Développer des parcours utilisateur au sein d’un système d’information » du BUT Métiers du multimédia et de l’internet.</p>
        <p>Site développé sans gestionnaire de contenu ni bibliothèque externe : HTML, CSS, JavaScript et PHP écrits par l’équipe.</p>

        <h2>Hébergement</h2>
        <p><?= e($legal['hebergeur'] ?? '') ?></p>

        <h2>Propriété intellectuelle</h2>
        <p>Le logo de l’Université Clermont Auvergne et le bloc-marque de la République française sont la propriété de leurs titulaires respectifs et utilisés conformément à la charte graphique de l’UCA. Ils ne peuvent être reproduits sans autorisation.</p>
        <p>Les photographies à 360°, les textes et les plans des locaux ont été réalisés ou adaptés pour ce projet ; toute reproduction, même partielle, nécessite l’accord de l’éditeur.</p>
        <p>Les contributions publiées par les visiteurs restent sous la responsabilité de leurs auteurs ; elles sont relues avant publication selon la <a href="<?= e(url('charte.php')) ?>">charte de modération</a>.</p>

        <h2>Données personnelles</h2>
        <p>La visite est possible sans compte et sans donnée personnelle. Le détail des informations enregistrées et de vos droits figure sur la page <a href="<?= e(url('confidentialite.php')) ?>">Données personnelles et cookies</a>.</p>

        <h2>Accessibilité</h2>
        <p>Consultez la <a href="<?= e(url('accessibilite.php')) ?>">déclaration d’accessibilité</a> du site.</p>

        <h2>Liens externes</h2>
        <p>Le site propose des liens vers le <a href="<?= e($liens['iut'] ?? '#') ?>" rel="noopener">site de l’IUT</a>, le <a href="<?= e($liens['uca'] ?? '#') ?>" rel="noopener">site de l’Université Clermont Auvergne</a> et <a href="<?= e($liens['parcoursup'] ?? '#') ?>" rel="noopener">Parcoursup</a>. L’éditeur n’est pas responsable du contenu de ces sites.</p>
    </div>
</article>
