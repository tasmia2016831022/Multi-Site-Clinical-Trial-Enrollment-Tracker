-- Create the database
--USE gnemer_1; or what ever database yours is called that CSC gave access to

-- Create Tables --
-- Create SPONSOR
CREATE TABLE IF NOT EXISTS SPONSOR (
    sponsor_id INT NOT NULL,
    sponsor_name VARCHAR(200) NOT NULL UNIQUE ,
    sponsor_class VARCHAR(20) NOT NULL,
    PRIMARY KEY (sponsor_id)
);

-- Create SITE
CREATE TABLE IF NOT EXISTS SITE (
    site_id INT AUTO_INCREMENT NOT NULL,
    facility_name VARCHAR(200) NOT NULL,
    city VARCHAR(60) NOT NULL,
    state VARCHAR(60) DEFAULT NULL, --char(2)
    country VARCHAR(60) NOT NULL,
    PRIMARY KEY (site_id)
);

-- Create CONDITION
CREATE TABLE IF NOT EXISTS `CONDITION` (
    condition_id INT AUTO_INCREMENT NOT NULL,
    condition_name VARCHAR(150) UNIQUE NOT NULL,
    PRIMARY KEY (condition_id)
);

-- Create STUDY
CREATE TABLE IF NOT EXISTS STUDY (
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
CREATE TABLE IF NOT EXISTS STUDY_SITE (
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
CREATE TABLE IF NOT EXISTS STUDY_CONDITION (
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
CREATE TABLE IF NOT EXISTS APP_USER (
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
CREATE TABLE IF NOT EXISTS PARTICIPANT (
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
CREATE TABLE IF NOT EXISTS ENROLLMENT (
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
CREATE TABLE IF NOT EXISTS VISIT (
    visit_id INT AUTO_INCREMENT NOT NULL,
    enrollment_id INT NOT NULL,
    scheduled_date DATE NOT NULL,
    attended BOOLEAN DEFAULT NULL,
    notes VARCHAR(500) DEFAULT NULL,
    PRIMARY KEY (visit_id),
    FOREIGN KEY (enrollment_id) REFERENCES ENROLLMENT(enrollment_id)
                                 ON DELETE CASCADE
                                 ON UPDATE CASCADE
);