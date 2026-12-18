<?php
/**
 * Histogramme vertical en HTML/CSS (sans bibliothèque ni style en ligne) : la hauteur de chaque colonne
 * est donnée par une classe « part-N ». Seules la valeur la plus haute et la dernière sont écrites sur
 * le graphique ; chaque colonne affiche sa valeur au survol, porte une phrase complète pour les lecteurs
 * d'écran, et le tableau de données reste accessible au clavier (« Voir les données »).
 *
 * @var string                                                  $id
 * @var string                                                  $titre
 * @var list<array{court: string, long: string, valeur: int}>   $series
 * @var string                                                  $unite  au singulier (« visite »)
 */
$valeurs = array_map(static fn (array $s): int => (int) $s['valeur'], $series);
$maximum = max(1, ...($valeurs ?: [0]));
$indexMax = $valeurs !== [] && max($valeurs) > 0 ? (int) array_search(max($valeurs), $valeurs, true) : null;
$dernier = count($series) - 1;
$dense = count($series) > 31;
$pas = $dense ? 7 : (count($series) > 16 ? 2 : 1);
$total = array_sum($valeurs);
?>
<figure class="graphique" aria-labelledby="<?= e($id) ?>-titre">
    <figcaption class="graphique__titre" id="<?= e($id) ?>-titre"><?= e($titre) ?> <span class="graphique__total">(<?= e(pluriel($total, $unite)) ?> au total)</span></figcaption>
    <ol class="histogramme<?= $dense ? ' histogramme--dense' : '' ?>">
<?php foreach ($series as $i => $serie): ?>
<?php $libelleValeur = pluriel((int) $serie['valeur'], $unite); ?>
        <li class="histogramme__colonne">
            <span class="histogramme__piste" aria-hidden="true"><span class="histogramme__barre <?= e(classe_part((int) $serie['valeur'], $maximum)) ?>"><?php if ($i === $indexMax || ($i === $dernier && (int) $serie['valeur'] > 0)): ?><span class="histogramme__valeur"><?= e(nombre((int) $serie['valeur'])) ?></span><?php endif; ?></span></span>
<?php
    // Dates comptées à rebours depuis la plus récente : la dernière est toujours écrite,
    // et deux étiquettes voisines ne se chevauchent jamais.
    $rang = $dernier - $i;
    $classeEtiquette = $rang % $pas !== 0 ? ' est-masquee' : ($rang % ($pas * 2) !== 0 ? ' est-secondaire' : '');
?>
            <span class="histogramme__etiquette<?= $classeEtiquette ?>" aria-hidden="true"><?= e($serie['court']) ?></span>
            <span class="histogramme__bulle" aria-hidden="true"><strong><?= e($libelleValeur) ?></strong><?= e($serie['long']) ?></span>
            <span class="visuellement-cache"><?= e($serie['long']) ?> : <?= e($libelleValeur) ?></span>
        </li>
<?php endforeach; ?>
    </ol>
    <details class="graphique__donnees">
        <summary>Voir les données en tableau<span class="visuellement-cache"> : <?= e($titre) ?></span></summary>
        <div class="tableau-conteneur" tabindex="0" role="region" aria-labelledby="<?= e($id) ?>-tableau">
            <table class="tableau tableau--compact">
                <caption id="<?= e($id) ?>-tableau" class="visuellement-cache"><?= e($titre) ?></caption>
                <thead>
                    <tr><th scope="col">Jour</th><th scope="col" class="nombre"><?= e(ucfirst($unite)) ?>s</th></tr>
                </thead>
                <tbody>
<?php foreach ($series as $serie): ?>
                    <tr><th scope="row"><?= e($serie['long']) ?></th><td class="nombre"><?= e(nombre((int) $serie['valeur'])) ?></td></tr>
<?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </details>
</figure>
