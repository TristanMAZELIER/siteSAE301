<?php
/**
 * Contribution publiée (commentaire ou question, avec la réponse éventuelle de l'équipe).
 *
 * @var array<string, mixed> $c        contribution (Commentaire::toArray(true))
 * @var bool                 $avecLieu afficher le lieu concerné (espace public des contributions)
 */
$avecLieu ??= false;
$estQuestion = $c['type'] === 'question';
?>
<li class="contribution contribution--<?= e((string) $c['type']) ?>">
    <article class="contribution__article" aria-labelledby="contribution-<?= (int) $c['id'] ?>">
        <header class="contribution__entete">
            <span class="badge badge--<?= $estQuestion ? 'question' : 'commentaire' ?>"><?= icone($estQuestion ? 'question' : 'message') ?><?= e((string) $c['type_libelle']) ?></span>
            <h3 class="contribution__auteur" id="contribution-<?= (int) $c['id'] ?>"><?= e((string) $c['nom_auteur']) ?> <span class="contribution__statut">· <?= e((string) $c['statut_auteur']) ?></span></h3>
            <p class="contribution__date"><?= balise_date((string) $c['cree_le']) ?><?php if ($avecLieu): ?> · <a href="<?= e(url('visite.php?salle=' . (int) $c['id_salle'])) ?>"><?= icone('lieu') ?><?= e((string) $c['nom_salle']) ?></a><?php endif; ?></p>
        </header>
        <p class="contribution__texte"><?= nl2br(e((string) $c['contenu'])) ?></p>
<?php if (!empty($c['reponse'])): ?>
        <div class="contribution__reponse">
            <p class="contribution__reponse-titre"><?= icone('succes') ?> Réponse de l’équipe de l’IUT <?= balise_date((string) $c['repondu_le']) ?></p>
            <p><?= nl2br(e((string) $c['reponse'])) ?></p>
        </div>
<?php elseif ($estQuestion): ?>
        <p class="contribution__attente">L’équipe n’a pas encore répondu à cette question.</p>
<?php endif; ?>
    </article>
</li>
