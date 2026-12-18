<?php

declare(strict_types=1);

// Back-office : formations.
require dirname(__DIR__, 2) . '/src/bootstrap.php';

App\Controller\Admin\FormationController::lancer('index');
