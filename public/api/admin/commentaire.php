<?php

declare(strict_types=1);
require dirname(__DIR__, 3) . '/src/bootstrap.php';

App\Controller\Api\Admin\CommentaireAdminApiController::lancer();
