<?php
/**
 * auth.php — who is using the application, and what they may do.
 *
 * The handout does not require a password system, so the landing page lets a
 * grader pick any demo account and the chosen user_id is kept in the session.
 * Everything else in the application reads the role and the home site from
 * here, so the permission rules live in exactly one file.
 *
 * The important rule is site scoping: a COORDINATOR may only see and change
 * records at their own site. That is enforced by binding the session site_id
 * into the WHERE clause of every coordinator query, never by hiding links in
 * the interface.
 */
session_start();
require_once __DIR__ . '/db.php';

function current_user(): ?array
{
    if (empty($_SESSION['user_id'])) {
        return null;
    }
    static $u = null;
    if ($u === null) {
        $u = q1('SELECT u.user_id, u.full_name, u.email, u.role, u.site_id,
                        s.facility_name
                   FROM APP_USER u
              LEFT JOIN SITE s ON s.site_id = u.site_id
                  WHERE u.user_id = ?', [$_SESSION['user_id']]);
    }
    return $u ?: null;
}

function role(): string
{
    $u = current_user();
    return $u ? $u['role'] : 'GUEST';
}

/** The site a coordinator or PI is attached to; null for admins/participants. */
function user_site_id(): ?int
{
    $u = current_user();
    return ($u && $u['site_id'] !== null) ? (int)$u['site_id'] : null;
}

/** The Participant row for a participant account, or null. */
function current_participant(): ?array
{
    $u = current_user();
    if (!$u || $u['role'] !== 'PARTICIPANT') {
        return null;
    }
    return q1('SELECT * FROM PARTICIPANT WHERE user_id = ?', [$u['user_id']]);
}

/**
 * What each role is allowed to do. Capability names are used by both the
 * navigation and the guard at the top of each page, so a hidden link and a
 * blocked page can never disagree.
 */
function can(string $capability): bool
{
    $matrix = [
        'PARTICIPANT' => ['search_trials', 'view_own_enrollments',
                          'request_enrollment'],
        'COORDINATOR' => ['search_trials', 'browse', 'view_site_enrollments',
                          'insert_enrollment', 'update_enrollment',
                          'delete_enrollment', 'manage_visits'],
        'PI'          => ['search_trials', 'browse', 'view_site_enrollments',
                          'view_all_sites', 'enrollment_report',
                          'update_enrollment'],
        'ADMIN'       => ['search_trials', 'browse', 'view_site_enrollments',
                          'view_all_sites', 'enrollment_report',
                          'insert_enrollment', 'update_enrollment',
                          'delete_enrollment', 'manage_visits',
                          'manage_reference'],
        'GUEST'       => ['search_trials'],
    ];
    return in_array($capability, $matrix[role()] ?? [], true);
}

/** Stop a page that the current role may not use. */
function require_can(string $capability): void
{
    if (!can($capability)) {
        http_response_code(403);
        include __DIR__ . '/header.php';
        echo '<div class="notice error"><strong>Not permitted.</strong> '
           . 'The ' . h(role()) . ' role cannot use this page. '
           . 'Choose a different role from the landing page.</div>';
        include __DIR__ . '/footer.php';
        exit;
    }
}
