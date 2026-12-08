<?php
require __DIR__ . '/../config/bootstrap.php';
require_login();

$user = current_user();
$isManager = is_manager();
$upcomingShifts = [];
$recentRequests = [];
$completedTasks = [];
$nextTasks = [];

if ($isManager) {
    $staffCount = (int) $pdo->query(
        'SELECT COUNT(*) FROM staff st
         LEFT JOIN users u ON u.user_id = st.user_id
         WHERE u.user_id IS NULL OR u.role = \'staff\''
    )->fetchColumn();
    $shiftCount = (int) $pdo->query("SELECT COUNT(*) FROM shifts WHERE status = 'scheduled' AND shift_date >= CURDATE()")->fetchColumn();
    $pendingCount = (int) $pdo->query("SELECT COUNT(*) FROM swap_requests WHERE status = 'pending'")->fetchColumn();
    $completedTasks = $pdo->query(
        "SELECT sh.position, sh.shift_date, sh.start_time, sh.end_time, sh.department, st.full_name
         FROM shifts sh
         JOIN staff st ON st.staff_id = sh.staff_id
         LEFT JOIN users u ON u.user_id = st.user_id
         WHERE (u.user_id IS NULL OR u.role = 'staff') AND sh.status = 'completed'
         ORDER BY sh.shift_date DESC, sh.start_time DESC LIMIT 5"
    )->fetchAll();
    $nextTasks = $pdo->query(
        "SELECT sh.position, sh.shift_date, sh.start_time, sh.end_time, sh.department, st.full_name
         FROM shifts sh
         JOIN staff st ON st.staff_id = sh.staff_id
         LEFT JOIN users u ON u.user_id = st.user_id
         WHERE (u.user_id IS NULL OR u.role = 'staff')
           AND sh.status = 'scheduled' AND sh.shift_date >= CURDATE()
           AND NOT EXISTS (
               SELECT 1 FROM shifts earlier
               WHERE earlier.staff_id = sh.staff_id
                 AND earlier.status = 'scheduled' AND earlier.shift_date >= CURDATE()
                 AND (
                     earlier.shift_date < sh.shift_date
                     OR (earlier.shift_date = sh.shift_date AND earlier.start_time < sh.start_time)
                     OR (earlier.shift_date = sh.shift_date AND earlier.start_time = sh.start_time
                         AND earlier.shift_id < sh.shift_id)
                 )
           )
         ORDER BY sh.shift_date, sh.start_time, st.full_name"
    )->fetchAll();
} else {
    $staffCount = null;
    $shiftCount = 0;
    $pendingCount = 0;
    $statement = $pdo->prepare(
        "SELECT s.position, s.shift_type, s.shift_date, s.start_time, s.end_time, s.department
         FROM shifts s
         JOIN staff st ON st.staff_id = s.staff_id
         WHERE st.user_id = :user_id AND s.status = 'scheduled' AND s.shift_date >= CURDATE()
         ORDER BY s.shift_date, s.start_time LIMIT 8"
    );
    $statement->execute(['user_id' => $user['user_id']]);
    $upcomingShifts = $statement->fetchAll();
    $statement = $pdo->prepare(
        "SELECT s.position, s.shift_date, s.start_time, s.end_time, s.department
         FROM shifts s
         JOIN staff st ON st.staff_id = s.staff_id
         WHERE st.user_id = :user_id AND s.status = 'completed'
         ORDER BY s.shift_date DESC, s.start_time DESC LIMIT 5"
    );
    $statement->execute(['user_id' => $user['user_id']]);
    $completedTasks = $statement->fetchAll();

    $statement = $pdo->prepare(
        "SELECT COUNT(*) FROM swap_requests r
         JOIN staff st ON st.staff_id = r.requested_by
         WHERE st.user_id = :user_id AND r.status = 'pending'"
    );
    $statement->execute(['user_id' => $user['user_id']]);
    $pendingCount = (int) $statement->fetchColumn();
    $shiftCount = count($upcomingShifts);

    $statement = $pdo->prepare(
        'SELECT r.status, r.preferred_shift_type, r.reason, r.created_at
         FROM swap_requests r
         JOIN staff st ON st.staff_id = r.requested_by
         WHERE st.user_id = :user_id
         ORDER BY r.created_at DESC
         LIMIT 5'
    );
    $statement->execute(['user_id' => $user['user_id']]);
    $recentRequests = $statement->fetchAll();
}

$pageTitle = 'Dashboard';
$activePage = 'dashboard';
$bodyClass = 'dashboard-page';
require __DIR__ . '/../app/views/layouts/header.php';
?>
<section class="app-page-heading">
    <div>
        <p class="eyebrow"><span></span> HOTEL TEAM OPERATIONS</p>
        <h1>WELCOME, <?= h($user['full_name'] ?: $user['username']) ?>.</h1>
        <p class="muted-copy"><?= $isManager ? 'Here is what is happening across your team.' : 'Here is your upcoming schedule and request activity.' ?></p>
    </div>
    <?php if ($isManager): ?>
        <a class="button-link" href="<?= h(app_url('shifts.php')) ?>">CREATE SHIFT</a>
    <?php else: ?>
        <a class="button-link" href="<?= h(app_url('schedule.php')) ?>">View my schedule</a>
    <?php endif; ?>
</section>

<section class="stat-grid" aria-label="Scheduling summary">
    <?php if ($isManager): ?>
        <article class="stat-card"><span>TEAM MEMBERS</span><strong><?= $staffCount ?></strong><a href="<?= h(app_url('staff.php')) ?>">Manage staff →</a></article>
        <article class="stat-card"><span>UPCOMING SHIFTS</span><strong><?= $shiftCount ?></strong><a href="<?= h(app_url('shifts.php')) ?>">View shift plan →</a></article>
        <article class="stat-card"><span>PENDING REQUESTS</span><strong><?= $pendingCount ?></strong><a href="<?= h(app_url('requests.php')) ?>">Review requests →</a></article>
    <?php else: ?>
        <article class="stat-card"><span>UPCOMING SHIFTS</span><strong><?= $shiftCount ?></strong><a href="<?= h(app_url('schedule.php')) ?>">View schedule →</a></article>
        <article class="stat-card"><span>PENDING REQUESTS</span><strong><?= $pendingCount ?></strong><a href="<?= h(app_url('requests.php')) ?>">Track requests →</a></article>
        <article class="stat-card"><span>YOUR ROLE</span><strong class="stat-role"><?= h($user['role']) ?></strong><span class="stat-caption">Hotel team account</span></article>
    <?php endif; ?>
</section>

<?php if ($isManager): ?>
<div class="dashboard-task-grid">
    <section class="content-panel">
        <div class="panel-heading">
            <div><p class="panel-label">COMPLETED</p><h2>Completed tasks</h2></div>
            <a class="quiet-link" href="<?= h(app_url('shifts.php')) ?>">View shift plan →</a>
        </div>
        <?php if (!$completedTasks): ?>
            <div class="empty-state compact"><strong>No completed tasks yet</strong><p>Completed shifts will appear here.</p></div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="data-table">
                    <thead><tr><th>Employee</th><th>Position</th><th>Date</th><th>Hours</th></tr></thead>
                    <tbody>
                        <?php foreach ($completedTasks as $task): ?>
                            <tr>
                                <td><?= h($task['full_name']) ?></td>
                                <td><?= h($task['position']) ?></td>
                                <td><?= h(date('D, M j', strtotime($task['shift_date']))) ?></td>
                                <td><?= h(substr($task['start_time'], 0, 5)) ?>–<?= h(substr($task['end_time'], 0, 5)) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
    <section class="content-panel">
        <div class="panel-heading">
            <div><p class="panel-label">UP NEXT</p><h2>Next task for each employee</h2></div>
            <a class="quiet-link" href="<?= h(app_url('shifts.php')) ?>">View shift plan →</a>
        </div>
        <?php if (!$nextTasks): ?>
            <div class="empty-state compact"><strong>No upcoming tasks</strong><p>Planned shifts will appear here.</p></div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="data-table">
                    <thead><tr><th>Employee</th><th>Position</th><th>Date</th><th>Hours</th></tr></thead>
                    <tbody>
                        <?php foreach ($nextTasks as $task): ?>
                            <tr>
                                <td><?= h($task['full_name']) ?></td>
                                <td><?= h($task['position']) ?></td>
                                <td><?= h(date('D, M j', strtotime($task['shift_date']))) ?></td>
                                <td><?= h(substr($task['start_time'], 0, 5)) ?>–<?= h(substr($task['end_time'], 0, 5)) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
</div>
<?php endif; ?>

<?php if (!$isManager): ?>
<section class="content-panel">
    <div class="panel-heading">
        <div>
            <p class="panel-label">YOUR WEEK</p>
            <h2>Your upcoming shifts</h2>
        </div>
        <a class="quiet-link" href="<?= h(app_url('schedule.php')) ?>">View full schedule →</a>
    </div>
    <?php if (!$upcomingShifts): ?>
        <div class="empty-state">
            <span class="empty-icon" aria-hidden="true">▦</span>
            <strong>No upcoming shifts yet</strong>
            <p>Your manager has not assigned any upcoming shifts.</p>
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead><tr><th>Date</th><th>Position</th><th>Shift type</th><th>Hours</th><th>Department</th></tr></thead>
                <tbody>
                    <?php foreach ($upcomingShifts as $index => $shift): ?>
                        <tr>
                            <td><?= h(date('D, M j, Y', strtotime($shift['shift_date']))) ?><?php if ($index === 0): ?> <span class="next-task-badge">Next</span><?php endif; ?></td>
                            <td><?= h($shift['position']) ?></td>
                            <td><span class="shift-type-tag shift-type-<?= h($shift['shift_type']) ?>"><?= h(ucfirst($shift['shift_type'])) ?></span></td>
                            <td><?= h(substr($shift['start_time'], 0, 5)) ?> – <?= h(substr($shift['end_time'], 0, 5)) ?></td>
                            <td><span class="department-tag"><?= h($shift['department']) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<section class="content-panel">
    <div class="panel-heading">
        <div><p class="panel-label">COMPLETED</p><h2>Your completed tasks</h2></div>
        <a class="quiet-link" href="<?= h(app_url('schedule.php')) ?>">View full schedule →</a>
    </div>
    <?php if (!$completedTasks): ?>
        <div class="empty-state"><strong>No completed tasks yet</strong><p>Completed shifts will appear here.</p></div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead><tr><th>Position</th><th>Date</th><th>Hours</th><th>Department</th></tr></thead>
                <tbody>
                    <?php foreach ($completedTasks as $task): ?>
                        <tr>
                            <td><?= h($task['position']) ?></td>
                            <td><?= h(date('D, M j, Y', strtotime($task['shift_date']))) ?></td>
                            <td><?= h(substr($task['start_time'], 0, 5)) ?>–<?= h(substr($task['end_time'], 0, 5)) ?></td>
                            <td><?= h($task['department']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
    <section class="content-panel">
        <div class="panel-heading">
            <div>
                <p class="panel-label">REQUEST ACTIVITY</p>
                <h2>Shift request updates</h2>
            </div>
            <a class="quiet-link" href="<?= h(app_url('requests.php')) ?>">See all requests →</a>
        </div>
        <?php if (!$recentRequests): ?>
            <div class="empty-state">
                <strong>No shift requests yet</strong>
                <p>Your requests and manager decisions will appear here.</p>
            </div>
        <?php else: ?>
            <div class="request-list">
                <?php foreach ($recentRequests as $request): ?>
                    <article class="request-card">
                        <div class="request-topline">
                            <span class="status-tag status-<?= h($request['status']) ?>"><?= h(ucfirst($request['status'])) ?></span>
                            <time datetime="<?= h($request['created_at']) ?>"><?= h(date('M j, Y', strtotime($request['created_at']))) ?></time>
                        </div>
                        <h3><?= $request['preferred_shift_type'] !== null ? h(ucfirst($request['preferred_shift_type'])) . ' shift requested' : 'General shift-change request' ?></h3>
                        <p class="request-reason"><?= nl2br(h($request['reason'] ?? 'No reason provided.')) ?></p>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
<?php endif; ?>
<?php require __DIR__ . '/../app/views/layouts/footer.php'; ?>
