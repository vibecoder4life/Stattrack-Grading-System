# Stattrack Grading System (Integrated Edition)

**Course:** Web Systems and Technologies (WS101), BSIT, Holy Cross of Davao College
**Instructor:** Instructor John Mari R. Giducos

A PHP + MySQL web application where instructors announce LAB quizzes and exams on a
calendar, build 10–20 item quizzes and 30–60 item exams (Multiple Choice, True/False,
and Identification), protect tests with access passwords, attach/collect drag-and-drop
files, encode scores, calculate and edit **1.00–5.00 Final Grades** with Excel CSV
round-trip import/export, and monitor results on pie graphs.

---

## Setup (fresh XAMPP install)

1. Copy the `stattrack_v2` folder into `C:\xampp\htdocs\` (so the path is `C:\xampp\htdocs\stattrack_v2`).
2. Open the **XAMPP Control Panel** and start **Apache** and **MySQL**.
3. Open `http://localhost/phpmyadmin` → **Import** tab → choose `database/stattrack.sql` → **Go**.
   *(If upgrading an existing database without losing data, import `database/upgrade_existing.sql` instead.)*
4. If your MySQL runs on a different port or password, edit `config/database.php` (currently configured for port `3307`).
5. Open `http://localhost/stattrack_v2/`.

## Default accounts (for testing)

| Role       | Username         | Password         |
|------------|------------------|------------------|
| Instructor | `prof_reyes`     | `Instructor@123` |
| Student    | `juan_delacruz`  | `Student@123`    |
| Student    | `maria_santos`, `carlo_mendoza`, `ana_lopez`, `bea_villanueva` | `Student@123` |

- **Instructor Registration Code** (`config/app.php` → `INSTRUCTOR_ACCESS_CODE`): `2026`
- **Sample Quiz Passwords in Seed Data**:
  - `LAB Quiz 2: Probability Basics` → `STAT2026`
  - `Midterm LAB Exam` → `MIDTERM26`
  - `Final LAB Exam` → `FINAL2026`

## Integrated Features

1. **Identification & True/False Question Cases (`pages/assessments/questions.php`, `pages/exam/take.php`)**
   - Supports **Multiple Choice**, **True / False**, and **Identification** (including `|`-separated alternative answers such as `Mean|Arithmetic Mean` and optional case-sensitivity).
   - Includes a **Drag & Drop CSV Question Importer** with downloadable template.
2. **Quiz / Exam Password Gate (`includes/assessment_form.php`, `pages/exam/take.php`)**
   - Instructors can set an optional access password on any quiz or exam.
   - Students must type the matching password before unlocking and answering the questions.
3. **Email Confirmation & Manual Instructor Registration Approval (`pages/register.php`, `pages/verify_email.php`, `pages/login.php`, `pages/dashboard.php`)**
   - Instructors registering with the instructor code receive a token-based email confirmation link (also logged in `logs/activity.log` for local XAMPP testing) and remain `pending` until manually confirmed by an approved instructor on the Dashboard.
4. **Drag-and-Drop File Support (`includes/assessment_form.php`, `pages/exam/take.php`, `uploads/`)**
   - Instructors can drag-and-drop reference files/datasets onto quizzes/exams and enable student file uploads.
   - Students can download the reference attachment and drag-and-drop their output file upon submission.
5. **Final Grades Calculator (5.00–1.00), Inline Editor & Excel CSV Round-Trip (`pages/scores/final_grades.php`, `pages/scores/export_final_csv.php`)**
   - Interactive live **5.00–1.00** transmutation calculator (`1.00`–`3.00` = `Passed`, `5.00` = `Failed`).
   - One-click calculation from recorded quiz/exam scores, inline editing on the Final Grades page, Excel-formatted UTF-8 BOM CSV export, and drag-and-drop CSV upload back into the Final Grades page.
