<?php

declare(strict_types=1);

// Back-office : changement de son mot de passe.
require dirname(__DIR__, 2) . '/src/bootstrap.php';

App\Controller\Admin\CompteController::lancer('monCompte');
