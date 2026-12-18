<?php
/**
 * Page d'erreur (404, 403, 500…), avec des issues claires pour continuer la visite.
 *
 * @var int    $statut
 * @var string $titre_page
 * @var string $message
 */
?>
<section class="section erreur" aria-labelledby="titre-erreur">
    <div class="conteneur conteneur--etroit">
        <p class="surtitre">Erreur <?= (int) $statut ?></p>
        <h1 id="titre-erreur" class="titre-page"><?= e($titre_page) ?></h1>
        <p class="chapo"><?= e($message) ?></p>
        <ul class="liste-actions">
            <li><a class="bouton bouton--principal" href="<?= e(url('index.php')) ?>"><?= icone('maison') ?><span>Revenir à l’accueil</span></a></li>
            <li><a class="bouton bouton--secondaire" href="<?= e(url('plan-du-site.php#lieux')) ?>"><?= icone('liste') ?><span>Voir tous les lieux</span></a></li>
        </ul>
    </div>
</section>
