<?php

declare(strict_types=1);

namespace App\Controller\Page;

use App\Core\Config;
use App\Core\Flash;
use App\Core\Http;
use App\Core\HttpException;
use App\Core\Response;
use App\Model\Commentaire;
use App\Model\DemandeModification;
use App\Model\Enum\DureeVisite;
use App\Model\Salle;
use App\Repository\CommentaireRepository;
use App\Repository\FormationRepository;
use App\Repository\SalleRepository;
use App\Service\ContributionService;
use App\Service\LieuService;
use App\Service\ParcoursService;
use App\Service\VisiteService;


final class SitePageController extends PageController
{
    private const PAR_PAGE = 20;

    public function accueil(): Response
    {
        $catalogue = (new ParcoursService())->catalogue((new FormationRepository())->toutes());
        $formulaire = Flash::formulaire('commencer');
        $valeurs = $formulaire['valeurs'];
        $formation = $valeurs['formation'] ?? $this->requete->query('formation', '');

        return $this->rendre('pages/accueil', [
            'page'        => 'accueil',
            'titre'       => 'Visite virtuelle à 360° de l’IUT du Puy-en-Velay — Université Clermont Auvergne',
            'catalogue'   => $catalogue,
            'durees'      => DureeVisite::cases(),
            'visite'      => (new VisiteService())->courante(),
            'lieux'       => self::parNiveau((new SalleRepository())->tous()),
            'depart'      => (int) Config::get('depart_par_defaut', 1),
            'selection'   => [
                'formation' => is_scalar($formation) ? (string) $formation : '',
                'duree'     => (string) ($valeurs['duree'] ?? 'libre'),
                'pmr'       => !empty($valeurs['pmr']),
                'depart'    => (string) ($valeurs['depart'] ?? Config::get('depart_par_defaut', 1)),
            ],
            'erreurs'     => $formulaire['erreurs'],
            'scripts'     => ['accueil.js'],
            'styles'      => ['pages.css'],
        ]);
    }

    public function visite(): Response
    {
        if ($this->requete->estPost()) {
            $this->exigerCsrf();

            return match ($this->requete->texte('action')) {
                'commencer'   => $this->commencer(),
                'commentaire' => $this->contribuer('commentaire'),
                'demande'     => $this->contribuer('demande'),
                default       => throw new HttpException(400, 'Action inconnue.'),
            };
        }

        $visites = new VisiteService();
        $visite = $visites->courante();
        $salles = new SalleRepository();
        $formation = $visite?->getIdFormation() !== null ? (new FormationRepository())->trouver((int) $visite->getIdFormation()) : null;
        $pmr = $visite?->isPmr() ?? false;
        $duree = $visite?->getDuree() ?? DureeVisite::LIBRE;
        $parcours = $visite !== null ? (new ParcoursService($salles))->generer($formation, $duree, $pmr) : null;

        $idSalle = $this->requete->entier('salle')
            ?? ($parcours['etapes'][0]['id_salle'] ?? null)
            ?? $visite?->getIdDerniereSalle()
            ?? (int) Config::get('depart_par_defaut', 1);
        $salle = $salles->trouver((int) $idSalle);
        if ($salle === null) {
            throw HttpException::introuvable('Ce lieu n’existe pas ou a été retiré de la visite.');
        }
        if ($pmr && !$salle->isAccessiblePmr()) {
            throw new HttpException(403, sprintf('« %s » n’est pas accessible en fauteuil roulant : ce lieu est masqué dans ton parcours adapté.', $salle->getNom()));
        }

        $lieux = new LieuService($salles);
        $lieu = $lieux->detail($salle, $formation, $duree, $pmr, $parcours);
        if ($visite !== null) {
            $visites->enregistrerEtape((int) $salle->getId(), 0);
        }
        $vues = $visite !== null && $parcours !== null && $parcours['guidee'] ? $lieux->etapesVuesDuParcours($visite->getId(), $parcours) : [];
        $navigation = ParcoursService::navigation($parcours, (int) $salle->getId(), $vues);
        $contributions = new ContributionService();
        $lieuxPlan = $lieux->lieuxDuPlan($pmr);
        $niveaux = LieuService::niveaux();

        return $this->rendre('pages/visite', [
            'page'          => 'visite',
            'titre'         => $salle->getNom() . ' — Visite virtuelle de l’IUT du Puy-en-Velay',
            'description'   => mb_substr($salle->getDescription(), 0, 155),
            'salle'         => $salle,
            'lieu'          => $lieu,
            'visite'        => $visite,
            'parcours'      => $parcours,
            'navigation'    => $navigation,
            'niveaux'       => $niveaux,
            'lieux_plan'    => $lieuxPlan,
            'restantes'     => $contributions->restantes(),
            'statuts'       => Commentaire::STATUTS_AUTEUR,
            'champs'        => DemandeModification::CHAMPS,
            'form_commentaire' => Flash::formulaire('commentaire'),
            'form_demande'     => Flash::formulaire('demande'),
            'scripts'       => ['visite.js'],
            'styles'        => ['viewer.css', 'visite.css'],
            'donnees_js'    => [
                'lieu'       => $lieu,
                'visite'     => $visite?->toArray(),
                'parcours'   => $parcours,
                'vues'       => $vues,
                'niveaux'    => $niveaux,
                'lieux'      => $lieuxPlan,
                'restantes'  => $contributions->restantes(),
                'urls'       => [
                    'api'    => url('api/'),
                    'visite' => url('visite.php'),
                    'fin'    => url('fin.php'),
                    'accueil'=> url('index.php'),
                ],
            ],
        ]);
    }

    public function fin(): Response
    {
        $service = new VisiteService();
        if ($this->requete->estPost()) {
            $this->exigerCsrf();
            $aide = $this->requete->param('aide');
            if (!in_array($aide, ['0', '1'], true)) {
                Flash::ajouter('erreur', 'Choisis « Oui » ou « Non » pour donner ton avis.');

                return $this->rediriger('fin.php#avis');
            }
            try {
                $service->donnerAvis($aide === '1');
                Flash::ajouter('succes', 'Merci pour ton avis ! Il aide l’équipe à améliorer la visite.');
            } catch (HttpException $e) {
                Flash::ajouter('info', $e->getMessage());
            }

            return $this->rediriger('fin.php#avis');
        }

        $visite = $service->courante();
        if ($visite === null) {
            Flash::ajouter('info', 'Aucune visite en cours : choisis un parcours pour commencer.');

            return $this->rediriger('index.php#personnaliser');
        }
        $recapitulatif = $visite->estGuidee() && !$visite->estTerminee() ? $service->terminer() : $service->recapitulatif($visite);
        $visite = $service->courante() ?? $visite;

        return $this->rendre('pages/fin', [
            'page'          => 'fin',
            'titre'         => 'Fin de la visite — Visite virtuelle de l’IUT du Puy-en-Velay',
            'visite'        => $visite,
            'recap'         => $recapitulatif,
            'catalogue'     => (new ParcoursService())->catalogue((new FormationRepository())->toutes()),
            'liens'         => (array) Config::get('liens', []),
            'lien_partage'  => Http::urlAbsolue('index.php'),
            'scripts'       => ['fin.js'],
            'styles'        => ['pages.css'],
        ]);
    }

    public function contributions(): Response
    {
        $type = in_array($this->requete->texte('type'), ['commentaire', 'question'], true) ? $this->requete->texte('type') : null;
        $idSalle = $this->requete->entier('salle');
        $page = max(1, (int) $this->requete->entier('page', 1));
        $resultat = (new CommentaireRepository())->publies(['type' => $type, 'id_salle' => $idSalle], self::PAR_PAGE, ($page - 1) * self::PAR_PAGE);
        $pages = max(1, (int) ceil($resultat['total'] / self::PAR_PAGE));
        if ($page > $pages) {
            throw HttpException::introuvable('Cette page de contributions n’existe pas.');
        }

        return $this->rendre('pages/contributions', [
            'page'          => 'contributions',
            'titre'         => 'Questions et avis des visiteurs — Visite virtuelle de l’IUT du Puy-en-Velay',
            'description'   => 'Les questions, réponses et commentaires publiés par les visiteurs de la visite virtuelle de l’IUT du Puy-en-Velay.',
            'contributions' => array_map(static fn (Commentaire $c): array => $c->toArray(true), $resultat['elements']),
            'total'         => $resultat['total'],
            'numero'        => $page,
            'pages'         => $pages,
            'filtres'       => ['type' => $type, 'salle' => $idSalle],
            'lieux'         => self::parNiveau((new SalleRepository())->tous()),
            'miennes'       => (new ContributionService())->miennes(),
            'styles'        => ['pages.css'],
        ]);
    }

    public function mentionsLegales(): Response
    {
        return $this->pageTexte('pages/mentions-legales', 'mentions', 'Mentions légales');
    }

    public function confidentialite(): Response
    {
        return $this->pageTexte('pages/confidentialite', 'confidentialite', 'Données personnelles et cookies', [
            'conservation' => (int) Config::get('visite.conservation_mois', 13),
            'quota'        => (int) Config::get('visite.quota_contributions', 3),
        ]);
    }

    public function accessibilite(): Response
    {
        return $this->pageTexte('pages/accessibilite', 'accessibilite', 'Déclaration d’accessibilité');
    }

    public function charte(): Response
    {
        return $this->pageTexte('pages/charte', 'charte', 'Charte de modération des contributions', [
            'quota' => (int) Config::get('visite.quota_contributions', 3),
            'delai' => (int) Config::get('visite.delai_moderation_heures', 48),
        ]);
    }

    public function planDuSite(): Response
    {
        return $this->pageTexte('pages/plan-du-site', 'plan-du-site', 'Plan du site', [
            'lieux' => self::parNiveau((new SalleRepository())->tous()),
        ]);
    }

    public function introuvable(): Response
    {
        return $this->erreur(404, 'La page demandée n’existe pas ou a été déplacée.');
    }

    public function sitemap(): Response
    {
        $pages = ['index.php', 'contributions.php', 'plan-du-site.php', 'accessibilite.php', 'mentions-legales.php', 'confidentialite.php', 'charte.php'];
        foreach ((new SalleRepository())->tous() as $salle) {
            $pages[] = 'visite.php?salle=' . $salle->getId();
        }
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        foreach ($pages as $chemin) {
            $xml .= '  <url><loc>' . htmlspecialchars(Http::urlAbsolue($chemin), ENT_XML1) . '</loc></url>' . "\n";
        }
        $xml .= '</urlset>' . "\n";

        return new Response($xml, 200, ['Content-Type' => 'application/xml; charset=utf-8']);
    }

    /** @param array<string, mixed> $donnees */
    private function pageTexte(string $gabarit, string $page, string $titre, array $donnees = []): Response
    {
        return $this->rendre($gabarit, $donnees + [
            'page'   => $page,
            'titre'  => $titre . ' — Visite virtuelle de l’IUT du Puy-en-Velay',
            'legal'  => (array) Config::get('legal', []),
            'liens'  => (array) Config::get('liens', []),
            'styles' => ['pages.css'],
        ]);
    }

    private function commencer(): Response
    {
        $idFormation = $this->requete->entier('formation');
        $duree = DureeVisite::tryFrom($this->requete->texte('duree', 'libre')) ?? DureeVisite::LIBRE;
        $pmr = $this->requete->booleen('pmr');
        try {
            $visite = (new VisiteService())->creer($idFormation, $duree, $pmr);
        } catch (HttpException $e) {
            $valeurs = $this->requete->corps();
            unset($valeurs['_csrf']);
            Flash::memoriserFormulaire('commencer', $valeurs, $e->getErreurs());
            Flash::ajouter('erreur', 'Impossible de commencer la visite : ' . ($e->getErreurs() !== [] ? implode(' ', $e->getErreurs()) : $e->getMessage()));

            return $this->rediriger('index.php#personnaliser');
        }

        $salles = new SalleRepository();
        $formation = $visite->getIdFormation() !== null ? (new FormationRepository())->trouver((int) $visite->getIdFormation()) : null;
        $parcours = (new ParcoursService($salles))->generer($formation, $visite->getDuree(), $pmr);
        $premiere = $parcours['etapes'][0]['id_salle'] ?? null;
        if ($premiere === null) {
            $depart = $salles->trouver((int) $this->requete->entier('depart', (int) Config::get('depart_par_defaut', 1)));
            $premiere = $depart !== null && (!$pmr || $depart->isAccessiblePmr()) ? $depart->getId() : (int) Config::get('depart_par_defaut', 1);
        }

        return $this->rediriger('visite.php?salle=' . (int) $premiere);
    }

    private function contribuer(string $type): Response
    {
        $donnees = $this->requete->corps();
        unset($donnees['_csrf'], $donnees['action']);
        $idSalle = (int) ($donnees['id_salle'] ?? 0);
        $retour = 'visite.php?salle=' . $idSalle . '#' . ($type === 'commentaire' ? 'contribuer' : 'corriger');
        $service = new ContributionService();

        if ($service->estPiege($donnees)) {
            Flash::ajouter('succes', $type === 'commentaire' ? $service->messagePiege($donnees) : ContributionService::messageMerci('demande'));

            return $this->rediriger($retour);
        }
        try {
            if ($type === 'commentaire') {
                $commentaire = $service->creerCommentaire($donnees);
                Flash::ajouter('succes', ContributionService::messageMerci($commentaire->getType()->value, $commentaire->estPublic()));
            } else {
                $service->creerDemande($donnees);
                Flash::ajouter('succes', ContributionService::messageMerci('demande'));
            }
        } catch (HttpException $e) {
            Flash::memoriserFormulaire($type, $donnees, $e->getErreurs());
            Flash::ajouter('erreur', $e->getStatut() === 422 ? 'Le formulaire contient des erreurs : corrige les champs signalés.' : $e->getMessage());
        }

        return $this->rediriger($retour);
    }

    /**
     * @param Salle[] $salles
     * @return array<int, list<Salle>>
     */
    private static function parNiveau(array $salles): array
    {
        $groupes = [];
        foreach ($salles as $salle) {
            $groupes[$salle->getEtage()][] = $salle;
        }
        ksort($groupes);
        foreach ($groupes as &$groupe) {
            usort($groupe, static fn (Salle $a, Salle $b): int => [$a->getType()->value === 'salle', $a->getNom()] <=> [$b->getType()->value === 'salle', $b->getNom()]);
        }

        return $groupes;
    }
}
