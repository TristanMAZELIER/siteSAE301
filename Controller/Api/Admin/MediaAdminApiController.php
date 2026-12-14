<?php

declare(strict_types=1);

namespace App\Controller\Api\Admin;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Model\Administrateur;
use App\Repository\SalleRepository;
use App\Service\MediaService;


final class MediaAdminApiController extends AdminApiController
{
    protected function executer(Request $requete, Administrateur $admin): Response
    {
        $salles = new SalleRepository();
        $salle = $salles->trouver((int) $requete->entier('id_salle', 0)) ?? throw HttpException::introuvable('Lieu introuvable.');
        $medias = new MediaService();
        $type = $requete->texte('type');

        if ($requete->methode() === 'DELETE' && $type === 'video') {
            $medias->supprimerVideo($salle);
            $salle->setVideo(null);
            $salle->setVideoDescription(null);
            $salles->enregistrer($salle);

            return self::ok(['message' => 'Vidéo supprimée.', 'video' => null]);
        }
        if ($requete->methode() !== 'POST') {
            throw self::methodeNonAutorisee();
        }
        $fichier = $requete->fichier('fichier');
        if ($type === 'panorama') {
            if ($fichier === null) {
                throw HttpException::validation(['fichier' => 'Choisissez une photo 360° équirectangulaire.']);
            }
            $salle->setPanorama($this->convertir(static fn (): string => $medias->enregistrerPanorama($fichier, $salle)));
            $salles->enregistrer($salle);

            return self::ok(['message' => 'Photo 360° enregistrée (versions ordinateur et mobile).', 'panorama' => $medias->panorama($salle)]);
        }
        if ($type === 'video') {
            $description = $requete->texte('video_description');
            if (mb_strlen($description) < 10) {
                throw HttpException::validation(['video_description' => 'La description texte de la vidéo est obligatoire.']);
            }
            if ($fichier === null) {
                throw HttpException::validation(['fichier' => 'Choisissez une vidéo WebM.']);
            }
            $nom = $this->convertir(static fn (): string => $medias->enregistrerVideo($fichier, $requete->fichier('sous_titres'), $requete->fichier('poster'), $salle));
            $salle->setVideo($nom);
            $salle->setVideoDescription($description);
            $salles->enregistrer($salle);

            return self::ok(['message' => 'Vidéo enregistrée.', 'video' => $medias->video($salle)]);
        }
        throw HttpException::validation(['type' => 'Type de média inconnu.']);
    }

    private function convertir(callable $operation): string
    {
        try {
            return $operation();
        } catch (\DomainException $e) {
            throw HttpException::validation(['fichier' => $e->getMessage()]);
        }
    }
}
