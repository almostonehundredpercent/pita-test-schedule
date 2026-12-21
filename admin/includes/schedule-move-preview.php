<?php
if (!isset($workflowCsrfToken)) {
    http_response_code(404);
    return;
}
?>
            <div class="workflow-move" id="move-preview" aria-live="polite">
              <?php if ($moveError): ?><p class="notice error" role="alert"><?= e($moveError) ?></p>
              <?php elseif ($movePreview): $meeting = $movePreview['meeting']; ?>
                <h4>Edit <?= e($selectedMeeting['subject_code'] ?? '') ?> · <?= e($selectedMeeting['section_code'] ?? '') ?></h4>
                <p class="workflow-current">Current: <?= e(ucfirst(strtolower($meeting['day_of_week']))) ?> · <?= e(scheduleTimeLabel($meeting['start_time'])) ?>–<?= e(scheduleTimeLabel($meeting['end_time'])) ?> · Room <?= e($selectedMeeting['room_code'] ?? '') ?></p>
                <?php if (!empty($movePreview['alternatives']) && $movePreview['options']): ?>
                  <p data-alternatives class="alert alert-warning">That move is unavailable. Your class has not moved. Choose another available time or room below.</p>
                <?php endif; ?>
                <?php if (!$movePreview['options']): ?>
                  <?php if (!empty($destination)): ?><p>The selected destination is unavailable. The class has not moved.</p><?php endif; ?>
                  <p><?= e($movePreview['reason'] ?? 'No alternative time and room found. Check block meeting days, other meetings of this subject, faculty hours and room requirements.') ?></p>
                  <a href="faculty-preferences?faculty=<?= (int)$meeting['instructor_id'] ?>#qualifications">Review qualifications</a>
                  · <a href="instructor-availability?instructor_id=<?= (int)$meeting['instructor_id'] ?>">Check faculty hours</a>
                <?php else: ?>
                  <form method="post" data-loading-action="clash-move">
                    <input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="action" value="move_clash">
                    <input type="hidden" name="academic_year_id" value="<?= $selectedYearId ?>"><input type="hidden" name="semester_id" value="<?= $selectedSemesterId ?>">
                    <input type="hidden" name="schedule_id" value="<?= (int)$meeting['id'] ?>"><input type="hidden" name="previous_room_id" value="<?= (int)$meeting['room_id'] ?>"><input type="hidden" name="previous_slot_id" value="<?= (int)$meeting['time_slot_id'] ?>"><input type="hidden" name="previous_status" value="<?= e($meeting['status']) ?>">
                    <fieldset>
                      <legend>Choose a new time and room</legend>
                      <?php foreach ($movePreview['options'] as $option): ?>
                        <label class="workflow-move-choice">
                          <input type="radio" name="move_option" value="<?= (int)$option['room_id'] ?>:<?= $option['id'] ? (int)$option['id'] : e(workflowSlotKey($option)) ?>" required>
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
