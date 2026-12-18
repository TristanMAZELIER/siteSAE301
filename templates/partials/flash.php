<?php
/**
 * Messages de confirmation ou d'erreur après une action (motif PRG).
 *
 * @var list<array{type: string, message: string}> $flashs
 */
$icones = ['succes' => 'succes', 'erreur' => 'alerte', 'info' => 'info', 'avertissement' => 'alerte'];
?>
<?php foreach ($flashs as $flash): ?>
            <div class="alerte alerte--<?= e($flash['type']) ?>" role="<?= $flash['type'] === 'erreur' ? 'alert' : 'status' ?>">
                <?= icone($icones[$flash['type']] ?? 'info', 'icone alerte__icone') ?>
                <p class="alerte__texte"><?= e($flash['message']) ?></p>
                <button type="button" class="alerte__fermer" data-fermer-alerte hidden>
                    <?= icone('fermer') ?><span class="visuellement-cache">Fermer ce message</span>
                </button>
            </div>
<?php endforeach; ?>
