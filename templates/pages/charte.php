<?php
/**
 * Charte de modération des contributions (consentement demandé dans chaque formulaire).
 *
 * @var int $quota
 * @var int $delai délai de modération annoncé, en heures
 */
?>
<article class="section texte-long" aria-labelledby="titre-charte">
    <div class="conteneur conteneur--etroit">
        <h1 id="titre-charte" class="titre-page">Charte de modération des contributions</h1>
        <p class="chapo">Les questions et avis des visiteurs aident les futurs étudiants à se projeter. Pour que cet espace reste utile et bienveillant, chaque contribution est relue par l’équipe de l’IUT avant publication.</p>

        <h2>Ce que tu peux publier</h2>
        <ul>
            <li><strong>Une question</strong> sur un lieu, une formation ou la vie à l’IUT : elle est publiée avec la réponse de l’équipe.</li>
            <li><strong>Un avis ou un témoignage</strong> sur un lieu que tu connais ou que tu découvres.</li>
            <li><strong>Un signalement</strong> (flèche qui mène au mauvais endroit, texte inexact, vidéo qui ne fonctionne pas) : il n’est jamais publié, il est transmis à l’équipe qui le traite.</li>
            <li><strong>Une proposition de correction</strong> ou un nouveau point d’intérêt : l’équipe la vérifie avant de mettre à jour la visite.</li>
        </ul>

        <h2>Les règles</h2>
        <ul>
            <li>Rester courtois et respectueux : pas de propos injurieux, discriminatoires ou diffamatoires.</li>
            <li>Rester en lien avec la visite, les lieux et les formations.</li>
            <li>Ne publier aucune donnée personnelle : ni la tienne (téléphone, adresse, e-mail), ni celle d’une autre personne.</li>
            <li>Pas de publicité ni de lien vers d’autres sites.</li>
            <li>Un message fait entre 5 et 500 caractères ; un pseudo, 30 caractères au plus (facultatif).</li>
            <li><?= (int) $quota ?> contributions au plus par visite.</li>
        </ul>

        <h2>Comment se passe la modération&nbsp;?</h2>
        <ol>
            <li>Un commentaire ou une question est publié dès l’envoi, sauf s’il contient un terme inapproprié : il est alors mis « en attente » et n’est visible que par l’équipe.</li>
            <li>Un modérateur valide ou refuse les messages en attente, en indiquant un motif, en moins de <?= (int) $delai ?>&nbsp;heures. Les signalements ne sont jamais publiés : ils sont transmis à l’équipe.</li>
            <li>L’équipe relit aussi les messages publiés et supprime ceux qui ne respectent pas la charte.</li>
            <li>Tu peux suivre son état dans <a href="<?= e(url('contributions.php#mes-contributions')) ?>">Mes contributions</a> pendant ta visite, y compris le motif d’un refus.</li>
        </ol>
        <p>Motifs de refus possibles : hors sujet, propos inappropriés, information inexacte, doublon d’une contribution existante, présence de données personnelles, autre motif précisé par le modérateur.</p>

        <h2>Supprimer une contribution</h2>
        <p>Tu peux demander la suppression d’une contribution publiée : voir la page <a href="<?= e(url('confidentialite.php')) ?>">Données personnelles</a>.</p>
    </div>
</article>
