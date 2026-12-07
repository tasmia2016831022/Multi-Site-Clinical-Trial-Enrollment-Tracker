-- =====================================================================
--  Task C : load.sql - bulk-loads the CSV data files
--
--  Run AFTER create.sql, from inside taskC/ so the relative file names
--  below resolve:
--      mysql --local-infile=1 -u <user> -p <dbname> < load.sql
--
--  LOAD DATA LOCAL INFILE needs local_infile enabled on BOTH the client
--  and the server; see readme.txt if the server refuses with error 1148.
--  Tables load parents-first so every foreign key resolves on insert.
-- =====================================================================

-- USE gnemer_1;

LOAD DATA LOCAL INFILE 'sponsor.csv' INTO TABLE SPONSOR
    FIELDS TERMINATED BY ',' OPTIONALLY ENCLOSED BY '"'
    LINES TERMINATED BY '\n'
    IGNORE 1 LINES
    (sponsor_id, sponsor_name, sponsor_class);

LOAD DATA LOCAL INFILE 'site.csv' INTO TABLE SITE
    FIELDS TERMINATED BY ',' OPTIONALLY ENCLOSED BY '"'
    LINES TERMINATED BY '\n'
    IGNORE 1 LINES
    (site_id, facility_name, city, state, country);

LOAD DATA LOCAL INFILE 'condition.csv' INTO TABLE `CONDITION`
    FIELDS TERMINATED BY ',' OPTIONALLY ENCLOSED BY '"'
    LINES TERMINATED BY '\n'
    IGNORE 1 LINES
    (condition_id, condition_name);

LOAD DATA LOCAL INFILE 'study.csv' INTO TABLE STUDY
    FIELDS TERMINATED BY ',' OPTIONALLY ENCLOSED BY '"'
    LINES TERMINATED BY '\n'
    IGNORE 1 LINES
    (nct_id, brief_title, phase, overall_status, start_date, enrollment_target, sponsor_id);

LOAD DATA LOCAL INFILE 'study_site.csv' INTO TABLE STUDY_SITE
    FIELDS TERMINATED BY ',' OPTIONALLY ENCLOSED BY '"'
    LINES TERMINATED BY '\n'
    IGNORE 1 LINES
    (nct_id, site_id, site_status, site_contact_email);

LOAD DATA LOCAL INFILE 'study_condition.csv' INTO TABLE STUDY_CONDITION
    FIELDS TERMINATED BY ',' OPTIONALLY ENCLOSED BY '"'
    LINES TERMINATED BY '\n'
    IGNORE 1 LINES
    (nct_id, condition_id);

LOAD DATA LOCAL INFILE 'app_user.csv' INTO TABLE APP_USER
    FIELDS TERMINATED BY ',' OPTIONALLY ENCLOSED BY '"'
    LINES TERMINATED BY '\n'
    IGNORE 1 LINES
    (user_id, email, password_hash, full_name, role, @site_id)
    SET site_id = NULLIF(@site_id, '');

LOAD DATA LOCAL INFILE 'participant.csv' INTO TABLE PARTICIPANT
    FIELDS TERMINATED BY ',' OPTIONALLY ENCLOSED BY '"'
    LINES TERMINATED BY '\n'
    IGNORE 1 LINES
    (participant_id, user_id, date_of_birth, sex, phone);


LOAD DATA LOCAL INFILE 'enrollment.csv' INTO TABLE ENROLLMENT
    FIELDS TERMINATED BY ',' OPTIONALLY ENCLOSED BY '"'
    LINES TERMINATED BY '\n'
    IGNORE 1 LINES
    (enrollment_id, participant_id, nct_id, site_id, status, @enrolled_date, @withdrawal_reason)
    SET enrolled_date = NULLIF(@enrolled_date, ''),
        withdrawal_reason = NULLIF(@withdrawal_reason, '');


LOAD DATA LOCAL INFILE 'visit.csv' INTO TABLE VISIT
    FIELDS TERMINATED BY ',' OPTIONALLY ENCLOSED BY '"'
    LINES TERMINATED BY '\n'
    IGNORE 1 LINES
    (visit_id, enrollment_id, @scheduled_date, attended, notes)
    SET scheduled_date = NULLIF(@scheduled_date, '');
