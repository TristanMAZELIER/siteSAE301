<?php
/**
 * D06 : proposer une correction (nom, description) ou un nouveau point d'intérêt placé sur la photo 360°.
 * Aucune adresse e-mail n'est demandée (RGPD) : le suivi se fait dans « Mes contributions ».
 *
 * @var int                   $idSalle
 * @var bool                  $aVideo
 * @var list<string>          $statuts
 * @var array<string, string> $champs
 * @var array<string, mixed>  $formulaire
 * @var int                   $restantes
 */
$valeurs = $formulaire['valeurs'] ?? [];
$erreurs = $formulaire['erreurs'] ?? [];
$champChoisi = ancienne($valeurs, 'champ', 'point_info');
$libelles = [
    'point_info'        => 'Ajouter un point d’intérêt sur la photo',
    'description'       => 'Corriger la description du lieu',
    'nom'               => 'Corriger le nom du lieu',
    'video_description' => 'Corriger la description de la vidéo',
];
?>
<form class="formulaire formulaire--demande" method="post" action="<?= e(url('visite.php')) ?>" data-formulaire-demande novalidate>
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="demande">
    <input type="hidden" name="id_salle" value="<?= (int) $idSalle ?>" data-id-salle>

    <div class="alerte alerte--erreur" role="alert" data-erreurs-formulaire<?= $erreurs === [] ? ' hidden' : '' ?>>
        <?= icone('alerte', 'icone alerte__icone') ?>
        <p class="alerte__texte">Le formulaire contient des erreurs : corrige les champs signalés.</p>
    </div>

    <div class="champ">
        <label class="champ__label" for="champ-demande">Que proposes-tu&nbsp;?</label>
        <select class="champ__entree" id="champ-demande" name="champ" data-choix-champ<?= aria_erreur($erreurs, 'champ', 'champ-demande') ?>>
<?php foreach ($champs as $cle => $libelle): ?>
<?php $sansVideo = $cle === 'video_description' && !$aVideo; // option gardée (masquée) pour la navigation sans rechargement ?>
            <option value="<?= e($cle) ?>"<?= selected($champChoisi === $cle && !$sansVideo) ?><?= $sansVideo ? ' disabled hidden' : '' ?><?= $cle === 'video_description' ? ' data-option-video' : '' ?>><?= e($libelles[$cle] ?? $libelle) ?></option>
<?php endforeach; ?>
        </select>
        <?= message_erreur($erreurs, 'champ', 'champ-demande') ?>
    </div>

    <div class="champ" data-pour-champ="nom description video_description">
        <label class="champ__label" for="valeur-demande">Ta proposition</label>
        <textarea class="champ__entree" id="valeur-demande" name="valeur_proposee" rows="4" maxlength="2000"<?= aria_erreur($erreurs, 'valeur_proposee', 'valeur-demande', 'aide-valeur-demande') ?>><?= e(ancienne($valeurs, 'valeur_proposee')) ?></textarea>
        <p class="aide" id="aide-valeur-demande">Recopie le texte corrigé en entier. Un nom compte de 2 à 120 caractères, une description au moins 10.</p>
        <?= $champChoisi !== 'point_info' ? message_erreur($erreurs, 'valeur_proposee', 'valeur-demande') : '' ?>
    </div>

    <fieldset class="groupe-point" data-pour-champ="point_info">
        <legend class="champ__label">Nouveau point d’intérêt</legend>
        <div class="champ">
            <label class="champ__label" for="titre-point-demande">Titre</label>
            <input class="champ__entree" type="text" id="titre-point-demande" name="titre" maxlength="120" value="<?= e(ancienne($valeurs, 'titre')) ?>" aria-describedby="aide-titre-point">
            <p class="aide" id="aide-titre-point">De 2 à 120 caractères, par exemple « Borne de prêt de PC ».</p>
        </div>
        <div class="champ">
            <label class="champ__label" for="contenu-point-demande">Explication</label>
            <textarea class="champ__entree" id="contenu-point-demande" name="contenu" rows="3" maxlength="500" aria-describedby="aide-contenu-point"><?= e(ancienne($valeurs, 'contenu')) ?></textarea>
            <p class="aide" id="aide-contenu-point">De 5 à 500 caractères.</p>
        </div>
        <input type="hidden" name="yaw" value="<?= e(ancienne($valeurs, 'yaw', '0')) ?>" data-position-yaw>
        <input type="hidden" name="pitch" value="<?= e(ancienne($valeurs, 'pitch', '0')) ?>" data-position-pitch>
        <div class="placement" data-placement>
            <button type="button" class="bouton bouton--secondaire" data-placer-point hidden><?= icone('cible') ?><span>Placer le point sur la vue 360°</span></button>
            <p class="aide" data-placement-etat>Sans placement, l’équipe positionnera le point elle-même.</p>
        </div>
        <?= $champChoisi === 'point_info' ? message_erreur($erreurs, 'valeur_proposee', 'point-demande') : '' ?>
    </fieldset>

    <div class="grille-champs">
        <div class="champ">
            <label class="champ__label" for="nom-demande">Pseudo <span class="champ__facultatif">(facultatif)</span></label>
            <input class="champ__entree" type="text" id="nom-demande" name="nom" maxlength="30" autocomplete="nickname" value="<?= e(ancienne($valeurs, 'nom')) ?>"<?= aria_erreur($erreurs, 'nom', 'nom-demande') ?>>
            <?= message_erreur($erreurs, 'nom', 'nom-demande') ?>
        </div>
        <div class="champ">
            <label class="champ__label" for="statut-demande">Tu es…</label>
            <select class="champ__entree" id="statut-demande" name="statut_auteur"<?= aria_erreur($erreurs, 'statut_auteur', 'statut-demande') ?>>
<?php foreach ($statuts as $statut): ?>
                <option value="<?= e($statut) ?>"<?= selected(ancienne($valeurs, 'statut_auteur', $statuts[0]) === $statut) ?>><?= e($statut) ?></option>
<?php endforeach; ?>
            </select>
            <?= message_erreur($erreurs, 'statut_auteur', 'statut-demande') ?>
        </div>
    </div>

    <div class="champ-piege" aria-hidden="true">
        <label for="site-web-demande">Ne remplissez pas ce champ</label>
        <input type="text" id="site-web-demande" name="site_web" tabindex="-1" autocomplete="off" value="">
    </div>

    <div class="case-a-cocher">
        <input type="checkbox" id="consentement-demande" name="consentement" value="1" required<?= aria_erreur($erreurs, 'consentement', 'consentement-demande') ?>>
        <label for="consentement-demande">J’accepte la <a href="<?= e(url('charte.php')) ?>">charte de modération</a> : ma proposition sera étudiée par l’équipe avant toute mise en ligne.</label>
        <?= message_erreur($erreurs, 'consentement', 'consentement-demande') ?>
    </div>

    <div class="formulaire__actions">
        <button type="submit" class="bouton bouton--principal"<?= $restantes <= 0 ? ' disabled' : '' ?>><?= icone('envoyer') ?><span>Envoyer ma proposition</span></button>
    </div>
    <div class="formulaire__retour" data-retour-formulaire role="status" aria-live="polite"></div>
</form>
