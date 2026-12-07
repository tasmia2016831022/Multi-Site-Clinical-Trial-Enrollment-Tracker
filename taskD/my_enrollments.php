<?php
/**
 * my_enrollments.php — a participant sees their own record and nothing else.
 *
 * The participant_id comes from the session, never from the query string, so
 * there is no parameter to tamper with in order to read someone else's data.
 */
require_once __DIR__ . '/auth.php';
require_can('view_own_enrollments');

$me = current_participant();

$rows = $visits = [];
if ($me) {
    // site_contact_email lives on STUDY_SITE, not on SITE: it is the address of
    // the coordinator for THIS study at THIS site, so it is reached through the
    // (nct_id, site_id) pair rather than through the site alone. That is the
    // dependency Task A examines when it checks STUDY_SITE against BCNF.
    $rows = q("SELECT e.enrollment_id, e.status, e.enrolled_date,
                      e.withdrawal_reason,
                      s.nct_id, s.brief_title, s.phase,
                      si.facility_name, si.city, si.state,
                      ss.site_contact_email, ss.site_status,
                      (SELECT COUNT(*) FROM VISIT v
                        WHERE v.enrollment_id = e.enrollment_id) AS visit_count
                 FROM ENROLLMENT e
                 JOIN STUDY s       ON s.nct_id   = e.nct_id
                 JOIN SITE  si      ON si.site_id = e.site_id
            LEFT JOIN STUDY_SITE ss ON ss.nct_id  = e.nct_id
                                   AND ss.site_id = e.site_id
                WHERE e.participant_id = ?
                ORDER BY FIELD(e.status,'ENROLLED','SCREENING','COMPLETED','WITHDRAWN'),
                         s.brief_title", [$me['participant_id']]);

    $visits = q("SELECT v.visit_id, v.scheduled_date, v.attended, v.notes,
                        s.brief_title
                   FROM VISIT v
                   JOIN ENROLLMENT e ON e.enrollment_id = v.enrollment_id
                   JOIN STUDY s      ON s.nct_id        = e.nct_id
                  WHERE e.participant_id = ?
                  ORDER BY v.scheduled_date DESC
                  LIMIT 25", [$me['participant_id']]);
}

$page = 'My enrollments';
include __DIR__ . '/header.php';
?>
<h1>My enrollments</h1>

<?php if (!$me): ?>
  <div class="notice warn">This account has no participant record attached, so
  there is nothing to show. Choose a different participant from the landing
  page.</div>
<?php else: ?>
  <p class="lede">Everything recorded about your participation. Only you and
  the coordinators at your enrolling site can see these rows. The contact
  address is the coordinator for that trial at that site, which is why it comes
  from STUDY_SITE rather than from SITE.</p>

  <?php if (!$rows): ?>
    <div class="notice info">You are not enrolled in any trial yet.
      <a href="search_trials.php">Find a trial</a> to get started.</div>
  <?php else: ?>
  <div class="tablewrap">
    <table>
      <thead><tr>
        <th>Trial</th><th>Registry ID</th><th>Status</th><th>Enrolled</th>
        <th>Site</th><th class="num">Visits</th><th>Contact</th>
      </tr></thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td><?= h($r['brief_title']) ?>
              <?php if ($r['withdrawal_reason']): ?>
                <div class="hint">Withdrawn: <?= h($r['withdrawal_reason']) ?></div>
              <?php endif; ?></td>
          <td><?= h($r['nct_id']) ?></td>
          <td><span class="chip <?= chip_class($r['status']) ?>">
                <?= h($r['status']) ?></span></td>
          <td><?= $r['enrolled_date']
                  ? h($r['enrolled_date'])
                  : '<span class="null">not yet</span>' ?></td>
          <td><?= h($r['facility_name']) ?><div class="hint"><?= h($r['city']) ?></div></td>
          <td class="num"><?= (int)$r['visit_count'] ?></td>
          <td><?= $r['site_contact_email']
                  ? h($r['site_contact_email'])
                  : '<span class="null">—</span>' ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>

  <?php if ($visits): ?>
  <h2>Visit history</h2>
  <div class="tablewrap">
    <table>
      <thead><tr><th>Date</th><th>Trial</th><th>Attended</th><th>Notes</th></tr></thead>
      <tbody>
      <?php foreach ($visits as $v): ?>
        <tr>
          <td><?= h($v['scheduled_date']) ?></td>
          <td><?= h($v['brief_title']) ?></td>
          <td><?= $v['attended'] === null ? '<span class="null">scheduled</span>'
                 : ($v['attended'] ? 'Yes' : 'No') ?></td>
          <td><?= $v['notes'] ? h($v['notes']) : '<span class="null">—</span>' ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
<?php endif; ?>

<?php include __DIR__ . '/footer.php'; ?>
