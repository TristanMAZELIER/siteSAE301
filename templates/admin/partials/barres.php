<?php
/**
 * Graphique en barres horizontales (HTML/CSS) : libellé, barre proportionnelle (classe « part-N »),
 * une seule valeur au bout de la barre. Le détail éventuel (part, durée…) s'affiche au survol et dans
 * le tableau de données, accessible au clavier (« Voir les données »).
 *
 * @var string                                                                                   $id
 * @var string                                                                                   $titre
 * @var list<array{libelle: string, valeur: int|float, texte?: string, detail?: string|null, classe?: string|null}> $lignes
 * @var string|null                                                                              $note
 * @var string|null                                                                              $entete_libelle
 * @var string|null                                                                              $entete_valeur
 * @var string|null                                                                              $entete_detail
 */
$maximum = max(1, ...array_map(static fn (array $l): float => (float) $l['valeur'], $lignes ?: [['valeur' => 0]]));
$avecDetail = array_filter($lignes, static fn (array $l): bool => !empty($l['detail'])) !== [];
?>
<figure class="graphique" aria-labelledby="<?= e($id) ?>-titre">
    <figcaption class="graphique__titre" id="<?= e($id) ?>-titre"><?= e($titre) ?></figcaption>
<?php if ($lignes === []): ?>
    <p class="graphique__vide">Aucune donnée sur cette période.</p>
<?php else: ?>
    <ul class="barres">
<?php foreach ($lignes as $ligne): ?>
        <li class="barres__ligne<?= !empty($ligne['classe']) ? ' ' . e($ligne['classe']) : '' ?>">
            <span class="barres__libelle"><?= e($ligne['libelle']) ?></span>
            <span class="barres__piste" aria-hidden="true"><span class="barres__barre <?= e(classe_part((float) $ligne['valeur'], $maximum)) ?>"></span></span>
            <span class="barres__valeur"><?= e($ligne['texte'] ?? nombre((float) $ligne['valeur'])) ?><?php if (!empty($ligne['detail'])): ?><span class="visuellement-cache"> (<?= e($ligne['detail']) ?>)</span><?php endif; ?></span>
<?php if (!empty($ligne['detail'])): ?>
            <span class="barres__bulle" aria-hidden="true"><?= e($ligne['detail']) ?></span>
<?php endif; ?>
        </li>
<?php endforeach; ?>
    </ul>
    <details class="graphique__donnees">
        <summary>Voir les données en tableau<span class="visuellement-cache"> : <?= e($titre) ?></span></summary>
        <div class="tableau-conteneur" tabindex="0" role="region" aria-labelledby="<?= e($id) ?>-tableau">
            <table class="tableau tableau--compact">
                <caption id="<?= e($id) ?>-tableau" class="visuellement-cache"><?= e($titre) ?></caption>
                <thead>
                    <tr>
                        <th scope="col"><?= e($entete_libelle ?? 'Élément') ?></th>
                        <th scope="col" class="nombre"><?= e($entete_valeur ?? 'Valeur') ?></th>
<?php if ($avecDetail): ?>
                        <th scope="col"><?= e($entete_detail ?? 'Détail') ?></th>
<?php endif; ?>
                    </tr>
                </thead>
                <tbody>
<?php foreach ($lignes as $ligne): ?>
                    <tr>
                        <th scope="row"><?= e($ligne['libelle']) ?></th>
                        <td class="nombre"><?= e($ligne['texte'] ?? nombre((float) $ligne['valeur'])) ?></td>
<?php if ($avecDetail): ?>
                        <td><?= e((string) ($ligne['detail'] ?? '')) ?></td>
<?php endif; ?>
                    </tr>
<?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </details>
<?php endif; ?>
<?php if (!empty($note)): ?>
    <p class="graphique__note"><?= e($note) ?></p>
<?php endif; ?>
</figure>
