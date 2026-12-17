<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Controller\Api\Admin\CommentaireAdminApiController;
use App\Core\Config;
use App\Core\Flash;
use App\Core\HttpException;
use App\Core\Response;
use App\Model\Commentaire;
use App\Model\Enum\Role;
use App\Model\Enum\TypeContribution;
use App\Repository\AdministrateurRepository;
use App\Repository\CommentaireRepository;
use App\Service\ModerationService;


final class ContributionController extends AdminController
{
    public const ETATS = [
        'en_attente' => 'En attente',
        'validee'    => 'Publiées',
        'refusee'    => 'Refusées',
        'traitee'    => 'Signalements traités',
    ];
    public const TYPES = [
        'commentaire' => 'Commentaires',
        'question'    => 'Questions',
        'signalement' => 'Signalements',
    ];
    public const DELAI_AFFICHE = 10;
    private const CLE_ANNULATION = '_annulation_contribution';

    protected function roles(string $action): array
    {
        return [Role::ADMIN, Role::MODERATEUR];
    }

    public function index(): Response
    {
        $etat = array_key_exists($this->requete->texte('etat'), self::ETATS) ? $this->requete->texte('etat') : 'en_attente';
        $type = array_key_exists($this->requete->texte('type'), self::TYPES) ? $this->requete->texte('type') : null;
        $requeteListe = array_filter(['etat' => $etat !== 'en_attente' ? $etat : null, 'type' => $type]);
        $chemin = 'admin/contributions.php' . ($requeteListe !== [] ? '?' . http_build_query($requeteListe) : '');

        if ($this->requete->estPost()) {
            $this->exigerCsrf();

            return $this->traiterDecision($chemin);
        }

        $repository = new CommentaireRepository();
        $service = new ModerationService();
        $elements = array_map(
            static fn (Commentaire $c): array => ['contribution' => $c, 'controles' => $service->controles($c)],
            $repository->file(['etat' => $etat, 'type' => $type]),
        );
        $logins = [];
        foreach ((new AdministrateurRepository())->tous() as $compte) {
            $logins[(int) $compte->getId()] = $compte->getLogin();
        }

        return $this->rendre('admin/contributions', [
            'page'          => 'contributions',
            'titre'         => self::titre('Contributions — ' . self::ETATS[$etat]),
            'fil'           => [['libelle' => 'Contributions', 'url' => 'admin/contributions.php'], ['libelle' => self::ETATS[$etat]]],
            'etat'          => $etat,
            'type'          => $type,
            'etats'         => self::ETATS,
            'types'         => self::TYPES,
            'elements'      => $elements,
            'par_etat'      => $repository->compterParEtat(),
            'signalements'  => $repository->compterSignalementsEnAttente(),
            'motifs'        => ModerationService::MOTIFS,
            'logins'        => $logins,
            'annulation'    => $this->annulationEnCours(),
            'chemin'        => $chemin,
            'delai'         => self::DELAI_AFFICHE,
            'styles'        => ['admin.css', 'viewer.css'],
            'scripts'       => ['admin/moderation.js'],
            'donnees_js'    => [
                'delai'  => self::DELAI_AFFICHE,
                'etat'   => $etat,
                'urls'   => [
                    'api'    => url('api/'),
                    'visite' => url('visite.php'),
                ],
            ],
        ]);
    }

    private function traiterDecision(string $chemin): Response
    {
        $id = (int) $this->requete->entier('id', 0);
        $action = $this->requete->texte('action');
        $corps = ['action' => $action, 'id' => $id];

        switch ($action) {
            case 'valider':
                if ($this->requete->param('contenu') !== null) {
                    $corps['contenu'] = (string) $this->requete->input('contenu', '');
                }
                $resultat = $this->appelerApi(CommentaireAdminApiController::class, 'POST', [], $corps);
                $reponse = trim((string) $this->requete->input('reponse', ''));
                if ($resultat['ok'] && $reponse !== '') {
                    $suite = $this->appelerApi(CommentaireAdminApiController::class, 'POST', [], ['action' => 'repondre', 'id' => $id, 'reponse' => $reponse]);
                    if (!$suite['ok']) {
                        Flash::ajouter('erreur', 'La question est publiée, mais la réponse n’a pas été enregistrée : ' . $suite['message']);
                    } else {
                        $resultat['message'] = 'Question publiée avec la réponse de l’équipe.';
                    }
                }
                $this->memoriserAnnulation($resultat['ok'], $id);
                break;
            case 'refuser':
                $corps['motif'] = $this->requete->texte('motif');
                $corps['message'] = (string) $this->requete->input('message', '');
                $resultat = $this->appelerApi(CommentaireAdminApiController::class, 'POST', [], $corps);
                $this->memoriserAnnulation($resultat['ok'], $id);
                break;
            case 'traiter':
                $resultat = $this->appelerApi(CommentaireAdminApiController::class, 'POST', [], $corps);
                $this->memoriserAnnulation($resultat['ok'], $id);
                break;
            case 'repondre':
                $corps['reponse'] = (string) $this->requete->input('reponse', '');
                $resultat = $this->appelerApi(CommentaireAdminApiController::class, 'POST', [], $corps);
                break;
            case 'annuler':
                unset($_SESSION[self::CLE_ANNULATION]);
                $resultat = $this->appelerApi(CommentaireAdminApiController::class, 'POST', [], $corps);
                break;
            case 'supprimer':
                $resultat = $this->appelerApi(CommentaireAdminApiController::class, 'DELETE', ['id' => $id]);
                break;
            default:
                throw new HttpException(400, 'Action inconnue.');
        }

        return $this->conclure($resultat, $chemin . ($resultat['ok'] ? '' : '#contribution-' . $id));
    }

    private function memoriserAnnulation(bool $ok, int $id): void
    {
        if ($ok) {
            $_SESSION[self::CLE_ANNULATION] = ['id' => $id, 'jusqua' => time() + (int) Config::get('visite.delai_annulation', 15)];
        }
    }

    /** @return array{id: int, secondes: int}|null */
    private function annulationEnCours(): ?array
    {
        $annulation = $_SESSION[self::CLE_ANNULATION] ?? null;
        unset($_SESSION[self::CLE_ANNULATION]);
        if (!is_array($annulation) || (int) ($annulation['jusqua'] ?? 0) <= time()) {
            return null;
        }

        return ['id' => (int) $annulation['id'], 'secondes' => (int) $annulation['jusqua'] - time()];
    }

    public static function libelleValidation(Commentaire $c): string
    {
        return $c->getType() === TypeContribution::QUESTION ? 'Valider et publier la question' : 'Valider et publier';
    }

    /** @param array<int, string> $logins */
    public static function auteurDecision(Commentaire $c, array $logins): string
    {
        $id = $c->getIdAdmin();
        if ($id === null && $c->estPublieeAutomatiquement()) {
            return 'publication automatique';
        }

        return $id !== null ? ($logins[$id] ?? 'compte supprimé') : '—';
    }
}
