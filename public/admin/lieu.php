<?php

declare(strict_types=1);

// Back-office : création et modification d’un lieu (A02).
require dirname(__DIR__, 2) . '/src/bootstrap.php';

App\Controller\Admin\LieuController::lancer('editer');
