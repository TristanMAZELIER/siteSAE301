<?php
/**
 * Modération des contributions : onglets par état, file de la plus ancienne à la plus récente,
 * signalements mis en évidence, contrôles automatiques, décisions (valider, corriger puis valider,
 * refuser avec motif, traiter un signalement, répondre à une question), annulation.
 *
 * @var string                                                                      $etat
 * @var string|null                                                                 $type
 * @var array<string, string>                                                       $etats
 * @var array<string, string>                                                       $types
 * @var list<array{contribution: \App\Model\Commentaire, controles: list<array<string, string>>}> $elements
 * @var array<string, int>                                                          $par_etat
 * @var int                                                                         $signalements
 * @var list<string>                                                                $motifs
 * @var array<int, string>                                                          $logins
 * @var array{id: int, secondes: int}|null                                          $annulation
 * @var string                                                                      $chemin
 * @var int                                                                         $delai
 */

use App\Controller\Admin\ContributionController;
use App\Core\View;
use App\Model\Enum\EtatContribution;
use App\Model\Enum\TypeContribution;

$icones = ['commentaire' => 'message', 'question' => 'question', 'signalement' => 'drapeau'];
$enAttente = $etat === 'en_attente';
$nombre = count($elements);
$lienOnglet = static fn (string $cle): string => url('admin/contributions.php' . ($cle !== 'en_attente' ? '?etat=' . $cle : ''));
$action = url($chemin);
?>
<div class="admin-titre">
    <p class="surtitre">Modération</p>
    <h1>Contributions des visiteurs</h1>
    <p class="chapo">Rien n’est publié sans validation. Les signalements ne sont jamais publiés : vérifiez le lieu, corrigez-le si besoin, puis marquez-les comme traités.</p>
</div>

<nav class="onglets" aria-label="Contributions par état">
    <ul class="onglets__liste">
<?php foreach ($etats as $cle => $libelle): ?>
        <li><a class="onglets__lien" href="<?= e($lienOnglet($cle)) ?>"<?= $cle === $etat ? ' aria-current="page"' : '' ?>><?= e($libelle) ?> <span class="onglets__compteur" data-compteur-etat="<?= e($cle) ?>"><?= e(nombre($par_etat[$cle] ?? 0)) ?></span></a></li>
<?php endforeach; ?>
    </ul>
</nav>

<div class="barre-outils">
    <form class="filtres" method="get" action="<?= e(url('admin/contributions.php')) ?>">
<?php if (!$enAttente): ?>
        <input type="hidden" name="etat" value="<?= e($etat) ?>">
<?php endif; ?>
        <div class="champ">
            <label class="champ__label" for="filtre-type">Type de contribution</label>
            <select class="champ__entree" id="filtre-type" name="type">
                <option value="">Tous les types</option>
<?php foreach ($types as $cle => $libelle): ?>
                <option value="<?= e($cle) ?>"<?= selected($type === $cle) ?>><?= e($libelle) ?></option>
<?php endforeach; ?>
            </select>
        </div>
        <button type="submit" class="bouton bouton--petit"><?= icone('filtre') ?>Filtrer</button>
    </form>
    <p class="barre-outils__resume" data-resume>
        <?= e(pluriel($nombre, 'contribution')) ?><?= $enAttente && $nombre > 1 ? ', de la plus ancienne à la plus récente' : '' ?>.
    </p>
</div>

<?php if ($enAttente && $signalements > 0 && $type !== 'signalement'): ?>
<div class="alerte alerte--avertissement" data-alerte-signalements>
    <?= icone('drapeau', 'icone alerte__icone') ?>
    <p class="alerte__texte"><strong><span data-nombre-signalements><?= e(pluriel($signalements, 'signalement')) ?></span> à vérifier en priorité</strong>, mis en évidence dans la file.
        <a href="<?= e(url('admin/contributions.php?type=signalement')) ?>">Afficher uniquement les signalements</a></p>
</div>
<?php endif; ?>

<?php if ($annulation !== null): ?>
<form class="annulation" method="post" action="<?= e($action) ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="annuler">
    <input type="hidden" name="id" value="<?= e($annulation['id']) ?>">
    <p class="annulation__texte"><?= icone('horloge') ?>Une erreur ? La décision peut encore être annulée pendant quelques secondes.</p>
    <button type="submit" class="bouton bouton--petit"><?= icone('annuler') ?>Annuler la décision</button>
</form>
<?php endif; ?>

<h2 class="visuellement-cache" id="titre-file">File : <?= e(mb_strtolower($etats[$etat])) ?></h2>
<p class="etat-vide" data-file-vide<?= $nombre > 0 ? ' hidden' : '' ?>>
    <?= icone('succes') ?><?= $enAttente ? 'Bravo : aucune contribution n’attend de décision.' : 'Aucune contribution dans cette catégorie.' ?>
</p>
<ol class="file-moderation" aria-labelledby="titre-file" data-file>
<?php foreach ($elements as $index => $element): ?>
<?php
    $c = $element['contribution'];
    $id = (int) $c->getId();
    $estSignalement = $c->getType() === TypeContribution::SIGNALEMENT;
    $estQuestion = $c->getType() === TypeContribution::QUESTION;
    $etatC = $c->getEtat();
?>
    <li class="moderation<?= $estSignalement ? ' moderation--signalement' : '' ?>" id="contribution-<?= e($id) ?>"
        data-contribution="<?= e($id) ?>" data-type="<?= e($c->getType()->value) ?>" data-salle="<?= e($c->getIdSalle()) ?>">
        <article class="moderation__article" aria-labelledby="titre-contribution-<?= e($id) ?>">
            <header class="moderation__entete">
                <p class="moderation__badges">
                    <span class="badge badge--<?= e($c->getType()->value) ?>"><?= icone($icones[$c->getType()->value] ?? 'message') ?><?= e($c->getType()->libelle()) ?></span>
<?php if ($enAttente): ?>
                    <span class="moderation__rang">n° <?= e($index + 1) ?> sur <?= e($nombre) ?></span>
<?php else: ?>
                    <span class="etat etat--<?= e($etatC->value) ?>"><?= e($etatC->libelle()) ?></span>
<?php endif; ?>
                </p>
                <h3 class="moderation__titre" id="titre-contribution-<?= e($id) ?>" tabindex="-1">
                    <span class="visuellement-cache"><?= e($c->getType()->libelle()) ?> sur </span><?= e((string) $c->getNomSalle()) ?>
                </h3>
                <p class="moderation__meta">De <strong><?= e($c->getNomAuteur()) ?></strong> (<?= e($c->getStatutAuteur()) ?>) · reçue <?= balise_date($c->getCreeLe()) ?></p>
            </header>

            <blockquote class="moderation__texte" data-texte><p><?= nl2br(e($c->getContenu()), false) ?></p></blockquote>

<?php if ($c->estPublieeAutomatiquement()): ?>
            <p class="moderation__decision">
                Publiée automatiquement<?= $c->getModereLe() !== null ? ' le ' . balise_date($c->getModereLe(), false) : '' ?> : aucun terme interdit détecté.
                Si elle ne respecte pas la charte, supprimez-la ci-dessous.
            </p>
<?php elseif (!$enAttente): ?>
            <p class="moderation__decision">
                <?= e($etatC->libelle()) ?><?= $c->getModereLe() !== null ? ' le ' . balise_date($c->getModereLe(), false) : '' ?> par <strong><?= e(ContributionController::auteurDecision($c, $logins)) ?></strong>.
<?php if ($etatC === EtatContribution::REFUSEE && $c->getMotif() !== null): ?>
                Motif communiqué à l’auteur : « <?= e($c->getMotif()) ?> ».
<?php endif; ?>
            </p>
<?php endif; ?>
<?php if ($c->getReponse() !== null): ?>
            <div class="contribution__reponse">
                <p class="contribution__reponse-titre"><?= icone('message') ?>Réponse publiée <?= balise_date($c->getReponduLe()) ?></p>
                <p><?= nl2br(e($c->getReponse()), false) ?></p>
            </div>
<?php endif; ?>

<?php if ($enAttente || $c->estPublieeAutomatiquement()): ?>
<?= View::render('admin/partials/controles', ['controles' => $element['controles'], 'id' => 'controles-' . $id], null) ?>
<?php endif; ?>

            <p class="moderation__outils">
                <a class="bouton bouton--petit bouton--secondaire" href="<?= e(url('visite.php?salle=' . $c->getIdSalle())) ?>" target="_blank" rel="noopener"
                   data-apercu="<?= e($c->getIdSalle()) ?>" data-apercu-nom="<?= e((string) $c->getNomSalle()) ?>"><?= icone('vue-360') ?>Voir le lieu à 360°<span class="visuellement-cache"> : <?= e((string) $c->getNomSalle()) ?> (nouvel onglet)</span></a>
            </p>

<?php if ($enAttente): ?>
            <div class="moderation__actions">
<?php if (!$estSignalement): ?>
                <form class="moderation__decision-formulaire" method="post" action="<?= e($action) ?>" data-decision="valider">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="valider">
                    <input type="hidden" name="id" value="<?= e($id) ?>">
                    <details class="moderation__correction" data-correction>
                        <summary><?= icone('crayon') ?>Corriger une coquille avant de publier</summary>
                        <div class="champ">
                            <label class="champ__label" for="contenu-<?= e($id) ?>">Texte qui sera publié</label>
                            <textarea class="champ__entree" id="contenu-<?= e($id) ?>" name="contenu" rows="4" minlength="5" maxlength="500" aria-describedby="aide-contenu-<?= e($id) ?>"><?= e($c->getContenu()) ?></textarea>
                            <p class="aide" id="aide-contenu-<?= e($id) ?>">Corrigez seulement l’orthographe ou la ponctuation : le sens du message ne doit pas changer.</p>
                        </div>
                    </details>
<?php if ($estQuestion): ?>
                    <div class="champ">
                        <label class="champ__label" for="reponse-<?= e($id) ?>">Réponse de l’équipe <span class="champ__facultatif">(facultatif, publiée sous la question)</span></label>
                        <textarea class="champ__entree" id="reponse-<?= e($id) ?>" name="reponse" rows="3" maxlength="2000"></textarea>
                    </div>
<?php endif; ?>
                    <button type="submit" class="bouton bouton--principal"><?= icone('valider') ?><?= e(ContributionController::libelleValidation($c)) ?></button>
                </form>
<?php else: ?>
                <form class="moderation__decision-formulaire" method="post" action="<?= e($action) ?>" data-decision="traiter">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="traiter">
                    <input type="hidden" name="id" value="<?= e($id) ?>">
                    <p class="aide">Après avoir vérifié le lieu sur la vue à 360° (et corrigé le problème si besoin) :</p>
                    <button type="submit" class="bouton bouton--principal"><?= icone('succes') ?>Marquer comme traité</button>
                </form>
<?php endif; ?>
                <details class="moderation__refus" data-refus>
                    <summary class="bouton bouton--danger"><?= icone('fermer') ?><?= $estSignalement ? 'Classer sans suite…' : 'Refuser…' ?></summary>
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
<?php elseif ($estQuestion && $etatC === EtatContribution::VALIDEE): ?>
            <form class="formulaire moderation__reponse" method="post" action="<?= e($action) ?>" data-decision="repondre">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="repondre">
                <input type="hidden" name="id" value="<?= e($id) ?>">
                <div class="champ">
                    <label class="champ__label" for="reponse-<?= e($id) ?>"><?= $c->getReponse() === null ? 'Répondre à la question' : 'Modifier la réponse publiée' ?></label>
                    <textarea class="champ__entree" id="reponse-<?= e($id) ?>" name="reponse" rows="3" minlength="2" maxlength="2000" required><?= e((string) $c->getReponse()) ?></textarea>
                </div>
                <p class="formulaire__actions"><button type="submit" class="bouton bouton--principal"><?= icone('envoyer') ?>Publier la réponse</button></p>
            </form>
<?php endif; ?>
<?php if (!$enAttente): ?>
            <form class="moderation__suppression" method="post" action="<?= e($action) ?>" data-decision="supprimer"
                  data-confirmer="Supprimer définitivement cette contribution ? Cette action ne peut pas être annulée.">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="supprimer">
                <input type="hidden" name="id" value="<?= e($id) ?>">
                <button type="submit" class="bouton bouton--danger bouton--petit"><?= icone('poubelle') ?>Supprimer définitivement</button>
            </form>
<?php endif; ?>
        </article>
    </li>
<?php endforeach; ?>
</ol>

<?= View::render('admin/partials/dialogue-refus', ['motifs' => $motifs, 'objet' => 'la contribution'], null) ?>
<?= View::render('admin/partials/dialogue-apercu', [], null) ?>
