<?php
/**
 * report.php — the investigator's cross-site enrollment report.
 *
 * This is the one view in the application that deliberately crosses the site
 * boundary, which is why only the PI and ADMIN roles can reach it. It is a
 * five-table join with grouping, so it also serves as the aggregate query the
 * handout asks for.
 */
require_once __DIR__ . '/auth.php';
require_can('enrollment_report');

$studies = q("SELECT nct_id, brief_title FROM STUDY ORDER BY brief_title");
$nct     = $_GET['nct_id'] ?? ($studies[0]['nct_id'] ?? '');
// The earliest enrolled_date in the data is 2020-01-04, so the default window
// opens before it and the report shows every enrollment until narrowed.
$from    = $_GET['from'] ?? '2020-01-01';
$to      = $_GET['to']   ?? date('Y-m-d');

$study = $nct ? q1('SELECT s.*, sp.sponsor_name
                      FROM STUDY s JOIN SPONSOR sp ON sp.sponsor_id = s.sponsor_id
                     WHERE s.nct_id = ?', [$nct]) : null;

$rows = [];
if ($study) {
    $rows = q("SELECT si.site_id, si.facility_name, si.city, si.state,
                      ss.site_status,
                      COUNT(e.enrollment_id)                                  AS total,
                      SUM(e.status = 'ENROLLED')                              AS enrolled,
                      SUM(e.status = 'COMPLETED')                             AS completed,
                      SUM(e.status = 'SCREENING')                             AS screening,
                      SUM(e.status = 'WITHDRAWN')                             AS withdrawn,
                      COUNT(DISTINCT v.visit_id)                              AS visits
                 FROM STUDY_SITE ss
                 JOIN SITE si       ON si.site_id = ss.site_id
            LEFT JOIN ENROLLMENT e  ON e.nct_id  = ss.nct_id
                                   AND e.site_id = ss.site_id
                                   AND (e.enrolled_date IS NULL
                                        OR e.enrolled_date BETWEEN ? AND ?)
            LEFT JOIN VISIT v       ON v.enrollment_id = e.enrollment_id
                WHERE ss.nct_id = ?
             GROUP BY si.site_id, si.facility_name, si.city, si.state, ss.site_status
             ORDER BY enrolled DESC, si.facility_name",
             [$from, $to, $nct]);
}

// Each site's bar shows what that site has contributed towards the trial's
// own target. Dividing the target by the number of sites was misleading:
// several trials here have a target smaller than their site count, which made
// every site with a single enrollment read "100%".
$target    = $study ? (int)$study['enrollment_target'] : 0;
$grand     = ['total'=>0,'enrolled'=>0,'completed'=>0,'screening'=>0,'withdrawn'=>0,'visits'=>0];
foreach ($rows as $r) {
    foreach ($grand as $k => $_) { $grand[$k] += (int)$r[$k]; }
}

$page = 'Enrollment report';
include __DIR__ . '/header.php';
?>
<h1>Cross-site enrollment report</h1>
<p class="lede">Enrollment progress for one trial across every site that hosts
it. Joins five relations &mdash; STUDY_SITE, SITE, ENROLLMENT, VISIT and STUDY
&mdash; and groups by site. Sites with no enrollments yet still appear, because
the join to ENROLLMENT is an outer join.</p>

<div class="panel">
  <form class="filters" method="get" action="report.php">
    <div class="field wide">
      <label for="nct_id">Trial</label>
      <select name="nct_id" id="nct_id">
        <?php foreach ($studies as $s): ?>
          <option value="<?= h($s['nct_id']) ?>"<?= $s['nct_id'] === $nct ? ' selected' : '' ?>>
            <?= h($s['brief_title']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="field"><label for="from">Enrolled from</label>
      <input type="date" name="from" id="from" value="<?= h($from) ?>"></div>
    <div class="field"><label for="to">to</label>
      <input type="date" name="to" id="to" value="<?= h($to) ?>"></div>
    <button class="btn" type="submit">Generate</button>
  </form>
</div>

<?php if (!$study): ?>
  <div class="notice warn">No trial selected.</div>
<?php else: ?>
  <div class="panel">
    <h2><?= h($study['brief_title']) ?></h2>
    <p class="lede">
      <?= h($study['nct_id']) ?> &middot;
      <?= h(phase_label($study['phase'])) ?> &middot;
      <?= h($study['sponsor_name']) ?> &middot;
      status <span class="chip <?= chip_class($study['overall_status']) ?>"><?= h($study['overall_status']) ?></span>
      <?php if ($target): ?>&middot; target <strong><?= $target ?></strong>
        participants across <?= count($rows) ?> site<?= count($rows)===1?'':'s' ?><?php endif; ?>
    </p>
  </div>

  <?php if (!$rows): ?>
    <div class="notice warn">This trial has no sites recorded.</div>
  <?php else: ?>
  <div class="tablewrap">
    <table>
      <thead><tr>
        <th>Site</th><th>Site status</th>
        <th class="num">Enrolled</th><th class="num">Completed</th>
        <th class="num">Screening</th><th class="num">Withdrawn</th>
        <th class="num">Visits</th><th>Progress to target</th>
      </tr></thead>
      <tbody>
      <?php foreach ($rows as $r):
        $active = (int)$r['enrolled'] + (int)$r['completed'];
        $pct    = $target ? min(100, (int)round(100 * $active / $target)) : 0; ?>
        <tr>
          <td><?= h($r['facility_name']) ?>
              <div class="hint"><?= h($r['city']) ?><?= $r['state'] ? ', ' . h($r['state']) : '' ?></div></td>
          <td><?php if ($r['site_status']): ?>
                <span class="chip <?= chip_class($r['site_status']) ?>">
                  <?= h($r['site_status']) ?></span>
              <?php else: ?><span class="null">—</span><?php endif; ?></td>
          <td class="num"><?= (int)$r['enrolled'] ?></td>
          <td class="num"><?= (int)$r['completed'] ?></td>
          <td class="num"><?= (int)$r['screening'] ?></td>
          <td class="num"><?= (int)$r['withdrawn'] ?></td>
          <td class="num"><?= (int)$r['visits'] ?></td>
          <td><span class="meter"><b style="width:<?= $pct ?>%"></b></span>
              <div class="hint"><?= $active ?> of the <?= $target ?: '—' ?>
                 wanted<?= $target ? ' (' . $pct . '%)' : '' ?></div></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
      <tbody>
        <tr style="border-top:2px solid #c9d2db;font-weight:700;background:#f7f9fb">
          <td>All sites</td><td></td>
          <td class="num"><?= $grand['enrolled'] ?></td>
          <td class="num"><?= $grand['completed'] ?></td>
          <td class="num"><?= $grand['screening'] ?></td>
          <td class="num"><?= $grand['withdrawn'] ?></td>
          <td class="num"><?= $grand['visits'] ?></td>
          <td><?php if ($target): $tp = min(100,(int)round(100*($grand['enrolled']+$grand['completed'])/$target)); ?>
                <span class="meter"><b style="width:<?= $tp ?>%"></b></span>
                <div class="hint"><?= $tp ?>% of <?= $target ?></div>
              <?php endif; ?></td>
        </tr>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
<?php endif; ?>

<?php include __DIR__ . '/footer.php'; ?>
