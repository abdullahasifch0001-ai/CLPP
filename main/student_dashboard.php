<?php
/**
 * student_dashboard.php
 * -----------------------------------------------------------------------
 * Student-facing dashboard:
 *  - Join a group via invite code
 *  - View groups they belong to
 *  - Interactive sub-task checklist with live progress bar
 *  - Achievements leaderboard
 * -----------------------------------------------------------------------
 */
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
require_role(['Student', 'Teacher', 'Admin']); // teachers/admins can preview too

// Groups this user belongs to.
$groupsStmt = $pdo->prepare(
    'SELECT sg.id, sg.group_name, sg.subject, sg.invite_code
     FROM study_groups sg
     JOIN group_members gm ON gm.group_id = sg.id
     WHERE gm.user_id = ?
     ORDER BY sg.created_at DESC'
);
$groupsStmt->execute([$_SESSION['user_id']]);
$myGroups = $groupsStmt->fetchAll();

$groupIds = array_column($myGroups, 'id');

// Sub-tasks assigned to this student, or visible within their groups.
$myTasks = [];
if (!empty($groupIds)) {
    $placeholders = implode(',', array_fill(0, count($groupIds), '?'));
    $tasksStmt = $pdo->prepare(
        "SELECT st.id, st.task_name, st.deadline, st.status, st.group_id, sg.group_name
         FROM sub_tasks st
         JOIN study_groups sg ON sg.id = st.group_id
         WHERE st.group_id IN ($placeholders) AND (st.assigned_to = ? OR st.assigned_to IS NULL)
         ORDER BY st.deadline ASC"
    );
    $tasksStmt->execute([...$groupIds, $_SESSION['user_id']]);
    $myTasks = $tasksStmt->fetchAll();
}

$totalTasks = count($myTasks);
$doneTasks  = count(array_filter($myTasks, fn($t) => $t['status'] === 'Done'));
$progressPercent = $totalTasks > 0 ? round(($doneTasks / $totalTasks) * 100) : 0;

// Achievements leaderboard (global, top 10).
$leaderboardStmt = $pdo->query(
    'SELECT u.name, a.points, a.badges
     FROM achievements a
     JOIN users u ON u.id = a.user_id
     ORDER BY a.points DESC
     LIMIT 10'
);
$leaderboard = $leaderboardStmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Dashboard · CLP</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Fraunces:wght@500;600;700&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.3/css/bootstrap.min.css" rel="stylesheet">
    <link href="assets/css/clp-theme.css" rel="stylesheet">
</head>
<body>

<?php include __DIR__ . '/includes/navbar.php'; ?>

<div class="container py-4">
    <h2 class="clp-display mb-1">My Learning Space</h2>
    <p class="text-muted mb-4">Track your groups, tasks, and progress.</p>

    <div id="globalAlert" class="alert d-none"></div>

    <div class="row g-4">
        <!-- LEFT COLUMN -->
        <div class="col-lg-8">

            <!-- Join group -->
            <div class="clp-card p-3 mb-4">
                <div class="d-flex flex-wrap gap-3 align-items-end">
                    <form id="joinGroupForm" class="d-flex gap-2 flex-grow-1">
                        <input type="text" name="invite_code" class="form-control" placeholder="Enter 6-character group code" maxlength="6" style="text-transform:uppercase;" required>
                        <button type="submit" class="btn btn-clp-accent text-nowrap">Join Group</button>
                    </form>
                </div>
            </div>

            <!-- My groups -->
            <h5 class="clp-display mb-3">My Study Groups</h5>
            <div class="row g-3 mb-4">
                <?php foreach ($myGroups as $g): ?>
                <div class="col-md-6">
                    <div class="clp-card clp-card-hoverable p-3 h-100">
                        <h6 class="mb-0"><?= htmlspecialchars($g['group_name'], ENT_QUOTES) ?></h6>
                        <small class="text-muted"><?= htmlspecialchars($g['subject'], ENT_QUOTES) ?></small>
                        <div class="mt-2">
                            <a href="group_workspace.php?group_id=<?= (int)$g['id'] ?>" class="btn btn-sm btn-clp-outline">Open Workspace</a>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
                <?php if (empty($myGroups)): ?>
                    <p class="text-muted">You haven't joined any groups yet — enter an invite code above.</p>
                <?php endif; ?>
            </div>

            <!-- Sub-tasks -->
            <h5 class="clp-display mb-2">My Tasks</h5>
            <div class="clp-card p-3 mb-3">
                <div class="d-flex justify-content-between small text-muted mb-1">
                    <span><?= $doneTasks ?> of <?= $totalTasks ?> tasks complete</span>
                    <span id="progressLabel"><?= $progressPercent ?>%</span>
                </div>
                <div class="progress clp-progress">
                    <div class="progress-bar" id="progressBar" role="progressbar" style="width: <?= $progressPercent ?>%;"></div>
                </div>
            </div>

            <div class="clp-card">
                <ul class="list-group list-group-flush" id="taskList">
                    <?php foreach ($myTasks as $t): ?>
                    <li class="list-group-item d-flex justify-content-between align-items-center" data-task-id="<?= (int)$t['id'] ?>">
                        <div class="form-check">
                            <input class="form-check-input task-checkbox" type="checkbox"
                                   data-task-id="<?= (int)$t['id'] ?>"
                                   <?= $t['status'] === 'Done' ? 'checked' : '' ?>>
                            <label class="form-check-label <?= $t['status'] === 'Done' ? 'text-decoration-line-through text-muted' : '' ?>">
                                <?= htmlspecialchars($t['task_name'], ENT_QUOTES) ?>
                                <span class="text-muted small d-block"><?= htmlspecialchars($t['group_name'], ENT_QUOTES) ?><?= $t['deadline'] ? ' · Due ' . htmlspecialchars($t['deadline'], ENT_QUOTES) : '' ?></span>
                            </label>
                        </div>
                        <span class="clp-badge <?= $t['status'] === 'Done' ? 'clp-badge-done' : 'clp-badge-pending' ?>" data-status-badge>
                            <?= htmlspecialchars($t['status'], ENT_QUOTES) ?>
                        </span>
                    </li>
                    <?php endforeach; ?>
                    <?php if (empty($myTasks)): ?>
                        <li class="list-group-item text-muted">No tasks assigned yet.</li>
                    <?php endif; ?>
                </ul>
            </div>
        </div>

        <!-- RIGHT COLUMN: Leaderboard -->
        <div class="col-lg-4">
            <h5 class="clp-display mb-3">Achievements Leaderboard</h5>
            <div class="clp-card p-3">
                <?php foreach ($leaderboard as $i => $row): ?>
                <div class="clp-leaderboard-row d-flex justify-content-between align-items-center">
                    <div>
                        <span class="clp-leaderboard-rank">#<?= $i + 1 ?></span>
                        <?= htmlspecialchars($row['name'], ENT_QUOTES) ?>
                    </div>
                    <span class="fw-semibold" style="color: var(--clp-amber-dark);"><?= (int)$row['points'] ?> pts</span>
                </div>
                <?php endforeach; ?>
                <?php if (empty($leaderboard)): ?>
                    <p class="text-muted mb-0">No achievements yet — complete tasks to earn points!</p>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.3/js/bootstrap.bundle.min.js"></script>
<script>
function flashAlert(msg, type = 'danger') {
    const el = document.getElementById('globalAlert');
    el.className = `alert alert-${type}`;
    el.textContent = msg;
}

// --- Join group -------------------------------------------------------------
document.getElementById('joinGroupForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    const fd = new FormData(e.target);
    try {
        const res = await fetch('group_handler.php?action=join', {
            method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' }
        });
        const data = await res.json();
        if (data.success) {
            location.reload();
        } else {
            flashAlert(data.error || 'Failed to join group.');
        }
    } catch (err) { flashAlert('Network error joining group.'); }
});

// --- Task checkbox toggle (single-click "Mark as Done") --------------------
document.querySelectorAll('.task-checkbox').forEach(checkbox => {
    checkbox.addEventListener('change', async (e) => {
        const taskId = e.target.dataset.taskId;
        const fd = new FormData();
        fd.append('task_id', taskId);

        // Optimistic-ish: disable while in flight to avoid double-toggling.
        e.target.disabled = true;

        try {
            const res = await fetch('task_handler.php?action=toggle', {
                method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' }
            });
            const data = await res.json();
            if (data.success) {
                const li = document.querySelector(`li[data-task-id="${taskId}"]`);
                const label = li.querySelector('.form-check-label');
                const badge = li.querySelector('[data-status-badge]');

                if (data.new_status === 'Done') {
                    label.classList.add('text-decoration-line-through', 'text-muted');
                    badge.textContent = 'Done';
                    badge.className = 'clp-badge clp-badge-done';
                } else {
                    label.classList.remove('text-decoration-line-through', 'text-muted');
                    badge.textContent = 'Pending';
                    badge.className = 'clp-badge clp-badge-pending';
                }

                // Update progress bar live from server-computed values.
                document.getElementById('progressBar').style.width = data.progress.percent + '%';
                document.getElementById('progressLabel').textContent = data.progress.percent + '%';
            } else {
                e.target.checked = !e.target.checked; // revert
                flashAlert(data.error || 'Failed to update task.');
            }
        } catch (err) {
            e.target.checked = !e.target.checked;
            flashAlert('Network error updating task.');
        } finally {
            e.target.disabled = false;
        }
    });
});
</script>
</body>
</html>
