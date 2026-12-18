<?php

declare(strict_types=1);

// Back-office : connexion (RG17).
require dirname(__DIR__, 2) . '/src/bootstrap.php';

App\Controller\Admin\ConnexionController::lancer('connexion');
