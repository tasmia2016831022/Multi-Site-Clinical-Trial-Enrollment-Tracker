<?php
if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once __DIR__ . '/auth.php';
$u = current_user();
$page = $page ?? '';
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h($page ? "$page — " . APP_NAME : APP_NAME) ?></title>
<link rel="stylesheet" href="style.css">
</head>
<body>
<header class="topbar">
  <div class="wrap">
    <a class="brand" href="index.php">Trial Enrollment Tracker</a>
    <div class="who">
      <?php if ($u): ?>
        <span class="role role-<?= h(strtolower($u['role'])) ?>"><?= h($u['role']) ?></span>
        <span class="name"><?= h($u['full_name']) ?></span>
        <?php if ($u['facility_name']): ?>
          <span class="site"><?= h($u['facility_name']) ?></span>
        <?php endif; ?>
        <a class="switch" href="index.php?switch=1">Switch role</a>
      <?php else: ?>
        <span class="role role-guest">No role selected</span>
      <?php endif; ?>
    </div>
  </div>
</header>

<?php if ($u): ?>
<nav class="mainnav">
  <div class="wrap">
    <a href="search_trials.php"<?= $page==='Find a trial'?' class="on"':'' ?>>Find a trial</a>
    <?php if (can('view_own_enrollments')): ?>
      <a href="my_enrollments.php"<?= $page==='My enrollments'?' class="on"':'' ?>>My enrollments</a>
    <?php endif; ?>
    <?php if (can('request_enrollment')): ?>
      <a href="request_trial.php"<?= $page==='Request a trial'?' class="on"':'' ?>>Request a trial</a>
    <?php endif; ?>
    <?php if (can('view_site_enrollments')): ?>
      <a href="enrollments.php"<?= $page==='Enrollments'?' class="on"':'' ?>>Enrollments</a>
    <?php endif; ?>
    <?php if (can('manage_visits')): ?>
      <a href="visits.php"<?= $page==='Visits'?' class="on"':'' ?>>Visits</a>
    <?php endif; ?>
    <?php if (can('enrollment_report')): ?>
      <a href="report.php"<?= $page==='Enrollment report'?' class="on"':'' ?>>Report</a>
    <?php endif; ?>
    <?php if (can('browse')): ?>
      <a href="browse.php"<?= $page==='Browse tables'?' class="on"':'' ?>>Browse tables</a>
    <?php endif; ?>
  </div>
</nav>
<?php endif; ?>

<main class="wrap">
<?php foreach (take_flashes() as $f): ?>
  <div class="notice <?= h($f['kind']) ?>"><?= $f['msg'] ?></div>
<?php endforeach; ?>
