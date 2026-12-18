<?php
/**
 * En-tête du site : barre tricolore UCA, bloc-marque de l'État, logo UCA, nom du site, menu principal.
 *
 * @var string $page
 */
?>
    <div class="barre-tricolore" aria-hidden="true"><span></span><span></span><span></span></div>
    <header class="entete">
        <div class="entete__interieur conteneur">
            <div class="entete__marques">
<?= \App\Core\View::partial('bloc-marque', ['variante' => 'couleur']) ?>
                <a class="entete__accueil" href="<?= e(url('index.php')) ?>"<?= page_courante($page, 'accueil') ?>>
                    <img class="entete__logo" src="<?= e(asset('assets/img/logo-uca.png')) ?>" width="110" height="107" alt="Université Clermont Auvergne">
                    <span class="entete__titre">
                        <span class="entete__surtitre">Visite virtuelle</span>
                        <span class="entete__nom">IUT du Puy-en-Velay</span>
                        <span class="visuellement-cache"> — accueil</span>
                    </span>
                </a>
            </div>
            <nav class="nav-principale" id="menu-principal" aria-label="Menu principal">
                <button type="button" class="nav-principale__bascule bouton bouton--discret" aria-expanded="false" aria-controls="menu-principal-liste">
                    <?= icone('menu') ?><span class="nav-principale__libelle">Menu</span>
                </button>
                <ul class="nav-principale__liste" id="menu-principal-liste">
                    <li><a href="<?= e(url('index.php')) ?>"<?= page_courante($page, 'accueil') ?>>Accueil</a></li>
                    <li><a href="<?= e(url('index.php#personnaliser')) ?>">Commencer la visite</a></li>
                    <li><a href="<?= e(url('plan-du-site.php#lieux')) ?>"<?= page_courante($page, 'plan-du-site') ?>>Tous les lieux</a></li>
                    <li><a href="<?= e(url('contributions.php')) ?>"<?= page_courante($page, 'contributions') ?>>Questions et avis</a></li>
                </ul>
            </nav>
        </div>
    </header>
