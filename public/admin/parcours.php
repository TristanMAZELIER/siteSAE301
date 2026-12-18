<?php

declare(strict_types=1);

// Back-office : éditeur de parcours (A03).
require dirname(__DIR__, 2) . '/src/bootstrap.php';

App\Controller\Admin\FormationController::lancer('parcours');
