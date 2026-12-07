<?php
/**
 * config.php — the single place database credentials live.
 *
 * SUBMISSION NOTE: the password below has been replaced with a placeholder,
 * as required by the milestone handout. Set it to the real password of the
 * MySQL account before running the application.
 */

// DB_NAME is whatever database the CS account was given. Task C's create.sql
// does not issue CREATE DATABASE, because an account on the department server
// gets one database and cannot make others, so this has to match the database
// the two Task C scripts were run against.
define('DB_HOST', getenv('TRIAL_DB_HOST') ?: 'localhost');
define('DB_NAME', getenv('TRIAL_DB_NAME') ?: 'trial_tracker');
define('DB_USER', getenv('TRIAL_DB_USER') ?: 'trialapp');

// Edit the placeholder below, or leave it and export TRIAL_DB_PASS instead.
// Reading the environment first means the real password never has to be
// written into a file that gets submitted.
define('DB_PASS', getenv('TRIAL_DB_PASS') ?: 'YOUR_PASSWORD_HERE');

define('DB_CHARSET', 'utf8mb4');

// Shown in the page header so a grader can tell which database is in use.
define('APP_NAME', 'Multi-Site Clinical Trial Enrollment Tracker');
