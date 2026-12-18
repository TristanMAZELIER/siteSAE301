<?php
/**
 * Politique de confidentialité : visite anonyme, cookie de session, contributions, droits (RGPD).
 *
 * @var array<string, string> $legal
 * @var int                   $conservation durée de conservation des statistiques (mois)
 * @var int                   $quota
 */
?>
<article class="section texte-long" aria-labelledby="titre-confidentialite">
    <div class="conteneur conteneur--etroit">
        <h1 id="titre-confidentialite" class="titre-page">Données personnelles et cookies</h1>
        <p class="chapo">En bref : tu peux visiter l’IUT sans compte, sans adresse e-mail et sans être suivi·e. Aucune publicité, aucun traceur, aucun service externe : même les polices sont hébergées sur le serveur du site.</p>

        <h2>Responsable du traitement</h2>
        <p><?= e($legal['editeur'] ?? '') ?>. Contact : <?= e($legal['contact'] ?? '') ?>.</p>
        <p>Délégué·e à la protection des données de l’université : [à compléter : adresse de contact du DPO de l’UCA].</p>

        <h2>Ta visite : des statistiques anonymes</h2>
        <p>Quand tu cliques sur « Commencer la visite », le site crée une visite identifiée par un code aléatoire de 32 caractères, sans lien avec ton identité. Sont enregistrés :</p>
        <ul>
            <li>la formation choisie (ou la navigation libre), la durée choisie et l’option « parcours adapté fauteuil » si tu l’as cochée ;</li>
            <li>les lieux affichés et le temps passé sur chacun ;</li>
            <li>la date de la visite, la fin du parcours et ta réponse éventuelle à la question « Cette visite t’a-t-elle aidé·e ? ».</li>
        </ul>
        <p>L’application n’enregistre <strong>ni adresse IP, ni adresse e-mail, ni nom</strong>. Ces données servent uniquement à améliorer la visite (étapes les plus vues, abandons, durée moyenne) et sont calculées sur notre serveur. Elles sont supprimées automatiquement au bout de <?= (int) $conservation ?> mois.</p>
        <p>Les journaux techniques du serveur web (nécessaires à sa sécurité) relèvent de l’hébergeur : [à compléter : durée de conservation indiquée par l’hébergeur].</p>

        <h2>Cookie</h2>
        <p>Le site dépose un seul cookie, <code>visite_iut</code>, strictement nécessaire à son fonctionnement : il relie les pages de ta visite entre elles, protège les formulaires et mémorise tes contributions pour que tu puisses suivre leur état. Il est supprimé à la fermeture du navigateur. Conformément aux recommandations de la CNIL, ce cookie technique ne nécessite pas de consentement. Aucun cookie de mesure d’audience ou de publicité n’est utilisé.</p>
        <p>Si la connexion est coupée au moment où tu envoies une contribution, son texte est gardé dans le stockage local de ton navigateur, <strong>sur ton appareil uniquement</strong>, puis effacé dès qu’il est envoyé (ou au bout de 7 jours s’il n’a jamais pu partir). Tu peux l’effacer à tout moment en supprimant les données du site dans les réglages de ton navigateur.</p>

        <h2>Tes contributions</h2>
        <p>Si tu poses une question, laisses un avis, signales un problème ou proposes une correction, nous enregistrons : ton pseudo (facultatif, « Anonyme » par défaut), ton profil (futur·e étudiant·e, parent…), ton message et le lieu concerné. Aucune adresse e-mail n’est demandée.</p>
        <ul>
            <li>Chaque contribution est relue avant publication ; seules les questions et les avis validés sont publiés. Les signalements ne sont jamais publiés.</li>
            <li>N’écris aucune donnée personnelle dans ton message (numéro de téléphone, adresse, nom d’une autre personne) : un message qui en contient est refusé.</li>
            <li>Pour limiter les abus, <?= (int) $quota ?> contributions au plus sont acceptées par visite.</li>
            <li>Les contributions publiées sont conservées tant que la visite virtuelle est en ligne ; les contributions refusées sont conservées 6 mois pour le suivi de la modération, puis supprimées [durée à valider par le responsable du traitement].</li>
        </ul>

        <h2>Tes droits</h2>
        <p>Conformément au règlement général sur la protection des données et à la loi « Informatique et libertés », tu peux demander l’accès, la rectification ou la suppression d’une contribution en écrivant à : <?= e($legal['contact'] ?? '') ?>, en indiquant le lieu, la date et le contenu du message. Les statistiques de visite étant anonymes, elles ne peuvent pas être rattachées à une personne.</p>
        <p>Tu peux aussi adresser une réclamation à la CNIL (<a href="https://www.cnil.fr/" rel="noopener">cnil.fr</a>).</p>

        <h2>Comptes du back-office</h2>
        <p>Les membres de l’équipe chargés de la modération disposent d’un identifiant et d’un mot de passe stocké sous forme chiffrée (hachage). Les tentatives de connexion échouées sont comptées pour bloquer temporairement le compte en cas d’abus.</p>
    </div>
</article>
