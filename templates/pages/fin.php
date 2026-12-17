<?php
/**
 * D08 : fin de visite — récapitulatif, avis (RG10), appels à l'action et lien vers les journées portes ouvertes.
 *
 * @var \App\Model\Visite          $visite
 * @var array<string, mixed>       $recap
 * @var list<array<string, mixed>> $catalogue
 * @var array<string, string>      $liens
 * @var string                     $lien_partage adresse complète de l'accueil de la visite
 */
$departements = array_values(array_unique(array_filter(
    array_map(static fn (array $l): string => (string) $l['departement'], $recap['lieux']),
    static fn (string $d): bool => $d !== 'commun',
)));
?>
<section class="section fin" aria-labelledby="titre-fin">
    <div class="conteneur conteneur--etroit">
        <p class="surtitre"><?= icone('arrivee') ?> Fin de la visite</p>
        <h1 id="titre-fin" class="titre-page">Merci pour ta visite&nbsp;!</h1>
        <p class="chapo">
<?php if ($visite->estGuidee() && $recap['formation'] !== null): ?>
            Tu as terminé le parcours <strong><?= e((string) $recap['formation']) ?></strong>.
<?php else: ?>
            Tu as exploré l’IUT en navigation libre.
<?php endif; ?>
            Voici ce que tu as découvert.
        </p>

        <ul class="chiffres-cles">
            <li class="chiffres-cles__item"><strong class="chiffres-cles__valeur"><?= (int) $recap['nb_lieux'] ?></strong> lieu<?= $recap['nb_lieux'] > 1 ? 'x' : '' ?> visité<?= $recap['nb_lieux'] > 1 ? 's' : '' ?></li>
            <li class="chiffres-cles__item"><strong class="chiffres-cles__valeur"><?= e(format_duree((int) $recap['temps_total'])) ?></strong> de visite</li>
            <li class="chiffres-cles__item"><strong class="chiffres-cles__valeur"><?= count($departements) ?></strong> département<?= count($departements) > 1 ? 's' : '' ?> découvert<?= count($departements) > 1 ? 's' : '' ?></li>
        </ul>

        <section class="bloc" aria-labelledby="titre-recap">
            <h2 id="titre-recap" class="titre-section">Récapitulatif</h2>
<?php if ($recap['lieux'] === []): ?>
            <p>Aucun lieu n’a encore été enregistré pour cette visite.</p>
<?php else: ?>
            <ol class="recap-lieux">
<?php foreach ($recap['lieux'] as $l): ?>
                <li class="recap-lieux__item dep-<?= e((string) $l['departement']) ?>">
                    <span class="pastille" aria-hidden="true"></span>
                    <a href="<?= e(url('visite.php?salle=' . (int) $l['id'])) ?>"><?= e((string) $l['nom']) ?></a>
                    <span class="recap-lieux__meta"><?= e(nom_niveau((int) $l['etage'])) ?><?= $l['duree'] > 0 ? ' · ' . e(format_duree((int) $l['duree'])) : '' ?></span>
                </li>
<?php endforeach; ?>
            </ol>
<?php endif; ?>
        </section>

        <section class="bloc avis" id="avis" aria-labelledby="titre-avis">
            <h2 id="titre-avis" class="titre-section">Cette visite t’a-t-elle aidé·e&nbsp;?</h2>
<?php if ($visite->getAide() !== null): ?>
            <p class="alerte alerte--succes"><?= icone('succes', 'icone alerte__icone') ?><span class="alerte__texte">Merci, ton avis a bien été enregistré.</span></p>
<?php else: ?>
            <form class="avis__formulaire" method="post" action="<?= e(url('fin.php')) ?>" data-formulaire-avis>
                <?= csrf_field() ?>
                <button type="submit" class="bouton bouton--secondaire bouton--grand" name="aide" value="1"><?= icone('pouce-haut') ?><span>Oui</span></button>
                <button type="submit" class="bouton bouton--secondaire bouton--grand" name="aide" value="0"><?= icone('pouce-bas') ?><span>Non</span></button>
            </form>
            <p class="aide">Une seule réponse par visite, totalement anonyme.</p>
            <div role="status" aria-live="polite" data-retour-avis></div>
<?php endif; ?>
        </section>

        <section class="bloc" aria-labelledby="titre-suite">
            <h2 id="titre-suite" class="titre-section">Et maintenant&nbsp;?</h2>
            <ul class="cartes-cta">
                <li>
                    <a class="carte-cta carte-cta--principale" href="<?= e((string) ($liens['jpo'] ?? '#')) ?>" rel="noopener">
                        <?= icone('calendrier', 'icone icone--grande') ?>
                        <span class="carte-cta__titre">Viens aux journées portes ouvertes</span>
                        <span class="carte-cta__texte">Rencontre les enseignants et les étudiants sur place.<span class="visuellement-cache"> (site de l’IUT)</span></span>
                    </a>
                </li>
                <li>
                    <a class="carte-cta" href="<?= e((string) ($liens['iut'] ?? '#')) ?>" rel="noopener">
                        <?= icone('formation', 'icone icone--grande') ?>
                        <span class="carte-cta__titre">Découvre les formations</span>
                        <span class="carte-cta__texte">Programmes, débouchés et modalités d’admission.<span class="visuellement-cache"> (site de l’IUT)</span></span>
                    </a>
                </li>
                <li>
                    <a class="carte-cta" href="<?= e((string) ($liens['parcoursup'] ?? '#')) ?>" rel="noopener">
                        <?= icone('envoyer', 'icone icone--grande') ?>
                        <span class="carte-cta__titre">Candidate sur Parcoursup</span>
                        <span class="carte-cta__texte">Les BUT de l’IUT recrutent via la plateforme nationale.<span class="visuellement-cache"> (site externe)</span></span>
                    </a>
                </li>
                <li>
                    <a class="carte-cta" href="<?= e(url('contributions.php')) ?>">
                        <?= icone('message', 'icone icone--grande') ?>
                        <span class="carte-cta__titre">Lis les questions des visiteurs</span>
                        <span class="carte-cta__texte">Et les réponses de l’équipe de l’IUT.</span>
                    </a>
                </li>
<?php /* RGPD : la visite ne collecte aucune coordonnée ; la demande de contact passe par le site officiel de l'IUT. */ ?>
                <li>
                    <a class="carte-cta" href="<?= e((string) ($liens['contact'] ?? $liens['iut'] ?? '#')) ?>" rel="noopener">
                        <?= icone('utilisateur', 'icone icone--grande') ?>
                        <span class="carte-cta__titre">Demande à être recontacté·e</span>
                        <span class="carte-cta__texte">Par le contact officiel de l’IUT : la visite ne te demande aucune coordonnée.<span class="visuellement-cache"> (site de l’IUT)</span></span>
                    </a>
                </li>
            </ul>
        </section>

        <section class="bloc partage" aria-labelledby="titre-partage">
            <h2 id="titre-partage" class="titre-section">Partager la visite</h2>
            <p id="aide-partage">Envoie ce lien à tes proches pour qu’ils découvrent l’IUT à leur tour.</p>
            <div class="partage__ligne">
                <label class="visuellement-cache" for="lien-partage">Adresse de la visite virtuelle</label>
                <input class="champ__entree partage__lien" id="lien-partage" type="url" value="<?= e($lien_partage) ?>" readonly aria-describedby="aide-partage" data-lien-partage>
                <button type="button" class="bouton bouton--secondaire" data-bouton-partage hidden><?= icone('partager') ?><span data-libelle-partage>Partager</span></button>
            </div>
            <div role="status" aria-live="polite" data-retour-partage></div>
        </section>

        <section class="bloc" aria-labelledby="titre-autrement">
            <h2 id="titre-autrement" class="titre-section">Visiter autrement</h2>
            <form class="formulaire formulaire--ligne" method="post" action="<?= e(url('visite.php')) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="commencer">
                <input type="hidden" name="duree" value="libre">
                <div class="champ">
                    <label class="champ__label" for="autre-formation">Choisis un autre parcours</label>
                    <select class="champ__entree" id="autre-formation" name="formation">
<?php foreach ($catalogue as $f): ?>
                        <option value="<?= (int) $f['id'] ?>"<?= selected($visite->getIdFormation() !== (int) $f['id'] && $f['code'] === 'DECOUVERTE') ?>><?= e((string) $f['nom']) ?></option>
<?php endforeach; ?>
                        <option value="">Navigation libre</option>
                    </select>
                </div>
<?php if ($visite->isPmr()): ?>
                <input type="hidden" name="pmr" value="1">
<?php endif; ?>
                <button type="submit" class="bouton bouton--principal"><?= icone('recommencer') ?><span>Recommencer une visite</span></button>
            </form>
        </section>
    </div>
</section>
