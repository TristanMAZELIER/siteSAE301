<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Controller\Api\Admin\EtapeAdminApiController;
use App\Controller\Api\Admin\FormationAdminApiController;
use App\Core\Config;
use App\Core\Flash;
use App\Core\HttpException;
use App\Core\Response;
use App\Model\Enum\PrioriteEtape;
use App\Model\Formation;
use App\Model\Salle;
use App\Repository\FormationRepository;
use App\Repository\SalleRepository;
use App\Service\MediaService;
use App\Service\PublicationService;



final class FormationController extends AdminController
{
    public function index(): Response
    {
        if ($this->requete->estPost()) {
            $this->exigerCsrf();

            return $this->traiterFormation();
        }
        $formulaire = Flash::formulaire('formation');

        return $this->rendre('admin/formations', [
            'page'       => 'formations',
            'titre'      => self::titre('Formations et parcours'),
            'fil'        => [['libelle' => 'Formations et parcours']],
            'formations' => (new FormationRepository())->toutes(),
            'valeurs'    => $formulaire['valeurs'],
            'erreurs'    => $formulaire['erreurs'],
            'styles'     => ['admin.css'],
            'scripts'    => ['admin/admin.js'],
        ]);
    }

    public function parcours(): Response
    {
        $formations = new FormationRepository();
        $formation = $formations->trouver((int) $this->requete->entier('formation', 0));
        if ($formation === null) {
            $toutes = $formations->toutes();
            if ($toutes === []) {
                Flash::ajouter('info', 'Créez d’abord une formation : son parcours pourra ensuite être composé.');

                return $this->rediriger('admin/formations.php');
            }
            if ($this->requete->entier('formation') !== null) {
                throw HttpException::introuvable('Cette formation n’existe pas ou a été supprimée.');
            }

            return $this->rediriger('admin/parcours.php?formation=' . $toutes[0]->getId());
        }
        $chemin = 'admin/parcours.php?formation=' . $formation->getId();

        if ($this->requete->estPost()) {
            $this->exigerCsrf();

            return $this->traiterParcours($formation, $chemin);
        }

        $etat = (new PublicationService())->etat($formation);
        $catalogue = self::catalogue((new SalleRepository())->tous());

        return $this->rendre('admin/parcours', [
            'page'       => 'formations',
            'titre'      => self::titre('Parcours « ' . $formation->getNom() . ' »'),
            'fil'        => [['libelle' => 'Formations et parcours', 'url' => 'admin/formations.php'], ['libelle' => 'Parcours « ' . $formation->getNom() . ' »']],
            'formation'  => $formation,
            'formations' => $formations->toutes(),
            'etat'       => $etat,
            'catalogue'  => $catalogue,
            'priorites'  => PrioriteEtape::cases(),
            'niveaux'    => (array) Config::get('niveaux', []),
            'budgets'    => (array) Config::get('visite.budgets', []),
            'styles'     => ['admin.css'],
            'scripts'    => ['admin/parcours.js'],
            'donnees_js' => [
                'formation' => ['id' => $formation->getId(), 'code' => $formation->getCode(), 'nom' => $formation->getNom()],
                'etat'      => $etat,
                'lieux'     => array_values($catalogue),
                'niveaux'   => array_map(static fn (array $n): string => (string) $n['nom'], (array) Config::get('niveaux', [])),
                'urls'      => ['api' => url('api/admin/'), 'visite' => url('visite.php'), 'lieu' => url('admin/lieu.php')],
            ],
        ]);
    }

    private function traiterFormation(): Response
    {
        $id = (int) $this->requete->entier('id', 0);
        $valeurs = ['code' => $this->requete->texte('code'), 'nom' => $this->requete->texte('nom')];

        switch ($this->requete->texte('action')) {
            case 'creer':
                $resultat = $this->appelerApi(FormationAdminApiController::class, 'POST', [], $valeurs);
                if ($resultat['ok']) {
                    Flash::ajouter('succes', sprintf('Formation « %s » créée : composez maintenant son parcours.', $valeurs['nom']));

                    return $this->rediriger('admin/parcours.php?formation=' . (int) ($resultat['donnees']['formation']['id'] ?? 0));
                }

                return $this->conclure($resultat, 'admin/formations.php#nouvelle-formation', null, 'formation', $valeurs);
            case 'modifier':
                $resultat = $this->appelerApi(FormationAdminApiController::class, 'PUT', ['id' => $id], $valeurs);

                return $this->conclure($resultat, 'admin/formations.php#formation-' . $id, 'Formation renommée.');
            case 'supprimer':
                return $this->conclure($this->appelerApi(FormationAdminApiController::class, 'DELETE', ['id' => $id]), 'admin/formations.php');
            default:
                throw new HttpException(400, 'Action inconnue.');
        }
    }

    private function traiterParcours(Formation $formation, string $chemin): Response
    {
        $requete = ['formation' => $formation->getId()];
        $action = $this->requete->texte('action');
        $etapes = $this->etapesDuFormulaire();

        if ($action === 'ajouter') {
            $idSalle = (int) $this->requete->entier('ajout', 0);
            if ($idSalle <= 0) {
                Flash::ajouter('erreur', 'Choisissez le lieu à ajouter au parcours.');

                return $this->rediriger($chemin . '#ajout');
            }
            $etapes[] = ['id_salle' => $idSalle, 'texte_guide' => '', 'priorite' => PrioriteEtape::ESSENTIELLE->value, 'duree' => 60];
        }

        switch ($action) {
            case 'enregistrer':
            case 'ajouter':
                $resultat = $this->appelerApi(EtapeAdminApiController::class, 'PUT', $requete, ['etapes' => $etapes]);

                return $this->conclure($resultat, $chemin . ($action === 'ajouter' ? '#etapes' : ''), $action === 'ajouter'
                    ? 'Étape ajoutée à la fin du brouillon : rédigez son texte guide.'
                    : 'Brouillon enregistré. Le parcours en ligne ne change qu’à la publication.');
            case 'publier':
                if ($this->requete->param('etapes') !== null) {
                    $sauvegarde = $this->appelerApi(EtapeAdminApiController::class, 'PUT', $requete, ['etapes' => $etapes]);
                    if (!$sauvegarde['ok']) {
                        return $this->conclure($sauvegarde, $chemin);
                    }
                }
                $resultat = $this->appelerApi(EtapeAdminApiController::class, 'POST', $requete, ['action' => 'publier']);
                if (!$resultat['ok'] && isset($resultat['donnees']['verification']['bloquants'])) {
                    $messages = array_map(static fn (array $b): string => (string) $b['message'], (array) $resultat['donnees']['verification']['bloquants']);
                    $resultat['message'] = 'Publication impossible : ' . implode(' ', $messages);
                }

                return $this->conclure($resultat, $chemin);
            case 'abandonner':
                return $this->conclure($this->appelerApi(EtapeAdminApiController::class, 'DELETE', $requete), $chemin);
            default:
                throw new HttpException(400, 'Action inconnue.');
        }
    }

    /**
     * @return list<array{id_salle: int, texte_guide: string, priorite: string, duree: int}>
     */
    private function etapesDuFormulaire(): array
    {
        $brutes = $this->requete->input('etapes', []);
        if (!is_array($brutes)) {
            return [];
        }
        $etapes = [];
        foreach (array_values($brutes) as $index => $etape) {
            if (!is_array($etape) || !empty($etape['retirer'])) {
                continue;
            }
            $etapes[] = [
                'tri'         => [is_numeric($etape['ordre'] ?? null) ? (float) $etape['ordre'] : $index + 1, $index],
                'id_salle'    => (int) ($etape['id_salle'] ?? 0),
                'texte_guide' => is_string($etape['texte_guide'] ?? null) ? $etape['texte_guide'] : '',
                'priorite'    => is_string($etape['priorite'] ?? null) ? $etape['priorite'] : PrioriteEtape::ESSENTIELLE->value,
                'duree'       => (int) ($etape['duree'] ?? 60),
            ];
        }
        usort($etapes, static fn (array $a, array $b): int => $a['tri'] <=> $b['tri']);

        return array_map(static function (array $etape): array {
            unset($etape['tri']);

            return $etape;
        }, $etapes);
    }

    /**
     * @param Salle[] $salles
     * @return array<int, array<string, mixed>>
     */
    public static function catalogue(array $salles): array
    {
        $medias = new MediaService();
        $catalogue = [];
        foreach ($salles as $salle) {
            $catalogue[(int) $salle->getId()] = [
                'id'             => $salle->getId(),
                'nom'            => $salle->getNom(),
                'etage'          => $salle->getEtage(),
                'niveau'         => nom_niveau($salle->getEtage()),
                'departement'    => $salle->getDepartement()->value,
                'departement_libelle' => $salle->getDepartement()->libelle(),
                'type'           => $salle->getType()->value,
                'accessible_pmr' => $salle->isAccessiblePmr(),
                'photo'          => LieuController::etatPhoto($salle, $medias),
            ];
        }

        return $catalogue;
    }
}
