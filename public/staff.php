<?php
require __DIR__ . '/../config/bootstrap.php';
require_manager();

$departments = staff_departments();
$departmentAliases = [
    'frontoffice' => 'Front Office',
    'backoffice' => 'Back Office',
    'roomdivision' => 'Room Division',
    'maintenance' => 'Maintenance',
    'concierge' => 'Concierge',
    'hospitality' => 'Room Division',
    'extraordinaryservice' => 'Maintenance',
    'extraodinaryservice' => 'Maintenance',
    'cleaner' => 'Front Office',
    'clearner' => 'Front Office',
    'housekeeping' => 'Back Office',
    'housekepeeeng' => 'Back Office',
];
$departmentSchedules = [];
$departmentMembers = [];
$scheduleDepartments = $departments;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'delete') {
        $staffId = filter_var($_POST['staff_id'] ?? null, FILTER_VALIDATE_INT);
        $user = current_user();

        if (!$staffId) {
            set_flash('Select a valid member.', 'error');
            redirect_to('staff.php');
        }
        if ($user['staff_id'] !== null && $user['staff_id'] === $staffId) {
            set_flash('You cannot delete your own account while signed in.', 'error');
            redirect_to('staff.php');
        }

        try {
            $pdo->beginTransaction();
            $statement = $pdo->prepare(
                'SELECT st.user_id, st.profile_image
                 FROM staff st LEFT JOIN users u ON u.user_id = st.user_id
                 WHERE st.staff_id = :staff_id AND (u.user_id IS NULL OR u.role = \'staff\')
                 FOR UPDATE'
            );
            $statement->execute(['staff_id' => $staffId]);
            $member = $statement->fetch();

            if (!$member) {
                $pdo->rollBack();
                set_flash('That member no longer exists.', 'error');
            } else {
                $statement = $pdo->prepare('DELETE FROM staff WHERE staff_id = :staff_id');
                $statement->execute(['staff_id' => $staffId]);
                if ($member['user_id'] !== null) {
                    $statement = $pdo->prepare('DELETE FROM users WHERE user_id = :user_id');
                    $statement->execute(['user_id' => $member['user_id']]);
                }
                $pdo->commit();
                remove_profile_image($member['profile_image']);
                set_flash('Member deleted along with their shifts and requests.');
            }
        } catch (PDOException $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Member deletion failed: ' . $exception->getMessage());
            set_flash('The member could not be deleted. Please try again.', 'error');
        }

        redirect_to('staff.php');
    }
}

foreach ($departments as $department) {
    $departmentSchedules[$department] = [];
    $departmentMembers[$department] = [];
}
$staffMembers = $pdo->query(
    'SELECT st.staff_id, st.full_name, st.role, st.department
     FROM staff st
     LEFT JOIN users u ON u.user_id = st.user_id
     WHERE u.user_id IS NULL OR u.role = \'staff\'
     ORDER BY st.full_name'
)->fetchAll();
foreach ($staffMembers as $member) {
    if ($member['department'] === null || trim($member['department']) === '') {
        $unassignedDepartment = 'Unassigned department';
        if (!isset($departmentMembers[$unassignedDepartment])) {
            $departmentMembers[$unassignedDepartment] = [];
            $departmentSchedules[$unassignedDepartment] = [];
            $scheduleDepartments[] = $unassignedDepartment;
        }
        $departmentMembers[$unassignedDepartment][] = $member;
        continue;
    }
    $departmentKey = strtolower((string) preg_replace('/[^a-z0-9]/i', '', $member['department']));
    $department = $departmentAliases[$departmentKey] ?? $member['department'];
    if (!isset($departmentMembers[$department])) {
        $departmentMembers[$department] = [];
        $departmentSchedules[$department] = [];
        $scheduleDepartments[] = $department;
    }
    $departmentMembers[$department][] = $member;
}
$departmentScheduleRows = $pdo->query(
    "SELECT s.shift_id, s.position, s.department, s.shift_date, s.start_time, s.end_time,
            st.staff_id, st.full_name
     FROM shifts s
     JOIN staff st ON st.staff_id = s.staff_id
     LEFT JOIN users u ON u.user_id = st.user_id
     WHERE (u.user_id IS NULL OR u.role = 'staff')
       AND s.status = 'scheduled' AND s.shift_date >= CURDATE()
     ORDER BY s.department, s.shift_date, s.start_time"
)->fetchAll();
foreach ($departmentScheduleRows as $shift) {
    $departmentKey = strtolower((string) preg_replace('/[^a-z0-9]/i', '', $shift['department']));
    $department = $departmentAliases[$departmentKey] ?? $shift['department'];
    if (!isset($departmentSchedules[$department])) {
        $departmentSchedules[$department] = [];
        $departmentMembers[$department] = [];
        $scheduleDepartments[] = $department;
    }
    $departmentSchedules[$department][] = $shift;
}
$pageTitle = 'Staff';
$activePage = 'staff';
require __DIR__ . '/../app/views/layouts/header.php';
?>
<section class="app-page-heading">
    <div>
        <p class="eyebrow"><span></span> TEAM DIRECTORY</p>
        <h1>Manage your team</h1>
        <p class="muted-copy">Add members, manage their accounts, and keep contact and position details together.</p>
    </div>
</section>

<section class="content-panel department-management" id="departments">
    <div class="panel-heading">
        <div>
            <p class="panel-label">TEAM ORGANIZATION</p>
            <h2>Department schedules</h2>
        </div>
    </div>
    <p class="muted-copy">View and manage members, positions, and upcoming working hours by department.</p>
    <div class="department-roster-grid">
        <?php foreach ($scheduleDepartments as $department): ?>
            <?php $shifts = $departmentSchedules[$department] ?? []; ?>
            <article class="department-roster-card">
                <div class="department-roster-heading">
                    <h3><?= h($department) ?></h3>
                    <span class="count-badge"><?= count($shifts) ?> shifts</span>
                </div>
                <div class="table-wrap">
                    <table class="data-table">
                        <thead><tr><th>Member</th><th>Position</th><th>Date</th><th>Start time</th><th>End time</th></tr></thead>
                        <tbody>
                            <?php $scheduledStaffIds = array_column($shifts, 'staff_id'); ?>
                            <?php if (!$shifts && empty($departmentMembers[$department])): ?>
                                <tr><td colspan="5" class="department-empty">No upcoming shifts</td></tr>
                            <?php else: ?>
                                <?php foreach ($shifts as $shift): ?>
                                    <tr>
                                        <td><?= h($shift['full_name']) ?></td>
                                        <td><?= h($shift['position']) ?></td>
                                        <td><?= h(date('D, M j, Y', strtotime($shift['shift_date']))) ?></td>
                                        <td><?= h(substr($shift['start_time'], 0, 5)) ?></td>
                                        <td><?= h(substr($shift['end_time'], 0, 5)) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                                <?php foreach ($departmentMembers[$department] ?? [] as $member): ?>
                                    <?php if (in_array($member['staff_id'], $scheduledStaffIds)): continue; endif; ?>
                                    <tr>
                                        <td><?= h($member['full_name']) ?></td>
                                        <td><?= h($member['role']) ?></td>
                                        <td>—</td>
                                        <td>—</td>
                                        <td>—</td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
</section>

<?php require __DIR__ . '/../app/views/layouts/footer.php'; ?>
