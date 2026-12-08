<?php
require __DIR__ . '/../config/bootstrap.php';
require_manager();

$errors = [];
$departments = ['Front Office', 'Back Office', 'Room Division', 'Maintenance', 'Concierge'];
$staff = $pdo->query(
    'SELECT st.staff_id, st.full_name, st.role
     FROM staff st LEFT JOIN users u ON u.user_id = st.user_id
     WHERE u.user_id IS NULL OR u.role = \'staff\'
     ORDER BY st.full_name'
)->fetchAll();
$shiftTypes = ['morning', 'afternoon', 'night'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'cancel') {
        $shiftId = filter_var($_POST['shift_id'] ?? null, FILTER_VALIDATE_INT);
        if (!$shiftId) {
            set_flash('Select a valid shift.', 'error');
        } else {
            $statement = $pdo->prepare("UPDATE shifts SET status = 'cancelled' WHERE shift_id = :shift_id AND status = 'scheduled'");
            $statement->execute(['shift_id' => $shiftId]);
            set_flash($statement->rowCount() ? 'Shift cancelled.' : 'That shift is no longer scheduled.', $statement->rowCount() ? 'success' : 'error');
        }
        redirect_to('shifts.php');
    }

    if ($action === 'complete') {
        $shiftId = filter_var($_POST['shift_id'] ?? null, FILTER_VALIDATE_INT);
        if (!$shiftId) {
            set_flash('Select a valid shift.', 'error');
        } else {
            $statement = $pdo->prepare("UPDATE shifts SET status = 'completed' WHERE shift_id = :shift_id AND status = 'scheduled'");
            $statement->execute(['shift_id' => $shiftId]);
            set_flash($statement->rowCount() ? 'Shift marked as completed.' : 'That shift is no longer scheduled.', $statement->rowCount() ? 'success' : 'error');
        }
        redirect_to('shifts.php');
    }

    if ($action === 'delete') {
        $shiftId = filter_var($_POST['shift_id'] ?? null, FILTER_VALIDATE_INT);
        if (!$shiftId) {
            set_flash('Select a valid shift.', 'error');
        } else {
            try {
                $pdo->beginTransaction();
                $statement = $pdo->prepare('SELECT shift_id FROM shifts WHERE shift_id = :shift_id FOR UPDATE');
                $statement->execute(['shift_id' => $shiftId]);
                if (!$statement->fetch()) {
                    $pdo->rollBack();
                    set_flash('That shift no longer exists.', 'error');
                } else {
                    $statement = $pdo->prepare('DELETE FROM shifts WHERE shift_id = :shift_id');
                    $statement->execute(['shift_id' => $shiftId]);
                    $pdo->commit();
                    set_flash('Shift and any linked requests deleted.');
                }
            } catch (PDOException $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('Shift deletion failed: ' . $exception->getMessage());
                set_flash('The shift could not be deleted. Please try again.', 'error');
            }
        }
        redirect_to('shifts.php');
    }

    if ($action === 'create') {
        $staffId = filter_var($_POST['staff_id'] ?? null, FILTER_VALIDATE_INT);
        $position = trim((string) ($_POST['position'] ?? ''));
        $shiftType = (string) ($_POST['shift_type'] ?? '');
        $date = trim((string) ($_POST['shift_date'] ?? ''));
        $start = trim((string) ($_POST['start_time'] ?? ''));
        $end = trim((string) ($_POST['end_time'] ?? ''));
        $department = trim((string) ($_POST['department'] ?? ''));

        if (!$staffId || $staffId < 1) {
            $errors[] = 'Choose a valid staff member.';
        } else {
            $statement = $pdo->prepare(
                'SELECT st.staff_id
                 FROM staff st
                 LEFT JOIN users u ON u.user_id = st.user_id
                 WHERE st.staff_id = :staff_id
                 AND (u.user_id IS NULL OR u.role = \'staff\')'
            );
            $statement->execute(['staff_id' => $staffId]);
            if (!$statement->fetchColumn()) {
                $errors[] = 'Choose a valid staff member.';
            }
        }
        if ($position === '' || strlen($position) > 80) {
            $errors[] = 'Enter a position of up to 80 characters.';
        }
        if (!in_array($shiftType, $shiftTypes, true)) {
            $errors[] = 'Choose a shift type.';
        }
        if (!valid_date($date)) {
            $errors[] = 'Enter a valid shift date.';
        }
        if (!valid_time($start) || !valid_time($end) || $start >= $end) {
            $errors[] = 'Enter valid 24-hour times with the end time after the start time.';
        }
        if (!in_array($department, $departments, true)) {
            $errors[] = 'Choose a valid department.';
        }

        if (!$errors) {
            try {
                $pdo->beginTransaction();
                $statement = $pdo->prepare(
                    'SELECT st.staff_id FROM staff st
                     LEFT JOIN users u ON u.user_id = st.user_id
                     WHERE st.staff_id = :staff_id AND (u.user_id IS NULL OR u.role = \'staff\')
                     FOR UPDATE'
                );
                $statement->execute(['staff_id' => $staffId]);
                if (!$statement->fetch()) {
                    $errors[] = 'That staff member does not exist.';
                } else {
                    $statement = $pdo->prepare(
                        "SELECT COUNT(*) FROM shifts
                         WHERE staff_id = :staff_id AND shift_date = :shift_date AND status = 'scheduled'
                           AND start_time < :end_time AND end_time > :start_time"
                    );
                    $statement->execute([
                        'staff_id' => $staffId,
                        'shift_date' => $date,
                        'end_time' => $end,
                        'start_time' => $start,
                    ]);
                    if ((int) $statement->fetchColumn() > 0) {
                        $errors[] = 'This shift overlaps another scheduled shift for the selected staff member.';
                    } else {
                        $statement = $pdo->prepare(
                            'INSERT INTO shifts (staff_id, position, shift_type, shift_date, start_time, end_time, department)
                             VALUES (:staff_id, :position, :shift_type, :shift_date, :start_time, :end_time, :department)'
                        );
                        $statement->execute([
                            'staff_id' => $staffId,
                            'position' => $position,
                            'shift_type' => $shiftType,
                            'shift_date' => $date,
                            'start_time' => $start,
                            'end_time' => $end,
                            'department' => $department,
                        ]);
                    }
                }

                if ($errors) {
                    $pdo->rollBack();
                } else {
                    $pdo->commit();
                    set_flash('Shift created and added to the staff schedule.');
                    redirect_to('shifts.php');
                }
            } catch (PDOException $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('Shift creation failed: ' . $exception->getMessage());
                $errors[] = 'The shift could not be saved. Check the staff assignment and try again.';
            }
        }
    }
}

$shifts = $pdo->query(
    "SELECT sh.shift_id, sh.position, sh.shift_type, sh.shift_date, sh.start_time, sh.end_time, sh.department, sh.status,
            st.full_name
     FROM shifts sh
     JOIN staff st ON st.staff_id = sh.staff_id
     LEFT JOIN users u ON u.user_id = st.user_id
     WHERE (u.user_id IS NULL OR u.role = 'staff')
       AND sh.shift_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
     ORDER BY sh.shift_date, sh.start_time LIMIT 100"
)->fetchAll();

$pageTitle = 'Shift planning';
$activePage = 'shifts';
require __DIR__ . '/../app/views/layouts/header.php';
?>
<section class="app-page-heading">
    <div>
        <p class="eyebrow"><span></span> SHIFT PLANNING</p>
        <h1>Build the team schedule</h1>
        <p class="muted-copy">Assign coverage by date and department. Overlapping scheduled shifts are blocked.</p>
    </div>
</section>

<section class="content-panel">
    <div class="panel-heading"><div><p class="panel-label">SCHEDULE</p><h2>Recent and upcoming shifts</h2></div></div>
    <?php if (!$shifts): ?>
        <div class="empty-state"><strong>No shifts to show</strong><p>Create a shift with the form below to start the schedule.</p></div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead><tr><th>Date</th><th>Staff member</th><th>Shift type</th><th>Hours</th><th>Department</th><th>Position</th><th>Actions</th></tr></thead>
                <tbody>
                    <?php foreach ($shifts as $shift): ?>
                        <tr>
                            <td><?= h(date('D, M j', strtotime($shift['shift_date']))) ?></td>
                            <td><?= h($shift['full_name']) ?></td>
                            <td><span class="shift-type-tag shift-type-<?= h($shift['shift_type']) ?>"><?= h(ucfirst($shift['shift_type'])) ?></span></td>
                            <td><?= h(date('g:i A', strtotime($shift['start_time']))) ?>–<?= h(date('g:i A', strtotime($shift['end_time']))) ?></td>
                            <td><?= h($shift['department']) ?></td>
                            <td><?= h($shift['position']) ?></td>
                            <td>
                                <div class="member-actions shift-actions">
                                    <?php if ($shift['status'] !== 'scheduled'): ?>
                                        <span class="status-tag status-<?= h($shift['status']) ?>"><?= h(ucfirst($shift['status'])) ?></span>
                                    <?php endif; ?>
                                    <div class="shift-action-buttons">
                                <?php if ($shift['status'] === 'scheduled'): ?>
                                    <form method="post" class="inline-form" onsubmit="return confirm('Mark this shift as completed?');">
                                        <?php csrf_input(); ?>
                                        <input type="hidden" name="action" value="complete">
                                        <input type="hidden" name="shift_id" value="<?= (int) $shift['shift_id'] ?>">
                                        <button class="small-button edit-button" type="submit">Complete</button>
                                    </form>
                                    <form method="post" class="inline-form" onsubmit="return confirm('Cancel this shift?');">
                                        <?php csrf_input(); ?>
                                        <input type="hidden" name="action" value="cancel">
                                        <input type="hidden" name="shift_id" value="<?= (int) $shift['shift_id'] ?>">
                                        <button class="small-button danger-button" type="submit">Cancel</button>
                                    </form>
                                <?php endif; ?>
                                <?php if (in_array($shift['status'], ['scheduled', 'completed'], true)): ?>
                                    <a class="small-button edit-button" href="<?= h(app_url('edit_shift.php?id=' . (int) $shift['shift_id'])) ?>">Edit</a>
                                <?php endif; ?>
                                    <form method="post" class="inline-form" onsubmit="return confirm('Permanently delete this shift and any linked requests?');">
                                        <?php csrf_input(); ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="shift_id" value="<?= (int) $shift['shift_id'] ?>">
                                        <button class="small-button danger-button" type="submit">Delete</button>
                                    </form>
                                    </div>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<section class="content-panel department-management shift-workspace" id="department-tools">
    <div class="panel-heading">
        <div>
            <p class="panel-label">SHIFT AND TEAM SETUP</p>
            <h2>Create a shift</h2>
        </div>
        <a class="quiet-link" href="<?= h(app_url('staff.php#departments')) ?>">View department schedules →</a>
    </div>
    <div class="shift-workspace-grid">
        <section class="department-tool">
            <?php if ($errors): ?><div class="form-errors" role="alert"><?php foreach ($errors as $error): ?><p><?= h($error) ?></p><?php endforeach; ?></div><?php endif; ?>
            <?php if (!$staff): ?>
                <div class="empty-state compact"><strong>Add staff first</strong><p>A shift needs an assigned staff member.</p><a class="quiet-link" href="<?= h(app_url('add_member.php')) ?>">Add a member →</a></div>
            <?php else: ?>
                <form class="form-stack" method="post">
                    <?php csrf_input(); ?>
                    <input type="hidden" name="action" value="create">
                    <label>Staff member
                        <select name="staff_id" required>
                            <option value="">Choose a staff member</option>
                            <?php foreach ($staff as $member): ?>
                                <option value="<?= (int) $member['staff_id'] ?>" <?= (string) ($_POST['staff_id'] ?? '') === (string) $member['staff_id'] ? 'selected' : '' ?>><?= h($member['full_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label>Position type<input name="position" maxlength="80" value="<?= h(($_POST['action'] ?? '') === 'create' ? ($_POST['position'] ?? '') : '') ?>" required></label>
                    <label>Shift type
                        <select name="shift_type" required>
                            <option value="">Select a shift type</option>
                            <?php foreach ($shiftTypes as $type): ?>
                                <option value="<?= h($type) ?>" <?= ($_POST['shift_type'] ?? '') === $type ? 'selected' : '' ?>><?= h(ucfirst($type)) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label>Date<input type="date" name="shift_date" value="<?= h($_POST['shift_date'] ?? '') ?>" required></label>
                    <div class="form-row">
                        <label>Start<input type="time" name="start_time" value="<?= h($_POST['start_time'] ?? '') ?>" required></label>
                        <label>End<input type="time" name="end_time" value="<?= h($_POST['end_time'] ?? '') ?>" required></label>
                    </div>
                    <label>Shift department
                        <select name="department" required>
                            <option value="">Choose a department</option>
                            <?php foreach ($departments as $department): ?>
                                <option value="<?= h($department) ?>" <?= ($_POST['action'] ?? '') === 'create' && ($_POST['department'] ?? '') === $department ? 'selected' : '' ?>><?= h($department) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <button class="primary-button" type="submit">Add shift</button>
                </form>
            <?php endif; ?>
        </section>
    </div>
</section>
<?php require __DIR__ . '/../app/views/layouts/footer.php'; ?>
