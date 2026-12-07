Multi-Site Clinical Trial Enrollment Tracker
TASK C
=========================================================================

CONTENTS
-------------------------------------------------------------------------
create.sql          Builds the ten-relation schema from Task A.
load.sql            Bulk-loads the data files with LOAD DATA LOCAL INFILE.
readme.txt          This file.

sponsor.csv              22 rows
site.csv                115 rows
condition.csv            49 rows
study.csv                23 rows
study_site.csv          117 rows   (associative)
study_condition.csv      49 rows   (associative)
app_user.csv            241 rows
participant.csv          80 rows
enrollment.csv           80 rows   (associative, with its own attributes)
visit.csv               202 rows

All ten files sit in this directory alongside the two scripts, which is
what the relative file names in load.sql expect.


WHERE THE DATA CAME FROM
-------------------------------------------------------------------------
The data was generated using a combination of real and synthetic data.

Data about the clinical trials in STUDY is mostly real data pulled from
real NIH clinical trials found on https://clinicalstudies.info.nih.gov and
manipulated in python via pandas. That includes data pertaining to nct_id,
brief_title, overall_status, start_date, and enrollment_target. Other
information is also real including the condition being studied, the sites
the study is being hosted at, and sponsor information.

Ids like enrollment_id, visit_id, and participant_id are generated
sequentially. Information regarding personal information is either
synthetically or manually generated. Information like names, emails, and
dates of birth are generated via the Faker python package. Some
information that has a set of designations, such as VISIT.attended
(boolean), is randomly assigned to a given category. Some information
including phone numbers and user passwords is manually generated.

No real personal or sensitive information appears in any file. Email
addresses use the example.com / example.net / example.org domains, which
RFC 2606 reserves for documentation.


TRANSFORMATIONS APPLIED
-------------------------------------------------------------------------
1. Registry vocabularies are kept exactly as the NIH registry publishes
   them, in upper case with underscores: RECRUITING, ACTIVE_NOT_RECRUITING,
   NOT_YET_RECRUITING, COMPLETED, TERMINATED, UNKNOWN. Phases likewise
   read EARLY_PHASE1, PHASE1 .. PHASE4, NA, and combinations such as
   PHASE1|PHASE2.

2. Empty fields in the CSV files mean SQL NULL. load.sql converts them
   with NULLIF(@col, '') for the three columns where a blank is
   meaningful: APP_USER.site_id, ENROLLMENT.enrolled_date and
   ENROLLMENT.withdrawal_reason.

3. Surrogate keys are written explicitly into the files rather than being
   left to AUTO_INCREMENT, so foreign keys line up across files.

4. Every ENROLLMENT row points at a site that genuinely hosts that study,
   that is, the (nct_id, site_id) pair also appears in study_site.csv.
   A foreign key can only check that the study and the site each exist,
   not that the pairing does, so this was enforced when the data was
   produced. It can be verified after loading:

       SELECT COUNT(*) FROM ENROLLMENT e
         LEFT JOIN STUDY_SITE ss
           ON ss.nct_id = e.nct_id AND ss.site_id = e.site_id
        WHERE ss.nct_id IS NULL;          -- expect 0

5. A PARTICIPANT row exists only for an APP_USER whose role is
   PARTICIPANT:

       SELECT COUNT(*) FROM PARTICIPANT p
         JOIN APP_USER u ON u.user_id = p.user_id
        WHERE u.role <> 'PARTICIPANT';    -- expect 0


HOW TO RUN
-------------------------------------------------------------------------
From inside this taskC/ directory, in this order:

    mysql -u <user> -p <dbname> < create.sql
    mysql --local-infile=1 -u <user> -p <dbname> < load.sql

Does the database have to exist first?
    Yes. Neither script issues CREATE DATABASE, because on the CS
    department servers an account is given one database and cannot create
    others. Name your database on the command line as shown above, or
    uncomment the USE line near the top of each script and set it to your
    database:

        -- USE gnemer_1;

    Note the space after the two dashes. MySQL only treats "--" as the
    start of a comment when whitespace follows it, so "--USE" can be sent
    to the server as a statement by some clients and rejected.

Special options
    load.sql uses LOAD DATA LOCAL INFILE, which requires the local_infile
    option on BOTH the client and the server.

      - Client: the --local-infile=1 flag shown above.
      - Server: if the server refuses with

            ERROR 1148 (42000): The used command is not allowed with this
            MySQL version

        enable it for the session with

            SET GLOBAL local_infile = 1;

      - In DataGrip, set allowLoadLocalInfile=true in the driver's
        Advanced settings, and run the scripts with this directory as the
        working directory.

    Both scripts use relative file names, so they must be run from inside
    this directory.

Re-running
    Both scripts are safe to re-run. create.sql drops every table first,
    children before parents, so a second run rebuilds the schema rather
    than silently leaving the old one in place. load.sql can then be run
    again to repopulate.

Load order
    Tables load parents-first: SPONSOR, SITE, CONDITION, STUDY,
    STUDY_SITE, STUDY_CONDITION, APP_USER, PARTICIPANT, ENROLLMENT,
    VISIT. Foreign key checking is left ON for the whole load rather than
    being disabled and restored, so a successful run is itself evidence
    that every foreign key resolves.


NOTE ON RESERVED WORDS
-------------------------------------------------------------------------
CONDITION is a reserved word in MySQL, so the relation name is written
with back quotes everywhere it appears: `CONDITION`. Any query written
against it in Task D must do the same.
