--USE gnemer_1; or or what ever database yours is called that CSC gave access to

LOAD DATA LOCAL INFILE 'Multi-Site-Clinical-Trial-Enrollment-Tracker/fixed_milestone3_csvs/sponsor.csv' INTO TABLE SPONSOR
    FIELDS TERMINATED BY ',' OPTIONALLY ENCLOSED BY '"'
    LINES TERMINATED BY '\n'
    IGNORE 1 LINES
    (sponsor_id, sponsor_name, sponsor_class);

LOAD DATA LOCAL INFILE 'Multi-Site-Clinical-Trial-Enrollment-Tracker/fixed_milestone3_csvs/site.csv' INTO TABLE SITE
    FIELDS TERMINATED BY ',' OPTIONALLY ENCLOSED BY '"'
    LINES TERMINATED BY '\n'
    IGNORE 1 LINES
    (site_id, facility_name, city, state, country);

LOAD DATA LOCAL INFILE 'Multi-Site-Clinical-Trial-Enrollment-Tracker/fixed_milestone3_csvs/condition.csv' INTO TABLE `CONDITION`
    FIELDS TERMINATED BY ',' OPTIONALLY ENCLOSED BY '"'
    LINES TERMINATED BY '\n'
    IGNORE 1 LINES
    (condition_id, condition_name);

LOAD DATA LOCAL INFILE 'Multi-Site-Clinical-Trial-Enrollment-Tracker/fixed_milestone3_csvs/study.csv' INTO TABLE STUDY
    FIELDS TERMINATED BY ',' OPTIONALLY ENCLOSED BY '"'
    LINES TERMINATED BY '\n'
    IGNORE 1 LINES
    (nct_id, brief_title, phase, overall_status, start_date, enrollment_target, sponsor_id);

LOAD DATA LOCAL INFILE 'Multi-Site-Clinical-Trial-Enrollment-Tracker/fixed_milestone3_csvs/study_site.csv' INTO TABLE STUDY_SITE
    FIELDS TERMINATED BY ',' OPTIONALLY ENCLOSED BY '"'
    LINES TERMINATED BY '\n'
    IGNORE 1 LINES
    (nct_id, site_id, site_status, site_contact_email);

LOAD DATA LOCAL INFILE 'Multi-Site-Clinical-Trial-Enrollment-Tracker/fixed_milestone3_csvs/study_condition.csv' INTO TABLE STUDY_CONDITION
    FIELDS TERMINATED BY ',' OPTIONALLY ENCLOSED BY '"'
    LINES TERMINATED BY '\n'
    IGNORE 1 LINES
    (nct_id, condition_id);

LOAD DATA LOCAL INFILE 'Multi-Site-Clinical-Trial-Enrollment-Tracker/fixed_milestone3_csvs/app_user.csv' INTO TABLE APP_USER
    FIELDS TERMINATED BY ',' OPTIONALLY ENCLOSED BY '"'
    LINES TERMINATED BY '\n'
    IGNORE 1 LINES
    (user_id, email, password_hash, full_name, role, @site_id)
    SET site_id = NULLIF(@site_id, '');

LOAD DATA LOCAL INFILE 'Multi-Site-Clinical-Trial-Enrollment-Tracker/fixed_milestone3_csvs/participant.csv' INTO TABLE PARTICIPANT
    FIELDS TERMINATED BY ',' OPTIONALLY ENCLOSED BY '"'
    LINES TERMINATED BY '\n'
    IGNORE 1 LINES
    (participant_id, user_id, date_of_birth, sex, phone);


LOAD DATA LOCAL INFILE 'Multi-Site-Clinical-Trial-Enrollment-Tracker/fixed_milestone3_csvs/enrollment.csv' INTO TABLE ENROLLMENT
    FIELDS TERMINATED BY ',' OPTIONALLY ENCLOSED BY '"'
    LINES TERMINATED BY '\n'
    IGNORE 1 LINES
    (enrollment_id, participant_id, nct_id, site_id, status, @enrolled_date, @withdrawal_reason)
    SET enrolled_date = NULLIF(@enrolled_date, ''),
        withdrawal_reason = NULLIF(@withdrawal_reason, '');


LOAD DATA LOCAL INFILE 'Multi-Site-Clinical-Trial-Enrollment-Tracker/fixed_milestone3_csvs/visit.csv' INTO TABLE VISIT
    FIELDS TERMINATED BY ',' OPTIONALLY ENCLOSED BY '"'
    LINES TERMINATED BY '\n'
    IGNORE 1 LINES
    (visit_id, enrollment_id, @scheduled_date, attended, notes)
    SET scheduled_date = NULLIF(@scheduled_date, '');
