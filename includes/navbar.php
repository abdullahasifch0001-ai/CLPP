<?php
/**
 * includes/navbar.php
 * Included by teacher_dashboard.php / student_dashboard.php / group_workspace.php.
 * Expects bootstrap.php to already be required (uses $_SESSION).
 */
?>
<nav class="navbar navbar-expand-lg clp-navbar">
    <div class="container">
        <a class="navbar-brand" href="/">CLP<span style="color: var(--clp-amber);">.</span></a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navMain">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="navMain">
            <ul class="navbar-nav ms-auto align-items-lg-center">
                <li class="nav-item">
                    <span class="nav-link disabled text-light-emphasis" style="opacity:0.85;">
                        <?= htmlspecialchars($_SESSION['name'] ?? '', ENT_QUOTES) ?>
                        <span class="badge bg-secondary ms-1"><?= htmlspecialchars($_SESSION['role'] ?? '', ENT_QUOTES) ?></span>
                    </span>
                </li>
                <li class="nav-item">
                    <button class="btn btn-sm btn-clp-outline ms-lg-3 mt-2 mt-lg-0" id="logoutBtn" style="border-color: var(--clp-amber); color: var(--clp-amber);">
                        Log Out
                    </button>
                </li>
            </ul>
        </div>
    </div>
</nav>
<script>
document.getElementById('logoutBtn')?.addEventListener('click', async () => {
    const fd = new FormData();
    fd.append('action', 'logout');
    await fetch('auth_handler.php', { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' } });
    window.location.href = '/index.php';
});
</script>
