<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Controller\Api\Admin\LienAdminApiController;
use App\Controller\Api\Admin\MediaAdminApiController;
use App\Controller\Api\Admin\PlanAdminApiController;
use App\Controller\Api\Admin\PointInfoAdminApiController;
use App\Controller\Api\Admin\SalleAdminApiController;
use App\Core\Config;
use App\Core\Flash;
use App\Core\HttpException;
use App\Core\Response;
use App\Model\Enum\Departement;
use App\Model\Enum\TypeSalle;
use App\Model\Salle;
use App\Repository\SalleRepository;
use App\Service\LieuService;
use App\Service\MediaService;


final class LieuController extends AdminController
{
    public const ETATS_PHOTO = [
        'disponible' => 'Photo 360° en ligne',
        'a_venir'    => 'Fichier à déposer (visuel provisoire)',
        'manquante'  => 'Aucune photo 360° (bloque la publication)',
    ];

    public function index(): Response
    {
        if ($this->requete->estPost()) {
            $this->exigerCsrf();
            if ($this->requete->texte('action') !== 'supprimer') {
                throw new HttpException(400, 'Action inconnue.');
            }
            $resultat = $this->appelerApi(SalleAdminApiController::class, 'DELETE', ['id' => (int) $this->requete->entier('id', 0)]);

            return $this->conclure($resultat, 'admin/lieux.php' . $this->requeteFiltres());
        }

        $filtres = $this->filtres();
        $salles = new SalleRepository();
        $medias = new MediaService();
        $compteurs = $salles->compteurs();
        $lignes = [];
        foreach ($salles->tous([
            'etage'       => $filtres['etage'],
            'departement' => $filtres['departement'],
            'type'        => $filtres['type'],
            'recherche'   => $filtres['recherche'],
        ]) as $salle) {
            $photo = self::etatPhoto($salle, $medias);
            if ($filtres['photo'] !== null && $photo !== $filtres['photo']) {
                continue;
            }
            $lignes[] = [
                'salle'     => $salle,
                'photo'     => $photo,
                'compteurs' => $compteurs[(int) $salle->getId()] ?? ['liens' => 0, 'points' => 0, 'parcours' => 0, 'en_attente' => 0],
            ];
        }

        return $this->rendre('admin/lieux', [
            'page'         => 'lieux',
            'titre'        => self::titre('Lieux et étapes'),
            'fil'          => [['libelle' => 'Lieux et étapes']],
            'lignes'       => $lignes,
            'total'        => $salles->compter(),
            'filtres'      => $filtres,
            'filtre_actif' => array_filter($filtres, static fn ($v): bool => $v !== null) !== [],
            'niveaux'      => (array) Config::get('niveaux', []),
            'departements' => Departement::cases(),
            'types'        => TypeSalle::cases(),
            'etats_photo'  => self::ETATS_PHOTO,
            'requete'      => $this->requeteFiltres(),
            'styles'       => ['admin.css'],
            'scripts'      => ['admin/admin.js'],
        ]);
    }

    public function editer(): Response
    {
        $salles = new SalleRepository();
        $id = $this->requete->entier('id');
        $salle = $id !== null ? ($salles->trouver($id) ?? throw HttpException::introuvable('Ce lieu n’existe pas ou a été supprimé.')) : null;

        if ($this->requete->estPost()) {
            $this->exigerCsrf();

            return $this->traiter($salle);
        }

        $formulaire = Flash::formulaire('lieu');
        $formulairePanorama = Flash::formulaire('lieu-panorama');
        $formulaireVideo = Flash::formulaire('lieu-video');
        $detail = $salle !== null ? SalleAdminApiController::detail($salle, $salles) : null;
        $autres = array_values(array_filter($salles->tous(), static fn (Salle $s): bool => $s->getId() !== $salle?->getId()));
        $niveaux = LieuService::niveaux();

        return $this->rendre('admin/lieu', [
            'page'          => 'lieux',
            'titre'         => self::titre($salle !== null ? 'Modifier « ' . $salle->getNom() . ' »' : 'Nouveau lieu'),
            'fil'           => [['libelle' => 'Lieux et étapes', 'url' => 'admin/lieux.php'], ['libelle' => $salle?->getNom() ?? 'Nouveau lieu']],
            'salle'         => $salle,
            'detail'        => $detail,
            'photo'         => $salle !== null ? self::etatPhoto($salle, new MediaService()) : 'manquante',
            'valeurs'       => $formulaire['valeurs'],
            'erreurs'       => $formulaire['erreurs'],
            'erreurs_panorama' => $formulairePanorama['erreurs'],
            'erreurs_video' => $formulaireVideo['erreurs'],
            'valeurs_video' => $formulaireVideo['valeurs'],
            'autres'        => $autres,
            'niveaux'       => (array) Config::get('niveaux', []),
            'plans'         => $niveaux,
            'departements'  => Departement::cases(),
            'types'         => TypeSalle::cases(),
            'video_max'     => (int) Config::get('medias.video_max_octets', 8 * 1024 * 1024),
            'image_max'     => (int) Config::get('medias.image_max_octets', 40 * 1024 * 1024),
            'styles'        => ['admin.css', 'viewer.css'],
            'scripts'       => ['admin/lieu.js'],
            'donnees_js'    => $detail === null ? null : [
                'lieu'    => $detail,
                'niveaux' => $niveaux,
                'lieux'   => array_map(static fn (Salle $s): array => [
                    'id' => $s->getId(), 'nom' => $s->getNom(), 'etage' => $s->getEtage(), 'departement' => $s->getDepartement()->value,
                ], $autres),
                'urls'    => ['api' => url('api/admin/'), 'visite' => url('visite.php')],
            ],
        ]);
    }

    private function traiter(?Salle $salle): Response
    {
        $action = $this->requete->texte('action');
        if ($action === 'enregistrer') {
            return $this->enregistrer($salle);
        }
        if ($salle === null) {
            throw new HttpException(400, 'Enregistrez d’abord le lieu.');
        }
        $id = (int) $salle->getId();
        $chemin = 'admin/lieu.php?id=' . $id;
        $angles = fn (): array => [
            'yaw'   => self::radians($this->requete->param('yaw')),
            'pitch' => self::radians($this->requete->param('pitch')),
        ];

        switch ($action) {
            case 'panorama':
                $resultat = $this->appelerApi(MediaAdminApiController::class, 'POST', [], ['id_salle' => $id, 'type' => 'panorama'], array_filter([
                    'fichier' => $this->requete->fichier('fichier'),
                ]));

                return $this->conclure($resultat, $chemin . '#medias', null, 'lieu-panorama');
            case 'video':
                $valeursVideo = ['video_description' => (string) $this->requete->input('video_description', '')];
                $resultat = $this->appelerApi(MediaAdminApiController::class, 'POST', [], [
                    'id_salle' => $id,
                    'type'     => 'video',
                ] + $valeursVideo, array_filter([
                    'fichier'     => $this->requete->fichier('fichier'),
                    'sous_titres' => $this->requete->fichier('sous_titres'),
                    'poster'      => $this->requete->fichier('poster'),
                ]));

                return $this->conclure($resultat, $chemin . '#medias', null, 'lieu-video', $valeursVideo);
            case 'supprimer_video':
                return $this->conclure($this->appelerApi(MediaAdminApiController::class, 'DELETE', ['id_salle' => $id, 'type' => 'video']), $chemin . '#medias');
            case 'lien_ajouter':
                $resultat = $this->appelerApi(LienAdminApiController::class, 'POST', [], [
                    'id_depart'  => $id,
                    'id_arrivee' => (int) $this->requete->entier('id_arrivee', 0),
                    'retour'     => $this->requete->booleen('retour'),
                ] + $angles());

                return $this->conclure($resultat, $chemin . '#liens', 'Flèche de déplacement ajoutée.');
            case 'lien_modifier':
                $resultat = $this->appelerApi(LienAdminApiController::class, 'PUT', ['id' => (int) $this->requete->entier('lien', 0)], $angles() + array_filter([
                    'id_arrivee' => $this->requete->entier('id_arrivee'),
                ], static fn ($v): bool => $v !== null));

                return $this->conclure($resultat, $chemin . '#liens', 'Flèche de déplacement mise à jour.');
            case 'lien_supprimer':
                $resultat = $this->appelerApi(LienAdminApiController::class, 'DELETE', [
                    'id'     => (int) $this->requete->entier('lien', 0),
                    'retour' => $this->requete->booleen('retour') ? '1' : '0',
                ]);

                return $this->conclure($resultat, $chemin . '#liens');
            case 'point_ajouter':
                $resultat = $this->appelerApi(PointInfoAdminApiController::class, 'POST', [], [
                    'id_salle' => $id,
                    'titre'    => $this->requete->texte('titre'),
                    'contenu'  => (string) $this->requete->input('contenu', ''),
                ] + $angles());

                return $this->conclure($resultat, $chemin . '#points', 'Point d’information ajouté.');
            case 'point_modifier':
                $resultat = $this->appelerApi(PointInfoAdminApiController::class, 'PUT', ['id' => (int) $this->requete->entier('point', 0)], [
                    'titre'   => $this->requete->texte('titre'),
                    'contenu' => (string) $this->requete->input('contenu', ''),
                ] + $angles());

                return $this->conclure($resultat, $chemin . '#points', 'Point d’information mis à jour.');
            case 'point_supprimer':
                return $this->conclure($this->appelerApi(PointInfoAdminApiController::class, 'DELETE', ['id' => (int) $this->requete->entier('point', 0)]), $chemin . '#points');
            case 'position':
                $corps = $this->requete->booleen('retirer')
                    ? ['id_salle' => $id, 'retirer' => '1']
                    : ['id_salle' => $id, 'plan_x' => $this->requete->param('plan_x'), 'plan_y' => $this->requete->param('plan_y')];

                return $this->conclure($this->appelerApi(PlanAdminApiController::class, 'POST', [], $corps), $chemin . '#position');
            case 'supprimer':
                $resultat = $this->appelerApi(SalleAdminApiController::class, 'DELETE', ['id' => $id]);

                return $this->conclure($resultat, $resultat['ok'] ? 'admin/lieux.php' : $chemin . '#suppression');
            default:
                throw new HttpException(400, 'Action inconnue.');
        }
    }

    private function enregistrer(?Salle $salle): Response
    {
        $valeurs = [
            'nom'               => $this->requete->texte('nom'),
            'type'              => $this->requete->texte('type'),
            'departement'       => $this->requete->texte('departement'),
            'etage'             => (string) $this->requete->entier('etage', 0),
            'accessible_pmr'    => $this->requete->booleen('accessible_pmr') ? '1' : '0',
            'description'       => trim((string) $this->requete->input('description', '')),
            'video_description' => trim((string) $this->requete->input('video_description', '')),
            'panorama'          => $this->requete->texte('panorama'),
        ];
        if ($this->requete->input('video_description') === null) {
            unset($valeurs['video_description']);
        }
        $resultat = $salle === null
            ? $this->appelerApi(SalleAdminApiController::class, 'POST', [], $valeurs)
            : $this->appelerApi(SalleAdminApiController::class, 'PUT', ['id' => $salle->getId()], $valeurs);

        if (!$resultat['ok']) {
            return $this->conclure($resultat, 'admin/lieu.php' . ($salle !== null ? '?id=' . $salle->getId() : '') . '#informations', null, 'lieu', $valeurs);
        }
        $id = (int) ($resultat['donnees']['salle']['id'] ?? 0);
        Flash::ajouter('succes', $salle === null
            ? 'Lieu créé. Ajoutez maintenant sa photo 360°, ses flèches de déplacement et sa position sur le plan.'
            : 'Informations du lieu enregistrées.');

        return $this->rediriger('admin/lieu.php?id=' . $id . ($salle === null ? '#medias' : '#informations'));
    }

    /** @return array{etage: int|null, departement: string|null, type: string|null, photo: string|null, recherche: string|null} */
    private function filtres(): array
    {
        $etage = $this->requete->entier('etage');
        $departement = Departement::tryFrom($this->requete->texte('departement'));
        $type = TypeSalle::tryFrom($this->requete->texte('type'));
        $photo = $this->requete->texte('photo');
        $recherche = mb_substr($this->requete->texte('recherche'), 0, 60);

        return [
            'etage'       => $etage !== null && array_key_exists($etage, (array) Config::get('niveaux', [])) ? $etage : null,
            'departement' => $departement?->value,
            'type'        => $type?->value,
            'photo'       => array_key_exists($photo, self::ETATS_PHOTO) ? $photo : null,
            'recherche'   => $recherche !== '' ? $recherche : null,
        ];
    }

    private function requeteFiltres(): string
    {
        $filtres = array_filter($this->filtres(), static fn ($v): bool => $v !== null);

        return $filtres !== [] ? '?' . http_build_query($filtres) : '';
    }

    public static function etatPhoto(Salle $salle, MediaService $medias): string
    {
        if ($salle->getPanorama() === '') {
            return 'manquante';
        }

        return $medias->panorama($salle)['disponible'] ? 'disponible' : 'a_venir';
    }
}
