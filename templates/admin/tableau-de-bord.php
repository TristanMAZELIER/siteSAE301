<?php
/**
 * A01 — Tableau de bord : à traiter, indicateurs des 30 derniers jours, file et dernières décisions.
 *
 * @var \App\Model\Administrateur                       $admin
 * @var array<string, mixed>                            $a_traiter
 * @var bool                                            $est_admin
 * @var array<string, int|float>                        $indicateurs
 * @var list<array{jour: string, visites: int}>         $par_jour
 * @var \App\Model\Commentaire[]                        $plus_anciennes
 * @var list<array<string, mixed>>                      $historique
 */

use App\Core\View;
use App\Model\Enum\EtatContribution;
use App\Model\Enum\TypeContribution;

$brouillons = $a_traiter['brouillons'];
$rienATraiter = $a_traiter['contributions'] === 0 && $a_traiter['demandes'] === 0 && $brouillons === [] && $a_traiter['sans_photo'] === 0;
$series = array_map(static fn (array $j): array => [
    'court'  => (new DateTimeImmutable($j['jour']))->format('d/m'),
    'long'   => date_fr($j['jour']),
    'valeur' => (int) $j['visites'],
], $par_jour);
?>
<div class="admin-titre">
    <p class="surtitre">Tableau de bord</p>
    <h1>Bonjour <?= e($admin->getLogin()) ?></h1>
    <p class="chapo">Nous sommes le <?= e(date_fr(new DateTimeImmutable(), false, true)) ?>. Voici ce qui attend une décision.</p>
</div>

<div class="tableau-de-bord">
    <div class="tableau-de-bord__principal">
        <section class="admin-section" aria-labelledby="titre-a-traiter">
            <h2 class="titre-panneau" id="titre-a-traiter"><?= icone('alerte') ?>À traiter</h2>
<?php if ($rienATraiter): ?>
            <p class="etat-vide"><?= icone('succes') ?>Rien n’attend de décision pour le moment.</p>
<?php endif; ?>
            <ul class="a-traiter">
                <li class="a-traiter__element<?= $a_traiter['contributions'] > 0 ? ' est-actif' : '' ?>">
                    <?= icone('moderation', 'icone a-traiter__icone') ?>
                    <p class="a-traiter__texte">
                        <span class="a-traiter__nombre"><?= e(nombre($a_traiter['contributions'])) ?></span>
                        <?= $a_traiter['contributions'] > 1 ? 'contributions en attente' : 'contribution en attente' ?>
<?php if ($a_traiter['signalements'] > 0): ?>
                        <span class="a-traiter__detail est-urgent">dont <?= e(pluriel($a_traiter['signalements'], 'signalement')) ?> à vérifier en priorité</span>
<?php endif; ?>
                    </p>
                    <a class="bouton bouton--petit<?= $a_traiter['contributions'] > 0 ? ' bouton--principal' : '' ?>" href="<?= e(url('admin/contributions.php')) ?>">Modérer<span class="visuellement-cache"> les contributions</span></a>
                </li>
                <li class="a-traiter__element<?= $a_traiter['demandes'] > 0 ? ' est-actif' : '' ?>">
                    <?= icone('demandes', 'icone a-traiter__icone') ?>
                    <p class="a-traiter__texte">
                        <span class="a-traiter__nombre"><?= e(nombre($a_traiter['demandes'])) ?></span>
                        <?= $a_traiter['demandes'] > 1 ? 'demandes de modification' : 'demande de modification' ?>
                    </p>
                    <a class="bouton bouton--petit<?= $a_traiter['demandes'] > 0 ? ' bouton--principal' : '' ?>" href="<?= e(url('admin/demandes.php')) ?>">Examiner<span class="visuellement-cache"> les demandes de modification</span></a>
                </li>
<?php if ($est_admin): ?>
                <li class="a-traiter__element<?= $brouillons !== [] ? ' est-actif' : '' ?>">
                    <?= icone('parcours', 'icone a-traiter__icone') ?>
                    <p class="a-traiter__texte">
                        <span class="a-traiter__nombre"><?= e(nombre(count($brouillons))) ?></span>
                        <?= count($brouillons) > 1 ? 'parcours en brouillon non publiés' : 'parcours en brouillon non publié' ?>
<?php if ($brouillons !== []): ?>
                        <span class="a-traiter__detail"><?= e(implode(', ', array_map(static fn ($f): string => $f->getNom(), $brouillons))) ?></span>
<?php endif; ?>
                    </p>
                    <a class="bouton bouton--petit" href="<?= e(url($brouillons !== [] ? 'admin/parcours.php?formation=' . $brouillons[0]->getId() : 'admin/formations.php')) ?>">Ouvrir<span class="visuellement-cache"> l’éditeur de parcours</span></a>
                </li>
                <li class="a-traiter__element<?= $a_traiter['sans_photo'] > 0 ? ' est-actif' : '' ?>">
                    <?= icone('vue-360', 'icone a-traiter__icone') ?>
                    <p class="a-traiter__texte">
                        <span class="a-traiter__nombre"><?= e(nombre($a_traiter['sans_photo'])) ?></span>
                        <?= $a_traiter['sans_photo'] > 1 ? 'lieux sans photo 360°' : 'lieu sans photo 360°' ?>
                        <span class="a-traiter__detail"><?= e(pluriel($a_traiter['photos_a_deposer'], 'fichier')) ?> de photo à déposer (visuel provisoire affiché)</span>
                    </p>
                    <a class="bouton bouton--petit" href="<?= e(url('admin/lieux.php?photo=' . ($a_traiter['sans_photo'] > 0 ? 'manquante' : 'a_venir'))) ?>">Voir<span class="visuellement-cache"> les lieux concernés</span></a>
                </li>
<?php endif; ?>
            </ul>
        </section>

        <section class="admin-section" aria-labelledby="titre-indicateurs">
            <div class="admin-section__entete">
                <h2 class="titre-panneau" id="titre-indicateurs"><?= icone('statistiques') ?>Les 30 derniers jours</h2>
                <a class="lien-fleche" href="<?= e(url('admin/statistiques.php')) ?>">Toutes les statistiques<?= icone('chevron-droite') ?></a>
            </div>
            <dl class="indicateurs">
                <div class="indicateur">
                    <dt>Visites</dt>
                    <dd class="indicateur__valeur"><?= e(nombre($indicateurs['visites'])) ?></dd>
                    <dd class="indicateur__detail"><?= e(pluriel($indicateurs['guidees'], 'parcours guidé', 'parcours guidés')) ?></dd>
                </div>
                <div class="indicateur">
                    <dt>Parcours guidés terminés</dt>
                    <dd class="indicateur__valeur"><?= e(nombre($indicateurs['taux_completion'], 1)) ?> %</dd>
                    <dd class="indicateur__detail"><?= e(nombre($indicateurs['terminees'])) ?> sur <?= e(nombre($indicateurs['guidees'])) ?></dd>
                </div>
                <div class="indicateur">
                    <dt>Durée moyenne</dt>
                    <dd class="indicateur__valeur"><?= e(format_duree((int) $indicateurs['duree_moyenne'])) ?></dd>
                    <dd class="indicateur__detail">temps passé sur les vues</dd>
                </div>
                <div class="indicateur">
                    <dt>Visite jugée utile</dt>
                    <dd class="indicateur__valeur"><?= e(nombre($indicateurs['avis_positifs'], 1)) ?> %</dd>
                    <dd class="indicateur__detail"><?= e(pluriel($indicateurs['avis_total'], 'avis', 'avis')) ?></dd>
                </div>
                <div class="indicateur">
                    <dt>Visites en mode PMR</dt>
                    <dd class="indicateur__valeur"><?= e(nombre($indicateurs['pmr'])) ?></dd>
                    <dd class="indicateur__detail">parcours adapté au fauteuil</dd>
                </div>
            </dl>
<?= View::render('admin/partials/histogramme', [
    'id'     => 'graphique-jours',
    'titre'  => 'Visites par jour, 14 derniers jours',
    'series' => $series,
    'unite'  => 'visite',
], null) ?>
        </section>
    </div>

    <div class="tableau-de-bord__lateral">
        <section class="admin-section carte" aria-labelledby="titre-file">
            <h2 class="titre-panneau" id="titre-file"><?= icone('horloge') ?>Plus anciennes en attente</h2>
<?php if ($plus_anciennes === []): ?>
            <p class="etat-vide">Aucune contribution en attente.</p>
<?php else: ?>
            <ol class="liste-compacte">
<?php foreach ($plus_anciennes as $c): ?>
                <li class="liste-compacte__element<?= $c->getType() === TypeContribution::SIGNALEMENT ? ' est-signalement' : '' ?>">
                    <span class="badge badge--<?= e($c->getType()->value) ?>"><?= e($c->getType()->libelle()) ?></span>
                    <a href="<?= e(url('admin/contributions.php#contribution-' . $c->getId())) ?>">« <?= e(extrait($c->getContenu(), 80)) ?> »</a>
                    <span class="liste-compacte__meta"><?= e((string) $c->getNomSalle()) ?> · <?= e($c->getNomAuteur()) ?> · reçue <?= balise_date($c->getCreeLe()) ?></span>
                </li>
<?php endforeach; ?>
            </ol>
            <p><a class="lien-fleche" href="<?= e(url('admin/contributions.php')) ?>">Ouvrir la file de modération<?= icone('chevron-droite') ?></a></p>
<?php endif; ?>
        </section>

        <section class="admin-section carte" aria-labelledby="titre-historique">
            <h2 class="titre-panneau" id="titre-historique"><?= icone('liste') ?>Dernières décisions</h2>
<?php if ($historique === []): ?>
            <p class="etat-vide">Aucune décision enregistrée.</p>
<?php else: ?>
            <ol class="liste-compacte">
<?php foreach ($historique as $ligne): ?>
<?php $etat = EtatContribution::tryFrom((string) $ligne['etat']) ?? EtatContribution::EN_ATTENTE; ?>
                <li class="liste-compacte__element">
<?php $date = $ligne['repondu_le'] ?? $ligne['modere_le'] ?? null; ?>
                    <span class="etat etat--<?= e($etat->value) ?>"><?= e($etat->libelle()) ?></span>
                    <span>« <?= e(extrait((string) $ligne['contenu'], 70)) ?> »</span>
                    <span class="liste-compacte__meta"><?= e((string) $ligne['nom_salle']) ?> · par <strong><?= e((string) ($ligne['login'] ?? 'compte supprimé')) ?></strong><?= $date !== null ? ' · ' . balise_date((string) $date) : '' ?><?= !empty($ligne['repondu_le']) ? ' · réponse publiée' : '' ?></span>
                </li>
<?php endforeach; ?>
            </ol>
<?php endif; ?>
        </section>
    </div>
</div>
