<?php
/**
 * Contrôles automatiques présentés avant une décision de modération (scénario 2 du GDP).
 *
 * @var list<array{libelle: string, statut: string, detail: string}> $controles
 * @var string                                                       $id
 */
$aVoir = count(array_filter($controles, static fn (array $c): bool => $c['statut'] !== 'ok'));
$icones = ['ok' => 'succes', 'attention' => 'alerte', 'a_verifier' => 'oeil'];
$statuts = ['ok' => 'Conforme', 'attention' => 'Attention', 'a_verifier' => 'À vérifier'];
?>
<details class="depliant controles"<?= $aVoir > 0 ? ' open' : '' ?>>
    <summary class="depliant__titre" id="<?= e($id) ?>">
        <?= icone('filtre') ?>Contrôles automatiques :
        <?= $aVoir === 0 ? 'tout est conforme' : e(pluriel($aVoir, 'point') . ' à examiner') ?>
    </summary>
    <ul class="depliant__contenu controles__liste">
<?php foreach ($controles as $controle): ?>
        <li class="controle controle--<?= e($controle['statut']) ?>">
            <?= icone($icones[$controle['statut']] ?? 'info', 'icone controle__icone') ?>
            <span class="controle__texte"><strong><?= e($controle['libelle']) ?></strong>
            <span class="controle__statut">— <?= e($statuts[$controle['statut']] ?? $controle['statut']) ?> :</span>
            <?= e($controle['detail']) ?></span>
        </li>
<?php endforeach; ?>
    </ul>
</details>
