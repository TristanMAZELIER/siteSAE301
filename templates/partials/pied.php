<?php
/**
 * Pied de page : vague UCA (bandeau courbe), marques, liens légaux et d'accessibilité.
 *
 * @var string $page
 */

use App\Core\Config;
?>
    <footer class="pied" id="pied-de-page">
<?= \App\Core\View::partial('vague') ?>
        <div class="pied__fond">
            <div class="pied__interieur conteneur">
                <div class="pied__marques">
<?= \App\Core\View::partial('bloc-marque', ['variante' => 'blanc']) ?>
                    <img class="pied__logo" src="<?= e(asset('assets/img/logo-uca-blanc.png')) ?>" width="96" height="93" alt="Université Clermont Auvergne" loading="lazy">
                </div>
                <div class="pied__texte">
                    <p class="pied__projet">
                        <strong>Visite virtuelle de l’IUT Clermont Auvergne — site du Puy-en-Velay.</strong><br>
                        Projet pédagogique SAÉ 301 réalisé par des étudiants de BUT MMI.
                    </p>
                    <p class="pied__info">Aucune publicité, aucun traceur : les statistiques de visite sont anonymes et calculées sur notre serveur.</p>
                </div>
                <nav class="pied__nav" aria-label="Informations légales et accessibilité">
                    <ul>
                        <li><a href="<?= e(url('accessibilite.php')) ?>"<?= page_courante($page, 'accessibilite') ?>>Accessibilité : partiellement conforme</a></li>
                        <li><a href="<?= e(url('mentions-legales.php')) ?>"<?= page_courante($page, 'mentions') ?>>Mentions légales</a></li>
                        <li><a href="<?= e(url('confidentialite.php')) ?>"<?= page_courante($page, 'confidentialite') ?>>Données personnelles</a></li>
                        <li><a href="<?= e(url('charte.php')) ?>"<?= page_courante($page, 'charte') ?>>Charte de modération</a></li>
                        <li><a href="<?= e(url('plan-du-site.php')) ?>"<?= page_courante($page, 'plan-du-site') ?>>Plan du site</a></li>
                        <li><a href="<?= e((string) Config::get('liens.iut')) ?>" rel="noopener">Site de l’IUT<span class="visuellement-cache"> (site externe)</span></a></li>
                    </ul>
                </nav>
            </div>
        </div>
    </footer>
