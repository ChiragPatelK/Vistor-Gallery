<?php
declare(strict_types=1);
/** Renders queued flash messages. */
$flashes = take_flashes();
if ($flashes !== []): ?>
  <div class="flash-list" role="status" aria-live="polite">
    <?php foreach ($flashes as $item): ?>
      <?php $type = in_array($item['type'] ?? '', ['success', 'error', 'info'], true) ? $item['type'] : 'info'; ?>
      <div class="flash flash-<?= e($type) ?>"><?= e($item['text'] ?? '') ?></div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>
