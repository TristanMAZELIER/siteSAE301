<?php
/**
 * Connexion au back-office (RG17 : 12 caractères minimum, 5 échecs → blocage de 15 minutes).
 *
 * @var array<string, mixed> $valeurs
 * @var string|null          $erreur
 * @var bool                 $bloque
 * @var string|null          $retour
 * @var int                  $longueur_min
 * @var int                  $echecs_max
 * @var int                  $minutes_blocage
 */
$action = 'admin/connexion.php' . ($retour !== null ? '?retour=' . rawurlencode($retour) : '');
// Après un échec, le focus va au champ à ressaisir, qui annonce le message d’erreur.
$focusLogin = $erreur !== null && ancienne($valeurs, 'login') === '';
$focusMotDePasse = $erreur !== null && !$focusLogin;
?>
<div class="connexion">
    <section class="connexion__carte carte" aria-labelledby="titre-connexion">
        <h1 class="connexion__titre" id="titre-connexion"><?= icone('cadenas', 'icone icone--grande') ?>Connexion au back-office</h1>
        <p class="connexion__intro">Espace réservé à l’équipe de la visite virtuelle : modération des contributions, lieux, parcours et statistiques.</p>
<?php if ($erreur !== null): ?>
        <div class="alerte alerte--<?= $bloque ? 'avertissement' : 'erreur' ?>" role="alert" id="erreur-connexion">
            <?= icone($bloque ? 'cadenas' : 'alerte', 'icone alerte__icone') ?>
            <p class="alerte__texte"><?= e($erreur) ?></p>
        </div>
<?php endif; ?>
        <form class="formulaire" method="post" action="<?= e(url($action)) ?>">
            <?= csrf_field() ?>
            <div class="champ">
                <label class="champ__label" for="login">Identifiant</label>
                <input class="champ__entree" type="text" id="login" name="login" value="<?= e(ancienne($valeurs, 'login')) ?>"
                       autocomplete="username" autocapitalize="none" spellcheck="false" maxlength="60" required<?= $erreur !== null ? ' aria-describedby="erreur-connexion"' : '' ?><?= $focusLogin ? ' autofocus' : '' ?>>
            </div>
            <div class="champ">
                <label class="champ__label" for="mot_de_passe">Mot de passe</label>
                <div class="champ-mot-de-passe">
                    <input class="champ__entree" type="password" id="mot_de_passe" name="mot_de_passe" autocomplete="current-password" maxlength="128" required aria-describedby="<?= $erreur !== null ? 'erreur-connexion ' : '' ?>aide-mot-de-passe"<?= $focusMotDePasse ? ' autofocus' : '' ?>>
                    <button type="button" class="bouton bouton--petit champ-mot-de-passe__bouton" data-afficher-mot-de-passe="mot_de_passe" hidden>Afficher<span class="visuellement-cache"> le mot de passe</span></button>
                </div>
                <p class="aide" id="aide-mot-de-passe"><?= e(sprintf(
                    'Au moins %d caractères. Par sécurité, le compte est bloqué %d minutes après %d échecs.',
                    $longueur_min,
                    $minutes_blocage,
                    $echecs_max,
                )) ?></p>
            </div>
            <div class="formulaire__actions">
                <button type="submit" class="bouton bouton--principal bouton--grand"><?= icone('cadenas-ouvert') ?>Se connecter</button>
            </div>
        </form>
        <p class="connexion__pied"><a class="lien-fleche" href="<?= e(url('index.php')) ?>"><?= icone('chevron-gauche') ?>Retour à la visite virtuelle</a></p>
    </section>
</div>
