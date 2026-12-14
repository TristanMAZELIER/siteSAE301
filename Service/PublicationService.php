<?php

declare(strict_types=1);

namespace App\Service;

use App\Core\Config;
use App\Core\HttpException;
use App\Model\Administrateur;
use App\Model\EtapeParcours;
use App\Model\Enum\PrioriteEtape;
use App\Model\Formation;
use App\Model\Salle;
use App\Repository\EtapeParcoursRepository;
use App\Repository\FormationRepository;
use App\Repository\SalleRepository;


final class PublicationService
{
    private FormationRepository $formations;
    private EtapeParcoursRepository $etapes;
    private SalleRepository $salles;
    private MediaService $medias;

    public function __construct(
        ?FormationRepository $formations = null,
        ?EtapeParcoursRepository $etapes = null,
        ?SalleRepository $salles = null,
        ?MediaService $medias = null,
    ) {
        $this->formations = $formations ?? new FormationRepository();
        $this->etapes = $etapes ?? new EtapeParcoursRepository();
        $this->salles = $salles ?? new SalleRepository();
        $this->medias = $medias ?? new MediaService();
    }

    /**
     * @return array<string, mixed>
     */
    public function etat(Formation $formation): array
    {
        $brouillon = $formation->getBrouillon() !== null ? json_decode((string) $formation->getBrouillon(), true) : null;
        $publiees = array_map(static fn (EtapeParcours $e): array => $e->toArray(), $formation->getEtapes());
        $etapes = is_array($brouillon) && isset($brouillon['etapes']) && is_array($brouillon['etapes']) ? $brouillon['etapes'] : $publiees;

        return [
            'formation'    => $formation->toArray(false),
            'brouillon'    => is_array($brouillon),
            'maj_le'       => is_array($brouillon) ? ($brouillon['maj_le'] ?? null) : null,
            'par'          => is_array($brouillon) ? ($brouillon['par'] ?? null) : null,
            'etapes'       => array_values($etapes),
            'publiees'     => $publiees,
            'verification' => $this->verifier($etapes),
            'apercu'       => $this->apercu($etapes),
        ];
    }

    /**
     * @param list<array<string, mixed>> $etapes
     * @return array<string, mixed>
     */
    public function enregistrerBrouillon(Formation $formation, array $etapes, Administrateur $admin): array
    {
        $normalisees = $this->normaliser($etapes);
        $json = json_encode([
            'maj_le' => (new \DateTimeImmutable())->format(\DateTimeInterface::ATOM),
            'par'    => $admin->getLogin(),
            'etapes' => $normalisees,
        ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $this->formations->enregistrerBrouillon((int) $formation->getId(), $json);
        $formation->setBrouillon($json);

        return $this->etat($formation);
    }

    public function abandonnerBrouillon(Formation $formation): void
    {
        $this->formations->enregistrerBrouillon((int) $formation->getId(), null);
        $formation->setBrouillon(null);
    }

    /**
     * @return array<string, mixed> vérification et résultat
     */
    public function publier(Formation $formation): array
    {
        $etat = $this->etat($formation);
        $verification = $etat['verification'];
        if ($verification['bloquants'] !== []) {
            return ['ok' => false, 'verification' => $verification];
        }
        $etapes = [];
        foreach ($this->normaliser($etat['etapes']) as $i => $etape) {
            $etapes[] = new EtapeParcours(
                (int) $formation->getId(),
                (int) $etape['id_salle'],
                $i + 1,
                (string) $etape['texte_guide'],
                PrioriteEtape::from((string) $etape['priorite']),
                (int) $etape['duree'],
            );
        }
        $this->etapes->remplacerParcours((int) $formation->getId(), $etapes);
        $this->abandonnerBrouillon($formation);

        return ['ok' => true, 'verification' => $verification, 'nb_etapes' => count($etapes)];
    }

    /**
     * @param list<array<string, mixed>> $etapes
     * @return array{bloquants: list<array<string, mixed>>, avertissements: list<array<string, mixed>>}
     */
    public function verifier(array $etapes): array
    {
        $bloquants = [];
        $avertissements = [];
        if ($etapes === []) {
            $bloquants[] = ['message' => 'Le parcours ne contient aucune étape.', 'id_salle' => null];
        }
        $ids = array_map(static fn (array $e): int => (int) ($e['id_salle'] ?? 0), $etapes);
        $salles = $this->salles->parIds(array_values(array_filter($ids)));
        foreach ($etapes as $i => $etape) {
            $id = (int) ($etape['id_salle'] ?? 0);
            $salle = $salles[$id] ?? null;
            $numero = $i + 1;
            if ($salle === null) {
                $bloquants[] = ['message' => sprintf('Étape %d : le lieu n’existe plus.', $numero), 'id_salle' => null];
                continue;
            }
            $nom = $salle->getNom();
            if (mb_strlen(trim((string) ($etape['texte_guide'] ?? ''))) < 5) {
                $bloquants[] = $this->probleme($salle, sprintf('Étape %d « %s » : le texte guide est vide ou trop court (5 caractères au moins).', $numero, $nom), 'etape');
            }
            if ($salle->getPanorama() === '') {
                $bloquants[] = $this->probleme($salle, sprintf('« %s » ne possède pas encore de photographie à 360°.', $nom));
            } elseif (!$this->medias->panorama($salle)['disponible']) {
                $avertissements[] = $this->probleme($salle, sprintf('« %s » : le fichier %s n’est pas encore déposé, un visuel provisoire sera affiché.', $nom, $salle->getPanorama()));
            }
            if (mb_strlen($salle->getDescription()) < 10) {
                $bloquants[] = $this->probleme($salle, sprintf('« %s » n’a pas de description texte (RG18).', $nom), 'informations');
            }
            if ($salle->getVideo() !== null) {
                if ($salle->getVideoDescription() === null) {
                    $bloquants[] = $this->probleme($salle, sprintf('La vidéo de « %s » n’a pas de description texte (RG18).', $nom), 'informations');
                }
                if (!$this->medias->videoASousTitres($salle)) {
                    $bloquants[] = $this->probleme($salle, sprintf('La vidéo de « %s » n’a pas de sous-titres (RG18).', $nom));
                }
            }
            if (!$salle->isAccessiblePmr()) {
                $avertissements[] = $this->probleme($salle, sprintf('« %s » n’est pas accessible : l’étape sera retirée du parcours PMR (RG03).', $nom), 'informations');
            }
        }

        return ['bloquants' => $bloquants, 'avertissements' => $avertissements];
    }

    /**
     * @param list<array<string, mixed>> $etapes
     * @return array<string, array{nb_etapes: int, duree: int}>
     */
    public function apercu(array $etapes): array
    {
        $objets = [];
        foreach ($this->normaliser($etapes, false) as $i => $etape) {
            $objets[] = new EtapeParcours(0, (int) $etape['id_salle'], $i + 1, (string) $etape['texte_guide'], PrioriteEtape::from((string) $etape['priorite']), (int) $etape['duree']);
        }
        $salles = $this->salles->parIds(array_map(static fn (EtapeParcours $e): int => $e->getIdSalle(), $objets));
        $resultat = [];
        foreach (['libre' => null, 'express_10' => (int) Config::get('visite.budgets.express_10', 600), 'express_5' => (int) Config::get('visite.budgets.express_5', 300)] as $cle => $budget) {
            $selection = ParcoursService::selectionner($objets, $salles, $budget, false);
            $resultat[$cle] = [
                'nb_etapes' => count($selection['retenues']),
                'duree'     => array_sum(array_map(static fn (EtapeParcours $e): int => $e->getDuree(), $selection['retenues'])),
            ];
        }

        return $resultat;
    }

    /**
     * @param list<array<string, mixed>> $etapes
     * @return list<array{id_salle: int, texte_guide: string, priorite: string, duree: int}>
     */
    private function normaliser(array $etapes, bool $strict = true): array
    {
        $resultat = [];
        $vus = [];
        $erreurs = [];
        foreach (array_values($etapes) as $i => $etape) {
            if (!is_array($etape)) {
                continue;
            }
            $id = (int) ($etape['id_salle'] ?? 0);
            if ($id <= 0 || isset($vus[$id])) {
                if ($strict) {
                    $erreurs['etapes'] = sprintf('Étape %d : lieu absent ou présent deux fois (RG02).', $i + 1);
                }
                continue;
            }
            $vus[$id] = true;
            $priorite = PrioriteEtape::tryFrom((string) ($etape['priorite'] ?? '')) ?? PrioriteEtape::ESSENTIELLE;
            $resultat[] = [
                'id_salle'    => $id,
                'texte_guide' => mb_substr(trim((string) ($etape['texte_guide'] ?? '')), 0, 2000),
                'priorite'    => $priorite->value,
                'duree'       => max(10, min(1800, (int) ($etape['duree'] ?? 60))),
            ];
        }
        if ($strict && $resultat !== []) {
            $existantes = $this->salles->parIds(array_column($resultat, 'id_salle'));
            foreach ($resultat as $i => $etape) {
                if (!isset($existantes[$etape['id_salle']])) {
                    $erreurs['etapes'] = sprintf('Étape %d : lieu introuvable.', $i + 1);
                }
            }
        }
        if ($erreurs !== []) {
            throw HttpException::validation($erreurs);
        }

        return $resultat;
    }

    /** @return array<string, mixed> */
    /**
     * @param string $cible
     * @return array{message: string, id_salle: int|null, nom: string, cible: string}
     */
    private function probleme(Salle $salle, string $message, string $cible = 'medias'): array
    {
        return ['message' => $message, 'id_salle' => $salle->getId(), 'nom' => $salle->getNom(), 'cible' => $cible];
    }
}
