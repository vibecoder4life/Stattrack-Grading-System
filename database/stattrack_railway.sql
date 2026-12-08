-- Railway / Cloud MySQL import script (no CREATE DATABASE / USE stattrack_db).
-- Select your Railway database (usually `railway`) in your MySQL client before running this file.

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS final_grades;
DROP TABLE IF EXISTS scores;
DROP TABLE IF EXISTS questions;
DROP TABLE IF EXISTS assessments;
DROP TABLE IF EXISTS users;
SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE users (
    user_id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    full_name          VARCHAR(100) NOT NULL,
    username           VARCHAR(50)  NOT NULL UNIQUE,
    email              VARCHAR(100) NOT NULL UNIQUE,
    password_hash      VARCHAR(255) NOT NULL,                 -- password_hash(), never plain text
    role               ENUM('instructor', 'student') NOT NULL DEFAULT 'student',
    email_verified     TINYINT(1)   NOT NULL DEFAULT 1,
    verification_token VARCHAR(64)  NULL,
    approval_status    ENUM('approved', 'pending', 'rejected') NOT NULL DEFAULT 'approved',
    created_at         TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE assessments (
    assessment_id     INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    instructor_id     INT UNSIGNED NOT NULL,
    title             VARCHAR(150) NOT NULL,
    type              ENUM('quiz', 'exam') NOT NULL,
    max_items         TINYINT UNSIGNED NOT NULL,
    scheduled_date    DATE NOT NULL,
    scheduled_time    TIME NOT NULL,
    description       TEXT NULL,
    access_password   VARCHAR(255) NULL,
    attachment_path   VARCHAR(255) NULL,
    allow_file_upload TINYINT(1) NOT NULL DEFAULT 0,
    created_at        TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_assessments_schedule (scheduled_date, scheduled_time),
    CONSTRAINT fk_assessments_instructor FOREIGN KEY (instructor_id)
        REFERENCES users (user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE questions (
    question_id    INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    assessment_id  INT UNSIGNED NOT NULL,
    question_type  ENUM('multiple_choice', 'true_false', 'identification') NOT NULL DEFAULT 'multiple_choice',
    question_text  TEXT NOT NULL,
    option_a       VARCHAR(255) NULL,
    option_b       VARCHAR(255) NULL,
    option_c       VARCHAR(255) NULL,
    option_d       VARCHAR(255) NULL,
    correct_option VARCHAR(255) NOT NULL,
    case_sensitive TINYINT(1) NOT NULL DEFAULT 0,
    CONSTRAINT fk_questions_assessment FOREIGN KEY (assessment_id)
        REFERENCES assessments (assessment_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE scores (
    score_id        INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_id      INT UNSIGNED NOT NULL,
    assessment_id   INT UNSIGNED NOT NULL,
    score_earned    TINYINT UNSIGNED NOT NULL,
    total_items     TINYINT UNSIGNED NOT NULL,
    remarks         VARCHAR(50) NOT NULL,                 -- Passed / Failed
    submission_file VARCHAR(255) NULL,
    recorded_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_student_assessment (student_id, assessment_id),   -- no duplicate results
    CONSTRAINT fk_scores_student FOREIGN KEY (student_id)
        REFERENCES users (user_id) ON DELETE CASCADE,
    CONSTRAINT fk_scores_assessment FOREIGN KEY (assessment_id)
        REFERENCES assessments (assessment_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE final_grades (
    final_grade_id  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_id      INT UNSIGNED NOT NULL UNIQUE,
    quiz_avg        DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    exam_avg        DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    overall_percent DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    final_grade     DECIMAL(3,2) NOT NULL DEFAULT 5.00,   -- 1.00 (highest) to 5.00 (failed)
    remarks         VARCHAR(20)  NOT NULL DEFAULT 'Failed',
    notes           VARCHAR(255) NULL,
    updated_by      INT UNSIGNED NULL,
    updated_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_final_grades_student FOREIGN KEY (student_id)
        REFERENCES users (user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO users (user_id, full_name, username, email, password_hash, role, email_verified, approval_status) VALUES
(1, 'Prof. Elena Reyes',  'prof_reyes',       'ereyes@sgs.edu.ph',   '$2y$10$9nmi/YSG1oWhb3HcquHJteM8/0mjxQpzfiLjP9bSvU3tOlMsFfaj2', 'instructor', 1, 'approved'),
(2, 'Juan Dela Cruz',     'juan_delacruz',    'juan@sgs.edu.ph',     '$2y$10$iiFmjb4KLZoU1QEtKLG1Eu0u3ofIJEZjp6LvcO5.z9hZJ6cFS.n9S', 'student',    1, 'approved'),
(3, 'Maria Santos',       'maria_santos',     'maria@sgs.edu.ph',    '$2y$10$iiFmjb4KLZoU1QEtKLG1Eu0u3ofIJEZjp6LvcO5.z9hZJ6cFS.n9S', 'student',    1, 'approved'),
(4, 'Carlo Mendoza',      'carlo_mendoza',    'carlo@sgs.edu.ph',    '$2y$10$iiFmjb4KLZoU1QEtKLG1Eu0u3ofIJEZjp6LvcO5.z9hZJ6cFS.n9S', 'student',    1, 'approved'),
(5, 'Ana Lopez',          'ana_lopez',        'ana@sgs.edu.ph',      '$2y$10$iiFmjb4KLZoU1QEtKLG1Eu0u3ofIJEZjp6LvcO5.z9hZJ6cFS.n9S', 'student',    1, 'approved'),
(6, 'Bea Villanueva',     'bea_villanueva',   'bea@sgs.edu.ph',      '$2y$10$iiFmjb4KLZoU1QEtKLG1Eu0u3ofIJEZjp6LvcO5.z9hZJ6cFS.n9S', 'student',    1, 'approved');

INSERT INTO assessments (assessment_id, instructor_id, title, type, max_items, scheduled_date, scheduled_time, description, access_password, allow_file_upload) VALUES
(1, 1, 'LAB Quiz 1: Descriptive Statistics',   'quiz', 10, '2026-11-25', '09:00:00', 'Covers mean, median, mode, range and standard deviation.', NULL, 0),
(2, 1, 'Prelim LAB Exam',                      'exam', 30, '2026-11-18', '13:00:00', 'Lab-based exam. Scores are encoded by the instructor.', NULL, 1),
(3, 1, 'LAB Quiz 2: Probability Basics',       'quiz', 10, '2026-12-03', '09:00:00', 'Covers sample spaces, events and basic probability rules.', 'STAT2026', 0),
(4, 1, 'Midterm LAB Exam',                     'exam', 40, '2026-12-10', '13:00:00', 'Covers Weeks 1 to 8. Bring your lab notebook.', 'MIDTERM26', 1),
(5, 1, 'LAB Quiz 3: Sampling Distributions',   'quiz', 15, '2026-12-17', '10:00:00', 'Covers the central limit theorem and standard error.', NULL, 0),
(6, 1, 'Final LAB Exam',                       'exam', 60, '2026-12-21', '08:00:00', 'Comprehensive. All topics.', 'FINAL2026', 1);

INSERT INTO questions (assessment_id, question_type, question_text, option_a, option_b, option_c, option_d, correct_option, case_sensitive) VALUES
(1, 'multiple_choice', 'What is the mean of 2, 4, 6, 8 and 10?', '5', '6', '7', '8', 'B', 0),
(1, 'multiple_choice', 'What is the median of 1, 3, 5, 7 and 9?', '3', '4', '5', '7', 'C', 0),
(1, 'multiple_choice', 'What is the mode of 2, 3, 3, 4, 5, 3, 6?', '3', '4', '5', '6', 'A', 0),
(1, 'multiple_choice', 'What is the range of the values 4, 9, 15 and 21?', '11', '15', '17', '21', 'C', 0),
(1, 'multiple_choice', 'Which of these is a measure of spread (variability)?', 'Mean', 'Median', 'Mode', 'Standard deviation', 'D', 0),
(1, 'multiple_choice', 'Which measure of central tendency is most affected by outliers?', 'Mean', 'Median', 'Mode', 'Interquartile range', 'A', 0),
(1, 'multiple_choice', 'The variance is the square of the:', 'Mean', 'Range', 'Standard deviation', 'Median', 'C', 0),
(1, 'true_false',      'True or False: The median is always equal to the arithmetic mean in skewed distributions.', 'True', 'False', NULL, NULL, 'False', 0),
(1, 'true_false',      'True or False: Adding 5 to every observation increases the sample mean by 5.', 'True', 'False', NULL, NULL, 'True', 0),
(1, 'identification',  'Identify the statistical measure equal to the sum of values divided by the number of observations.', NULL, NULL, NULL, NULL, 'Mean|Arithmetic Mean', 0);

INSERT INTO scores (student_id, assessment_id, score_earned, total_items, remarks) VALUES
(3, 1, 10, 10, 'Passed'),
(4, 1,  6, 10, 'Failed'),
(5, 1,  9, 10, 'Passed'),
(6, 1,  7, 10, 'Failed'),
(2, 2, 24, 30, 'Passed'),
(3, 2, 29, 30, 'Passed'),
(4, 2, 19, 30, 'Failed'),
(5, 2, 27, 30, 'Passed'),
(6, 2, 22, 30, 'Failed');

INSERT INTO final_grades (student_id, quiz_avg, exam_avg, overall_percent, final_grade, remarks, updated_by) VALUES
(2,   0.00, 80.00, 48.00, 5.00, 'Failed', 1),
(3, 100.00, 96.67, 98.00, 1.00, 'Passed', 1),
(4,  60.00, 63.33, 62.00, 5.00, 'Failed', 1),
(5,  90.00, 90.00, 90.00, 1.75, 'Passed', 1),
(6,  70.00, 73.33, 72.00, 5.00, 'Failed', 1);
