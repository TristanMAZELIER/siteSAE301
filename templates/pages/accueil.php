<?php
/**
 * D01 Accueil, D02 choix du lieu de départ, D03 personnalisation du parcours.
 *
 * @var list<array<string, mixed>>       $catalogue
 * @var list<\App\Model\Enum\DureeVisite> $durees
 * @var \App\Model\Visite|null           $visite
 * @var array<int, list<\App\Model\Salle>> $lieux
 * @var array<string, mixed>             $selection
 * @var array<string, string>            $erreurs
 */

use App\Core\Config;

$formationChoisie = (string) $selection['formation'];
if ($formationChoisie === '' && $erreurs === []) {
    foreach ($catalogue as $f) {
        if ($f['code'] === 'DECOUVERTE') {
            $formationChoisie = (string) $f['id'];
        }
    }
}
$libellesDuree = [
    'libre' => ['À ton rythme', 'Toutes les étapes du parcours, sans limite de temps.'],
    'express_10' => ['Express 10 minutes', 'Les étapes essentielles qui tiennent en 10 minutes environ.'],
    'express_5' => ['Express 5 minutes', 'L’essentiel en 5 minutes environ.'],
];
?>
<section class="hero" aria-labelledby="titre-accueil">
    <div class="conteneur hero__interieur">
        <div class="hero__texte">
            <p class="surtitre">IUT Clermont Auvergne · site du Puy-en-Velay</p>
            <h1 id="titre-accueil">Visite l’IUT à 360°, <span class="hero__accent">comme si tu y étais</span></h1>
            <p class="hero__chapo">Salles de TP, laboratoires, amphithéâtres et espaces de vie : explore les quatre
                niveaux du bâtiment et découvre les formations Chimie, MMI, Informatique et INSPÉ.</p>
            <div class="hero__actions">
                <a class="bouton bouton--principal bouton--grand"
                    href="#personnaliser"><?= icone('parcours') ?><span>Personnaliser ma visite</span></a>
                <form method="post" action="<?= e(url('visite.php')) ?>" class="formulaire-en-ligne">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="commencer">
                    <input type="hidden" name="formation" value="">
                    <input type="hidden" name="duree" value="libre">
                    <button type="submit"
                        class="bouton bouton--secondaire bouton--grand"><?= icone('vue-360') ?><span>Explorer
                            librement</span></button>
                </form>
            </div>
            <?php if ($visite !== null): ?>
                <p class="hero__reprendre">
                    <?= icone('info') ?>
                    <span>Tu as déjà commencé une visite<?= $visite->estTerminee() ? ' (terminée)' : '' ?>.
                        <a
                            href="<?= e(url('visite.php' . ($visite->getIdDerniereSalle() !== null ? '?salle=' . $visite->getIdDerniereSalle() : ''))) ?>">Reprendre
                            là où tu t’étais arrêté·e</a></span>
                </p>
            <?php endif; ?>
        </div>
        <div class="hero__visuel">
            <img class="hero__logo" src="<?= e(asset('assets/img/logo-uca.png')) ?>" width="185" height="55"
                alt="Université ClermonT Auvergne">
        </div>
    </div>
</section>

<section class="section etapes-accueil" aria-labelledby="titre-comment">
    <div class="conteneur">
        <h2 id="titre-comment" class="titre-section">Comment ça marche&nbsp;?</h2>
        <ol class="etapes-accueil__liste">
            <li class="etapes-accueil__item">
                <?= icone('formation', 'icone icone--grande') ?>
                <h3>Choisis ta formation</h3>
                <p>Ton parcours est généré selon tes centres d’intérêt, le temps dont tu disposes et tes besoins
                    d’accessibilité.</p>
            </li>
            <li class="etapes-accueil__item">
                <?= icone('vue-360', 'icone icone--grande') ?>
                <h3>Explore à 360°</h3>
                <p>Fais glisser la vue, zoome, clique sur les flèches pour te déplacer et sur les points <abbr
                        title="information">i</abbr> pour en savoir plus. Tout est aussi utilisable au clavier.</p>
            </li>
            <li class="etapes-accueil__item">
                <?= icone('message', 'icone icone--grande') ?>
                <h3>Pose tes questions</h3>
                <p>Laisse un commentaire ou une question sur chaque lieu : l’équipe de l’IUT y répond publiquement.</p>
            </li>
        </ol>
    </div>
</section>

<section class="section personnaliser" id="personnaliser" aria-labelledby="titre-personnaliser">
    <div class="conteneur">
        <h2 id="titre-personnaliser" class="titre-section">Personnalise ta visite</h2>
        <p class="chapo">Trois questions et c’est parti. Aucune donnée personnelle n’est demandée : ta visite reste
            anonyme.</p>

        <?php if ($erreurs !== []): ?>
            <div class="alerte alerte--erreur" role="alert">
                <?= icone('alerte', 'icone alerte__icone') ?>
                <p class="alerte__texte">Vérifie tes choix : <?= e(implode(' ', $erreurs)) ?></p>
            </div>
        <?php endif; ?>

        <form class="formulaire-visite" method="post" action="<?= e(url('visite.php')) ?>" data-assistant novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="commencer">

            <div class="assistant__progression" data-assistant-progression hidden>
                <p class="assistant__compteur" aria-live="polite">Étape <span data-assistant-numero>1</span> sur <span
                        data-assistant-total>4</span></p>
                <div class="assistant__barre" aria-hidden="true"><span data-assistant-barre></span></div>
            </div>

            <fieldset class="assistant__etape groupe-choix" data-etape>
                <legend class="groupe-choix__titre"><span class="numero-etape" aria-hidden="true">1</span> Quelle
                    formation t’intéresse&nbsp;?</legend>
                <div class="choix-cartes">
                    <?php foreach ($catalogue as $formation): ?>
                        <label class="carte-choix dep-<?= e((string) $formation['departement']) ?>">
                            <input class="carte-choix__entree" type="radio" name="formation"
                                value="<?= (int) $formation['id'] ?>" <?= checked($formationChoisie === (string) $formation['id']) ?> data-nb-etapes="<?= (int) $formation['nb_etapes'] ?>"
                                data-duree="<?= (int) $formation['duree_totale'] ?>">
                            <span class="carte-choix__corps">
                                <span class="carte-choix__titre"><?= e((string) $formation['nom']) ?></span>
                                <span class="carte-choix__meta"><?= (int) $formation['nb_etapes'] ?> étapes · environ
                                    <?= e(format_duree((int) $formation['duree_totale'])) ?></span>
                            </span>
                        </label>
                    <?php endforeach; ?>
                    <label class="carte-choix dep-commun carte-choix--libre">
                        <input class="carte-choix__entree" type="radio" name="formation" value=""
                            <?= checked($formationChoisie === '') ?>>
                        <span class="carte-choix__corps">
                            <span class="carte-choix__titre">Navigation libre</span>
                            <span class="carte-choix__meta">Je me promène où je veux, sans parcours guidé.</span>
                        </span>
                    </label>
                </div>
            </fieldset>

            <fieldset class="assistant__etape groupe-choix" data-etape data-etape-duree>
                <legend class="groupe-choix__titre"><span class="numero-etape" aria-hidden="true">2</span> De combien de
                    temps disposes-tu&nbsp;?</legend>
                <p class="aide" id="aide-duree">En version express, les étapes essentielles sont gardées en priorité. En
                    navigation libre, la durée n’est pas utilisée.</p>
                <div class="choix-pilules">
                    <?php foreach ($durees as $duree): ?>
                        <label class="pilule">
                            <input type="radio" name="duree" value="<?= e($duree->value) ?>"
                                <?= checked($selection['duree'] === $duree->value) ?> aria-describedby="aide-duree">
                            <span class="pilule__corps">
                                <?= icone('horloge') ?>
                                <span class="pilule__titre"><?= e($libellesDuree[$duree->value][0]) ?></span>
                                <span class="pilule__aide"><?= e($libellesDuree[$duree->value][1]) ?></span>
                            </span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </fieldset>

            <fieldset class="assistant__etape groupe-choix groupe-choix--demi" data-etape>
                <legend class="groupe-choix__titre"><span class="numero-etape" aria-hidden="true">3</span> Accessibilité
                </legend>
                <div class="case-a-cocher case-a-cocher--carte">
                    <input type="checkbox" id="pmr" name="pmr" value="1" <?= checked((bool) $selection['pmr']) ?>
                        aria-describedby="aide-pmr">
                    <label for="pmr"><?= icone('fauteuil') ?> Je me déplace en fauteuil roulant</label>
                    <p class="aide" id="aide-pmr">Le parcours évite les lieux non accessibles et les escaliers. Pour
                        changer d’étage, utilise le bouton «&nbsp;Étape suivante&nbsp;» ou le plan interactif.</p>
                </div>
            </fieldset>

            <fieldset class="assistant__etape groupe-choix groupe-choix--demi" data-etape data-etape-depart>
                <legend class="groupe-choix__titre"><span class="numero-etape" aria-hidden="true">4</span> Point de
                    départ</legend>
                <p class="aide" id="aide-depart">Une visite guidée commence toujours à la première étape de son
                    parcours. En navigation libre, choisis où commencer.</p>
                <div class="champ">
                    <label class="champ__label" for="depart">Lieu de départ</label>
                    <select class="champ__entree" id="depart" name="depart" aria-describedby="aide-depart">
                        <?php foreach ($lieux as $etage => $salles): ?>
                            <optgroup label="<?= e(nom_niveau((int) $etage)) ?>">
                                <?php foreach ($salles as $salle): ?>
                                    <option value="<?= (int) $salle->getId() ?>" <?= selected((string) $selection['depart'] === (string) $salle->getId()) ?>
                                        data-pmr="<?= $salle->isAccessiblePmr() ? '1' : '0' ?>">
                                        <?= e($salle->getNom()) ?>
                                        <?= $salle->isAccessiblePmr() ? '' : ' (non accessible en fauteuil)' ?>
                                    </option>
                                <?php endforeach; ?>
                            </optgroup>
                        <?php endforeach; ?>
                    </select>
                </div>
            </fieldset>

            <section class="apercu-parcours" data-apercu aria-labelledby="titre-apercu" hidden>
                <h3 id="titre-apercu" class="apercu-parcours__titre"><?= icone('parcours') ?> Ton parcours</h3>
                <p class="apercu-parcours__resume" data-apercu-resume aria-live="polite"></p>
                <ol class="apercu-parcours__liste" data-apercu-liste></ol>
                <p class="apercu-parcours__ignorees" data-apercu-ignorees hidden></p>
            </section>

            <div class="formulaire-visite__actions">
                <button type="button" class="bouton bouton--discret" data-assistant-precedent
                    hidden><?= icone('fleche-gauche') ?><span>Précédent</span></button>
                <button type="button" class="bouton bouton--secondaire" data-assistant-suivant
                    hidden><span>Suivant</span><?= icone('fleche-droite') ?></button>
                <button type="submit" class="bouton bouton--principal bouton--grand"
                    data-assistant-valider><span>Commencer la visite</span><?= icone('fleche-droite') ?></button>
            </div>
            <p class="mention-rgpd"><?= icone('cadenas') ?><span>Ni compte, ni adresse e-mail : seules ta formation, la
                    durée et l’option d’accessibilité choisies sont enregistrées, de façon anonyme, pour les
                    statistiques. <a href="<?= e(url('confidentialite.php')) ?>">En savoir plus sur tes
                        données</a></span></p>
        </form>

        <template id="tpl-apercu-etape">
            <li class="apercu-etape">
                <span class="apercu-etape__numero" data-champ="numero"></span>
                <span class="apercu-etape__nom" data-champ="nom"></span>
                <span class="apercu-etape__meta" data-champ="meta"></span>
            </li>
        </template>
    </div>
</section>

<section class="section departements" aria-labelledby="titre-departements">
    <div class="conteneur">
        <h2 id="titre-departements" class="titre-section">Les formations du site</h2>
        <ul class="departements__liste">
            <li class="carte-departement dep-chimie">
                <h3 class="carte-departement__titre">Chimie</h3>
                <p>BUT Chimie : laboratoires et salles de travaux pratiques aux 2<sup>e</sup> et 3<sup>e</sup> étages.
                </p>
            </li>
            <li class="carte-departement dep-mmi">
                <h3 class="carte-departement__titre">MMI</h3>
                <p>BUT Métiers du multimédia et de l’internet : création numérique, web et audiovisuel, surtout au
                    1<sup>er</sup> étage.</p>
            </li>
            <li class="carte-departement dep-info">
                <h3 class="carte-departement__titre">Informatique</h3>
                <p>BUT Informatique : salles de développement au 1<sup>er</sup> étage et salles multimédia au
                    3<sup>e</sup>.</p>
            </li>
            <li class="carte-departement dep-inspe">
                <h3 class="carte-departement__titre">INSPÉ</h3>
                <p>Master MEEF : les métiers de l’enseignement, de l’éducation et de la formation, au 2<sup>e</sup>
                    étage.</p>
            </li>
        </ul>
        <p class="departements__legende">Sur le plan interactif, chaque lieu porte la couleur de son département ; les
            espaces communs (halls, couloirs, cafétéria) sont en gris.</p>
    </div>
</section>

<section class="section jpo" aria-labelledby="titre-jpo">
    <div class="conteneur jpo__interieur">
        <div>
            <h2 id="titre-jpo" class="titre-section titre-section--clair">Envie de venir en vrai&nbsp;?</h2>
            <p>Rencontre les équipes pédagogiques et les étudiants lors des journées portes ouvertes de l’IUT.</p>
        </div>
        <a class="bouton bouton--inverse bouton--grand" href="<?= e((string) Config::get('liens.jpo')) ?>"
            rel="noopener"><?= icone('calendrier') ?><span>Journées portes ouvertes</span><span
                class="visuellement-cache"> (site de l’IUT)</span></a>
    </div>
</section>