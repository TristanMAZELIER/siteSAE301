<?php
/**
 * A02 — Fiche d'un lieu : informations (RG18), photo 360° et vidéo (RG19), flèches de déplacement et
 * points d'information placés sur la photo (RG05), position sur le plan du niveau, suppression (RG06).
 *
 * Sans JavaScript, chaque formulaire est envoyé normalement et les angles se saisissent en degrés.
 * Avec JavaScript (admin/lieu.js), les flèches et points s'ajoutent sans recharger la page et
 * « Viser sur la photo » remplit les angles d'un clic dans la visionneuse 360°.
 *
 * @var \App\Model\Salle|null                    $salle
 * @var array<string, mixed>|null                $detail
 * @var string                                   $photo
 * @var array<string, mixed>                     $valeurs
 * @var array<string, string>                    $erreurs
 * @var array<string, string>                    $erreurs_panorama  formulaire « Photo 360° »
 * @var array<string, string>                    $erreurs_video     formulaire « Vidéo »
 * @var array<string, mixed>                     $valeurs_video
 * @var list<\App\Model\Salle>                   $autres
 * @var array<int, array<string, mixed>>         $niveaux
 * @var list<array<string, mixed>>               $plans
 * @var list<\App\Model\Enum\Departement>        $departements
 * @var list<\App\Model\Enum\TypeSalle>          $types
 * @var int                                      $video_max
 * @var int                                      $image_max
 */

use App\Controller\Admin\LieuController;

$id = $salle?->getId();
$action = url('admin/lieu.php' . ($id !== null ? '?id=' . $id : ''));
$valeur = static fn (string $champ, string $defaut): string => ancienne($valeurs, $champ, $defaut);
$aVideo = $salle !== null && $salle->getVideo() !== null;
$etageCourant = (int) $valeur('etage', (string) ($salle?->getEtage() ?? 0));
$niveauxChoix = $niveaux;
if (!array_key_exists($etageCourant, $niveauxChoix)) {
    $niveauxChoix[$etageCourant] = ['nom' => nom_niveau($etageCourant)];
    ksort($niveauxChoix);
}

// Lieux de destination groupés par niveau (liste des flèches).
$destinations = [];
foreach ($autres as $autre) {
    $destinations[$autre->getEtage()][] = $autre;
}
ksort($destinations);
$optionsDestinations = static function (?int $selection) use ($destinations): string {
    $html = '';
    foreach ($destinations as $etage => $lieux) {
        $html .= '<optgroup label="' . e(nom_niveau((int) $etage)) . '">';
        foreach ($lieux as $lieu) {
            $html .= '<option value="' . e($lieu->getId()) . '"' . selected($lieu->getId() === $selection) . '>' . e($lieu->getNom()) . '</option>';
        }
        $html .= '</optgroup>';
    }

    return $html;
};

/**
 * Champs d'angle en degrés + bouton « Viser sur la photo » (affiché par JavaScript si WebGL est disponible).
 * Le jeton __ID__ des gabarits <template> est remplacé par l'identifiant réel côté JavaScript.
 */
$champsAngles = static function (string $prefixe, string $yaw, string $pitch, string $type, string $libelle): string {
    ob_start(); ?>
                <fieldset class="groupe-champs groupe-champs--angles">
                    <legend class="groupe-champs__titre">Position sur la photo 360°</legend>
                    <div class="grille-champs grille-champs--angles">
                        <div class="champ">
                            <label class="champ__label" for="<?= e($prefixe) ?>-yaw">Horizontal (yaw), en degrés</label>
                            <input class="champ__entree" type="number" id="<?= e($prefixe) ?>-yaw" name="yaw" value="<?= e($yaw) ?>" min="-180" max="180" step="0.1" required inputmode="decimal" aria-describedby="aide-angles" data-angle="yaw">
                        </div>
                        <div class="champ">
                            <label class="champ__label" for="<?= e($prefixe) ?>-pitch">Vertical (pitch), en degrés</label>
                            <input class="champ__entree" type="number" id="<?= e($prefixe) ?>-pitch" name="pitch" value="<?= e($pitch) ?>" min="-90" max="90" step="0.1" required inputmode="decimal" aria-describedby="aide-angles" data-angle="pitch">
                        </div>
                    </div>
                    <button type="button" class="bouton bouton--petit" data-viser="<?= e($type) ?>" data-viser-yaw="<?= e($prefixe) ?>-yaw" data-viser-pitch="<?= e($prefixe) ?>-pitch" data-viser-libelle="<?= e($libelle) ?>" hidden>
                        <?= icone('cible') ?>Viser sur la photo
                    </button>
                </fieldset>
<?php
    return (string) ob_get_clean();
};

/** Élément de la liste des flèches (aussi utilisé, vide, comme gabarit <template>). */
$elementLien = static function (array $lien, ?int $etageSalle) use ($action, $optionsDestinations, $champsAngles): string {
    $idLien = (string) $lien['id'];
    $gabarit = $idLien === '__ID__';
    $changement = !$gabarit && $lien['etage_arrivee'] !== null && $lien['etage_arrivee'] !== $etageSalle;
    ob_start(); ?>
            <li class="repere repere--lien" id="lien-<?= e($idLien) ?>" data-lien="<?= e($idLien) ?>">
                <div class="repere__resume">
                    <span class="repere__icone" aria-hidden="true"><?= icone('fleche-haut') ?></span>
                    <div class="repere__texte">
                        <h4 class="repere__titre">Vers <span data-champ="nom_arrivee"><?= e($gabarit ? '' : (string) $lien['nom_arrivee']) ?></span></h4>
                        <p class="repere__meta">
                            <span data-champ="niveau_arrivee"><?= e($gabarit || $lien['etage_arrivee'] === null ? '' : nom_niveau((int) $lien['etage_arrivee'])) ?></span>
                            <span class="badge badge--info" data-changement-etage<?= $changement ? '' : ' hidden' ?>><?= icone('etage') ?>Changement d’étage</span>
                            · <span data-champ="angles"><?= e($gabarit ? '' : sprintf('%s° / %s°', degres((float) $lien['yaw']), degres((float) $lien['pitch']))) ?></span>
                        </p>
                    </div>
                </div>
                <details class="depliant repere__edition">
                    <summary class="depliant__titre"><?= icone('crayon') ?>Modifier<span class="visuellement-cache"> la flèche vers <span data-champ="nom_arrivee_cache"><?= e($gabarit ? '' : (string) $lien['nom_arrivee']) ?></span></span></summary>
                    <form class="formulaire repere__formulaire" method="post" action="<?= e($action) ?>" data-formulaire-lien="modifier" novalidate>
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="lien_modifier">
                        <input type="hidden" name="lien" value="<?= e($idLien) ?>">
                        <div class="champ">
                            <label class="champ__label" for="lien-<?= e($idLien) ?>-arrivee">Lieu de destination</label>
                            <select class="champ__entree" id="lien-<?= e($idLien) ?>-arrivee" name="id_arrivee" required>
                                <?= $optionsDestinations($gabarit ? null : (int) $lien['id_arrivee']) ?>
                            </select>
                        </div>
<?= $champsAngles('lien-' . $idLien, $gabarit ? '' : degres((float) $lien['yaw']), $gabarit ? '' : degres((float) $lien['pitch']), 'lien', 'Flèche à replacer') ?>
                        <div class="formulaire__retour" data-retour role="status"></div>
                        <div class="formulaire__actions">
                            <button type="submit" class="bouton bouton--petit bouton--principal"><?= icone('enregistrer') ?>Enregistrer la flèche</button>
                        </div>
                    </form>
                </details>
                <form class="formulaire-en-ligne repere__suppression" method="post" action="<?= e($action) ?>" data-formulaire-lien="supprimer"
                      data-confirmer="Supprimer cette flèche de déplacement ?">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="lien_supprimer">
                    <input type="hidden" name="lien" value="<?= e($idLien) ?>">
                    <div class="case-a-cocher case-a-cocher--petite">
                        <input type="checkbox" id="lien-<?= e($idLien) ?>-retour" name="retour" value="1">
                        <label for="lien-<?= e($idLien) ?>-retour">Supprimer aussi la flèche retour</label>
                    </div>
                    <button type="submit" class="bouton bouton--petit bouton--danger"><?= icone('poubelle') ?>Supprimer<span class="visuellement-cache"> la flèche</span></button>
                </form>
            </li>
<?php
    return (string) ob_get_clean();
};

/** Élément de la liste des points d'information (aussi utilisé, vide, comme gabarit <template>). */
$elementPoint = static function (array $point) use ($action, $champsAngles): string {
    $idPoint = (string) $point['id'];
    $gabarit = $idPoint === '__ID__';
    ob_start(); ?>
            <li class="repere repere--info" id="point-<?= e($idPoint) ?>" data-point="<?= e($idPoint) ?>">
                <div class="repere__resume">
                    <span class="repere__icone repere__icone--info" aria-hidden="true"><?= icone('info') ?></span>
                    <div class="repere__texte">
                        <h4 class="repere__titre" data-champ="titre"><?= e($gabarit ? '' : (string) $point['titre']) ?></h4>
                        <p class="repere__extrait" data-champ="extrait"><?= e($gabarit ? '' : extrait((string) $point['contenu'], 140)) ?></p>
                        <p class="repere__meta"><span data-champ="angles"><?= e($gabarit ? '' : sprintf('%s° / %s°', degres((float) $point['yaw']), degres((float) $point['pitch']))) ?></span></p>
                    </div>
                </div>
                <details class="depliant repere__edition">
                    <summary class="depliant__titre"><?= icone('crayon') ?>Modifier<span class="visuellement-cache"> le point « <span data-champ="titre_cache"><?= e($gabarit ? '' : (string) $point['titre']) ?></span> »</span></summary>
                    <form class="formulaire repere__formulaire" method="post" action="<?= e($action) ?>" data-formulaire-point="modifier" novalidate>
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="point_modifier">
                        <input type="hidden" name="point" value="<?= e($idPoint) ?>">
                        <div class="champ">
                            <label class="champ__label" for="point-<?= e($idPoint) ?>-titre">Titre <span class="champ__obligatoire">(obligatoire)</span></label>
                            <input class="champ__entree" type="text" id="point-<?= e($idPoint) ?>-titre" name="titre" value="<?= e($gabarit ? '' : (string) $point['titre']) ?>" minlength="2" maxlength="120" required>
                        </div>
                        <div class="champ">
                            <label class="champ__label" for="point-<?= e($idPoint) ?>-contenu">Texte affiché <span class="champ__obligatoire">(obligatoire)</span></label>
                            <textarea class="champ__entree" id="point-<?= e($idPoint) ?>-contenu" name="contenu" rows="4" minlength="5" maxlength="2000" required><?= e($gabarit ? '' : (string) $point['contenu']) ?></textarea>
                        </div>
<?= $champsAngles('point-' . $idPoint, $gabarit ? '' : degres((float) $point['yaw']), $gabarit ? '' : degres((float) $point['pitch']), 'info', 'Point à replacer') ?>
                        <div class="formulaire__retour" data-retour role="status"></div>
                        <div class="formulaire__actions">
                            <button type="submit" class="bouton bouton--petit bouton--principal"><?= icone('enregistrer') ?>Enregistrer le point</button>
                        </div>
                    </form>
                </details>
                <form class="formulaire-en-ligne repere__suppression" method="post" action="<?= e($action) ?>" data-formulaire-point="supprimer"
                      data-confirmer="Supprimer ce point d’information ?">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="point_supprimer">
                    <input type="hidden" name="point" value="<?= e($idPoint) ?>">
                    <button type="submit" class="bouton bouton--petit bouton--danger"><?= icone('poubelle') ?>Supprimer<span class="visuellement-cache"> le point d’information</span></button>
                </form>
            </li>
<?php
    return (string) ob_get_clean();
};

$plan = null;
foreach ($plans as $candidat) {
    if ($salle !== null && $candidat['etage'] === $salle->getEtage()) {
        $plan = $candidat;
    }
}
$libellesPhoto = ['disponible' => 'En ligne', 'a_venir' => 'Fichier à déposer', 'manquante' => 'Aucune photo'];
$classesPhoto = ['disponible' => 'validee', 'a_venir' => 'en_attente', 'manquante' => 'refusee'];
?>
<div class="admin-titre admin-titre--actions">
    <div>
        <p class="surtitre"><a href="<?= e(url('admin/lieux.php')) ?>">Lieux et étapes</a></p>
        <h1 data-titre-lieu><?= e($salle !== null ? $salle->getNom() : 'Nouveau lieu') ?></h1>
<?php if ($salle !== null): ?>
        <p class="chapo">
            <span class="pastille dep-<?= e($salle->getDepartement()->value) ?>" aria-hidden="true" data-pastille-lieu></span>
            <span data-resume-lieu><?= e($salle->getDepartement()->libelle()) ?> · <?= e(nom_niveau($salle->getEtage())) ?> · <?= e($salle->getType()->libelle()) ?></span>
            · photo 360° : <span class="etat etat--<?= e($classesPhoto[$photo]) ?>" data-etat-photo><?= e($libellesPhoto[$photo]) ?></span>
        </p>
<?php else: ?>
        <p class="chapo">Commencez par le nom, le niveau et la description du lieu. Vous pourrez ensuite déposer sa photo 360°, placer les flèches de déplacement et les points d’information.</p>
<?php endif; ?>
    </div>
<?php if ($salle !== null): ?>
    <a class="bouton" href="<?= e(url('visite.php?salle=' . $id)) ?>" target="_blank" rel="noopener"><?= icone('oeil') ?>Voir côté visiteur<span class="visuellement-cache"> (nouvel onglet)</span></a>
<?php endif; ?>
</div>

<?php if ($salle !== null): ?>
<nav class="sommaire-local" aria-label="Sections de la fiche">
    <ul>
        <li><a href="#informations">Informations</a></li>
        <li><a href="#medias">Photo 360° et vidéo</a></li>
        <li><a href="#liens">Flèches (<span data-nombre-liens><?= e(count($detail['liens'])) ?></span>)</a></li>
        <li><a href="#points">Points d’information (<span data-nombre-points><?= e(count($detail['points'])) ?></span>)</a></li>
        <li><a href="#position">Position sur le plan</a></li>
        <li><a href="#suppression">Suppression</a></li>
    </ul>
</nav>
<?php endif; ?>

<section class="admin-section carte" id="informations" aria-labelledby="titre-informations" tabindex="-1">
    <h2 id="titre-informations" class="admin-section__titre"><?= icone('lieu') ?>Informations</h2>
    <form class="formulaire" method="post" action="<?= e($action) ?>" data-formulaire-infos novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="enregistrer">
<?php if ($erreurs !== []): ?>
        <div class="alerte alerte--erreur" role="alert" tabindex="-1" data-resume-erreurs>
            <?= icone('alerte') ?>
            <div>
                <p><strong>Le lieu n’a pas été enregistré : <?= e(pluriel(count($erreurs), 'champ à corriger', 'champs à corriger')) ?>.</strong></p>
                <ul>
<?php foreach ($erreurs as $champ => $message): ?>
                    <li><a href="#lieu-<?= e(str_replace('_', '-', $champ)) ?>"><?= e($message) ?></a></li>
<?php endforeach; ?>
                </ul>
            </div>
        </div>
<?php endif; ?>
        <div class="grille-champs">
            <div class="champ">
                <label class="champ__label" for="lieu-nom">Nom du lieu <span class="champ__obligatoire">(obligatoire)</span></label>
                <input class="champ__entree" type="text" id="lieu-nom" name="nom" value="<?= e($valeur('nom', $salle?->getNom() ?? '')) ?>" minlength="2" maxlength="120" required<?= aria_erreur($erreurs, 'nom', 'lieu-nom', 'aide-lieu-nom') ?>>
                <p class="aide" id="aide-lieu-nom">Tel qu’il apparaît sur la porte ou sur le plan (ex. « Salle 112 — studio son »).</p>
                <?= message_erreur($erreurs, 'nom', 'lieu-nom') ?>
            </div>
            <div class="champ">
                <label class="champ__label" for="lieu-type">Type</label>
                <select class="champ__entree" id="lieu-type" name="type" aria-describedby="aide-lieu-type"<?= aria_erreur($erreurs, 'type', 'lieu-type') ?>>
<?php foreach ($types as $type): ?>
                    <option value="<?= e($type->value) ?>"<?= selected($valeur('type', $salle?->getType()->value ?? 'salle') === $type->value) ?>><?= e($type->libelle()) ?></option>
<?php endforeach; ?>
                </select>
                <p class="aide" id="aide-lieu-type">Les couloirs sont tracés en noir sur le plan et servent de passage entre deux étapes.</p>
                <?= message_erreur($erreurs, 'type', 'lieu-type') ?>
            </div>
            <div class="champ">
                <label class="champ__label" for="lieu-departement">Département</label>
                <select class="champ__entree" id="lieu-departement" name="departement"<?= aria_erreur($erreurs, 'departement', 'lieu-departement') ?>>
<?php foreach ($departements as $departement): ?>
                    <option value="<?= e($departement->value) ?>"<?= selected($valeur('departement', $salle?->getDepartement()->value ?? 'commun') === $departement->value) ?>><?= e($departement->libelle()) ?></option>
<?php endforeach; ?>
                </select>
                <?= message_erreur($erreurs, 'departement', 'lieu-departement') ?>
            </div>
            <div class="champ">
                <label class="champ__label" for="lieu-etage">Niveau</label>
                <select class="champ__entree" id="lieu-etage" name="etage"<?= aria_erreur($erreurs, 'etage', 'lieu-etage') ?>>
<?php foreach ($niveauxChoix as $etage => $niveau): ?>
                    <option value="<?= e($etage) ?>"<?= selected($etage === $etageCourant) ?>><?= e((string) $niveau['nom']) ?></option>
<?php endforeach; ?>
                </select>
                <?= message_erreur($erreurs, 'etage', 'lieu-etage') ?>
            </div>
        </div>

        <div class="case-a-cocher">
            <input type="hidden" name="accessible_pmr" value="0">
            <input type="checkbox" id="lieu-accessible-pmr" name="accessible_pmr" value="1" aria-describedby="aide-lieu-pmr"<?= checked($valeur('accessible_pmr', ($salle?->isAccessiblePmr() ?? true) ? '1' : '0') === '1') ?>>
            <label for="lieu-accessible-pmr">Accessible en fauteuil roulant</label>
            <p class="aide" id="aide-lieu-pmr">Décochez si l’accès demande des marches : le lieu est alors écarté du parcours adapté aux personnes à mobilité réduite.</p>
        </div>

        <div class="champ">
            <label class="champ__label" for="lieu-description">Description textuelle <span class="champ__obligatoire">(obligatoire)</span></label>
            <textarea class="champ__entree" id="lieu-description" name="description" rows="5" minlength="10" maxlength="2000" required data-compteur-source="compteur-lieu-description"<?= aria_erreur($erreurs, 'description', 'lieu-description', 'aide-lieu-description compteur-lieu-description') ?>><?= e($valeur('description', $salle?->getDescription() ?? '')) ?></textarea>
            <p class="aide" id="aide-lieu-description">Décrivez ce que l’on voit et ce que l’on y fait : ce texte remplace la photo 360° pour les lecteurs d’écran et quand la photo ne peut pas s’afficher (RG18).</p>
            <p class="champ__compteur" id="compteur-lieu-description" data-compteur>0 / 2000 caractères</p>
            <?= message_erreur($erreurs, 'description', 'lieu-description') ?>
        </div>

        <div class="champ">
            <label class="champ__label" for="lieu-panorama">Fichier de la photo 360° <span class="champ__facultatif">(facultatif)</span></label>
            <input class="champ__entree champ__entree--code" type="text" id="lieu-panorama" name="panorama" value="<?= e($valeur('panorama', $salle?->getPanorama() ?? '')) ?>" maxlength="120" pattern="[A-Za-z0-9][A-Za-z0-9._\-]*\.webp" spellcheck="false" autocomplete="off"<?= aria_erreur($erreurs, 'panorama', 'lieu-panorama', 'aide-lieu-panorama') ?>>
            <p class="aide" id="aide-lieu-panorama">Nom du fichier .webp attendu dans <code>public/uploads/panoramas/</code> (ex. <code>mmi-studio.webp</code>). Il est rempli automatiquement quand vous déposez la photo ci-dessous. Sans fichier, la visite affiche un visuel provisoire.</p>
            <?= message_erreur($erreurs, 'panorama', 'lieu-panorama') ?>
        </div>

<?php if ($aVideo): ?>
        <div class="champ">
            <label class="champ__label" for="lieu-video-description">Description de la vidéo <span class="champ__obligatoire">(obligatoire)</span></label>
            <textarea class="champ__entree" id="lieu-video-description" name="video_description" rows="3" minlength="10" maxlength="500" required<?= aria_erreur($erreurs, 'video_description', 'lieu-video-description', 'aide-lieu-video-description') ?>><?= e($valeur('video_description', $salle->getVideoDescription() ?? '')) ?></textarea>
            <p class="aide" id="aide-lieu-video-description">Résumé de ce que montre et dit la vidéo, pour les personnes qui ne peuvent pas la regarder (RG18).</p>
            <?= message_erreur($erreurs, 'video_description', 'lieu-video-description') ?>
        </div>
<?php endif; ?>

        <div class="formulaire__retour" data-retour role="status"></div>
        <div class="formulaire__actions">
            <button type="submit" class="bouton bouton--principal"><?= icone('enregistrer') ?><?= $salle !== null ? 'Enregistrer les informations' : 'Créer le lieu' ?></button>
<?php if ($salle === null): ?>
            <a class="bouton bouton--discret" href="<?= e(url('admin/lieux.php')) ?>">Annuler</a>
<?php endif; ?>
        </div>
    </form>
</section>

<?php if ($salle !== null && $detail !== null): ?>
<section class="admin-section carte" id="medias" aria-labelledby="titre-medias" tabindex="-1">
    <h2 id="titre-medias" class="admin-section__titre"><?= icone('image') ?>Photo 360° et vidéo</h2>

    <div class="medias">
        <div class="medias__bloc">
            <h3 class="medias__titre">Photo 360°</h3>
            <p class="medias__etat">
                <span class="etat etat--<?= e($classesPhoto[$photo]) ?>"><?= e($libellesPhoto[$photo]) ?></span>
                <?= e(LieuController::ETATS_PHOTO[$photo]) ?>
            </p>
<?php if ($detail['panorama']['fichier'] !== ''): ?>
            <p class="medias__fichier">Fichier : <code><?= e((string) $detail['panorama']['fichier']) ?></code>
<?php if ($detail['panorama']['disponible']): ?>
                — <a href="<?= e((string) $detail['panorama']['url']) ?>" target="_blank" rel="noopener">ouvrir l’image<span class="visuellement-cache"> équirectangulaire (nouvel onglet)</span></a>
<?php endif; ?>
            </p>
<?php endif; ?>
            <form class="formulaire" method="post" action="<?= e($action) ?>" enctype="multipart/form-data">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="panorama">
                <div class="champ">
                    <label class="champ__label" for="lieu-fichier-panorama"><?= $detail['panorama']['disponible'] ? 'Remplacer la photo 360°' : 'Déposer la photo 360°' ?></label>
                    <input class="champ__entree champ__entree--fichier" type="file" id="lieu-fichier-panorama" name="fichier" accept="image/jpeg,image/png,image/webp" required<?= aria_erreur($erreurs_panorama, 'fichier', 'lieu-fichier-panorama', 'aide-lieu-fichier-panorama') ?>>
                    <p class="aide" id="aide-lieu-fichier-panorama">Image équirectangulaire au rapport 2:1 (JPEG, PNG ou WebP, <?= e(nombre($image_max / 1048576)) ?> Mo maximum). Elle est convertie en WebP 4096 × 2048 px et en version mobile 2048 × 1024 px (RG19). Le centre de l’image doit regarder vers le nord du plan.</p>
                    <?= message_erreur($erreurs_panorama, 'fichier', 'lieu-fichier-panorama') ?>
                </div>
                <div class="formulaire__actions">
                    <button type="submit" class="bouton bouton--principal"><?= icone('televerser') ?>Envoyer la photo</button>
                </div>
            </form>
        </div>

        <div class="medias__bloc">
            <h3 class="medias__titre">Vidéo d’accompagnement <span class="champ__facultatif">(facultative)</span></h3>
<?php if ($detail['video'] !== null): ?>
<?php $video = $detail['video']; ?>
<?php if ($video['disponible']): ?>
            <video class="medias__video" controls preload="none" width="640" height="360"<?= $video['poster'] !== null ? ' poster="' . e($video['poster']) . '"' : '' ?>>
                <source src="<?= e($video['url']) ?>" type="video/webm">
<?php if ($video['sous_titres'] !== null): ?>
                <track kind="subtitles" src="<?= e($video['sous_titres']) ?>" srclang="fr" label="Français" default>
<?php endif; ?>
            </video>
<?php else: ?>
            <p class="alerte alerte--avertissement"><?= icone('alerte') ?><span>Le fichier <code><?= e((string) $salle->getVideo()) ?></code> est introuvable sur le serveur : déposez-le à nouveau.</span></p>
<?php endif; ?>
            <ul class="liste-verifications">
                <li><?= icone($video['sous_titres'] !== null ? 'succes' : 'alerte') ?>Sous-titres WebVTT : <?= $video['sous_titres'] !== null ? 'présents' : '<strong>manquants</strong>' ?></li>
                <li><?= icone($video['poster'] !== null ? 'succes' : 'info') ?>Image d’aperçu : <?= $video['poster'] !== null ? 'présente' : 'aucune (facultative)' ?></li>
                <li><?= icone('succes') ?>Lecture uniquement au clic, sans son automatique</li>
            </ul>
            <form class="formulaire-en-ligne" method="post" action="<?= e($action) ?>" data-confirmer="Supprimer la vidéo, ses sous-titres et son image d’aperçu ?">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="supprimer_video">
                <button type="submit" class="bouton bouton--petit bouton--danger"><?= icone('poubelle') ?>Supprimer la vidéo</button>
            </form>
<?php else: ?>
            <p class="medias__etat">Aucune vidéo pour ce lieu.</p>
<?php endif; ?>
            <details class="depliant"<?= $erreurs_video !== [] ? ' open' : '' ?>>
                <summary class="depliant__titre"><?= icone('video') ?><?= $detail['video'] === null ? 'Ajouter une vidéo' : 'Remplacer la vidéo' ?></summary>
                <form class="formulaire" method="post" action="<?= e($action) ?>" enctype="multipart/form-data">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="video">
                    <div class="champ">
                        <label class="champ__label" for="lieu-fichier-video">Vidéo WebM <span class="champ__obligatoire">(obligatoire)</span></label>
                        <input class="champ__entree champ__entree--fichier" type="file" id="lieu-fichier-video" name="fichier" accept="video/webm,.webm" required<?= aria_erreur($erreurs_video, 'fichier', 'lieu-fichier-video', 'aide-lieu-fichier-video') ?>>
                        <p class="aide" id="aide-lieu-fichier-video">Format WebM, <?= e(nombre($video_max / 1048576)) ?> Mo maximum (RG19). Elle ne se lance qu’au clic du visiteur.</p>
                        <?= message_erreur($erreurs_video, 'fichier', 'lieu-fichier-video') ?>
                    </div>
                    <div class="champ">
                        <label class="champ__label" for="lieu-fichier-sous-titres">Sous-titres WebVTT <span class="champ__obligatoire">(obligatoire)</span></label>
                        <input class="champ__entree champ__entree--fichier" type="file" id="lieu-fichier-sous-titres" name="sous_titres" accept=".vtt,text/vtt" required aria-describedby="aide-lieu-fichier-sous-titres">
                        <p class="aide" id="aide-lieu-fichier-sous-titres">Fichier .vtt commençant par « WEBVTT » (RG18).</p>
                    </div>
                    <div class="champ">
                        <label class="champ__label" for="lieu-fichier-poster">Image d’aperçu <span class="champ__facultatif">(facultative)</span></label>
                        <input class="champ__entree champ__entree--fichier" type="file" id="lieu-fichier-poster" name="poster" accept="image/jpeg,image/png,image/webp">
                    </div>
                    <div class="champ">
                        <label class="champ__label" for="lieu-video-description-envoi">Description de la vidéo <span class="champ__obligatoire">(obligatoire)</span></label>
                        <textarea class="champ__entree" id="lieu-video-description-envoi" name="video_description" rows="3" minlength="10" maxlength="500" required<?= aria_erreur($erreurs_video, 'video_description', 'lieu-video-description-envoi', 'aide-lieu-video-description-envoi') ?>><?= e(ancienne($valeurs_video, 'video_description', $salle->getVideoDescription() ?? '')) ?></textarea>
                        <p class="aide" id="aide-lieu-video-description-envoi">Ce que montre et dit la vidéo, en quelques phrases (RG18).</p>
                        <?= message_erreur($erreurs_video, 'video_description', 'lieu-video-description-envoi') ?>
                    </div>
                    <div class="formulaire__actions">
                        <button type="submit" class="bouton bouton--principal"><?= icone('televerser') ?>Envoyer la vidéo</button>
                    </div>
                </form>
            </details>
        </div>
    </div>
</section>

<section class="admin-section carte" id="reperes" aria-labelledby="titre-reperes">
    <h2 id="titre-reperes" class="admin-section__titre"><?= icone('cible') ?>Repères sur la photo 360°</h2>
    <p id="aide-angles" class="aide aide--bloc">Les angles sont en degrés. Horizontal (yaw) : 0° au centre de la photo, c’est-à-dire vers le nord du plan, positif vers la droite (de −180° à 180°). Vertical (pitch) : 0° à l’horizon, positif vers le haut (de −90° à 90°).</p>

    <div class="editeur-360" data-editeur hidden>
        <div class="visionneuse__cadre editeur-360__cadre" data-editeur-cadre>
            <div class="visionneuse__repli" data-visionneuse-repli></div>
            <div class="visionneuse__commandes" role="toolbar" aria-label="Commandes de la photo 360°" data-commandes hidden>
                <button type="button" class="bouton-icone" data-commande="zoom-plus"><?= icone('plus') ?><span class="visuellement-cache">Zoomer</span></button>
                <button type="button" class="bouton-icone" data-commande="zoom-moins"><?= icone('moins') ?><span class="visuellement-cache">Dézoomer</span></button>
                <button type="button" class="bouton-icone" data-commande="recentrer"><?= icone('recentrer') ?><span class="visuellement-cache">Recentrer la vue</span></button>
                <button type="button" class="bouton-icone" data-commande="plein-ecran" aria-pressed="false"><?= icone('plein-ecran') ?><span class="visuellement-cache">Plein écran</span></button>
            </div>
        </div>
        <p class="visionneuse__aide" id="aide-editeur-360"><?= icone('info') ?><span>Faites glisser la photo ou utilisez les flèches du clavier pour regarder autour. « Viser sur la photo » : cliquez à l’endroit voulu, ou centrez la vue et appuyez sur Entrée (Échap pour annuler). Un clic sur un repère ouvre sa fiche.</span></p>
<?php if (!$detail['panorama']['disponible']): ?>
        <p class="alerte alerte--info"><?= icone('info') ?><span>Visuel provisoire : tant que la photo n’est pas déposée, placez les repères d’après l’orientation (0° = nord du plan, 90° = est).</span></p>
<?php endif; ?>
    </div>

    <div class="reperes">
        <section class="reperes__colonne" id="liens" aria-labelledby="titre-liens" tabindex="-1">
            <h3 id="titre-liens" class="reperes__titre"><?= icone('fleche-haut') ?>Flèches de déplacement</h3>
            <p class="aide">Une flèche par lieu voisin accessible depuis cette photo (RG05). Les flèches vers un autre niveau sont signalées « changement d’étage » au visiteur.</p>
            <p class="etat-vide etat-vide--compact" data-vide-liens<?= $detail['liens'] === [] ? '' : ' hidden' ?>>Aucune flèche : le visiteur ne pourra pas quitter ce lieu en navigation libre.</p>
            <ol class="liste-reperes" data-liste-liens>
<?php foreach ($detail['liens'] as $lien): ?>
<?= $elementLien($lien, $salle->getEtage()) ?>
<?php endforeach; ?>
            </ol>

            <details class="depliant depliant--ajout" id="nouveau-lien"<?= $detail['liens'] === [] ? ' open' : '' ?>>
                <summary class="depliant__titre"><?= icone('plus') ?>Ajouter une flèche</summary>
<?php if ($autres === []): ?>
                <p class="aide">Créez d’abord un autre lieu : une flèche relie deux lieux.</p>
<?php else: ?>
                <form class="formulaire" method="post" action="<?= e($action) ?>" data-formulaire-lien="ajouter" novalidate>
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="lien_ajouter">
                    <div class="champ">
                        <label class="champ__label" for="nouveau-lien-arrivee">Lieu de destination <span class="champ__obligatoire">(obligatoire)</span></label>
                        <select class="champ__entree" id="nouveau-lien-arrivee" name="id_arrivee" required>
                            <option value="">Choisir un lieu…</option>
                            <?= $optionsDestinations(null) ?>
                        </select>
                    </div>
<?= $champsAngles('nouveau-lien', '0', '-10', 'lien', 'Nouvelle flèche') ?>
                    <div class="case-a-cocher">
                        <input type="checkbox" id="nouveau-lien-retour" name="retour" value="1" checked aria-describedby="aide-nouveau-lien-retour">
                        <label for="nouveau-lien-retour">Créer aussi la flèche retour</label>
                        <p class="aide" id="aide-nouveau-lien-retour">Elle est placée à l’opposé (yaw + 180°) sur la photo du lieu de destination : vérifiez-la ensuite depuis sa fiche.</p>
                    </div>
                    <div class="formulaire__retour" data-retour role="status"></div>
                    <div class="formulaire__actions">
                        <button type="submit" class="bouton bouton--principal"><?= icone('plus') ?>Ajouter la flèche</button>
                    </div>
                </form>
<?php endif; ?>
            </details>
        </section>

        <section class="reperes__colonne" id="points" aria-labelledby="titre-points" tabindex="-1">
            <h3 id="titre-points" class="reperes__titre"><?= icone('info') ?>Points d’information</h3>
            <p class="aide">Une explication courte attachée à un objet de la photo (machine, maquette, affiche…). Le texte est lu tel quel par les lecteurs d’écran.</p>
            <p class="etat-vide etat-vide--compact" data-vide-points<?= $detail['points'] === [] ? '' : ' hidden' ?>>Aucun point d’information pour ce lieu.</p>
            <ol class="liste-reperes" data-liste-points>
<?php foreach ($detail['points'] as $point): ?>
<?= $elementPoint($point) ?>
<?php endforeach; ?>
            </ol>

            <details class="depliant depliant--ajout" id="nouveau-point">
                <summary class="depliant__titre"><?= icone('plus') ?>Ajouter un point d’information</summary>
                <form class="formulaire" method="post" action="<?= e($action) ?>" data-formulaire-point="ajouter" novalidate>
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="point_ajouter">
                    <div class="champ">
                        <label class="champ__label" for="nouveau-point-titre">Titre <span class="champ__obligatoire">(obligatoire)</span></label>
                        <input class="champ__entree" type="text" id="nouveau-point-titre" name="titre" minlength="2" maxlength="120" required>
                    </div>
                    <div class="champ">
                        <label class="champ__label" for="nouveau-point-contenu">Texte affiché <span class="champ__obligatoire">(obligatoire)</span></label>
                        <textarea class="champ__entree" id="nouveau-point-contenu" name="contenu" rows="4" minlength="5" maxlength="2000" required></textarea>
                    </div>
<?= $champsAngles('nouveau-point', '0', '0', 'info', 'Nouveau point') ?>
                    <div class="formulaire__retour" data-retour role="status"></div>
                    <div class="formulaire__actions">
                        <button type="submit" class="bouton bouton--principal"><?= icone('plus') ?>Ajouter le point</button>
                    </div>
                </form>
            </details>
        </section>
    </div>

    <template id="tpl-lien"><?= $elementLien(['id' => '__ID__'], $salle->getEtage()) ?></template>
    <template id="tpl-point"><?= $elementPoint(['id' => '__ID__']) ?></template>
</section>

<section class="admin-section carte" id="position" aria-labelledby="titre-position" tabindex="-1">
    <h2 id="titre-position" class="admin-section__titre"><?= icone('plan') ?>Position sur le plan</h2>
    <p class="aide">Le repère situe le lieu sur la mini-carte de la visite. Les valeurs sont en pourcentage de la largeur et de la hauteur du plan du niveau.</p>
<?php $positionne = $salle->getPlanX() !== null && $salle->getPlanY() !== null; ?>
    <div class="position">
<?php if ($plan !== null): ?>
        <figure class="position__plan">
            <svg class="position__svg" viewBox="0 0 <?= e($plan['largeur']) ?> <?= e($plan['hauteur']) ?>" role="img" aria-labelledby="legende-position" data-plan data-largeur="<?= e($plan['largeur']) ?>" data-hauteur="<?= e($plan['hauteur']) ?>">
                <image href="<?= e($plan['plan']) ?>" x="0" y="0" width="<?= e($plan['largeur']) ?>" height="<?= e($plan['hauteur']) ?>"/>
                <g class="position__repere" data-repere-plan visibility="<?= $positionne ? 'visible' : 'hidden' ?>">
                    <circle cx="<?= e($positionne ? round((float) $salle->getPlanX() / 100 * $plan['largeur'], 1) : 0) ?>" cy="<?= e($positionne ? round((float) $salle->getPlanY() / 100 * $plan['hauteur'], 1) : 0) ?>" r="18" class="position__halo"/>
                    <circle cx="<?= e($positionne ? round((float) $salle->getPlanX() / 100 * $plan['largeur'], 1) : 0) ?>" cy="<?= e($positionne ? round((float) $salle->getPlanY() / 100 * $plan['hauteur'], 1) : 0) ?>" r="9" class="position__point dep-<?= e($salle->getDepartement()->value) ?>"/>
                </g>
            </svg>
            <figcaption id="legende-position" data-legende-position>
<?php if ($positionne): ?>
                Plan du <?= e(mb_strtolower($plan['nom'])) ?> : « <?= e($salle->getNom()) ?> » est placé à <?= e(nombre((float) $salle->getPlanX(), 1)) ?> % depuis la gauche et <?= e(nombre((float) $salle->getPlanY(), 1)) ?> % depuis le haut.
<?php else: ?>
                Plan du <?= e(mb_strtolower($plan['nom'])) ?> : « <?= e($salle->getNom()) ?> » n’est pas encore placé.
<?php endif; ?>
            </figcaption>
        </figure>
<?php else: ?>
        <p class="alerte alerte--info"><?= icone('info') ?><span>Aucun plan n’est configuré pour le niveau « <?= e(nom_niveau($salle->getEtage())) ?> » (fichier <code>config/config.php</code>, clé <code>niveaux</code>).</span></p>
<?php endif; ?>
        <div class="position__formulaires">
            <form class="formulaire" method="post" action="<?= e($action) ?>" data-formulaire-position novalidate>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="position">
                <div class="grille-champs grille-champs--angles">
                    <div class="champ">
                        <label class="champ__label" for="lieu-plan-x">Depuis la gauche (%)</label>
                        <input class="champ__entree" type="number" id="lieu-plan-x" name="plan_x" value="<?= e($positionne ? (string) round((float) $salle->getPlanX(), 2) : '') ?>" min="0" max="100" step="0.01" required inputmode="decimal">
                    </div>
                    <div class="champ">
                        <label class="champ__label" for="lieu-plan-y">Depuis le haut (%)</label>
                        <input class="champ__entree" type="number" id="lieu-plan-y" name="plan_y" value="<?= e($positionne ? (string) round((float) $salle->getPlanY(), 2) : '') ?>" min="0" max="100" step="0.01" required inputmode="decimal">
                    </div>
                </div>
<?php if ($plan !== null): ?>
                <p class="aide" data-aide-plan hidden>Astuce : cliquez sur le plan pour remplir ces deux valeurs.</p>
<?php endif; ?>
                <div class="formulaire__retour" data-retour role="status"></div>
                <div class="formulaire__actions">
                    <button type="submit" class="bouton bouton--principal"><?= icone('enregistrer') ?>Enregistrer la position</button>
                </div>
            </form>
            <form class="formulaire-en-ligne" method="post" action="<?= e($action) ?>" data-formulaire-position-retirer<?= $positionne ? '' : ' hidden' ?>>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="position">
                <input type="hidden" name="retirer" value="1">
                <button type="submit" class="bouton bouton--petit bouton--discret"><?= icone('fermer') ?>Retirer le lieu du plan</button>
            </form>
        </div>
    </div>
</section>

<section class="admin-section carte carte--danger" id="suppression" aria-labelledby="titre-suppression" tabindex="-1">
    <h2 id="titre-suppression" class="admin-section__titre"><?= icone('poubelle') ?>Supprimer ce lieu</h2>
<?php if ($detail['formations'] !== []): ?>
    <p class="alerte alerte--avertissement"><?= icone('cadenas') ?><span>Suppression impossible : ce lieu fait partie <?= count($detail['formations']) > 1 ? 'des parcours' : 'du parcours' ?> <?= e(implode(', ', array_map(static fn (string $nom): string => '« ' . $nom . ' »', $detail['formations']))) ?>. Retirez-le d’abord <?= count($detail['formations']) > 1 ? 'de ces parcours' : 'de ce parcours' ?> (RG06).</span></p>
    <p><a href="<?= e(url('admin/formations.php')) ?>">Gérer les parcours des formations</a></p>
<?php else: ?>
    <p>La suppression est définitive : les flèches qui partent de ce lieu ou y mènent, ses points d’information, ses médias, ses contributions et ses statistiques de passage seront aussi supprimés.</p>
    <form class="formulaire-en-ligne" method="post" action="<?= e($action) ?>"
          data-confirmer="<?= e(sprintf('Supprimer définitivement « %s » ? Cette action ne peut pas être annulée.', $salle->getNom())) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="supprimer">
        <button type="submit" class="bouton bouton--danger"><?= icone('poubelle') ?>Supprimer « <span data-nom-lieu><?= e($salle->getNom()) ?></span> »</button>
    </form>
<?php endif; ?>
</section>
<?php endif; ?>
