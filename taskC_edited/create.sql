-- =====================================================================
--  Multi-Site Clinical Trial Enrollment Tracker - Task C
--  create.sql : builds the ten-relation schema from Task A
--
--  Run from inside taskC/ with a database selected, e.g.
--      mysql -u <user> -p <dbname> < create.sql
--  or uncomment the USE line below and set it to your database.
--  Note the space after the dashes: MySQL only treats "--" as a comment
--  when whitespace follows it.
--
--  The script is re-runnable: every table is dropped first, children
--  before parents, so a second run rebuilds rather than silently skipping.
-- =====================================================================

-- USE gnemer_1;

-- ---- drop in reverse dependency order --------------------------------
DROP TABLE IF EXISTS VISIT;
DROP TABLE IF EXISTS ENROLLMENT;
DROP TABLE IF EXISTS PARTICIPANT;
DROP TABLE IF EXISTS APP_USER;
DROP TABLE IF EXISTS STUDY_CONDITION;
DROP TABLE IF EXISTS STUDY_SITE;
DROP TABLE IF EXISTS STUDY;
DROP TABLE IF EXISTS `CONDITION`;
DROP TABLE IF EXISTS SITE;
DROP TABLE IF EXISTS SPONSOR;

-- Create Tables --
-- Create SPONSOR
CREATE TABLE SPONSOR (
    sponsor_id INT NOT NULL,
    sponsor_name VARCHAR(200) NOT NULL UNIQUE ,
    sponsor_class VARCHAR(20) NOT NULL,
    PRIMARY KEY (sponsor_id)
);

-- Create SITE
CREATE TABLE SITE (
    site_id INT AUTO_INCREMENT NOT NULL,
    facility_name VARCHAR(200) NOT NULL,
    city VARCHAR(60) NOT NULL,
    state VARCHAR(60) DEFAULT NULL,   -- two-letter code; VARCHAR keeps non-US sites open
    country VARCHAR(60) NOT NULL,
    PRIMARY KEY (site_id)
);

-- Create CONDITION
CREATE TABLE `CONDITION` (
    condition_id INT AUTO_INCREMENT NOT NULL,
    condition_name VARCHAR(150) UNIQUE NOT NULL,
    PRIMARY KEY (condition_id)
);

-- Create STUDY
CREATE TABLE STUDY (
    nct_id CHAR(11) NOT NULL,
    brief_title VARCHAR(300) NOT NULL,
    phase VARCHAR(20) DEFAULT NULL,
    overall_status VARCHAR(30) NOT NULL,
    start_date DATE DEFAULT NULL,
    enrollment_target INT DEFAULT NULL,
    sponsor_id INT NOT NULL,
    PRIMARY KEY (nct_id),
    FOREIGN KEY (sponsor_id) REFERENCES SPONSOR(sponsor_id)
                                 ON DELETE RESTRICT
                                 ON UPDATE CASCADE
);

-- Create STUDY_SITE
CREATE TABLE STUDY_SITE (
    nct_id CHAR(11) NOT NULL,
    site_id INT NOT NULL,
    site_status VARCHAR(30) DEFAULT NULL,
    site_contact_email VARCHAR(100) DEFAULT NULL,
    PRIMARY KEY (nct_id, site_id),
    FOREIGN KEY (nct_id) REFERENCES STUDY(nct_id)
                                      ON DELETE CASCADE
                                      ON UPDATE CASCADE,
    FOREIGN KEY (site_id) REFERENCES SITE(site_id)
                                      ON DELETE CASCADE
                                      ON UPDATE CASCADE
);

-- Create STUDY_CONDITION
CREATE TABLE STUDY_CONDITION (
    nct_id CHAR(11) NOT NULL,
    condition_id INT NOT NULL,
    PRIMARY KEY (nct_id, condition_id),
    FOREIGN KEY (nct_id) REFERENCES STUDY(nct_id)
                                           ON DELETE CASCADE
                                           ON UPDATE CASCADE,
    FOREIGN KEY (condition_id) REFERENCES `CONDITION`(condition_id)
                                           ON DELETE RESTRICT
                                           ON UPDATE CASCADE
);

-- Create APP_USER
CREATE TABLE APP_USER (
    user_id INT NOT NULL AUTO_INCREMENT,
    email VARCHAR(100) UNIQUE NOT NULL ,
    password_hash CHAR(60) NOT NULL,
    full_name VARCHAR(100) NOT NULL,
    role VARCHAR(20) NOT NULL,
    site_id INT DEFAULT NULL,
    PRIMARY KEY (user_id),
    FOREIGN KEY (site_id) REFERENCES SITE(site_id)
                                    ON DELETE SET NULL
                                    ON UPDATE CASCADE,
    CONSTRAINT check_role CHECK (role IN ('COORDINATOR', 'PI', 'ADMIN', 'PARTICIPANT'))
);

-- Create PARTICIPANT()
CREATE TABLE PARTICIPANT (
    participant_id INT NOT NULL AUTO_INCREMENT,
    user_id INT UNIQUE NOT NULL,
    date_of_birth DATE NOT NULL,
    sex CHAR(1) NOT NULL,
    phone VARCHAR(20) DEFAULT NULL,
    PRIMARY KEY (participant_id),
    FOREIGN KEY (user_id) REFERENCES APP_USER(user_id)
                                       ON DELETE CASCADE
                                       ON UPDATE CASCADE,
    CONSTRAINT check_sex CHECK (sex IN ('M', 'F', 'O'))
);

-- Create ENROLLMENT()
CREATE TABLE ENROLLMENT (
    enrollment_id INT NOT NULL AUTO_INCREMENT,
    participant_id INT NOT NULL,
    nct_id CHAR(11) NOT NULL,
    site_id INT NOT NULL,
    status VARCHAR(20) NOT NULL,
    enrolled_date DATE DEFAULT NULL,
    withdrawal_reason VARCHAR(255) DEFAULT NULL,
    PRIMARY KEY (enrollment_id),
    FOREIGN KEY (participant_id) REFERENCES PARTICIPANT(participant_id)
                                      ON DELETE RESTRICT
                                      ON UPDATE CASCADE,
    FOREIGN KEY (nct_id) REFERENCES STUDY(nct_id)
                                      ON DELETE RESTRICT
                                      ON UPDATE CASCADE,
    FOREIGN KEY (site_id) REFERENCES SITE(site_id)
                                      ON DELETE RESTRICT
                                      ON UPDATE CASCADE,
    CONSTRAINT check_status CHECK (status IN ('SCREENING', 'ENROLLED', 'COMPLETED', 'WITHDRAWN')),
    CONSTRAINT only_withdrawal CHECK (status = 'WITHDRAWN' OR withdrawal_reason IS NULL),
    CONSTRAINT unique_participant_trial UNIQUE (participant_id, nct_id)
);

-- Create Visit()
CREATE TABLE VISIT (
    visit_id INT AUTO_INCREMENT NOT NULL,
    enrollment_id INT NOT NULL,
    scheduled_date DATE NOT NULL,
    attended BOOLEAN DEFAULT NULL,
    notes VARCHAR(500) DEFAULT NULL,
    PRIMARY KEY (visit_id),
    -- Task A: (enrollment_id, scheduled_date) is the second candidate key,
    -- one visit per enrollment per day
    CONSTRAINT unique_visit_slot UNIQUE (enrollment_id, scheduled_date),
    FOREIGN KEY (enrollment_id) REFERENCES ENROLLMENT(enrollment_id)
                                 ON DELETE CASCADE
                                 ON UPDATE CASCADE
);