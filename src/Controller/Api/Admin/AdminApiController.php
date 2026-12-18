<?php

declare(strict_types=1);

namespace App\Controller\Api\Admin;

use App\Controller\Api\ApiController;
use App\Core\Request;
use App\Core\Response;
use App\Model\Administrateur;
use App\Model\Enum\Role;


abstract class AdminApiController extends ApiController
{
    /** @return list<Role>*/
    protected function roles(): array
    {
        return [Role::ADMIN];
    }

    final protected function traiter(Request $requete): Response
    {
        $admin = $this->auth->exigerRole(...$this->roles());
        if ($requete->methode() !== 'GET') {
            $this->exigerCsrf($requete);
        }

        return $this->executer($requete, $admin);
    }

    abstract protected function executer(Request $requete, Administrateur $admin): Response;
}
