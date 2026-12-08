<?php
/**
 * includes/assessment_form.php
 * The quiz/exam announcement form, shared by create.php and edit.php.
 * Supports optional quiz/exam password protection and drag-and-drop reference file attachment.
 */
require_once __DIR__ . '/auth.php';

/** @var array<string, mixed> $form */
$form = ($form ?? []) + [
    'title'             => '',
    'type'              => 'quiz',
    'max_items'         => QUIZ_MIN_ITEMS,
    'scheduled_date'    => '',
    'scheduled_time'    => '',
    'description'       => '',
    'access_password'   => '',
    'allow_file_upload' => 0,
    'attachment_path'   => '',
];
/** @var array<string, string> $errors */
$errors = $errors ?? [];
/** @var string $heading */
$heading = $heading ?? 'Assessment';
/** @var string $submitLabel */
$submitLabel = $submitLabel ?? 'Save';
?>
<div class="form-card form-wide">
    <h2><?= e($heading) ?></h2>

    <?php if (!empty($errors)): ?>
        <div class="alert alert-error">
            <strong>Please fix the following:</strong>
            <ul>
                <?php foreach ($errors as $message): ?>
                    <li><?= e($message) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <form method="POST" enctype="multipart/form-data" novalidate>
        <?= csrfField() ?>

        <div class="form-grid">
            <div class="form-field form-field-wide">
                <label for="title">Title</label>
                <input type="text" id="title" name="title" maxlength="150" value="<?= e($form['title']) ?>" required>
                <?php if (isset($errors['title'])): ?><span class="field-error"><?= e($errors['title']) ?></span><?php endif; ?>
            </div>

            <div class="form-field">
                <label for="type">Assessment type</label>
                <select
                    id="type"
                    name="type"
                    data-quiz-min="<?= (int)QUIZ_MIN_ITEMS ?>"
                    data-quiz-max="<?= (int)QUIZ_MAX_ITEMS ?>"
                    data-exam-min="<?= (int)EXAM_MIN_ITEMS ?>"
                    data-exam-max="<?= (int)EXAM_MAX_ITEMS ?>"
                >
                    <option value="quiz" <?= $form['type'] === 'quiz' ? 'selected' : '' ?>>LAB Quiz (<?= QUIZ_MIN_ITEMS ?>&ndash;<?= QUIZ_MAX_ITEMS ?> items)</option>
                    <option value="exam" <?= $form['type'] === 'exam' ? 'selected' : '' ?>>LAB Exam (<?= EXAM_MIN_ITEMS ?>&ndash;<?= EXAM_MAX_ITEMS ?> items)</option>
                </select>
                <?php if (isset($errors['type'])): ?><span class="field-error"><?= e($errors['type']) ?></span><?php endif; ?>
            </div>

            <div class="form-field">
                <label for="max_items">Number of items</label>
                <input type="number" id="max_items" name="max_items" min="<?= QUIZ_MIN_ITEMS ?>" max="<?= EXAM_MAX_ITEMS ?>" value="<?= e($form['max_items']) ?>" required>
                <small class="muted" id="items-hint">Quiz: <?= QUIZ_MIN_ITEMS ?>&ndash;<?= QUIZ_MAX_ITEMS ?> items. Exam: <?= EXAM_MIN_ITEMS ?>&ndash;<?= EXAM_MAX_ITEMS ?> items.</small>
                <?php if (isset($errors['max_items'])): ?><span class="field-error"><?= e($errors['max_items']) ?></span><?php endif; ?>
            </div>

            <div class="form-field">
                <label for="scheduled_date">Scheduled date</label>
                <input type="date" id="scheduled_date" name="scheduled_date" value="<?= e($form['scheduled_date']) ?>" required>
                <?php if (isset($errors['scheduled_date'])): ?><span class="field-error"><?= e($errors['scheduled_date']) ?></span><?php endif; ?>
            </div>

            <div class="form-field">
                <label for="scheduled_time">Scheduled time</label>
                <input type="time" id="scheduled_time" name="scheduled_time" value="<?= e($form['scheduled_time']) ?>" required>
                <?php if (isset($errors['scheduled_time'])): ?><span class="field-error"><?= e($errors['scheduled_time']) ?></span><?php endif; ?>
            </div>

            <div class="form-field form-field-wide">
                <label for="access_password">Quiz / Exam Access Password <small class="muted">(optional &mdash; students must type this password before starting)</small></label>
                <input type="text" id="access_password" name="access_password" maxlength="100"
                       placeholder="Leave blank if no password is required"
                       value="<?= e($form['access_password']) ?>" autocomplete="off">
                <?php if (isset($errors['access_password'])): ?><span class="field-error"><?= e($errors['access_password']) ?></span><?php endif; ?>
            </div>

            <div class="form-field form-field-wide">
                <label for="description">Instructions / coverage (optional)</label>
                <textarea id="description" name="description" rows="3" maxlength="1000"><?= e($form['description']) ?></textarea>
                <?php if (isset($errors['description'])): ?><span class="field-error"><?= e($errors['description']) ?></span><?php endif; ?>
            </div>

            <div class="form-field form-field-wide">
                <label class="checkbox-inline">
                    <input type="checkbox" name="allow_file_upload" value="1" <?= !empty($form['allow_file_upload']) ? 'checked' : '' ?>>
                    Enable student drag-and-drop file submission during this quiz/exam
                </label>
            </div>

            <div class="form-field form-field-wide">
                <label>Reference / Dataset Attachment (Drag &amp; Drop, max 15 MB)</label>
                <div class="dropzone" id="instructorAttachmentDropzone">
                    <p class="dropzone-title" id="instructorAttachmentText">Drag &amp; drop a file here (PDF, DOCX, XLSX, CSV, ZIP, Image), or click to browse</p>
                    <small class="muted">Students can download this file while taking the quiz or exam.</small>
                    <input type="file" name="attachment_file" id="instructorAttachmentInput" hidden>
                </div>
                <?php if (!empty($form['attachment_path'])): ?>
                    <div class="attachment-existing">
                        <span>Current file: <a href="<?= e(url('uploads/assessments/' . rawurlencode($form['attachment_path']))) ?>" download><?= e($form['attachment_path']) ?></a></span>
                        <label class="checkbox-inline" style="margin-top:6px;">
                            <input type="checkbox" name="remove_attachment" value="1"> Remove current file
                        </label>
                    </div>
                <?php endif; ?>
                <?php if (isset($errors['attachment_file'])): ?><span class="field-error"><?= e($errors['attachment_file']) ?></span><?php endif; ?>
            </div>

            <div class="form-actions form-field-wide">
                <button type="submit" class="btn btn-primary"><?= e($submitLabel) ?></button>
                <a href="<?= e(url('pages/assessments/index.php')) ?>" class="btn btn-secondary">Cancel</a>
            </div>
        </div>
    </form>
</div>

<script>
(function () {
    var type = document.getElementById('type');
    var items = document.getElementById('max_items');
    var hint = document.getElementById('items-hint');
    var limits = {
        quiz: [Number(type.dataset.quizMin), Number(type.dataset.quizMax)],
        exam: [Number(type.dataset.examMin), Number(type.dataset.examMax)]
    };

    function sync() {
        var l = limits[type.value];
        if (!l) { return; }
        items.min = String(l[0]);
        items.max = String(l[1]);
        hint.textContent = type.value.charAt(0).toUpperCase() + type.value.slice(1) +
            ': ' + l[0] + '–' + l[1] + ' items.';
    }

    type.addEventListener('change', sync);
    sync();

    var zone = document.getElementById('instructorAttachmentDropzone');
    var input = document.getElementById('instructorAttachmentInput');
    var text = document.getElementById('instructorAttachmentText');
    if (zone && input) {
        zone.addEventListener('click', function () { input.click(); });
        zone.addEventListener('dragover', function (e) { e.preventDefault(); zone.classList.add('dragover'); });
        zone.addEventListener('dragleave', function () { zone.classList.remove('dragover'); });
        zone.addEventListener('drop', function (e) {
            e.preventDefault();
            zone.classList.remove('dragover');
            if (e.dataTransfer && e.dataTransfer.files.length) {
                input.files = e.dataTransfer.files;
                text.textContent = 'Selected: ' + e.dataTransfer.files[0].name;
            }
        });
        input.addEventListener('change', function () {
            if (input.files.length) {
                text.textContent = 'Selected: ' + input.files[0].name;
            }
        });
    }
})();
</script>
