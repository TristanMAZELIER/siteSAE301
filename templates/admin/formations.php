<?php
/**
 * Formations proposées au visiteur (écran de personnalisation) : création, renommage, suppression,
 * accès à l'éditeur de parcours (A03).
 *
 * @var list<\App\Model\Formation> $formations
 * @var array<string, mixed>       $valeurs
 * @var array<string, string>      $erreurs
 */
?>
<div class="admin-titre">
    <p class="surtitre">Contenus de la visite</p>
    <h1>Formations et parcours</h1>
    <p class="chapo">Chaque formation a son parcours guidé : une suite d’étapes avec un texte guide, une priorité et une durée estimée. Les modifications sont préparées en brouillon et ne changent la visite qu’à la publication.</p>
</div>

<?php if ($formations === []): ?>
<p class="etat-vide"><?= icone('formation') ?>Aucune formation pour l’instant : créez la première ci-dessous.</p>
<?php else: ?>
<ul class="cartes-formations">
<?php foreach ($formations as $formation): ?>
<?php
    $idFormation = (int) $formation->getId();
    $nbEtapes = count($formation->getEtapes());
    $aBrouillon = $formation->getBrouillon() !== null;
?>
    <li class="carte carte-formation" id="formation-<?= e($idFormation) ?>" tabindex="-1">
        <div class="carte-formation__entete">
            <h2 class="carte-formation__titre"><?= e($formation->getNom()) ?></h2>
            <span class="badge"><span class="visuellement-cache">Code : </span><?= e($formation->getCode()) ?></span>
        </div>
        <dl class="carte-formation__chiffres">
            <div>
                <dt>Étapes publiées</dt>
                <dd><?= e(nombre($nbEtapes)) ?></dd>
            </div>
            <div>
                <dt>Durée estimée</dt>
                <dd><?= e($nbEtapes > 0 ? format_duree($formation->dureeTotale()) : '—') ?></dd>
            </div>
            <div>
                <dt>État</dt>
                <dd>
<?php if ($aBrouillon): ?>
                    <span class="etat etat--en_attente">Brouillon en cours</span>
<?php elseif ($nbEtapes > 0): ?>
                    <span class="etat etat--validee">Publié</span>
<?php else: ?>
                    <span class="etat etat--refusee">Parcours vide</span>
<?php endif; ?>
                </dd>
            </div>
        </dl>
        <div class="carte-formation__actions">
            <a class="bouton bouton--principal" href="<?= e(url('admin/parcours.php?formation=' . $idFormation)) ?>"><?= icone('parcours') ?><?= $aBrouillon ? 'Reprendre le brouillon' : 'Composer le parcours' ?><span class="visuellement-cache"> de « <?= e($formation->getNom()) ?> »</span></a>
            <details class="depliant carte-formation__renommer">
                <summary class="depliant__titre"><?= icone('crayon') ?>Renommer<span class="visuellement-cache"> « <?= e($formation->getNom()) ?> »</span></summary>
                <form class="formulaire" method="post" action="<?= e(url('admin/formations.php')) ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="modifier">
                    <input type="hidden" name="id" value="<?= e($idFormation) ?>">
                    <div class="grille-champs">
                        <div class="champ">
                            <label class="champ__label" for="formation-<?= e($idFormation) ?>-code">Code</label>
                            <input class="champ__entree champ__entree--code" type="text" id="formation-<?= e($idFormation) ?>-code" name="code" value="<?= e($formation->getCode()) ?>" minlength="2" maxlength="20" pattern="[A-Z0-9][A-Z0-9_\-]{1,19}" required aria-describedby="aide-code-formation" autocapitalize="characters" spellcheck="false">
                        </div>
                        <div class="champ">
                            <label class="champ__label" for="formation-<?= e($idFormation) ?>-nom">Nom affiché au visiteur</label>
                            <input class="champ__entree" type="text" id="formation-<?= e($idFormation) ?>-nom" name="nom" value="<?= e($formation->getNom()) ?>" minlength="3" maxlength="150" required>
                        </div>
                    </div>
                    <div class="formulaire__actions">
                        <button type="submit" class="bouton bouton--petit bouton--principal"><?= icone('enregistrer') ?>Enregistrer</button>
                    </div>
                </form>
            </details>
            <form class="formulaire-en-ligne" method="post" action="<?= e(url('admin/formations.php')) ?>"
                  data-confirmer="<?= e(sprintf('Supprimer la formation « %s » ? Son parcours et les statistiques de choix de cette formation seront supprimés. Cette action ne peut pas être annulée.', $formation->getNom())) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="supprimer">
                <input type="hidden" name="id" value="<?= e($idFormation) ?>">
                <button type="submit" class="bouton bouton--petit bouton--danger"><?= icone('poubelle') ?>Supprimer<span class="visuellement-cache"> « <?= e($formation->getNom()) ?> »</span></button>
            </form>
        </div>
    </li>
<?php endforeach; ?>
</ul>
<?php endif; ?>

<section class="admin-section carte" id="nouvelle-formation" aria-labelledby="titre-nouvelle-formation" tabindex="-1">
    <h2 id="titre-nouvelle-formation" class="admin-section__titre"><?= icone('plus') ?>Nouvelle formation</h2>
    <form class="formulaire" method="post" action="<?= e(url('admin/formations.php')) ?>" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="creer">
        <div class="grille-champs">
            <div class="champ">
                <label class="champ__label" for="nouvelle-formation-code">Code <span class="champ__obligatoire">(obligatoire)</span></label>
                <input class="champ__entree champ__entree--code" type="text" id="nouvelle-formation-code" name="code" value="<?= e(ancienne($valeurs, 'code')) ?>" minlength="2" maxlength="20" pattern="[A-Z0-9][A-Z0-9_\-]{1,19}" required autocapitalize="characters" spellcheck="false"<?= aria_erreur($erreurs, 'code', 'nouvelle-formation-code', 'aide-code-formation') ?>>
                <p class="aide" id="aide-code-formation">2 à 20 caractères : lettres majuscules, chiffres et tirets (ex. <code>BUT-MMI</code>). Il sert aux statistiques et aux adresses.</p>
                <?= message_erreur($erreurs, 'code', 'nouvelle-formation-code') ?>
            </div>
            <div class="champ">
                <label class="champ__label" for="nouvelle-formation-nom">Nom affiché au visiteur <span class="champ__obligatoire">(obligatoire)</span></label>
                <input class="champ__entree" type="text" id="nouvelle-formation-nom" name="nom" value="<?= e(ancienne($valeurs, 'nom')) ?>" minlength="3" maxlength="150" required<?= aria_erreur($erreurs, 'nom', 'nouvelle-formation-nom') ?>>
                <?= message_erreur($erreurs, 'nom', 'nouvelle-formation-nom') ?>
            </div>
        </div>
        <div class="formulaire__actions">
            <button type="submit" class="bouton bouton--principal"><?= icone('plus') ?>Créer la formation</button>
        </div>
    </form>
</section>
