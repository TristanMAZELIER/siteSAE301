<?php
/**
 * A03 — Éditeur de parcours d'une formation.
 *
 * Sans JavaScript : un seul formulaire ; l'ordre se règle avec le champ « Position », une étape se retire
 * avec sa case à cocher et le bouton « Enregistrer le brouillon » envoie le tout.
 * Avec JavaScript (admin/parcours.js) : glisser-déposer ou boutons Monter / Descendre (et Alt + flèches),
 * brouillon enregistré automatiquement, vérifications et durées recalculées sans recharger la page.
 *
 * @var \App\Model\Formation                     $formation
 * @var list<\App\Model\Formation>               $formations
 * @var array<string, mixed>                     $etat
 * @var array<int, array<string, mixed>>         $catalogue
 * @var list<\App\Model\Enum\PrioriteEtape>      $priorites
 * @var array<int, array<string, mixed>>         $niveaux
 * @var array<string, int>                       $budgets
 */

$idFormation = (int) $formation->getId();
$action = url('admin/parcours.php?formation=' . $idFormation);
$etapes = $etat['etapes'];
$verification = $etat['verification'];
$dansParcours = array_flip(array_map(static fn (array $e): int => (int) $e['id_salle'], $etapes));
$libellesApercu = [
    'libre'      => 'Parcours complet',
    'express_10' => 'Visite express ' . format_duree((int) ($budgets['express_10'] ?? 600)),
    'express_5'  => 'Visite express ' . format_duree((int) ($budgets['express_5'] ?? 300)),
];

/** Une étape du parcours ; avec $index « __I__ » et $lieu null, sert de gabarit <template> à parcours.js. */
$elementEtape = static function (array $etape, int|string $index, ?array $lieu) use ($priorites): string {
    $gabarit = $index === '__I__';
    $idSalle = $gabarit ? '__ID__' : (string) (int) $etape['id_salle'];
    $nom = $gabarit ? '' : (string) ($lieu['nom'] ?? 'Lieu supprimé');
    $prefixe = 'etape-' . $idSalle;
    $nomChamp = static fn (string $champ): string => 'etapes[' . $index . '][' . $champ . ']';
    $priorite = $gabarit ? 'essentielle' : (string) $etape['priorite'];
    ob_start(); ?>
            <li class="etape-parcours<?= !$gabarit && $lieu === null ? ' est-en-erreur' : '' ?>" id="<?= e($prefixe) ?>" data-etape="<?= e($idSalle) ?>" aria-labelledby="<?= e($prefixe) ?>-titre">
                <div class="etape-parcours__entete">
                    <span class="etape-parcours__poignee" data-poignee aria-hidden="true" title="Glisser pour déplacer"><?= icone('deplacer') ?></span>
                    <span class="etape-parcours__numero" data-champ="numero"><?= e($gabarit ? '' : (string) ((int) $index + 1)) ?></span>
                    <div class="etape-parcours__lieu">
                        <h3 class="etape-parcours__titre" id="<?= e($prefixe) ?>-titre"><span class="visuellement-cache">Étape <span data-champ="numero_cache"><?= e($gabarit ? '' : (string) ((int) $index + 1)) ?></span> : </span><span data-champ="nom"><?= e($nom) ?></span></h3>
                        <p class="etape-parcours__meta">
                            <span class="pastille pastille--petite dep-<?= e($gabarit ? 'commun' : (string) ($lieu['departement'] ?? 'commun')) ?>" data-pastille aria-hidden="true"></span>
                            <span data-champ="lieu_meta"><?= e($gabarit || $lieu === null ? '' : $lieu['departement_libelle'] . ' · ' . $lieu['niveau']) ?></span>
                            <span class="badge badge--alerte" data-badge-photo="manquante"<?= !$gabarit && $lieu !== null && $lieu['photo'] === 'manquante' ? '' : ' hidden' ?>><?= icone('alerte') ?>Sans photo 360° : bloque la publication</span>
                            <span class="badge" data-badge-photo="a_venir"<?= !$gabarit && $lieu !== null && $lieu['photo'] === 'a_venir' ? '' : ' hidden' ?>><?= icone('image') ?>Photo à déposer</span>
                            <span class="badge" data-badge-pmr<?= !$gabarit && $lieu !== null && !$lieu['accessible_pmr'] ? '' : ' hidden' ?>><?= icone('accessibilite') ?>Non accessible en fauteuil</span>
                        </p>
                    </div>
                    <div class="etape-parcours__outils" data-outils hidden>
                        <button type="button" class="bouton-icone bouton-icone--petit" data-deplacer="-1"><?= icone('chevron-haut') ?><span class="visuellement-cache">Monter l’étape « <span data-champ="nom_monter"><?= e($nom) ?></span> »</span></button>
                        <button type="button" class="bouton-icone bouton-icone--petit" data-deplacer="1"><?= icone('chevron-bas') ?><span class="visuellement-cache">Descendre l’étape « <span data-champ="nom_descendre"><?= e($nom) ?></span> »</span></button>
                        <button type="button" class="bouton-icone bouton-icone--petit bouton-icone--danger" data-retirer><?= icone('poubelle') ?><span class="visuellement-cache">Retirer l’étape « <span data-champ="nom_retirer"><?= e($nom) ?></span> » du parcours</span></button>
                    </div>
                </div>
                <input type="hidden" name="<?= e($nomChamp('id_salle')) ?>" value="<?= e($idSalle) ?>" data-nom="id_salle">
                <div class="etape-parcours__champs">
                    <div class="champ champ--position" data-champ-position>
                        <label class="champ__label" for="<?= e($prefixe) ?>-ordre">Position</label>
                        <input class="champ__entree" type="number" id="<?= e($prefixe) ?>-ordre" name="<?= e($nomChamp('ordre')) ?>" value="<?= e($gabarit ? '' : (string) ((int) $index + 1)) ?>" min="1" step="1" inputmode="numeric" data-nom="ordre">
                    </div>
                    <div class="champ">
                        <label class="champ__label" for="<?= e($prefixe) ?>-priorite">Priorité</label>
                        <select class="champ__entree" id="<?= e($prefixe) ?>-priorite" name="<?= e($nomChamp('priorite')) ?>" aria-describedby="aide-priorite" data-nom="priorite">
<?php foreach ($priorites as $choix): ?>
                            <option value="<?= e($choix->value) ?>"<?= selected($priorite === $choix->value) ?>><?= e($choix->libelle()) ?></option>
<?php endforeach; ?>
                        </select>
                    </div>
                    <div class="champ">
                        <label class="champ__label" for="<?= e($prefixe) ?>-duree">Durée estimée (secondes)</label>
                        <input class="champ__entree" type="number" id="<?= e($prefixe) ?>-duree" name="<?= e($nomChamp('duree')) ?>" value="<?= e($gabarit ? '60' : (string) (int) $etape['duree']) ?>" min="10" max="1800" step="5" required inputmode="numeric" aria-describedby="aide-duree" data-nom="duree">
                    </div>
                    <div class="champ champ--large">
                        <label class="champ__label" for="<?= e($prefixe) ?>-texte">Texte guide <span class="champ__obligatoire">(obligatoire)</span></label>
                        <textarea class="champ__entree" id="<?= e($prefixe) ?>-texte" name="<?= e($nomChamp('texte_guide')) ?>" rows="3" maxlength="2000" aria-describedby="aide-texte-guide" data-nom="texte_guide"><?= e($gabarit ? '' : (string) $etape['texte_guide']) ?></textarea>
                    </div>
                    <div class="case-a-cocher" data-case-retirer>
                        <input type="checkbox" id="<?= e($prefixe) ?>-retirer" name="<?= e($nomChamp('retirer')) ?>" value="1">
                        <label for="<?= e($prefixe) ?>-retirer">Retirer cette étape du parcours</label>
                    </div>
                </div>
            </li>
<?php
    return (string) ob_get_clean();
};

// Lieux pouvant être ajoutés, groupés par niveau (ceux déjà présents sont exclus).
$ajoutables = [];
foreach ($catalogue as $lieu) {
    if (!isset($dansParcours[(int) $lieu['id']])) {
        $ajoutables[(int) $lieu['etage']][] = $lieu;
    }
}
ksort($ajoutables);
?>
<div class="admin-titre admin-titre--actions">
    <div>
        <p class="surtitre"><a href="<?= e(url('admin/formations.php')) ?>">Formations et parcours</a></p>
        <h1>Parcours « <?= e($formation->getNom()) ?> »</h1>
        <p class="chapo">Composez la suite d’étapes proposée aux visiteurs qui choisissent cette formation. Les étapes facultatives sont écartées en premier dans les visites express.</p>
    </div>
<?php if (count($formations) > 1): ?>
    <form class="formulaire--ligne choix-formation" method="get" action="<?= e(url('admin/parcours.php')) ?>">
        <div class="champ">
            <label class="champ__label" for="choix-formation">Autre formation</label>
            <select class="champ__entree" id="choix-formation" name="formation">
<?php foreach ($formations as $autre): ?>
                <option value="<?= e($autre->getId()) ?>"<?= selected($autre->getId() === $idFormation) ?>><?= e($autre->getNom()) ?><?= $autre->getBrouillon() !== null ? ' (brouillon)' : '' ?></option>
<?php endforeach; ?>
            </select>
        </div>
        <button type="submit" class="bouton bouton--petit">Afficher</button>
    </form>
<?php endif; ?>
</div>

<div class="editeur-parcours">
    <form class="editeur-parcours__principal" id="formulaire-parcours" method="post" action="<?= e($action) ?>" data-formulaire-parcours novalidate>
        <?= csrf_field() ?>
        <!-- Bouton par défaut (touche Entrée dans un champ) : enregistre le brouillon. -->
        <button type="submit" name="action" value="enregistrer" class="visuellement-cache" tabindex="-1" aria-hidden="true">Enregistrer le brouillon</button>

        <section class="carte" aria-labelledby="titre-etapes">
            <div class="admin-section__entete">
                <h2 id="titre-etapes" class="admin-section__titre"><?= icone('parcours') ?><span>Étapes (<span data-nombre-etapes><?= e(count($etapes)) ?></span>)</span></h2>
                <p class="statut-brouillon" data-statut-brouillon role="status">
<?php if ($etat['brouillon']): ?>
                    <?= icone('crayon') ?><span>Brouillon<?= $etat['par'] !== null ? ' de ' . e((string) $etat['par']) : '' ?><?= $etat['maj_le'] !== null ? ', enregistré ' . balise_date((string) $etat['maj_le']) : '' ?> : pas encore visible par les visiteurs.</span>
<?php else: ?>
                    <?= icone('succes') ?><span>Vous modifiez le parcours en ligne : vos changements seront enregistrés en brouillon.</span>
<?php endif; ?>
                </p>
            </div>
            <p class="aide aide--bloc" id="aide-deplacement" data-aide-deplacement hidden>Faites glisser une étape par sa poignée, ou utilisez les boutons Monter et Descendre (raccourci : Alt + flèche haut ou bas depuis un champ de l’étape). Le brouillon s’enregistre automatiquement.</p>
            <p class="aide" id="aide-priorite">Essentielle : toujours proposée. Facultative : retirée en premier quand le visiteur choisit une visite express (RG02).</p>
            <p class="aide" id="aide-duree">Temps moyen passé à cette étape, de 10 à 1 800 secondes (1 min = 60 s). Il sert à composer les visites express.</p>
            <p class="aide" id="aide-texte-guide">Texte affiché au visiteur à cette étape, à la manière d’un guide (5 caractères au moins pour publier).</p>

            <p class="etat-vide" data-vide-etapes<?= $etapes === [] ? '' : ' hidden' ?>><?= icone('parcours') ?>Le parcours est vide : ajoutez une première étape ci-dessous.</p>
            <ol class="etapes-parcours" id="etapes" data-etapes aria-describedby="aide-deplacement" tabindex="-1">
<?php foreach ($etapes as $index => $etape): ?>
<?= $elementEtape($etape, $index, $catalogue[(int) $etape['id_salle']] ?? null) ?>
<?php endforeach; ?>
            </ol>

            <div class="ajout-etape" id="ajout" tabindex="-1">
                <div class="champ">
                    <label class="champ__label" for="ajout-lieu">Ajouter un lieu à la fin du parcours</label>
                    <select class="champ__entree" id="ajout-lieu" name="ajout" data-ajout>
                        <option value="">Choisir un lieu…</option>
<?php foreach ($ajoutables as $etage => $lieux): ?>
                        <optgroup label="<?= e(nom_niveau((int) $etage)) ?>">
<?php foreach ($lieux as $lieu): ?>
                            <option value="<?= e($lieu['id']) ?>"><?= e($lieu['nom']) ?> (<?= e($lieu['departement_libelle']) ?>)<?= $lieu['photo'] === 'manquante' ? ' — sans photo 360°' : '' ?></option>
<?php endforeach; ?>
                        </optgroup>
<?php endforeach; ?>
                    </select>
                </div>
                <button type="submit" name="action" value="ajouter" class="bouton" data-bouton-ajouter><?= icone('plus') ?>Ajouter l’étape</button>
            </div>
        </section>

        <div class="barre-actions" data-barre-actions>
            <button type="submit" name="action" value="enregistrer" class="bouton" data-bouton-enregistrer><?= icone('enregistrer') ?>Enregistrer le brouillon</button>
            <button type="submit" name="action" value="publier" class="bouton bouton--principal" data-bouton-publier
                    data-confirmer="<?= e(sprintf('Publier ce parcours ? Les visiteurs qui choisissent « %s » le suivront dès maintenant.', $formation->getNom())) ?>"><?= icone('envoyer') ?>Publier le parcours</button>
            <button type="submit" name="action" value="abandonner" class="bouton bouton--discret" data-bouton-abandonner<?= $etat['brouillon'] ? '' : ' hidden' ?>
                    data-confirmer="Abandonner le brouillon ? Le parcours revient à la version actuellement en ligne."><?= icone('annuler') ?>Abandonner le brouillon</button>
        </div>
    </form>

    <aside class="editeur-parcours__lateral" aria-label="Contrôles avant publication">
        <section class="carte" aria-labelledby="titre-verification" data-verification>
            <h2 id="titre-verification" class="titre-panneau"><?= icone('valider') ?>Vérifications</h2>
            <p class="verification__resume" data-verification-resume>
<?php if ($verification['bloquants'] === []): ?>
                <?= icone('succes') ?><span>Aucun problème bloquant : le parcours peut être publié.</span>
<?php else: ?>
                <?= icone('alerte') ?><span><?= e(pluriel(count($verification['bloquants']), 'problème bloque', 'problèmes bloquent')) ?> la publication.</span>
<?php endif; ?>
            </p>
            <ul class="verification__liste verification__liste--bloquants" data-bloquants<?= $verification['bloquants'] === [] ? ' hidden' : '' ?>>
<?php foreach ($verification['bloquants'] as $probleme): ?>
<?php
    $cible = (string) ($probleme['cible'] ?? 'medias');
    $idProbleme = (int) ($probleme['id_salle'] ?? 0);
?>
                <li><?= icone('alerte') ?><span><?= e((string) $probleme['message']) ?><?php if ($idProbleme > 0 && $cible === 'etape'): ?> <a href="#etape-<?= e($idProbleme) ?>-texte">Compléter le texte guide</a><?php elseif ($idProbleme > 0): ?> <a href="<?= e(url('admin/lieu.php?id=' . $idProbleme . '#' . ($cible === 'informations' ? 'informations' : 'medias'))) ?>">Ouvrir la fiche du lieu</a><?php endif; ?></span></li>
<?php endforeach; ?>
            </ul>
            <h3 class="titre-liste" data-titre-avertissements<?= $verification['avertissements'] === [] ? ' hidden' : '' ?>>À vérifier (non bloquant)</h3>
            <ul class="verification__liste" data-avertissements<?= $verification['avertissements'] === [] ? ' hidden' : '' ?>>
<?php foreach ($verification['avertissements'] as $probleme): ?>
                <li><?= icone('info') ?><span><?= e((string) $probleme['message']) ?></span></li>
<?php endforeach; ?>
            </ul>
        </section>

        <section class="carte" aria-labelledby="titre-durees">
            <h2 id="titre-durees" class="titre-panneau"><?= icone('horloge') ?>Durées obtenues</h2>
            <dl class="durees" data-apercu>
<?php foreach ($libellesApercu as $cle => $libelle): ?>
<?php $apercu = $etat['apercu'][$cle] ?? ['nb_etapes' => 0, 'duree' => 0]; ?>
                <div class="durees__ligne">
                    <dt><?= e($libelle) ?></dt>
                    <dd data-apercu-cle="<?= e($cle) ?>"><?= e(pluriel((int) $apercu['nb_etapes'], 'étape')) ?> · <?= e(format_duree((int) $apercu['duree'])) ?></dd>
                </div>
<?php endforeach; ?>
            </dl>
            <p class="aide">Calcul fait avec les étapes du brouillon, sans le parcours adapté aux fauteuils roulants.</p>
        </section>

        <section class="carte" aria-labelledby="titre-en-ligne" data-en-ligne>
            <h2 id="titre-en-ligne" class="titre-panneau"><?= icone('oeil') ?>Version en ligne</h2>
<?php if ($etat['publiees'] === []): ?>
            <p>Aucun parcours publié pour l’instant : les visiteurs de cette formation suivent la navigation libre.</p>
<?php else: ?>
            <ol class="liste-compacte liste-compacte--numerotee">
<?php foreach ($etat['publiees'] as $publiee): ?>
                <li class="liste-compacte__element"><?= e((string) ($catalogue[(int) $publiee['id_salle']]['nom'] ?? 'Lieu supprimé')) ?> <span class="liste-compacte__meta"><?= e(format_duree((int) $publiee['duree'])) ?><?= $publiee['priorite'] === 'facultative' ? ' · facultative' : '' ?></span></li>
<?php endforeach; ?>
            </ol>
<?php endif; ?>
        </section>
    </aside>
</div>

<template id="tpl-etape"><?= $elementEtape([], '__I__', null) ?></template>
