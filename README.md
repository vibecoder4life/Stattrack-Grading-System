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
4. If your MySQL runs on a different port or password, set the database values in `config/database.php` or use the `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, and `DB_PASS` environment variables (the defaults use local MySQL on port `3306`).
5. Open `http://localhost/stattrack_v2/`.

## Deploy to Railway

This app has no Composer dependencies or `composer.json`; the `Dockerfile` supplies
PHP 8.2, Apache, and the required `pdo_mysql` extension. Railway builds and runs it
from the Dockerfile.

1. Push this project to a GitHub repository. In Railway, create a project and choose
   **Deploy from GitHub repo**, then select the repository.
2. In that Railway project, add a **MySQL** service and wait until it is running.
3. Import the schema into the new, empty Railway database. Use the MySQL service's
   public host and TCP proxy port with a MySQL client (for example MySQL Workbench),
   select Railway's `MYSQLDATABASE` (usually `railway`), and run
   `database/stattrack_railway.sql` (which omits `CREATE DATABASE` / `USE stattrack_db`).
   **This seed script drops/recreates the app tables and adds demo accounts; only run
   it against a new, empty database.**
4. In the web service's **Variables**, add these values using Railway's reference
   variables from the MySQL service (alternatively, `config/database.php` also
   recognizes Railway's native `MYSQLHOST`/`MYSQLPORT`/`MYSQLDATABASE`/`MYSQLUSER`/`MYSQLPASSWORD`
   or `MYSQL_URL`, and `config/app.php` auto-detects `/` when `APP_BASE_URL` is omitted):

   | App variable | Railway MySQL reference |
   |---|---|
   | `DB_HOST` | `${{MySQL.MYSQLHOST}}` |
   | `DB_PORT` | `${{MySQL.MYSQLPORT}}` |
   | `DB_NAME` | `${{MySQL.MYSQLDATABASE}}` |
   | `DB_USER` | `${{MySQL.MYSQLUSER}}` |
   | `DB_PASS` | `${{MySQL.MYSQLPASSWORD}}` |
   | `APP_BASE_URL` | `/` |

   Replace `MySQL` in those references if your database service has a different
   name. Do not put database credentials in source code.
5. Add a Railway **Volume** to the web service mounted at
   `/var/www/html/uploads`. Uploaded assessment attachments and student submissions
   are stored there; without a volume, they can be lost when Railway replaces the
   container.
6. Redeploy the web service, open **Settings → Networking**, and generate a public
   domain. Open it and test registration/login, uploads, and database-backed pages.

Before using this with real accounts, remove or change the demo users/passwords in
the seed data and set a private `INSTRUCTOR_ACCESS_CODE` in `config/app.php`. The
current app calls PHP `mail()` for instructor verification; Railway does not
automatically provide SMTP, so configure an email provider before relying on
verification emails. `database/upgrade_existing.sql` is for the existing schema,
not a fresh Railway database.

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
