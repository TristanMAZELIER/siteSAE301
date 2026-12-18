<?php

declare(strict_types=1);

// Back-office : déconnexion (formulaire POST).
require dirname(__DIR__, 2) . '/src/bootstrap.php';

App\Controller\Admin\ConnexionController::lancer('deconnexion');
