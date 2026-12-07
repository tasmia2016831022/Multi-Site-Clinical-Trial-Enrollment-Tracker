<?php
/**
 * request_trial.php — the participant's own insert, update and delete.
 *
 * This is operation 4.2 from Milestone 1 ("Submit a screening request"),
 * together with the Create, Update and Delete cells of the Participant row of
 * the Milestone 1 CRUD matrix:
 *
 *   Create  a screening request for a study
 *   Update  own contact details
 *   Delete  cancel a screening request that is still pending
 *
 * The security property that matters here is that participant_id is taken
 * from the session, never from the form. There is no field a visitor could
 * tamper with in order to act on another participant's record.
 */
require_once __DIR__ . '/auth.php';
require_can('request_enrollment');

$me = current_participant();
if (!$me) {
    $page = 'Request a trial';
    include __DIR__ . '/header.php';
    echo '<div class="notice warn">This account has no participant record, so '
       . 'it cannot request a trial. Choose a PARTICIPANT account from the '
       . 'landing page.</div>';
    include __DIR__ . '/footer.php';
    exit;
}
$pid = (int)$me['participant_id'];

// =====================================================================
//  WRITES
// =====================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // ------------------------------------------------- CREATE a request
    if ($action === 'request') {
        $pair = explode('|', $_POST['study_site'] ?? '');
        $nct  = $pair[0] ?? '';
        $site = (int)($pair[1] ?? 0);

        // The pairing must exist and must be open, exactly as on the
        // coordinator's page. Checked server-side, not trusted from the form.
        $ok = q1("SELECT 1 AS x
                    FROM STUDY_SITE ss JOIN STUDY s ON s.nct_id = ss.nct_id
                   WHERE ss.nct_id = ? AND ss.site_id = ?
                     AND ss.site_status = 'RECRUITING'
                     AND s.overall_status = 'RECRUITING'", [$nct, $site]);

        if (!$nct || !$site) {
            flash('error', 'Please choose a trial and site.');
        } elseif (!$ok) {
            flash('error', 'That trial is no longer recruiting at that site.');
        } else {
            [$good, $info] = exec_write(
                'INSERT INTO ENROLLMENT
                   (participant_id, nct_id, site_id, status, enrolled_date)
                 VALUES (?, ?, ?, ?, NULL)',
                [$pid, $nct, $site, 'SCREENING']);
            $good
              ? flash('ok', 'Screening request submitted. A coordinator at that '
                          . 'site will review it and contact you.')
              : flash('error', $info);
        }
        header('Location: request_trial.php'); exit;
    }

    // ------------------------------------- DELETE: cancel a pending request
    if ($action === 'cancel') {
        $eid = (int)($_POST['enrollment_id'] ?? 0);
        // participant_id and the Screening status are both in the WHERE
        // clause, so a request belonging to someone else, or one already
        // accepted, simply does not match.
        [$good, $info] = exec_write(
            "DELETE FROM ENROLLMENT
              WHERE enrollment_id = ? AND participant_id = ? AND status = 'SCREENING'",
            [$eid, $pid]);
        if (!$good)          { flash('error', $info); }
        elseif ($info === 0) { flash('error', 'That request cannot be cancelled. '
                                   . 'It is either not yours or a coordinator '
                                   . 'has already accepted it, in which case it '
                                   . 'has to be withdrawn rather than deleted.'); }
        else                 { flash('ok', 'Screening request cancelled.'); }
        header('Location: request_trial.php'); exit;
    }

    // ----------------------------------------- UPDATE own contact details
    if ($action === 'contact') {
        $phone = trim($_POST['phone'] ?? '');
        if ($phone !== '' && !preg_match('/^[0-9 ()+\-]{7,20}$/', $phone)) {
            flash('error', 'That does not look like a telephone number.');
        } else {
            [$good, $info] = exec_write(
                'UPDATE PARTICIPANT SET phone = ? WHERE participant_id = ?',
                [$phone === '' ? null : $phone, $pid]);
            $good ? flash('ok', 'Contact number updated.') : flash('error', $info);
        }
        header('Location: request_trial.php'); exit;
    }
}

// =====================================================================
//  READ
// =====================================================================
// Trials this participant is not already on, that are recruiting somewhere.
$open = q("SELECT ss.nct_id, ss.site_id, s.brief_title, s.phase,
                  si.facility_name, si.city, si.state
             FROM STUDY_SITE ss
             JOIN STUDY s  ON s.nct_id  = ss.nct_id
             JOIN SITE  si ON si.site_id = ss.site_id
            WHERE ss.site_status   = 'RECRUITING'
              AND s.overall_status = 'RECRUITING'
              AND s.nct_id NOT IN (SELECT nct_id FROM ENROLLMENT
                                    WHERE participant_id = ?)
            ORDER BY s.brief_title, si.facility_name", [$pid]);

$pending = q("SELECT e.enrollment_id, e.nct_id, s.brief_title,
                     si.facility_name, si.city
                FROM ENROLLMENT e
                JOIN STUDY s  ON s.nct_id  = e.nct_id
                JOIN SITE  si ON si.site_id = e.site_id
               WHERE e.participant_id = ? AND e.status = 'SCREENING'
               ORDER BY e.enrollment_id DESC", [$pid]);

$page = 'Request a trial';
include __DIR__ . '/header.php';
?>
<h1>Request a trial</h1>
<p class="lede">Submit a screening request for a trial you found through
<a href="search_trials.php">Find a trial</a>. A coordinator at the site you
choose reviews it and decides whether you are eligible. Until they do, the
request is yours to cancel.</p>

<div class="panel">
  <h2>Submit a screening request</h2>
  <?php if (!$open): ?>
    <div class="notice warn">There is no recruiting trial left that you are not
      already on. Your current records are under
      <a href="my_enrollments.php">My enrollments</a>.</div>
  <?php else: ?>
  <form class="filters" method="post" action="request_trial.php">
    <input type="hidden" name="action" value="request">
    <div class="field wide">
      <label for="study_site">Trial and site</label>
      <select name="study_site" id="study_site" required>
        <?php foreach ($open as $o): ?>
          <option value="<?= h($o['nct_id']) ?>|<?= (int)$o['site_id'] ?>">
            <?= h($o['brief_title']) ?>
            — <?= h($o['facility_name']) ?>,
               <?= h($o['city']) ?><?= $o['state'] ? ', ' . h($o['state']) : '' ?>
          </option>
        <?php endforeach; ?>
      </select>
      <div class="hint">Only trials currently recruiting at a site are listed,
        and only ones you are not already enrolled in.</div>
    </div>
    <button class="btn" type="submit">Submit request</button>
  </form>
  <?php endif; ?>
</div>

<div class="panel">
  <h2>Your pending requests</h2>
  <?php if (!$pending): ?>
    <p class="lede">You have no requests awaiting review.</p>
  <?php else: ?>
  <div class="tablewrap">
    <table>
      <thead><tr><th class="num">#</th><th>Trial</th><th>Site</th>
                 <th>Status</th><th>Action</th></tr></thead>
      <tbody>
      <?php foreach ($pending as $p): ?>
        <tr>
          <td class="num"><?= (int)$p['enrollment_id'] ?></td>
          <td><?= h($p['brief_title']) ?><div class="hint"><?= h($p['nct_id']) ?></div></td>
          <td><?= h($p['facility_name']) ?><div class="hint"><?= h($p['city']) ?></div></td>
          <td><span class="chip screening">SCREENING</span></td>
          <td>
            <form method="post" action="request_trial.php"
                  onsubmit="return confirm('Cancel this screening request?');">
              <input type="hidden" name="action" value="cancel">
              <input type="hidden" name="enrollment_id" value="<?= (int)$p['enrollment_id'] ?>">
              <button class="btn danger small" type="submit">Cancel request</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <p class="hint">Once a coordinator accepts a request it becomes an enrollment
    and can no longer be cancelled here; it has to be withdrawn instead, so the
    record and its reason are kept.</p>
  <?php endif; ?>
</div>

<div class="panel">
  <h2>Your contact details</h2>
  <p class="lede">The number a coordinator uses to reach you about screening
  and visits.</p>
  <form class="filters" method="post" action="request_trial.php">
    <input type="hidden" name="action" value="contact">
    <div class="field">
      <label for="phone">Telephone</label>
      <input type="text" name="phone" id="phone" value="<?= h($me['phone']) ?>"
             placeholder="555-0123">
    </div>
    <button class="btn" type="submit">Save</button>
  </form>
</div>

<?php include __DIR__ . '/footer.php'; ?>
