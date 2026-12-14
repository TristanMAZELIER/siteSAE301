<?php

declare(strict_types=1);

namespace App\Controller\Page;

use App\Core\Auth;
use App\Core\Config;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;


abstract class PageController
{
    protected Request $requete;
    protected Auth $auth;

    protected string $miseEnPage = 'layout/public';

    public function __construct(?Request $requete = null)
    {
        $this->requete = $requete ?? Request::fromGlobals();
        $this->auth = new Auth();
    }

    public static function lancer(string $action): void
    {
        $controleur = new static();
        $controleur->executer($action)->send();
    }

    public function executer(string $action): Response
    {
        try {
            if (!method_exists($this, $action) || !(new \ReflectionMethod($this, $action))->isPublic()) {
                throw HttpException::introuvable('Page introuvable.');
            }
            $reponse = $this->{$action}();

            return $reponse instanceof Response ? $reponse : throw new \LogicException('Action sans réponse : ' . $action);
        } catch (HttpException $e) {
            return $this->erreur($e->getStatut(), $e->getMessage());
        } catch (\Throwable $e) {
            error_log('[PAGE] ' . $e::class . ' : ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());

            return $this->erreur(500, Config::get('app.debug') ? $e->getMessage() : 'Une erreur est survenue. Réessaie dans quelques instants.');
        }
    }

    /** @param array<string, mixed> $donnees */
    protected function rendre(string $gabarit, array $donnees = [], int $statut = 200): Response
    {
        return Response::html(View::render($gabarit, $donnees + $this->donneesCommunes(), $this->miseEnPage), $statut);
    }

    /** @return array<string, mixed> */
    protected function donneesCommunes(): array
    {
        return [
            'page'        => '',
            'titre'       => (string) Config::get('app.nom'),
            'description' => 'Visite virtuelle à 360° de l’IUT Clermont Auvergne, site du Puy-en-Velay : salles, laboratoires et espaces des formations Chimie, MMI, Informatique et INSPÉ.',
            'scripts'     => [],
            'styles'      => [],
        ];
    }

    protected function rediriger(string $chemin): Response
    {
        return Response::redirection(url($chemin));
    }

    protected function exigerCsrf(): void
    {
        if (!Auth::verifierCsrf($this->requete->jetonCsrf())) {
            throw new HttpException(403, 'Ta session a expiré ou le formulaire n’est plus valide. Recharge la page puis renvoie le formulaire.');
        }
    }

    protected function erreur(int $statut, string $message): Response
    {
        $titres = [
            400 => 'Demande incorrecte',
            401 => 'Connexion nécessaire',
            403 => 'Accès refusé',
            404 => 'Page introuvable',
            405 => 'Action non autorisée',
            409 => 'Action impossible',
            422 => 'Formulaire incomplet',
            423 => 'Compte bloqué',
            429 => 'Limite atteinte',
            500 => 'Erreur du serveur',
            503 => 'Service indisponible',
        ];

        try {
            return Response::html(View::render('pages/erreur', [
                'titre'       => ($titres[$statut] ?? 'Erreur') . ' — ' . Config::get('app.nom_court'),
                'titre_page'  => $titres[$statut] ?? 'Erreur',
                'statut'      => $statut,
                'message'     => $message,
                'description' => $message,
                'page'        => 'erreur',
                'scripts'     => [],
                'styles'      => [],
            ], 'layout/public'), $statut);
        } catch (\Throwable) {
            return Response::html('<!doctype html><html lang="fr"><meta charset="utf-8"><title>Erreur</title><p>' . e($message) . '</p></html>', $statut);
        }
    }
}
