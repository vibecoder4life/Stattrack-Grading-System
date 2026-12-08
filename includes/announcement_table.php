<?php
/**
 * includes/announcement_table.php
 * Table of LAB quiz/exam announcements, shared by the dashboard and calendar.
 * Expects: $tableRows (array of rows from fetchAnnouncements) and $role (string).
 */
require_once __DIR__ . '/auth.php';

/** @var array<int, array<string, mixed>> $tableRows */
$tableRows = $tableRows ?? [];
/** @var string $role */
$role = $role ?? 'student';
?>
<div class="table-wrap announcement-table">
<table>
    <thead>
        <tr>
            <th>Title</th>
            <th>Type</th>
            <th>Schedule</th>
            <th>Questions ready</th>
            <th>Status</th>
            <th>Action</th>
        </tr>
    </thead>
    <tbody>
        <?php foreach ($tableRows as $item): ?>
            <?php $status = assessmentStatus($item, $role); ?>
            <tr id="evt-<?= (int)$item['assessment_id'] ?>">
                <td data-label="Title">
                    <strong><?= e($item['title']) ?></strong>
                    <?php if (!empty($item['access_password'])): ?>
                        <span class="badge badge-lock" title="Requires password to start">Password</span>
                    <?php endif; ?>
                    <?php if (!empty($item['attachment_path'])): ?>
                        <span class="badge badge-file" title="Includes reference file">File Attached</span>
                    <?php endif; ?>
                    <?php if (!empty($item['allow_file_upload'])): ?>
                        <span class="badge badge-upload" title="Allows student file drop">File Upload</span>
                    <?php endif; ?>
                    <?php if (!empty($item['description'])): ?>
                        <br><small><?= e($item['description']) ?></small>
                    <?php endif; ?>
                    <?php if ($role === 'student'): ?>
                        <br><small class="muted">By <?= e($item['instructor_name']) ?></small>
                    <?php endif; ?>
                </td>
                <td data-label="Type"><span class="badge badge-<?= e($item['type']) ?>"><?= e(strtoupper($item['type'])) ?></span></td>
                <td data-label="Schedule"><?= e(formatSchedule($item['scheduled_date'], $item['scheduled_time'])) ?></td>
                <td data-label="Questions ready"><?= (int)$item['question_count'] ?> / <?= (int)$item['max_items'] ?></td>
                <td data-label="Status"><span class="badge status-<?= e($status['key']) ?>"><?= e($status['label']) ?></span></td>
                <td data-label="Action" class="action-cell">
                    <?php if ($role === 'student'): ?>
                        <?php if ($status['can_take']): ?>
                            <a href="<?= e(url('pages/exam/take.php?id=' . (int)$item['assessment_id'])) ?>" class="btn btn-primary btn-sm">Take <?= e(ucfirst($item['type'])) ?></a>
                        <?php else: ?>
                            <span class="muted">&mdash;</span>
                        <?php endif; ?>
                    <?php else: ?>
                        <a href="<?= e(url('pages/assessments/questions.php?id=' . (int)$item['assessment_id'])) ?>" class="btn btn-secondary btn-sm">Questions</a>
                        <a href="<?= e(url('pages/scores/encode.php?assessment_id=' . (int)$item['assessment_id'])) ?>" class="btn btn-primary btn-sm">Encode Scores</a>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
    </tbody>
</table>
</div>
