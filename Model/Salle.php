<?php

declare(strict_types=1);

namespace App\Model;

use App\Model\Enum\Departement;
use App\Model\Enum\TypeSalle;


class Salle
{
    /** Champs modifiables via modifier() (utilisé notamment par les demandes de modification). */
    public const CHAMPS_MODIFIABLES = [
        'nom', 'description', 'panorama', 'video', 'type', 'etage', 'departement',
        'accessible_pmr', 'video_description', 'plan_x', 'plan_y',
    ];

    private ?int $id;
    private string $nom;
    private string $description;
    private string $panorama;
    private TypeSalle $type;
    private ?string $video;
    private int $etage = 0;
    private Departement $departement = Departement::COMMUN;
    private bool $accessiblePmr = true;
    private ?string $videoDescription = null;
    private ?float $planX = null;
    private ?float $planY = null;

    public function __construct(
        ?int $id,
        string $nom,
        string $description,
        string $panorama = '',
        TypeSalle $type = TypeSalle::SALLE,
        ?string $video = null,
    ) {
        $this->id = $id;
        $this->nom = trim($nom);
        $this->description = trim($description);
        $this->panorama = trim($panorama);
        $this->type = $type;
        $this->video = $video === null || trim($video) === '' ? null : trim($video);
    }

    public function estCouloir(): bool
    {
        return $this->type === TypeSalle::COULOIR;
    }


    public function modifier(string $champ, mixed $v): void
    {
        match ($champ) {
            'nom'               => $this->setNom((string) $v),
            'description'       => $this->setDescription((string) $v),
            'panorama'          => $this->setPanorama((string) $v),
            'video'             => $this->setVideo($v === null ? null : (string) $v),
            'type'              => $this->setType($v instanceof TypeSalle ? $v : TypeSalle::from((string) $v)),
            'etage'             => $this->setEtage((int) $v),
            'departement'       => $this->setDepartement($v instanceof Departement ? $v : Departement::from((string) $v)),
            'accessible_pmr'    => $this->setAccessiblePmr(in_array($v, [true, 1, '1', 'on', 'true'], true)),
            'video_description' => $this->setVideoDescription($v === null ? null : (string) $v),
            'plan_x'            => $this->setPlanX($v === null || $v === '' ? null : (float) $v),
            'plan_y'            => $this->setPlanY($v === null || $v === '' ? null : (float) $v),
            default             => throw new \InvalidArgumentException(sprintf('Le champ « %s » ne peut pas être modifié.', $champ)),
        };
    }

    /**
     * @return array<string, string> 
     */
    public function valider(): array
    {
        $erreurs = [];
        $longueurNom = mb_strlen($this->nom);
        if ($longueurNom < 2 || $longueurNom > 120) {
            $erreurs['nom'] = 'Le nom doit contenir entre 2 et 120 caractères.';
        }
        if (mb_strlen($this->description) < 10) {
            $erreurs['description'] = 'La description textuelle est obligatoire (10 caractères minimum) : elle remplace la photo 360° pour les lecteurs d’écran.';
        }
        if ($this->video !== null && ($this->videoDescription === null || mb_strlen($this->videoDescription) < 10)) {
            $erreurs['video_description'] = 'Une vidéo doit être accompagnée d’une description texte (RG18).';
        }
        if ($this->etage < -2 || $this->etage > 9) {
            $erreurs['etage'] = 'Le niveau doit être compris entre -2 et 9.';
        }
        foreach (['plan_x' => $this->planX, 'plan_y' => $this->planY] as $champ => $valeur) {
            if ($valeur !== null && ($valeur < 0 || $valeur > 100)) {
                $erreurs[$champ] = 'La position sur le plan doit être comprise entre 0 et 100 %.';
            }
        }
        if ($this->panorama !== '' && !preg_match('/^[a-z0-9][a-z0-9._-]*\.webp$/i', $this->panorama)) {
            $erreurs['panorama'] = 'Le panorama doit être un fichier .webp au nom simple (lettres, chiffres, tirets).';
        }

        return $erreurs;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id'                => $this->id,
            'nom'               => $this->nom,
            'description'       => $this->description,
            'panorama'          => $this->panorama,
            'type'              => $this->type->value,
            'video'             => $this->video,
            'etage'             => $this->etage,
            'departement'       => $this->departement->value,
            'departement_libelle' => $this->departement->libelle(),
            'accessible_pmr'    => $this->accessiblePmr,
            'video_description' => $this->videoDescription,
            'plan_x'            => $this->planX,
            'plan_y'            => $this->planY,
            'est_couloir'       => $this->estCouloir(),
        ];
    }

    /** @param array<string, mixed> $ligne */
    public static function depuisLigne(array $ligne): self
    {
        $salle = new self(
            (int) $ligne['id'],
            (string) $ligne['nom'],
            (string) $ligne['description'],
            (string) $ligne['panorama'],
            TypeSalle::from((string) $ligne['type']),
            $ligne['video'] !== null ? (string) $ligne['video'] : null,
        );
        $salle->etage = (int) $ligne['etage'];
        $salle->departement = Departement::from((string) $ligne['departement']);
        $salle->accessiblePmr = (bool) $ligne['accessible_pmr'];
        $salle->videoDescription = $ligne['video_description'] !== null ? (string) $ligne['video_description'] : null;
        $salle->planX = $ligne['plan_x'] !== null ? (float) $ligne['plan_x'] : null;
        $salle->planY = $ligne['plan_y'] !== null ? (float) $ligne['plan_y'] : null;

        return $salle;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function setId(?int $id): void
    {
        $this->id = $id;
    }

    public function getNom(): string
    {
        return $this->nom;
    }

    public function setNom(string $nom): void
    {
        $this->nom = trim($nom);
    }

    public function getDescription(): string
    {
        return $this->description;
    }

    public function setDescription(string $description): void
    {
        $this->description = trim($description);
    }

    public function getPanorama(): string
    {
        return $this->panorama;
    }

    public function setPanorama(string $panorama): void
    {
        $this->panorama = trim($panorama);
    }

    public function getType(): TypeSalle
    {
        return $this->type;
    }

    public function setType(TypeSalle $type): void
    {
        $this->type = $type;
    }

    public function getVideo(): ?string
    {
        return $this->video;
    }

    public function setVideo(?string $video): void
    {
        $this->video = $video === null || trim($video) === '' ? null : trim($video);
    }

    public function getEtage(): int
    {
        return $this->etage;
    }

    public function setEtage(int $etage): void
    {
        $this->etage = $etage;
    }

    public function getDepartement(): Departement
    {
        return $this->departement;
    }

    public function setDepartement(Departement $departement): void
    {
        $this->departement = $departement;
    }

    public function isAccessiblePmr(): bool
    {
        return $this->accessiblePmr;
    }

    public function setAccessiblePmr(bool $accessiblePmr): void
    {
        $this->accessiblePmr = $accessiblePmr;
    }

    public function getVideoDescription(): ?string
    {
        return $this->videoDescription;
    }

    public function setVideoDescription(?string $videoDescription): void
    {
        $this->videoDescription = $videoDescription === null || trim($videoDescription) === '' ? null : trim($videoDescription);
    }

    public function getPlanX(): ?float
    {
        return $this->planX;
    }

    public function setPlanX(?float $planX): void
    {
        $this->planX = $planX === null ? null : round($planX, 2);
    }

    public function getPlanY(): ?float
    {
        return $this->planY;
    }

    public function setPlanY(?float $planY): void
    {
        $this->planY = $planY === null ? null : round($planY, 2);
    }
}
