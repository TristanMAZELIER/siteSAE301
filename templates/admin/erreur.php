<?php
/**
 * Page d'erreur dans le back-office (accès refusé, élément introuvable, action impossible.).
 *
 * @var string $titre_page
 * @var int    $statut
 * @var string $message
 */
?>
<div class="admin-titre">
    <p class="surtitre">Erreur <?= e($statut) ?></p>
    <h1><?= e($titre_page) ?></h1>
</div>
<div class="alerte alerte--<?= $statut >= 500 ? 'erreur' : 'avertissement' ?>" role="alert">
    <?= icone('alerte', 'icone alerte__icone') ?>
    <p class="alerte__texte"><?= e($message) ?></p>
</div>
<ul class="liste-actions">
    <li><a class="bouton bouton--principal" href="<?= e(url('admin/index.php')) ?>"><?= icone('tableau-de-bord') ?>Retour au tableau de bord</a></li>
    <li><a class="bouton" href="<?= e(url('admin/contributions.php')) ?>"><?= icone('moderation') ?>File de modération</a></li>
</ul>
