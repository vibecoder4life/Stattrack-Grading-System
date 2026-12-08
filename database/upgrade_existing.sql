-- Non-destructive migration for existing stattrack_db installations
USE stattrack_v2_db;

ALTER TABLE users
    ADD COLUMN email_verified     TINYINT(1) NOT NULL DEFAULT 1 AFTER role,
    ADD COLUMN verification_token VARCHAR(64) NULL AFTER email_verified,
    ADD COLUMN approval_status    ENUM('approved', 'pending', 'rejected') NOT NULL DEFAULT 'approved' AFTER verification_token;

ALTER TABLE assessments
    ADD COLUMN access_password   VARCHAR(255) NULL AFTER description,
    ADD COLUMN attachment_path   VARCHAR(255) NULL AFTER access_password,
    ADD COLUMN allow_file_upload TINYINT(1) NOT NULL DEFAULT 0 AFTER attachment_path;

ALTER TABLE questions
    ADD COLUMN question_type  ENUM('multiple_choice', 'true_false', 'identification') NOT NULL DEFAULT 'multiple_choice' AFTER assessment_id,
    MODIFY COLUMN option_a    VARCHAR(255) NULL,
    MODIFY COLUMN option_b    VARCHAR(255) NULL,
    MODIFY COLUMN option_c    VARCHAR(255) NULL,
    MODIFY COLUMN option_d    VARCHAR(255) NULL,
    MODIFY COLUMN correct_option VARCHAR(255) NOT NULL,
    ADD COLUMN case_sensitive TINYINT(1) NOT NULL DEFAULT 0 AFTER correct_option;

ALTER TABLE scores
    ADD COLUMN submission_file VARCHAR(255) NULL AFTER remarks;

CREATE TABLE IF NOT EXISTS final_grades (
    final_grade_id  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_id      INT UNSIGNED NOT NULL UNIQUE,
    quiz_avg        DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    exam_avg        DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    overall_percent DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    final_grade     DECIMAL(3,2) NOT NULL DEFAULT 5.00,
    remarks         VARCHAR(20)  NOT NULL DEFAULT 'Failed',
    notes           VARCHAR(255) NULL,
    updated_by      INT UNSIGNED NULL,
    updated_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_final_grades_student FOREIGN KEY (student_id)
        REFERENCES users (user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
