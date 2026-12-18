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
    <img class="entete__logo" src="<?= e(asset('assets/img/logo_france.png')) ?>" width="210" height="207"
        alt="République Française, Liberté, Égalité, Fraternité">
</p>