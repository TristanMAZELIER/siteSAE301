<?php

declare(strict_types=1);


$env = static function (string $cle, ?string $defaut = null): ?string {
    $valeur = getenv($cle);

    return $valeur === false || $valeur === '' ? $defaut : $valeur;
};

$config = [
    'app' => [
        'nom'               => 'Visite virtuelle de l’IUT du Puy-en-Velay',
        'nom_court'         => 'Visite IUT Le Puy',
        'debug'             => $env('APP_DEBUG', '0') === '1',
        'timezone'          => 'Europe/Paris',
        'base_url'          => null,
        'session_name'      => 'visite_iut',
        'admin_inactivite'  => 1800,
    ],

    'db' => [
        'host'     => $env('DB_HOST', '127.0.0.1'),
        'port'     => (int) $env('DB_PORT', '3306'),
        'name'     => $env('DB_NAME', 'visite_iut'),
        'user'     => $env('DB_USER', 'visite_iut'),
        'password' => $env('DB_PASSWORD', ''),
        'socket'   => $env('DB_SOCKET'),
    ],

    'niveaux' => [
        0 => ['nom' => 'Rez-de-chaussée', 'court' => 'Niv. 0', 'plan' => 'assets/img/plans/niveau-0.webp', 'largeur' => 1000, 'hauteur' => 986],
        1 => ['nom' => '1er étage',       'court' => 'Niv. 1', 'plan' => 'assets/img/plans/niveau-1.webp', 'largeur' => 1000, 'hauteur' => 1061],
        2 => ['nom' => '2e étage',        'court' => 'Niv. 2', 'plan' => 'assets/img/plans/niveau-2.webp', 'largeur' => 1000, 'hauteur' => 996],
        3 => ['nom' => '3e étage',        'court' => 'Niv. 3', 'plan' => 'assets/img/plans/niveau-3.webp', 'largeur' => 1000, 'hauteur' => 1032],
    ],
    'depart_par_defaut' => 1,

    'visite' => [
        'quota_contributions' => 3,
        'delai_moderation_heures' => 48,
        'budgets'             => ['express_10' => 600, 'express_5' => 300],
        'conservation_mois'   => 13,
        'conservation_refus_mois' => 6,
        'delai_annulation'    => 15,
    ],

    'medias' => [
        'dossier_panoramas'        => 'uploads/panoramas',
        'dossier_videos'           => 'uploads/videos',
        'panorama_largeur'         => 4096,
        'panorama_mobile_largeur'  => 2048,
        'panorama_qualite'         => 78,
        'video_max_octets'         => 8 * 1024 * 1024,
        'image_max_octets'         => 40 * 1024 * 1024,
    ],

    'liens' => [
        'iut'        => 'https://iut.uca.fr/',
        'jpo'        => 'https://iut.uca.fr/',
        'parcoursup' => 'https://www.parcoursup.gouv.fr/',
        'contact'    => 'https://iut.uca.fr/',
        'uca'        => 'https://www.uca.fr/',
        'charte_uca' => 'https://www.uca.fr/universite/nous-connaitre/presse-et-communication/logo-et-charte-graphique',
    ],

    'legal' => [
        'projet'               => 'Projet pédagogique SAÉ 301 — BUT MMI, IUT Clermont Auvergne, site du Puy-en-Velay',
        'editeur'              => 'Université Clermont Auvergne — IUT Clermont Auvergne, site du Puy-en-Velay',
        'directeur_publication'=> '[à compléter : nom de la personne responsable de la publication]',
        'equipe'               => 'Équipe projet SAÉ 301 (5 étudiants de BUT MMI 2e année)',
        'hebergeur'            => '[à compléter : nom, adresse et téléphone de l’hébergeur]',
        'contact'              => '[à compléter : adresse de contact du service communication]',
        'date_maj'             => '2026-12-10',
    ],

    'recap' => [
        'destinataire'    => null,   // ex. 'visite-virtuelle@exemple.fr' [à compléter]
        'expediteur'      => null,   // adresse « From » acceptée par le serveur d'envoi [à compléter]
        'url_back_office' => null,   // ex. 'https://visite.exemple.fr/admin/' pour des liens cliquables
    ],
];

$local = __DIR__ . '/config.local.php';
if (is_file($local)) {
    $surcharge = require $local;
    if (is_array($surcharge)) {
        $config = array_replace_recursive($config, $surcharge);
    }
}

return $config;
