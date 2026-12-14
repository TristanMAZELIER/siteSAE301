<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Core\Auth;
use App\Core\Config;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;


abstract class ApiController
{
    protected Auth $auth;

    public function __construct()
    {
        $this->auth = new Auth();
    }

    public static function lancer(): void
    {
        $controleur = new static();
        $controleur->repondre()->send();
    }

    public function repondre(?Request $requete = null): Response
    {
        try {
            return $this->traiter($requete ?? Request::fromGlobals());
        } catch (HttpException $e) {
            return Response::erreur($e->getMessage(), $e->getStatut(), $e->getErreurs());
        } catch (\DomainException $e) {
            return Response::erreur($e->getMessage(), 409);
        } catch (\ValueError | \InvalidArgumentException $e) {
            return Response::erreur('Paramètre invalide.', 400);
        } catch (\PDOException $e) {
            error_log('[API] ' . $e->getMessage());
            if ($e->getCode() === '23000') {
                return Response::erreur('Opération impossible : elle violerait une contrainte d’intégrité de la base.', 409);
            }

            return Response::erreur('Le service est momentanément indisponible.', 503);
        } catch (\Throwable $e) {
            error_log('[API] ' . $e::class . ' : ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());

            return Response::erreur(Config::get('app.debug') ? $e->getMessage() : 'Erreur interne.', 500);
        }
    }

    abstract protected function traiter(Request $requete): Response;

    /** @param array<string, mixed> $donnees */
    protected static function ok(array $donnees = [], int $statut = 200): Response
    {
        return Response::json(['ok' => true] + $donnees, $statut);
    }

    protected function exigerCsrf(Request $requete): void
    {
        Auth::exigerCsrf($requete->jetonCsrf());
    }

    protected static function methodeNonAutorisee(): HttpException
    {
        return new HttpException(405, 'Méthode non autorisée.');
    }
}
