# Test Log: Stattrack Grading System

The guide requires a test log with at least 15 cases covering normal use, invalid input and security.
This file has **36 prepared cases**. The *Expected Result* column is filled in from the design of the system.
**You must run each case in the browser and fill in *Actual Result* and *Pass/Fail*** (these columns are left blank on purpose:
they must record what really happened on your machine). Fix any failure, then re-test.

Sample data to use: instructor `prof_reyes` / `Instructor@123`; students `juan_delacruz`, `maria_santos`, ... / `Student@123`.

| # | Test Case | Input / Steps | Expected Result | Actual Result | Pass/Fail |
|---|---|---|---|---|---|
| 1 | Login with wrong password | Student portal: `juan_delacruz` + `wrongpass` | Error message "Invalid username or password"; no access; failed attempt written to `logs/activity.log` |  |  |
| 2 | Login with empty fields | Leave username and password blank, submit | Validation error shown; no database lookup |  |  |
| 3 | Student account on Instructor portal | Instructor tab: `juan_delacruz` / `Student@123` | Rejected with the same generic error (does not reveal which part was wrong) |  |  |
| 4 | SQL injection attempt in login | Username `' OR '1'='1`, any password | Rejected, no SQL error shown, no access |  |  |
| 5 | Successful login (instructor and student) | `prof_reyes` / `Instructor@123`, then `juan_delacruz` / `Student@123` | Each lands on the dashboard of the right role; nav links differ by role |  |  |
| 6 | Open protected page while logged out | Open `/stattrack/pages/dashboard.php` directly | Redirected to login with "Please sign in" message |  |  |
| 7 | Student opens instructor page by URL | Logged in as student, open `/stattrack/pages/assessments/index.php` and `/stattrack/pages/scores/encode.php` | Redirected to dashboard with "Access denied" message |  |  |
| 8 | Register with a taken username | Register using `juan_delacruz` | Error next to the username field; other typed values kept; no crash |  |  |
| 9 | Register as instructor with wrong code | Account type Instructor, access code `wrong` | Error "access code is incorrect"; account not created |  |  |
| 10 | Register with weak password / mismatch | Password `abc`; then password `Abcdef12` with a different confirmation | Password rule error; then "Passwords do not match" |  |  |
| 11 | Quiz with too few items | Create: type Quiz, items `9` | Error "between 10 and 20 items"; typed values kept |  |  |
| 12 | Exam above the limit | Create: type Exam, items `61` | Error "between 30 and 60 items" |  |  |
| 13 | Valid 60-item exam appears on calendar | Create: type Exam, items `60`, date in the current month | Saved; shows on the Calendar on that date as an Exam chip and in the month schedule list |  |  |
| 14 | Invalid date / blank title | Create with empty title and no date | Errors shown beside each field |  |  |
| 15 | Edit with an invalid item count | Edit Quiz 1: set items to `5` | Error "between 10 and 20 items"; record not changed |  |  |
| 16 | Delete with confirmation (OK) | Click Delete on a test assessment, press OK | Record removed; its questions and scores removed too; list updated; success message |  |  |
| 17 | Delete with confirmation (Cancel) | Click Delete, press Cancel | Nothing deleted |  |  |
| 18 | CSRF: delete through a plain link | Open `/stattrack/pages/assessments/delete.php?assessment_id=1` in the address bar | Rejected ("Invalid request"); nothing deleted |  |  |
| 19 | Add question with a blank option | Questions page: leave Option C empty, submit | Error beside Option C; question text and other options kept |  |  |
| 20 | Question limit reached | Open the Questions page of Quiz 1 (already 10 / 10) | Add form is hidden and the page says all 10 questions are written; existing questions can still be edited or deleted |  |  |
| 21 | Student blocked before schedule / not ready | As student, open `/stattrack/pages/exam/take.php?id=3` and `?id=4` | Redirected with "not available online yet" (no questions written) |  |  |
| 22 | Student submits with unanswered items | Open Quiz 1 as `juan_delacruz`, answer 7 of 10, submit | Error "3 unanswered"; the 7 chosen answers are still selected |  |  |
| 23 | Student completes a quiz | Answer all 10 of Quiz 1 and submit | Score and Passed/Failed shown; appears under My Grades; correct answers never shown on the page |  |  |
| 24 | Second attempt blocked | Open `take.php?id=1` again as the same student | Redirected: "already completed"; no second score row |  |  |
| 25 | Encode score above the maximum | Encode: Quiz 2 (max 10), score `11` | Error "between 0 and 10" |  |  |
| 26 | Encode duplicate score | Encode a score for a student/assessment pair that already has one (e.g. Maria / Quiz 1) | Friendly duplicate message; no database error shown |  |  |
| 27 | Edit a score updates the pie graph | Edit Carlo's Prelim exam score from 19 to 28; return to Scores page | Percentage and remarks change to Passed; Passed/Failed pie and distribution pie update |  |  |
| 28 | Pie graph with filter | Scores page: filter by Quiz 1, then search a name with no match | Pie graphs recalculate for Quiz 1 (2 passed / 2 failed, 50% each); no match shows "No score records found" and "No data to chart yet" |  |  |
| 29 | Student sees only own grades, no edit controls | Log in as `maria_santos`, open My Grades | Only Maria's rows; no Edit/Delete/Encode buttons; cannot reach `scores/encode.php` |  |  |
| 30 | Instructor cannot touch another instructor's data | Register a second instructor; open `/stattrack/pages/assessments/edit.php?id=1` and `questions.php?id=1` | "Quiz/exam not found"; Scores page is empty for the new instructor |  |  |
| 31 | XSS in output | Create an assessment titled `<script>alert(1)</script>` | Title appears as plain text everywhere (list, calendar, dashboard); no alert |  |  |
| 32 | Invalid calendar month | Open `/stattrack/pages/calendar.php?month=abc` and `?month=2026-13` | Shows the current month; no error |  |  |
| 33 | CSV export | Scores page → Export CSV; open in Excel | File downloads with the filtered rows; cells starting with `=`, `+`, `-` or `@` are prefixed so they do not run as formulas |  |  |
| 34 | Logout then Back | Sign Out, then press the browser Back button and reload | Protected pages redirect to login; session is gone |  |  |
| 35 | Database unavailable | Stop MySQL in XAMPP, open the site | Friendly "temporarily unavailable" message; technical detail in `logs/error.log`; no stack trace on screen |  |  |
| 36 | Log folder not web-readable | Open `/stattrack/logs/error.log` in the browser | 403 Forbidden (via `.htaccess`) |  |  |
