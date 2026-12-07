<?php
/**
 * enrollments.php — the insert, update and delete surface of the application.
 *
 * Site scoping is the rule that matters here. A COORDINATOR may only see and
 * change enrollments at their own site, and that is enforced by binding the
 * session site_id into every statement, not by hiding buttons. A PI or ADMIN
 * sees every site.
 */
require_once __DIR__ . '/auth.php';
require_can('view_site_enrollments');

$mySite    = user_site_id();
$scoped    = (role() === 'COORDINATOR' && $mySite !== null);
$canInsert = can('insert_enrollment');
$canUpdate = can('update_enrollment');
$canDelete = can('delete_enrollment');

// =====================================================================
//  WRITE OPERATIONS
// =====================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // ---------------------------------------------------------- INSERT
    if ($action === 'insert' && $canInsert) {
        $pid  = (int)($_POST['participant_id'] ?? 0);
        $pair = explode('|', $_POST['study_site'] ?? '');
        $nct  = $pair[0] ?? '';
        $site = (int)($pair[1] ?? 0);

        if ($scoped) {
            $site = $mySite;             // a coordinator cannot enrol elsewhere
        }

        // Milestone 2 Assumption 5: the enrolling site must host the study.
        // A foreign key can only check that the site exists, so the pairing is
        // verified here.
        $ok = q1('SELECT 1 AS x FROM STUDY_SITE WHERE nct_id = ? AND site_id = ?',
                 [$nct, $site]);

        if (!$pid || !$nct || !$site) {
            flash('error', 'Please choose both a participant and a trial.');
        } elseif (!$ok) {
            flash('error', 'That trial does not run at the chosen site, so an '
                         . 'enrollment there would be invalid.');
        } else {
            [$good, $info] = exec_write(
                'INSERT INTO ENROLLMENT
                   (participant_id, nct_id, site_id, status, enrolled_date)
                 VALUES (?, ?, ?, ?, NULL)',
                [$pid, $nct, $site, 'SCREENING']);
            $good
              ? flash('ok', 'Enrollment created with status <strong>SCREENING</strong>.')
              : flash('error', $info);
        }
        header('Location: enrollments.php'); exit;
    }

    // ---------------------------------------------------------- UPDATE
    if ($action === 'update' && $canUpdate) {
        $eid    = (int)($_POST['enrollment_id'] ?? 0);
        $status = $_POST['status'] ?? '';
        $date   = trim($_POST['enrolled_date'] ?? '');
        $reason = trim($_POST['withdrawal_reason'] ?? '');

        $allowed = ['SCREENING', 'ENROLLED', 'COMPLETED', 'WITHDRAWN'];
        if (!in_array($status, $allowed, true)) {
            flash('error', 'That status is not one the database allows.');
            header('Location: enrollments.php'); exit;
        }
        // The CHECK constraint pairs status with withdrawal_reason; match it
        // here so the user gets a sentence rather than a constraint failure.
        if ($status === 'WITHDRAWN' && $reason === '') {
            flash('error', 'A withdrawal has to record a reason.');
            header('Location: enrollments.php?edit=' . $eid); exit;
        }
        if ($status !== 'WITHDRAWN') { $reason = null; }
        if ($status === 'SCREENING') { $date = null; }
        elseif ($date === '')        { $date = date('Y-m-d'); }

        // Re-assert the scope in the statement itself.
        $sql = 'UPDATE ENROLLMENT
                   SET status = ?, enrolled_date = ?, withdrawal_reason = ?
                 WHERE enrollment_id = ?';
        $par = [$status, $date, $reason, $eid];
        if ($scoped) { $sql .= ' AND site_id = ?'; $par[] = $mySite; }

        [$good, $info] = exec_write($sql, $par);
        if (!$good)            { flash('error', $info); }
        elseif ($info === 0)   { flash('warn', 'Nothing was changed. That '
                                     . 'enrollment may belong to another site.'); }
        else                   { flash('ok', 'Enrollment updated to <strong>'
                                     . h($status) . '</strong>.'); }
        header('Location: enrollments.php'); exit;
    }

    // ---------------------------------------------------------- DELETE
    if ($action === 'delete' && $canDelete) {
        $eid = (int)($_POST['enrollment_id'] ?? 0);

        // Only a screening request is transient enough to remove outright.
        // Anything further along is clinical history and must be withdrawn
        // instead, which is the soft-delete rule from Milestone 2.
        $row = q1('SELECT status, site_id FROM ENROLLMENT WHERE enrollment_id = ?',
                  [$eid]);
        if (!$row) {
            flash('error', 'That enrollment no longer exists.');
        } elseif ($row['status'] !== 'SCREENING') {
            flash('error', 'Only an enrollment still at <strong>SCREENING</strong> '
                         . 'may be deleted. Withdraw it instead, so the record '
                         . 'and its reason are kept.');
        } elseif ($scoped && (int)$row['site_id'] !== $mySite) {
            flash('error', 'That enrollment belongs to another site.');
        } else {
            $sql = 'DELETE FROM ENROLLMENT WHERE enrollment_id = ? AND status = ?';
            $par = [$eid, 'SCREENING'];
            if ($scoped) { $sql .= ' AND site_id = ?'; $par[] = $mySite; }
            [$good, $info] = exec_write($sql, $par);
            $good
              ? flash('ok', 'Screening request deleted. Its scheduled visits '
                          . 'were removed with it.')
              : flash('error', $info);
        }
        header('Location: enrollments.php'); exit;
    }
}

// =====================================================================
//  READ
// =====================================================================
$fStatus = $_GET['status'] ?? '';
$fName   = trim($_GET['name'] ?? '');

$where = [];  $par = [];
if ($scoped)            { $where[] = 'e.site_id = ?';        $par[] = $mySite; }
if ($fStatus !== '')    { $where[] = 'e.status = ?';         $par[] = $fStatus; }
if ($fName !== '')      { $where[] = 'u.full_name LIKE ?';   $par[] = '%' . $fName . '%'; }
$wsql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$list = q("SELECT e.enrollment_id, e.status, e.enrolled_date, e.withdrawal_reason,
                  p.participant_id, u.full_name, p.date_of_birth,
                  s.nct_id, s.brief_title,
                  si.site_id, si.facility_name,
                  (SELECT COUNT(*) FROM VISIT v
                    WHERE v.enrollment_id = e.enrollment_id) AS visits
             FROM ENROLLMENT e
             JOIN PARTICIPANT p ON p.participant_id = e.participant_id
             JOIN APP_USER     u ON u.user_id        = p.user_id
             JOIN STUDY       s ON s.nct_id         = e.nct_id
             JOIN SITE       si ON si.site_id       = e.site_id
             $wsql
            ORDER BY e.enrollment_id DESC", $par);

$editing = null;
if (isset($_GET['edit'])) {
    $editing = q1('SELECT * FROM ENROLLMENT WHERE enrollment_id = ?',
                  [(int)$_GET['edit']]);
    if ($editing && $scoped && (int)$editing['site_id'] !== $mySite) {
        $editing = null;                 // not yours to edit
    }
}

// options for the insert form
$participants = $canInsert
  ? q('SELECT p.participant_id, u.full_name, p.date_of_birth
         FROM PARTICIPANT p JOIN APP_USER u ON u.user_id = p.user_id
        ORDER BY u.full_name')
  : [];
$pairs = [];
if ($canInsert) {
    $psql = "SELECT ss.nct_id, ss.site_id, s.brief_title, si.facility_name
               FROM STUDY_SITE ss
               JOIN STUDY s  ON s.nct_id  = ss.nct_id
               JOIN SITE  si ON si.site_id = ss.site_id
              WHERE ss.site_status = 'RECRUITING'
                AND s.overall_status = 'RECRUITING'";
    $ppar = [];
    if ($scoped) { $psql .= ' AND ss.site_id = ?'; $ppar[] = $mySite; }
    $psql .= ' ORDER BY s.brief_title, si.facility_name';
    $pairs = q($psql, $ppar);
}

// Only four of the 117 STUDY_SITE rows are RECRUITING, so most coordinators
// have nothing to enrol into. Rather than show an empty form with no
// explanation, the page names the sites that do have an opening.
$openSites = [];
if ($canInsert && !$pairs) {
    $openSites = q("SELECT si.facility_name, si.city, si.state, s.brief_title
                      FROM STUDY_SITE ss
                      JOIN STUDY s  ON s.nct_id   = ss.nct_id
                      JOIN SITE  si ON si.site_id = ss.site_id
                     WHERE ss.site_status   = 'RECRUITING'
                       AND s.overall_status = 'RECRUITING'
                     ORDER BY si.facility_name");
}

$page = 'Enrollments';
include __DIR__ . '/header.php';
?>
<h1>Enrollments</h1>
<p class="lede">
<?php if ($scoped): ?>
  Scoped to <strong><?= h(current_user()['facility_name']) ?></strong>. Every
  query on this page carries your site in its WHERE clause, so records from
  other sites are not reachable from here even by editing the address bar.
<?php else: ?>
  All sites. The <?= h(role()) ?> role reads across site boundaries.
<?php endif; ?>
</p>

<div class="panel">
  <form class="filters" method="get" action="enrollments.php">
    <div class="field">
      <label for="status">Status</label>
      <select name="status" id="status">
        <option value="">Any status</option>
        <?php foreach (['SCREENING','ENROLLED','COMPLETED','WITHDRAWN'] as $s): ?>
          <option value="<?= $s ?>"<?= $fStatus === $s ? ' selected' : '' ?>><?= $s ?></option>
        <?php endforeach; ?>
        <?php /* values are the CHECK-constraint literals, shown as stored */ ?>
      </select>
    </div>
    <div class="field wide">
      <label for="name">Participant name contains</label>
      <input type="text" name="name" id="name" value="<?= h($fName) ?>">
    </div>
    <button class="btn" type="submit">Filter</button>
    <a class="btn ghost" href="enrollments.php">Clear</a>
  </form>
</div>

<?php if ($canInsert): ?>
<div class="panel">
  <h2>Add an enrollment</h2>
  <?php if (!$pairs): ?>
    <div class="notice warn">No recruiting trial is open
      <?= $scoped ? 'at your site' : 'anywhere' ?>, so there is nothing to
      enrol into. An enrollment is only offered where the trial and the site are
      both <strong>RECRUITING</strong>.
      <?php if ($openSites): ?>
        <br>Sites that do have an opening:
        <?php $bits = [];
              foreach ($openSites as $o) {
                  $bits[] = h($o['facility_name']) . ' (' . h($o['city']) . ')';
              }
              echo implode(', ', array_unique($bits)); ?>.
        Switch to a coordinator at one of those from the landing page.
      <?php endif; ?>
    </div>
  <?php else: ?>
  <form class="filters" method="post" action="enrollments.php">
    <input type="hidden" name="action" value="insert">
    <div class="field wide">
      <label for="participant_id">Participant</label>
      <select name="participant_id" id="participant_id" required>
        <?php foreach ($participants as $p): ?>
          <option value="<?= (int)$p['participant_id'] ?>">
            <?= h($p['full_name']) ?> (b. <?= h($p['date_of_birth']) ?>)</option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="field wide">
      <label for="study_site">Trial<?= $scoped ? ' open at your site' : ' and site' ?></label>
      <select name="study_site" id="study_site" required>
        <?php foreach ($pairs as $p): ?>
          <option value="<?= h($p['nct_id']) ?>|<?= (int)$p['site_id'] ?>">
            <?= h($p['brief_title']) ?><?= $scoped ? '' : ' — ' . h($p['facility_name']) ?>
          </option>
        <?php endforeach; ?>
      </select>
      <div class="hint">Only pairings that exist in STUDY_SITE are offered, so an
        enrollment can never point at a site that does not host the trial.</div>
    </div>
    <button class="btn" type="submit">Create at SCREENING</button>
  </form>
  <?php endif; ?>
</div>
<?php endif; ?>

<?php if ($editing && $canUpdate):
  $who = q1('SELECT u.full_name, s.brief_title
               FROM ENROLLMENT e
               JOIN PARTICIPANT p ON p.participant_id = e.participant_id
               JOIN APP_USER u     ON u.user_id = p.user_id
               JOIN STUDY s       ON s.nct_id = e.nct_id
              WHERE e.enrollment_id = ?', [$editing['enrollment_id']]); ?>
<div class="panel">
  <h2>Edit enrollment #<?= (int)$editing['enrollment_id'] ?></h2>
  <p class="lede"><?= h($who['full_name'] ?? '') ?> &middot;
     <?= h($who['brief_title'] ?? '') ?></p>
  <form class="filters" method="post" action="enrollments.php">
    <input type="hidden" name="action" value="update">
    <input type="hidden" name="enrollment_id" value="<?= (int)$editing['enrollment_id'] ?>">
    <div class="field">
      <label for="estatus">Status</label>
      <select name="status" id="estatus">
        <?php foreach (['SCREENING','ENROLLED','COMPLETED','WITHDRAWN'] as $s): ?>
          <option value="<?= $s ?>"<?= $editing['status'] === $s ? ' selected' : '' ?>>
            <?= $s ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="field">
      <label for="edate">Enrolled date</label>
      <input type="date" name="enrolled_date" id="edate"
             value="<?= h($editing['enrolled_date']) ?>">
      <div class="hint">Cleared automatically if the status is Screening.</div>
    </div>
    <div class="field wide">
      <label for="ereason">Withdrawal reason</label>
      <input type="text" name="withdrawal_reason" id="ereason"
             value="<?= h($editing['withdrawal_reason']) ?>"
             placeholder="required only when withdrawing">
    </div>
    <button class="btn" type="submit">Save</button>
    <a class="btn ghost" href="enrollments.php">Cancel</a>
  </form>
</div>
<?php endif; ?>

<p class="count"><strong><?= count($list) ?></strong>
   enrollment<?= count($list) === 1 ? '' : 's' ?>.</p>

<div class="tablewrap">
  <table>
    <thead><tr>
      <th class="num">#</th><th>Participant</th><th>Trial</th>
      <?php if (!$scoped): ?><th>Site</th><?php endif; ?>
      <th>Status</th><th>Enrolled</th><th class="num">Visits</th>
      <?php if ($canUpdate || $canDelete): ?><th>Actions</th><?php endif; ?>
    </tr></thead>
    <tbody>
    <?php foreach ($list as $r): ?>
      <tr>
        <td class="num"><?= (int)$r['enrollment_id'] ?></td>
        <td><?= h($r['full_name']) ?></td>
        <td><?= h($r['brief_title']) ?><div class="hint"><?= h($r['nct_id']) ?></div></td>
        <?php if (!$scoped): ?><td><?= h($r['facility_name']) ?></td><?php endif; ?>
        <td><span class="chip <?= chip_class($r['status']) ?>"><?= h($r['status']) ?></span>
            <?php if ($r['withdrawal_reason']): ?>
              <div class="hint"><?= h($r['withdrawal_reason']) ?></div><?php endif; ?></td>
        <td><?= $r['enrolled_date'] ? h($r['enrolled_date'])
                                    : '<span class="null">—</span>' ?></td>
        <td class="num"><?= (int)$r['visits'] ?></td>
        <?php if ($canUpdate || $canDelete): ?>
        <td><div class="actions">
          <?php if ($canUpdate): ?>
            <a class="btn ghost small"
               href="enrollments.php?edit=<?= (int)$r['enrollment_id'] ?>">Edit</a>
          <?php endif; ?>
          <?php if ($canDelete && $r['status'] === 'SCREENING'): ?>
            <form method="post" action="enrollments.php"
                  onsubmit="return confirm('Delete this screening request and its scheduled visits?');">
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="enrollment_id" value="<?= (int)$r['enrollment_id'] ?>">
              <button class="btn danger small" type="submit">Delete</button>
            </form>
          <?php endif; ?>
        </div></td>
        <?php endif; ?>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>

<?php include __DIR__ . '/footer.php'; ?>
