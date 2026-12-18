<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Controller\Api\Admin\CompteAdminApiController;
use App\Core\Flash;
use App\Core\HttpException;
use App\Core\Response;
use App\Model\Administrateur;
use App\Model\Enum\Role;
use App\Repository\AdministrateurRepository;


final class CompteController extends AdminController
{
    protected function roles(string $action): array
    {
        return $action === 'monCompte' ? [Role::ADMIN, Role::MODERATEUR] : [Role::ADMIN];
    }

    public function index(): Response
    {
        if ($this->requete->estPost()) {
            $this->exigerCsrf();

            return $this->traiter();
        }
        $formulaire = Flash::formulaire('compte');

        return $this->rendre('admin/comptes', [
            'page'         => 'comptes',
            'titre'        => self::titre('Comptes'),
            'fil'          => [['libelle' => 'Comptes']],
            'comptes'      => (new AdministrateurRepository())->tous(),
            'roles'        => Role::cases(),
            'valeurs'      => $formulaire['valeurs'],
            'erreurs'      => $formulaire['erreurs'],
            'longueur_min' => Administrateur::LONGUEUR_MIN_MOT_DE_PASSE,
            'styles'       => ['admin.css'],
            'scripts'      => ['admin/admin.js'],
        ]);
    }

    public function monCompte(): Response
    {
        if ($this->requete->estPost()) {
            $this->exigerCsrf();

            return $this->changerMotDePasse();
        }
        $formulaire = Flash::formulaire('mon-compte');

        return $this->rendre('admin/mon-compte', [
            'page'         => 'mon-compte',
            'titre'        => self::titre('Mon mot de passe'),
            'fil'          => [['libelle' => 'Mon mot de passe']],
            'erreurs'      => $formulaire['erreurs'],
            'longueur_min' => Administrateur::LONGUEUR_MIN_MOT_DE_PASSE,
            'styles'       => ['admin.css'],
            'scripts'      => ['admin/admin.js'],
        ]);
    }

    private function traiter(): Response
    {
        $id = (int) $this->requete->entier('id', 0);
        $ancre = 'admin/comptes.php#compte-' . $id;

        switch ($this->requete->texte('action')) {
            case 'creer':
                $valeurs = ['login' => $this->requete->texte('login'), 'role' => $this->requete->texte('role')];
                $motDePasse = (string) $this->requete->input('mot_de_passe', '');
                if ($motDePasse !== (string) $this->requete->input('confirmation', '')) {
                    return $this->conclure(
                        ['ok' => false, 'message' => 'Certains champs sont incorrects.', 'erreurs' => ['confirmation' => 'Les deux mots de passe ne sont pas identiques.']],
                        'admin/comptes.php#nouveau-compte',
                        null,
                        'compte',
                        $valeurs,
                    );
                }
                $resultat = $this->appelerApi(CompteAdminApiController::class, 'POST', [], $valeurs + ['mot_de_passe' => $motDePasse]);

                return $this->conclure($resultat, $resultat['ok'] ? 'admin/comptes.php' : 'admin/comptes.php#nouveau-compte', sprintf('Compte « %s » créé. Transmettez-lui son mot de passe par un moyen sûr.', $valeurs['login']), 'compte', $valeurs);
            case 'role':
                $resultat = $this->appelerApi(CompteAdminApiController::class, 'PUT', ['id' => $id], ['role' => $this->requete->texte('role')]);

                return $this->conclure($resultat, $ancre, 'Rôle modifié.');
            case 'mot_de_passe':
                $resultat = $this->appelerApi(CompteAdminApiController::class, 'PUT', ['id' => $id], ['mot_de_passe' => (string) $this->requete->input('mot_de_passe', '')]);

                return $this->conclure($resultat, $ancre, 'Nouveau mot de passe enregistré.');
            case 'debloquer':
                $resultat = $this->appelerApi(CompteAdminApiController::class, 'PUT', ['id' => $id], ['debloquer' => '1']);

                return $this->conclure($resultat, $ancre, 'Compte débloqué : les tentatives de connexion sont remises à zéro.');
            case 'supprimer':
                return $this->conclure($this->appelerApi(CompteAdminApiController::class, 'DELETE', ['id' => $id]), 'admin/comptes.php');
            default:
                throw new HttpException(400, 'Action inconnue.');
        }
    }

    private function changerMotDePasse(): Response
    {
        $admin = $this->admin ?? throw new HttpException(401, 'Connexion requise.');
        $actuel = (string) $this->requete->input('actuel', '');
        $nouveau = (string) $this->requete->input('nouveau', '');
        $erreurs = [];
        if (!$admin->verifierMotDePasse($actuel)) {
            $erreurs['actuel'] = 'Le mot de passe actuel est incorrect.';
        }
        $politique = Administrateur::controlerMotDePasse($nouveau);
        if ($politique !== []) {
            $erreurs['nouveau'] = implode(' ', $politique);
        } elseif ($nouveau === $actuel) {
            $erreurs['nouveau'] = 'Choisissez un mot de passe différent de l’actuel.';
        }
        if ($nouveau !== (string) $this->requete->input('confirmation', '')) {
            $erreurs['confirmation'] = 'Les deux mots de passe ne sont pas identiques.';
        }
        if ($erreurs !== []) {
            Flash::memoriserFormulaire('mon-compte', [], $erreurs);

            return $this->rediriger('admin/mon-compte.php#erreurs-mot-de-passe');
        }
        $admin->definirMotDePasse($nouveau);
        (new AdministrateurRepository())->enregistrer($admin);
        session_regenerate_id(true);
        Flash::ajouter('succes', 'Votre mot de passe a été changé.');

        return $this->rediriger('admin/mon-compte.php');
    }
}
