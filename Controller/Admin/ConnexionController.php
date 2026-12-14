<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Core\Flash;
use App\Core\HttpException;
use App\Core\Response;
use App\Model\Administrateur;

final class ConnexionController extends AdminController
{
    protected function actionsPubliques(): array
    {
        return ['connexion', 'deconnexion'];
    }

    public function connexion(): Response
    {
        $this->admin = $this->auth->utilisateur();
        $retour = self::cheminSur($this->requete->texte('retour'));
        $suite = $retour !== null && $retour !== 'admin/connexion.php' ? $retour : 'admin/index.php';

        if ($this->requete->estPost()) {
            $this->exigerCsrf();
            $login = mb_substr($this->requete->texte('login'), 0, 60);
            $motDePasse = $this->requete->input('mot_de_passe', '');
            try {
                $admin = $this->auth->connecter($login, is_string($motDePasse) ? $motDePasse : '');
            } catch (HttpException $e) {
                Flash::memoriserFormulaire('connexion', ['login' => $login], [
                    'connexion' => $e->getMessage(),
                    'statut'    => (string) $e->getStatut(),
                ]);

                return $this->rediriger('admin/connexion.php' . ($retour !== null ? '?retour=' . rawurlencode($retour) : ''));
            }
            Flash::ajouter('succes', sprintf('Bonjour %s : vous êtes connecté·e (rôle : %s).', $admin->getLogin(), mb_strtolower($admin->getRole()->libelle())));

            return $this->rediriger($suite);
        }

        if ($this->admin !== null) {
            return $this->rediriger($suite);
        }
        $formulaire = Flash::formulaire('connexion');

        return $this->rendre('admin/connexion', [
            'page'            => 'connexion',
            'titre'           => self::titre('Connexion'),
            'sans_navigation' => true,
            'valeurs'         => $formulaire['valeurs'],
            'erreur'          => $formulaire['erreurs']['connexion'] ?? null,
            'bloque'          => ($formulaire['erreurs']['statut'] ?? '') === '423',
            'retour'          => $retour,
            'longueur_min'    => Administrateur::LONGUEUR_MIN_MOT_DE_PASSE,
            'echecs_max'      => Administrateur::ECHECS_MAX,
            'minutes_blocage' => Administrateur::MINUTES_BLOCAGE,
            'scripts'         => ['admin/admin.js'],
            'styles'          => ['admin.css'],
        ]);
    }

    public function deconnexion(): Response
    {
        if (!$this->requete->estPost()) {
            return $this->rediriger('admin/connexion.php');
        }
        $this->exigerCsrf();
        $this->auth->deconnecter();
        Flash::ajouter('info', 'Vous êtes déconnecté·e du back-office.');

        return $this->rediriger('admin/connexion.php');
    }
}
