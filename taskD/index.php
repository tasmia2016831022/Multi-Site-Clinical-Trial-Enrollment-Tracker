<?php
/**
 * index.php — landing page.
 *
 * Two jobs: let a grader enter the application as any of the four roles
 * (5.3 in the handout), and provide links from which every relation in the
 * database can be viewed (5.1).
 */
require_once __DIR__ . '/auth.php';

// --- role selection -------------------------------------------------------
if (isset($_GET['switch'])) {
    unset($_SESSION['user_id']);
    header('Location: index.php');
    exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['user_id'])) {
    // Confirm the chosen account exists before trusting it. Prepared, because
    // the value came from the browser.
    $row = q1('SELECT user_id, full_name, role FROM APP_USER WHERE user_id = ?',
              [(int)$_POST['user_id']]);
    if ($row) {
        $_SESSION['user_id'] = (int)$row['user_id'];
        flash('ok', 'Signed in as <strong>' . h($row['full_name'])
                  . '</strong> (' . h($row['role']) . ').');
    } else {
        flash('error', 'That account no longer exists.');
    }
    header('Location: index.php');
    exit;
}

$u    = current_user();
$page = 'Home';
include __DIR__ . '/header.php';

if (!$u):
    // ---------------------------------------------------------------- picker
    $byRole = [];
    foreach (q("SELECT u.user_id, u.full_name, u.role, s.facility_name
                  FROM APP_USER u
             LEFT JOIN SITE s ON s.site_id = u.site_id
              ORDER BY u.role, u.full_name") as $r) {
        $byRole[$r['role']][] = $r;
    }
    $blurb = [
      'PARTICIPANT' => ['Someone looking for a trial and following their own progress.',
                        ['Search recruiting trials by condition, phase and state',
                         'See only their own enrollments and visit schedule',
                         'Cannot see any other participant']],
      'COORDINATOR' => ['Site staff who run screening and enrollment at one facility.',
                        ['Everything at their own site, and nothing at any other',
                         'Add, edit and withdraw enrollments',
                         'Schedule, record and cancel visits']],
      'PI'          => ['The investigator leading a trial across all of its sites.',
                        ['Cross-site enrollment report with progress against target',
                         'Read access to every site, not just one',
                         'May update enrollment status but not delete records']],
      'ADMIN'       => ['System administrator maintaining the reference data.',
                        ['Browse the contents of all ten relations',
                         'Full insert, update and delete',
                         'Use this role to inspect every table']],
    ];
?>
  <h1>Choose a role</h1>
  <p class="lede">The handout does not require a password system, so this page
  stands in for one: pick a role and a demo account, and the rest of the
  application behaves as that person. Every page checks the role again on the
  server, so switching here is the only way to change what you can do.</p>

  <div class="rolegrid">
  <?php foreach (['PARTICIPANT','COORDINATOR','PI','ADMIN'] as $r):
          if (empty($byRole[$r])) continue; ?>
    <form class="rolecard" method="post" action="index.php">
      <h3><span class="role role-<?= strtolower($r) ?>"><?= h($r) ?></span></h3>
      <p><?= h($blurb[$r][0]) ?></p>
      <ul><?php foreach ($blurb[$r][1] as $li): ?><li><?= h($li) ?></li><?php endforeach; ?></ul>
      <div class="field">
        <label for="u<?= $r ?>">Demo account</label>
        <select name="user_id" id="u<?= $r ?>">
          <?php foreach ($byRole[$r] as $acc): ?>
            <option value="<?= (int)$acc['user_id'] ?>">
              <?= h($acc['full_name']) ?><?= $acc['facility_name']
                    ? ' — ' . h($acc['facility_name']) : '' ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <button class="btn" type="submit">Continue as <?= h($r) ?></button>
    </form>
  <?php endforeach; ?>
  </div>

<?php else:
    // ------------------------------------------------------------- dashboard
    $counts = q1("SELECT
        (SELECT COUNT(*) FROM STUDY  WHERE overall_status='RECRUITING') AS recruiting,
        (SELECT COUNT(*) FROM SITE)                                     AS sites,
        (SELECT COUNT(*) FROM ENROLLMENT)                               AS enrollments");
    $mine = null;
    if (role() === 'PARTICIPANT' && ($p = current_participant())) {
        $mine = q1('SELECT COUNT(*) AS n FROM ENROLLMENT WHERE participant_id = ?',
                   [$p['participant_id']]);
    }
    $siteCount = null;
    if (role() === 'COORDINATOR' && user_site_id()) {
        $siteCount = q1('SELECT COUNT(*) AS n FROM ENROLLMENT WHERE site_id = ?',
                        [user_site_id()]);
    }
?>
  <h1>Welcome, <?= h($u['full_name']) ?></h1>
  <p class="lede">
    You are signed in as <strong><?= h($u['role']) ?></strong><?=
      $u['facility_name'] ? ' at ' . h($u['facility_name']) : '' ?>.
    <?php if ($mine): ?>You have <strong><?= (int)$mine['n'] ?></strong> enrollment(s) on record.<?php endif; ?>
    <?php if ($siteCount): ?>Your site has <strong><?= (int)$siteCount['n'] ?></strong> enrollment(s).<?php endif; ?>
    The database currently holds <?= (int)$counts['recruiting'] ?> recruiting trials
    across <?= (int)$counts['sites'] ?> sites, with
    <?= (int)$counts['enrollments'] ?> enrollments in total.
  </p>

  <div class="panel">
    <h2>What you can do</h2>
    <div class="actions">
      <a class="btn" href="search_trials.php">Find a trial</a>
      <?php if (can('view_own_enrollments')): ?>
        <a class="btn ghost" href="my_enrollments.php">My enrollments</a><?php endif; ?>
      <?php if (can('view_site_enrollments')): ?>
        <a class="btn ghost" href="enrollments.php">Enrollments</a><?php endif; ?>
      <?php if (can('manage_visits')): ?>
        <a class="btn ghost" href="visits.php">Visits</a><?php endif; ?>
      <?php if (can('enrollment_report')): ?>
        <a class="btn ghost" href="report.php">Enrollment report</a><?php endif; ?>
    </div>
  </div>

  <?php if (can('browse')):
        $tables = browsable_tables();
        $sizes  = [];
        foreach ($tables as $t => $meta) {
            // Identifier comes from the whitelist, never from the request.
            $sizes[$t] = (int)q1("SELECT COUNT(*) AS n FROM `$t`")['n'];
        } ?>
  <div class="panel">
    <h2>Browse the database</h2>
    <p class="lede">Every relation in the schema, shown as a readable table.</p>
    <div class="tablelist">
      <?php foreach ($tables as $t => $meta): ?>
        <a href="browse.php?t=<?= urlencode($t) ?>">
          <?= h($t) ?> <span><?= $sizes[$t] ?> rows</span>
        </a>
      <?php endforeach; ?>
    </div>
  </div>
  <?php else: ?>
  <div class="notice info">
    Browsing the raw tables is reserved for staff roles. Switch to
    <strong>ADMIN</strong> from the landing page to view the contents of all
    ten relations.
  </div>
  <?php endif; ?>

<?php endif;
include __DIR__ . '/footer.php';
