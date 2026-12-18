<?php

declare(strict_types=1);

// Back-office : comptes (administrateur).
require dirname(__DIR__, 2) . '/src/bootstrap.php';

App\Controller\Admin\CompteController::lancer('index');
