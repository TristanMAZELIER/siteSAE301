<?php
/**
 * Demandes de modification : valeur actuelle / proposition, contrôles, valeur retenue modifiable
 * (champ « valeur_retenue » du MLD), position d'un point d'information ajustable sur la vue 360°.
 *
 * @var string                $etat
 * @var array<string, string> $etats
 * @var list<array{demande: \App\Model\DemandeModification, actuelle: string|null, controles: list<array<string, string>>, point: array<string, mixed>|null, retenu: array<string, mixed>|null}> $elements
 * @var array<string, int>    $par_etat
 * @var list<string>          $motifs
 * @var array<int, string>    $logins
 * @var string                $chemin
 * @var array{id: int, secondes: int}|null $annulation décision encore annulable (parcours sans JavaScript)
 */

use App\Core\View;
use App\Model\Enum\EtatDemande;

$enAttente = $etat === 'en_attente';
$nombre = count($elements);
$action = url($chemin);
$longueurs = ['nom' => 120, 'description' => 2000, 'video_description' => 500];
?>
<div class="admin-titre">
    <p class="surtitre">Modération</p>
    <h1>Demandes de modification</h1>
    <p class="chapo">Les visiteurs proposent des corrections ou de nouveaux points d’information. Comparez avec la valeur actuelle, ajustez si besoin la valeur retenue, puis acceptez (mise en ligne immédiate) ou refusez avec un motif.</p>
</div>

<nav class="onglets" aria-label="Demandes par état">
    <ul class="onglets__liste">
<?php foreach ($etats as $cle => $libelle): ?>
        <li><a class="onglets__lien" href="<?= e(url('admin/demandes.php' . ($cle !== 'en_attente' ? '?etat=' . $cle : ''))) ?>"<?= $cle === $etat ? ' aria-current="page"' : '' ?>><?= e($libelle) ?> <span class="onglets__compteur" data-compteur-etat="<?= e($cle) ?>"><?= e(nombre($par_etat[$cle] ?? 0)) ?></span></a></li>
<?php endforeach; ?>
    </ul>
</nav>

<p class="barre-outils__resume" data-resume><?= e(pluriel($nombre, 'demande')) ?><?= $enAttente && $nombre > 1 ? ', de la plus ancienne à la plus récente' : '' ?>.</p>

<?php if ($annulation !== null): ?>
<form class="annulation" method="post" action="<?= e($action) ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="annuler">
    <input type="hidden" name="id" value="<?= e($annulation['id']) ?>">
    <p class="annulation__texte"><?= icone('horloge') ?>Une erreur ? La décision peut encore être annulée pendant quelques secondes.</p>
    <button type="submit" class="bouton bouton--petit"><?= icone('annuler') ?>Annuler la décision</button>
</form>
<?php endif; ?>

<h2 class="visuellement-cache" id="titre-file">Demandes : <?= e(mb_strtolower($etats[$etat])) ?></h2>
<p class="etat-vide" data-file-vide<?= $nombre > 0 ? ' hidden' : '' ?>><?= icone('succes') ?><?= $enAttente ? 'Aucune demande n’attend de décision.' : 'Aucune demande dans cette catégorie.' ?></p>
<ol class="file-moderation" aria-labelledby="titre-file" data-file>
<?php foreach ($elements as $index => $element): ?>
<?php
    $d = $element['demande'];
    $id = (int) $d->getId();
    $point = $element['point'];
    $estPoint = $d->getChamp() === 'point_info';
    $etatD = $d->getEtat();
?>
    <li class="moderation moderation--demande" id="demande-<?= e($id) ?>" data-demande="<?= e($id) ?>" data-salle="<?= e($d->getIdSalle()) ?>" data-champ-demande="<?= e($d->getChamp()) ?>">
        <article class="moderation__article" aria-labelledby="titre-demande-<?= e($id) ?>">
            <header class="moderation__entete">
                <p class="moderation__badges">
                    <span class="badge badge--info"><?= icone($estPoint ? 'info' : 'crayon') ?><?= e(\App\Model\DemandeModification::CHAMPS[$d->getChamp()] ?? $d->getChamp()) ?></span>
<?php if ($enAttente): ?>
                    <span class="moderation__rang">n° <?= e($index + 1) ?> sur <?= e($nombre) ?></span>
<?php else: ?>
                    <span class="etat etat--<?= e($etatD->value) ?>"><?= e($etatD->libelle()) ?></span>
<?php endif; ?>
                </p>
                <h3 class="moderation__titre" id="titre-demande-<?= e($id) ?>" tabindex="-1"><span class="visuellement-cache">Demande sur </span><?= e((string) $d->getNomSalle()) ?></h3>
                <p class="moderation__meta">Proposée par <strong><?= e($d->getNom()) ?></strong> (<?= e($d->getStatutAuteur()) ?>) · reçue <?= balise_date($d->getCreeLe()) ?></p>
            </header>

<?php if ($estPoint): ?>
            <div class="comparaison comparaison--seule">
                <div class="comparaison__colonne comparaison__colonne--proposee">
                    <h4 class="comparaison__titre">Point d’information proposé</h4>
<?php if ($point !== null): ?>
                    <p><strong><?= e($point['titre']) ?></strong></p>
                    <p><?= nl2br(e($point['contenu']), false) ?></p>
                    <p class="aide">Position : <?= e(degres($point['yaw'])) ?>° horizontalement, <?= e(degres($point['pitch'])) ?>° verticalement.</p>
<?php else: ?>
                    <p class="aide">Proposition illisible : refusez-la.</p>
<?php endif; ?>
                </div>
            </div>
<?php else: ?>
            <div class="comparaison">
                <div class="comparaison__colonne">
                    <h4 class="comparaison__titre">Valeur actuelle</h4>
                    <p><?= $element['actuelle'] !== null && $element['actuelle'] !== '' ? nl2br(e($element['actuelle']), false) : '<em>(vide)</em>' ?></p>
                </div>
                <div class="comparaison__colonne comparaison__colonne--proposee">
                    <h4 class="comparaison__titre">Proposition du visiteur</h4>
                    <p><?= nl2br(e($d->getValeurProposee()), false) ?></p>
                </div>
            </div>
<?php endif; ?>

<?php if (!$enAttente): ?>
            <p class="moderation__decision">
                <?= e($etatD->libelle()) ?><?= $d->getTraiteeLe() !== null ? ' le ' . balise_date($d->getTraiteeLe(), false) : '' ?> par <strong><?= e($d->getIdAdmin() !== null ? ($logins[$d->getIdAdmin()] ?? 'compte supprimé') : '—') ?></strong>.
<?php if ($etatD === EtatDemande::REFUSEE && $d->getMotif() !== null): ?>
                Motif : « <?= e($d->getMotif()) ?> ».
<?php elseif ($etatD === EtatDemande::ACCEPTEE && $d->getValeurRetenue() !== null && !$estPoint): ?>
                Valeur retenue : « <?= e(extrait($d->getValeurRetenue(), 200)) ?> ».
<?php endif; ?>
            </p>
<?php else: ?>
<?= View::render('admin/partials/controles', ['controles' => $element['controles'], 'id' => 'controles-demande-' . $id], null) ?>
<?php endif; ?>

            <p class="moderation__outils">
                <a class="bouton bouton--petit bouton--secondaire" href="<?= e(url('visite.php?salle=' . $d->getIdSalle())) ?>" target="_blank" rel="noopener"
                   data-apercu="<?= e($d->getIdSalle()) ?>" data-apercu-nom="<?= e((string) $d->getNomSalle()) ?>"<?php if ($point !== null && $enAttente): ?> data-apercu-point="<?= e($id) ?>"<?php endif; ?>><?= icone('vue-360') ?><?= $estPoint ? 'Voir le point sur la vue 360°' : 'Voir le lieu à 360°' ?><span class="visuellement-cache"> : <?= e((string) $d->getNomSalle()) ?> (nouvel onglet)</span></a>
            </p>

<?php if ($enAttente): ?>
            <div class="moderation__actions">
                <form class="formulaire moderation__decision-formulaire" method="post" action="<?= e($action) ?>" data-decision="accepter">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="accepter">
                    <input type="hidden" name="id" value="<?= e($id) ?>">
<?php if ($estPoint): ?>
                    <fieldset class="groupe-champs" data-point-retenu>
                        <legend class="groupe-champs__titre">Point retenu (modifiable avant publication)</legend>
                        <div class="champ">
                            <label class="champ__label" for="titre-<?= e($id) ?>">Titre</label>
                            <input class="champ__entree" type="text" id="titre-<?= e($id) ?>" name="titre" value="<?= e((string) ($point['titre'] ?? '')) ?>" minlength="2" maxlength="120" required>
                        </div>
                        <div class="champ">
                            <label class="champ__label" for="contenu-<?= e($id) ?>">Texte affiché</label>
                            <textarea class="champ__entree" id="contenu-<?= e($id) ?>" name="contenu" rows="3" minlength="5" maxlength="500" required><?= e((string) ($point['contenu'] ?? '')) ?></textarea>
                        </div>
                        <div class="grille-champs">
                            <div class="champ">
                                <label class="champ__label" for="yaw-<?= e($id) ?>">Angle horizontal (°)</label>
                                <input class="champ__entree" type="number" id="yaw-<?= e($id) ?>" name="yaw" value="<?= e(degres((float) ($point['yaw'] ?? 0))) ?>" min="-180" max="180" step="0.1" required data-angle="yaw">
                            </div>
                            <div class="champ">
                                <label class="champ__label" for="pitch-<?= e($id) ?>">Angle vertical (°)</label>
                                <input class="champ__entree" type="number" id="pitch-<?= e($id) ?>" name="pitch" value="<?= e(degres((float) ($point['pitch'] ?? 0))) ?>" min="-90" max="90" step="0.1" required data-angle="pitch">
                            </div>
                        </div>
                        <p class="aide">0° = centre de la photo (nord du plan) ; angle positif vers la droite et vers le haut.</p>
                        <button type="button" class="bouton bouton--petit" data-repositionner hidden><?= icone('cible') ?>Ajuster la position sur la vue 360°</button>
                    </fieldset>
<?php else: ?>
                    <div class="champ">
                        <label class="champ__label" for="valeur-<?= e($id) ?>">Valeur retenue <span class="champ__facultatif">(modifiable avant publication)</span></label>
                        <textarea class="champ__entree" id="valeur-<?= e($id) ?>" name="valeur_retenue" rows="<?= $d->getChamp() === 'nom' ? 2 : 5 ?>" maxlength="<?= e($longueurs[$d->getChamp()] ?? 2000) ?>" required><?= e($d->getValeurProposee()) ?></textarea>
                    </div>
<?php endif; ?>
                    <p class="formulaire__actions"><button type="submit" class="bouton bouton--principal"><?= icone('valider') ?>Accepter et mettre en ligne</button></p>
                </form>
                <details class="moderation__refus" data-refus>
                    <summary class="bouton bouton--danger"><?= icone('fermer') ?>Refuser…</summary>
                    <form class="formulaire moderation__refus-formulaire" method="post" action="<?= e($action) ?>" data-decision="refuser">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="refuser">
                        <input type="hidden" name="id" value="<?= e($id) ?>">
                        <div class="champ">
                            <label class="champ__label" for="motif-<?= e($id) ?>">Motif du refus <span class="champ__obligatoire">(obligatoire)</span></label>
                            <select class="champ__entree" id="motif-<?= e($id) ?>" name="motif" required>
                                <option value="">Choisir un motif…</option>
<?php foreach ($motifs as $motif): ?>
                                <option value="<?= e($motif) ?>"><?= e($motif) ?></option>
<?php endforeach; ?>
                            </select>
                        </div>
                        <div class="champ">
                            <label class="champ__label" for="message-<?= e($id) ?>">Précision pour l’auteur <span class="champ__facultatif">(facultatif)</span></label>
                            <textarea class="champ__entree" id="message-<?= e($id) ?>" name="message" rows="2" maxlength="400"></textarea>
                        </div>
                        <button type="submit" class="bouton bouton--danger bouton--principal">Confirmer le refus</button>
                    </form>
                </details>
            </div>
<?php endif; ?>
        </article>
    </li>
<?php endforeach; ?>
</ol>

<?= View::render('admin/partials/dialogue-refus', ['motifs' => $motifs, 'objet' => 'la demande'], null) ?>
<?= View::render('admin/partials/dialogue-apercu', [], null) ?>
