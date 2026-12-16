<?php
/**
 * Comptes du back-office (Admin) : deux rôles (RG16), mots de passe de 12 caractères au moins,
 * blocage de 15 minutes après 5 échecs (RG17) et déblocage manuel.
 *
 * @var \App\Model\Administrateur        $admin
 * @var list<\App\Model\Administrateur>  $comptes
 * @var list<\App\Model\Enum\Role>       $roles
 * @var array<string, mixed>             $valeurs
 * @var array<string, string>            $erreurs
 * @var int                              $longueur_min
 */

use App\Model\Administrateur;
use App\Model\Enum\Role;

$nbAdmins = count(array_filter($comptes, static fn (Administrateur $c): bool => $c->estAdmin()));
?>
<div class="admin-titre">
    <p class="surtitre">Suivi</p>
    <h1>Comptes du back-office</h1>
    <p class="chapo">Les administrateurs gèrent tout le contenu de la visite ; les modérateurs traitent les contributions et les demandes de modification et consultent les statistiques (RG16).</p>
</div>

<ul class="cartes-comptes">
<?php foreach ($comptes as $compte): ?>
<?php
    $idCompte = (int) $compte->getId();
    $estMoi = $idCompte === $admin->getId();
    $dernierAdmin = $compte->estAdmin() && $nbAdmins <= 1;
?>
    <li class="carte carte-compte" id="compte-<?= e($idCompte) ?>" tabindex="-1">
        <div class="carte-compte__entete">
            <h2 class="carte-compte__titre"><?= icone('utilisateur') ?><?= e($compte->getLogin()) ?><?php if ($estMoi): ?> <span class="badge">vous</span><?php endif; ?></h2>
            <span class="badge badge--info"><?= e($compte->getRole()->libelle()) ?></span>
<?php if ($compte->estBloque()): ?>
            <span class="etat etat--refusee"><?= icone('cadenas') ?>Bloqué jusqu’à <?= e((string) $compte->getBloqueJusqua()?->format('H\hi')) ?></span>
<?php elseif ($compte->getEchecs() > 0): ?>
            <span class="etat etat--en_attente"><?= e(pluriel($compte->getEchecs(), 'échec récent', 'échecs récents')) ?></span>
<?php else: ?>
            <span class="etat etat--validee">Actif</span>
<?php endif; ?>
        </div>

        <div class="carte-compte__actions">
<?php if ($compte->estBloque() || $compte->getEchecs() > 0): ?>
            <form class="formulaire-en-ligne" method="post" action="<?= e(url('admin/comptes.php')) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="debloquer">
                <input type="hidden" name="id" value="<?= e($idCompte) ?>">
                <button type="submit" class="bouton bouton--petit"><?= icone('cadenas-ouvert') ?>Débloquer<span class="visuellement-cache"> le compte « <?= e($compte->getLogin()) ?> »</span></button>
            </form>
<?php endif; ?>

            <details class="depliant">
                <summary class="depliant__titre"><?= icone('utilisateurs') ?>Changer le rôle<span class="visuellement-cache"> de « <?= e($compte->getLogin()) ?> »</span></summary>
<?php if ($estMoi || $dernierAdmin): ?>
                <p class="aide aide--bloc"><?= $estMoi ? 'Vous ne pouvez pas retirer votre propre rôle d’administrateur.' : 'Il doit rester au moins un administrateur.' ?></p>
<?php else: ?>
                <form class="formulaire formulaire--ligne" method="post" action="<?= e(url('admin/comptes.php')) ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="role">
                    <input type="hidden" name="id" value="<?= e($idCompte) ?>">
                    <div class="champ">
                        <label class="champ__label" for="compte-<?= e($idCompte) ?>-role">Rôle</label>
                        <select class="champ__entree" id="compte-<?= e($idCompte) ?>-role" name="role">
<?php foreach ($roles as $role): ?>
                            <option value="<?= e($role->value) ?>"<?= selected($compte->getRole() === $role) ?>><?= e($role->libelle()) ?></option>
<?php endforeach; ?>
                        </select>
                    </div>
                    <button type="submit" class="bouton bouton--petit bouton--principal"><?= icone('enregistrer') ?>Enregistrer</button>
                </form>
<?php endif; ?>
            </details>

<?php if (!$estMoi): ?>
            <details class="depliant">
                <summary class="depliant__titre"><?= icone('cadenas') ?>Nouveau mot de passe<span class="visuellement-cache"> pour « <?= e($compte->getLogin()) ?> »</span></summary>
                <form class="formulaire" method="post" action="<?= e(url('admin/comptes.php')) ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="mot_de_passe">
                    <input type="hidden" name="id" value="<?= e($idCompte) ?>">
                    <div class="champ">
                        <label class="champ__label" for="compte-<?= e($idCompte) ?>-mdp">Nouveau mot de passe</label>
                        <div class="champ-mot-de-passe">
                            <input class="champ__entree" type="password" id="compte-<?= e($idCompte) ?>-mdp" name="mot_de_passe" minlength="<?= e($longueur_min) ?>" maxlength="128" required autocomplete="new-password" aria-describedby="compte-<?= e($idCompte) ?>-aide-mdp">
                            <button type="button" class="bouton bouton--petit champ-mot-de-passe__bouton" data-afficher-mot-de-passe="compte-<?= e($idCompte) ?>-mdp" hidden>Afficher<span class="visuellement-cache"> le mot de passe</span></button>
                        </div>
                        <p class="aide" id="compte-<?= e($idCompte) ?>-aide-mdp">Au moins <?= e($longueur_min) ?> caractères (RG17). Transmettez-le à la personne par un moyen sûr.</p>
                    </div>
                    <div class="formulaire__actions">
                        <button type="submit" class="bouton bouton--petit bouton--principal"><?= icone('enregistrer') ?>Enregistrer le mot de passe</button>
                    </div>
                </form>
            </details>

<?php if (!$dernierAdmin): ?>
            <form class="formulaire-en-ligne" method="post" action="<?= e(url('admin/comptes.php')) ?>"
                  data-confirmer="<?= e(sprintf('Supprimer le compte « %s » ? Les décisions de modération déjà prises restent dans l’historique.', $compte->getLogin())) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="supprimer">
                <input type="hidden" name="id" value="<?= e($idCompte) ?>">
                <button type="submit" class="bouton bouton--petit bouton--danger"><?= icone('poubelle') ?>Supprimer<span class="visuellement-cache"> le compte « <?= e($compte->getLogin()) ?> »</span></button>
            </form>
<?php endif; ?>
<?php else: ?>
            <a class="bouton bouton--petit" href="<?= e(url('admin/mon-compte.php')) ?>"><?= icone('cadenas') ?>Changer mon mot de passe</a>
<?php endif; ?>
        </div>
    </li>
<?php endforeach; ?>
</ul>

<section class="admin-section carte" id="nouveau-compte" aria-labelledby="titre-nouveau-compte" tabindex="-1">
    <h2 id="titre-nouveau-compte" class="admin-section__titre"><?= icone('plus') ?>Nouveau compte</h2>
    <form class="formulaire" method="post" action="<?= e(url('admin/comptes.php')) ?>" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="creer">
        <div class="grille-champs grille-champs--deux">
            <div class="champ">
                <label class="champ__label" for="nouveau-login">Identifiant <span class="champ__obligatoire">(obligatoire)</span></label>
                <input class="champ__entree" type="text" id="nouveau-login" name="login" value="<?= e(ancienne($valeurs, 'login')) ?>" minlength="3" maxlength="60" pattern="[a-zA-Z0-9._\-]{3,60}" required autocomplete="off" spellcheck="false"<?= aria_erreur($erreurs, 'login', 'nouveau-login', 'aide-nouveau-login') ?>>
                <p class="aide" id="aide-nouveau-login">3 à 60 caractères : lettres, chiffres, point, tiret. Pas d’adresse e-mail : le back-office n’en stocke aucune.</p>
                <?= message_erreur($erreurs, 'login', 'nouveau-login') ?>
            </div>
            <div class="champ">
                <label class="champ__label" for="nouveau-role">Rôle</label>
                <select class="champ__entree" id="nouveau-role" name="role"<?= aria_erreur($erreurs, 'role', 'nouveau-role') ?>>
<?php foreach ($roles as $role): ?>
                    <option value="<?= e($role->value) ?>"<?= selected(ancienne($valeurs, 'role', Role::MODERATEUR->value) === $role->value) ?>><?= e($role->libelle()) ?></option>
<?php endforeach; ?>
                </select>
                <?= message_erreur($erreurs, 'role', 'nouveau-role') ?>
            </div>
            <div class="champ">
                <label class="champ__label" for="nouveau-mdp">Mot de passe <span class="champ__obligatoire">(obligatoire)</span></label>
                <div class="champ-mot-de-passe">
                    <input class="champ__entree" type="password" id="nouveau-mdp" name="mot_de_passe" minlength="<?= e($longueur_min) ?>" maxlength="128" required autocomplete="new-password"<?= aria_erreur($erreurs, 'mot_de_passe', 'nouveau-mdp', 'aide-longueur-mdp') ?>>
                    <button type="button" class="bouton bouton--petit champ-mot-de-passe__bouton" data-afficher-mot-de-passe="nouveau-mdp" hidden>Afficher<span class="visuellement-cache"> le mot de passe</span></button>
                </div>
                <p class="aide" id="aide-longueur-mdp">Au moins <?= e($longueur_min) ?> caractères (RG17). Une phrase de passe de plusieurs mots est plus facile à retenir et plus sûre qu’un mot compliqué.</p>
                <?= message_erreur($erreurs, 'mot_de_passe', 'nouveau-mdp') ?>
            </div>
            <div class="champ">
                <label class="champ__label" for="nouveau-confirmation">Confirmation du mot de passe <span class="champ__obligatoire">(obligatoire)</span></label>
                <input class="champ__entree" type="password" id="nouveau-confirmation" name="confirmation" minlength="<?= e($longueur_min) ?>" maxlength="128" required autocomplete="new-password"<?= aria_erreur($erreurs, 'confirmation', 'nouveau-confirmation') ?>>
                <?= message_erreur($erreurs, 'confirmation', 'nouveau-confirmation') ?>
            </div>
        </div>
        <div class="formulaire__actions">
            <button type="submit" class="bouton bouton--principal"><?= icone('plus') ?>Créer le compte</button>
        </div>
    </form>
</section>
