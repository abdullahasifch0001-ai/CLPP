<?php
/**
 * index.php
 * -----------------------------------------------------------------------
 * Public entry point: login + registration. If already logged in, bounce
 * straight to the correct dashboard.
 * -----------------------------------------------------------------------
 */
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

if (is_logged_in()) {
    $redirect = match ($_SESSION['role']) {
        'Teacher' => 'teacher_dashboard.php',
        'Admin'   => 'admin_dashboard.php',
        default   => 'student_dashboard.php',
    };
    header("Location: $redirect");
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Collaborative Learning Platform</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Fraunces:wght@500;600;700&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.3/css/bootstrap.min.css" rel="stylesheet">
    <link href="assets/css/clp-theme.css" rel="stylesheet">
</head>
<body>

<div class="clp-auth-wrapper">
    <div class="clp-auth-card">
        <div class="text-center mb-4">
            <div class="clp-auth-brand">CLP<span class="clp-dot">.</span></div>
            <p class="text-muted mb-0" style="font-size:0.9rem;">Collaborative Learning Platform</p>
        </div>

        <!-- Tabs: Login / Register -->
        <ul class="nav nav-pills nav-justified mb-4" id="authTabs">
            <li class="nav-item">
                <button class="nav-link active" data-bs-toggle="pill" data-bs-target="#loginPane" type="button">Log In</button>
            </li>
            <li class="nav-item">
                <button class="nav-link" data-bs-toggle="pill" data-bs-target="#registerPane" type="button">Register</button>
            </li>
        </ul>

        <div id="authAlert" class="alert d-none" role="alert"></div>

        <div class="tab-content">
            <!-- LOGIN -->
            <div class="tab-pane fade show active" id="loginPane">
                <form id="loginForm">
                    <div class="mb-3">
                        <label class="form-label">Email address</label>
                        <input type="email" name="email" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Password</label>
                        <input type="password" name="password" class="form-control" required>
                    </div>
                    <button type="submit" class="btn btn-clp-primary w-100">Log In</button>
                </form>
            </div>

            <!-- REGISTER -->
            <div class="tab-pane fade" id="registerPane">
                <form id="registerForm">
                    <div class="mb-3">
                        <label class="form-label">Full name</label>
                        <input type="text" name="name" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Email address</label>
                        <input type="email" name="email" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Password <span class="text-muted">(min. 8 characters)</span></label>
                        <input type="password" name="password" class="form-control" minlength="8" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">I am a...</label>
                        <select name="role" class="form-select" required>
                            <option value="Student">Student</option>
                            <option value="Teacher">Teacher</option>
                        </select>
                    </div>
                    <button type="submit" class="btn btn-clp-accent w-100">Create Account</button>
                </form>
            </div>
        </div>
    </div>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.3/js/bootstrap.bundle.min.js"></script>
<script>
function showAlert(message, type = 'danger') {
    const el = document.getElementById('authAlert');
    el.className = `alert alert-${type}`;
    el.textContent = message;
}

document.getElementById('loginForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    const formData = new FormData(e.target);
    formData.append('action', 'login');

    try {
        const res = await fetch('auth_handler.php', {
            method: 'POST',
            body: formData,
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        });
        const data = await res.json();
        if (data.success) {
            window.location.href = data.redirect;
        } else {
            showAlert(data.error || 'Login failed.');
        }
    } catch (err) {
        showAlert('Network error. Please try again.');
    }
});

document.getElementById('registerForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    const formData = new FormData(e.target);
    formData.append('action', 'register');

    try {
        const res = await fetch('auth_handler.php', {
            method: 'POST',
            body: formData,
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        });
        const data = await res.json();
        if (data.success) {
            showAlert(data.message, 'success');
            e.target.reset();
            // Switch to login tab after successful registration
            document.querySelector('[data-bs-target="#loginPane"]').click();
        } else {
            showAlert(data.error || 'Registration failed.');
        }
    } catch (err) {
        showAlert('Network error. Please try again.');
    }
});
</script>
</body>
</html>
