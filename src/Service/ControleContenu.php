<?php

declare(strict_types=1);

namespace App\Service;


final class ControleContenu
{

    private const TERMES_SIGNALES = [
        'connard*', 'connasse*', 'salope*', 'encul*', 'pute', 'putain', 'nique', 'merd*', 'abruti*', 'débile*',
        'idiot*', 'pd', 'batard*', 'bâtard*', 'fdp', 'ntm', 'tg',
    ];

    /** @return list<array{libelle: string, statut: string, detail: string}> */
    public function texte(string $texte, int $min = 5, int $max = 500): array
    {
        $longueur = mb_strlen($texte);
        $controles = [];
        $controles[] = [
            'libelle' => 'Longueur du message',
            'statut'  => $longueur >= $min && $longueur <= $max ? 'ok' : 'attention',
            'detail'  => sprintf('%d caractères (attendu : %d à %d).', $longueur, $min, $max),
        ];
        $lien = (bool) preg_match('~(https?://|www\.|\b[a-z0-9-]+\.(fr|com|net|org|io|ly)\b)~i', $texte);
        $controles[] = [
            'libelle' => 'Absence de lien ou d’adresse web',
            'statut'  => $lien ? 'attention' : 'ok',
            'detail'  => $lien ? 'Le message contient un lien : vérifiez qu’il ne s’agit pas de publicité.' : 'Aucun lien détecté.',
        ];
        $terme = $this->termeSignale($texte);
        $controles[] = [
            'libelle' => 'Vocabulaire',
            'statut'  => $terme === null ? 'ok' : 'attention',
            'detail'  => $terme === null ? 'Aucun terme inapproprié détecté.' : 'Terme à vérifier : « ' . $terme . ' ».',
        ];
        $lettres = (string) preg_replace('/[^\p{L}]/u', '', $texte);
        $majuscules = (string) preg_replace('/[^\p{Lu}]/u', '', $texte);
        $ratio = mb_strlen($lettres) > 10 ? mb_strlen($majuscules) / mb_strlen($lettres) : 0;
        $controles[] = [
            'libelle' => 'Majuscules',
            'statut'  => $ratio > 0.6 ? 'attention' : 'ok',
            'detail'  => $ratio > 0.6 ? 'Le message est majoritairement en majuscules.' : 'Écriture normale.',
        ];

        return $controles;
    }

    /**
     * @param array{titre: string, contenu: string, yaw: float, pitch: float} $point
     * @param list<array{yaw: float, pitch: float}> $existants
     * @return list<array{libelle: string, statut: string, detail: string}>
     */
    public function pointInfo(array $point, array $existants): array
    {
        $controles = $this->texte($point['titre'] . ' — ' . $point['contenu'], 5, 640);
        $dansLimites = abs($point['pitch']) <= 1.4;
        $controles[] = [
            'libelle' => 'Position sur la photo 360°',
            'statut'  => $dansLimites ? 'ok' : 'attention',
            'detail'  => $dansLimites ? 'Le repère est placé dans une zone visible.' : 'Le repère est très proche du sol ou du plafond.',
        ];
        $proche = null;
        foreach ($existants as $existant) {
            $ecartYaw = abs(atan2(sin($point['yaw'] - $existant['yaw']), cos($point['yaw'] - $existant['yaw'])));
            $distance = sqrt($ecartYaw ** 2 + ($point['pitch'] - $existant['pitch']) ** 2);
            if ($distance < 0.2) {
                $proche = $distance;
                break;
            }
        }
        $controles[] = [
            'libelle' => 'Doublon',
            'statut'  => $proche === null ? 'ok' : 'attention',
            'detail'  => $proche === null ? 'Aucun point d’information existant à proximité.' : 'Un point d’information existe déjà à cet endroit.',
        ];
        $controles[] = [
            'libelle' => 'Cohérence entre le texte et l’emplacement',
            'statut'  => 'a_verifier',
            'detail'  => 'À vérifier sur la vue 360° ci-contre.',
        ];

        return $controles;
    }

    public function termeInterdit(string $texte): ?string
    {
        return $this->termeSignale($texte);
    }

    private function termeSignale(string $texte): ?string
    {
        $normalise = mb_strtolower($texte);
        foreach (self::TERMES_SIGNALES as $terme) {
            $prefixe = str_ends_with($terme, '*');
            $mot = rtrim($terme, '*');
            $motif = '/(^|[^\p{L}])' . preg_quote($mot, '/') . ($prefixe ? '' : '([^\p{L}]|$)') . '/u';
            if (preg_match($motif, $normalise)) {
                return $mot;
            }
        }

        return null;
    }
}
