<?php
/**
 * Mise en page du back-office : barre tricolore, en-tête compact (bloc-marque, logo UCA, compte connecté),
 * navigation latérale avec le nombre d'éléments en attente, fil d'Ariane, messages, vague UCA en pied de page.
 *
 * @var string                                   $titre
 * @var string                                   $description
 * @var string                                   $page
 * @var string                                   $contenu
 * @var list<string>                             $scripts
 * @var list<string>                             $styles
 * @var \App\Model\Administrateur|null           $admin
 * @var array{contributions: int, signalements: int, demandes: int} $compteurs
 * @var list<array{libelle: string, url?: string}> $fil
 * @var bool                                     $sans_navigation
 * @var array<string, mixed>|null                $donnees_js
 */

use App\Core\Flash;
use App\Core\View;
use App\Model\Administrateur;

$styles = array_values(array_unique(array_merge(
    ['tokens.css', 'base.css', 'layout.css', 'components.css'],
    array_diff($styles ?? [], ['admin.css']),
    ['admin.css'],
)));
$scripts = array_values(array_unique(array_merge(['admin/admin.js'], $scripts ?? [])));
$flashs = Flash::lire();
$navigation = ($admin ?? null) instanceof Administrateur && empty($sans_navigation);
$estAdmin = $navigation && $admin->estAdmin();
$courant = static fn (string ...$pages): string => in_array($page, $pages, true) ? ' aria-current="page"' : '';
$compteur = static function (int $nombre, string $cle, string $suffixe): string {
    return '<span class="admin-nav__compteur" data-compteur="' . e($cle) . '"' . ($nombre === 0 ? ' hidden' : '') . '>'
        . '<span data-compteur-valeur>' . e($nombre) . '</span><span class="visuellement-cache"> ' . e($suffixe) . '</span></span>';
};
?><!DOCTYPE html>
<html lang="fr" class="no-js">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($titre) ?></title>
    <meta name="description" content="<?= e($description) ?>">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#006d82">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <meta name="url-base" content="<?= e(url('')) ?>">
    <link rel="icon" href="<?= e(url('favicon.svg')) ?>" type="image/svg+xml">
    <link rel="icon" href="<?= e(url('favicon.ico')) ?>" sizes="32x32">
<?php foreach ($styles as $feuille): ?>
    <link rel="stylesheet" href="<?= e(asset('assets/css/' . $feuille)) ?>">
<?php endforeach; ?>
<?php foreach ($scripts as $script): ?>
    <script type="module" src="<?= e(url('assets/js/' . $script)) ?>"></script>
<?php endforeach; ?>
</head>
<body class="admin admin--<?= e($page !== '' ? $page : 'page') ?>">
    <ul class="liens-evitement">
        <li><a href="#contenu">Aller au contenu</a></li>
<?php if ($navigation): ?>
        <li><a href="#navigation-admin">Aller au menu du back-office</a></li>
<?php endif; ?>
    </ul>

    <div class="barre-tricolore" aria-hidden="true"><span></span><span></span><span></span></div>
    <header class="admin-entete">
        <div class="admin-entete__interieur">
            <div class="admin-entete__marques">
<?= View::partial('bloc-marque', ['variante' => 'couleur']) ?>
                <img class="admin-entete__logo" src="<?= e(asset('assets/img/logo-uca.png')) ?>" width="110" height="107" alt="Université Clermont Auvergne">
                <a class="admin-entete__titre" href="<?= e(url($navigation ? 'admin/index.php' : 'admin/connexion.php')) ?>">
                    <span class="admin-entete__surtitre">Back-office</span>
                    <span class="admin-entete__nom">Visite virtuelle de l’IUT</span>
                </a>
            </div>
<?php if ($navigation): ?>
            <div class="admin-entete__compte">
                <p class="admin-entete__utilisateur">
                    <?= icone('utilisateur') ?>
                    <span><span class="visuellement-cache">Connecté·e : </span><strong><?= e($admin->getLogin()) ?></strong>
                    <span class="badge badge--info"><?= e($admin->getRole()->libelle()) ?></span></span>
                </p>
                <form class="formulaire-en-ligne" method="post" action="<?= e(url('admin/deconnexion.php')) ?>">
                    <?= csrf_field() ?>
                    <button type="submit" class="bouton bouton--petit"><?= icone('deconnexion') ?><span class="admin-entete__action">Se déconnecter</span></button>
                </form>
                <button type="button" class="bouton bouton--petit admin-entete__bascule" aria-expanded="false" aria-controls="navigation-admin" hidden>
                    <?= icone('menu') ?><span>Menu</span>
                </button>
            </div>
<?php endif; ?>
        </div>
    </header>

    <div class="admin-cadre<?= $navigation ? '' : ' admin-cadre--seul' ?>">
<?php if ($navigation): ?>
        <nav class="admin-nav" id="navigation-admin" aria-label="Menu du back-office" tabindex="-1">
            <ul class="admin-nav__liste">
                <li><a class="admin-nav__lien" href="<?= e(url('admin/index.php')) ?>"<?= $courant('tableau-de-bord') ?>><?= icone('tableau-de-bord') ?><span>Tableau de bord</span></a></li>
            </ul>
            <p class="admin-nav__groupe" id="nav-moderation">Modération</p>
            <ul class="admin-nav__liste" aria-labelledby="nav-moderation">
                <li><a class="admin-nav__lien" href="<?= e(url('admin/contributions.php')) ?>"<?= $courant('contributions') ?>><?= icone('moderation') ?><span>Contributions</span><?= $compteur($compteurs['contributions'], 'contributions', 'en attente') ?></a></li>
                <li><a class="admin-nav__lien" href="<?= e(url('admin/demandes.php')) ?>"<?= $courant('demandes') ?>><?= icone('demandes') ?><span>Demandes de modification</span><?= $compteur($compteurs['demandes'], 'demandes', 'en attente') ?></a></li>
            </ul>
<?php if ($estAdmin): ?>
            <p class="admin-nav__groupe" id="nav-contenus">Contenus de la visite</p>
            <ul class="admin-nav__liste" aria-labelledby="nav-contenus">
                <li><a class="admin-nav__lien" href="<?= e(url('admin/lieux.php')) ?>"<?= $courant('lieux') ?>><?= icone('lieu') ?><span>Lieux et étapes</span></a></li>
                <li><a class="admin-nav__lien" href="<?= e(url('admin/formations.php')) ?>"<?= $courant('formations') ?>><?= icone('parcours') ?><span>Formations et parcours</span></a></li>
            </ul>
<?php endif; ?>
            <p class="admin-nav__groupe" id="nav-suivi">Suivi</p>
            <ul class="admin-nav__liste" aria-labelledby="nav-suivi">
                <li><a class="admin-nav__lien" href="<?= e(url('admin/statistiques.php')) ?>"<?= $courant('statistiques') ?>><?= icone('statistiques') ?><span>Statistiques</span></a></li>
<?php if ($estAdmin): ?>
                <li><a class="admin-nav__lien" href="<?= e(url('admin/comptes.php')) ?>"<?= $courant('comptes') ?>><?= icone('utilisateurs') ?><span>Comptes</span></a></li>
<?php endif; ?>
                <li><a class="admin-nav__lien" href="<?= e(url('admin/mon-compte.php')) ?>"<?= $courant('mon-compte') ?>><?= icone('cadenas') ?><span>Mon mot de passe</span></a></li>
            </ul>
            <p class="admin-nav__site">
                <a class="admin-nav__lien" href="<?= e(url('index.php')) ?>"><?= icone('oeil') ?><span>Voir le site public</span></a>
            </p>
        </nav>
<?php endif; ?>

        <main id="contenu" class="admin-principal" tabindex="-1">
<?php if (!empty($fil)): ?>
            <nav class="fil-ariane" aria-label="Fil d’Ariane">
                <ol>
                    <li><a href="<?= e(url('admin/index.php')) ?>">Back-office</a></li>
<?php foreach ($fil as $i => $etape): ?>
<?php if (isset($etape['url']) && $i < count($fil) - 1): ?>
                    <li><a href="<?= e(url($etape['url'])) ?>"><?= e($etape['libelle']) ?></a></li>
<?php else: ?>
                    <li><span aria-current="page"><?= e($etape['libelle']) ?></span></li>
<?php endif; ?>
<?php endforeach; ?>
                </ol>
            </nav>
<?php endif; ?>
<?php if ($flashs !== []): ?>
            <div class="flashs" data-flashs>
<?= View::partial('flash', ['flashs' => $flashs]) ?>
            </div>
<?php endif; ?>
<?= $contenu ?>
        </main>
    </div>

    <footer class="admin-pied">
<?= View::partial('vague') ?>
        <div class="admin-pied__fond">
            <p>Back-office réservé à l’équipe de l’IUT — visite virtuelle de l’IUT Clermont Auvergne, site du Puy-en-Velay. Statistiques calculées sur notre serveur, sans traceur.</p>
            <ul class="admin-pied__liens">
                <li><a href="<?= e(url('mentions-legales.php')) ?>">Mentions légales</a></li>
                <li><a href="<?= e(url('confidentialite.php')) ?>">Données personnelles</a></li>
                <li><a href="<?= e(url('accessibilite.php')) ?>">Accessibilité</a></li>
            </ul>
        </div>
    </footer>
<?php if (!empty($donnees_js)): ?>
    <script type="application/json" id="donnees-page"><?= json_script($donnees_js) ?></script>
<?php endif; ?>
</body>
</html>
