<?php
/**
 * What a winner gets from a custom prize, after claiming it: a secret
 * (partly hidden, with an eye and copy, like a key code), the streamer's
 * instructions, or the streamer's question with a box to answer it. An
 * answer is sent once and cannot be changed; only the streamer sees it.
 *
 * @var string $kind reveal, instructions or answer @var ?string $text the secret, instructions or question
 * @var ?string $description @var ?string $answer the winner's answer so far @var ?string $answeredAt
 * @var ?string $token the claim link's token, needed to answer @var string $streamer
 */
$answer     = $answer ?? null;
$answeredAt = $answeredAt ?? null;
?>
<div class="vk-custom">
    <?php if (!empty($description)): ?>
        <p class="vk-custom-about"><?= nl2br(e($description)) ?></p>
    <?php endif; ?>
    <?php if ($text === null): ?>
        <p class="pub-note"><?= e(__('ui.message.claim_unreadable')) ?></p>
    <?php elseif ($kind === 'reveal'): ?>
        <?= View::partial('viewer/_code', ['code' => $text, 'platform' => null, 'label' => '']) ?>
    <?php elseif ($kind === 'instructions'): ?>
        <div class="vk-custom-text">
            <small class="vk-code-label"><?= e(__('ui.viewer.custom_instructions')) ?></small>
            <p><?= nl2br(e($text)) ?></p>
        </div>
    <?php elseif ($answeredAt !== null): ?>
        <div class="vk-custom-text vk-answer">
            <small class="vk-code-label"><?= e(sprintf(__('ui.viewer.custom_question'), $streamer)) ?></small>
            <strong class="vk-question"><?= nl2br(e($text)) ?></strong>
            <small class="vk-code-label"><?= e(__('ui.viewer.your_answer')) ?></small>
            <p class="vk-answer-given"><?= e((string) $answer) ?></p>
            <small class="vk-answer-sent">✓ <?= e(sprintf(__('ui.viewer.answer_sent_on'), fmt_datetime($answeredAt, 'd/m H:i'))) ?></small>
            <p class="pub-note"><?= e(sprintf(__('ui.viewer.answer_private'), $streamer)) ?></p>
        </div>
    <?php else: ?>
        <form method="post" action="<?= e(url('/claim/answer')) ?>" class="vk-custom-text vk-answer">
            <?= Csrf::field() ?>
            <input type="hidden" name="t" value="<?= e((string) $token) ?>">
            <label>
                <small class="vk-code-label"><?= e(sprintf(__('ui.viewer.custom_question'), $streamer)) ?></small>
                <strong class="vk-question"><?= nl2br(e($text)) ?></strong>
                <textarea name="answer" rows="3" maxlength="<?= Giveaways::ANSWER_MAX ?>" required placeholder="<?= e(__('ui.viewer.answer_placeholder')) ?>"><?= e((string) $answer) ?></textarea>
            </label>
            <button type="submit" class="lp-btn primary small" data-confirm="<?= e(__('ui.viewer.answer_confirm')) ?>"><?= e(__('ui.viewer.answer_send')) ?></button>
            <p class="pub-note"><?= e(__('ui.viewer.answer_final')) ?> <?= e(sprintf(__('ui.viewer.answer_private'), $streamer)) ?></p>
        </form>
    <?php endif; ?>
</div>
