<?php
declare(strict_types=1);
/** Admin visitors list template. */
?>
<div class="page-head">
  <h1>Visitors</h1>
  <p class="muted">Registered visitor accounts and active photo counts.</p>
</div>

<section class="card">
  <form method="get" action="<?= e(app_url('admin/visitors.php')) ?>" class="filter-bar">
    <input type="search" name="q" value="<?= e($search) ?>" placeholder="Search username or display name..." aria-label="Search visitors">
    <button type="submit" class="btn btn-primary btn-sm">Search</button>
    <?php if ($search !== ''): ?>
      <a href="<?= e(app_url('admin/visitors.php')) ?>" class="btn btn-secondary btn-sm">Reset</a>
    <?php endif; ?>
  </form>
</section>

<section class="card">
  <?php if ($visitors === []): ?>
    <p class="muted">No visitors found.</p>
  <?php else: ?>
    <div class="table-wrap">
      <table class="data-table">
        <thead>
          <tr>
            <th>Username</th>
            <th>Display Name</th>
            <th>Photos</th>
            <th>Last Login (UTC)</th>
            <th>Registered (UTC)</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($visitors as $v): ?>
            <tr>
              <td><strong>@<?= e($v['username']) ?></strong></td>
              <td><?= e($v['display_name']) ?></td>
              <td><?= (int) $v['photo_count'] ?></td>
              <td><?= e($v['last_login_at'] ?? '—') ?></td>
              <td><?= e($v['created_at']) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>
