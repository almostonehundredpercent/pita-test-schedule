<?php
if (!isset($workflowCsrfToken)) {
    http_response_code(404);
    return;
}
?>
            <?php
$dropRejections = [];
if (!empty($destination) && empty($movePreview['options'])) {
    $dropRejections = $moveError ? [$moveError] : array_values(array_unique($movePreview['rejections'] ?? []));
    if (!$dropRejections) {
        $dropRejections = [$selectedMeeting
            ? 'There is no available time slot for this class in the selected room and time.'
            : 'This class is no longer available to move. Reload the timetable and try again.'];
    }
}
?>
            <div class="workflow-move" id="move-preview" aria-live="polite"<?= $dropRejections ? ' data-drop-rejected' : '' ?>>
              <?php if ($dropRejections): ?>
                <?php if ($selectedMeeting): ?>
                  <p data-drop-context><?= e($selectedMeeting['subject_code'] . ' · ' . $selectedMeeting['section_code'] . ' · ' . $selectedYearName . ' · ' . $selectedSemesterName) ?></p>
                <?php endif; ?>
                <ul data-drop-reasons><?php foreach (array_slice($dropRejections, 0, 4) as $reason): ?><li><?= e($reason) ?></li><?php endforeach; ?></ul>
              <?php endif; ?>
              <?php if ($moveError): ?><p class="notice error" role="alert"><?= e($moveError) ?></p>
              <?php elseif ($movePreview): $meeting = $movePreview['meeting']; ?>
                <h4>Edit <?= e($selectedMeeting['subject_code'] ?? '') ?> · <?= e($selectedMeeting['section_code'] ?? '') ?></h4>
                <p class="workflow-current">Current: <?= e(ucfirst(strtolower($meeting['day_of_week']))) ?> · <?= e(scheduleTimeLabel($meeting['start_time'])) ?>–<?= e(scheduleTimeLabel($meeting['end_time'])) ?> · Room <?= e($selectedMeeting['room_code'] ?? '') ?></p>
                <?php if (!empty($movePreview['qualification_missing'])): ?>
                  <p class="alert alert-warning">No current qualification is recorded. This move keeps the existing instructor. <a href="faculty-preferences?faculty=<?= (int)$meeting['instructor_id'] ?>#qualifications">Review qualifications</a></p>
                <?php endif; ?>
                <?php if (!$movePreview['options']): ?>
                  <p><?= e($movePreview['rejections'][0] ?? 'No alternative time and room found. Check the meeting days, faculty hours and available rooms.') ?></p>
                <?php else: ?>
                  <form method="post" data-loading-action="clash-move">
                    <input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="action" value="move_clash">
                    <input type="hidden" name="academic_year_id" value="<?= $selectedYearId ?>"><input type="hidden" name="semester_id" value="<?= $selectedSemesterId ?>">
                    <input type="hidden" name="schedule_id" value="<?= (int)$meeting['id'] ?>"><input type="hidden" name="previous_room_id" value="<?= (int)$meeting['room_id'] ?>"><input type="hidden" name="previous_slot_id" value="<?= (int)$meeting['time_slot_id'] ?>"><input type="hidden" name="previous_status" value="<?= e($meeting['status']) ?>">
                    <fieldset>
                      <legend>Choose a new time and room</legend>
                      <?php foreach ($movePreview['options'] as $option): ?>
                        <?php $optionValue = (int)$option['room_id'] . ':' . ((int)$option['id'] ?: $option['day_of_week'] . ':' . scheduleTimeMinutes($option['start_time'])); ?>
                        <label class="workflow-move-choice">
                          <input type="radio" name="move_option" value="<?= e($optionValue) ?>" required>
                          <span class="workflow-move-mark" aria-hidden="true"><i class="bi bi-check-lg"></i></span>
                          <span><?= e(ucfirst(strtolower($option['day_of_week']))) ?> · <?= e(scheduleTimeLabel($option['start_time'])) ?>–<?= e(scheduleTimeLabel($option['end_time'])) ?></span>
                          <strong><?= e($option['room_code']) ?></strong>
                        </label>
                      <?php endforeach; ?>
                    </fieldset>
                    <?php if ($meeting['status'] === 'PUBLISHED'): ?><p class="workflow-current">This updates the published timetable immediately.</p><?php endif; ?>
                    <button class="button" type="submit" data-loading-label="Applying move...">Apply move</button>
                  </form>
                <?php endif; ?>
              <?php else: ?>
                <h4>Suggested moves</h4>
                <p class="workflow-current">Choose an affected class to see available rooms and times.</p>
              <?php endif; ?>
            </div>
