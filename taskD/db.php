<?php
/**
 * db.php — PDO connection plus the small helpers every page uses.
 *
 * Two rules are enforced from here rather than being left to each page:
 *   1. every statement that embeds user-supplied values is prepared, and
 *   2. the user never sees a raw database error message.
 */
require_once __DIR__ . '/config.php';

function db(): PDO
{
    static $pdo = null;
    if ($pdo !== null) {
        return $pdo;
    }
    $dsn = sprintf('mysql:host=%s;dbname=%s;charset=%s',
                   DB_HOST, DB_NAME, DB_CHARSET);
    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            // Real prepared statements, not strings interpolated by the driver.
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    } catch (PDOException $e) {
        // The detail goes to the server log; the visitor gets a plain sentence.
        error_log('DB connect failed: ' . $e->getMessage());
        http_response_code(500);
        exit('<p style="font-family:sans-serif;padding:2rem">'
           . 'The application cannot reach its database right now. '
           . 'Check the credentials in <code>config.php</code>.</p>');
    }
    return $pdo;
}

/** Run a prepared SELECT and return every row. */
function q(string $sql, array $params = []): array
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st->fetchAll();
}

/** Run a prepared SELECT and return the first row, or null. */
function q1(string $sql, array $params = []): ?array
{
    $rows = q($sql, $params);
    return $rows ? $rows[0] : null;
}

/**
 * Run a prepared INSERT/UPDATE/DELETE.
 * Returns [ok, message] so the caller can show feedback either way.
 * Constraint violations are translated into sentences a user can act on.
 */
function exec_write(string $sql, array $params = []): array
{
    try {
        $st = db()->prepare($sql);
        $st->execute($params);
        return [true, $st->rowCount()];
    } catch (PDOException $e) {
        error_log('DB write failed: ' . $e->getMessage());
        return [false, friendly_db_error($e)];
    }
}

function friendly_db_error(PDOException $e): string
{
    $code = $e->errorInfo[1] ?? 0;
    switch ($code) {
        case 1062:
            // Two UNIQUE constraints in Task C reach this branch:
            //   ENROLLMENT.unique_participant_trial (participant_id, nct_id)
            //   VISIT.unique_visit_slot            (enrollment_id, scheduled_date)
            return 'That record already exists. '
                 . 'A participant can be enrolled in a given trial only once, '
                 . 'and an enrollment can have only one visit on a given date.';
        case 1451:
            return 'This record cannot be deleted because other records still '
                 . 'refer to it. Clinical history is kept deliberately: '
                 . 'withdraw the enrollment instead of deleting it.';
        case 1452:
            return 'One of the values you chose refers to a record that does '
                 . 'not exist. Please pick from the lists provided.';
        case 3819:   // CHECK constraint failed
        case 4025:
            return 'That combination is not allowed by the rules of the '
                 . 'database. A withdrawal must carry a reason, and only a '
                 . 'withdrawal may carry one.';
        default:
            return 'The operation could not be completed. '
                 . 'Nothing was changed.';
    }
}

/** Escape for HTML output. Short name because it is used constantly. */
function h($v): string
{
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

/* ---------------------------------------------------------------------
   Registry vocabularies.

   Task C stores the ClinicalTrials.gov vocabularies exactly as the
   registry publishes them: upper case with underscores, for example
   ACTIVE_NOT_RECRUITING and EARLY_PHASE1. Those are the values that go
   into every WHERE clause and every form value, unchanged. The three
   helpers below exist only to render them, so that no page has to hold
   a private copy of the vocabulary.
   --------------------------------------------------------------------- */

/** CSS class for a status chip: letters only, lower case. */
function chip_class(?string $v): string
{
    return strtolower(preg_replace('/[^A-Za-z]/', '', (string)$v));
}

/** ACTIVE_NOT_RECRUITING -> "Active not recruiting". */
function status_label(?string $v): string
{
    if ($v === null || $v === '') {
        return '—';
    }
    return ucfirst(strtolower(str_replace('_', ' ', $v)));
}

/** EARLY_PHASE1 -> "Early phase 1"; PHASE1|PHASE2 -> "Phase 1 / Phase 2". */
function phase_label(?string $v): string
{
    if ($v === null || $v === '') {
        return 'not recorded';
    }
    if ($v === 'NA') {
        return 'Not applicable';
    }
    $parts = [];
    foreach (explode('|', $v) as $p) {
        $p = str_replace('_', ' ', $p);
        $parts[] = ucfirst(strtolower(preg_replace('/(\d+)$/', ' $1', $p)));
    }
    return implode(' / ', $parts);
}

/** Remember a one-off message across a redirect. */
function flash(string $kind, string $msg): void
{
    $_SESSION['flash'][] = ['kind' => $kind, 'msg' => $msg];
}

function take_flashes(): array
{
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

/**
 * The whitelist of relations the Browse page may show.
 *
 * A table name cannot be supplied as a bound parameter — prepared statements
 * parameterise values, not identifiers — so the name arriving in the query
 * string is checked against this list and the literal from the list is what
 * reaches the SQL. That is what keeps `browse.php?t=...` from being an
 * injection point.
 *
 * Keys are the table names exactly as Task C creates them, in UPPER_SNAKE.
 * Every use back-quotes the name, which is also what makes the relation
 * CONDITION reachable at all: CONDITION is a reserved word in MySQL.
 *
 * 'order' is a safe ORDER BY clause, also a literal from this file.
 */
function browsable_tables(): array
{
    return [
        'SPONSOR'         => ['order' => 'sponsor_id'],
        'SITE'            => ['order' => 'site_id'],
        'CONDITION'       => ['order' => 'condition_id'],
        'STUDY'           => ['order' => 'nct_id'],
        'STUDY_SITE'      => ['order' => 'nct_id, site_id'],
        'STUDY_CONDITION' => ['order' => 'nct_id, condition_id'],
        'APP_USER'        => ['order' => 'user_id'],
        'PARTICIPANT'     => ['order' => 'participant_id'],
        'ENROLLMENT'      => ['order' => 'enrollment_id'],
        'VISIT'           => ['order' => 'visit_id'],
    ];
}
