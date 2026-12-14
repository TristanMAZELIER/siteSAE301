<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Controller\Api\ApiController;
use App\Controller\Page\PageController;
use App\Core\Config;
use App\Core\Flash;
use App\Core\Http;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Model\Administrateur;
use App\Model\Enum\Role;
use App\Repository\CommentaireRepository;
use App\Repository\DemandeModificationRepository;

abstract class AdminController extends PageController
{
    protected string $miseEnPage = 'layout/admin';
    protected ?Administrateur $admin = null;

    /** @return list<string> */
    protected function actionsPubliques(): array
    {
        return [];
    }

    /** @return list<Role> */
    protected function roles(string $action): array
    {
        return [Role::ADMIN];
    }

    public function executer(string $action): Response
    {
        if (PHP_SAPI !== 'cli' && !headers_sent()) {
            header('Cache-Control: no-store, private');
            header('X-Robots-Tag: noindex, nofollow');
        }
        if (!in_array($action, $this->actionsPubliques(), true)) {
            $this->admin = $this->auth->utilisateur();
            if ($this->admin === null) {
                if ($this->requete->methode() !== 'GET') {
                    Flash::ajouter('info', 'Votre session a expiré : reconnectez-vous, puis recommencez l’opération.');
                }

                return $this->rediriger('admin/connexion.php?retour=' . rawurlencode($this->cheminCourant()));
            }
            if (!in_array($this->admin->getRole(), $this->roles($action), true)) {
                return $this->erreur(403, sprintf(
                    'Cette page est réservée aux administrateurs. Votre rôle (%s) donne accès à la modération des contributions et aux statistiques.',
                    $this->admin->getRole()->libelle(),
                ));
            }
        }

        return parent::executer($action);
    }

    /** @return array<string, mixed> */
    protected function donneesCommunes(): array
    {
        $compteurs = ['contributions' => 0, 'signalements' => 0, 'demandes' => 0];
        if ($this->admin !== null) {
            try {
                $commentaires = new CommentaireRepository();
                $compteurs = [
                    'contributions' => $commentaires->compterEnAttente(),
                    'signalements'  => $commentaires->compterSignalementsEnAttente(),
                    'demandes'      => (new DemandeModificationRepository())->compterEnAttente(),
                ];
            } catch (\Throwable $e) {
                error_log('[ADMIN] Compteurs indisponibles : ' . $e->getMessage());
            }
        }

        return [
            'page'            => '',
            'titre'           => 'Back-office — ' . Config::get('app.nom_court'),
            'description'     => 'Back-office de la visite virtuelle de l’IUT du Puy-en-Velay (accès réservé).',
            'scripts'         => [],
            'styles'          => [],
            'admin'           => $this->admin,
            'compteurs'       => $compteurs,
            'fil'             => [],
            'sans_navigation' => false,
        ];
    }

    protected static function titre(string $page): string
    {
        return $page . ' — Back-office — ' . Config::get('app.nom_court');
    }

    protected function exigerCsrf(): void
    {
        if (!\App\Core\Auth::verifierCsrf($this->requete->jetonCsrf())) {
            throw new HttpException(403, 'Le formulaire a expiré (jeton de sécurité invalide). Rechargez la page, puis recommencez.');
        }
    }

    protected function erreur(int $statut, string $message): Response
    {
        if ($this->admin === null) {
            return parent::erreur($statut, $message);
        }
        $titres = [
            400 => 'Demande incorrecte',
            403 => 'Accès refusé',
            404 => 'Élément introuvable',
            405 => 'Action non autorisée',
            409 => 'Action impossible',
            422 => 'Formulaire incomplet',
            500 => 'Erreur du serveur',
            503 => 'Service indisponible',
        ];
        try {
            return Response::html(View::render('admin/erreur', [
                'page'       => 'erreur',
                'titre'      => self::titre($titres[$statut] ?? 'Erreur'),
                'titre_page' => $titres[$statut] ?? 'Erreur',
                'statut'     => $statut,
                'message'    => $message,
            ] + $this->donneesCommunes(), $this->miseEnPage), $statut);
        } catch (\Throwable $e) {
            error_log('[ADMIN] ' . $e->getMessage());

            return parent::erreur($statut, $message);
        }
    }

    /**
     * @param class-string<ApiController> $classe
     * @param array<string, mixed> $query
     * @param array<string, mixed> $corps
     * @param array<string, mixed> $fichiers
     * @return array{statut: int, ok: bool, message: string, erreurs: array<string, string>, donnees: array<string, mixed>}
     */
    protected function appelerApi(string $classe, string $methode, array $query = [], array $corps = [], array $fichiers = []): array
    {
        $corps['_csrf'] = $this->requete->jetonCsrf();
        $reponse = (new $classe())->repondre(new Request($methode, $query, $corps, $fichiers));
        $donnees = json_decode($reponse->getCorps(), true);
        $donnees = is_array($donnees) ? $donnees : [];
        $erreurs = [];
        foreach ((array) ($donnees['erreurs'] ?? []) as $champ => $texte) {
            $erreurs[(string) $champ] = is_scalar($texte) ? (string) $texte : '';
        }

        return [
            'statut'  => $reponse->getStatut(),
            'ok'      => ($donnees['ok'] ?? false) === true,
            'message' => is_string($donnees['message'] ?? null) ? $donnees['message'] : '',
            'erreurs' => $erreurs,
            'donnees' => $donnees,
        ];
    }

    /**
     * @param array{ok: bool, message: string, erreurs: array<string, string>} $resultat
     * @param array<string, mixed> $valeurs
     */
    protected function conclure(array $resultat, string $chemin, ?string $succes = null, ?string $formulaire = null, array $valeurs = []): Response
    {
        if ($resultat['ok']) {
            Flash::ajouter('succes', $succes ?? ($resultat['message'] !== '' ? $resultat['message'] : 'Modification enregistrée.'));

            return $this->rediriger($chemin);
        }
        $message = $resultat['message'] !== '' ? $resultat['message'] : 'L’opération n’a pas pu être effectuée.';
        if ($formulaire !== null) {
            Flash::memoriserFormulaire($formulaire, $valeurs, $resultat['erreurs']);
        } elseif ($resultat['erreurs'] !== []) {
            $message .= ' ' . implode(' ', array_values($resultat['erreurs']));
        }
        Flash::ajouter('erreur', $message);

        return $this->rediriger($chemin);
    }

    protected function cheminCourant(): string
    {
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '');
        $base = Http::basePath();
        if ($base !== '' && str_starts_with($uri, $base)) {
            $uri = substr($uri, strlen($base));
        }
        $uri = ltrim($uri, '/');

        return self::cheminSur($uri) ?? 'admin/index.php';
    }

    protected static function cheminSur(string $chemin): ?string
    {
        return preg_match('~^admin/[a-z0-9-]+\.php(\?[A-Za-z0-9_=&%.+-]*)?(#[a-z0-9-]+)?$~', $chemin) === 1 ? $chemin : null;
    }

    protected static function radians(mixed $degres): ?float
    {
        if (!is_numeric($degres)) {
            return null;
        }

        return round(deg2rad((float) $degres), 4);
    }
}
