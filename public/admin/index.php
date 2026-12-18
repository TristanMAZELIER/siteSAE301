<?php

declare(strict_types=1);

// Back-office : tableau de bord (A01).
require dirname(__DIR__, 2) . '/src/bootstrap.php';

App\Controller\Admin\TableauDeBordController::lancer('index');
