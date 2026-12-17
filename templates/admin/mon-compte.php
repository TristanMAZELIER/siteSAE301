<?php
/**
 * Changement de son propre mot de passe (Admin et Modo) : mot de passe actuel exigé,
 * 12 caractères au moins (RG17), identifiant de session renouvelé après le changement.
 *
 * @var \App\Model\Administrateur $admin
 * @var array<string, string>     $erreurs
 * @var int                       $longueur_min
 */
?>
<div class="admin-titre">
    <p class="surtitre">Suivi</p>
    <h1>Mon mot de passe</h1>
    <p class="chapo">Compte <strong><?= e($admin->getLogin()) ?></strong> (<?= e(mb_strtolower($admin->getRole()->libelle())) ?>). Choisissez un mot de passe que vous n’utilisez nulle part ailleurs.</p>
</div>

<section class="admin-section carte carte--etroite" aria-labelledby="titre-mot-de-passe">
    <h2 id="titre-mot-de-passe" class="admin-section__titre"><?= icone('cadenas') ?>Changer le mot de passe</h2>
<?php if ($erreurs !== []): ?>
    <div class="alerte alerte--erreur" role="alert" id="erreurs-mot-de-passe" tabindex="-1">
        <?= icone('alerte', 'icone alerte__icone') ?>
        <div class="alerte__texte">
            <p class="alerte__titre">Le mot de passe n’a pas été changé :</p>
            <ul class="alerte__liste">
<?php foreach (['actuel' => 'mdp-actuel', 'nouveau' => 'mdp-nouveau', 'confirmation' => 'mdp-confirmation'] as $champ => $idChamp): ?>
<?php if (isset($erreurs[$champ])): ?>
                <li><a href="#<?= e($idChamp) ?>"><?= e($erreurs[$champ]) ?></a></li>
<?php endif; ?>
<?php endforeach; ?>
            </ul>
        </div>
    </div>
<?php endif; ?>
    <form class="formulaire" method="post" action="<?= e(url('admin/mon-compte.php')) ?>" novalidate>
        <?= csrf_field() ?>
        <!-- Identifiant pour les gestionnaires de mots de passe (champ non modifiable). -->
        <input type="text" name="login" value="<?= e($admin->getLogin()) ?>" autocomplete="username" hidden>
        <div class="champ">
            <label class="champ__label" for="mdp-actuel">Mot de passe actuel</label>
            <div class="champ-mot-de-passe">
                <input class="champ__entree" type="password" id="mdp-actuel" name="actuel" maxlength="128" required autocomplete="current-password"<?= aria_erreur($erreurs, 'actuel', 'mdp-actuel') ?>>
                <button type="button" class="bouton bouton--petit champ-mot-de-passe__bouton" data-afficher-mot-de-passe="mdp-actuel" hidden>Afficher<span class="visuellement-cache"> le mot de passe actuel</span></button>
            </div>
            <?= message_erreur($erreurs, 'actuel', 'mdp-actuel') ?>
        </div>
        <div class="champ">
            <label class="champ__label" for="mdp-nouveau">Nouveau mot de passe</label>
            <div class="champ-mot-de-passe">
                <input class="champ__entree" type="password" id="mdp-nouveau" name="nouveau" minlength="<?= e($longueur_min) ?>" maxlength="128" required autocomplete="new-password"<?= aria_erreur($erreurs, 'nouveau', 'mdp-nouveau', 'aide-mdp-nouveau') ?>>
                <button type="button" class="bouton bouton--petit champ-mot-de-passe__bouton" data-afficher-mot-de-passe="mdp-nouveau" hidden>Afficher<span class="visuellement-cache"> le nouveau mot de passe</span></button>
            </div>
            <p class="aide" id="aide-mdp-nouveau">Au moins <?= e($longueur_min) ?> caractères (RG17). Astuce : une phrase de quatre ou cinq mots.</p>
            <?= message_erreur($erreurs, 'nouveau', 'mdp-nouveau') ?>
        </div>
        <div class="champ">
            <label class="champ__label" for="mdp-confirmation">Confirmation du nouveau mot de passe</label>
            <input class="champ__entree" type="password" id="mdp-confirmation" name="confirmation" minlength="<?= e($longueur_min) ?>" maxlength="128" required autocomplete="new-password"<?= aria_erreur($erreurs, 'confirmation', 'mdp-confirmation') ?>>
            <?= message_erreur($erreurs, 'confirmation', 'mdp-confirmation') ?>
        </div>
        <div class="formulaire__actions">
            <button type="submit" class="bouton bouton--principal"><?= icone('enregistrer') ?>Changer le mot de passe</button>
        </div>
    </form>
</section>
