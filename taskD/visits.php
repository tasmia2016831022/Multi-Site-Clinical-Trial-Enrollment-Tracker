<?php
/**
 * visits.php — second insert/update/delete surface, on the Visit relation.
 *
 * Visits are reachable only through an enrollment, so the site scoping that
 * applies to enrollments applies here too: the join back to Enrollment carries
 * the coordinator's site_id.
 */
require_once __DIR__ . '/auth.php';
require_can('manage_visits');

$mySite = user_site_id();
$scoped = (role() === 'COORDINATOR' && $mySite !== null);

/** Is this visit one the current user may touch? */
function visit_in_scope(int $visitId, bool $scoped, ?int $mySite): ?array
{
    $sql = 'SELECT v.*, e.site_id
              FROM VISIT v
              JOIN ENROLLMENT e ON e.enrollment_id = v.enrollment_id
             WHERE v.visit_id = ?';
    $par = [$visitId];
    if ($scoped) { $sql .= ' AND e.site_id = ?'; $par[] = $mySite; }
    return q1($sql, $par);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // ---------------------------------------------------------- INSERT
    if ($action === 'insert') {
        $eid  = (int)($_POST['enrollment_id'] ?? 0);
        $date = $_POST['scheduled_date'] ?? '';
        $note = trim($_POST['notes'] ?? '');

        $sql = 'SELECT enrollment_id FROM ENROLLMENT WHERE enrollment_id = ?';
        $par = [$eid];
        if ($scoped) { $sql .= ' AND site_id = ?'; $par[] = $mySite; }

        if (!q1($sql, $par)) {
            flash('error', 'That enrollment is not one you can schedule against.');
        } elseif (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            flash('error', 'Please give the visit date as YYYY-MM-DD.');
        } else {
            [$ok, $info] = exec_write(
                'INSERT INTO VISIT (enrollment_id, scheduled_date, attended, notes)
                 VALUES (?, ?, NULL, ?)',
                [$eid, $date, $note === '' ? null : $note]);
            $ok ? flash('ok', 'Visit scheduled for <strong>' . h($date) . '</strong>.')
                : flash('error', $info);
        }
        header('Location: visits.php'); exit;
    }

    // ---------------------------------------------------------- UPDATE
    if ($action === 'update') {
        $vid  = (int)($_POST['visit_id'] ?? 0);
        $att  = $_POST['attended'] ?? '';
        $note = trim($_POST['notes'] ?? '');

        if (!visit_in_scope($vid, $scoped, $mySite)) {
            flash('error', 'That visit belongs to another site.');
        } else {
            $value = ($att === '') ? null : (int)($att === '1');
            [$ok, $info] = exec_write(
                'UPDATE VISIT SET attended = ?, notes = ? WHERE visit_id = ?',
                [$value, $note === '' ? null : $note, $vid]);
            $ok ? flash('ok', 'Visit record updated.') : flash('error', $info);
        }
        header('Location: visits.php'); exit;
    }

    // ---------------------------------------------------------- DELETE
    if ($action === 'delete') {
        $vid = (int)($_POST['visit_id'] ?? 0);
        $v   = visit_in_scope($vid, $scoped, $mySite);

        if (!$v) {
            flash('error', 'That visit belongs to another site.');
        } elseif ($v['attended'] !== null) {
            flash('error', 'This visit has already been recorded as attended or '
                         . 'missed, so it is part of the trial record and '
                         . 'cannot be removed. Only a visit still in the future '
                         . 'may be cancelled.');
        } else {
            [$ok, $info] = exec_write('DELETE FROM VISIT WHERE visit_id = ?', [$vid]);
            $ok ? flash('ok', 'Scheduled visit cancelled.') : flash('error', $info);
        }
        header('Location: visits.php'); exit;
    }
}

// ------------------------------------------------------------------ read
$fFrom = $_GET['from'] ?? '';
$fTo   = $_GET['to']   ?? '';

$where = [];  $par = [];
if ($scoped)                                        { $where[] = 'e.site_id = ?'; $par[] = $mySite; }
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $fFrom))    { $where[] = 'v.scheduled_date >= ?'; $par[] = $fFrom; }
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $fTo))      { $where[] = 'v.scheduled_date <= ?'; $par[] = $fTo; }
$wsql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$visits = q("SELECT v.visit_id, v.scheduled_date, v.attended, v.notes,
                    e.enrollment_id, e.status,
                    u.full_name, s.brief_title, si.facility_name
               FROM VISIT v
               JOIN ENROLLMENT  e ON e.enrollment_id  = v.enrollment_id
               JOIN PARTICIPANT p ON p.participant_id = e.participant_id
               JOIN APP_USER     u ON u.user_id        = p.user_id
               JOIN STUDY       s ON s.nct_id         = e.nct_id
               JOIN SITE       si ON si.site_id       = e.site_id
               $wsql
              ORDER BY v.scheduled_date DESC
              LIMIT 150", $par);

$esql = "SELECT e.enrollment_id, u.full_name, s.brief_title
           FROM ENROLLMENT e
           JOIN PARTICIPANT p ON p.participant_id = e.participant_id
           JOIN APP_USER     u ON u.user_id        = p.user_id
           JOIN STUDY       s ON s.nct_id         = e.nct_id
          WHERE e.status IN ('SCREENING','ENROLLED')";
$epar = [];
if ($scoped) { $esql .= ' AND e.site_id = ?'; $epar[] = $mySite; }
$esql .= ' ORDER BY u.full_name';
$openEnrollments = q($esql, $epar);

$editing = isset($_GET['edit'])
         ? visit_in_scope((int)$_GET['edit'], $scoped, $mySite) : null;

$page = 'Visits';
include __DIR__ . '/header.php';
?>
<h1>Visits</h1>
<p class="lede">Protocol visits for active enrollments<?= $scoped
  ? ' at ' . h(current_user()['facility_name']) : '' ?>. A visit with an
  attendance result recorded is part of the trial record and can no longer be
  deleted; only a future visit can be cancelled.</p>

<div class="panel">
  <h2>Schedule a visit</h2>
  <?php if (!$openEnrollments): ?>
    <div class="notice warn">There are no active enrollments to schedule against.</div>
  <?php else: ?>
  <form class="filters" method="post" action="visits.php">
    <input type="hidden" name="action" value="insert">
    <div class="field wide">
      <label for="enrollment_id">Enrollment</label>
      <select name="enrollment_id" id="enrollment_id" required>
        <?php foreach ($openEnrollments as $e): ?>
          <option value="<?= (int)$e['enrollment_id'] ?>">
            #<?= (int)$e['enrollment_id'] ?> — <?= h($e['full_name']) ?>
            — <?= h($e['brief_title']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="field">
      <label for="scheduled_date">Date</label>
      <input type="date" name="scheduled_date" id="scheduled_date" required
             value="<?= h(date('Y-m-d', strtotime('+14 days'))) ?>">
    </div>
    <div class="field wide">
      <label for="notes">Notes (optional)</label>
      <input type="text" name="notes" id="notes" placeholder="e.g. baseline bloods">
    </div>
    <button class="btn" type="submit">Schedule</button>
  </form>
  <div class="hint">One enrollment may have only one visit per day; the
    database enforces that with a UNIQUE constraint.</div>
  <?php endif; ?>
</div>

<?php if ($editing): ?>
<div class="panel">
  <h2>Record visit #<?= (int)$editing['visit_id'] ?></h2>
  <form class="filters" method="post" action="visits.php">
    <input type="hidden" name="action" value="update">
    <input type="hidden" name="visit_id" value="<?= (int)$editing['visit_id'] ?>">
    <div class="field">
      <label>Attendance</label>
      <div class="radios">
        <label><input type="radio" name="attended" value=""
          <?= $editing['attended'] === null ? 'checked' : '' ?>> Not yet</label>
        <label><input type="radio" name="attended" value="1"
          <?= (string)$editing['attended'] === '1' ? 'checked' : '' ?>> Attended</label>
        <label><input type="radio" name="attended" value="0"
          <?= (string)$editing['attended'] === '0' ? 'checked' : '' ?>> Missed</label>
      </div>
    </div>
    <div class="field wide">
      <label for="vnotes">Notes</label>
      <input type="text" name="notes" id="vnotes" value="<?= h($editing['notes']) ?>">
    </div>
    <button class="btn" type="submit">Save</button>
    <a class="btn ghost" href="visits.php">Cancel</a>
  </form>
</div>
<?php endif; ?>

<div class="panel">
  <form class="filters" method="get" action="visits.php">
    <div class="field"><label for="from">From</label>
      <input type="date" name="from" id="from" value="<?= h($fFrom) ?>"></div>
    <div class="field"><label for="to">To</label>
      <input type="date" name="to" id="to" value="<?= h($fTo) ?>"></div>
    <button class="btn" type="submit">Filter by date</button>
    <a class="btn ghost" href="visits.php">Clear</a>
  </form>
</div>

<p class="count"><strong><?= count($visits) ?></strong> visit<?= count($visits)===1?'':'s' ?>.</p>

<div class="tablewrap">
  <table>
    <thead><tr>
      <th class="num">#</th><th>Date</th><th>Participant</th><th>Trial</th>
      <?php if (!$scoped): ?><th>Site</th><?php endif; ?>
      <th>Attended</th><th>Notes</th><th>Actions</th>
    </tr></thead>
    <tbody>
    <?php foreach ($visits as $v): ?>
      <tr>
        <td class="num"><?= (int)$v['visit_id'] ?></td>
        <td><?= h($v['scheduled_date']) ?></td>
        <td><?= h($v['full_name']) ?></td>
        <td><?= h($v['brief_title']) ?></td>
        <?php if (!$scoped): ?><td><?= h($v['facility_name']) ?></td><?php endif; ?>
        <td><?= $v['attended'] === null ? '<span class="null">scheduled</span>'
               : ($v['attended'] ? 'Yes' : 'No') ?></td>
        <td><?= $v['notes'] ? h($v['notes']) : '<span class="null">—</span>' ?></td>
        <td><div class="actions">
          <a class="btn ghost small" href="visits.php?edit=<?= (int)$v['visit_id'] ?>">Record</a>
          <?php if ($v['attended'] === null): ?>
            <form method="post" action="visits.php"
                  onsubmit="return confirm('Cancel this scheduled visit?');">
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="visit_id" value="<?= (int)$v['visit_id'] ?>">
              <button class="btn danger small" type="submit">Cancel</button>
            </form>
          <?php endif; ?>
        </div></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>

<?php include __DIR__ . '/footer.php'; ?>
