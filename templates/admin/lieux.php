<?php
/**
 * A02 — Lieux et étapes : tableau filtrable (niveau, département, type, photo 360°, recherche).
 * La suppression est refusée tant que le lieu appartient à un parcours (RG06).
 *
 * @var list<array{salle: \App\Model\Salle, photo: string, compteurs: array<string, int>}> $lignes
 * @var int                                       $total
 * @var array<string, mixed>                      $filtres
 * @var bool                                      $filtre_actif
 * @var array<int, array<string, mixed>>          $niveaux
 * @var list<\App\Model\Enum\Departement>         $departements
 * @var list<\App\Model\Enum\TypeSalle>           $types
 * @var array<string, string>                     $etats_photo
 * @var string                                    $requete
 */

$libellesPhoto = ['disponible' => 'En ligne', 'a_venir' => 'À déposer', 'manquante' => 'Aucune'];
$classesPhoto = ['disponible' => 'validee', 'a_venir' => 'en_attente', 'manquante' => 'refusee'];
?>
<div class="admin-titre admin-titre--actions">
    <div>
        <p class="surtitre">Contenus de la visite</p>
        <h1>Lieux et étapes</h1>
        <p class="chapo"><?= e(pluriel($total, 'lieu', 'lieux')) ?> photographiés ou à photographier. Chaque lieu a une description texte, une photo 360°, des flèches vers les lieux voisins et, si besoin, des points d’information.</p>
    </div>
    <a class="bouton bouton--principal" href="<?= e(url('admin/lieu.php')) ?>"><?= icone('plus') ?>Nouveau lieu</a>
</div>

<form class="filtres filtres--grille" method="get" action="<?= e(url('admin/lieux.php')) ?>" role="search" aria-label="Filtrer les lieux">
    <div class="champ">
        <label class="champ__label" for="filtre-recherche">Rechercher</label>
        <input class="champ__entree" type="search" id="filtre-recherche" name="recherche" value="<?= e((string) $filtres['recherche']) ?>" maxlength="60" placeholder="Nom ou description">
    </div>
    <div class="champ">
        <label class="champ__label" for="filtre-etage">Niveau</label>
        <select class="champ__entree" id="filtre-etage" name="etage">
            <option value="">Tous les niveaux</option>
<?php foreach ($niveaux as $etage => $niveau): ?>
            <option value="<?= e($etage) ?>"<?= selected($filtres['etage'] === $etage) ?>><?= e((string) $niveau['nom']) ?></option>
<?php endforeach; ?>
        </select>
    </div>
    <div class="champ">
        <label class="champ__label" for="filtre-departement">Département</label>
        <select class="champ__entree" id="filtre-departement" name="departement">
            <option value="">Tous les départements</option>
<?php foreach ($departements as $departement): ?>
            <option value="<?= e($departement->value) ?>"<?= selected($filtres['departement'] === $departement->value) ?>><?= e($departement->libelle()) ?></option>
<?php endforeach; ?>
        </select>
    </div>
    <div class="champ">
        <label class="champ__label" for="filtre-type">Type</label>
        <select class="champ__entree" id="filtre-type" name="type">
            <option value="">Salles et couloirs</option>
<?php foreach ($types as $type): ?>
            <option value="<?= e($type->value) ?>"<?= selected($filtres['type'] === $type->value) ?>><?= e($type->libelle()) ?></option>
<?php endforeach; ?>
        </select>
    </div>
    <div class="champ">
        <label class="champ__label" for="filtre-photo">Photo 360°</label>
        <select class="champ__entree" id="filtre-photo" name="photo">
            <option value="">Toutes</option>
<?php foreach ($etats_photo as $cle => $libelle): ?>
            <option value="<?= e($cle) ?>"<?= selected($filtres['photo'] === $cle) ?>><?= e($libelle) ?></option>
<?php endforeach; ?>
        </select>
    </div>
    <div class="filtres__actions">
        <button type="submit" class="bouton bouton--petit bouton--principal"><?= icone('recherche') ?>Filtrer</button>
<?php if ($filtre_actif): ?>
        <a class="bouton bouton--petit bouton--discret" href="<?= e(url('admin/lieux.php')) ?>">Effacer les filtres</a>
<?php endif; ?>
    </div>
</form>

<p class="barre-outils__resume" role="status"><?= e(pluriel(count($lignes), 'lieu affiché', 'lieux affichés')) ?><?= $filtre_actif ? ' (filtres actifs)' : '' ?>.</p>

<?php if ($lignes === []): ?>
<p class="etat-vide"><?= icone('recherche') ?>Aucun lieu ne correspond à ces filtres.</p>
<?php else: ?>
<div class="tableau-conteneur" tabindex="0" role="region" aria-labelledby="legende-lieux">
    <table class="tableau tableau--lieux">
        <caption id="legende-lieux">Lieux et étapes de la visite, classés par niveau</caption>
        <thead>
            <tr>
                <th scope="col">Lieu</th>
                <th scope="col">Niveau</th>
                <th scope="col">Département</th>
                <th scope="col">Accès fauteuil</th>
                <th scope="col">Photo 360°</th>
                <th scope="col" class="nombre">Flèches</th>
                <th scope="col" class="nombre">Points d’info</th>
                <th scope="col" class="nombre">Parcours</th>
                <th scope="col"><span class="visuellement-cache">Actions</span></th>
            </tr>
        </thead>
        <tbody>
<?php foreach ($lignes as $ligne): ?>
<?php $s = $ligne['salle']; $n = $ligne['compteurs']; $nom = $s->getNom(); ?>
            <tr id="lieu-<?= e($s->getId()) ?>">
                <th scope="row">
                    <a class="tableau__lien" href="<?= e(url('admin/lieu.php?id=' . $s->getId())) ?>"><?= e($nom) ?></a>
<?php if ($s->estCouloir()): ?>
                    <span class="badge">Passage</span>
<?php endif; ?>
<?php if ($n['en_attente'] > 0): ?>
                    <a class="badge badge--alerte" href="<?= e(url('admin/contributions.php')) ?>"><?= e(pluriel($n['en_attente'], 'contribution')) ?> en attente</a>
<?php endif; ?>
                </th>
                <td><?= e(nom_niveau($s->getEtage())) ?></td>
                <td><span class="pastille pastille--petite dep-<?= e($s->getDepartement()->value) ?>" aria-hidden="true"></span> <?= e($s->getDepartement()->libelle()) ?></td>
                <td><?= $s->isAccessiblePmr() ? 'Oui' : '<strong class="texte-alerte">Non</strong>' ?></td>
                <td><span class="etat etat--<?= e($classesPhoto[$ligne['photo']]) ?>" title="<?= e($etats_photo[$ligne['photo']]) ?>"><?= e($libellesPhoto[$ligne['photo']]) ?></span></td>
                <td class="nombre"><?= e($n['liens']) ?></td>
                <td class="nombre"><?= e($n['points']) ?></td>
                <td class="nombre"><?= e($n['parcours']) ?></td>
                <td class="tableau__actions">
                    <a class="bouton-icone bouton-icone--petit" href="<?= e(url('admin/lieu.php?id=' . $s->getId())) ?>" title="Modifier"><?= icone('crayon') ?><span class="visuellement-cache">Modifier « <?= e($nom) ?> »</span></a>
                    <a class="bouton-icone bouton-icone--petit" href="<?= e(url('visite.php?salle=' . $s->getId())) ?>" target="_blank" rel="noopener" title="Voir côté visiteur"><?= icone('oeil') ?><span class="visuellement-cache">Voir « <?= e($nom) ?> » côté visiteur (nouvel onglet)</span></a>
<?php if ($n['parcours'] === 0): ?>
                    <form class="formulaire-en-ligne" method="post" action="<?= e(url('admin/lieux.php' . $requete)) ?>"
                          data-confirmer="<?= e(sprintf('Supprimer « %s » ? Ses flèches, points d’information, médias et contributions seront aussi supprimés.', $nom)) ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="supprimer">
                        <input type="hidden" name="id" value="<?= e($s->getId()) ?>">
                        <button type="submit" class="bouton-icone bouton-icone--petit bouton-icone--danger" title="Supprimer"><?= icone('poubelle') ?><span class="visuellement-cache">Supprimer « <?= e($nom) ?> »</span></button>
                    </form>
<?php else: ?>
                    <span class="bouton-icone bouton-icone--petit bouton-icone--inactif" title="Suppression impossible : ce lieu fait partie d’un parcours"><?= icone('cadenas') ?><span class="visuellement-cache">Suppression impossible : « <?= e($nom) ?> » fait partie d’un parcours</span></span>
<?php endif; ?>
                </td>
            </tr>
<?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php endif; ?>
