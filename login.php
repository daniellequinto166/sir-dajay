<?php
session_start();
require_once 'config.php';

if (isset($_SESSION['user'])) {
    $role = $_SESSION['user']['role'];
    if ($role === 'admin')   { header('Location: admin.php');   exit; }
    if ($role === 'teacher') { header('Location: teacher.php'); exit; }
    header('Location: dashboard.php'); exit;
}

$error   = '';
$success = '';

if (isset($_SESSION['login_success'])) {
    $success = $_SESSION['login_success'];
    unset($_SESSION['login_success']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email    = trim($_POST['email']    ?? '');
    $password = $_POST['password']      ?? '';

    if (empty($email) || empty($password)) {
        $error = 'Please fill in all fields.';
    } else {
        $db   = getDB();
        $stmt = $db->prepare("SELECT * FROM users WHERE email = ?");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        $db->close();

        if ($user && password_verify($password, $user['password'])) {
            $_SESSION['user'] = [
                'id'         => $user['id'],
                'student_id' => $user['student_id'],
                'name'       => $user['first_name'] . ' ' . $user['last_name'],
                'email'      => $user['email'],
                'role'       => $user['role'],
                'course'     => $user['course'],
                'year_level' => $user['year_level'],
                'school'     => $user['school'],
            ];
            if ($user['role'] === 'admin')   { header('Location: admin.php');   exit; }
            if ($user['role'] === 'teacher') { header('Location: teacher.php'); exit; }
            header('Location: dashboard.php'); exit;
        } else {
            $error = 'Invalid email or password. Please try again.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login — Registrar Ticketing System</title>
    <link href="https://fonts.googleapis.com/css2?family=Syne:wght@400;600;700;800&family=DM+Sans:wght@300;400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        :root{--primary:#1a1a2e;--secondary:#16213e;--accent:#0f3460;--gold:#e94560;--gold2:#f5a623;--white:#ffffff;--gray:#8892a4;--border:rgba(255,255,255,0.08);--input-bg:rgba(255,255,255,0.05);}
        *{margin:0;padding:0;box-sizing:border-box;}
        body{font-family:'DM Sans',sans-serif;background:var(--primary);color:var(--white);min-height:100vh;display:flex;overflow:hidden;}

        .auth-left{flex:1;display:none;background:linear-gradient(135deg,var(--accent),var(--primary));padding:3rem;flex-direction:column;justify-content:space-between;position:relative;overflow:hidden;}
        @media(min-width:900px){.auth-left{display:flex;}}
        .auth-left::before{content:'';position:absolute;inset:0;background:radial-gradient(ellipse at 30% 60%,rgba(233,69,96,0.2) 0%,transparent 55%);}
        .auth-grid{position:absolute;inset:0;background-image:linear-gradient(rgba(255,255,255,0.03) 1px,transparent 1px),linear-gradient(90deg,rgba(255,255,255,0.03) 1px,transparent 1px);background-size:40px 40px;}

        .auth-brand{position:relative;z-index:1;display:flex;align-items:center;gap:12px;font-family:'Syne',sans-serif;font-size:1.2rem;font-weight:800;text-decoration:none;color:var(--white);}
        .brand-icon{width:44px;height:44px;border-radius:12px;background:linear-gradient(135deg,var(--gold),var(--gold2));display:flex;align-items:center;justify-content:center;font-size:1.2rem;}

        .auth-left-content{position:relative;z-index:1;}
        .auth-left-content h2{font-family:'Syne',sans-serif;font-size:2.5rem;font-weight:800;line-height:1.15;margin-bottom:1rem;}
        .auth-left-content h2 span{color:var(--gold);}
        .auth-left-content p{color:rgba(255,255,255,0.6);line-height:1.6;max-width:380px;}

        .auth-features{position:relative;z-index:1;display:flex;flex-direction:column;gap:1rem;}
        .auth-feature{display:flex;align-items:center;gap:12px;background:rgba(255,255,255,0.05);border:1px solid var(--border);padding:0.9rem 1.2rem;border-radius:12px;}
        .auth-feature i{color:var(--gold);font-size:1rem;width:20px;text-align:center;}
        .auth-feature span{font-size:0.88rem;color:rgba(255,255,255,0.8);font-weight:500;}

        /* NOTICE BOX */
        .admin-notice{background:rgba(245,166,35,0.1);border:1px solid rgba(245,166,35,0.25);border-radius:12px;padding:1rem 1.2rem;margin-bottom:1.4rem;display:flex;align-items:flex-start;gap:10px;}
        .admin-notice i{color:var(--gold2);font-size:1rem;margin-top:2px;flex-shrink:0;}
        .admin-notice p{font-size:0.82rem;color:rgba(255,255,255,0.75);line-height:1.5;}
        .admin-notice strong{color:var(--gold2);}

        .auth-right{width:100%;max-width:500px;display:flex;align-items:center;justify-content:center;padding:2rem;overflow-y:auto;}
        @media(min-width:900px){.auth-right{min-height:100vh;}}
        .auth-form-container{width:100%;max-width:420px;}

        .auth-header{margin-bottom:2rem;}
        .auth-header h1{font-family:'Syne',sans-serif;font-size:2rem;font-weight:800;margin-bottom:0.4rem;}
        .auth-header p{color:var(--gray);font-size:0.9rem;}

        .form-group{margin-bottom:1.2rem;}
        .form-group label{display:block;font-size:0.82rem;font-weight:600;color:rgba(255,255,255,0.7);margin-bottom:0.5rem;letter-spacing:0.3px;}
        .input-wrap{position:relative;}
        .input-wrap i{position:absolute;left:14px;top:50%;transform:translateY(-50%);color:var(--gray);font-size:0.9rem;pointer-events:none;}
        .input-wrap input{width:100%;padding:0.85rem 1rem 0.85rem 2.8rem;background:var(--input-bg);border:1.5px solid var(--border);border-radius:10px;color:var(--white);font-size:0.9rem;font-family:'DM Sans',sans-serif;transition:all 0.3s;outline:none;}
        .input-wrap input:focus{border-color:var(--gold);background:rgba(233,69,96,0.05);box-shadow:0 0 0 3px rgba(233,69,96,0.1);}
        .input-wrap input::placeholder{color:rgba(255,255,255,0.25);}
        .toggle-pw{position:absolute;right:14px;top:50%;transform:translateY(-50%);color:var(--gray);cursor:pointer;pointer-events:all;background:none;border:none;font-size:0.9rem;transition:color 0.3s;}
        .toggle-pw:hover{color:var(--white);}

        .btn-submit{width:100%;padding:0.9rem;background:linear-gradient(135deg,var(--gold),#c73652);border:none;border-radius:10px;color:var(--white);font-size:1rem;font-weight:700;font-family:'Syne',sans-serif;cursor:pointer;transition:all 0.3s;box-shadow:0 4px 20px rgba(233,69,96,0.3);}
        .btn-submit:hover{transform:translateY(-2px);box-shadow:0 8px 30px rgba(233,69,96,0.45);}

        .alert{padding:0.85rem 1rem;border-radius:10px;font-size:0.88rem;margin-bottom:1.2rem;display:flex;align-items:center;gap:10px;}
        .alert-error{background:rgba(233,69,96,0.12);border:1px solid rgba(233,69,96,0.25);color:#ff6b87;}
        .alert-success{background:rgba(52,199,89,0.1);border:1px solid rgba(52,199,89,0.25);color:#34c759;}
    </style>
<script>
if (window.history && window.history.pushState) {
    window.history.pushState(null, null, window.location.href);
    window.addEventListener('popstate', function() {
        window.history.pushState(null, null, window.location.href);
    });
}
</script>
</head>
<body>

<div class="auth-left">
    <div class="auth-grid"></div>
    <a href="index.php" class="auth-brand">
        <div class="brand-icon"><i class="fas fa-graduation-cap"></i></div>
        RTS Portal
    </a>
    <div class="auth-left-content">
        <h2>Welcome<br>Back to <span>RTS</span><br>Portal</h2>
        <p>Sign in to access your dashboard. Students, teachers, and admins all login here.</p>
    </div>
    <div class="auth-features">
        <div class="auth-feature"><i class="fas fa-user-graduate"></i><span>Students — Submit document requests &amp; track status</span></div>
        <div class="auth-feature"><i class="fas fa-chalkboard-teacher"></i><span>Teachers — Process requests &amp; submit grades anytime</span></div>
        <div class="auth-feature"><i class="fas fa-shield-halved"></i><span>Admins — Full system &amp; student account management</span></div>
    </div>
</div>

<div class="auth-right">
    <div class="auth-form-container">
        <div class="auth-header">
            <h1>Sign In</h1>
            <p>Enter your credentials to access your account.</p>
        </div>

        <div class="admin-notice">
            <i class="fas fa-info-circle"></i>
            <p><strong>Student accounts</strong> are created by the Registrar Admin. Contact your school's registrar office if you need account access.</p>
        </div>

        <?php if ($error): ?>
        <div class="alert alert-error"><i class="fas fa-circle-exclamation"></i> <?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <?php if ($success): ?>
        <div class="alert alert-success"><i class="fas fa-circle-check"></i> <?= htmlspecialchars($success) ?></div>
        <?php endif; ?>

        <form method="POST" id="loginForm" novalidate>
            <div class="form-group">
                <label for="email">Email Address</label>
                <div class="input-wrap">
                    <i class="fas fa-envelope"></i>
                    <input type="email" id="email" name="email" placeholder="your@email.com"
                           value="<?= htmlspecialchars($_POST['email'] ?? '') ?>" required autocomplete="email">
                </div>
            </div>
            <div class="form-group">
                <label for="password">Password</label>
                <div class="input-wrap">
                    <i class="fas fa-lock"></i>
                    <input type="password" id="password" name="password" placeholder="Enter your password" required autocomplete="current-password">
                    <button type="button" class="toggle-pw" onclick="togglePw()">
                        <i class="fas fa-eye" id="toggleIcon"></i>
                    </button>
                </div>
            </div>
            <button type="submit" class="btn-submit" id="submitBtn">
                <i class="fas fa-sign-in-alt" style="margin-right:8px"></i> Sign In
            </button>
        </form>
    </div>
</div>

<script>
function togglePw() {
    const input = document.getElementById('password');
    const icon  = document.getElementById('toggleIcon');
    input.type  = input.type === 'password' ? 'text' : 'password';
    icon.className = input.type === 'password' ? 'fas fa-eye' : 'fas fa-eye-slash';
}
document.getElementById('loginForm').addEventListener('submit', function() {
    document.getElementById('submitBtn').innerHTML = '<i class="fas fa-spinner fa-spin" style="margin-right:8px"></i> Signing in...';
});
</script>
</body>
</html>