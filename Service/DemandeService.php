<?php

declare(strict_types=1);

namespace App\Service;

use App\Core\Config;
use App\Core\HttpException;
use App\Model\Administrateur;
use App\Model\Commentaire;
use App\Model\DemandeModification;
use App\Model\Enum\EtatDemande;
use App\Model\PointInfo;
use App\Repository\DemandeModificationRepository;
use App\Repository\PointInfoRepository;
use App\Repository\SalleRepository;

final class DemandeService
{
    private const CLE_SESSION = '_annulation_demandes';

    private DemandeModificationRepository $demandes;
    private SalleRepository $salles;
    private PointInfoRepository $points;
    private ControleContenu $controle;

    public function __construct(
        ?DemandeModificationRepository $demandes = null,
        ?SalleRepository $salles = null,
        ?PointInfoRepository $points = null,
        ?ControleContenu $controle = null,
    ) {
        $this->demandes = $demandes ?? new DemandeModificationRepository();
        $this->salles = $salles ?? new SalleRepository();
        $this->points = $points ?? new PointInfoRepository();
        $this->controle = $controle ?? new ControleContenu();
    }

    public function charger(int $id): DemandeModification
    {
        $demande = $this->demandes->trouver($id);
        if ($demande === null) {
            throw HttpException::introuvable('Demande introuvable.');
        }

        return $demande;
    }

    public function valeurActuelle(DemandeModification $demande): ?string
    {
        $salle = $this->salles->trouver($demande->getIdSalle());

        return match ($demande->getChamp()) {
            'nom'               => $salle?->getNom(),
            'description'       => $salle?->getDescription(),
            'video_description' => $salle?->getVideoDescription(),
            default             => null,
        };
    }

    /** @return list<array{libelle: string, statut: string, detail: string}> */
    public function controles(DemandeModification $demande): array
    {
        $point = $demande->pointInfo();
        if ($point !== null) {
            return $this->controle->pointInfo($point, $this->points->positions($demande->getIdSalle()));
        }

        return $this->controle->texte($demande->getValeurProposee(), 2, 2000);
    }

    public function accepter(int $id, Administrateur $admin, string $valeurRetenue): DemandeModification
    {
        $demande = $this->charger($id);
        if ($demande->getEtat() === EtatDemande::EN_ATTENTE) {
            $erreur = DemandeModification::controlerValeur($demande->getChamp(), Commentaire::normaliserTexte($valeurRetenue));
            if ($erreur !== null) {
                throw HttpException::validation(['valeur_retenue' => $demande->getChamp() === 'point_info'
                    ? 'Point d’information incomplet : titre de 2 à 120 caractères, texte de 5 à 500 caractères et position sur la vue 360°.'
                    : $erreur]);
            }
        }

        $trace = ['champ' => $demande->getChamp(), 'avant' => $this->valeurActuelle($demande), 'point' => null];
        $resultat = $this->demandes->transaction(function () use ($demande, $admin, $valeurRetenue, &$trace): DemandeModification {
            try {
                $demande->accepter($admin, $valeurRetenue);
            } catch (\DomainException $e) {
                throw new HttpException(409, $e->getMessage());
            }
            $salle = $this->salles->trouver($demande->getIdSalle());
            if ($salle === null) {
                throw HttpException::introuvable('Le lieu concerné n’existe plus.');
            }
            if ($demande->getChamp() === 'point_info') {
                $point = $demande->pointInfo(true);
                if ($point === null) {
                    throw HttpException::validation(['valeur_retenue' => 'Point d’information invalide.']);
                }
                $cree = $this->points->enregistrer(new PointInfo(null, (int) $salle->getId(), $point['titre'], $point['contenu'], $point['yaw'], $point['pitch']));
                $trace['point'] = $cree->getId();
            } else {
                $salle->modifier($demande->getChamp(), (string) $demande->getValeurRetenue());
                $erreurs = $salle->valider();
                if ($erreurs !== []) {
                    throw HttpException::validation($erreurs);
                }
                $this->salles->enregistrer($salle);
            }

            return $this->demandes->enregistrer($demande);
        });
        $this->memoriser((int) $resultat->getId(), $trace);

        return $resultat;
    }

    public function refuser(int $id, Administrateur $admin, string $motif, string $message = ''): DemandeModification
    {
        $motif = trim($motif);
        if (!in_array($motif, ModerationService::MOTIFS, true)) {
            throw HttpException::validation(['motif' => 'Choisissez un motif de refus.']);
        }
        $message = trim(Commentaire::normaliserTexte($message));
        $demande = $this->charger($id);
        $demande->setMotif($message === '' ? $motif : $motif . ' — ' . mb_substr($message, 0, 400));
        try {
            $demande->refuser($admin);
        } catch (\DomainException $e) {
            throw new HttpException(409, $e->getMessage());
        }
        $resultat = $this->demandes->enregistrer($demande);
        $this->memoriser((int) $resultat->getId(), ['champ' => $demande->getChamp(), 'avant' => null, 'point' => null]);

        return $resultat;
    }

    /**
     * @throws HttpException
     */
    public function annuler(int $id): DemandeModification
    {
        $demande = $this->charger($id);
        $trace = $this->traces()[$id] ?? null;
        if ($trace === null) {
            throw new HttpException(409, 'Cette décision ne peut plus être annulée.');
        }
        $delai = (int) Config::get('visite.delai_annulation', 15);
        $resultat = $this->demandes->transaction(function () use ($demande, $trace, $delai): DemandeModification {
            $acceptee = $demande->getEtat() === EtatDemande::ACCEPTEE;
            try {
                $demande->annulerTraitement($delai);
            } catch (\DomainException $e) {
                throw new HttpException(409, $e->getMessage());
            }
            if ($acceptee && $trace['point'] !== null) {
                $this->points->supprimer((int) $trace['point']);
            } elseif ($acceptee && $trace['champ'] !== 'point_info') {
                $salle = $this->salles->trouver($demande->getIdSalle());
                if ($salle !== null) {
                    $salle->modifier((string) $trace['champ'], $trace['avant']);
                    $this->salles->enregistrer($salle);
                }
            }

            return $this->demandes->enregistrer($demande);
        });
        $traces = $this->traces();
        unset($traces[$id]);
        $_SESSION[self::CLE_SESSION] = $traces;

        return $resultat;
    }

    /** @param array{champ: string, avant: string|null, point: int|null} $trace */
    private function memoriser(int $id, array $trace): void
    {
        $traces = $this->traces();
        $traces[$id] = $trace + ['jusqua' => time() + (int) Config::get('visite.delai_annulation', 15)];
        $_SESSION[self::CLE_SESSION] = $traces;
    }

    /**
     * @return array<int, array{champ: string, avant: string|null, point: int|null, jusqua: int}>
     */
    private function traces(): array
    {
        $traces = $_SESSION[self::CLE_SESSION] ?? [];
        if (!is_array($traces)) {
            return [];
        }

        return array_filter($traces, static fn (mixed $t): bool => is_array($t) && (int) ($t['jusqua'] ?? 0) >= time());
    }
}
