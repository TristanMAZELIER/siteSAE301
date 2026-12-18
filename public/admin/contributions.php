<?php

declare(strict_types=1);

// Back-office : modération des contributions (A04).
require dirname(__DIR__, 2) . '/src/bootstrap.php';

App\Controller\Admin\ContributionController::lancer('index');
