<?php
/**
 * Espace public des contributions (RG12 à RG14) et suivi « Mes contributions » (D07, sans compte ni e-mail).
 *
 * @var list<array<string, mixed>>            $contributions
 * @var int                                   $total
 * @var int                                   $numero
 * @var int                                   $pages
 * @var array{type: string|null, salle: int|null} $filtres
 * @var array<int, list<\App\Model\Salle>>    $lieux
 * @var array<string, mixed>                  $miennes
 */

use App\Core\View;

$parametres = array_filter(['type' => $filtres['type'], 'salle' => $filtres['salle']], static fn ($v): bool => $v !== null && $v !== '');
$lienPage = static fn (int $n): string => url('contributions.php?' . http_build_query($parametres + ['page' => $n]));
$mesElements = count($miennes['commentaires']) + count($miennes['demandes']);
?>
<section class="section" aria-labelledby="titre-contributions">
    <div class="conteneur">
        <h1 id="titre-contributions" class="titre-page">Questions et avis des visiteurs</h1>
        <p class="chapo">Chaque contribution est relue par l’équipe de l’IUT avant d’être publiée. Les signalements de problèmes ne sont jamais publiés. Pour participer, ouvre un lieu de la visite et utilise le formulaire « Poser une question ou laisser un avis ».</p>

        <div class="contributions-grille">
            <div class="contributions-grille__principal">
                <form class="filtres" method="get" action="<?= e(url('contributions.php')) ?>" data-filtres>
                    <div class="champ">
                        <label class="champ__label" for="filtre-type">Type</label>
                        <select class="champ__entree" id="filtre-type" name="type">
                            <option value="">Questions et avis</option>
                            <option value="question"<?= selected($filtres['type'] === 'question') ?>>Questions seulement</option>
                            <option value="commentaire"<?= selected($filtres['type'] === 'commentaire') ?>>Avis seulement</option>
                        </select>
                    </div>
                    <div class="champ">
                        <label class="champ__label" for="filtre-salle">Lieu</label>
                        <select class="champ__entree" id="filtre-salle" name="salle">
                            <option value="">Tous les lieux</option>
<?php foreach ($lieux as $etage => $salles): ?>
                            <optgroup label="<?= e(nom_niveau((int) $etage)) ?>">
<?php foreach ($salles as $s): ?>
                                <option value="<?= (int) $s->getId() ?>"<?= selected($filtres['salle'] === $s->getId()) ?>><?= e($s->getNom()) ?></option>
<?php endforeach; ?>
                            </optgroup>
<?php endforeach; ?>
                        </select>
                    </div>
                    <button type="submit" class="bouton bouton--secondaire"><?= icone('filtre') ?><span>Filtrer</span></button>
                </form>

                <p class="resultats" role="status" data-resultats><?= $total ?> contribution<?= $total > 1 ? 's' : '' ?> publiée<?= $total > 1 ? 's' : '' ?><?= $pages > 1 ? ' — page ' . $numero . ' sur ' . $pages : '' ?></p>

<?php if ($contributions === []): ?>
                <p class="vide">Aucune contribution ne correspond à ces critères pour le moment.</p>
<?php else: ?>
                <ol class="liste-contributions liste-contributions--large" data-liste-publique>
<?php foreach ($contributions as $c): ?>
<?= View::partial('contribution', ['c' => $c, 'avecLieu' => true]) ?>
<?php endforeach; ?>
                </ol>
<?php endif; ?>

<?php if ($pages > 1): ?>
                <nav class="pagination" aria-label="Pages de contributions">
                    <ul class="pagination__liste">
<?php if ($numero > 1): ?>
                        <li><a class="pagination__lien" href="<?= e($lienPage($numero - 1)) ?>" rel="prev"><?= icone('chevron-gauche') ?><span>Précédente</span></a></li>
<?php endif; ?>
<?php for ($n = 1; $n <= $pages; $n++): ?>
                        <li><a class="pagination__lien<?= $n === $numero ? ' est-actif' : '' ?>" href="<?= e($lienPage($n)) ?>"<?= $n === $numero ? ' aria-current="page"' : '' ?>><span class="visuellement-cache">Page </span><?= $n ?></a></li>
<?php endfor; ?>
<?php if ($numero < $pages): ?>
                        <li><a class="pagination__lien" href="<?= e($lienPage($numero + 1)) ?>" rel="next"><span>Suivante</span><?= icone('chevron-droite') ?></a></li>
<?php endif; ?>
                    </ul>
                </nav>
<?php endif; ?>
            </div>

            <aside class="contributions-grille__suivi" id="mes-contributions" aria-labelledby="titre-mes-contributions">
                <div class="carte">
                    <h2 id="titre-mes-contributions" class="titre-panneau"><?= icone('utilisateur') ?>Mes contributions</h2>
                    <p class="aide">Sans compte ni e-mail : tes envois sont mémorisés le temps de ta visite, sur ce navigateur.</p>
<?php if ($mesElements === 0): ?>
                    <p>Tu n’as encore rien envoyé pendant cette visite.</p>
<?php else: ?>
                    <ul class="suivi">
<?php foreach ($miennes['commentaires'] as $c): ?>
                        <li class="suivi__item">
                            <span class="etat etat--<?= e((string) $c['etat']) ?>"><?= e((string) $c['etat_libelle']) ?></span>
                            <p class="suivi__texte"><strong><?= e((string) $c['type_libelle']) ?></strong> sur <a href="<?= e(url('visite.php?salle=' . (int) $c['id_salle'])) ?>"><?= e((string) $c['nom_salle']) ?></a> : « <?= e(mb_strimwidth((string) $c['contenu'], 0, 90, '…')) ?> »</p>
<?php if ($c['etat'] === 'refusee' && !empty($c['motif'])): ?>
                            <p class="suivi__motif"><strong>Motif :</strong> <?= e((string) $c['motif']) ?></p>
<?php elseif ($c['etat'] === 'en_attente'): ?>
                            <p class="suivi__motif">L’équipe va relire ton message.</p>
<?php elseif (!empty($c['reponse'])): ?>
                            <p class="suivi__motif"><?= icone('succes') ?> L’équipe t’a répondu.</p>
<?php endif; ?>
                        </li>
<?php endforeach; ?>
<?php foreach ($miennes['demandes'] as $d): ?>
                        <li class="suivi__item">
                            <span class="etat etat--<?= e((string) $d['etat']) ?>"><?= e((string) $d['etat_libelle']) ?></span>
                            <p class="suivi__texte"><strong>Proposition</strong> (<?= e(mb_strtolower((string) $d['champ_libelle'])) ?>) pour <a href="<?= e(url('visite.php?salle=' . (int) $d['id_salle'])) ?>"><?= e((string) $d['nom_salle']) ?></a></p>
<?php if ($d['etat'] === 'refusee' && !empty($d['motif'])): ?>
                            <p class="suivi__motif"><strong>Motif :</strong> <?= e((string) $d['motif']) ?></p>
<?php endif; ?>
                        </li>
<?php endforeach; ?>
                    </ul>
<?php endif; ?>
                    <p class="suivi__quota"><?= (int) $miennes['restantes'] ?> contribution<?= $miennes['restantes'] > 1 ? 's' : '' ?> encore possible<?= $miennes['restantes'] > 1 ? 's' : '' ?> pendant cette visite.</p>
                </div>
            </aside>
        </div>
    </div>
</section>
