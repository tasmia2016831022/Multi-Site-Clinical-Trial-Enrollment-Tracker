<?php
/**
 * search_trials.php — search with user-supplied criteria (handout 5.2),
 * and the application's main multi-table join.
 *
 * The query joins six relations: STUDY, SPONSOR, STUDY_CONDITION, CONDITION,
 * STUDY_SITE and SITE. Every filter the user supplies is added as a bound
 * parameter, so the SQL text never contains user input.
 *
 * The phase, trial-status and site-status menus are read from the data rather
 * than written into this file. Task C stores the ClinicalTrials.gov
 * vocabularies verbatim (RECRUITING, ACTIVE_NOT_RECRUITING, EARLY_PHASE1,
 * PHASE1|PHASE2, NA), so a hard-coded menu here would be a second copy of the
 * vocabulary that could drift away from the first.
 */
require_once __DIR__ . '/auth.php';
require_can('search_trials');

$conditions = q('SELECT condition_id, condition_name FROM `CONDITION`
                  ORDER BY condition_name');
$states     = q("SELECT DISTINCT state FROM SITE
                  WHERE state IS NOT NULL ORDER BY state");
// Three STUDY rows carry phase as the empty string rather than NULL, because
// load.sql applies NULLIF to only three columns. Treat '' as missing here, so
// the menu never offers a blank option that collides with "Any phase".
$phases     = q("SELECT DISTINCT phase FROM STUDY
                  WHERE phase IS NOT NULL AND phase <> '' ORDER BY phase");
$statuses   = q("SELECT DISTINCT overall_status AS v FROM STUDY ORDER BY v");
$siteStats  = q("SELECT DISTINCT site_status AS v FROM STUDY_SITE
                  WHERE site_status IS NOT NULL ORDER BY v");

$f = [
  'condition'   => $_GET['condition']   ?? '',
  'state'       => $_GET['state']       ?? '',
  'phase'       => $_GET['phase']       ?? '',
  'status'      => $_GET['status']      ?? 'RECRUITING',
  'site_status' => $_GET['site_status'] ?? 'RECRUITING',
  'keyword'     => trim($_GET['keyword'] ?? ''),
];
$searched = isset($_GET['go']);

$rows = [];
if ($searched) {
    // ---- build the WHERE clause as fragments plus bound values ------------
    $where  = [];
    $params = [];

    if ($f['condition'] !== '') {
        $where[]  = 'c.condition_id = ?';
        $params[] = (int)$f['condition'];
    }
    if ($f['state'] !== '') {
        $where[]  = 'si.state = ?';
        $params[] = $f['state'];
    }
    if ($f['phase'] !== '') {
        $where[]  = 's.phase = ?';
        $params[] = $f['phase'];
    }
    if ($f['status'] !== '') {
        $where[]  = 's.overall_status = ?';
        $params[] = $f['status'];
    }
    if ($f['keyword'] !== '') {
        $where[]  = 's.brief_title LIKE ?';
        $params[] = '%' . $f['keyword'] . '%';   // the % go in the VALUE
    }
    // Site status is a filter the user can see and change, defaulted to
    // RECRUITING because that is what someone looking to join a trial wants.
    // Only four of the 117 STUDY_SITE rows are RECRUITING, so hiding this as a
    // fixed clause would make a wider search look broken rather than empty.
    if ($f['site_status'] !== '') {
        $where[]  = 'ss.site_status = ?';
        $params[] = $f['site_status'];
    }

    $sql = "SELECT s.nct_id,
                   s.brief_title,
                   s.phase,
                   s.overall_status,
                   s.enrollment_target,
                   sp.sponsor_name,
                   GROUP_CONCAT(DISTINCT c.condition_name
                                ORDER BY c.condition_name SEPARATOR ', ') AS conditions,
                   COUNT(DISTINCT si.site_id)                                 AS open_sites,
                   MIN(CONCAT(si.city, ', ', COALESCE(si.state, si.country))) AS example_site,
                   MIN(ss.site_contact_email)                                 AS site_contact
              FROM STUDY s
              JOIN SPONSOR         sp ON sp.sponsor_id  = s.sponsor_id
              JOIN STUDY_CONDITION sc ON sc.nct_id      = s.nct_id
              JOIN `CONDITION`     c  ON c.condition_id = sc.condition_id
              JOIN STUDY_SITE      ss ON ss.nct_id      = s.nct_id
              JOIN SITE            si ON si.site_id     = ss.site_id
             " . ($where ? 'WHERE ' . implode(' AND ', $where) : '') . "
             GROUP BY s.nct_id, s.brief_title, s.phase, s.overall_status,
                      s.enrollment_target, sp.sponsor_name
             ORDER BY open_sites DESC, s.brief_title";

    $rows = q($sql, $params);
}

$page = 'Find a trial';
include __DIR__ . '/header.php';
?>
<h1>Find a trial</h1>
<p class="lede">Searches across six related tables at once &mdash; STUDY, SPONSOR,
STUDY_CONDITION, CONDITION, STUDY_SITE and SITE &mdash; so a trial matches only
if it targets the chosen condition <em>and</em> has a site in the chosen state
whose status matches. Leave a filter blank to ignore it. Status and phase values
are the registry's own, read from the data rather than listed in the code.</p>

<div class="panel">
  <form class="filters" method="get" action="search_trials.php">
    <input type="hidden" name="go" value="1">
    <div class="field wide">
      <label for="condition">Condition</label>
      <select name="condition" id="condition">
        <option value="">Any condition</option>
        <?php foreach ($conditions as $c): ?>
          <option value="<?= (int)$c['condition_id'] ?>"
            <?= (string)$f['condition'] === (string)$c['condition_id'] ? ' selected' : '' ?>>
            <?= h($c['condition_name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="field">
      <label for="state">Site state</label>
      <select name="state" id="state">
        <option value="">Anywhere</option>
        <?php foreach ($states as $s): ?>
          <option value="<?= h($s['state']) ?>"
            <?= $f['state'] === $s['state'] ? ' selected' : '' ?>><?= h($s['state']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="field">
      <label for="phase">Phase</label>
      <select name="phase" id="phase">
        <option value="">Any phase</option>
        <?php foreach ($phases as $p): ?>
          <option value="<?= h($p['phase']) ?>"<?= $f['phase'] === $p['phase'] ? ' selected' : '' ?>>
            <?= h(phase_label($p['phase'])) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="field">
      <label for="status">Trial status</label>
      <select name="status" id="status">
        <option value=""<?= $f['status'] === '' ? ' selected' : '' ?>>Any status</option>
        <?php foreach ($statuses as $st): ?>
          <option value="<?= h($st['v']) ?>"<?= $f['status'] === $st['v'] ? ' selected' : '' ?>>
            <?= h(status_label($st['v'])) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="field">
      <label for="site_status">Site status</label>
      <select name="site_status" id="site_status">
        <option value=""<?= $f['site_status'] === '' ? ' selected' : '' ?>>Any site status</option>
        <?php foreach ($siteStats as $st): ?>
          <option value="<?= h($st['v']) ?>"<?= $f['site_status'] === $st['v'] ? ' selected' : '' ?>>
            <?= h(status_label($st['v'])) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="field wide">
      <label for="keyword">Words in the title</label>
      <input type="text" name="keyword" id="keyword" value="<?= h($f['keyword']) ?>"
             placeholder="e.g. insulin">
    </div>
    <button class="btn" type="submit">Search</button>
    <a class="btn ghost" href="search_trials.php">Reset</a>
  </form>
</div>

<?php if ($searched): ?>
  <p class="count"><strong><?= count($rows) ?></strong>
     trial<?= count($rows) === 1 ? '' : 's' ?> matched.</p>

  <?php if (!$rows): ?>
    <div class="notice warn">No trial matches every filter. Only four of the 117
    study&ndash;site pairings in the data are <strong>RECRUITING</strong>, so
    setting <em>Site status</em> to <em>Any site status</em> is usually what
    widens a search that comes back empty.</div>
  <?php else: ?>
  <div class="tablewrap">
    <table>
      <thead><tr>
        <th>Registry ID</th><th>Title</th><th>Phase</th><th>Sponsor</th>
        <th>Conditions</th><th class="num">Target</th>
        <th class="num">Matching sites</th><th>Example location</th><th>Site contact</th>
      </tr></thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td><?= h($r['nct_id']) ?></td>
          <td><?= h($r['brief_title']) ?></td>
          <td><?= ($r['phase'] ?? '') === ''
                 ? '<span class="null">not recorded</span>'
                 : h(phase_label($r['phase'])) ?></td>
          <td><?= h($r['sponsor_name']) ?></td>
          <td><?= h($r['conditions']) ?></td>
          <td class="num"><?= $r['enrollment_target'] !== null
                 ? (int)$r['enrollment_target'] : '<span class="null">—</span>' ?></td>
          <td class="num"><?= (int)$r['open_sites'] ?></td>
          <td><?= h($r['example_site']) ?></td>
          <td><?= $r['site_contact'] !== null
                 ? h($r['site_contact']) : '<span class="null">—</span>' ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
<?php else: ?>
  <div class="notice info">Choose your filters and press <strong>Search</strong>.
  Both status filters default to <em>RECRUITING</em>, which is what a participant
  looking to join a trial wants.</div>
<?php endif; ?>

<?php include __DIR__ . '/footer.php'; ?>
