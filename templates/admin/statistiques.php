<?php
/**
 * Statistiques internes (Admin et Modo) : indicateurs de la période, visites par jour, formations,
 * durées choisies, entonnoir d'un parcours (RG08, RG09), lieux les plus vus, contributions, dernières sessions.
 * Graphiques en HTML/CSS (classes part-N, sans style en ligne) ; chaque graphique a son tableau de données.
 *
 * @var int                                  $periode
 * @var array<int, string>                   $periodes
 * @var array<string, string>                $durees
 * @var list<\App\Model\Formation>           $formations
 * @var \App\Model\Formation|null            $formation
 * @var array<string, int|float>             $indicateurs
 * @var list<array{jour: string, visites: int}> $par_jour
 * @var list<array<string, mixed>>           $par_formation
 * @var array<string, int>                   $par_duree
 * @var list<array<string, mixed>>           $par_etape
 * @var list<array<string, mixed>>           $lieux
 * @var array<string, array<string, int>>    $contributions
 * @var list<array<string, mixed>>           $sessions
 */

use App\Core\Config;
use App\Core\View;
use App\Model\Enum\EtatContribution;
use App\Model\Enum\TypeContribution;

$libellePeriode = mb_strtolower($periodes[$periode]);
$joursHistogramme = count($par_jour);
$series = array_map(static fn (array $j): array => [
    'court'  => (new DateTimeImmutable($j['jour']))->format('d/m'),
    'long'   => date_fr($j['jour']),
    'valeur' => (int) $j['visites'],
], $par_jour);
$totalDurees = array_sum($par_duree);
$maxVues = max(1, ...array_map(static fn (array $e): int => (int) $e['vues'], $par_etape ?: [['vues' => 0]]));
$conservation = (int) Config::get('visite.conservation_mois', 13);
$parametres = static fn (array $changements): string => url('admin/statistiques.php?' . http_build_query($changements + [
    'periode'   => $periode,
    'formation' => $formation?->getId(),
]));
?>
<div class="admin-titre admin-titre--actions">
    <div>
        <p class="surtitre">Suivi</p>
        <h1>Statistiques</h1>
        <p class="chapo">Calculées sur notre serveur à partir des visites anonymes : ni adresse IP, ni cookie de mesure, ni outil tiers.</p>
    </div>
    <form class="formulaire--ligne choix-periode" method="get" action="<?= e(url('admin/statistiques.php')) ?>">
<?php if ($formation !== null): ?>
        <input type="hidden" name="formation" value="<?= e($formation->getId()) ?>">
<?php endif; ?>
        <div class="champ">
            <label class="champ__label" for="choix-periode">Période</label>
            <select class="champ__entree" id="choix-periode" name="periode">
<?php foreach ($periodes as $jours => $libelle): ?>
                <option value="<?= e($jours) ?>"<?= selected($jours === $periode) ?>><?= e($libelle) ?></option>
<?php endforeach; ?>
            </select>
        </div>
        <button type="submit" class="bouton bouton--petit">Afficher</button>
    </form>
</div>

<nav class="sommaire-local" aria-label="Sections des statistiques">
    <ul>
        <li><a href="#frequentation">Fréquentation</a></li>
        <li><a href="#formations">Formations et durées</a></li>
        <li><a href="#entonnoir">Étapes d’un parcours</a></li>
        <li><a href="#lieux-populaires">Lieux les plus vus</a></li>
        <li><a href="#contributions">Contributions</a></li>
        <li><a href="#sessions">Dernières visites</a></li>
    </ul>
</nav>

<section class="admin-section" id="frequentation" aria-labelledby="titre-frequentation" tabindex="-1">
    <h2 class="titre-panneau" id="titre-frequentation"><?= icone('statistiques') ?>Fréquentation : <?= e($libellePeriode) ?></h2>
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
            <dd class="indicateur__detail"><?= e(pluriel($indicateurs['avis_total'], 'avis', 'avis')) ?> (RG10)</dd>
        </div>
        <div class="indicateur">
            <dt>Visites en mode PMR</dt>
            <dd class="indicateur__valeur"><?= e(nombre($indicateurs['pmr'])) ?></dd>
            <dd class="indicateur__detail">parcours adapté au fauteuil</dd>
        </div>
    </dl>
    <div class="carte">
<?= View::render('admin/partials/histogramme', [
    'id'     => 'graphique-jours',
    'titre'  => sprintf('Visites par jour, %d derniers jours', $joursHistogramme),
    'series' => $series,
    'unite'  => 'visite',
], null) ?>
<?php if ($periode > $joursHistogramme): ?>
        <p class="graphique__note">Le graphique est limité aux <?= e($joursHistogramme) ?> derniers jours pour rester lisible ; les indicateurs couvrent toute la période.</p>
<?php endif; ?>
    </div>
</section>

<section class="admin-section" id="formations" aria-labelledby="titre-formations" tabindex="-1">
    <h2 class="titre-panneau" id="titre-formations"><?= icone('formation') ?>Formations et durées choisies</h2>
    <div class="grille-graphiques">
        <div class="carte">
<?= View::render('admin/partials/barres', [
    'id'     => 'graphique-formations',
    'titre'  => 'Visites par formation choisie',
    'lignes' => array_map(static fn (array $f): array => [
        'libelle' => $f['nom'],
        'valeur'  => (int) $f['visites'],
        'texte'   => pluriel((int) $f['visites'], 'visite'),
        'detail'  => $f['taux'] !== null ? nombre((float) $f['taux'], 1) . ' % de parcours terminés' : 'sans parcours guidé',
        'classe'  => $f['id'] === null ? 'barres__ligne--neutre' : null,
    ], array_values(array_filter($par_formation, static fn (array $f): bool => (int) $f['visites'] > 0))),
    'note'   => 'Une visite peut porter sur plusieurs formations (RG07). En gris : visites sans parcours.',
    'entete_libelle' => 'Formation',
    'entete_valeur'  => 'Visites',
    'entete_detail'  => 'Parcours terminés',
], null) ?>
        </div>
        <div class="carte">
<?= View::render('admin/partials/barres', [
    'id'     => 'graphique-durees',
    'titre'  => 'Durée de visite choisie',
    'lignes' => $totalDurees === 0 ? [] : array_map(static fn (string $cle, int $nb): array => [
        'libelle' => $durees[$cle] ?? $cle,
        'valeur'  => $nb,
        'texte'   => pluriel($nb, 'visite'),
        'detail'  => nombre($nb / $totalDurees * 100) . ' % des visites',
    ], array_keys($par_duree), array_values($par_duree)),
    'note'   => null,
    'entete_libelle' => 'Durée choisie',
    'entete_valeur'  => 'Visites',
    'entete_detail'  => 'Part',
], null) ?>
        </div>
    </div>

    <div class="tableau-conteneur" tabindex="0" role="region" aria-labelledby="legende-formations">
        <table class="tableau">
            <caption id="legende-formations">Détail par formation (<?= e($libellePeriode) ?>)</caption>
            <thead>
                <tr>
                    <th scope="col">Formation</th>
                    <th scope="col" class="nombre">Visites</th>
                    <th scope="col" class="nombre">Terminées</th>
                    <th scope="col" class="nombre">Taux de fin</th>
                    <th scope="col" class="nombre">En mode PMR</th>
                    <th scope="col" class="nombre">Durée moyenne</th>
                </tr>
            </thead>
            <tbody>
<?php foreach ($par_formation as $ligne): ?>
                <tr>
                    <th scope="row"><?= e($ligne['nom']) ?><?php if ($ligne['id'] !== null): ?> <span class="badge"><?= e($ligne['code']) ?></span><?php endif; ?></th>
                    <td class="nombre"><?= e(nombre((int) $ligne['visites'])) ?></td>
                    <td class="nombre"><?= $ligne['id'] !== null ? e(nombre((int) $ligne['terminees'])) : '<span aria-label="sans objet">—</span>' ?></td>
                    <td class="nombre"><?= $ligne['taux'] !== null ? e(nombre((float) $ligne['taux'], 1)) . ' %' : '<span aria-label="sans objet">—</span>' ?></td>
                    <td class="nombre"><?= $ligne['pmr'] !== null ? e(nombre((int) $ligne['pmr'])) : '<span aria-label="sans objet">—</span>' ?></td>
                    <td class="nombre"><?= (int) $ligne['visites'] > 0 ? e(format_duree((int) $ligne['duree_moyenne'])) : '<span aria-label="sans objet">—</span>' ?></td>
                </tr>
<?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="admin-section" id="entonnoir" aria-labelledby="titre-entonnoir" tabindex="-1">
    <div class="admin-section__entete">
        <h2 class="titre-panneau" id="titre-entonnoir"><?= icone('parcours') ?>Étapes d’un parcours : vues et abandons</h2>
<?php if (count($formations) > 1): ?>
        <form class="formulaire--ligne" method="get" action="<?= e(url('admin/statistiques.php')) ?>#entonnoir">
            <input type="hidden" name="periode" value="<?= e($periode) ?>">
            <div class="champ">
                <label class="champ__label" for="choix-formation-stats">Formation</label>
                <select class="champ__entree" id="choix-formation-stats" name="formation">
<?php foreach ($formations as $choix): ?>
                    <option value="<?= e($choix->getId()) ?>"<?= selected($choix->getId() === $formation?->getId()) ?>><?= e($choix->getNom()) ?></option>
<?php endforeach; ?>
                </select>
            </div>
            <button type="submit" class="bouton bouton--petit">Afficher</button>
        </form>
<?php endif; ?>
    </div>
<?php if ($formation === null): ?>
    <p class="etat-vide"><?= icone('parcours') ?>Aucun parcours publié pour l’instant.</p>
<?php else: ?>
    <p class="aide aide--bloc">Parcours « <?= e($formation->getNom()) ?> » : nombre de visiteurs ayant affiché chaque étape (RG08) et nombre de visites arrêtées à cette étape sans atteindre l’écran de fin (RG09).</p>
    <div class="tableau-conteneur" tabindex="0" role="region" aria-labelledby="legende-entonnoir">
        <table class="tableau tableau--entonnoir">
            <caption id="legende-entonnoir">Étapes du parcours « <?= e($formation->getNom()) ?> » (<?= e($libellePeriode) ?>)</caption>
            <thead>
                <tr>
                    <th scope="col" class="nombre">N°</th>
                    <th scope="col">Étape</th>
                    <th scope="col">Priorité</th>
                    <th scope="col">Vues</th>
                    <th scope="col" class="nombre">Temps moyen</th>
                    <th scope="col" class="nombre">Abandons</th>
                </tr>
            </thead>
            <tbody>
<?php foreach ($par_etape as $etape): ?>
                <tr<?= (int) $etape['abandons'] > 0 && (int) $etape['abandons'] >= max(1, (int) round((int) $etape['vues'] * 0.25)) ? ' class="est-alerte"' : '' ?>>
                    <td class="nombre"><?= e($etape['ordre']) ?></td>
                    <th scope="row"><?= e($etape['nom']) ?></th>
                    <td><?= $etape['priorite'] === 'facultative' ? 'Facultative' : 'Essentielle' ?></td>
                    <td>
                        <span class="barre-cellule" aria-hidden="true"><span class="barre-cellule__barre <?= e(classe_part((int) $etape['vues'], $maxVues)) ?>"></span></span>
                        <?= e(nombre((int) $etape['vues'])) ?>
                    </td>
                    <td class="nombre"><?= (int) $etape['vues'] > 0 ? e(format_duree((int) $etape['temps_moyen'])) : '—' ?></td>
                    <td class="nombre"><?= e(nombre((int) $etape['abandons'])) ?></td>
                </tr>
<?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <p class="graphique__note">Les lignes surlignées concentrent au moins un quart d’abandons : vérifiez le texte guide, la photo ou la durée de ces étapes.</p>
<?php endif; ?>
</section>

<div class="grille-graphiques">
    <section class="admin-section carte" id="lieux-populaires" aria-labelledby="titre-lieux-populaires" tabindex="-1">
        <h2 class="titre-panneau" id="titre-lieux-populaires"><?= icone('lieu') ?>Lieux les plus vus</h2>
<?= View::render('admin/partials/barres', [
    'id'     => 'graphique-lieux',
    'titre'  => 'Affichages par lieu, toutes visites (' . $libellePeriode . ')',
    'lignes' => array_map(static fn (array $l): array => [
        'libelle' => (string) $l['nom'],
        'valeur'  => (int) $l['vues'],
        'texte'   => pluriel((int) $l['vues'], 'vue'),
        'detail'  => 'temps moyen ' . format_duree((int) round((float) $l['temps_moyen'])) . ' · ' . libelle_departement((string) $l['departement']),
    ], $lieux),
    'note'   => null,
    'entete_libelle' => 'Lieu',
    'entete_valeur'  => 'Affichages',
    'entete_detail'  => 'Temps moyen et département',
], null) ?>
    </section>

    <section class="admin-section carte" id="contributions" aria-labelledby="titre-contributions" tabindex="-1">
        <h2 class="titre-panneau" id="titre-contributions"><?= icone('message') ?>Contributions des visiteurs</h2>
        <div class="tableau-conteneur" tabindex="0" role="region" aria-labelledby="legende-contributions">
            <table class="tableau">
                <caption id="legende-contributions">Contributions par type et par état (depuis l’ouverture)</caption>
                <thead>
                    <tr>
                        <th scope="col">Type</th>
<?php foreach (EtatContribution::cases() as $etat): ?>
                        <th scope="col" class="nombre"><?= e($etat->libelle()) ?></th>
<?php endforeach; ?>
                        <th scope="col" class="nombre">Total</th>
                    </tr>
                </thead>
                <tbody>
<?php foreach (TypeContribution::cases() as $type): ?>
<?php $ligne = $contributions[$type->value] ?? []; ?>
                    <tr>
                        <th scope="row"><?= e($type->libelle()) ?></th>
<?php foreach (EtatContribution::cases() as $etat): ?>
                        <td class="nombre"><?= e(nombre($ligne[$etat->value] ?? 0)) ?></td>
<?php endforeach; ?>
                        <td class="nombre"><strong><?= e(nombre(array_sum($ligne))) ?></strong></td>
                    </tr>
<?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <p><a class="lien-fleche" href="<?= e(url('admin/contributions.php')) ?>">Ouvrir la file de modération<?= icone('chevron-droite') ?></a></p>
    </section>
</div>

<section class="admin-section" id="sessions" aria-labelledby="titre-sessions" tabindex="-1">
    <h2 class="titre-panneau" id="titre-sessions"><?= icone('horloge') ?>Dernières visites</h2>
<?php if ($sessions === []): ?>
    <p class="etat-vide">Aucune visite enregistrée pour l’instant.</p>
<?php else: ?>
    <div class="tableau-conteneur" tabindex="0" role="region" aria-labelledby="legende-sessions">
        <table class="tableau tableau--compact">
            <caption id="legende-sessions">Les <?= e(count($sessions)) ?> dernières visites (identifiant de session anonyme, non affiché)</caption>
            <thead>
                <tr>
                    <th scope="col">Début</th>
                    <th scope="col">Parcours</th>
                    <th scope="col">Durée choisie</th>
                    <th scope="col">PMR</th>
                    <th scope="col" class="nombre">Étapes vues</th>
                    <th scope="col" class="nombre">Temps total</th>
                    <th scope="col">Fin</th>
                    <th scope="col">Avis</th>
                </tr>
            </thead>
            <tbody>
<?php foreach ($sessions as $session): ?>
                <tr>
                    <td><?= balise_date((string) $session['cree_le'], false) ?></td>
                    <td><?= e($session['formation'] !== null ? (string) $session['formation'] : 'Navigation libre') ?></td>
                    <td><?= e($durees[(string) $session['duree']] ?? (string) $session['duree']) ?></td>
                    <td><?= (int) $session['pmr'] === 1 ? 'Oui' : 'Non' ?></td>
                    <td class="nombre"><?= e(nombre((int) $session['nb_etapes'])) ?></td>
                    <td class="nombre"><?= e(format_duree((int) $session['temps_total'])) ?></td>
                    <td>
<?php if ($session['terminee_le'] !== null): ?>
                        <span class="etat etat--validee">Terminée</span>
<?php elseif ($session['derniere_salle'] !== null): ?>
                        <span class="etat etat--en_attente">Arrêt</span> à « <?= e((string) $session['derniere_salle']) ?> »
<?php else: ?>
                        <span class="etat">Non commencée</span>
<?php endif; ?>
                    </td>
                    <td><?= $session['aide'] === null ? '<span aria-label="pas d’avis">—</span>' : ((int) $session['aide'] === 1 ? 'Utile' : 'Pas utile') ?></td>
                </tr>
<?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
    <p class="note-rgpd"><?= icone('cadenas') ?><span>Données anonymes : chaque visite est un identifiant aléatoire, sans compte, sans adresse e-mail ni adresse IP. Elles sont supprimées au bout de <?= e($conservation) ?> mois (script <code>tools/purge_visites.php</code>).</span></p>
</section>
