<?php
declare(strict_types=1);
/**
 * Reusable 3-step visitor progress bar.
 * Set $currentStep = 1, 2, or 3 before requiring.
 */
$currentStep = $currentStep ?? 1;
$steps = [
    1 => 'Join Event',
    2 => 'Sign In',
    3 => 'Share Photos',
];
?>
<ol class="step-bar" aria-label="Upload steps">
  <?php foreach ($steps as $num => $label): ?>
    <?php
    $stateClass = $num < $currentStep ? 'step-done' : ($num === $currentStep ? 'step-active' : '');
    ?>
    <li class="step-item <?= $stateClass ?>">
      <span class="step-num"><?= $num ?></span>
      <span class="step-label"><?= e($label) ?></span>
    </li>
  <?php endforeach; ?>
</ol>
