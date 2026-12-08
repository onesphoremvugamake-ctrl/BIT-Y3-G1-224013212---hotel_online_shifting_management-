<?php
require __DIR__ . '/../config/bootstrap.php';
require_staff();

$user = current_user();
$statement = $pdo->prepare(
    'SELECT sh.shift_id, sh.position, sh.shift_type, sh.shift_date, sh.start_time, sh.end_time, sh.department, sh.status
     FROM shifts sh
     JOIN staff st ON st.staff_id = sh.staff_id
     WHERE st.user_id = :user_id AND sh.shift_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
     ORDER BY sh.shift_date, sh.start_time'
);
$statement->execute(['user_id' => $user['user_id']]);
$shifts = $statement->fetchAll();
$nextShiftId = null;
foreach ($shifts as $shift) {
    if ($shift['status'] === 'scheduled' && $shift['shift_date'] >= date('Y-m-d')) {
        $nextShiftId = (int) $shift['shift_id'];
        break;
    }
}

$pageTitle = 'My schedule';
$activePage = 'schedule';
require __DIR__ . '/../app/views/layouts/header.php';
?>
<section class="app-page-heading">
    <div>
        <p class="eyebrow"><span></span> YOUR WORK WEEK</p>
        <h1>My schedule</h1>
        <p class="muted-copy">Your recent and upcoming assigned shifts.</p>
    </div>
</section>
<section class="content-panel">
    <div class="panel-heading"><div><p class="panel-label">SCHEDULE</p><h2><?= count($shifts) ?> shifts</h2></div></div>
    <?php if (!$shifts): ?>
        <div class="empty-state"><span class="empty-icon" aria-hidden="true">▦</span><strong>No shifts assigned yet</strong><p>When your manager assigns shifts, they will appear here.</p></div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead><tr><th>Date</th><th>Shift type</th><th>Position</th><th>Hours</th><th>Department</th><th>Status</th><th></th></tr></thead>
                <tbody>
                    <?php foreach ($shifts as $shift): ?>
                        <tr>
                            <td><?= h(date('l, F j, Y', strtotime($shift['shift_date']))) ?><?php if ((int) $shift['shift_id'] === $nextShiftId): ?> <span class="next-task-badge">Next</span><?php endif; ?></td>
                            <td><span class="shift-type-tag shift-type-<?= h($shift['shift_type']) ?>"><?= h(ucfirst($shift['shift_type'])) ?></span></td>
                            <td><?= h($shift['position']) ?></td>
                            <td><?= h(substr($shift['start_time'], 0, 5)) ?>–<?= h(substr($shift['end_time'], 0, 5)) ?></td>
                            <td><?= h($shift['department']) ?></td>
                            <td><span class="status-tag status-<?= h($shift['status']) ?>"><?= h(ucfirst($shift['status'])) ?></span></td>
                            <td><?php if ($shift['status'] === 'scheduled' && $shift['shift_date'] >= date('Y-m-d')): ?><a class="quiet-link" href="<?= h(app_url('requests.php')) ?>">Request change</a><?php endif; ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/../app/views/layouts/footer.php'; ?>
