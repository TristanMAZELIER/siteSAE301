<?php

declare(strict_types=1);

// Back-office : statistiques internes.
require dirname(__DIR__, 2) . '/src/bootstrap.php';

App\Controller\Admin\StatistiqueController::lancer('index');
