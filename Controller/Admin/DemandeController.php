<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Controller\Api\Admin\DemandeAdminApiController;
use App\Core\Config;
use App\Core\HttpException;
use App\Core\Response;
use App\Model\DemandeModification;
use App\Model\Enum\Role;
use App\Repository\AdministrateurRepository;
use App\Repository\DemandeModificationRepository;
use App\Service\DemandeService;
use App\Service\ModerationService;


final class DemandeController extends AdminController
{
    public const ETATS = [
        'en_attente' => 'En attente',
        'acceptee'   => 'Acceptées',
        'refusee'    => 'Refusées',
    ];
    private const CLE_ANNULATION = '_annulation_demande';

    protected function roles(string $action): array
    {
        return [Role::ADMIN, Role::MODERATEUR];
    }

    public function index(): Response
    {
        $etat = array_key_exists($this->requete->texte('etat'), self::ETATS) ? $this->requete->texte('etat') : 'en_attente';
        $chemin = 'admin/demandes.php' . ($etat !== 'en_attente' ? '?etat=' . $etat : '');

        if ($this->requete->estPost()) {
            $this->exigerCsrf();

            return $this->traiterDecision($chemin);
        }

        $repository = new DemandeModificationRepository();
        $service = new DemandeService();
        $elements = array_map(static fn (DemandeModification $d): array => [
            'demande'   => $d,
            'actuelle'  => $service->valeurActuelle($d),
            'controles' => $d->getEtat()->value === 'en_attente' ? $service->controles($d) : [],
            'point'     => $d->pointInfo(),
            'retenu'    => $d->pointInfo(true),
        ], $repository->parEtat($etat));
        $logins = [];
        foreach ((new AdministrateurRepository())->tous() as $compte) {
            $logins[(int) $compte->getId()] = $compte->getLogin();
        }

        return $this->rendre('admin/demandes', [
            'page'      => 'demandes',
            'titre'     => self::titre('Demandes de modification — ' . self::ETATS[$etat]),
            'fil'       => [['libelle' => 'Demandes de modification', 'url' => 'admin/demandes.php'], ['libelle' => self::ETATS[$etat]]],
            'etat'      => $etat,
            'etats'     => self::ETATS,
            'elements'  => $elements,
            'par_etat'  => $repository->compterParEtat(),
            'motifs'    => ModerationService::MOTIFS,
            'logins'    => $logins,
            'chemin'    => $chemin,
            'annulation'=> $this->annulationEnCours(),
            'styles'    => ['admin.css', 'viewer.css'],
            'scripts'   => ['admin/demandes.js'],
            'donnees_js'=> [
                'etat'  => $etat,
                'delai' => ContributionController::DELAI_AFFICHE,
                'urls'  => ['api' => url('api/')],
            ],
        ]);
    }

    private function traiterDecision(string $chemin): Response
    {
        $id = (int) $this->requete->entier('id', 0);
        switch ($this->requete->texte('action')) {
            case 'accepter':
                $demande = (new DemandeModificationRepository())->trouver($id) ?? throw HttpException::introuvable('Demande introuvable.');
                if ($demande->getChamp() === 'point_info') {
                    $yaw = self::radians($this->requete->param('yaw'));
                    $pitch = self::radians($this->requete->param('pitch'));
                    $valeur = [
                        'titre'   => $this->requete->texte('titre'),
                        'contenu' => (string) $this->requete->input('contenu', ''),
                        'yaw'     => $yaw ?? 0.0,
                        'pitch'   => $pitch ?? 0.0,
                    ];
                } else {
                    $valeur = (string) $this->requete->input('valeur_retenue', '');
                }
                $resultat = $this->appelerApi(DemandeAdminApiController::class, 'POST', [], [
                    'action'         => 'accepter',
                    'id'             => $id,
                    'valeur_retenue' => $valeur,
                ]);
                $this->memoriserAnnulation($resultat['ok'], $id);
                break;
            case 'refuser':
                $resultat = $this->appelerApi(DemandeAdminApiController::class, 'POST', [], [
                    'action'  => 'refuser',
                    'id'      => $id,
                    'motif'   => $this->requete->texte('motif'),
                    'message' => (string) $this->requete->input('message', ''),
                ]);
                $this->memoriserAnnulation($resultat['ok'], $id);
                break;
            case 'annuler':
                unset($_SESSION[self::CLE_ANNULATION]);
                $resultat = $this->appelerApi(DemandeAdminApiController::class, 'POST', [], ['action' => 'annuler', 'id' => $id]);
                break;
            default:
                throw new HttpException(400, 'Action inconnue.');
        }

        return $this->conclure($resultat, $chemin . ($resultat['ok'] ? '' : '#demande-' . $id));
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
}
