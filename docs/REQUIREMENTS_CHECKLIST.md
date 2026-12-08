# WS101 Requirements Checklist: Stattrack Grading System

Bring this to every Saturday check. "Where" tells you which file to open when asked to
explain it. Items marked **YOU** must be completed by your team; they cannot be done by code.

| # | Requirement | Where it is implemented | Status |
|---|---|---|---|
| 1 | PHP basics: variables, conditions, loops | Every page; loops in `dashboard.php`, `calendar.php` (`foreach` over weeks/days), `functions.php` (`summarizeScores`, `buildCalendarWeeks`) | Done |
| 2 | Arrays used meaningfully | Form data arrays (`$form`, `$errors`), result rows, `$eventsByDay` in `calendar.php`, pie `$slices` | Done |
| 3 | At least 5 custom functions with parameters, in a separate file | `includes/functions.php` (about 35 functions, e.g. `validateAssessmentForm`, `computeGradeStatus`, `buildCalendarWeeks`, `renderPieChartSvg`) | Done |
| 4 | Forms with GET and POST | GET: search/filter (`assessments/index.php`, `scores/index.php`), `?id=` record views, `?month=` calendar. POST: login, register, create, update, delete, take exam | Done |
| 5 | Server-side validation on all forms | `validateAssessmentForm`, `validateQuestionForm` (functions.php); inline in `register.php`, `login.php`, `encode.php`, `take.php`. Errors shown above and next to fields; values kept | Done |
| 6 | Sessions and cookies | Sessions: `includes/auth.php`, `login.php`. Cookie: "Remember my username" (`stattrack_user`) in `login.php` | Done |
| 7 | File handling | `logSystemError()` → `logs/error.log`; `logActivity()` → `logs/activity.log`; CSV export `scores/export_csv.php` | Done |
| 8 | MySQL database with 3+ related tables | `database/stattrack.sql`: `users`, `assessments`, `questions`, `scores` (4 tables) | Done |
| 9 | Primary keys, foreign keys, data types | Same file: PKs, 5 foreign keys with `ON DELETE CASCADE`, ENUM/DATE/TIME/TINYINT types, UNIQUE keys | Done |
| 10 | Full CRUD on at least 2 tables | `assessments` (create/index/edit/delete), `scores` (encode/index/edit/delete), also `questions` (add/edit/delete) | Done |
| 11 | JOIN query displaying related data | `fetchInstructorScores()` (scores + users + assessments), `fetchAnnouncements()` (assessments + users + scores) | Done |
| 12 | Search or filter feature | `assessments/index.php` (title + type), `scores/index.php` (student/title + assessment) | Done |
| 13 | try/catch and friendly error messages | Every database call is inside `try/catch (PDOException)`; plus a global exception handler (`registerErrorHandlers`) | Done |
| 14 | Error log file | `logs/error.log` written by `logSystemError()`; PHP errors also routed there | Done |
| 15 | Registration, login, logout | `register.php`, `login.php` (separate Instructor/Student portals), `logout.php` | Done |
| 16 | password_hash and password_verify | `register.php` (hash), `login.php` (verify); sample hashes in the SQL file are real bcrypt hashes | Done |
| 17 | Two or more roles with access control | `instructor` and `student`; `requireRole()` in `includes/auth.php` used on every restricted page | Done |
| 18 | Prepared statements everywhere | All queries use `prepare()` + `execute()`. The only un-parameterised queries are fixed strings with no user input (student list in `encode.php`) | Done |
| 19 | Output escaping (htmlspecialchars) | `e()` in functions.php, used on all output | Done |
| 20 | Organized folder and file structure | See README | Done |
| 21 | Tested and debugged (test log) | `docs/TEST_LOG.md` has 36 prepared cases. **YOU** must run them and fill in Actual Result and Pass/Fail | **YOU** |
| 22 | Database .sql file exported | `database/stattrack.sql` (with sample data) | Done |
| 23 | README and manuscript completed | README done. **YOU** must write the manuscript (intro, ERD, screenshots, how each requirement is implemented, test results, lessons learned) | **YOU** |

## Features requested for this project

| Request | Where |
|---|---|
| Separate login / sign out for instructors and students | `login.php` portal tabs (`?portal=`), role check on login; `logout.php` |
| LAB quiz/exam announcements with date and time on a calendar | `pages/calendar.php` + `buildCalendarWeeks()`; announcements created in `assessments/create.php` |
| Quiz 10-20 items, exam 30-60 items | `QUIZ_*`/`EXAM_*` constants in `config/app.php`; `validateItemLimit()`; `questions.php` stops at the limit |
| Students can answer the questions | `pages/exam/take.php` |
| Instructor sees and encodes results, shown on a pie graph | `scores/encode.php`, `scores/index.php`, `renderPieChartSvg()` |
| CRUD | assessments, questions, scores |
| Students view grades only, and the calendar | `scores/index.php` (student branch is read-only and own-rows-only), `calendar.php` |

## Walk-through for the presentation (Section 8 of the guide)

- **Prepared statement:** `pages/login.php` (SELECT with `?` placeholders)
- **Validation function:** `validateAssessmentForm()` in `includes/functions.php`
- **Access control check:** `requireRole()` in `includes/auth.php`
- **Relationship + JOIN:** `fetchInstructorScores()`
- **Handled errors to demo:** duplicate username (register), duplicate score (encode),
  unanswered items (take exam), item count out of range (create)
