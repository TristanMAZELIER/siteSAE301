<?php
/**
 * D06 : commentaire, question ou signalement sur un lieu (RG11, RG12, RG13, RG15).
 *
 * @var int                  $idSalle
 * @var list<string>         $statuts
 * @var array<string, mixed> $formulaire  ['valeurs' => ..., 'erreurs' => ...] après un envoi sans JavaScript
 * @var int                  $restantes
 */
$valeurs = $formulaire['valeurs'] ?? [];
$erreurs = $formulaire['erreurs'] ?? [];
$type = ancienne($valeurs, 'type', 'question');
$types = [
    'question'    => ['Une question', 'Publiée avec la réponse de l’équipe.'],
    'commentaire' => ['Un avis, un témoignage', 'Publié après relecture.'],
    'signalement' => ['Signaler un problème', 'Jamais publié : transmis à l’équipe (flèche erronée, texte faux…).'],
];
?>
<form class="formulaire formulaire--contribution" method="post" action="<?= e(url('visite.php')) ?>" data-formulaire-contribution novalidate>
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="commentaire">
    <input type="hidden" name="id_salle" value="<?= (int) $idSalle ?>" data-id-salle>

    <div class="alerte alerte--erreur" role="alert" data-erreurs-formulaire<?= $erreurs === [] ? ' hidden' : '' ?>>
        <?= icone('alerte', 'icone alerte__icone') ?>
        <p class="alerte__texte">Le formulaire contient des erreurs : corrige les champs signalés.</p>
    </div>

    <fieldset class="groupe-choix groupe-choix--compact">
        <legend class="champ__label">Type de contribution</legend>
<?php foreach ($types as $valeur => [$libelle, $aide]): ?>
        <div class="radio">
            <input type="radio" id="type-<?= e($valeur) ?>" name="type" value="<?= e($valeur) ?>"<?= checked($type === $valeur) ?> aria-describedby="aide-type-<?= e($valeur) ?>">
            <label for="type-<?= e($valeur) ?>"><?= e($libelle) ?></label>
            <span class="aide" id="aide-type-<?= e($valeur) ?>"><?= e($aide) ?></span>
        </div>
<?php endforeach; ?>
        <?= message_erreur($erreurs, 'type', 'type-contribution') ?>
    </fieldset>

    <div class="champ">
        <label class="champ__label" for="contenu-contribution">Ton message <span class="champ__obligatoire">(obligatoire)</span></label>
        <textarea class="champ__entree" id="contenu-contribution" name="contenu" rows="4" minlength="5" maxlength="500" required data-compteur-source="compteur-contribution"<?= aria_erreur($erreurs, 'contenu', 'contenu-contribution', 'aide-contenu-contribution compteur-contribution') ?>><?= e(ancienne($valeurs, 'contenu')) ?></textarea>
        <p class="aide" id="aide-contenu-contribution">Entre 5 et 500 caractères. N’indique aucune donnée personnelle (téléphone, adresse, nom d’une autre personne).</p>
        <p class="champ__compteur" id="compteur-contribution" data-compteur>0 / 500 caractères</p>
        <?= message_erreur($erreurs, 'contenu', 'contenu-contribution') ?>
    </div>

    <div class="grille-champs">
        <div class="champ">
            <label class="champ__label" for="pseudo-contribution">Pseudo <span class="champ__facultatif">(facultatif)</span></label>
            <input class="champ__entree" type="text" id="pseudo-contribution" name="nom_auteur" maxlength="30" autocomplete="nickname" value="<?= e(ancienne($valeurs, 'nom_auteur')) ?>"<?= aria_erreur($erreurs, 'nom_auteur', 'pseudo-contribution', 'aide-pseudo-contribution') ?>>
            <p class="aide" id="aide-pseudo-contribution">30 caractères maximum. Sans pseudo, tu apparais comme « Anonyme ».</p>
            <?= message_erreur($erreurs, 'nom_auteur', 'pseudo-contribution') ?>
        </div>
        <div class="champ">
            <label class="champ__label" for="statut-contribution">Tu es… <span class="champ__obligatoire">(obligatoire)</span></label>
            <select class="champ__entree" id="statut-contribution" name="statut_auteur" required<?= aria_erreur($erreurs, 'statut_auteur', 'statut-contribution') ?>>
<?php foreach ($statuts as $statut): ?>
                <option value="<?= e($statut) ?>"<?= selected(ancienne($valeurs, 'statut_auteur', $statuts[0]) === $statut) ?>><?= e($statut) ?></option>
<?php endforeach; ?>
            </select>
            <?= message_erreur($erreurs, 'statut_auteur', 'statut-contribution') ?>
        </div>
    </div>

    <div class="champ-piege" aria-hidden="true">
        <label for="site-web-contribution">Ne remplissez pas ce champ</label>
        <input type="text" id="site-web-contribution" name="site_web" tabindex="-1" autocomplete="off" value="">
    </div>

    <div class="case-a-cocher">
        <input type="checkbox" id="consentement-contribution" name="consentement" value="1" required<?= aria_erreur($erreurs, 'consentement', 'consentement-contribution') ?>>
        <label for="consentement-contribution">J’accepte la <a href="<?= e(url('charte.php')) ?>">charte de modération</a> : mon message pourra être retiré par l’équipe s’il ne la respecte pas.</label>
        <?= message_erreur($erreurs, 'consentement', 'consentement-contribution') ?>
    </div>

    <div class="formulaire__actions">
        <button type="submit" class="bouton bouton--principal"<?= $restantes <= 0 ? ' disabled' : '' ?>><?= icone('envoyer') ?><span>Envoyer</span></button>
        <p class="formulaire__quota" data-quota><?= $restantes > 0 ? sprintf('Encore %d contribution%s possible%s pendant cette visite.', $restantes, $restantes > 1 ? 's' : '', $restantes > 1 ? 's' : '') : 'Tu as atteint la limite de contributions pour cette visite. Merci !' ?></p>
    </div>
    <div class="formulaire__retour" data-retour-formulaire role="status" aria-live="polite"></div>
</form>
