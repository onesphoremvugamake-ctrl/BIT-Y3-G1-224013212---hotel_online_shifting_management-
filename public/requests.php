<?php
require __DIR__ . '/../config/bootstrap.php';
require_login();

$user = current_user();
$errors = [];
$preferredShiftType = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if (is_manager() && in_array($action, ['approve', 'reject'], true)) {
        $requestId = filter_var($_POST['request_id'] ?? null, FILTER_VALIDATE_INT);
        if (!$requestId) {
            set_flash('Select a valid request.', 'error');
        } else {
            $status = $action === 'approve' ? 'approved' : 'rejected';
            $statement = $pdo->prepare(
                "UPDATE swap_requests SET status = :status
                 WHERE request_id = :request_id AND status = 'pending'"
            );
            $statement->execute(['status' => $status, 'request_id' => $requestId]);
            set_flash($statement->rowCount() ? 'Request ' . $status . '.' : 'That request is no longer pending.', $statement->rowCount() ? 'success' : 'error');
        }
        redirect_to('requests.php');
    }

    if ($action === 'create' && !is_manager()) {
        if ($user['staff_id'] === null) {
            $errors[] = 'Your account is not linked to a staff profile. Contact your manager.';
        }
        $preferredShiftTypeInput = $_POST['preferred_shift_type'] ?? '';
        $preferredShiftType = is_string($preferredShiftTypeInput) ? trim($preferredShiftTypeInput) : '';
        $reason = trim((string) ($_POST['reason'] ?? ''));
        if (!in_array($preferredShiftType, ['morning', 'afternoon', 'night'], true)) {
            $errors[] = 'Choose a preferred shift type.';
        }
        if ($reason === '' || strlen($reason) > 2000) {
            $errors[] = 'Enter a reason of up to 2,000 characters.';
        }

        if (!$errors) {
            try {
                $pdo->beginTransaction();
                $statement = $pdo->prepare(
                    'INSERT INTO swap_requests (shift_id, requested_by, preferred_shift_type, reason)
                     VALUES (NULL, :requested_by, :preferred_shift_type, :reason)'
                );
                $statement->execute([
                    'requested_by' => $user['staff_id'],
                    'preferred_shift_type' => $preferredShiftType,
                    'reason' => $reason,
                ]);
                $pdo->commit();
                set_flash('Your shift-change request was sent to the manager.');
                redirect_to('requests.php');
            } catch (PDOException $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('Shift-change request failed: ' . $exception->getMessage());
                $errors[] = 'Your request could not be saved. Please try again.';
            }
        }
    }
}

if (is_manager()) {
    $requests = $pdo->query(
        'SELECT r.request_id, r.shift_id, r.status, r.reason, r.preferred_shift_type, r.created_at, sh.shift_type, sh.shift_date, sh.start_time, sh.end_time,
                sh.department, requester.full_name AS requester_name
         FROM swap_requests r
         LEFT JOIN shifts sh ON sh.shift_id = r.shift_id
         JOIN staff requester ON requester.staff_id = r.requested_by
         LEFT JOIN users requester_user ON requester_user.user_id = requester.user_id
         WHERE requester_user.user_id IS NULL OR requester_user.role = \'staff\'
         ORDER BY (r.status = "pending") DESC, r.created_at DESC'
    )->fetchAll();
} else {
    $requests = [];
    if ($user['staff_id'] !== null) {
        $statement = $pdo->prepare(
            'SELECT r.request_id, r.shift_id, r.status, r.reason, r.preferred_shift_type, r.created_at, sh.shift_type, sh.shift_date, sh.start_time, sh.end_time, sh.department
             FROM swap_requests r LEFT JOIN shifts sh ON sh.shift_id = r.shift_id
             WHERE r.requested_by = :staff_id ORDER BY r.created_at DESC'
        );
        $statement->execute(['staff_id' => $user['staff_id']]);
        $requests = $statement->fetchAll();

    }
}

$pageTitle = is_manager() ? 'Shift requests' : 'My shift requests';
$activePage = 'requests';
$requestCount = count($requests);
require __DIR__ . '/../app/views/layouts/header.php';
?>
<section class="app-page-heading">
    <div>
        <p class="eyebrow"><span></span> SHIFT CHANGES</p>
        <h1><?= is_manager() ? 'Review staff requests' : 'My shift requests' ?></h1>
        <p class="muted-copy"><?= is_manager() ? 'Review incoming requests and record a decision.' : 'Ask your manager to review a change to your schedule.' ?></p>
    </div>
</section>

<div class="<?= is_manager() ? '' : 'two-column-layout' ?>">
    <?php if (!is_manager()): ?>
        <section class="content-panel form-panel">
            <div class="panel-heading"><div><p class="panel-label">NEW REQUEST</p><h2>Request a shift change</h2></div></div>
            <?php if ($errors): ?><div class="form-errors" role="alert"><?php foreach ($errors as $error): ?><p><?= h($error) ?></p><?php endforeach; ?></div><?php endif; ?>
            <form class="form-stack" method="post">
                <?php csrf_input(); ?>
                <input type="hidden" name="action" value="create">
                <label>Shift type you want instead
                    <select name="preferred_shift_type" required>
                        <option value="">Choose the shift type you want</option>
                        <?php foreach (['morning', 'afternoon', 'night'] as $shiftType): ?>
                            <option value="<?= h($shiftType) ?>" <?= $preferredShiftType === $shiftType ? 'selected' : '' ?>><?= h(ucfirst($shiftType)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>Reason for change<textarea name="reason" rows="4" maxlength="2000" required><?= h($_POST['reason'] ?? '') ?></textarea></label>
                <button class="primary-button" type="submit">Send request</button>
            </form>
        </section>
    <?php endif; ?>

    <section class="content-panel">
        <div class="panel-heading"><div><p class="panel-label"><?= is_manager() ? 'MANAGER REVIEW' : 'REQUEST HISTORY' ?></p><h2><?= $requestCount ?> <?= $requestCount === 1 ? 'request' : 'requests' ?></h2></div></div>
        <?php if (is_manager() && $requests): ?><p class="request-review-hint">Pending requests are listed first. Review the requested shift and reason before deciding.</p><?php endif; ?>
        <?php if (!$requests): ?>
            <div class="empty-state"><span class="empty-icon" aria-hidden="true">⇄</span><strong>No requests yet</strong><p><?= is_manager() ? 'Staff requests will appear here.' : 'Your submitted requests will appear here.' ?></p></div>
        <?php else: ?>
            <div class="request-list<?= is_manager() ? ' request-review-list' : '' ?>">
                <?php foreach ($requests as $request): ?>
                    <?php if (is_manager()): ?>
                        <article class="request-card request-review-card<?= $request['status'] === 'pending' ? ' is-pending' : '' ?>">
                            <header class="request-review-header">
                                <div>
                                    <p class="request-review-label">STAFF REQUEST</p>
                                    <h3><?= h($request['requester_name']) ?></h3>
                                </div>
                                <div class="request-review-state">
                                    <span class="status-tag status-<?= h($request['status']) ?>"><?= h(ucfirst($request['status'])) ?></span>
                                    <time datetime="<?= h($request['created_at']) ?>">Submitted <?= h(date('M j, Y', strtotime($request['created_at']))) ?></time>
                                </div>
                            </header>
                            <div class="request-review-grid">
                                <div class="request-review-detail">
                                    <span>Shift being changed</span>
                                    <strong><?= $request['shift_id'] !== null ? h(ucfirst($request['shift_type'])) : 'General schedule request' ?></strong>
                                    <?php if ($request['shift_id'] !== null): ?>
                                        <small><?= h(date('D, M j, Y', strtotime($request['shift_date']))) ?> · <?= h(substr($request['start_time'], 0, 5)) ?>–<?= h(substr($request['end_time'], 0, 5)) ?> · <?= h($request['department']) ?></small>
                                    <?php else: ?>
                                        <small>No specific assigned shift</small>
                                    <?php endif; ?>
                                </div>
                                <div class="request-review-detail">
                                    <span>Requested shift type</span>
                                    <strong><?= $request['preferred_shift_type'] !== null ? h(ucfirst($request['preferred_shift_type'])) : 'Not specified' ?></strong>
                                </div>
                            </div>
                            <div class="request-review-reason">
                                <span>Reason provided</span>
                                <p><?= nl2br(h($request['reason'] ?? 'No reason provided.')) ?></p>
                            </div>
                            <?php if ($request['status'] === 'pending'): ?>
                                <div class="request-actions request-review-actions" role="group" aria-label="<?= h('Decision actions for ' . $request['requester_name']) ?>">
                                    <form method="post">
                                        <?php csrf_input(); ?><input type="hidden" name="request_id" value="<?= (int) $request['request_id'] ?>"><input type="hidden" name="action" value="reject">
                                        <button class="small-button danger-button" type="submit">Reject request</button>
                                    </form>
                                    <form method="post">
                                        <?php csrf_input(); ?><input type="hidden" name="request_id" value="<?= (int) $request['request_id'] ?>"><input type="hidden" name="action" value="approve">
                                        <button class="small-button approve-button" type="submit">Approve request</button>
                                    </form>
                                </div>
                            <?php endif; ?>
                        </article>
                    <?php else: ?>
                        <article class="request-card">
                            <div class="request-topline">
                                <span class="status-tag status-<?= h($request['status']) ?>"><?= h(ucfirst($request['status'])) ?></span>
                                <span><?= h(date('M j, Y', strtotime($request['created_at']))) ?></span>
                            </div>
                            <h3><?= $request['shift_id'] !== null ? h(date('D, M j', strtotime($request['shift_date']))) : 'General shift-change request' ?></h3>
                            <?php if ($request['shift_id'] !== null): ?>
                                <p class="request-meta"><?= h(ucfirst($request['shift_type'])) ?> · <?= h(substr($request['start_time'], 0, 5)) ?>–<?= h(substr($request['end_time'], 0, 5)) ?> · <?= h($request['department']) ?></p>
                            <?php else: ?>
                                <p class="request-meta">No specific assigned shift</p>
                            <?php endif; ?>
                            <?php if ($request['preferred_shift_type'] !== null): ?>
                                <p class="request-preference">Preferred shift: <strong><?= h(ucfirst($request['preferred_shift_type'])) ?></strong></p>
                            <?php endif; ?>
                            <p class="request-reason"><?= nl2br(h($request['reason'])) ?></p>
                        </article>
                    <?php endif; ?>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</div>
<?php require __DIR__ . '/../app/views/layouts/footer.php'; ?>
