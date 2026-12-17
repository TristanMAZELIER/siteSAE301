<?php
/**
 * Mise en page du site visiteur.
 *
 * @var string        $titre
 * @var string        $description
 * @var string        $page
 * @var string        $contenu
 * @var list<string>  $scripts  modules JavaScript de la page (dossier assets/js)
 * @var list<string>  $styles   feuilles de style propres à la page (dossier assets/css)
 */

use App\Core\Flash;

$styles = array_merge(['tokens.css', 'base.css', 'layout.css', 'components.css'], $styles ?? []);
$scripts = ($scripts ?? []) !== [] ? $scripts : ['site.js'];
$flashs = Flash::lire();
?><!DOCTYPE html>
<html lang="fr" class="no-js">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($titre) ?></title>
    <meta name="description" content="<?= e($description) ?>">
    <meta name="theme-color" content="#006d82">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <meta name="url-base" content="<?= e(url('')) ?>">
    <meta property="og:title" content="<?= e($titre) ?>">
    <meta property="og:description" content="<?= e($description) ?>">
    <meta property="og:type" content="website">
    <meta property="og:locale" content="fr_FR">
    <link rel="icon" href="<?= e(url('favicon.svg')) ?>" type="image/svg+xml">
    <link rel="icon" href="<?= e(url('favicon.ico')) ?>" sizes="32x32">
    <link rel="apple-touch-icon" href="<?= e(url('apple-touch-icon.png')) ?>">
<?php foreach ($styles as $feuille): ?>
    <link rel="stylesheet" href="<?= e(asset('assets/css/' . $feuille)) ?>">
<?php endforeach; ?>
<?php foreach ($scripts as $script): ?>
    <script type="module" src="<?= e(url('assets/js/' . $script)) ?>"></script>
<?php endforeach; ?>
</head>
<body class="page-<?= e($page !== '' ? $page : 'site') ?>">
    <ul class="liens-evitement">
        <li><a href="#contenu">Aller au contenu</a></li>
<?php if ($page === 'visite'): ?>
        <li><a href="#visionneuse">Aller à la vue à 360°</a></li>
        <li><a href="#se-deplacer">Aller aux boutons de déplacement</a></li>
        <li><a href="#plan-interactif">Aller au plan</a></li>
<?php endif; ?>
        <li><a href="#menu-principal">Aller au menu</a></li>
        <li><a href="#pied-de-page">Aller au pied de page</a></li>
    </ul>

<?= \App\Core\View::partial('entete', ['page' => $page]) ?>

    <main id="contenu" tabindex="-1">
<?php if ($flashs !== []): ?>
        <div class="conteneur flashs">
<?= \App\Core\View::partial('flash', ['flashs' => $flashs]) ?>
        </div>
<?php endif; ?>
<?= $contenu ?>
    </main>

<?= \App\Core\View::partial('pied', ['page' => $page]) ?>
</body>
</html>
