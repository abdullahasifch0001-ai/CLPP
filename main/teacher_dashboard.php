<?php
/**
 * teacher_dashboard.php
 * -----------------------------------------------------------------------
 * Teacher-facing control center:
 *  - Create study groups (auto-generates 6-char invite code)
 *  - Upload assignment files to a group
 *  - Trigger AI quiz generation from an uploaded file
 *  - Run a plagiarism/similarity audit between two text blocks
 * -----------------------------------------------------------------------
 */
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
require_role(['Teacher', 'Admin']);

// Fetch this teacher's groups for the dashboard.
$groupsStmt = $pdo->prepare(
    'SELECT sg.id, sg.group_name, sg.subject, sg.invite_code,
            (SELECT COUNT(*) FROM group_members gm WHERE gm.group_id = sg.id) AS member_count
     FROM study_groups sg
     WHERE sg.created_by = ?
     ORDER BY sg.created_at DESC'
);
$groupsStmt->execute([$_SESSION['user_id']]);
$myGroups = $groupsStmt->fetchAll();

// Fetch files across the teacher's groups, for the "Generate Quiz" dropdown.
$filesStmt = $pdo->prepare(
    'SELECT af.id, af.file_name, af.group_id, sg.group_name
     FROM academic_files af
     JOIN study_groups sg ON sg.id = af.group_id
     WHERE sg.created_by = ?
     ORDER BY af.uploaded_at DESC'
);
$filesStmt->execute([$_SESSION['user_id']]);
$myFiles = $filesStmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Teacher Dashboard · CLP</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Fraunces:wght@500;600;700&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.3/css/bootstrap.min.css" rel="stylesheet">
    <link href="assets/css/clp-theme.css" rel="stylesheet">
</head>
<body>

<?php include __DIR__ . '/includes/navbar.php'; ?>

<div class="container py-4">
    <h2 class="clp-display mb-1">Teacher Dashboard</h2>
    <p class="text-muted mb-4">Manage study groups, course materials, and AI-assisted grading tools.</p>

    <div id="globalAlert" class="alert d-none"></div>

    <ul class="nav nav-tabs mb-4" id="teacherTabs">
        <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tabGroups">My Groups</button></li>
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabUpload">Upload Materials</button></li>
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabQuiz">AI Quiz Generator</button></li>
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabPlagiarism">Plagiarism Audit</button></li>
    </ul>

    <div class="tab-content">

        <!-- ============================ MY GROUPS ============================ -->
        <div class="tab-pane fade show active" id="tabGroups">
            <div class="row g-4 mb-4">
                <div class="col-lg-4">
                    <div class="clp-card p-3">
                        <div class="clp-card-header px-0 pt-0">Create a Study Group</div>
                        <form id="createGroupForm" class="mt-2">
                            <div class="mb-3">
                                <label class="form-label">Group Name</label>
                                <input type="text" name="group_name" class="form-control" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Subject</label>
                                <input type="text" name="subject" class="form-control" required>
                            </div>
                            <button type="submit" class="btn btn-clp-accent w-100">Create Group</button>
                        </form>
                    </div>
                </div>

                <div class="col-lg-8">
                    <div class="row g-3" id="groupCardsContainer">
                        <?php foreach ($myGroups as $g): ?>
                        <div class="col-md-6">
                            <div class="clp-card clp-card-hoverable p-3 h-100">
                                <div class="d-flex justify-content-between align-items-start">
                                    <div>
                                        <h5 class="mb-0"><?= htmlspecialchars($g['group_name'], ENT_QUOTES) ?></h5>
                                        <small class="text-muted"><?= htmlspecialchars($g['subject'], ENT_QUOTES) ?></small>
                                    </div>
                                    <span class="badge bg-light text-dark border"><?= (int)$g['member_count'] ?> members</span>
                                </div>
                                <div class="mt-3">
                                    <span class="text-muted small d-block mb-1">Invite Code</span>
                                    <span class="clp-invite-code"><?= htmlspecialchars($g['invite_code'], ENT_QUOTES) ?></span>
                                </div>
                                <a href="group_workspace.php?group_id=<?= (int)$g['id'] ?>" class="btn btn-sm btn-clp-outline mt-3">Open Workspace</a>
                            </div>
                        </div>
                        <?php endforeach; ?>
                        <?php if (empty($myGroups)): ?>
                            <p class="text-muted">You haven't created any study groups yet.</p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- ============================ UPLOAD MATERIALS ============================ -->
        <div class="tab-pane fade" id="tabUpload">
            <div class="clp-card p-4" style="max-width:560px;">
                <div class="clp-card-header px-0 pt-0">Upload Assignment / Material</div>
                <form id="uploadForm" class="mt-3" enctype="multipart/form-data">
                    <div class="mb-3">
                        <label class="form-label">Study Group</label>
                        <select name="group_id" class="form-select" required>
                            <?php foreach ($myGroups as $g): ?>
                                <option value="<?= (int)$g['id'] ?>"><?= htmlspecialchars($g['group_name'], ENT_QUOTES) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">File <span class="text-muted">(.pdf, .docx, .png, .jpg — max 50MB)</span></label>
                        <input type="file" name="academic_file" class="form-control" accept=".pdf,.docx,.png,.jpg,.jpeg" required>
                    </div>
                    <button type="submit" class="btn btn-clp-primary w-100">Upload File</button>
                </form>
            </div>
        </div>

        <!-- ============================ AI QUIZ GENERATOR ============================ -->
        <div class="tab-pane fade" id="tabQuiz">
            <div class="clp-card p-4" style="max-width:640px;">
                <div class="clp-card-header px-0 pt-0">Generate Fill-in-the-Blank Quiz</div>
                <p class="text-muted small mt-2">Runs a local NLP pipeline (pdfplumber + spaCy) against an uploaded PDF — no external AI API calls.</p>
                <form id="quizForm" class="mt-2">
                    <div class="mb-3">
                        <label class="form-label">Select Source File</label>
                        <select name="file_id" class="form-select" required>
                            <?php foreach ($myFiles as $f): ?>
                                <option value="<?= (int)$f['id'] ?>">
                                    <?= htmlspecialchars($f['file_name'], ENT_QUOTES) ?> — <?= htmlspecialchars($f['group_name'], ENT_QUOTES) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <button type="submit" class="btn btn-clp-accent">
                        <span class="spinner-border spinner-border-sm d-none" id="quizSpinner"></span>
                        Generate Quiz
                    </button>
                </form>
                <div id="quizResult" class="mt-4"></div>
            </div>
        </div>

        <!-- ============================ PLAGIARISM AUDIT ============================ -->
        <div class="tab-pane fade" id="tabPlagiarism">
            <div class="clp-card p-4" style="max-width:760px;">
                <div class="clp-card-header px-0 pt-0">Run Plagiarism / Similarity Audit</div>
                <p class="text-muted small mt-2">Computes TF-IDF cosine similarity between a student submission and the answer key — entirely local, no data leaves the server.</p>
                <form id="plagiarismForm" class="mt-2">
                    <div class="mb-3">
                        <label class="form-label">Study Group</label>
                        <select name="group_id" class="form-select" required>
                            <?php foreach ($myGroups as $g): ?>
                                <option value="<?= (int)$g['id'] ?>"><?= htmlspecialchars($g['group_name'], ENT_QUOTES) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Student Submission</label>
                            <textarea name="submission_text" class="form-control" rows="8" required></textarea>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Answer Key</label>
                            <textarea name="answer_key_text" class="form-control" rows="8" required></textarea>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-clp-primary mt-3">
                        <span class="spinner-border spinner-border-sm d-none" id="plagSpinner"></span>
                        Run Audit
                    </button>
                </form>
                <div id="plagiarismResult" class="mt-4"></div>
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
    el.scrollIntoView({ behavior: 'smooth', block: 'center' });
}

// --- Create Group --------------------------------------------------------
document.getElementById('createGroupForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    const fd = new FormData(e.target);
    try {
        const res = await fetch('group_handler.php?action=create', {
            method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' }
        });
        const data = await res.json();
        if (data.success) {
            location.reload();
        } else {
            flashAlert(data.error || 'Failed to create group.');
        }
    } catch (err) { flashAlert('Network error creating group.'); }
});

// --- Upload File ----------------------------------------------------------
document.getElementById('uploadForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    const fd = new FormData(e.target);
    try {
        const res = await fetch('upload_handler.php', {
            method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' }
        });
        const data = await res.json();
        if (data.success) {
            flashAlert(`Uploaded "${data.file_name}" successfully.`, 'success');
            e.target.reset();
        } else {
            flashAlert(data.error || 'Upload failed.');
        }
    } catch (err) { flashAlert('Network error uploading file.'); }
});

// --- Generate Quiz ---------------------------------------------------------
document.getElementById('quizForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    const fd = new FormData(e.target);
    const spinner = document.getElementById('quizSpinner');
    const resultBox = document.getElementById('quizResult');
    spinner.classList.remove('d-none');
    resultBox.innerHTML = '';

    try {
        const res = await fetch('generate_quiz_handler.php', {
            method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' }
        });
        const data = await res.json();
        if (data.success) {
            let html = `<div class="alert alert-success">Generated ${data.question_count} questions (Quiz #${data.quiz_id}).</div><ol class="list-group list-group-numbered">`;
            data.questions.forEach(q => {
                html += `<li class="list-group-item">${q.text.replace(/</g, '&lt;')}</li>`;
            });
            html += '</ol>';
            resultBox.innerHTML = html;
        } else {
            flashAlert(data.error || 'Quiz generation failed.');
        }
    } catch (err) {
        flashAlert('Network error generating quiz.');
    } finally {
        spinner.classList.add('d-none');
    }
});

// --- Plagiarism Audit -------------------------------------------------------
document.getElementById('plagiarismForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    const fd = new FormData(e.target);
    const spinner = document.getElementById('plagSpinner');
    const resultBox = document.getElementById('plagiarismResult');
    spinner.classList.remove('d-none');
    resultBox.innerHTML = '';

    try {
        const res = await fetch('check_similarity_handler.php', {
            method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' }
        });
        const data = await res.json();
        if (data.success) {
            const pct = data.similarity;
            const tier = pct >= 70 ? 'danger' : (pct >= 40 ? 'warning' : 'success');
            resultBox.innerHTML = `
                <div class="clp-card p-4 text-center">
                    <div class="text-muted small mb-1">Similarity Score</div>
                    <div class="clp-display" style="font-size:2.5rem;">${pct}%</div>
                    <span class="badge bg-${tier} mt-2">${tier === 'danger' ? 'High overlap' : tier === 'warning' ? 'Moderate overlap' : 'Low overlap'}</span>
                </div>`;
        } else {
            flashAlert(data.error || 'Similarity check failed.');
        }
    } catch (err) {
        flashAlert('Network error running audit.');
    } finally {
        spinner.classList.add('d-none');
    }
});
</script>
</body>
</html>
