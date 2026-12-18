<?php

declare(strict_types=1);

// Back-office : liste des lieux et étapes (A02).
require dirname(__DIR__, 2) . '/src/bootstrap.php';

App\Controller\Admin\LieuController::lancer('index');
