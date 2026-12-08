
<?php
require __DIR__ . '/../config/bootstrap.php';
require_manager();

// 1. Get shift ID
$shiftId = filter_var(
    $_GET['id'] ?? null,
    FILTER_VALIDATE_INT
);

if (!$shiftId) {
    http_response_code(400);
    exit('A valid shift ID is required.');
}

// 2. Get shift details
$statement = $pdo->prepare(
    'SELECT * FROM shifts WHERE shift_id = :shift_id'
);

$statement->execute([
    'shift_id' => $shiftId
]);

$shift = $statement->fetch();

if (!$shift) {
    http_response_code(404);
    exit('Shift not found.');
}

// Scheduled and completed shifts can be edited; cancelled shifts remain read-only.
if (!in_array($shift['status'], ['scheduled', 'completed'], true)) {
    set_flash('Cancelled shifts cannot be edited.', 'error');
    redirect_to('shifts.php');
}

// 3. Get the current staff member's name
$statement = $pdo->prepare(
    'SELECT full_name
     FROM staff
     WHERE staff_id = :staff_id'
);

$statement->execute([
    'staff_id' => $shift['staff_id']
]);

$currentStaffName = $statement->fetchColumn();

if ($currentStaffName === false) {
    http_response_code(404);
    exit('The staff member assigned to this shift was not found.');
}

// 4. Available departments
$departments = [
    'Front Office',
    'Back Office',
    'Room Division',
    'Maintenance',
    'Concierge'
];

// 5. Available shift types
$shiftTypes = [
    'morning',
    'afternoon',
    'night'
];

// 6. Existing shift information
$old = [
    'staff_name' => $currentStaffName,
    'position' => $shift['position'],
    'shift_type' => $shift['shift_type'],
    'shift_date' => $shift['shift_date'],
    'start_time' => substr($shift['start_time'], 0, 5),
    'end_time' => substr($shift['end_time'], 0, 5),
    'department' => $shift['department']
];

$errors = [];

// 7. Process submitted form
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verify_csrf();

    // Check submitted shift ID
    $postedShiftId = filter_var(
        $_POST['shift_id'] ?? null,
        FILTER_VALIDATE_INT
    );

    if ($postedShiftId !== $shiftId) {
        http_response_code(400);
        exit('The submitted shift ID is invalid.');
    }

    // Collect submitted information
    foreach ($old as $field => $default) {
        $old[$field] = trim(
            (string) ($_POST[$field] ?? $default)
        );
    }

    // 8. Validate and find the rewritten staff member
    $staffId = null;

    if ($old['staff_name'] === '' || strlen($old['staff_name']) > 150) {
        $errors[] = 'Enter a valid staff member name.';
    } else {
        $statement = $pdo->prepare(
            'SELECT st.staff_id
             FROM staff st
             LEFT JOIN users u ON u.user_id = st.user_id
             WHERE st.full_name = :full_name
             AND (u.user_id IS NULL OR u.role = \'staff\')'
        );
        $statement->execute(['full_name' => $old['staff_name']]);
        $matchingStaff = $statement->fetchAll(PDO::FETCH_COLUMN);

        if (count($matchingStaff) === 0) {
            $errors[] = 'No registered staff member was found with that name.';
        } elseif (count($matchingStaff) > 1) {
            $errors[] = 'More than one staff member has that name. Please use a unique name.';
        } else {
            $staffId = (int) $matchingStaff[0];
        }
    }

    // 9. Validate position
    if ($old['position'] === '' ||
        strlen($old['position']) > 80) {

        $errors[] = 'Enter a position of up to 80 characters.';
    }

    // 10. Validate shift type
    if (!in_array($old['shift_type'], $shiftTypes, true)) {

        $errors[] = 'Choose a valid shift type.';
    }

    // 11. Validate date
    if (!valid_date($old['shift_date'])) {

        $errors[] = 'Enter a valid shift date.';
    }

    // 12. Validate time
    if (
        !valid_time($old['start_time']) ||
        !valid_time($old['end_time']) ||
        $old['start_time'] >= $old['end_time']
    ) {

        $errors[] = 'Enter valid 24-hour times with the end time after the start time.';
    }

    // 13. Validate department
    if (!in_array($old['department'], $departments, true)) {

        $errors[] = 'Choose a valid department.';
    }

    // 14. Save updated information
    if (!$errors) {

        try {

            $pdo->beginTransaction();

            // Confirm staff member still exists
            $statement = $pdo->prepare(
                'SELECT st.staff_id
                 FROM staff st
                 LEFT JOIN users u ON u.user_id = st.user_id
                 WHERE st.staff_id = :staff_id
                 AND st.full_name = :full_name
                 AND (u.user_id IS NULL OR u.role = \'staff\')
                 FOR UPDATE'
            );

            $statement->execute([
                'staff_id' => $staffId,
                'full_name' => $old['staff_name']
            ]);

            if (!$statement->fetch()) {

                $errors[] = 'The selected staff member is no longer available.';

            } else {

                // Check shift status
                $statement = $pdo->prepare(
                    'SELECT status
                     FROM shifts
                     WHERE shift_id = :shift_id
                     FOR UPDATE'
                );

                $statement->execute([
                    'shift_id' => $shiftId
                ]);

                if (!in_array($statement->fetchColumn(), ['scheduled', 'completed'], true)) {

                    $errors[] = 'This shift is no longer available for editing.';

                } else {

                    // Check overlapping shifts
                    $statement = $pdo->prepare(
                        "SELECT COUNT(*)
                         FROM shifts
                         WHERE staff_id = :staff_id
                         AND shift_date = :shift_date
                         AND status = 'scheduled'
                         AND start_time < :end_time
                         AND end_time > :start_time
                         AND shift_id <> :shift_id"
                    );

                    $statement->execute([

                        'staff_id' => $staffId,

                        'shift_date' => $old['shift_date'],

                        'end_time' => $old['end_time'],

                        'start_time' => $old['start_time'],

                        'shift_id' => $shiftId

                    ]);

                    if ((int) $statement->fetchColumn() > 0) {

                        $errors[] = 'This shift overlaps another scheduled shift for the selected staff member.';

                    } else {

                        // Update shift in database
                        $statement = $pdo->prepare(
                            'UPDATE shifts
                             SET staff_id = :staff_id,
                                 position = :position,
                                 shift_type = :shift_type,
                                 shift_date = :shift_date,
                                 start_time = :start_time,
                                 end_time = :end_time,
                                 department = :department
                             WHERE shift_id = :shift_id'
                        );

                        $statement->execute([

                            'staff_id' => $staffId,

                            'position' => $old['position'],

                            'shift_type' => $old['shift_type'],

                            'shift_date' => $old['shift_date'],

                            'start_time' => $old['start_time'],

                            'end_time' => $old['end_time'],

                            'department' => $old['department'],

                            'shift_id' => $shiftId

                        ]);
                    }
                }
            }

            // 15. Commit or rollback
            if ($errors) {

                $pdo->rollBack();

            } else {

                $pdo->commit();

                set_flash('Shift details updated.');

                redirect_to('shifts.php');
            }

        } catch (PDOException $exception) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log(
                'Shift update failed: ' . $exception->getMessage()
            );

            $errors[] = 'The shift could not be updated. Check the assignment and try again.';
        }
    }
}

// 16. Page settings
$pageTitle = 'Edit shift';
$activePage = 'shifts';

require __DIR__ . '/../app/views/layouts/header.php';
?>

<!-- PAGE HEADING -->
<section class="app-page-heading">

    <div>

        <p class="eyebrow">
            <span></span> SHIFT PLANNING
        </p>

        <h1>Edit shift</h1>

        <p class="muted-copy">
            Update the assignment while keeping staff schedules conflict-free.
        </p>

    </div>

    <a class="button-link secondary-button"
       href="<?= h(app_url('shifts.php')) ?>">

        Back to shifts

    </a>

</section>


<!-- EDIT SHIFT FORM -->
<section class="content-panel form-panel account-panel">

    <?php if ($errors): ?>

        <div class="form-errors" role="alert">

            <?php foreach ($errors as $error): ?>

                <p><?= h($error) ?></p>

            <?php endforeach; ?>

        </div>

    <?php endif; ?>


    <form class="form-stack" method="post">

        <?php csrf_input(); ?>

        <input type="hidden"
               name="shift_id"
               value="<?= (int) $shiftId ?>">


        <!-- STAFF NAME: TEXT INPUT, NOT DROPDOWN -->
        <label>
            Staff member

            <input
                type="text"
                name="staff_name"
                value="<?= h($old['staff_name']) ?>"
                placeholder="Enter staff member's full name"
                required
                maxlength="150"
            >

        </label>


        <!-- POSITION -->
        <label>
            Position type

            <input
                type="text"
                name="position"
                value="<?= h($old['position']) ?>"
                required
                maxlength="80"
            >

        </label>


        <!-- SHIFT TYPE -->
        <label>
            Shift type

            <select name="shift_type" required>

                <?php foreach ($shiftTypes as $type): ?>

                    <option
                        value="<?= h($type) ?>"
                        <?= $old['shift_type'] === $type
                            ? 'selected' : '' ?>
                    >

                        <?= h(ucfirst($type)) ?>

                    </option>

                <?php endforeach; ?>

            </select>

        </label>


        <!-- DATE -->
        <label>
            Date

            <input
                type="date"
                name="shift_date"
                value="<?= h($old['shift_date']) ?>"
                required
            >

        </label>


        <!-- START AND END TIME -->
        <div class="form-row">

            <label>
                Start

                <input
                    type="time"
                    name="start_time"
                    value="<?= h($old['start_time']) ?>"
                    required
                >

            </label>

            <label>
                End

                <input
                    type="time"
                    name="end_time"
                    value="<?= h($old['end_time']) ?>"
                    required
                >

            </label>

        </div>


        <!-- DEPARTMENT -->
        <label>
            Department

            <select name="department" required>

                <option value="">
                    Choose a department
                </option>

                <?php foreach ($departments as $department): ?>

                    <option
                        value="<?= h($department) ?>"
                        <?= $old['department'] === $department
                            ? 'selected' : '' ?>
                    >

                        <?= h($department) ?>

                    </option>

                <?php endforeach; ?>

            </select>

        </label>


        <!-- SAVE BUTTON -->
        <button class="primary-button" type="submit">
            Save changes
        </button>

    </form>

</section>

<?php require __DIR__ . '/../app/views/layouts/footer.php'; ?>
