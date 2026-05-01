<?php
session_start();
require_once 'config.php';

if (isset($_SESSION['user'])) {
    header('Location: dashboard.php');
    exit;
}

$willBeAdmin = isFirstUser();

$error  = '';
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $first_name = trim($_POST['first_name'] ?? '');
    $last_name  = trim($_POST['last_name']  ?? '');
    $school     = trim($_POST['school']     ?? '');
    $student_id = trim($_POST['student_id'] ?? '');
    $email      = trim($_POST['email']      ?? '');
    $course     = trim($_POST['course']     ?? '');
    $year_level = trim($_POST['year_level'] ?? '');
    $password   = $_POST['password']        ?? '';
    $confirm_pw = $_POST['confirm_password']?? '';

    $isFirst = isFirstUser();
    $role    = $isFirst ? 'admin' : 'student';

    if (empty($first_name))  $errors['first_name'] = 'First name is required.';
    if (empty($last_name))   $errors['last_name']  = 'Last name is required.';
    if (empty($email))       $errors['email']      = 'Email is required.';
    elseif (!filter_var($email, FILTER_VALIDATE_EMAIL))
                             $errors['email']      = 'Enter a valid email address.';

    // Both admin and student must pick a school
    if (empty($school) || !array_key_exists($school, SCHOOLS))
        $errors['school'] = 'Please select your school.';

    if ($isFirst) {
        // Admin: auto-generate ID, no course/year_level required
        if (empty($student_id)) $student_id = 'ADMIN-' . strtoupper(substr(uniqid(), -6));
        $course     = '';
        $year_level = '';
    } else {
        // Student: validate ID format
        if (empty($student_id)) {
            $errors['student_id'] = 'Student ID is required.';
        } elseif (!empty($school) && array_key_exists($school, SCHOOLS)) {
            $prefix = SCHOOLS[$school]['prefix'];
            if (stripos($student_id, $prefix . '-') !== 0)
                $errors['student_id'] = "Student ID must start with {$prefix}- for " . SCHOOLS[$school]['name'] . ".";
        }
        if (empty($course))     $errors['course']     = 'Course is required.';
        if (empty($year_level)) $errors['year_level'] = 'Year level is required.';
    }

    if (empty($password))    $errors['password']   = 'Password is required.';
    elseif (strlen($password) < 8)
                             $errors['password']   = 'Password must be at least 8 characters.';
    elseif (!preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password))
                             $errors['password']   = 'Password must contain letters and numbers.';
    if ($password !== $confirm_pw)
                             $errors['confirm_password'] = 'Passwords do not match.';

    if (empty($errors)) {
        $db   = getDB();
        $stmt = $db->prepare("SELECT id FROM users WHERE email = ? OR student_id = ?");
        $stmt->bind_param("ss", $email, $student_id);
        $stmt->execute();
        if ($stmt->get_result()->num_rows > 0) {
            $errors['email'] = 'An account with this email or student ID already exists.';
        } else {
            $hashed = password_hash($password, PASSWORD_DEFAULT);
            $ins    = $db->prepare("INSERT INTO users (student_id, first_name, last_name, email, password, course, year_level, school, role) VALUES (?,?,?,?,?,?,?,?,?)");
            $ins->bind_param("sssssssss", $student_id, $first_name, $last_name, $email, $hashed, $course, $year_level, $school, $role);
            if ($ins->execute()) {
                if ($role === 'admin') {
                    $_SESSION['register_success'] = 'Admin account created! Please sign in.';
                } else {
                    $_SESSION['register_success'] = 'Account created successfully! Please sign in.';
                }
                header('Location: login.php');
                exit;
            } else {
                $error = 'Registration failed. Please try again.';
            }
            $ins->close();
        }
        $stmt->close();
        $db->close();
    }
}

$old = $_POST ?? [];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register — Registrar Ticketing System</title>
    <link href="https://fonts.googleapis.com/css2?family=Syne:wght@400;600;700;800&family=DM+Sans:wght@300;400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        :root {
            --primary:#1a1a2e; --secondary:#16213e; --accent:#0f3460;
            --gold:#e94560; --gold2:#f5a623; --white:#ffffff; --gray:#8892a4;
            --border:rgba(255,255,255,0.08); --input-bg:rgba(255,255,255,0.05);
        }
        *{margin:0;padding:0;box-sizing:border-box;}
        body{font-family:'DM Sans',sans-serif;background:var(--primary);color:var(--white);min-height:100vh;display:flex;}

        .auth-left{flex:1;display:none;background:linear-gradient(135deg,var(--accent),var(--primary));padding:3rem;flex-direction:column;justify-content:space-between;position:relative;overflow:hidden;}
        @media(min-width:1000px){.auth-left{display:flex;}}
        .auth-left::before{content:'';position:absolute;inset:0;background:radial-gradient(ellipse at 70% 40%,rgba(245,166,35,0.15) 0%,transparent 55%);}
        .auth-grid{position:absolute;inset:0;background-image:linear-gradient(rgba(255,255,255,0.03) 1px,transparent 1px),linear-gradient(90deg,rgba(255,255,255,0.03) 1px,transparent 1px);background-size:40px 40px;}

        .auth-brand{position:relative;z-index:1;display:flex;align-items:center;gap:12px;font-family:'Syne',sans-serif;font-size:1.2rem;font-weight:800;text-decoration:none;color:var(--white);}
        .brand-icon{width:44px;height:44px;border-radius:12px;background:linear-gradient(135deg,var(--gold),var(--gold2));display:flex;align-items:center;justify-content:center;font-size:1.2rem;}

        .auth-left-content{position:relative;z-index:1;}
        .auth-left-content h2{font-family:'Syne',sans-serif;font-size:2.3rem;font-weight:800;line-height:1.15;margin-bottom:1rem;}
        .auth-left-content h2 span{color:var(--gold2);}
        .auth-left-content p{color:rgba(255,255,255,0.6);line-height:1.6;max-width:380px;}

        .step-list{position:relative;z-index:1;display:flex;flex-direction:column;gap:1.2rem;}
        .step{display:flex;align-items:flex-start;gap:14px;}
        .step-num{width:36px;height:36px;border-radius:50%;flex-shrink:0;background:linear-gradient(135deg,var(--gold),var(--gold2));display:flex;align-items:center;justify-content:center;font-family:'Syne',sans-serif;font-weight:800;font-size:0.85rem;}
        .step-info h4{font-size:0.9rem;font-weight:600;margin-bottom:2px;}
        .step-info p{font-size:0.8rem;color:rgba(255,255,255,0.5);}

        .auth-right{width:100%;max-width:580px;display:flex;align-items:flex-start;justify-content:center;padding:2.5rem 2rem;overflow-y:auto;min-height:100vh;}
        .auth-form-container{width:100%;max-width:480px;padding:1rem 0 3rem;}

        .auth-header{margin-bottom:1.5rem;}
        .auth-header h1{font-family:'Syne',sans-serif;font-size:2rem;font-weight:800;margin-bottom:0.4rem;}
        .auth-header p{color:var(--gray);font-size:0.9rem;}

        .admin-banner{background:linear-gradient(135deg,rgba(233,69,96,0.15),rgba(245,166,35,0.1));border:1px solid rgba(233,69,96,0.3);border-radius:12px;padding:1rem 1.2rem;margin-bottom:1.5rem;display:flex;align-items:flex-start;gap:12px;}
        .admin-banner i{color:var(--gold);font-size:1.2rem;margin-top:2px;flex-shrink:0;}
        .admin-banner strong{color:var(--gold);display:block;font-size:0.9rem;margin-bottom:2px;}
        .admin-banner p{font-size:0.82rem;color:rgba(255,255,255,0.65);line-height:1.5;}

        .form-row{display:grid;grid-template-columns:1fr 1fr;gap:1rem;margin-bottom:1rem;}
        @media(max-width:600px){.form-row{grid-template-columns:1fr;}}
        .form-group{margin-bottom:1rem;}
        .form-group label{display:block;font-size:0.82rem;font-weight:600;color:rgba(255,255,255,0.7);margin-bottom:0.5rem;letter-spacing:0.3px;}

        .input-wrap{position:relative;}
        .input-wrap i.icon{position:absolute;left:14px;top:50%;transform:translateY(-50%);color:var(--gray);font-size:0.9rem;pointer-events:none;}
        .input-wrap input,.input-wrap select,.input-wrap textarea{width:100%;padding:0.8rem 1rem 0.8rem 2.8rem;background:var(--input-bg);border:1.5px solid var(--border);border-radius:10px;color:var(--white);font-size:0.88rem;font-family:'DM Sans',sans-serif;transition:all 0.3s;outline:none;-webkit-appearance:none;appearance:none;}
        .input-wrap select{cursor:pointer;background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 12 12'%3E%3Cpath fill='%238892a4' d='M6 8L1 3h10z'/%3E%3C/svg%3E");background-repeat:no-repeat;background-position:right 14px center;padding-right:36px;}
        .input-wrap select option{background:#16213e;color:var(--white);}
        .input-wrap input:focus,.input-wrap select:focus{border-color:var(--gold);background:rgba(233,69,96,0.05);box-shadow:0 0 0 3px rgba(233,69,96,0.1);}
        .input-wrap input::placeholder{color:rgba(255,255,255,0.25);}
        .input-wrap input.error,.input-wrap select.error{border-color:#e94560;}

        .field-error{color:#ff6b87;font-size:0.78rem;margin-top:4px;display:block;}
        .toggle-pw{position:absolute;right:14px;top:50%;transform:translateY(-50%);color:var(--gray);cursor:pointer;background:none;border:none;font-size:0.9rem;transition:color 0.3s;}
        .toggle-pw:hover{color:var(--white);}

        .id-hint{background:rgba(245,166,35,0.08);border:1px solid rgba(245,166,35,0.15);border-radius:8px;padding:0.55rem 1rem;font-size:0.78rem;color:rgba(255,255,255,0.55);margin-top:4px;display:none;}
        .id-hint span{color:var(--gold2);font-weight:700;}

        .password-strength{margin-top:6px;}
        .strength-bar{height:4px;border-radius:4px;background:rgba(255,255,255,0.08);overflow:hidden;margin-bottom:4px;}
        .strength-fill{height:100%;border-radius:4px;transition:all 0.3s;width:0;}
        .strength-text{font-size:0.75rem;color:var(--gray);}

        .terms-check{display:flex;align-items:flex-start;gap:10px;margin-bottom:1.5rem;}
        .terms-check input{accent-color:var(--gold);margin-top:3px;cursor:pointer;flex-shrink:0;}
        .terms-check label{font-size:0.83rem;color:var(--gray);line-height:1.5;cursor:pointer;}
        .terms-check a{color:var(--gold);text-decoration:none;}

        .btn-submit{width:100%;padding:0.9rem;background:linear-gradient(135deg,var(--gold),#c73652);border:none;border-radius:10px;color:var(--white);font-size:1rem;font-weight:700;font-family:'Syne',sans-serif;cursor:pointer;transition:all 0.3s;box-shadow:0 4px 20px rgba(233,69,96,0.3);}
        .btn-submit:hover{transform:translateY(-2px);box-shadow:0 8px 30px rgba(233,69,96,0.45);}

        .auth-divider{display:flex;align-items:center;gap:1rem;margin:1.5rem 0;color:var(--gray);font-size:0.8rem;}
        .auth-divider::before,.auth-divider::after{content:'';flex:1;height:1px;background:var(--border);}
        .auth-switch{text-align:center;font-size:0.88rem;color:var(--gray);}
        .auth-switch a{color:var(--gold);text-decoration:none;font-weight:600;}

        .alert{padding:0.85rem 1rem;border-radius:10px;font-size:0.88rem;margin-bottom:1.2rem;display:flex;align-items:center;gap:10px;}
        .alert-error{background:rgba(233,69,96,0.12);border:1px solid rgba(233,69,96,0.25);color:#ff6b87;}

        .section-label{font-size:0.75rem;text-transform:uppercase;letter-spacing:1px;font-weight:700;color:var(--gray);margin:1.2rem 0 0.8rem;padding-bottom:0.4rem;border-bottom:1px solid var(--border);}
    </style>
</head>
<body>

<div class="auth-left">
    <div class="auth-grid"></div>
    <a href="index.php" class="auth-brand">
        <div class="brand-icon"><i class="fas fa-graduation-cap"></i></div>
        RTS Portal
    </a>
    <div class="auth-left-content">
        <?php if ($willBeAdmin): ?>
        <h2>System <span>Setup</span><br>First Account</h2>
        <p>You are creating the very first account. This account will automatically become the <strong style="color:var(--gold2)">System Administrator</strong>. Select which school you manage.</p>
        <?php else: ?>
        <h2>Start Your<br><span>Digital</span><br>Journey</h2>
        <p>Select your school and create your student account. Your Student ID format is based on your institution.</p>
        <?php endif; ?>
    </div>
    <div class="step-list">
        <div class="step">
            <div class="step-num">1</div>
            <div class="step-info">
                <h4>Select Your School</h4>
                <p>Choose your institution from the list.</p>
            </div>
        </div>
        <div class="step">
            <div class="step-num">2</div>
            <div class="step-info">
                <h4>Fill in Your Details</h4>
                <p>Enter your name, email, and ID.</p>
            </div>
        </div>
        <div class="step">
            <div class="step-num">3</div>
            <div class="step-info">
                <h4>Start Using RTS</h4>
                <p>Log in and manage requests instantly.</p>
            </div>
        </div>
    </div>
</div>

<div class="auth-right">
    <div class="auth-form-container">
        <div class="auth-header">
            <h1><?= $willBeAdmin ? 'Admin Setup' : 'Create Account' ?></h1>
            <p><?= $willBeAdmin ? 'Setting up the first administrator account.' : 'Register to access registrar services online.' ?></p>
        </div>

        <?php if ($willBeAdmin): ?>
        <div class="admin-banner">
            <i class="fas fa-shield-halved"></i>
            <div>
                <strong>First User — Administrator Account</strong>
                <p>Since no accounts exist yet, you will automatically be granted full administrator privileges upon registration. Please select the school you will be managing.</p>
            </div>
        </div>
        <?php endif; ?>

        <?php if ($error): ?>
        <div class="alert alert-error"><i class="fas fa-circle-exclamation"></i> <?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <form method="POST" id="regForm" novalidate>

            <div class="section-label"><i class="fas fa-building-columns" style="margin-right:6px"></i>School / Institution</div>

            <div class="form-group">
                <label><?= $willBeAdmin ? 'School You Manage *' : 'Your School *' ?></label>
                <div class="input-wrap">
                    <i class="fas fa-building-columns icon"></i>
                    <select name="school" id="schoolSelect"
                            class="<?= isset($errors['school']) ? 'error' : '' ?>"
                            onchange="onSchoolChange(this.value)">
                        <option value="">— Select <?= $willBeAdmin ? 'a school to manage' : 'your school' ?> —</option>
                        <?php foreach (SCHOOLS as $key => $school): ?>
                        <option value="<?= $key ?>" <?= ($old['school'] ?? '') === $key ? 'selected' : '' ?>>
                            <?= htmlspecialchars($school['name']) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php if (isset($errors['school'])): ?><span class="field-error"><?= $errors['school'] ?></span><?php endif; ?>
            </div>

            <div class="section-label"><i class="fas fa-user" style="margin-right:6px"></i>Personal Information</div>

            <div class="form-row">
                <div class="form-group">
                    <label>First Name *</label>
                    <div class="input-wrap">
                        <i class="fas fa-user icon"></i>
                        <input type="text" name="first_name" placeholder="Juan"
                               value="<?= htmlspecialchars($old['first_name'] ?? '') ?>"
                               class="<?= isset($errors['first_name']) ? 'error' : '' ?>">
                    </div>
                    <?php if (isset($errors['first_name'])): ?><span class="field-error"><?= $errors['first_name'] ?></span><?php endif; ?>
                </div>
                <div class="form-group">
                    <label>Last Name *</label>
                    <div class="input-wrap">
                        <i class="fas fa-user icon"></i>
                        <input type="text" name="last_name" placeholder="dela Cruz"
                               value="<?= htmlspecialchars($old['last_name'] ?? '') ?>"
                               class="<?= isset($errors['last_name']) ? 'error' : '' ?>">
                    </div>
                    <?php if (isset($errors['last_name'])): ?><span class="field-error"><?= $errors['last_name'] ?></span><?php endif; ?>
                </div>
            </div>

            <div class="form-group">
                <label>Email Address *</label>
                <div class="input-wrap">
                    <i class="fas fa-envelope icon"></i>
                    <input type="email" name="email" placeholder="your@email.com"
                           value="<?= htmlspecialchars($old['email'] ?? '') ?>"
                           class="<?= isset($errors['email']) ? 'error' : '' ?>">
                </div>
                <?php if (isset($errors['email'])): ?><span class="field-error"><?= $errors['email'] ?></span><?php endif; ?>
            </div>

            <?php if (!$willBeAdmin): ?>
            <!-- STUDENT-ONLY FIELDS -->
            <div class="form-group">
                <label>Student ID *</label>
                <div class="input-wrap">
                    <i class="fas fa-id-card icon"></i>
                    <input type="text" name="student_id" id="studentIdInput"
                           placeholder="Select a school first…"
                           value="<?= htmlspecialchars($old['student_id'] ?? '') ?>"
                           class="<?= isset($errors['student_id']) ? 'error' : '' ?>">
                </div>
                <div class="id-hint" id="idHint">Format: <span id="idFormatText">—</span></div>
                <?php if (isset($errors['student_id'])): ?><span class="field-error"><?= $errors['student_id'] ?></span><?php endif; ?>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label>Course / Program *</label>
                    <div class="input-wrap">
                        <i class="fas fa-book icon"></i>
                        <select name="course" class="<?= isset($errors['course']) ? 'error' : '' ?>">
                            <option value="">Select Course</option>
                            <?php
                            $courses = ['BS Computer Science','BS Information Technology','BS Engineering','BS Education',
                                        'BS Nursing','BS Accountancy','BS Business Administration','AB Communication',
                                        'BS Psychology','BS Architecture','BS Criminal Justice','BS Tourism',
                                        'BS Hospitality Management','BS Medical Technology','BS Pharmacy',
                                        'BS Dentistry','BS Medicine','BS Law','BS Social Work','Other'];
                            foreach ($courses as $c) {
                                $sel = (($old['course'] ?? '') === $c) ? 'selected' : '';
                                echo "<option value=\"$c\" $sel>$c</option>";
                            }
                            ?>
                        </select>
                    </div>
                    <?php if (isset($errors['course'])): ?><span class="field-error"><?= $errors['course'] ?></span><?php endif; ?>
                </div>
                <div class="form-group">
                    <label>Year Level *</label>
                    <div class="input-wrap">
                        <i class="fas fa-layer-group icon"></i>
                        <select name="year_level" class="<?= isset($errors['year_level']) ? 'error' : '' ?>">
                            <option value="">Select Year</option>
                            <?php
                            $years = ['1st Year','2nd Year','3rd Year','4th Year','5th Year','Graduate','Alumni'];
                            foreach ($years as $y) {
                                $sel = (($old['year_level'] ?? '') === $y) ? 'selected' : '';
                                echo "<option value=\"$y\" $sel>$y</option>";
                            }
                            ?>
                        </select>
                    </div>
                    <?php if (isset($errors['year_level'])): ?><span class="field-error"><?= $errors['year_level'] ?></span><?php endif; ?>
                </div>
            </div>
            <?php else: ?>
            <!-- Admin: hidden fields -->
            <input type="hidden" name="student_id" value="">
            <input type="hidden" name="course" value="">
            <input type="hidden" name="year_level" value="">
            <?php endif; ?>

            <div class="section-label"><i class="fas fa-lock" style="margin-right:6px"></i>Security</div>

            <div class="form-group">
                <label>Password *</label>
                <div class="input-wrap">
                    <i class="fas fa-lock icon"></i>
                    <input type="password" id="password" name="password"
                           placeholder="Min. 8 chars with letters & numbers"
                           class="<?= isset($errors['password']) ? 'error' : '' ?>"
                           oninput="checkStrength(this.value)">
                    <button type="button" class="toggle-pw" onclick="togglePw('password','pwIcon')">
                        <i class="fas fa-eye" id="pwIcon"></i>
                    </button>
                </div>
                <?php if (isset($errors['password'])): ?><span class="field-error"><?= $errors['password'] ?></span><?php endif; ?>
                <div class="password-strength">
                    <div class="strength-bar"><div class="strength-fill" id="strengthFill"></div></div>
                    <div class="strength-text" id="strengthText">Enter a password</div>
                </div>
            </div>

            <div class="form-group">
                <label>Confirm Password *</label>
                <div class="input-wrap">
                    <i class="fas fa-lock icon"></i>
                    <input type="password" id="confirm_password" name="confirm_password"
                           placeholder="Re-enter your password"
                           class="<?= isset($errors['confirm_password']) ? 'error' : '' ?>">
                    <button type="button" class="toggle-pw" onclick="togglePw('confirm_password','cpwIcon')">
                        <i class="fas fa-eye" id="cpwIcon"></i>
                    </button>
                </div>
                <?php if (isset($errors['confirm_password'])): ?><span class="field-error"><?= $errors['confirm_password'] ?></span><?php endif; ?>
            </div>

            <div class="terms-check">
                <input type="checkbox" id="terms" name="terms" required>
                <label for="terms">I agree to the <a href="#">Terms of Service</a> and <a href="#">Privacy Policy</a> of the RTS Portal.</label>
            </div>

            <button type="submit" class="btn-submit" id="submitBtn">
                <i class="fas fa-<?= $willBeAdmin ? 'shield-halved' : 'user-plus' ?>" style="margin-right:8px"></i>
                <?= $willBeAdmin ? 'Create Admin Account' : 'Create Account' ?>
            </button>
        </form>

        <div class="auth-divider">or</div>
        <div class="auth-switch">Already have an account? <a href="login.php">Sign in here</a></div>
    </div>
</div>

<script>
const schools = <?= json_encode(SCHOOLS) ?>;

function onSchoolChange(key) {
    const idInput = document.getElementById('studentIdInput');
    if (!idInput) return; // admin has no student ID field
    const hint    = document.getElementById('idHint');
    const fmtTxt  = document.getElementById('idFormatText');

    if (!key || !schools[key]) {
        hint.style.display = 'none';
        idInput.placeholder = 'Select a school first…';
        idInput.value = '';
        return;
    }

    const s = schools[key];
    fmtTxt.textContent = s.example;
    hint.style.display = 'block';

    const prefix = s.prefix + '-';
    if (!idInput.value.startsWith(prefix)) {
        idInput.value = prefix;
    }
    idInput.placeholder = 'e.g. ' + s.example;
    idInput.focus();
}

const idInput = document.getElementById('studentIdInput');
if (idInput) {
    idInput.addEventListener('input', function() {
        const school = document.getElementById('schoolSelect')?.value;
        if (!school || !schools[school]) return;
        const prefix = schools[school].prefix + '-';
        if (!this.value.startsWith(prefix)) this.value = prefix;
    });
}

window.addEventListener('DOMContentLoaded', () => {
    const sel = document.getElementById('schoolSelect');
    if (sel && sel.value) onSchoolChange(sel.value);
});

function togglePw(inputId, iconId) {
    const input = document.getElementById(inputId);
    const icon  = document.getElementById(iconId);
    input.type  = input.type === 'password' ? 'text' : 'password';
    icon.className = input.type === 'password' ? 'fas fa-eye' : 'fas fa-eye-slash';
}

function checkStrength(pw) {
    const fill = document.getElementById('strengthFill');
    const text = document.getElementById('strengthText');
    let score = 0;
    if (pw.length >= 8) score++;
    if (/[A-Z]/.test(pw)) score++;
    if (/[0-9]/.test(pw)) score++;
    if (/[^A-Za-z0-9]/.test(pw)) score++;
    if (pw.length >= 12) score++;
    const levels = [
        {pct:'0%',color:'transparent',label:''},
        {pct:'25%',color:'#e94560',label:'Weak'},
        {pct:'50%',color:'#f5a623',label:'Fair'},
        {pct:'75%',color:'#007aff',label:'Good'},
        {pct:'100%',color:'#34c759',label:'Strong'},
    ];
    const l = levels[Math.min(score, 4)];
    fill.style.width = l.pct;
    fill.style.background = l.color;
    text.textContent = l.label ? `Password strength: ${l.label}` : 'Enter a password';
    text.style.color = l.color || '#8892a4';
}

document.getElementById('regForm').addEventListener('submit', function(e) {
    if (!document.getElementById('terms').checked) {
        e.preventDefault();
        alert('Please agree to the Terms of Service to continue.');
        return;
    }
    document.getElementById('submitBtn').innerHTML = '<i class="fas fa-spinner fa-spin" style="margin-right:8px"></i> Creating Account...';
    document.getElementById('submitBtn').disabled = true;
});
</script>
</body>
</html>