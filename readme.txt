Multi-Site Clinical Trial Enrollment Tracker
TASK C
-----

The data was generated using a combination of real and synthetic data. 
Data about the clinical trials in STUDY is mostly real data pulled from real NIH clinical trials found on https://clinicalstudies.info.nih.gov and manipulated in python via pandas. That includes data pertaining to nct_id, brief_title, overall_status, start_date, and enrollment_target. Other information is also real including the condition being studied, the sites the study is being hosted at, and sponsor information. Ids like enrollment_id, visit_id, and participant_id are generated sequentially. Information regarding personal information is either synthetically or manually generated. Information like names, emails, dates of birth are generated via the Faker python package. Some information that has a set of designation like VISIT.attended (boolean) is randomly assigned to a given category. Some information including phone numbers and user passwords are manually generated. 

To run files create.sql and load.sql a database must be already created. These files were tested using the mySQL database servers provided by CS IT and run in DataGrip. The database must already be created to create the tables and load the data. You can change `USE gnemer_1;` at the top of both files to reference the correct database you would like to use. In addition, the file paths in the load.sql may change depending on how the folder containing the csvs are downloaded. You may have to manually change the paths of all the csvs in load.sql to fit how the files are stored on your computer.

The csvs that should be downloaded in the folder "fixed_milestone3_csvs". The csvs in that folder should include:
- sponsor.csv
- site.csv
- condition.csv
- study.csv
- study_site.csv
- study_condition.csv
- app_user.csv
- participant.csv
- enrollment.csv
- visit.csv

