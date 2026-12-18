<?php
/**
 * Plan du site : pages principales et liste de tous les lieux par niveau
 * (alternative textuelle au plan interactif, accessible sans JavaScript).
 *
 * @var array<int, list<\App\Model\Salle>> $lieux
 */
?>
<article class="section texte-long" aria-labelledby="titre-plan-site">
    <div class="conteneur">
        <h1 id="titre-plan-site" class="titre-page">Plan du site</h1>

        <h2>Pages</h2>
        <ul class="plan-site__pages">
            <li><a href="<?= e(url('index.php')) ?>">Accueil</a>
                <ul><li><a href="<?= e(url('index.php#personnaliser')) ?>">Personnaliser ma visite</a></li></ul>
            </li>
            <li><a href="<?= e(url('contributions.php')) ?>">Questions et avis des visiteurs</a>
                <ul><li><a href="<?= e(url('contributions.php#mes-contributions')) ?>">Mes contributions</a></li></ul>
            </li>
            <li><a href="<?= e(url('accessibilite.php')) ?>">Déclaration d’accessibilité</a></li>
            <li><a href="<?= e(url('mentions-legales.php')) ?>">Mentions légales</a></li>
            <li><a href="<?= e(url('confidentialite.php')) ?>">Données personnelles et cookies</a></li>
            <li><a href="<?= e(url('charte.php')) ?>">Charte de modération</a></li>
        </ul>

        <h2 id="lieux">Tous les lieux de la visite</h2>
        <p>Chaque lien ouvre directement le lieu en vue à 360°. Les lieux marqués « non accessible en fauteuil » sont masqués dans le parcours adapté.</p>
        <div class="plan-site__niveaux">
<?php foreach ($lieux as $etage => $salles): ?>
            <section class="plan-site__niveau" aria-labelledby="niveau-<?= (int) $etage ?>">
                <h3 id="niveau-<?= (int) $etage ?>"><?= icone('etage') ?><?= e(nom_niveau((int) $etage)) ?> <span class="compteur">(<?= count($salles) ?> lieux)</span></h3>
                <ul class="plan-site__lieux">
<?php foreach ($salles as $salle): ?>
                    <li class="dep-<?= e($salle->getDepartement()->value) ?>">
                        <span class="pastille<?= $salle->estCouloir() ? ' pastille--petite' : '' ?>" aria-hidden="true"></span>
                        <a href="<?= e(url('visite.php?salle=' . (int) $salle->getId())) ?>"><?= e($salle->getNom()) ?></a>
                        <span class="plan-site__meta"><?= e($salle->getDepartement()->libelle()) ?><?= $salle->isAccessiblePmr() ? '' : ' · non accessible en fauteuil' ?></span>
                    </li>
<?php endforeach; ?>
                </ul>
            </section>
<?php endforeach; ?>
        </div>
    </div>
</article>
