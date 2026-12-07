<?php
/**
 * browse.php — view the contents of any relation (handout 5.1).
 *
 * The table name arrives in the query string, so it is checked against the
 * whitelist in db.php before it is ever concatenated into SQL. Values typed
 * by the user (the row limit) are bound, not interpolated.
 */
require_once __DIR__ . '/auth.php';
require_can('browse');

$tables = browsable_tables();
$t      = $_GET['t'] ?? 'STUDY';
if (!array_key_exists($t, $tables)) {
    $t = 'STUDY';                       // unknown name falls back, never runs
}
$order = $tables[$t]['order'];

$limit = isset($_GET['limit']) ? max(10, min(500, (int)$_GET['limit'])) : 100;
$total = (int)q1("SELECT COUNT(*) AS n FROM `$t`")['n'];

// LIMIT cannot be bound portably in every driver, so it is cast to int above
// and is therefore safe to inline; nothing else here comes from the request.
$rows = q("SELECT * FROM `$t` ORDER BY $order LIMIT $limit");

$page = 'Browse tables';
include __DIR__ . '/header.php';
?>
<h1>Browse: <?= h($t) ?></h1>
<p class="lede">The whole relation as stored, with NULLs shown explicitly and
status values in the registry's own upper-case vocabulary. Table names are
validated against a fixed list before being used in a query, and every name is
back-quoted &mdash; which is also what makes <code>CONDITION</code>, a reserved
word in MySQL, reachable at all.</p>

<div class="panel">
  <form class="filters" method="get" action="browse.php">
    <div class="field">
      <label for="t">Relation</label>
      <select name="t" id="t">
        <?php foreach ($tables as $name => $_): ?>
          <option value="<?= h($name) ?>"<?= $name === $t ? ' selected' : '' ?>>
            <?= h($name) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="field">
      <label for="limit">Max rows</label>
      <select name="limit" id="limit">
        <?php foreach ([25, 50, 100, 250, 500] as $L): ?>
          <option value="<?= $L ?>"<?= $L === $limit ? ' selected' : '' ?>><?= $L ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <button class="btn" type="submit">Show</button>
  </form>
</div>

<p class="count"><?= number_format($total) ?> row<?= $total === 1 ? '' : 's' ?>
in <?= h($t) ?><?= $total > $limit ? ', showing the first ' . $limit : '' ?>.</p>

<?php if (!$rows): ?>
  <div class="notice warn">This relation is empty.</div>
<?php else: ?>
<div class="tablewrap">
  <table>
    <thead><tr>
      <?php foreach (array_keys($rows[0]) as $col): ?>
        <th><?= h($col) ?></th>
      <?php endforeach; ?>
    </tr></thead>
    <tbody>
      <?php foreach ($rows as $r): ?>
      <tr>
        <?php foreach ($r as $col => $v): ?>
          <?php if ($v === null): ?>
            <td class="null">NULL</td>
          <?php elseif ($col === 'password_hash'): ?>
            <td class="null">(bcrypt digest hidden)</td>
          <?php elseif (is_numeric($v) && !in_array($col, ['nct_id','phone'], true)): ?>
            <td class="num"><?= h($v) ?></td>
          <?php else: ?>
            <td><?= h($v) ?></td>
          <?php endif; ?>
        <?php endforeach; ?>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php endif; ?>

<p class="count"><a class="backlink" href="index.php">&larr; Back to all relations</a></p>
<?php include __DIR__ . '/footer.php'; ?>
