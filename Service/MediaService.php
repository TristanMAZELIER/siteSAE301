<?php

declare(strict_types=1);

namespace App\Service;

use App\Core\Config;
use App\Core\Http;
use App\Model\Salle;


final class MediaService
{
    private const TYPES_IMAGE = ['image/jpeg', 'image/png', 'image/webp'];

    public function dossierPanoramas(): string
    {
        return APP_ROOT . '/public/' . trim((string) Config::get('medias.dossier_panoramas', 'uploads/panoramas'), '/');
    }

    public function dossierVideos(): string
    {
        return APP_ROOT . '/public/' . trim((string) Config::get('medias.dossier_videos', 'uploads/videos'), '/');
    }

    public static function nomMobile(string $fichier): string
    {
        return (string) preg_replace('/\.webp$/i', '-mobile.webp', $fichier);
    }

    /**
     * @return array{fichier: string, disponible: bool, url: string|null, url_mobile: string|null}
     */
    public function panorama(Salle $salle): array
    {
        $fichier = $salle->getPanorama();
        $relatif = trim((string) Config::get('medias.dossier_panoramas', 'uploads/panoramas'), '/');
        $chemin = $this->dossierPanoramas() . '/' . $fichier;
        $disponible = $fichier !== '' && is_file($chemin);
        $mobile = self::nomMobile($fichier);
        $cheminMobile = $this->dossierPanoramas() . '/' . $mobile;

        return [
            'fichier'    => $fichier,
            'disponible' => $disponible,
            'url'        => $disponible ? Http::url($relatif . '/' . rawurlencode($fichier)) . '?v=' . filemtime($chemin) : null,
            'url_mobile' => $disponible && is_file($cheminMobile) ? Http::url($relatif . '/' . rawurlencode($mobile)) . '?v=' . filemtime($cheminMobile) : null,
        ];
    }

    /**
     * @return array{url: string, sous_titres: string|null, poster: string|null, description: string|null, disponible: bool}|null
     */
    public function video(Salle $salle): ?array
    {
        $fichier = $salle->getVideo();
        if ($fichier === null) {
            return null;
        }
        $relatif = trim((string) Config::get('medias.dossier_videos', 'uploads/videos'), '/');
        $base = pathinfo($fichier, PATHINFO_FILENAME);
        $dossier = $this->dossierVideos();
        $url = static fn (string $nom): string => Http::url($relatif . '/' . rawurlencode($nom));

        return [
            'url'         => $url($fichier),
            'sous_titres' => is_file($dossier . '/' . $base . '.vtt') ? $url($base . '.vtt') : null,
            'poster'      => is_file($dossier . '/' . $base . '-poster.webp') ? $url($base . '-poster.webp') : null,
            'description' => $salle->getVideoDescription(),
            'disponible'  => is_file($dossier . '/' . $fichier),
        ];
    }

    public function videoASousTitres(Salle $salle): bool
    {
        $fichier = $salle->getVideo();

        return $fichier !== null && is_file($this->dossierVideos() . '/' . pathinfo($fichier, PATHINFO_FILENAME) . '.vtt');
    }

    /**
     * @param array<string, mixed> $televersement entrée de $_FILES
     * @return string
     */
    public function enregistrerPanorama(array $televersement, Salle $salle): string
    {
        $this->controlerTeleversement($televersement, (int) Config::get('medias.image_max_octets', 40 * 1024 * 1024));
        $nom = $this->nomFichier($salle, 'webp');
        $this->convertirPanorama((string) $televersement['tmp_name'], $nom);

        $ancien = $salle->getPanorama();
        if ($ancien !== '' && $ancien !== $nom && str_starts_with($ancien, 'salle-' . $salle->getId() . '-')) {
            $this->supprimerFichier($this->dossierPanoramas() . '/' . $ancien);
            $this->supprimerFichier($this->dossierPanoramas() . '/' . self::nomMobile($ancien));
        }

        return $nom;
    }

    public function convertirPanorama(string $chemin, string $nom): void
    {
        if (preg_match('/^[a-z0-9][a-z0-9._-]*\.webp$/i', $nom) !== 1) {
            throw new \DomainException('Nom de fichier de panorama invalide : ' . $nom);
        }
        $type = $this->typeMime($chemin);
        if (!in_array($type, self::TYPES_IMAGE, true)) {
            throw new \DomainException('Le panorama doit être une image JPEG, PNG ou WebP.');
        }
        $infos = @getimagesize($chemin);
        if ($infos === false) {
            throw new \DomainException('Image illisible.');
        }
        [$largeur, $hauteur] = $infos;
        $rapport = $hauteur > 0 ? $largeur / $hauteur : 0;
        if ($rapport < 1.96 || $rapport > 2.04) {
            throw new \DomainException(sprintf('Une photo 360° équirectangulaire a un rapport largeur/hauteur de 2:1 (reçu : %d x %d).', $largeur, $hauteur));
        }
        $this->exigerWebp();

        $ancienneLimite = ini_get('memory_limit');
        ini_set('memory_limit', '768M');
        try {
            $source = $this->ouvrirImage($chemin, $type);
            $dossier = $this->dossierPanoramas();
            $this->creerDossier($dossier);

            $largeurCible = min((int) Config::get('medias.panorama_largeur', 4096), $largeur);
            $this->ecrireWebp($source, $dossier . '/' . $nom, $largeurCible, intdiv($largeurCible, 2));
            $largeurMobile = min((int) Config::get('medias.panorama_mobile_largeur', 2048), $largeurCible);
            $this->ecrireWebp($source, $dossier . '/' . self::nomMobile($nom), $largeurMobile, intdiv($largeurMobile, 2));
            imagedestroy($source);
        } finally {
            ini_set('memory_limit', (string) $ancienneLimite);
        }
    }

    /**
     * @param array<string, mixed> $video
     * @param array<string, mixed>|null $sousTitres
     * @param array<string, mixed>|null $poster
     */
    public function enregistrerVideo(array $video, ?array $sousTitres, ?array $poster, Salle $salle): string
    {
        $this->controlerTeleversement($video, (int) Config::get('medias.video_max_octets', 8 * 1024 * 1024), 'La vidéo dépasse 8 Mo.');
        $type = $this->typeMime((string) $video['tmp_name']);
        if (!in_array($type, ['video/webm', 'audio/webm'], true)) {
            throw new \DomainException('La vidéo doit être au format WebM.');
        }
        if ($sousTitres === null && !$this->videoASousTitres($salle)) {
            throw new \DomainException('Les sous-titres WebVTT (.vtt) sont obligatoires pour chaque vidéo.');
        }
        $contenuVtt = null;
        if ($sousTitres !== null) {
            $this->controlerTeleversement($sousTitres, 512 * 1024);
            $contenuVtt = (string) file_get_contents((string) $sousTitres['tmp_name']);
            if (!str_starts_with(ltrim($contenuVtt, "\xEF\xBB\xBF"), 'WEBVTT')) {
                throw new \DomainException('Le fichier de sous-titres doit être au format WebVTT (il commence par « WEBVTT »).');
            }
        }

        $dossier = $this->dossierVideos();
        $this->creerDossier($dossier);
        $this->supprimerVideo($salle);
        $nom = $this->nomFichier($salle, 'webm');
        $base = pathinfo($nom, PATHINFO_FILENAME);
        $this->deplacer((string) $video['tmp_name'], $dossier . '/' . $nom);
        if ($contenuVtt !== null) {
            file_put_contents($dossier . '/' . $base . '.vtt', $contenuVtt);
        }
        if ($poster !== null) {
            $this->controlerTeleversement($poster, 10 * 1024 * 1024);
            $typePoster = $this->typeMime((string) $poster['tmp_name']);
            if (!in_array($typePoster, self::TYPES_IMAGE, true)) {
                throw new \DomainException('L’image d’aperçu doit être une image JPEG, PNG ou WebP.');
            }
            $this->exigerWebp();
            $image = $this->ouvrirImage((string) $poster['tmp_name'], $typePoster);
            $largeur = min(1280, imagesx($image));
            $this->ecrireWebp($image, $dossier . '/' . $base . '-poster.webp', $largeur, (int) round($largeur * imagesy($image) / max(1, imagesx($image))));
            imagedestroy($image);
        }

        return $nom;
    }

    public function supprimerVideo(Salle $salle): void
    {
        $fichier = $salle->getVideo();
        if ($fichier === null) {
            return;
        }
        $base = pathinfo($fichier, PATHINFO_FILENAME);
        foreach ([$fichier, $base . '.vtt', $base . '-poster.webp'] as $nom) {
            $this->supprimerFichier($this->dossierVideos() . '/' . $nom);
        }
    }

    public function supprimerMedias(Salle $salle): void
    {
        $this->supprimerVideo($salle);
        $panorama = $salle->getPanorama();
        if ($panorama !== '' && str_starts_with($panorama, 'salle-' . $salle->getId() . '-')) {
            $this->supprimerFichier($this->dossierPanoramas() . '/' . $panorama);
            $this->supprimerFichier($this->dossierPanoramas() . '/' . self::nomMobile($panorama));
        }
    }

    /** @param array<string, mixed> $televersement */
    private function controlerTeleversement(array $televersement, int $tailleMax, ?string $messageTaille = null): void
    {
        $erreur = (int) ($televersement['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($erreur === UPLOAD_ERR_INI_SIZE || $erreur === UPLOAD_ERR_FORM_SIZE) {
            throw new \DomainException($messageTaille ?? 'Fichier trop volumineux.');
        }
        if ($erreur !== UPLOAD_ERR_OK || empty($televersement['tmp_name']) || !is_file((string) $televersement['tmp_name'])) {
            throw new \DomainException('Le fichier n’a pas pu être reçu (erreur ' . $erreur . ').');
        }
        if ((int) filesize((string) $televersement['tmp_name']) > $tailleMax) {
            throw new \DomainException($messageTaille ?? sprintf('Fichier trop volumineux (%d Mo maximum).', intdiv($tailleMax, 1024 * 1024)));
        }
    }

    private function typeMime(string $chemin): string
    {
        $finfo = new \finfo(FILEINFO_MIME_TYPE);

        return (string) $finfo->file($chemin);
    }

    private function exigerWebp(): void
    {
        if (!function_exists('imagewebp') || !function_exists('imagecreatetruecolor')) {
            throw new \RuntimeException('L’extension PHP GD avec le support WebP est requise pour convertir les images.');
        }
    }

    private function ouvrirImage(string $chemin, string $type): \GdImage
    {
        $image = match ($type) {
            'image/jpeg' => @imagecreatefromjpeg($chemin),
            'image/png'  => @imagecreatefrompng($chemin),
            'image/webp' => @imagecreatefromwebp($chemin),
            default      => false,
        };
        if (!$image instanceof \GdImage) {
            throw new \DomainException('Impossible de lire cette image.');
        }

        return $image;
    }

    private function ecrireWebp(\GdImage $source, string $destination, int $largeur, int $hauteur): void
    {
        $cible = imagecreatetruecolor($largeur, $hauteur);
        imagecopyresampled($cible, $source, 0, 0, 0, 0, $largeur, $hauteur, imagesx($source), imagesy($source));
        if (!imagewebp($cible, $destination, (int) Config::get('medias.panorama_qualite', 78))) {
            imagedestroy($cible);
            throw new \RuntimeException('Écriture du fichier WebP impossible.');
        }
        imagedestroy($cible);
    }

    private function nomFichier(Salle $salle, string $extension): string
    {
        $base = strtolower(trim((string) preg_replace('/[^a-z0-9]+/i', '-', $this->sansAccents($salle->getNom())), '-'));

        return sprintf('salle-%d-%s-%s.%s', (int) $salle->getId(), substr($base, 0, 40), date('YmdHis'), $extension);
    }

    private function sansAccents(string $texte): string
    {
        $translit = function_exists('iconv') ? @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $texte) : false;

        return $translit === false ? $texte : $translit;
    }

    private function deplacer(string $source, string $destination): void
    {
        if (is_uploaded_file($source)) {
            if (!move_uploaded_file($source, $destination)) {
                throw new \RuntimeException('Enregistrement du fichier impossible.');
            }

            return;
        }
        if (PHP_SAPI === 'cli' && copy($source, $destination)) {
            return;
        }
        throw new \RuntimeException('Fichier non issu d’un téléversement.');
    }

    private function creerDossier(string $dossier): void
    {
        if (!is_dir($dossier) && !mkdir($dossier, 0775, true) && !is_dir($dossier)) {
            throw new \RuntimeException('Impossible de créer le dossier ' . $dossier);
        }
    }

    private function supprimerFichier(string $chemin): void
    {
        if (is_file($chemin)) {
            unlink($chemin);
        }
    }
}
