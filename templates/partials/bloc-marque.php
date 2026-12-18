<?php
/**
 * Bloc-marque de l'État (Marianne « République française »), à gauche du logo UCA (charte UCA p. 29).
 *
 * @var string $variante 'couleur' (en-tête) ou 'blanc' (pied de page, en défonce)
 */
$variante ??= 'couleur';
?>
<!--
    EMPLACEMENT DU BLOC-MARQUE OFFICIEL « RÉPUBLIQUE FRANÇAISE ».
    Ce bloc typographique est un repère provisoire : la Marianne ne doit pas être redessinée.
    Remplacez-le par le fichier SVG officiel fourni par la Direction de la communication de l'UCA
    (ex. assets/img/bloc-marque-rf.svg avec alt="République française"), en respectant sa zone de protection.
-->
<p class="bloc-marque bloc-marque--<?= e($variante) ?>">
    <span class="bloc-marque__nom">République<br>Française</span>
    <span class="bloc-marque__devise" lang="fr">Liberté<br>Égalité<br>Fraternité</span>
</p>
