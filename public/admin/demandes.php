<?php

declare(strict_types=1);

// Back-office : demandes de modification.
require dirname(__DIR__, 2) . '/src/bootstrap.php';

App\Controller\Admin\DemandeController::lancer('index');
