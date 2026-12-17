<?php
/**
 * Dialogue de refus (contributions et demandes) : le motif est obligatoire, la précision facultative.
 * Sans JavaScript, chaque élément de la file garde son propre formulaire de refus dépliable.
 *
 * @var list<string> $motifs
 * @var string       $objet  « la contribution » ou « la demande »
 */
?>
<dialog class="dialogue" id="dialogue-refus" aria-labelledby="titre-refus" aria-describedby="description-refus">
    <form class="formulaire" method="post" novalidate data-formulaire-refus>
        <div class="dialogue__entete">
            <h2 id="titre-refus"><?= icone('fermer') ?>Refuser <?= e($objet) ?></h2>
            <button type="button" class="bouton-icone" data-fermer-dialogue><?= icone('fermer') ?><span class="visuellement-cache">Fermer sans refuser</span></button>
        </div>
        <div class="dialogue__corps">
            <p class="dialogue__extrait" id="description-refus" data-refus-extrait></p>
            <div class="champ">
                <label class="champ__label" for="refus-motif">Motif du refus <span class="champ__obligatoire">(obligatoire)</span></label>
                <select class="champ__entree" id="refus-motif" name="motif" required>
                    <option value="">Choisir un motif…</option>
<?php foreach ($motifs as $motif): ?>
                    <option value="<?= e($motif) ?>"><?= e($motif) ?></option>
<?php endforeach; ?>
                </select>
            </div>
            <div class="champ">
                <label class="champ__label" for="refus-message">Précision pour l’auteur <span class="champ__facultatif">(facultatif)</span></label>
                <textarea class="champ__entree" id="refus-message" name="message" rows="3" maxlength="400" aria-describedby="aide-refus-message"></textarea>
                <p class="aide" id="aide-refus-message">L’auteur voit le motif dans « Mes contributions ». N’y mettez aucune donnée personnelle.</p>
            </div>
        </div>
        <div class="dialogue__actions">
            <button type="button" class="bouton" data-fermer-dialogue>Annuler</button>
            <button type="submit" class="bouton bouton--danger bouton--principal"><?= icone('fermer') ?>Confirmer le refus</button>
        </div>
    </form>
</dialog>
