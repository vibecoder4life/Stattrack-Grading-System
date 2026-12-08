<?php
require_once __DIR__ . '/../../includes/auth.php';
requireRole('instructor');

$instructorId = (int)$_SESSION['user_id'];
$pdo          = getDBConnection();

/**
 * Parses numbered questions (Multiple Choice A-D, True/False, Identification) from clean extracted PDF text.
 */
function parseQuestionsFromPdfText(string $text): array
{
    $lines   = preg_split('/\r\n|\r|\n/', $text);
    $items   = [];
    $current = null;

    foreach ($lines as $rawLine) {
        $line = trim(preg_replace('/\s+/', ' ', $rawLine));
        if ($line === '') {
            continue;
        }

        // Skip document headers / instructions
        if (preg_match('/^(Part\s+[IVX0-9]+|General Instructions|Student Name|Section|Date:|Score:|Web Systems)/i', $line)) {
            continue;
        }

        // Match new numbered question: "1. Question text..." or "1) Question text..."
        if (preg_match('/^(\d{1,3})[\.\)]\s+(.+)$/', $line, $m)) {
            if ($current !== null) {
                $items[] = $current;
            }
            $current = [
                'question_text'  => trim($m[2]),
                'options'        => [],
                'correct_option' => '',
            ];
            continue;
        }

        if ($current === null) {
            continue;
        }

        // Match Answer line if present: "Answer: B" or "Ans: True"
        if (preg_match('/^(?:Answer|Ans|Key)\s*[:\-]\s*(.+)$/i', $line, $am)) {
            $current['correct_option'] = trim($am[1]);
            continue;
        }

        // Match inline or single choices: "A. GET B. POST" or "A. GET"
        if (preg_match_all('/(?:^|\s)([A-D])[\.\)]\s*(.+?)(?=(?:\s+[A-D][\.\)]\s)|$)/', $line, $optMatches, PREG_SET_ORDER)) {
            foreach ($optMatches as $om) {
                $letter = strtoupper($om[1]);
                $current['options'][$letter] = trim($om[2]);
            }
            continue;
        }

        // Append continuation text to question or last option
        if (empty($current['options'])) {
            $current['question_text'] .= ' ' . $line;
        } else {
            $lastKey = array_key_last($current['options']);
            $current['options'][$lastKey] .= ' ' . $line;
        }
    }

    if ($current !== null) {
        $items[] = $current;
    }

    $normalized = [];
    foreach ($items as $item) {
        $qText = trim($item['question_text']);
        if ($qText === '') {
            continue;
        }

        $opts = $item['options'];
        $ans  = trim($item['correct_option']);

        if (count($opts) >= 2) {
            $ansLetter = strtoupper(substr($ans, 0, 1));
            if (!in_array($ansLetter, ['A', 'B', 'C', 'D'], true)) {
                $ansLetter = 'A';
            }
            $normalized[] = [
                'question_type'  => 'multiple_choice',
                'question_text'  => $qText,
                'option_a'       => $opts['A'] ?? '',
                'option_b'       => $opts['B'] ?? '',
                'option_c'       => $opts['C'] ?? '',
                'option_d'       => $opts['D'] ?? '',
                'correct_option' => $ansLetter,
            ];
        } elseif (preg_match('/^(true|false)$/i', $ans) or preg_match('/true\s*or\s*false/i', $qText)) {
            $tfAns = (stripos($ans, 'false') !== false) ? 'False' : 'True';
            $normalized[] = [
                'question_type'  => 'true_false',
                'question_text'  => $qText,
                'option_a'       => 'True',
                'option_b'       => 'False',
                'option_c'       => null,
                'option_d'       => null,
                'correct_option' => $tfAns,
            ];
        } else {
            $normalized[] = [
                'question_type'  => 'identification',
                'question_text'  => $qText,
                'option_a'       => null,
                'option_b'       => null,
                'option_c'       => null,
                'option_d'       => null,
                'correct_option' => $ans !== '' ? $ans : 'N/A',
            ];
        }
    }

    return $normalized;
}

$errors         = [];
$title          = '';
$type           = 'quiz';
$scheduledDate  = '';
$scheduledTime  = '09:00';
$description    = '';
$accessPassword = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title            = trim($_POST['title'] ?? '');
    $type             = ($_POST['type'] ?? 'quiz') === 'exam' ? 'exam' : 'quiz';
    $scheduledDate    = trim($_POST['scheduled_date'] ?? '');
    $scheduledTime    = trim($_POST['scheduled_time'] ?? '');
    $description      = trim($_POST['description'] ?? '');
    $accessPassword   = trim($_POST['access_password'] ?? '');
    $extractedPdfText = trim($_POST['extracted_pdf_text'] ?? '');

    if ($title === '') {
        $errors[] = 'Quiz / Exam title is required.';
    }
    if ($scheduledDate === '' or $scheduledTime === '') {
        $errors[] = 'Scheduled date and time are required.';
    }

    $extractedQuestions = [];
    if (empty($_FILES['questions_pdf']['tmp_name']) or $_FILES['questions_pdf']['error'] !== UPLOAD_ERR_OK) {
        $errors[] = 'Please upload a Questions PDF (.pdf) file.';
    } elseif ($extractedPdfText === '') {
        $errors[] = 'The PDF text could not be read. Please wait 1 second after dropping the PDF so it finishes reading, or ensure the PDF has selectable text.';
    } else {
        $extractedQuestions = parseQuestionsFromPdfText($extractedPdfText);
        if (empty($extractedQuestions)) {
            $errors[] = 'Could not detect numbered questions inside that PDF. Make sure items are numbered like "1. Question...".';
        }
    }

    if (empty($errors)) {
        try {
            $pdo->beginTransaction();

            $itemCount = count($extractedQuestions);
            $stmt = $pdo->prepare("INSERT INTO assessments
                (instructor_id, title, type, max_items, scheduled_date, scheduled_time, description, access_password, attachment_path, allow_file_upload)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, NULL, 0)");
            $stmt->execute([
                $instructorId,
                $title,
                $type,
                $itemCount,
                $scheduledDate,
                $scheduledTime,
                $description !== '' ? $description : null,
                $accessPassword !== '' ? $accessPassword : null,
            ]);

            $newAssessmentId = (int)$pdo->lastInsertId();

            $qIns = $pdo->prepare("INSERT INTO questions
                (assessment_id, question_type, question_text, option_a, option_b, option_c, option_d, correct_option, case_sensitive)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0)");

            foreach ($extractedQuestions as $q) {
                $qIns->execute([
                    $newAssessmentId,
                    $q['question_type'],
                    $q['question_text'],
                    $q['option_a'],
                    $q['option_b'],
                    $q['option_c'],
                    $q['option_d'],
                    $q['correct_option'],
                ]);
            }

            $pdo->commit();
            setFlash('success', 'Created "' . $title . '" with ' . $itemCount . ' extracted questions.');
            redirect('pages/assessments/index.php');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errors[] = 'Database error: ' . $e->getMessage();
        }
    }
}

$pageTitle = 'New Quiz / Exam';
require_once __DIR__ . '/../../includes/header.php';
?>

<div class="section-header">
    <h2>Create New Quiz / Exam</h2>
    <a href="<?= e(url('pages/assessments/index.php')) ?>" class="btn btn-secondary">&laquo; Back</a>
</div>

<div class="form-card form-wide">
    <?php if (!empty($errors)): ?>
        <div class="alert alert-error">
            <ul>
                <?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <form method="POST" enctype="multipart/form-data" id="createAssessmentForm">
        <label for="title">Quiz / Exam Title</label>
        <input type="text" id="title" name="title" required placeholder="e.g., LAB Quiz 1: Web Systems & Databases" value="<?= e($title) ?>">

        <label for="type">Assessment Type</label>
        <select id="type" name="type">
            <option value="quiz" <?= $type === 'quiz' ? 'selected' : '' ?>>Quiz</option>
            <option value="exam" <?= $type === 'exam' ? 'selected' : '' ?>>Exam</option>
        </select>

        <label for="scheduled_date">Scheduled Date</label>
        <input type="date" id="scheduled_date" name="scheduled_date" required value="<?= e($scheduledDate) ?>">

        <label for="scheduled_time">Scheduled Time</label>
        <input type="time" id="scheduled_time" name="scheduled_time" required value="<?= e($scheduledTime) ?>">

        <label>Upload Questions PDF <small class="muted">(.pdf only, max 20 MB)</small></label>
        <div class="dropzone" id="pdfDropzone" style="border:1.5px dashed #3b82f6;background:#eff6ff;">
            <p class="dropzone-title" id="pdfDropLabel">Drag &amp; drop your Questions PDF (.pdf) here, or click to browse</p>
            <p class="muted" id="pdfStatusText" style="margin:4px 0 0 0;font-size:0.85rem;">Questions and choices inside your PDF will automatically appear as interactive cards on the test page.</p>
            <input type="file" id="questions_pdf" name="questions_pdf" accept=".pdf,application/pdf" hidden required>
        </div>
        <textarea name="extracted_pdf_text" id="extracted_pdf_text" hidden></textarea>

        <label for="access_password">Quiz / Exam Access Password <small class="muted">(optional)</small></label>
        <input type="text" id="access_password" name="access_password" placeholder="Leave blank if no password is required" value="<?= e($accessPassword) ?>">

        <label for="description">Instructions / coverage <small class="muted">(optional)</small></label>
        <textarea id="description" name="description" rows="3"><?= e($description) ?></textarea>

        <div style="margin-top:16px;">
            <button type="submit" id="saveBtn" class="btn btn-primary">Save Assessment</button>
            <a href="<?= e(url('pages/assessments/index.php')) ?>" class="btn btn-secondary">Cancel</a>
        </div>
    </form>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js"></script>
<script>
if (window.pdfjsLib) {
    pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';
}

async function readPdfText(file) {
    var statusEl = document.getElementById('pdfStatusText');
    var hiddenBox = document.getElementById('extracted_pdf_text');
    var saveBtn = document.getElementById('saveBtn');

    if (!file || !window.pdfjsLib) { return; }
    statusEl.textContent = 'Reading questions from PDF...';
    saveBtn.disabled = true;

    try {
        var arrayBuffer = await file.arrayBuffer();
        var pdf = await pdfjsLib.getDocument({ data: arrayBuffer }).promise;
        var fullLines = [];

        for (var p = 1; p <= pdf.numPages; p++) {
            var page = await pdf.getPage(p);
            var textContent = await page.getTextContent();
            var lastY = null;
            var currentLine = '';

            textContent.items.forEach(function (item) {
                var y = Math.round(item.transform[5]);
                if (lastY !== null && Math.abs(y - lastY) > 4) {
                    if (currentLine.trim() !== '') {
                        fullLines.push(currentLine.trim());
                    }
                    currentLine = item.str;
                } else {
                    currentLine += (currentLine !== '' ? ' ' : '') + item.str;
                }
                lastY = y;
            });
            if (currentLine.trim() !== '') {
                fullLines.push(currentLine.trim());
            }
        }

        hiddenBox.value = fullLines.join('\n');
        statusEl.textContent = 'Ready! Extracted ' + fullLines.length + ' lines of text from PDF.';
    } catch (err) {
        statusEl.textContent = 'Error reading PDF: ' + err.message;
    } finally {
        saveBtn.disabled = false;
    }
}

function bindDrop(zoneId, inputId, labelId, prefix) {
    var z = document.getElementById(zoneId);
    var i = document.getElementById(inputId);
    var l = document.getElementById(labelId);
    if (!z || !i) { return; }

    window.addEventListener('dragover', function (e) { e.preventDefault(); }, false);
    window.addEventListener('drop', function (e) { e.preventDefault(); }, false);

    z.addEventListener('click', function () {
        i.value = '';
        i.click();
    });

    ['dragenter', 'dragover'].forEach(function (evtName) {
        z.addEventListener(evtName, function (e) {
            e.preventDefault();
            e.stopPropagation();
            z.classList.add('dragover');
        });
    });

    ['dragleave', 'drop'].forEach(function (evtName) {
        z.addEventListener(evtName, function (e) {
            e.preventDefault();
            e.stopPropagation();
            z.classList.remove('dragover');
        });
    });

    z.addEventListener('drop', function (e) {
        var files = e.dataTransfer ? e.dataTransfer.files : null;
        if (files && files.length > 0) {
            try {
                var dt = new DataTransfer();
                dt.items.add(files[0]);
                i.files = dt.files;
            } catch (err) {
                i.files = files;
            }
            l.textContent = prefix + files[0].name;
            readPdfText(files[0]);
        }
    });

    i.addEventListener('change', function () {
        if (i.files && i.files.length > 0) {
            l.textContent = prefix + i.files[0].name;
            readPdfText(i.files[0]);
        }
    });
}
bindDrop('pdfDropzone', 'questions_pdf', 'pdfDropLabel', 'Selected PDF: ');
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>