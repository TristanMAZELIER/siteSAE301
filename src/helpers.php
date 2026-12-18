<?php

declare(strict_types=1);

use App\Core\Auth;
use App\Core\Config;
use App\Core\Http;
use App\Model\Enum\Departement;

function e(string|int|float|null $valeur): string
{
    return htmlspecialchars((string) $valeur, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
}

function url(string $chemin = ''): string
{
    return Http::url($chemin);
}

function asset(string $chemin): string
{
    $fichier = APP_ROOT . '/public/' . ltrim($chemin, '/');
    $version = is_file($fichier) ? (string) filemtime($fichier) : '0';

    return Http::url($chemin) . '?v=' . $version;
}

function csrf_token(): string
{
    return Auth::jetonCsrf();
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(Auth::jetonCsrf()) . '">';
}

function libelle_departement(string $code): string
{
    return (Departement::tryFrom($code) ?? Departement::COMMUN)->libelle();
}

function nom_niveau(int $etage): string
{
    $niveaux = Config::get('niveaux', []);

    return $niveaux[$etage]['nom'] ?? ('Niveau ' . $etage);
}

function format_duree(int $secondes): string
{
    $secondes = max(0, $secondes);
    if ($secondes < 60) {
        return $secondes . ' s';
    }
    $minutes = intdiv($secondes, 60);
    $reste = $secondes % 60;
    if ($minutes >= 60) {
        return intdiv($minutes, 60) . ' h ' . str_pad((string) ($minutes % 60), 2, '0', STR_PAD_LEFT);
    }

    return $reste === 0 ? $minutes . ' min' : $minutes . ' min ' . $reste . ' s';
}

function format_date(?\DateTimeInterface $date, bool $heure = true): string
{
    if ($date === null) {
        return '—';
    }

    return $date->format($heure ? 'd/m/Y à H:i' : 'd/m/Y');
}

function selected(bool $condition): string
{
    return $condition ? ' selected' : '';
}

function checked(bool $condition): string
{
    return $condition ? ' checked' : '';
}

function json_script(mixed $donnees): string
{
    return json_encode($donnees, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
}

function icone(string $nom, string $classe = 'icone'): string
{
    return '<svg class="' . e($classe) . '" aria-hidden="true" focusable="false"><use href="' . e(asset('assets/img/icones.svg')) . '#' . e($nom) . '"></use></svg>';
}

/**
 * @param array<string, string> $erreurs
 */
function aria_erreur(array $erreurs, string $champ, string $idChamp, ?string $aide = null): string
{
    $decrit = array_filter([$aide, isset($erreurs[$champ]) ? 'erreur-' . $idChamp : null]);
    $attributs = $decrit !== [] ? ' aria-describedby="' . e(implode(' ', $decrit)) . '"' : '';

    return isset($erreurs[$champ]) ? ' aria-invalid="true"' . $attributs : $attributs;
}

/** @param array<string, string> $erreurs */
function message_erreur(array $erreurs, string $champ, string $idChamp): string
{
    if (!isset($erreurs[$champ])) {
        return '';
    }

    return '<p class="champ__erreur" id="erreur-' . e($idChamp) . '">' . icone('alerte') . '<span>' . e($erreurs[$champ]) . '</span></p>';
}

function ancienne(array $valeurs, string $champ, string $defaut = ''): string
{
    $valeur = $valeurs[$champ] ?? $defaut;

    return is_scalar($valeur) ? (string) $valeur : $defaut;
}

function page_courante(string $page, string $nom): string
{
    return $page === $nom ? ' aria-current="page"' : '';
}

function depuis(\DateTimeInterface|string|null $date): string
{
    if ($date === null) {
        return '';
    }
    $date = is_string($date) ? new \DateTimeImmutable($date) : $date;
    $secondes = time() - $date->getTimestamp();
    if ($secondes < 60) {
        return 'à l’instant';
    }
    if ($secondes < 3600) {
        return 'il y a ' . intdiv($secondes, 60) . ' min';
    }
    if ($secondes < 86400) {
        return 'il y a ' . intdiv($secondes, 3600) . ' h';
    }
    if ($secondes < 86400 * 30) {
        return 'il y a ' . intdiv($secondes, 86400) . ' j';
    }

    return 'le ' . $date->format('d/m/Y');
}

function balise_date(\DateTimeInterface|string|null $date, bool $relative = true): string
{
    if ($date === null) {
        return '';
    }
    $date = is_string($date) ? new \DateTimeImmutable($date) : $date;

    return '<time datetime="' . e($date->format(\DateTimeInterface::ATOM)) . '" title="' . e(format_date($date)) . '">'
        . e($relative ? depuis($date) : format_date($date)) . '</time>';
}

function date_fr(\DateTimeInterface|string $date, bool $court = false, bool $annee = false): string
{
    $date = is_string($date) ? new \DateTimeImmutable($date) : $date;
    $jours = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'];
    $mois = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
    $moisCourts = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];
    $jour = (int) $date->format('w');
    $numero = (int) $date->format('j');
    $indexMois = (int) $date->format('n') - 1;
    $texte = $court
        ? mb_substr($jours[$jour], 0, 3) . '. ' . $numero . ' ' . $moisCourts[$indexMois]
        : $jours[$jour] . ' ' . ($numero === 1 ? '1er' : (string) $numero) . ' ' . $mois[$indexMois];

    return $annee ? $texte . ' ' . $date->format('Y') : $texte;
}

function nombre(int|float $valeur, int $decimales = 0): string
{
    return number_format((float) $valeur, $decimales, ',', "\u{202F}");
}

function classe_part(int|float $valeur, int|float $maximum): string
{
    if ($maximum <= 0 || $valeur <= 0) {
        return 'part-0';
    }

    return 'part-' . max(1, min(100, (int) round($valeur / $maximum * 100)));
}

function pluriel(int|float $nombre, string $singulier, ?string $forme_plurielle = null): string
{
    return nombre($nombre) . ' ' . (abs($nombre) >= 2 ? ($forme_plurielle ?? $singulier . 's') : $singulier);
}

function extrait(string $texte, int $longueur = 90): string
{
    $texte = trim((string) preg_replace('/\s+/u', ' ', $texte));

    return mb_strlen($texte) > $longueur ? rtrim(mb_substr($texte, 0, $longueur - 1)) . '…' : $texte;
}

function degres(float $radians): string
{
    return (string) round(rad2deg($radians), 1);
}