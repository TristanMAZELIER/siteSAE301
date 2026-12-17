<?php
/**
 * D04 Visite 360° (étape en cours), D05 point d'intérêt ouvert, D06/D07 contributions.
 * Tout le contenu est rendu côté serveur (fonctionne sans JavaScript) ; visite.js prend ensuite le relais
 * pour naviguer sans rechargement et afficher la vue WebGL.
 *
 * @var \App\Model\Salle                  $salle
 * @var array<string, mixed>              $lieu
 * @var \App\Model\Visite|null            $visite
 * @var array<string, mixed>|null         $parcours
 * @var array<string, mixed>              $navigation
 * @var list<array<string, mixed>>        $niveaux
 * @var list<array<string, mixed>>        $lieux_plan
 * @var int                               $restantes
 * @var list<string>                      $statuts
 * @var array<string, string>             $champs
 * @var array<string, mixed>              $form_commentaire
 * @var array<string, mixed>              $form_demande
 * @var array<string, mixed>              $donnees_js
 */

use App\Core\View;

$guidee = $parcours !== null && !empty($parcours['guidee']);
$infos = $lieu['salle'];
$panorama = $lieu['panorama'];
$video = $lieu['video'];
$etape = $lieu['etape'];
$idsParcours = $guidee ? array_map(static fn (array $e): int => (int) $e['id_salle'], $parcours['etapes']) : [];
$numeros = array_flip($idsParcours);
$lienEtape = static fn (?array $e): string => $e === null ? '' : url('visite.php?salle=' . (int) $e['id_salle']);
$formulaireOuvert = ($form_commentaire['erreurs'] ?? []) !== [];
$demandeOuverte = ($form_demande['erreurs'] ?? []) !== [];
?>
<div class="visite" data-visite>
    <div class="visite__bandeau">
        <div class="conteneur-large visite__bandeau-interieur">
            <p class="visite__mode" data-mode-visite>
<?php if ($guidee): ?>
                <?= icone('parcours') ?>
                <span>Parcours <strong><?= e((string) $parcours['formation']['nom']) ?></strong>
                · <?= e($visite?->getDuree()->libelle() ?? '') ?><?= $visite?->isPmr() ? ' · ' : '' ?></span>
<?php if ($visite?->isPmr()): ?>
                <span class="badge badge--info"><?= icone('fauteuil') ?>Parcours adapté</span>
<?php endif; ?>
<?php elseif ($visite !== null): ?>
                <?= icone('vue-360') ?><span>Navigation libre<?= $visite->isPmr() ? ' · parcours adapté fauteuil' : '' ?></span>
<?php else: ?>
                <?= icone('oeil') ?><span>Aperçu du lieu.</span>
<?php endif; ?>
            </p>

<?php if ($guidee): ?>
            <div class="progression" data-progression>
                <p class="progression__texte" id="progression-texte" data-progression-texte>
                    <?php if ($navigation['index'] !== null): ?>Étape <?= (int) $navigation['index'] + 1 ?> sur <?= (int) $navigation['total'] ?><?php else: ?>Hors parcours<?php endif; ?>
                    <span class="progression__vues">· <?= (int) $navigation['vues'] ?> vue<?= $navigation['vues'] > 1 ? 's' : '' ?></span>
                </p>
                <progress class="progression__barre" max="<?= (int) $navigation['total'] ?>" value="<?= (int) $navigation['vues'] ?>" aria-labelledby="progression-texte" data-progression-barre><?= (int) $navigation['vues'] ?> sur <?= (int) $navigation['total'] ?></progress>
            </div>
<?php endif; ?>

            <div class="visite__actions-globales">
<?php if ($visite !== null): ?>
                <a class="bouton bouton--discret bouton--petit" href="<?= e(url('fin.php')) ?>" data-terminer><?= icone('arrivee') ?><span>Terminer la visite</span></a>
<?php else: ?>
                <form method="post" action="<?= e(url('visite.php')) ?>" class="formulaire-en-ligne">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="commencer">
                    <input type="hidden" name="formation" value="">
                    <input type="hidden" name="duree" value="libre">
                    <input type="hidden" name="depart" value="<?= (int) $salle->getId() ?>">
                    <button type="submit" class="bouton bouton--principal bouton--petit"><?= icone('vue-360') ?><span>Commencer la visite ici</span></button>
                </form>
                <a class="bouton bouton--discret bouton--petit" href="<?= e(url('index.php#personnaliser')) ?>"><?= icone('parcours') ?><span>Choisir un parcours</span></a>
<?php endif; ?>
            </div>
        </div>
    </div>

    <div class="conteneur-large visite__grille">
        <section class="visite__scene" aria-labelledby="titre-lieu">
            <header class="lieu-entete">
                <p class="lieu-entete__fil">
                    <span class="badge badge--departement dep-<?= e((string) $infos['departement']) ?>" data-lieu-departement><?= e((string) $infos['departement_libelle']) ?></span>
                    <span class="badge" data-lieu-niveau><?= icone('etage') ?><?= e((string) $infos['niveau']) ?></span>
                    <span class="badge badge--alerte" data-lieu-non-pmr<?= $infos['accessible_pmr'] ? ' hidden' : '' ?>><?= icone('alerte') ?>Non accessible en fauteuil</span>
                </p>
                <h1 class="lieu-entete__titre" id="titre-lieu" tabindex="-1" data-lieu-nom><?= e((string) $infos['nom']) ?></h1>
            </header>

            <div class="visionneuse" id="visionneuse" data-visionneuse>
                <div class="visionneuse__cadre" data-visionneuse-cadre>
                    <div class="visionneuse__repli" data-visionneuse-repli>
<?php if ($panorama['disponible']): ?>
                        <img class="visionneuse__image" src="<?= e((string) ($panorama['url_mobile'] ?? $panorama['url'])) ?>" width="2048" height="1024" alt="" decoding="async" data-image-repli>
<?php else: ?>
                        <div class="visionneuse__a-venir dep-<?= e((string) $infos['departement']) ?>">
                            <?= icone('vue-360', 'icone icone--geante') ?>
                            <p><strong>Photo 360° bientôt disponible</strong><br>Les prises de vue sont en cours. La description ci-dessous présente le lieu.</p>
                        </div>
<?php endif; ?>
                    </div>
                    <noscript><p class="visionneuse__sans-js">La vue interactive à 360° nécessite JavaScript. Tu peux visiter tous les lieux avec les liens ci-dessous.</p></noscript>
                    <div class="visionneuse__commandes" role="toolbar" aria-label="Commandes de la vue à 360°" aria-controls="visionneuse" data-commandes hidden>
                        <button type="button" class="bouton-icone" data-commande="zoom-plus"><?= icone('plus') ?><span class="visuellement-cache">Zoomer</span></button>
                        <button type="button" class="bouton-icone" data-commande="zoom-moins"><?= icone('moins') ?><span class="visuellement-cache">Dézoomer</span></button>
                        <button type="button" class="bouton-icone" data-commande="recentrer"><?= icone('recentrer') ?><span class="visuellement-cache">Recentrer la vue</span></button>
                        <button type="button" class="bouton-icone" data-commande="rotation" aria-pressed="false"><?= icone('rotation') ?><span class="visuellement-cache">Rotation automatique</span></button>
                        <button type="button" class="bouton-icone" data-commande="gyroscope" aria-pressed="false" hidden><?= icone('gyroscope') ?><span class="visuellement-cache">Orienter la vue en bougeant le téléphone</span></button>
                        <button type="button" class="bouton-icone" data-commande="plein-ecran" aria-pressed="false"><?= icone('plein-ecran') ?><span class="visuellement-cache">Plein écran</span></button>
                    </div>
                </div>
                <p id="aide-visionneuse" class="visionneuse__aide" data-aide-visionneuse hidden>
                    <?= icone('info') ?>
                    <span>Fais glisser pour regarder autour de toi, ou utilise les flèches du clavier. <kbd>+</kbd> et <kbd>−</kbd> pour zoomer, <kbd>0</kbd> pour recentrer. Les flèches dans la vue te déplacent, les <abbr title="points d’information">i</abbr> ouvrent une information.</span>
                </p>
                <p class="visuellement-cache" role="status" aria-live="polite" data-annonce></p>
            </div>

            <nav class="se-deplacer" id="se-deplacer" aria-labelledby="titre-se-deplacer">
                <h2 class="titre-panneau" id="titre-se-deplacer"><?= icone('fleche-droite') ?>Se déplacer</h2>
<?php if ($guidee): ?>
                <div class="navigation-parcours" data-navigation-parcours>
                    <a class="bouton bouton--secondaire navigation-parcours__precedente" href="<?= e($lienEtape($navigation['precedente'])) ?>" rel="prev" data-nav="precedente"<?= $navigation['precedente'] === null ? ' hidden' : '' ?>>
                        <?= icone('fleche-gauche') ?><span>Étape précédente<span class="bouton__detail" data-nav-nom><?= e((string) ($navigation['precedente']['nom'] ?? '')) ?></span></span>
                    </a>
                    <a class="bouton bouton--principal navigation-parcours__suivante" href="<?= e($lienEtape($navigation['suivante'] ?? $navigation['reprendre'])) ?>" rel="next" data-nav="suivante"<?= ($navigation['suivante'] ?? $navigation['reprendre']) === null ? ' hidden' : '' ?>>
                        <span><span data-nav-libelle><?= $navigation['index'] === null ? 'Reprendre le parcours' : 'Étape suivante' ?></span><span class="bouton__detail" data-nav-nom><?= e((string) (($navigation['suivante'] ?? $navigation['reprendre'])['nom'] ?? '')) ?></span></span><?= icone('fleche-droite') ?>
                    </a>
                    <a class="bouton bouton--principal navigation-parcours__fin" href="<?= e(url('fin.php')) ?>" data-nav="fin"<?= $navigation['derniere'] ? '' : ' hidden' ?>>
                        <?= icone('arrivee') ?><span>Terminer la visite</span>
                    </a>
                    <a class="bouton bouton--discret navigation-parcours__passer" href="<?= e($lienEtape($navigation['passer'])) ?>" data-nav="passer"<?= $navigation['passer'] === null ? ' hidden' : '' ?>>
                        <?= icone('passer') ?><span>Passer l’étape suivante<span class="bouton__detail">aller à <span data-nav-nom><?= e((string) ($navigation['passer']['nom'] ?? '')) ?></span></span></span>
                    </a>
                </div>
<?php endif; ?>
                <h3 class="titre-liste">Depuis ce lieu, tu peux aller vers&nbsp;:</h3>
                <ul class="liste-liens" data-liens>
<?php foreach ($lieu['liens'] as $l): ?>
<?php $iconeLien = $l['changement_etage'] > 0 ? 'escalier-haut' : ($l['changement_etage'] < 0 ? 'escalier-bas' : 'fleche-droite'); ?>
                    <li>
                        <a class="lien-lieu dep-<?= e((string) $l['departement']) ?>" href="<?= e(url('visite.php?salle=' . (int) $l['cible'])) ?>" data-aller="<?= (int) $l['cible'] ?>">
                            <?= icone($iconeLien) ?>
                            <span class="lien-lieu__nom"><?= e((string) $l['nom']) ?></span>
<?php if ($l['changement_etage'] !== 0): ?>
                            <span class="lien-lieu__meta"><?= e(nom_niveau((int) $l['etage'])) ?></span>
<?php endif; ?>
<?php if (!empty($l['dans_parcours'])): ?>
                            <span class="lien-lieu__meta lien-lieu__meta--parcours">Étape <?= isset($numeros[(int) $l['cible']]) ? (int) $numeros[(int) $l['cible']] + 1 : '' ?></span>
<?php endif; ?>
                        </a>
                    </li>
<?php endforeach; ?>
<?php if ($lieu['liens'] === []): ?>
                    <li class="liste-liens__vide">Aucun passage direct depuis ce lieu : utilise le plan ci-dessous pour changer de lieu.</li>
<?php endif; ?>
                </ul>
            </nav>
        </section>

        <div class="visite__panneau">
            <section class="panneau" aria-labelledby="titre-description">
                <h2 class="titre-panneau" id="titre-description"><?= icone('info') ?>À propos de ce lieu</h2>
                <p class="texte-guide" data-texte-guide<?= $etape === null ? ' hidden' : '' ?>><?= icone('parcours') ?><span data-texte-guide-contenu><?= e((string) ($etape['texte_guide'] ?? '')) ?></span></p>
                <p class="lieu-description" data-lieu-description><?= nl2br(e((string) $infos['description'])) ?></p>

                <div class="video" data-video<?= $video === null || !$video['disponible'] ? ' hidden' : '' ?>>
                    <h3 class="titre-liste"><?= icone('video') ?>Vidéo</h3>
<?php if ($video !== null && $video['disponible']): ?>
                    <video class="video__lecteur" controls preload="none" playsinline<?= $video['poster'] !== null ? ' poster="' . e((string) $video['poster']) . '"' : '' ?> aria-describedby="video-description" data-video-lecteur>
                        <source src="<?= e((string) $video['url']) ?>" type="video/webm">
<?php if ($video['sous_titres'] !== null): ?>
                        <track kind="subtitles" srclang="fr" label="Français" src="<?= e((string) $video['sous_titres']) ?>" default>
<?php endif; ?>
                        <p>Ton navigateur ne lit pas cette vidéo. <a href="<?= e((string) $video['url']) ?>">Télécharger la vidéo (WebM)</a>.</p>
                    </video>
                    <p class="video__description" id="video-description" data-video-description><strong>Description de la vidéo :</strong> <?= e((string) $video['description']) ?></p>
<?php endif; ?>
                </div>

                <h3 class="titre-liste"><?= icone('info') ?>Points d’intérêt</h3>
                <ul class="liste-points" data-points>
<?php foreach ($lieu['points'] as $p): ?>
                    <li>
                        <details class="point-info" data-point="<?= e((string) $p['id']) ?>">
                            <summary class="point-info__titre"><?= icone('info') ?><span><?= e((string) $p['titre']) ?></span></summary>
                            <p class="point-info__contenu"><?= nl2br(e((string) $p['contenu'])) ?></p>
                        </details>
                    </li>
<?php endforeach; ?>
<?php if ($lieu['points'] === []): ?>
                    <li class="liste-points__vide">Pas encore de point d’intérêt sur ce lieu. Tu peux en proposer un plus bas.</li>
<?php endif; ?>
                </ul>
            </section>

            <section class="panneau" id="plan-interactif" aria-labelledby="titre-plan">
                <h2 class="titre-panneau" id="titre-plan"><?= icone('plan') ?>Plan</h2>
                <div class="minimap" data-minimap>
                    <div class="minimap__barre">
                        <div class="minimap__niveaux" role="group" aria-label="Choisir le niveau affiché" data-minimap-niveaux hidden>
<?php foreach ($niveaux as $n): ?>
                            <button type="button" class="minimap__niveau-bouton" data-niveau-bouton="<?= (int) $n['etage'] ?>" aria-pressed="<?= $n['etage'] === $salle->getEtage() ? 'true' : 'false' ?>"><span aria-hidden="true"><?= e((string) $n['court']) ?></span><span class="visuellement-cache"><?= e((string) $n['nom']) ?></span></button>
<?php endforeach; ?>
                        </div>
                        <button type="button" class="bouton-icone" data-minimap-agrandir hidden><?= icone('plein-ecran') ?><span class="visuellement-cache">Agrandir le plan</span></button>
                    </div>
                    <div class="minimap__vue" data-minimap-vue>
<?php foreach ($niveaux as $n): ?>
<?php if ((int) $n['etage'] !== $salle->getEtage()) {
    continue; // les autres niveaux sont construits à la demande par minimap.js (DOM plus léger)
} ?>
<?php $etage = (int) $n['etage']; ?>
                        <figure class="minimap__niveau" data-niveau="<?= $etage ?>">
                            <div class="minimap__plan-cadre">
                                <img class="minimap__plan" src="<?= e((string) $n['plan']) ?>" width="<?= (int) $n['largeur'] ?>" height="<?= (int) $n['hauteur'] ?>" alt="" loading="lazy" decoding="async">
                                <svg class="minimap__calque" viewBox="0 0 <?= (int) $n['largeur'] ?> <?= (int) $n['hauteur'] ?>" role="group" aria-label="Lieux du niveau : <?= e((string) $n['nom']) ?>">
<?php foreach ($lieux_plan as $lp): ?>
<?php if ($lp['etage'] !== $etage || $lp['plan_x'] === null || $lp['plan_y'] === null) {
    continue;
} ?>
<?php
    $id = (int) $lp['id'];
    $courant = $id === (int) $salle->getId();
    $numero = isset($numeros[$id]) ? $numeros[$id] + 1 : null;
    $horsParcours = $guidee && $numero === null && $lp['type'] !== 'couloir';
    $cx = round((float) $lp['plan_x'] / 100 * (int) $n['largeur'], 1);
    $cy = round((float) $lp['plan_y'] / 100 * (int) $n['hauteur'], 1);
    $libelle = $lp['nom'] . ($courant ? ' (tu es ici)' : '') . ($numero !== null ? ', étape ' . $numero . ' du parcours' : '') . ($horsParcours ? ', hors parcours' : '');
?>
                                    <a href="<?= e(url('visite.php?salle=' . $id)) ?>" class="minimap__lieu dep-<?= e((string) $lp['departement']) ?><?= $lp['type'] === 'couloir' ? ' minimap__lieu--passage' : '' ?><?= $courant ? ' est-courant' : '' ?><?= $horsParcours ? ' est-hors-parcours' : '' ?>" data-aller="<?= $id ?>" data-lieu="<?= $id ?>" aria-label="<?= e($libelle) ?>"<?= $courant ? ' aria-current="location"' : '' ?>>
                                        <circle class="minimap__point" cx="<?= $cx ?>" cy="<?= $cy ?>" r="<?= $lp['type'] === 'couloir' ? 9 : 13 ?>"/>
<?php if ($numero !== null): ?>
                                        <text class="minimap__numero" x="<?= $cx ?>" y="<?= $cy + 5 ?>" text-anchor="middle"><?= $numero ?></text>
<?php endif; ?>
                                    </a>
<?php endforeach; ?>
                                </svg>
                            </div>
                            <figcaption class="minimap__legende-niveau"><?= e((string) $n['nom']) ?></figcaption>
                        </figure>
<?php endforeach; ?>
                    </div>
                    <ul class="minimap__legende" aria-label="Légende du plan">
                        <li class="minimap__legende-item dep-chimie"><span class="pastille" aria-hidden="true"></span>Chimie</li>
                        <li class="minimap__legende-item dep-mmi"><span class="pastille" aria-hidden="true"></span>MMI</li>
                        <li class="minimap__legende-item dep-info"><span class="pastille" aria-hidden="true"></span>Informatique</li>
                        <li class="minimap__legende-item dep-inspe"><span class="pastille" aria-hidden="true"></span>INSPÉ</li>
                        <li class="minimap__legende-item dep-commun"><span class="pastille pastille--petite" aria-hidden="true"></span>Couloirs et espaces communs</li>
                        <li class="minimap__legende-item minimap__legende-item--ici"><span class="pastille pastille--ici" aria-hidden="true"></span>Tu es ici</li>
                    </ul>
                    <p class="aide">Chaque point du plan est un lien : clique dessus pour t’y rendre. <a href="<?= e(url('plan-du-site.php#lieux')) ?>">Liste de tous les lieux</a>.</p>
                </div>
            </section>

            <section class="panneau" id="echanges" aria-labelledby="titre-echanges">
                <h2 class="titre-panneau" id="titre-echanges"><?= icone('message') ?>Questions et avis <span class="compteur" data-nb-contributions>(<?= count($lieu['contributions']) ?>)</span></h2>
                <ol class="liste-contributions" data-contributions>
<?php foreach ($lieu['contributions'] as $c): ?>
<?= View::partial('contribution', ['c' => $c]) ?>
<?php endforeach; ?>
                </ol>
                <p class="liste-contributions__vide" data-contributions-vide<?= $lieu['contributions'] === [] ? '' : ' hidden' ?>>Aucune question ni aucun avis publié sur ce lieu pour l’instant. Sois le premier ou la première !</p>
                <p><a class="lien-fleche" href="<?= e(url('contributions.php')) ?>" data-lien-contributions><?= icone('liste') ?>Toutes les questions et réponses</a></p>

                <details class="depliant" id="contribuer" data-depliant-contribution<?= $formulaireOuvert ? ' open' : '' ?>>
                    <summary class="depliant__titre"><?= icone('message') ?><span>Poser une question ou laisser un avis</span></summary>
                    <div class="depliant__contenu">
<?= View::partial('formulaire-contribution', ['idSalle' => (int) $salle->getId(), 'statuts' => $statuts, 'formulaire' => $form_commentaire, 'restantes' => $restantes]) ?>
                    </div>
                </details>
                <details class="depliant" id="corriger" data-depliant-demande<?= $demandeOuverte ? ' open' : '' ?>>
                    <summary class="depliant__titre"><?= icone('crayon') ?><span>Proposer une correction ou un point d’intérêt</span></summary>
                    <div class="depliant__contenu">
<?= View::partial('formulaire-demande', ['idSalle' => (int) $salle->getId(), 'aVideo' => $video !== null, 'statuts' => $statuts, 'champs' => $champs, 'formulaire' => $form_demande, 'restantes' => $restantes]) ?>
                    </div>
                </details>
                <p class="aide"><a href="<?= e(url('contributions.php#mes-contributions')) ?>">Suivre mes contributions</a> (validées, en attente ou refusées, avec le motif).</p>
            </section>
        </div>
    </div>
</div>

<dialog class="tiroir" data-tiroir-point aria-labelledby="tiroir-titre">
    <div class="tiroir__entete">
        <h2 class="tiroir__titre" id="tiroir-titre"><?= icone('info') ?><span data-tiroir-titre></span></h2>
        <button type="button" class="bouton-icone" data-fermer-dialogue autofocus><?= icone('fermer') ?><span class="visuellement-cache">Fermer</span></button>
    </div>
    <div class="tiroir__corps">
        <p data-tiroir-contenu></p>
    </div>
</dialog>

<dialog class="dialogue-plan" data-dialogue-plan aria-labelledby="titre-plan-agrandi">
    <div class="dialogue-plan__entete">
        <h2 id="titre-plan-agrandi" class="dialogue-plan__titre"><?= icone('plan') ?>Plan de l’IUT</h2>
        <button type="button" class="bouton-icone" data-fermer-dialogue><?= icone('fermer') ?><span class="visuellement-cache">Fermer le plan</span></button>
    </div>
    <div class="dialogue-plan__corps" data-dialogue-plan-corps></div>
</dialog>

<template id="tpl-lien">
    <li>
        <a class="lien-lieu" href="" data-aller="">
            <svg class="icone" aria-hidden="true" focusable="false"><use href=""></use></svg>
            <span class="lien-lieu__nom" data-champ="nom"></span>
            <span class="lien-lieu__meta" data-champ="niveau" hidden></span>
            <span class="lien-lieu__meta lien-lieu__meta--parcours" data-champ="etape" hidden></span>
        </a>
    </li>
</template>

<template id="tpl-point">
    <li>
        <details class="point-info" data-point="">
            <summary class="point-info__titre"><?= icone('info') ?><span data-champ="titre"></span></summary>
            <p class="point-info__contenu" data-champ="contenu"></p>
        </details>
    </li>
</template>

<template id="tpl-contribution">
    <li class="contribution">
        <article class="contribution__article">
            <header class="contribution__entete">
                <span class="badge" data-champ="type"></span>
                <h3 class="contribution__auteur"><span data-champ="auteur"></span> <span class="contribution__statut" data-champ="statut"></span></h3>
                <p class="contribution__date"><time data-champ="date"></time></p>
            </header>
            <p class="contribution__texte" data-champ="contenu"></p>
            <div class="contribution__reponse" data-champ="reponse-bloc" hidden>
                <p class="contribution__reponse-titre"><?= icone('succes') ?> Réponse de l’équipe de l’IUT</p>
                <p data-champ="reponse"></p>
            </div>
        </article>
    </li>
</template>

<script type="application/json" id="donnees-visite"><?= json_script($donnees_js) ?></script>
