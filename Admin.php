<?php
session_start();
require_once 'config.php';

header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");
header("Expires: Sat, 01 Jan 2000 00:00:00 GMT");

if (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'admin') {
    header('Location: login.php');
    exit;
}

$user = $_SESSION['user'];
$db   = getDB();
$msg  = '';

$adminSchool      = $user['school'] ?? '';
$adminSchoolLabel = SCHOOLS[$adminSchool]['name'] ?? $adminSchool;

// School filter for queries
$schoolFilter  = $adminSchool ? "AND u.school='" . mysqli_real_escape_string($db, $adminSchool) . "'" : '';
$schoolFilterT = $adminSchool ? "AND school='" . mysqli_real_escape_string($db, $adminSchool) . "'" : '';

// ── Handle ticket status update ───────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_status'])) {
    $tid     = intval($_POST['ticket_id']);
    $status  = $_POST['status'];
    $remarks = trim($_POST['remarks'] ?? '');
    $allowed = ['approved','ready','claimed'];
    if (in_array($status, $allowed)) {
        $stmt = $db->prepare("UPDATE tickets SET status=?, admin_remarks=? WHERE id=?");
        $stmt->bind_param("ssi", $status, $remarks, $tid);
        $stmt->execute(); $stmt->close();

        $trow = $db->query("SELECT * FROM tickets WHERE id=$tid")->fetch_assoc();
        if ($trow) {
            $labels = ['approved'=>'Approved','ready'=>'Ready for Pickup','claimed'=>'Claimed'];
            $lbl    = $labels[$status] ?? $status;
            $nm     = "Your ticket {$trow['ticket_number']} status has been updated to: $lbl." . ($remarks ? " Remarks: $remarks" : '');
            $ns     = $db->prepare("INSERT INTO notifications (user_id, ticket_id, message) VALUES (?,?,?)");
            $ns->bind_param("iis", $trow['user_id'], $tid, $nm);
            $ns->execute(); $ns->close();
        }
        $msg = 'Ticket status updated successfully.';
    }
}

// ── Forward grade ticket to teacher ──────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['forward_to_teacher'])) {
    $tid        = intval($_POST['ticket_id']);
    $teacher_id = intval($_POST['teacher_id']);
    $stmt = $db->prepare("UPDATE tickets SET assigned_teacher_id=?, grade_flow_status='pending_teacher', status='approved', admin_remarks='Forwarded to teacher for grade submission.' WHERE id=?");
    $stmt->bind_param("ii", $teacher_id, $tid);
    $stmt->execute(); $stmt->close();

    $trow = $db->query("SELECT * FROM tickets WHERE id=$tid")->fetch_assoc();
    if ($trow) {
        $tnm = "📋 A grade request (Ticket {$trow['ticket_number']}) has been forwarded to you. Please submit the student's grades.";
        $ns  = $db->prepare("INSERT INTO notifications (user_id, ticket_id, message) VALUES (?,?,?)");
        $ns->bind_param("iis", $teacher_id, $tid, $tnm);
        $ns->execute(); $ns->close();
        $snm = "Your grade request ticket {$trow['ticket_number']} has been approved and forwarded to your teacher.";
        $ns2 = $db->prepare("INSERT INTO notifications (user_id, ticket_id, message) VALUES (?,?,?)");
        $ns2->bind_param("iis", $trow['user_id'], $tid, $snm);
        $ns2->execute(); $ns2->close();
    }
    $msg = 'Ticket forwarded to teacher successfully.';
}

// ── Admin approves teacher-submitted grades ───────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['approve_grades'])) {
    $tid = intval($_POST['ticket_id']);
    $db->query("UPDATE tickets SET grade_flow_status='admin_approved', status='ready', admin_remarks='Your grade report has been verified and is ready. You may now view and print it from your dashboard.' WHERE id=$tid");
    $trow = $db->query("SELECT * FROM tickets WHERE id=$tid")->fetch_assoc();
    if ($trow) {
        $nm = "✅ Your grade report (Ticket {$trow['ticket_number']}) has been verified by the Registrar and is now ready! View and print it from your dashboard.";
        $ns = $db->prepare("INSERT INTO notifications (user_id, ticket_id, message) VALUES (?,?,?)");
        $ns->bind_param("iis", $trow['user_id'], $tid, $nm);
        $ns->execute(); $ns->close();
    }
    $msg = 'Grades approved and sent to student.';
}

// ── Handle new teacher creation ───────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_teacher'])) {
    $fn         = trim($_POST['first_name']       ?? '');
    $ln         = trim($_POST['last_name']         ?? '');
    $em         = trim($_POST['email']             ?? '');
    $sch        = $adminSchool;
    $pw         = $_POST['password']               ?? 'teacher123';
    $tid_input  = trim($_POST['teacher_id_code']  ?? 'TCH' . rand(100, 999));
    $department = trim($_POST['department']        ?? '');   // NEW
    $year_level = trim($_POST['year_level_assign'] ?? '');   // NEW
 
    if ($fn && $ln && $em) {
        $hashed = password_hash($pw, PASSWORD_DEFAULT);
        // Store department in the 'course' column (re-purposed for teachers)
        $ins = $db->prepare("INSERT INTO users (student_id, first_name, last_name, email, password, role, school, course, year_level) VALUES (?,?,?,?,?,'teacher',?,?,?)");
        $ins->bind_param("ssssssss", $tid_input, $fn, $ln, $em, $hashed, $sch, $department, $year_level);
        if ($ins->execute()) {
            $new_teacher_id = $ins->insert_id;
            // Assign to grades + store school, year_level, section (department stored in users.course)
            $aStmt = $db->prepare("INSERT IGNORE INTO teacher_assignments (teacher_id, request_type, school, year_level) VALUES (?, 'grades', ?, ?)");
            $aStmt->bind_param("iss", $new_teacher_id, $sch, $year_level);
            $aStmt->execute(); $aStmt->close();
            $msg = "Teacher account created. Login: $em / $pw";
        } else {
            $msg = 'Error: Email or ID already exists.';
        }
        $ins->close();
    } else {
        $msg = 'Please fill in all required teacher fields.';
    }
}

?>
 
<!-- ══ ADD TEACHER MODAL ════════════════════════════════════════════════════ -->
<div class="modal-overlay" id="addTeacherModal">
    <div class="modal">
        <div class="modal-title"><i class="fas fa-user-plus" style="margin-right:8px;color:var(--emerald)"></i>Add Teacher Account</div>
        <div class="info-box">
            <i class="fas fa-info-circle" style="color:#f59e0b;margin-right:6px"></i>
            Teacher will be assigned to <strong style="color:#f59e0b"><?= htmlspecialchars($adminSchoolLabel) ?></strong>
            and handles <strong>Grade Reports only</strong>.
            Students will be routed to the teacher matching their <strong>Department</strong> and <strong>Year Level</strong>.
        </div>
        <form method="POST">
            <input type="hidden" name="add_teacher" value="1">
            <div class="form-row-2">
                <div><label>First Name *</label><input type="text" name="first_name" placeholder="Maria" required></div>
                <div><label>Last Name *</label><input type="text" name="last_name" placeholder="Santos" required></div>
            </div>
            <div class="form-row-2">
                <div><label>Teacher ID Code *</label><input type="text" name="teacher_id_code" placeholder="TCH-001" required></div>
                <div><label>Email *</label><input type="email" name="email" placeholder="teacher@school.edu" required></div>
            </div>
            <div class="form-row-2">
                <div>
                    <label>Department *</label>
                    <input type="text" name="department" placeholder="e.g. Information Technology, Nursing, Education" required>
                </div>
                <div>
                    <label>Year Level Handled *</label>
                    <select name="year_level_assign" required>
                        <option value="">— Select Year Level —</option>
                        <option value="1st Year">1st Year</option>
                        <option value="2nd Year">2nd Year</option>
                        <option value="3rd Year">3rd Year</option>
                        <option value="4th Year">4th Year</option>
                        <option value="5th Year">5th Year</option>
                        <option value="Graduate">Graduate</option>
                        <option value="Alumni">Alumni</option>
                        <option value="All">All Year Levels</option>
                    </select>
                </div>
            </div>
            <label>Password <span style="color:var(--gray);font-weight:400">(default: teacher123)</span></label>
            <input type="text" name="password" value="teacher123">
            <div class="modal-btns">
                <button type="button" class="modal-cancel" onclick="closeModal('addTeacherModal')">Cancel</button>
                <button type="submit" class="modal-save"><i class="fas fa-user-plus" style="margin-right:6px"></i>Create Teacher</button>
            </div>
        </form>
    </div>
</div>
 
<?php

// ── Handle teacher deletion ───────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_teacher'])) {
    $tid3 = intval($_POST['teacher_id']);
    $db->query("DELETE FROM users WHERE id=$tid3 AND role='teacher'");
    $msg = 'Teacher account removed.';
}

// ── Handle send message to teacher ───────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['send_message'])) {
    $recv_id = intval($_POST['receiver_id']);
    $tick_id = intval($_POST['msg_ticket_id']) ?: null;
    $subject = trim($_POST['msg_subject'] ?? '');
    $body    = trim($_POST['msg_body']    ?? '');
    $sender  = intval($user['id']);
    if ($body) {
        $mStmt = $db->prepare("INSERT INTO messages (sender_id, receiver_id, ticket_id, subject, body) VALUES (?,?,?,?,?)");
        $mStmt->bind_param("iiiss", $sender, $recv_id, $tick_id, $subject, $body);
        $mStmt->execute(); $mStmt->close();
        $nm = "📩 New message from Registrar: $subject";
        $nStmt = $db->prepare("INSERT INTO notifications (user_id, ticket_id, message) VALUES (?,?,?)");
        $nStmt->bind_param("iis", $recv_id, $tick_id, $nm);
        $nStmt->execute(); $nStmt->close();
        $msg = 'Message sent.';
    }
}

// ── Mark message as read ──────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['mark_read'])) {
    $mid = intval($_POST['message_id']);
    $db->query("UPDATE messages SET is_read=1 WHERE id=$mid AND receiver_id={$user['id']}");
}

// ── Helper: notify student ────────────────────────────────────────────────────
function _notifyStudent($db, $ticket_id, $message) {
    $trow = $db->query("SELECT user_id, ticket_number FROM tickets WHERE id=$ticket_id")->fetch_assoc();
    if ($trow) {
        $ns = $db->prepare("INSERT INTO notifications (user_id, ticket_id, message) VALUES (?,?,?)");
        $ns->bind_param("iis", $trow['user_id'], $ticket_id, $message);
        $ns->execute(); $ns->close();
    }
}

// ── Enrollment Permit ─────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_permit'])) {
    $ticket_id     = intval($_POST['ticket_id']);
    $student_id    = intval($_POST['student_user_id']);
    $subjects_raw  = $_POST['permit_subjects'] ?? [];
    $subjects_json = json_encode($subjects_raw);
    $total_units   = 0;
    foreach ($subjects_raw as $s) { $total_units += intval($s['units'] ?? 0); }
    $ay      = trim($_POST['permit_ay']         ?? '');
    $sem     = trim($_POST['permit_sem']        ?? '');
    $course  = trim($_POST['permit_course']     ?? '');
    $yl      = trim($_POST['permit_year_level'] ?? '');
    $sec     = trim($_POST['permit_section']    ?? '');
    $rmk     = trim($_POST['permit_remarks']    ?? '');
    $issued  = date('Y-m-d');
    $aid     = intval($user['id']);

    $db->query("DELETE FROM enrollment_permits WHERE ticket_id=$ticket_id");
    $pStmt = $db->prepare("INSERT INTO enrollment_permits (ticket_id, student_id, admin_id, academic_year, semester, course, year_level, section, subjects, total_units, issued_date, remarks) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)");
    $pStmt->bind_param("iiissssssiss", $ticket_id, $student_id, $aid, $ay, $sem, $course, $yl, $sec, $subjects_json, $total_units, $issued, $rmk);
    $pStmt->execute(); $pStmt->close();
    $db->query("UPDATE tickets SET status='ready', admin_remarks='Your Enrollment Permit is ready. View and print from your dashboard.' WHERE id=$ticket_id");
    _notifyStudent($db, $ticket_id, "✅ Your Enrollment Permit is ready! View and print from your dashboard.");
    $msg = 'Enrollment Permit issued!';
}

// ── TOR ───────────────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_tor'])) {
    $ticket_id     = intval($_POST['ticket_id']);
    $student_id    = intval($_POST['student_user_id']);
    $tor_semesters = $_POST['tor_semesters'] ?? [];
    $tor_records   = []; $total_units = 0; $total_gp = 0; $total_gu = 0;
    foreach ($tor_semesters as $sem_block) {
        $subs = $sem_block['subjects'] ?? []; $proc = [];
        foreach ($subs as $s) {
            if (empty($s['name'])) continue;
            $g = floatval($s['grade'] ?? 0); $u = intval($s['units'] ?? 3);
            $total_units += $u;
            if ($g > 0) { $total_gp += $g * $u; $total_gu += $u; }
            $proc[] = ['code'=>$s['code']??'','name'=>$s['name'],'units'=>$u,'grade'=>$g,'remarks'=>$g<=3.0?'PASSED':'FAILED'];
        }
        if (!empty($proc)) $tor_records[] = ['semester'=>$sem_block['semester']??'','school_year'=>$sem_block['school_year']??'','subjects'=>$proc];
    }
    $gpa          = $total_gu > 0 ? round($total_gp / $total_gu, 4) : null;
    $records_json = json_encode($tor_records);
    $rmk          = trim($_POST['tor_remarks'] ?? '');
    $aid          = intval($user['id']);

    $db->query("DELETE FROM tor_records WHERE ticket_id=$ticket_id");
    $tStmt = $db->prepare("INSERT INTO tor_records (ticket_id, student_id, admin_id, records, gpa, total_units, remarks) VALUES (?,?,?,?,?,?,?)");
    $tStmt->bind_param("iiisdis", $ticket_id, $student_id, $aid, $records_json, $gpa, $total_units, $rmk);
    $tStmt->execute(); $tStmt->close();
    $db->query("UPDATE tickets SET status='ready', admin_remarks='Your TOR is ready. View from dashboard.' WHERE id=$ticket_id");
    _notifyStudent($db, $ticket_id, "✅ Your Transcript of Records is ready! View and print from your dashboard.");
    $msg = 'TOR submitted!';
}

// ── SOA ───────────────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_soa'])) {
    $ticket_id  = intval($_POST['ticket_id']);
    $student_id = intval($_POST['student_user_id']);
    $ay         = trim($_POST['soa_ay']      ?? '');
    $sem        = trim($_POST['soa_sem']     ?? '');
    $tuition    = floatval($_POST['soa_tuition'] ?? 0);
    $misc       = floatval($_POST['soa_misc']    ?? 0);
    $other      = floatval($_POST['soa_other']   ?? 0);
    $paid       = floatval($_POST['soa_paid']    ?? 0);
    $total      = $tuition + $misc + $other;
    $balance    = max(0, $total - $paid);
    $pay_status = $balance == 0 ? 'paid' : ($paid > 0 ? 'partial' : 'unpaid');
    $fee_items  = $_POST['soa_fees'] ?? [];
    $fee_json   = json_encode($fee_items);
    $rmk        = trim($_POST['soa_remarks'] ?? '');
    $aid        = intval($user['id']);

    $db->query("DELETE FROM soa_records WHERE ticket_id=$ticket_id");
    $sStmt = $db->prepare("INSERT INTO soa_records (ticket_id,student_id,admin_id,academic_year,semester,tuition_fee,misc_fees,other_fees,total_assessment,amount_paid,balance,payment_status,fee_breakdown,remarks) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
    $sStmt->bind_param("iiissddddddsss", $ticket_id, $student_id, $aid, $ay, $sem, $tuition, $misc, $other, $total, $paid, $balance, $pay_status, $fee_json, $rmk);
    $sStmt->execute(); $sStmt->close();
    $db->query("UPDATE tickets SET status='ready', admin_remarks='Your SOA is ready.' WHERE id=$ticket_id");
    _notifyStudent($db, $ticket_id, "✅ Your Statement of Account is ready! View and print from your dashboard.");
    $msg = 'SOA issued!';
}

// ── Study Load ────────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_studyload'])) {
    $ticket_id  = intval($_POST['ticket_id']);
    $student_id = intval($_POST['student_user_id']);
    $ay         = trim($_POST['sl_ay']         ?? '');
    $sem        = trim($_POST['sl_sem']        ?? '');
    $course     = trim($_POST['sl_course']     ?? '');
    $yl         = trim($_POST['sl_year_level'] ?? '');
    $sec        = trim($_POST['sl_section']    ?? '');
    $subs       = $_POST['sl_subjects']        ?? [];
    $subs_json  = json_encode($subs);
    $total_units = 0;
    foreach ($subs as $s) { $total_units += intval($s['units'] ?? 0); }
    $rmk = trim($_POST['sl_remarks'] ?? '');
    $aid = intval($user['id']);

    $db->query("DELETE FROM study_load_records WHERE ticket_id=$ticket_id");
    $slStmt = $db->prepare("INSERT INTO study_load_records (ticket_id,student_id,admin_id,academic_year,semester,course,year_level,section,subjects,total_units,remarks) VALUES (?,?,?,?,?,?,?,?,?,?,?)");
    $slStmt->bind_param("iiissssssis", $ticket_id, $student_id, $aid, $ay, $sem, $course, $yl, $sec, $subs_json, $total_units, $rmk);
    // Note: "iiissssssiss" — 11 params: i,i,i,s,s,s,s,s,s,i,s
    // Recount: ticket_id(i) student_id(i) admin_id(i) ay(s) sem(s) course(s) yl(s) sec(s) subs_json(s) total_units(i) rmk(s) = 11 = "iiissssssis" ... wait
    // Actually: i i i s s s s s s i s = 11 chars = "iiissssss is" — let me recount carefully
    // 1=ticket_id i, 2=student_id i, 3=admin_id i, 4=ay s, 5=sem s, 6=course s, 7=yl s, 8=sec s, 9=subs_json s, 10=total_units i, 11=rmk s => "iiissssssis"
    $slStmt->close();

    // Redo with correct bind_param
    $db->query("DELETE FROM study_load_records WHERE ticket_id=$ticket_id");
    $slStmt2 = $db->prepare("INSERT INTO study_load_records (ticket_id,student_id,admin_id,academic_year,semester,course,year_level,section,subjects,total_units,remarks) VALUES (?,?,?,?,?,?,?,?,?,?,?)");
    $slStmt2->bind_param("iiissssssis", $ticket_id, $student_id, $aid, $ay, $sem, $course, $yl, $sec, $subs_json, $total_units, $rmk);
    $slStmt2->execute(); $slStmt2->close();

    $db->query("UPDATE tickets SET status='ready', admin_remarks='Your Study Load is ready.' WHERE id=$ticket_id");
    _notifyStudent($db, $ticket_id, "✅ Your Study Load is ready! View and print from your dashboard.");
    $msg = 'Study Load issued!';
}

// ── Form 137 ──────────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_form137'])) {
    $ticket_id  = intval($_POST['ticket_id']);
    $student_id = intval($_POST['student_user_id']);
    $lrn        = trim($_POST['f137_lrn']         ?? '');
    $school     = trim($_POST['f137_school']       ?? '');
    $sy         = trim($_POST['f137_sy']           ?? '');
    $grade      = trim($_POST['f137_grade_level']  ?? '');
    $sec        = trim($_POST['f137_section']      ?? '');
    $gen_avg    = floatval($_POST['f137_gen_avg']  ?? 0);
    $conduct    = trim($_POST['f137_conduct']      ?? '');
    $records    = $_POST['f137_records']           ?? [];
    $rec_json   = json_encode($records);
    $rmk        = trim($_POST['f137_remarks']      ?? '');
    $aid        = intval($user['id']);

    $db->query("DELETE FROM form137_records WHERE ticket_id=$ticket_id");
    $fStmt = $db->prepare("INSERT INTO form137_records (ticket_id,student_id,admin_id,lrn,school_name,school_year,grade_level,section,general_average,conduct_grade,records,remarks) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)");
    $fStmt->bind_param("iiisssssdss", $ticket_id, $student_id, $aid, $lrn, $school, $sy, $grade, $sec, $gen_avg, $conduct, $rec_json, $rmk);
    $fStmt->execute(); $fStmt->close();
    $db->query("UPDATE tickets SET status='ready', admin_remarks='Your Form 137 is ready.' WHERE id=$ticket_id");
    _notifyStudent($db, $ticket_id, "✅ Your Form 137 is ready! View from your dashboard.");
    $msg = 'Form 137 submitted!';
}

// ── Form 138 ──────────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_form138'])) {
    $ticket_id  = intval($_POST['ticket_id']);
    $student_id = intval($_POST['student_user_id']);
    $lrn        = trim($_POST['f138_lrn']         ?? '');
    $school     = trim($_POST['f138_school']       ?? '');
    $sy         = trim($_POST['f138_sy']           ?? '');
    $grade      = trim($_POST['f138_grade_level']  ?? '');
    $sec        = trim($_POST['f138_section']      ?? '');
    $gen_avg    = floatval($_POST['f138_gen_avg']  ?? 0);
    $records    = $_POST['f138_records']           ?? [];
    $rec_json   = json_encode($records);
    $rmk        = trim($_POST['f138_remarks']      ?? '');
    $aid        = intval($user['id']);

    $db->query("DELETE FROM form138_records WHERE ticket_id=$ticket_id");
    $fStmt = $db->prepare("INSERT INTO form138_records (ticket_id,student_id,admin_id,lrn,school_name,school_year,grade_level,section,general_average,records,remarks) VALUES (?,?,?,?,?,?,?,?,?,?,?)");
    $fStmt->bind_param("iiisssssdss", $ticket_id, $student_id, $aid, $lrn, $school, $sy, $grade, $sec, $gen_avg, $rec_json, $rmk);
    $fStmt->execute(); $fStmt->close();
    $db->query("UPDATE tickets SET status='ready', admin_remarks='Your Form 138 is ready.' WHERE id=$ticket_id");
    _notifyStudent($db, $ticket_id, "✅ Your Form 138 is ready! View from your dashboard.");
    $msg = 'Form 138 submitted!';
}

// ── COE ───────────────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_coe'])) {
    $ticket_id  = intval($_POST['ticket_id']);
    $student_id = intval($_POST['student_user_id']);
    $ay         = trim($_POST['coe_ay']         ?? '');
    $sem        = trim($_POST['coe_sem']        ?? '');
    $course     = trim($_POST['coe_course']     ?? '');
    $yl         = trim($_POST['coe_year_level'] ?? '');
    $sec        = trim($_POST['coe_section']    ?? '');
    $purpose    = trim($_POST['coe_purpose']    ?? '');
    $rmk        = trim($_POST['coe_remarks']    ?? '');
    $issued     = date('Y-m-d');
    $aid        = intval($user['id']);

    $db->query("DELETE FROM coe_records WHERE ticket_id=$ticket_id");
    $cStmt = $db->prepare("INSERT INTO coe_records (ticket_id,student_id,admin_id,academic_year,semester,course,year_level,section,purpose,issued_date,remarks) VALUES (?,?,?,?,?,?,?,?,?,?,?)");
    $cStmt->bind_param("iiissssssss", $ticket_id, $student_id, $aid, $ay, $sem, $course, $yl, $sec, $purpose, $issued, $rmk);
    $cStmt->execute(); $cStmt->close();
    $db->query("UPDATE tickets SET status='ready', admin_remarks='Your COE is ready.' WHERE id=$ticket_id");
    _notifyStudent($db, $ticket_id, "✅ Your Certificate of Enrollment is ready! View from your dashboard.");
    $msg = 'COE issued!';
}

// ── Good Moral ────────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_good_moral'])) {
    $ticket_id  = intval($_POST['ticket_id']);
    $student_id = intval($_POST['student_user_id']);
    $ay         = trim($_POST['gm_ay']      ?? '');
    $desc       = trim($_POST['gm_desc']    ?? '');
    $purpose    = trim($_POST['gm_purpose'] ?? '');
    $rmk        = trim($_POST['gm_remarks'] ?? '');
    $issued     = date('Y-m-d');
    $aid        = intval($user['id']);

    $db->query("DELETE FROM good_moral_records WHERE ticket_id=$ticket_id");
    $gStmt = $db->prepare("INSERT INTO good_moral_records (ticket_id,student_id,admin_id,academic_year,character_description,purpose,issued_date,remarks) VALUES (?,?,?,?,?,?,?,?)");
    $gStmt->bind_param("iiisssss", $ticket_id, $student_id, $aid, $ay, $desc, $purpose, $issued, $rmk);
    $gStmt->execute(); $gStmt->close();
    $db->query("UPDATE tickets SET status='ready', admin_remarks='Your Good Moral Certificate is ready.' WHERE id=$ticket_id");
    _notifyStudent($db, $ticket_id, "✅ Your Good Moral Certificate is ready! View from your dashboard.");
    $msg = 'Good Moral Certificate issued!';
}

// ── Honorable Dismissal ───────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_honorable'])) {
    $ticket_id = intval($_POST['ticket_id']);
    $student_id = intval($_POST['student_user_id']);
    $ay         = trim($_POST['hd_ay']       ?? '');
    $last_sem   = trim($_POST['hd_last_sem'] ?? '');
    $last_gpa   = floatval($_POST['hd_last_gpa'] ?? 0);
    $units      = intval($_POST['hd_units']  ?? 0);
    $reason     = trim($_POST['hd_reason']   ?? '');
    $rmk        = trim($_POST['hd_remarks']  ?? '');
    $issued     = date('Y-m-d');
    $aid        = intval($user['id']);

    $db->query("DELETE FROM honorable_dismissal_records WHERE ticket_id=$ticket_id");
    $hStmt = $db->prepare("INSERT INTO honorable_dismissal_records (ticket_id,student_id,admin_id,academic_year,last_semester,last_gpa,units_earned,reason,issued_date,remarks) VALUES (?,?,?,?,?,?,?,?,?,?)");
    $hStmt->bind_param("iiissdisss", $ticket_id, $student_id, $aid, $ay, $last_sem, $last_gpa, $units, $reason, $issued, $rmk);
    $hStmt->execute(); $hStmt->close();
    $db->query("UPDATE tickets SET status='ready', admin_remarks='Your Honorable Dismissal is ready.' WHERE id=$ticket_id");
    _notifyStudent($db, $ticket_id, "✅ Your Honorable Dismissal document is ready! View from your dashboard.");
    $msg = 'Honorable Dismissal issued!';
}

// ── Diploma Replacement ───────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_diploma'])) {
    $ticket_id  = intval($_POST['ticket_id']);
    $student_id = intval($_POST['student_user_id']);
    $degree     = trim($_POST['dip_degree']    ?? '');
    $major      = trim($_POST['dip_major']     ?? '');
    $grad_year  = trim($_POST['dip_grad_year'] ?? '');
    $honor      = trim($_POST['dip_honor']     ?? '');
    $reason     = trim($_POST['dip_reason']    ?? '');
    $rmk        = trim($_POST['dip_remarks']   ?? '');
    $issued     = date('Y-m-d');
    $aid        = intval($user['id']);

    $db->query("DELETE FROM diploma_records WHERE ticket_id=$ticket_id");
    $dStmt = $db->prepare("INSERT INTO diploma_records (ticket_id,student_id,admin_id,degree_title,major,graduation_year,latin_honor,reason_for_replacement,issued_date,remarks) VALUES (?,?,?,?,?,?,?,?,?,?)");
    $dStmt->bind_param("iiisssssss", $ticket_id, $student_id, $aid, $degree, $major, $grad_year, $honor, $reason, $issued, $rmk);
    $dStmt->execute(); $dStmt->close();
    $db->query("UPDATE tickets SET status='ready', admin_remarks='Your Diploma Replacement document is ready.' WHERE id=$ticket_id");
    _notifyStudent($db, $ticket_id, "✅ Your Diploma Replacement authorization is ready! View from your dashboard.");
    $msg = 'Diploma Replacement issued!';
}

// ── Other Document ────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_other'])) {
    $ticket_id  = intval($_POST['ticket_id']);
    $student_id = intval($_POST['student_user_id']);
    $title      = trim($_POST['oth_title']   ?? 'Other Document');
    $content    = trim($_POST['oth_content'] ?? '');
    $rmk        = trim($_POST['oth_remarks'] ?? '');
    $issued     = date('Y-m-d');
    $aid        = intval($user['id']);

    $db->query("DELETE FROM other_doc_records WHERE ticket_id=$ticket_id");
    $oStmt = $db->prepare("INSERT INTO other_doc_records (ticket_id,student_id,admin_id,doc_title,content,issued_date,remarks) VALUES (?,?,?,?,?,?,?)");
    $oStmt->bind_param("iiissss", $ticket_id, $student_id, $aid, $title, $content, $issued, $rmk);
    $oStmt->execute(); $oStmt->close();
    $db->query("UPDATE tickets SET status='ready', admin_remarks='Your document is ready.' WHERE id=$ticket_id");
    _notifyStudent($db, $ticket_id, "✅ Your requested document is ready! View from your dashboard.");
    $msg = 'Document issued!';
}

// ── Stats ─────────────────────────────────────────────────────────────────────
$totalTickets  = $db->query("SELECT COUNT(*) c FROM tickets t JOIN users u ON t.user_id=u.id WHERE 1=1 $schoolFilter")->fetch_assoc()['c'];
$pendingCount  = $db->query("SELECT COUNT(*) c FROM tickets t JOIN users u ON t.user_id=u.id WHERE t.status='pending' $schoolFilter")->fetch_assoc()['c'];
$approvedCount = $db->query("SELECT COUNT(*) c FROM tickets t JOIN users u ON t.user_id=u.id WHERE t.status='approved' $schoolFilter")->fetch_assoc()['c'];
$readyCount    = $db->query("SELECT COUNT(*) c FROM tickets t JOIN users u ON t.user_id=u.id WHERE t.status='ready' $schoolFilter")->fetch_assoc()['c'];
$totalUsers    = $db->query("SELECT COUNT(*) c FROM users WHERE role='student' $schoolFilterT")->fetch_assoc()['c'];
$totalTeachers = $db->query("SELECT COUNT(*) c FROM users WHERE role='teacher' $schoolFilterT")->fetch_assoc()['c'];
$unreadMsgs    = $db->query("SELECT COUNT(*) c FROM messages WHERE receiver_id={$user['id']} AND is_read=0")->fetch_assoc()['c'];

// ── Views & Filters ───────────────────────────────────────────────────────────
$view        = $_GET['view']   ?? 'dashboard';
$filter      = $_GET['filter'] ?? 'all';
$search      = trim($_GET['s'] ?? '');
$reqTypeView = $_GET['rtype']  ?? '';

// Students
$students = [];
$student_search = '';
if ($view === 'students') {
    $student_search = trim($_GET['student_search'] ?? '');
    $sw = $student_search ? " AND (u.first_name LIKE '%$student_search%' OR u.last_name LIKE '%$student_search%' OR u.student_id LIKE '%$student_search%' OR u.email LIKE '%$student_search%')" : '';
    $students = $db->query("
        SELECT u.*, (SELECT COUNT(*) FROM tickets WHERE user_id=u.id) AS ticket_count
        FROM users u WHERE u.role='student' $schoolFilterT $sw ORDER BY u.created_at DESC
    ")->fetch_all(MYSQLI_ASSOC);
}

// Teachers
$teachers = [];
if ($view === 'teachers') {
    $teachers = $db->query("
        SELECT u.* FROM users u WHERE u.role='teacher' $schoolFilterT ORDER BY u.created_at DESC
    ")->fetch_all(MYSQLI_ASSOC);
}

// Tickets
$tickets = [];
if ($view === 'tickets') {
    $fw = "WHERE 1=1 $schoolFilter";
    if ($filter !== 'all') $fw .= " AND t.status='$filter'";
    if ($search) $fw .= " AND (t.ticket_number LIKE '%$search%' OR u.first_name LIKE '%$search%' OR u.last_name LIKE '%$search%' OR t.request_type LIKE '%$search%')";
    $tickets = $db->query("
        SELECT t.*, u.first_name, u.last_name, u.student_id AS student_code, u.email, u.course, u.school,
               t2.first_name AS teacher_fname, t2.last_name AS teacher_lname
        FROM tickets t
        JOIN users u ON t.user_id=u.id
        LEFT JOIN users t2 ON t2.id = t.assigned_teacher_id
        $fw ORDER BY t.created_at DESC
    ")->fetch_all(MYSQLI_ASSOC);
}

// All Requests
$reqTypeTickets = [];
$reqTypeCounts  = [];
if ($view === 'all_requests') {
    foreach (REQUEST_TYPES as $rkey => $rlabel) {
        $c = $db->query("SELECT COUNT(*) c FROM tickets t JOIN users u ON t.user_id=u.id WHERE t.request_type='$rkey' $schoolFilter")->fetch_assoc()['c'];
        $reqTypeCounts[$rkey] = $c;
    }
    if ($reqTypeView) {
        $rtEsc    = $db->real_escape_string($reqTypeView);
        $stFilter = $filter !== 'all' ? "AND t.status='$filter'" : '';
        $reqTypeTickets = $db->query("
            SELECT t.*, u.first_name, u.last_name, u.student_id AS student_code, u.email, u.course, u.year_level, u.school,
                   t2.first_name AS teacher_fname, t2.last_name AS teacher_lname
            FROM tickets t
            JOIN users u ON t.user_id=u.id
            LEFT JOIN users t2 ON t2.id = t.assigned_teacher_id
            WHERE t.request_type='$rtEsc' $schoolFilter $stFilter
            ORDER BY t.created_at DESC
        ")->fetch_all(MYSQLI_ASSOC);
    }
}

// Messages
$messages = [];
if ($view === 'messages') {
    $messages = $db->query("
        SELECT m.*,
               s.first_name AS sender_fname, s.last_name AS sender_lname, s.role AS sender_role,
               r.first_name AS recv_fname,   r.last_name AS recv_lname,
               t.ticket_number
        FROM messages m
        JOIN users s ON s.id = m.sender_id
        JOIN users r ON r.id = m.receiver_id
        LEFT JOIN tickets t ON t.id = m.ticket_id
        WHERE m.sender_id={$user['id']} OR m.receiver_id={$user['id']}
        ORDER BY m.created_at DESC
    ")->fetch_all(MYSQLI_ASSOC);
}

// All teachers for this school
$allTeachers = $db->query("SELECT id, first_name, last_name FROM users WHERE role='teacher' $schoolFilterT ORDER BY first_name")->fetch_all(MYSQLI_ASSOC);

$db->close();

$requestLabels = REQUEST_TYPES;

$requestMeta = [
    'grades'     => ['icon'=>'fas fa-star-of-life',       'color'=>'#007aff'],
    'permit'     => ['icon'=>'fas fa-id-badge',            'color'=>'#34c759'],
    'tor'        => ['icon'=>'fas fa-scroll',              'color'=>'#f5a623'],
    'soa'        => ['icon'=>'fas fa-receipt',             'color'=>'#e94560'],
    'study_load' => ['icon'=>'fas fa-calendar-days',       'color'=>'#af52de'],
    'form137'    => ['icon'=>'fas fa-file-lines',          'color'=>'#ff9500'],
    'form138'    => ['icon'=>'fas fa-file-certificate',    'color'=>'#32ade6'],
    'coe'        => ['icon'=>'fas fa-certificate',         'color'=>'#34c759'],
    'good_moral' => ['icon'=>'fas fa-award',               'color'=>'#ff3b30'],
    'honorable'  => ['icon'=>'fas fa-handshake',           'color'=>'#ff9f0a'],
    'diploma'    => ['icon'=>'fas fa-user-graduate',       'color'=>'#5e5ce6'],
    'other'      => ['icon'=>'fas fa-ellipsis',            'color'=>'#8892a4'],
];

function sBadge($s) {
    $map = [
        'pending'  => ['bg'=>'rgba(245,166,35,0.15)',  'color'=>'#f5a623','label'=>'Pending'],
        'approved' => ['bg'=>'rgba(52,199,89,0.15)',   'color'=>'#34c759','label'=>'Approved'],
        'ready'    => ['bg'=>'rgba(0,122,255,0.15)',   'color'=>'#007aff','label'=>'Ready for Pickup'],
        'claimed'  => ['bg'=>'rgba(88,86,214,0.15)',   'color'=>'#5e5ce6','label'=>'Claimed'],
    ];
    $d = $map[$s] ?? $map['pending'];
    return "<span style='background:{$d['bg']};color:{$d['color']};padding:3px 10px;border-radius:50px;font-size:0.72rem;font-weight:700'>{$d['label']}</span>";
}

function gradeFlowBadge($gfs) {
    if (!$gfs) return '';
    $map = [
        'pending_teacher'   => ['bg'=>'rgba(245,166,35,0.15)', 'color'=>'#f5a623','label'=>'Awaiting Teacher'],
        'teacher_submitted' => ['bg'=>'rgba(0,122,255,0.15)',  'color'=>'#007aff','label'=>'Teacher Submitted'],
        'admin_approved'    => ['bg'=>'rgba(52,199,89,0.15)',  'color'=>'#34c759','label'=>'Admin Verified'],
    ];
    $d = $map[$gfs] ?? null;
    if (!$d) return '';
    return "<span style='background:{$d['bg']};color:{$d['color']};padding:2px 8px;border-radius:50px;font-size:0.68rem;font-weight:700;margin-left:4px'>{$d['label']}</span>";
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Registrar Panel — RTS</title>
    <link href="https://fonts.googleapis.com/css2?family=Syne:wght@400;600;700;800&family=DM+Sans:wght@300;400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        :root {
            --primary:#0d1117; --secondary:#161b22; --sidebar:#0f1318;
            --card:#1c2128; --card2:#21262d;
            --accent:#2563eb; --accent2:#3b82f6;
            --emerald:#10b981; --amber:#f59e0b; --rose:#e94560;
            --violet:#7c3aed;
            --white:#e6edf3; --gray:#7d8590;
            --border:rgba(255,255,255,0.06); --hover:rgba(255,255,255,0.04);
        }
        *{margin:0;padding:0;box-sizing:border-box;}
        body{font-family:'DM Sans',sans-serif;background:var(--primary);color:var(--white);display:flex;min-height:100vh;}

        .sidebar{width:252px;flex-shrink:0;background:var(--sidebar);border-right:1px solid var(--border);display:flex;flex-direction:column;position:fixed;top:0;left:0;bottom:0;z-index:50;overflow-y:auto;}
        .sidebar-logo{padding:1.3rem 1.3rem 0.9rem;display:flex;align-items:center;gap:10px;border-bottom:1px solid var(--border);text-decoration:none;}
        .logo-box{width:36px;height:36px;border-radius:10px;background:linear-gradient(135deg,var(--accent),var(--accent2));display:flex;align-items:center;justify-content:center;font-size:0.95rem;flex-shrink:0;}
        .logo-text{font-family:'Syne',sans-serif;font-size:0.93rem;font-weight:800;color:var(--white);}
        .logo-sub{font-size:0.65rem;color:var(--gray);}
        .nav-section{padding:0.8rem 1rem 0.25rem 1.4rem;font-size:0.62rem;text-transform:uppercase;letter-spacing:1.8px;color:var(--gray);font-weight:700;}
        .nav-item{display:flex;align-items:center;gap:9px;padding:0.55rem 0.9rem 0.55rem 1.4rem;margin:1px 0.5rem;border-radius:8px;text-decoration:none;color:var(--gray);font-size:0.83rem;font-weight:500;transition:all 0.2s;border:1px solid transparent;position:relative;}
        .nav-item:hover{background:var(--hover);color:var(--white);}
        .nav-item.active{background:rgba(37,99,235,0.12);color:var(--accent2);border-color:rgba(37,99,235,0.2);}
        .nav-item i{width:17px;text-align:center;font-size:0.86rem;flex-shrink:0;}
        .nav-badge{margin-left:auto;background:var(--rose);color:white;font-size:0.61rem;font-weight:800;padding:2px 7px;border-radius:50px;min-width:18px;text-align:center;}
        .school-badge-sidebar{margin:0.5rem 0.7rem;background:rgba(37,99,235,0.08);border:1px solid rgba(37,99,235,0.15);border-radius:8px;padding:0.5rem 0.75rem;font-size:0.71rem;color:var(--gray);line-height:1.5;}
        .school-badge-sidebar strong{color:var(--accent2);display:block;font-size:0.66rem;text-transform:uppercase;letter-spacing:0.5px;margin-bottom:2px;}

        .main{margin-left:252px;flex:1;display:flex;flex-direction:column;}
        .topbar{height:56px;padding:0 1.8rem;display:flex;align-items:center;justify-content:space-between;background:var(--secondary);border-bottom:1px solid var(--border);position:sticky;top:0;z-index:40;}
        .topbar-title{font-family:'Syne',sans-serif;font-size:1rem;font-weight:700;display:flex;align-items:center;gap:9px;}
        .registrar-chip{background:rgba(37,99,235,0.15);color:var(--accent2);font-size:0.69rem;font-weight:700;padding:3px 9px;border-radius:50px;text-transform:uppercase;letter-spacing:0.5px;}
        .content{flex:1;padding:1.7rem;}

        .stats-row{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:0.9rem;margin-bottom:1.7rem;}
        .stat-card{background:var(--card);border:1px solid var(--border);border-radius:12px;padding:1.1rem 1.3rem;display:flex;align-items:center;justify-content:space-between;transition:border-color 0.2s;}
        .stat-card:hover{border-color:rgba(255,255,255,0.1);}
        .stat-val{font-family:'Syne',sans-serif;font-size:1.8rem;font-weight:800;}
        .stat-lbl{font-size:0.73rem;color:var(--gray);font-weight:500;margin-top:2px;}
        .stat-icon{width:42px;height:42px;border-radius:10px;display:flex;align-items:center;justify-content:center;font-size:1.05rem;flex-shrink:0;}

        .card{background:var(--card);border:1px solid var(--border);border-radius:12px;overflow:hidden;}
        .card-header{padding:1rem 1.4rem;border-bottom:1px solid var(--border);display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:0.7rem;}
        .card-title{font-family:'Syne',sans-serif;font-size:0.93rem;font-weight:700;}
        .search-form{display:flex;gap:0.45rem;}
        .search-input{padding:0.45rem 0.85rem;background:var(--card2);border:1px solid var(--border);border-radius:8px;color:var(--white);font-size:0.81rem;outline:none;width:200px;}
        .search-input:focus{border-color:var(--accent2);}
        .search-btn{padding:0.45rem 0.85rem;background:var(--accent);border:none;border-radius:8px;color:white;cursor:pointer;font-size:0.83rem;}
        .ftab{padding:0.3rem 0.8rem;border-radius:6px;font-size:0.76rem;font-weight:600;text-decoration:none;border:1px solid;transition:all 0.2s;}

        .table-wrap{overflow-x:auto;}
        table{width:100%;border-collapse:collapse;}
        th{padding:0.6rem 0.95rem;text-align:left;font-size:0.7rem;text-transform:uppercase;letter-spacing:0.5px;color:var(--gray);font-weight:700;border-bottom:1px solid var(--border);white-space:nowrap;}
        td{padding:0.72rem 0.95rem;border-bottom:1px solid var(--border);font-size:0.82rem;color:rgba(230,237,243,0.85);vertical-align:middle;}
        tr:last-child td{border-bottom:none;}
        tr:hover td{background:var(--hover);}
        .tnum{font-family:'Syne',sans-serif;font-size:0.73rem;font-weight:700;color:var(--accent2);}
        .avatar{width:30px;height:30px;border-radius:50%;display:inline-flex;align-items:center;justify-content:center;font-family:'Syne',sans-serif;font-weight:800;font-size:0.77rem;color:white;flex-shrink:0;}
        .av-student{background:linear-gradient(135deg,var(--rose),#c73652);}
        .av-teacher{background:linear-gradient(135deg,var(--accent),var(--emerald));}
        .school-chip{display:inline-block;padding:2px 7px;border-radius:50px;background:rgba(245,166,35,0.12);color:#f59e0b;font-size:0.7rem;font-weight:700;}

        .action-btn{padding:0.26rem 0.7rem;border-radius:6px;font-size:0.73rem;font-weight:600;border:none;cursor:pointer;transition:all 0.2s;margin-right:3px;display:inline-flex;align-items:center;gap:4px;}
        .btn-edit{background:rgba(59,130,246,0.15);color:#60a5fa;}.btn-edit:hover{background:rgba(59,130,246,0.28);}
        .btn-danger{background:rgba(239,68,68,0.12);color:#f87171;}.btn-danger:hover{background:rgba(239,68,68,0.25);}
        .btn-assign{background:rgba(16,185,129,0.12);color:#34d399;}.btn-assign:hover{background:rgba(16,185,129,0.25);}
        .btn-msg{background:rgba(124,58,237,0.12);color:#a78bfa;}.btn-msg:hover{background:rgba(124,58,237,0.25);}
        .btn-forward{background:rgba(245,166,35,0.12);color:#f59e0b;}.btn-forward:hover{background:rgba(245,166,35,0.25);}
        .btn-approve{background:rgba(16,185,129,0.15);color:#34d399;}.btn-approve:hover{background:rgba(16,185,129,0.3);}
        .btn-doc{background:rgba(168,85,247,0.12);color:#c084fc;}.btn-doc:hover{background:rgba(168,85,247,0.25);}

        .teacher-chip{display:inline-flex;align-items:center;gap:4px;padding:2px 7px;border-radius:50px;font-size:0.71rem;font-weight:600;background:rgba(16,185,129,0.1);color:#34d399;}

        .alert-s{padding:0.72rem 1rem;border-radius:8px;font-size:0.84rem;margin-bottom:1.1rem;background:rgba(16,185,129,0.1);border:1px solid rgba(16,185,129,0.25);color:#34d399;}

        .modal-overlay{display:none;position:fixed;inset:0;background:rgba(0,0,0,0.82);z-index:1000;align-items:flex-start;justify-content:center;padding:2rem 1rem;overflow-y:auto;}
        .modal-overlay.open{display:flex;}
        .modal{background:var(--secondary);border:1px solid var(--border);border-radius:16px;padding:1.8rem;width:700px;max-width:96vw;max-height:92vh;overflow-y:auto;margin:auto;}
        .modal-lg{width:860px;}
        .modal-sm{width:460px;}
        .modal-title{font-family:'Syne',sans-serif;font-size:1.05rem;font-weight:800;margin-bottom:1.2rem;}
        .modal label{display:block;font-size:0.78rem;font-weight:600;color:rgba(230,237,243,0.6);margin-bottom:0.35rem;}
        .modal input,.modal select,.modal textarea{width:100%;padding:0.65rem 0.95rem;background:rgba(255,255,255,0.04);border:1.5px solid var(--border);border-radius:8px;color:var(--white);font-family:'DM Sans',sans-serif;font-size:0.86rem;outline:none;margin-bottom:0.85rem;-webkit-appearance:none;appearance:none;}
        .modal input:focus,.modal select:focus,.modal textarea:focus{border-color:var(--accent2);}
        .modal select option{background:var(--secondary);}
        .modal-btns{display:flex;gap:0.75rem;justify-content:flex-end;margin-top:0.3rem;}
        .modal-cancel{padding:0.6rem 1.3rem;background:var(--card2);border:1px solid var(--border);border-radius:8px;color:var(--gray);cursor:pointer;font-size:0.85rem;}
        .modal-save{padding:0.6rem 1.3rem;background:linear-gradient(135deg,var(--accent),#1d4ed8);border:none;border-radius:8px;color:white;font-weight:700;font-family:'Syne',sans-serif;cursor:pointer;font-size:0.85rem;}
        .modal-warn{padding:0.6rem 1.3rem;background:linear-gradient(135deg,#f59e0b,#d97706);border:none;border-radius:8px;color:white;font-weight:700;font-family:'Syne',sans-serif;cursor:pointer;font-size:0.85rem;}
        .form-row-2{display:grid;grid-template-columns:1fr 1fr;gap:0.9rem;}
        .fi{margin-bottom:0.8rem;}
        .fi label{display:block;font-size:0.74rem;font-weight:700;color:var(--gray);margin-bottom:0.28rem;text-transform:uppercase;letter-spacing:0.4px;}
        .fi input,.fi select,.fi textarea{width:100%;padding:0.52rem 0.75rem;background:rgba(255,255,255,0.05);border:1px solid var(--border);border-radius:8px;color:var(--white);font-size:0.84rem;font-family:'DM Sans',sans-serif;outline:none;}
        .fi input:focus,.fi select:focus,.fi textarea:focus{border-color:var(--accent2);}
        .fi select option{background:var(--secondary);}
        .modal-grid{display:grid;grid-template-columns:1fr 1fr;gap:0.8rem;}
        .modal-full{grid-column:1/-1;}

        .doc-table-m{width:100%;border-collapse:collapse;margin-bottom:0.7rem;}
        .doc-table-m th{padding:0.4rem 0.48rem;text-align:left;font-size:0.66rem;text-transform:uppercase;color:var(--gray);font-weight:700;border-bottom:1px solid var(--border);}
        .doc-table-m td{padding:0.3rem 0.3rem;border-bottom:1px solid rgba(255,255,255,0.03);}
        .di{width:100%;padding:0.35rem 0.5rem;background:rgba(255,255,255,0.05);border:1px solid var(--border);border-radius:6px;color:var(--white);font-size:0.79rem;font-family:'DM Sans',sans-serif;outline:none;}
        .di:focus{border-color:var(--accent2);}
        .add-row-btn{padding:0.4rem 0.85rem;background:rgba(48,209,88,0.1);border:1px dashed rgba(48,209,88,0.3);border-radius:7px;color:#30d158;font-size:0.79rem;font-weight:600;cursor:pointer;margin-bottom:0.7rem;}
        .add-sem-btn{padding:0.4rem 0.85rem;background:rgba(10,132,255,0.1);border:1px dashed rgba(10,132,255,0.3);border-radius:7px;color:#60a5fa;font-size:0.79rem;font-weight:600;cursor:pointer;margin-bottom:0.7rem;}
        .remove-row{background:none;border:none;color:var(--gray);cursor:pointer;padding:2px 5px;border-radius:4px;font-size:0.79rem;}
        .remove-row:hover{color:#ff3b30;background:rgba(255,59,48,0.1);}
        .sem-block{background:rgba(255,255,255,0.02);border:1px solid var(--border);border-radius:10px;padding:0.8rem;margin-bottom:0.8rem;}
        .soa-totals{background:rgba(37,99,235,0.06);border:1px solid rgba(37,99,235,0.15);border-radius:10px;padding:0.85rem;margin-bottom:0.8rem;}
        .soa-total-row{display:flex;justify-content:space-between;align-items:center;padding:0.3rem 0;border-bottom:1px solid rgba(255,255,255,0.04);font-size:0.83rem;}
        .soa-total-row:last-child{border-bottom:none;font-weight:700;font-size:0.92rem;color:var(--accent2);}

        .msg-card{background:var(--card);border:1px solid var(--border);border-radius:10px;padding:0.9rem 1.1rem;margin-bottom:0.7rem;transition:all 0.2s;cursor:pointer;}
        .msg-card:hover{border-color:rgba(255,255,255,0.1);}
        .msg-card.unread{border-left:3px solid var(--accent2);}
        .msg-body-full{font-size:0.84rem;line-height:1.6;color:rgba(230,237,243,0.85);white-space:pre-wrap;}
        .ticket-ref{display:inline-flex;align-items:center;gap:5px;padding:2px 8px;border-radius:50px;background:rgba(245,166,35,0.1);color:#f5a623;font-size:0.71rem;font-weight:700;}

        .req-type-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(170px,1fr));gap:1rem;margin-bottom:1.5rem;}
        .req-type-card{background:var(--card);border:1px solid var(--border);border-radius:12px;padding:1.3rem 1rem;text-align:center;text-decoration:none;transition:all 0.25s;color:var(--white);position:relative;}
        .req-type-card:hover{transform:translateY(-3px);box-shadow:0 10px 30px rgba(0,0,0,0.3);}
        .req-type-card.active-type{border-color:var(--accent2);background:rgba(37,99,235,0.08);}
        .req-type-icon-lg{font-size:1.7rem;margin-bottom:0.6rem;display:block;}
        .req-type-label-lg{font-size:0.8rem;font-weight:600;line-height:1.3;}
        .req-type-count{position:absolute;top:8px;right:10px;background:var(--rose);color:white;font-size:0.62rem;font-weight:800;padding:2px 6px;border-radius:50px;}

        .info-box{background:rgba(245,166,35,0.07);border:1px solid rgba(245,166,35,0.2);border-radius:8px;padding:0.65rem 1rem;font-size:0.79rem;color:rgba(230,237,243,0.65);margin-bottom:0.9rem;}
        .empty-state{text-align:center;padding:2.5rem;color:var(--gray);}
        .empty-state i{font-size:2.2rem;opacity:0.3;display:block;margin-bottom:0.9rem;}
        .pending-banner{display:flex;align-items:center;gap:12px;background:rgba(245,166,35,0.07);border:1px solid rgba(245,166,35,0.2);border-radius:10px;padding:0.85rem 1.1rem;margin-bottom:1.4rem;font-size:0.83rem;color:rgba(230,237,243,0.8);}
        .pending-banner i{color:#f59e0b;font-size:1.05rem;flex-shrink:0;}
    </style>
</head>
<body>

<div class="sidebar">
    <a href="admin.php" class="sidebar-logo">
        <div class="logo-box"><i class="fas fa-building-columns"></i></div>
        <div>
            <div class="logo-text">Registrar</div>
            <div class="logo-sub">RTS Management Portal</div>
        </div>
    </a>

    <?php if ($adminSchool): ?>
    <div class="school-badge-sidebar">
        <strong><i class="fas fa-building-columns" style="margin-right:4px"></i>Your School</strong>
        <?= htmlspecialchars($adminSchoolLabel) ?>
    </div>
    <?php endif; ?>

    <nav style="flex:1;padding:0.4rem 0">
        <div class="nav-section">Overview</div>
        <a href="admin.php?view=dashboard" class="nav-item <?= $view==='dashboard'?'active':'' ?>">
            <i class="fas fa-gauge-high"></i> Dashboard
        </a>
        <a href="admin.php?view=students" class="nav-item <?= $view==='students'?'active':'' ?>">
            <i class="fas fa-users"></i> Students
            <span style="margin-left:auto;font-size:0.69rem;color:var(--gray)"><?= $totalUsers ?></span>
        </a>
        <a href="admin.php?view=teachers" class="nav-item <?= $view==='teachers'?'active':'' ?>">
            <i class="fas fa-chalkboard-teacher"></i> Teachers
            <span style="margin-left:auto;font-size:0.69rem;color:var(--gray)"><?= $totalTeachers ?></span>
        </a>
        <a href="admin.php?view=messages" class="nav-item <?= $view==='messages'?'active':'' ?>">
            <i class="fas fa-envelope"></i> Messages
            <?php if ($unreadMsgs > 0): ?>
            <span class="nav-badge"><?= $unreadMsgs ?></span>
            <?php endif; ?>
        </a>

        <div class="nav-section" style="margin-top:0.4rem">Request Management</div>
        <a href="admin.php?view=all_requests" class="nav-item <?= $view==='all_requests'?'active':'' ?>">
            <i class="fas fa-layer-group"></i> All Requests
        </a>
        <a href="admin.php?view=tickets&filter=all" class="nav-item <?= ($view==='tickets'&&$filter==='all')?'active':'' ?>">
            <i class="fas fa-ticket"></i> All Tickets
        </a>
        <a href="admin.php?view=tickets&filter=pending" class="nav-item <?= ($view==='tickets'&&$filter==='pending')?'active':'' ?>">
            <i class="fas fa-clock" style="color:#f59e0b"></i> Pending
            <?php if ($pendingCount > 0): ?><span class="nav-badge"><?= $pendingCount ?></span><?php endif; ?>
        </a>
        <a href="admin.php?view=tickets&filter=approved" class="nav-item <?= ($view==='tickets'&&$filter==='approved')?'active':'' ?>">
            <i class="fas fa-check" style="color:#34d399"></i> Approved
        </a>
        <a href="admin.php?view=tickets&filter=ready" class="nav-item <?= ($view==='tickets'&&$filter==='ready')?'active':'' ?>">
            <i class="fas fa-circle-check" style="color:#60a5fa"></i> Ready
        </a>
        <a href="admin.php?view=tickets&filter=claimed" class="nav-item <?= ($view==='tickets'&&$filter==='claimed')?'active':'' ?>">
            <i class="fas fa-check-double" style="color:#a78bfa"></i> Claimed
        </a>

        <div class="nav-section" style="margin-top:0.4rem">Account</div>
        <a href="logout.php" class="nav-item"><i class="fas fa-sign-out-alt" style="color:#f87171"></i> Sign Out</a>
    </nav>
</div>

<div class="main">
    <div class="topbar">
        <div class="topbar-title">
            <i class="fas fa-building-columns" style="color:var(--accent2)"></i>
            Registrar Control Panel
        </div>
        <div style="display:flex;align-items:center;gap:1rem">
            <?php if ($adminSchool): ?>
            <span style="font-size:0.71rem;color:var(--gray);background:var(--card2);padding:3px 9px;border-radius:50px;border:1px solid var(--border)">
                <i class="fas fa-building-columns" style="margin-right:4px;color:#f59e0b"></i>
                <?= htmlspecialchars(SCHOOLS[$adminSchool]['prefix'] ?? $adminSchool) ?>
            </span>
            <?php endif; ?>
            <span class="registrar-chip"><i class="fas fa-stamp" style="margin-right:4px"></i>Registrar</span>
            <span style="font-size:0.81rem;color:var(--gray)"><?= htmlspecialchars($user['name']) ?></span>
        </div>
    </div>

    <div class="content">
        <?php if ($msg): ?>
        <div class="alert-s"><i class="fas fa-circle-check" style="margin-right:8px"></i><?= htmlspecialchars($msg) ?></div>
        <?php endif; ?>

        <?php /* ════════════ DASHBOARD ════════════ */ if ($view === 'dashboard'): ?>

        <div style="margin-bottom:1.8rem">
            <h1 style="font-family:'Syne',sans-serif;font-size:1.5rem;font-weight:800">
                Welcome, Registrar <?= htmlspecialchars(explode(' ', $user['name'])[0]) ?>! 📋
            </h1>
            <p style="color:var(--gray);margin-top:4px;font-size:0.88rem">
                <?= $adminSchool ? htmlspecialchars($adminSchoolLabel) : 'System Overview' ?>
            </p>
        </div>

        <?php if ($pendingCount > 0): ?>
        <div class="pending-banner">
            <i class="fas fa-triangle-exclamation"></i>
            <div>You have <strong style="color:#f59e0b"><?= $pendingCount ?> pending request<?= $pendingCount > 1 ? 's' : '' ?></strong> waiting for action.
            <a href="admin.php?view=tickets&filter=pending" style="color:#f59e0b;margin-left:8px;font-weight:700">Review now →</a></div>
        </div>
        <?php endif; ?>

        <div class="stats-row">
            <?php
            $sc = [
                ['Students',$totalUsers,'rgba(16,185,129,0.12)','fas fa-users','#34d399'],
                ['Teachers',$totalTeachers,'rgba(59,130,246,0.12)','fas fa-chalkboard-teacher','#60a5fa'],
                ['Total Tickets',$totalTickets,'rgba(233,69,96,0.12)','fas fa-ticket','#f87171'],
                ['Pending',$pendingCount,'rgba(245,158,11,0.12)','fas fa-clock','#f59e0b'],
                ['Approved',$approvedCount,'rgba(16,185,129,0.12)','fas fa-check','#34d399'],
                ['Ready',$readyCount,'rgba(59,130,246,0.12)','fas fa-circle-check','#60a5fa'],
            ];
            foreach ($sc as [$l,$v,$bg,$icon,$c]): ?>
            <div class="stat-card">
                <div><div class="stat-val"><?= $v ?></div><div class="stat-lbl"><?= $l ?></div></div>
                <div class="stat-icon" style="background:<?= $bg ?>"><i class="<?= $icon ?>" style="color:<?= $c ?>"></i></div>
            </div>
            <?php endforeach; ?>
        </div>

        <div class="card">
            <div class="card-header">
                <span class="card-title"><i class="fas fa-history" style="margin-right:8px;color:var(--accent2)"></i>Recent Tickets</span>
                <a href="admin.php?view=tickets" style="font-size:0.79rem;color:var(--accent2);text-decoration:none">View All →</a>
            </div>
            <div class="table-wrap">
                <?php
                $db2 = getDB();
                $recentTickets = $db2->query("
                    SELECT t.*, u.first_name, u.last_name, u.student_id AS student_code, u.school,
                           t2.first_name AS teacher_fname, t2.last_name AS teacher_lname
                    FROM tickets t JOIN users u ON t.user_id=u.id
                    LEFT JOIN users t2 ON t2.id = t.assigned_teacher_id
                    WHERE 1=1 $schoolFilter
                    ORDER BY t.created_at DESC LIMIT 8
                ")->fetch_all(MYSQLI_ASSOC);
                $db2->close();
                ?>
                <?php if (empty($recentTickets)): ?>
                <div class="empty-state"><i class="fas fa-inbox"></i><p>No tickets yet.</p></div>
                <?php else: ?>
                <table>
                    <thead><tr><th>Ticket #</th><th>Student</th><th>Request</th><th>Assigned</th><th>Date</th><th>Status</th><th>Action</th></tr></thead>
                    <tbody>
                        <?php foreach ($recentTickets as $t): ?>
                        <tr>
                            <td><span class="tnum"><?= htmlspecialchars($t['ticket_number']) ?></span></td>
                            <td>
                                <div style="font-weight:600;font-size:0.84rem"><?= htmlspecialchars($t['first_name'].' '.$t['last_name']) ?></div>
                                <div style="font-size:0.73rem;color:var(--gray)"><?= htmlspecialchars($t['student_code']) ?></div>
                            </td>
                            <td style="font-size:0.81rem"><?= htmlspecialchars($requestLabels[$t['request_type']]??$t['request_type']) ?></td>
                            <td>
                                <?php if ($t['assigned_teacher_id'] && $t['teacher_fname']): ?>
                                <span class="teacher-chip"><i class="fas fa-chalkboard-teacher"></i><?= htmlspecialchars($t['teacher_fname'].' '.$t['teacher_lname']) ?></span>
                                <?php elseif ($t['request_type']==='grades'): ?>
                                <span style="color:var(--gray);font-size:0.77rem">Not forwarded</span>
                                <?php else: ?>
                                <span style="color:var(--gray);font-size:0.77rem">Admin</span>
                                <?php endif; ?>
                            </td>
                            <td style="font-size:0.78rem;color:var(--gray)"><?= date('M d, Y', strtotime($t['created_at'])) ?></td>
                            <td><?= sBadge($t['status']) ?><?= gradeFlowBadge($t['grade_flow_status']??null) ?></td>
                            <td>
                                <button class="action-btn btn-edit" onclick="openStatusModal(<?= $t['id'] ?>,'<?= $t['ticket_number'] ?>','<?= $t['status'] ?>','<?= addslashes($t['admin_remarks']??'') ?>')">
                                    <i class="fas fa-pen"></i>
                                </button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <?php endif; ?>
            </div>
        </div>

        <?php /* ════════════ STUDENTS ════════════ */ elseif ($view === 'students'): ?>
        <div style="margin-bottom:1.5rem">
            <h1 style="font-family:'Syne',sans-serif;font-size:1.45rem;font-weight:800">Registered Students</h1>
        </div>
        <div class="card">
            <div class="card-header">
                <span class="card-title"><i class="fas fa-users" style="margin-right:8px;color:var(--accent2)"></i>Student Directory <span style="font-size:0.77rem;font-weight:400;color:var(--gray)">(<?= count($students) ?>)</span></span>
                <form class="search-form" method="GET">
                    <input type="hidden" name="view" value="students">
                    <input type="text" name="student_search" class="search-input" placeholder="Search name, ID, email…" value="<?= htmlspecialchars($student_search) ?>">
                    <button type="submit" class="search-btn"><i class="fas fa-search"></i></button>
                </form>
            </div>
            <div class="table-wrap">
                <?php if (empty($students)): ?>
                <div class="empty-state"><i class="fas fa-users-slash"></i><p>No students yet.</p></div>
                <?php else: ?>
                <table>
                    <thead><tr><th>#</th><th>Student</th><th>ID</th><th>Email</th><th>School</th><th>Course</th><th>Year</th><th>Tickets</th><th>Since</th></tr></thead>
                    <tbody>
                        <?php foreach ($students as $i => $s): ?>
                        <tr>
                            <td style="color:var(--gray);font-size:0.77rem"><?= $i+1 ?></td>
                            <td>
                                <div style="display:flex;align-items:center;gap:9px">
                                    <div class="avatar av-student"><?= strtoupper(substr($s['first_name'],0,1)) ?></div>
                                    <div style="font-weight:600;font-size:0.84rem"><?= htmlspecialchars($s['first_name'].' '.$s['last_name']) ?></div>
                                </div>
                            </td>
                            <td><span class="tnum"><?= htmlspecialchars($s['student_id']) ?></span></td>
                            <td style="color:var(--gray);font-size:0.81rem"><?= htmlspecialchars($s['email']) ?></td>
                            <td><span class="school-chip"><?= htmlspecialchars($s['school']??'—') ?></span></td>
                            <td style="font-size:0.81rem"><?= htmlspecialchars($s['course']??'—') ?></td>
                            <td style="font-size:0.82rem"><?= htmlspecialchars($s['year_level']??'—') ?></td>
                            <td><span style="font-family:'Syne',sans-serif;font-weight:700;color:#60a5fa"><?= $s['ticket_count'] ?></span></td>
                            <td style="color:var(--gray);font-size:0.78rem"><?= date('M d, Y', strtotime($s['created_at'])) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <?php endif; ?>
            </div>
        </div>

        <?php /* ════════════ TEACHERS ════════════ */ elseif ($view === 'teachers'): ?>
        <div style="margin-bottom:1.4rem;display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:1rem">
            <div>
                <h1 style="font-family:'Syne',sans-serif;font-size:1.45rem;font-weight:800">Teacher Management</h1>
                <p style="color:var(--gray);margin-top:4px;font-size:0.88rem">Teachers are assigned to <strong style="color:#34d399">Grade Report</strong> requests only.</p>
            </div>
            <button class="action-btn btn-edit" style="padding:0.52rem 1.1rem;font-size:0.83rem"
                    onclick="document.getElementById('addTeacherModal').classList.add('open')">
                <i class="fas fa-plus"></i> Add Teacher
            </button>
        </div>
        <div class="info-box">
            <i class="fas fa-info-circle" style="color:#f59e0b;margin-right:6px"></i>
            Teachers only handle <strong style="color:#f59e0b">Grade Report</strong> requests. All other request types are handled directly by the Registrar (Admin).
        </div>
        <div class="card">
            <div class="card-header">
                <span class="card-title"><i class="fas fa-chalkboard-teacher" style="margin-right:8px;color:var(--accent2)"></i>Faculty Accounts <span style="font-size:0.77rem;font-weight:400;color:var(--gray)">(<?= count($teachers) ?>)</span></span>
            </div>
            <div class="table-wrap">
                <?php if (empty($teachers)): ?>
                <div class="empty-state"><i class="fas fa-chalkboard"></i><p>No teachers yet.</p></div>
                <?php else: ?>
                <table>
                    <thead><tr><th>#</th><th>Teacher</th><th>Email</th><th>School</th><th>Handles</th><th>Actions</th></tr></thead>
                    <tbody>
                        <?php foreach ($teachers as $i => $t): ?>
                        <tr>
                            <td style="color:var(--gray);font-size:0.77rem"><?= $i+1 ?></td>
                            <td>
                                <div style="display:flex;align-items:center;gap:9px">
                                    <div class="avatar av-teacher"><?= strtoupper(substr($t['first_name'],0,1)) ?></div>
                                    <div>
                                        <div style="font-weight:600;font-size:0.84rem"><?= htmlspecialchars($t['first_name'].' '.$t['last_name']) ?></div>
                                        <div style="font-size:0.71rem;color:var(--gray)"><?= htmlspecialchars($t['student_id']) ?></div>
                                    </div>
                                </div>
                            </td>
                            <td style="color:var(--gray);font-size:0.81rem"><?= htmlspecialchars($t['email']) ?></td>
                            <td><span class="school-chip"><?= htmlspecialchars(SCHOOLS[$t['school']]['name'] ?? ($t['school']??'—')) ?></span></td>
                            <td><span class="teacher-chip"><i class="fas fa-star-of-life"></i>Grade Reports</span></td>
                            <td>
                                <button class="action-btn btn-msg" onclick="openMsgModal(<?= $t['id'] ?>,'<?= htmlspecialchars(addslashes($t['first_name'].' '.$t['last_name'])) ?>',0)">
                                    <i class="fas fa-envelope"></i> Message
                                </button>
                                <button class="action-btn btn-danger" onclick="deleteTeacher(<?= $t['id'] ?>,'<?= htmlspecialchars(addslashes($t['first_name'].' '.$t['last_name'])) ?>')">
                                    <i class="fas fa-trash"></i>
                                </button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <?php endif; ?>
            </div>
        </div>

        <?php /* ════════════ ALL REQUESTS ════════════ */ elseif ($view === 'all_requests'): ?>
        <div style="margin-bottom:1.5rem">
            <h1 style="font-family:'Syne',sans-serif;font-size:1.45rem;font-weight:800">All Requests</h1>
            <p style="color:var(--gray);margin-top:4px;font-size:0.88rem">Select a request type to view and process tickets.</p>
        </div>

        <div class="req-type-grid">
            <?php foreach ($requestLabels as $rkey => $rlabel):
                $rmeta   = $requestMeta[$rkey] ?? ['icon'=>'fas fa-file','color'=>'#888'];
                $cnt     = $reqTypeCounts[$rkey] ?? 0;
                $isActive = ($reqTypeView === $rkey);
            ?>
            <a href="admin.php?view=all_requests&rtype=<?= $rkey ?>" class="req-type-card <?= $isActive ? 'active-type' : '' ?>"
               style="<?= $isActive ? "border-color:{$rmeta['color']};background:rgba(0,0,0,0.2)" : '' ?>">
                <?php if ($cnt > 0): ?><span class="req-type-count"><?= $cnt ?></span><?php endif; ?>
                <i class="<?= $rmeta['icon'] ?> req-type-icon-lg" style="color:<?= $rmeta['color'] ?>"></i>
                <div class="req-type-label-lg"><?= $rlabel ?></div>
            </a>
            <?php endforeach; ?>
        </div>

        <?php if ($reqTypeView): ?>
        <div class="card">
            <div class="card-header">
                <?php $selMeta = $requestMeta[$reqTypeView] ?? ['icon'=>'fas fa-file','color'=>'#888']; ?>
                <span class="card-title">
                    <i class="<?= $selMeta['icon'] ?>" style="margin-right:8px;color:<?= $selMeta['color'] ?>"></i>
                    <?= htmlspecialchars($requestLabels[$reqTypeView] ?? $reqTypeView) ?> Requests
                </span>
                <div style="display:flex;gap:0.45rem;flex-wrap:wrap">
                    <?php
                    $ftabs = ['all'=>'All','pending'=>'Pending','approved'=>'Approved','ready'=>'Ready','claimed'=>'Claimed'];
                    $ftc   = ['all'=>'#7d8590','pending'=>'#f59e0b','approved'=>'#34d399','ready'=>'#60a5fa','claimed'=>'#a78bfa'];
                    foreach ($ftabs as $fk=>$fl) {
                        $act = ($filter===$fk); $c = $ftc[$fk];
                        $st  = $act ? "background:rgba(0,0,0,0.2);color:$c;border-color:$c" : "background:transparent;color:var(--gray);border-color:var(--border)";
                        echo "<a href='admin.php?view=all_requests&rtype=$reqTypeView&filter=$fk' class='ftab' style='$st'>$fl</a>";
                    }
                    ?>
                </div>
            </div>
            <div class="table-wrap">
                <?php if (empty($reqTypeTickets)): ?>
                <div class="empty-state"><i class="fas fa-inbox"></i><p>No <?= htmlspecialchars($requestLabels[$reqTypeView]??$reqTypeView) ?> requests found.</p></div>
                <?php else: ?>
                <table>
                    <thead>
                        <tr>
                            <th>Ticket #</th><th>Student</th><th>Sem / SY</th><th>Date</th><th>Status</th>
                            <?php if ($reqTypeView === 'grades'): ?><th>Grade Flow</th><?php endif; ?>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($reqTypeTickets as $t):
                            $tid    = $t['id'];
                            $tnum   = $t['ticket_number'];
                            $suid   = $t['user_id'];
                            $sname  = addslashes($t['first_name'].' '.$t['last_name']);
                            $sem    = $t['semester']   ?? '';
                            $sy     = $t['school_year']?? '';
                            $gfs    = $t['grade_flow_status'] ?? null;
                            $course = addslashes($t['course']     ?? '');
                            $yl     = addslashes($t['year_level'] ?? '');
                        ?>
                        <tr>
                            <td><span class="tnum"><?= htmlspecialchars($tnum) ?></span></td>
                            <td>
                                <div style="font-weight:600;font-size:0.84rem"><?= htmlspecialchars($t['first_name'].' '.$t['last_name']) ?></div>
                                <div style="font-size:0.72rem;color:var(--gray)"><?= htmlspecialchars($t['student_code']) ?> · <?= htmlspecialchars($t['course']??'') ?></div>
                                <?php if ($t['year_level']): ?><div style="font-size:0.71rem;color:var(--accent2)"><?= htmlspecialchars($t['year_level']) ?></div><?php endif; ?>
                            </td>
                            <td style="font-size:0.78rem;color:var(--gray)"><?= htmlspecialchars($sem.' / '.$sy) ?></td>
                            <td style="font-size:0.78rem;color:var(--gray)"><?= date('M d, Y', strtotime($t['created_at'])) ?></td>
                            <td><?= sBadge($t['status']) ?></td>
                            <?php if ($reqTypeView === 'grades'): ?>
                            <td><?= $gfs ? gradeFlowBadge($gfs) : '<span style="color:var(--gray);font-size:0.77rem">—</span>' ?></td>
                            <?php endif; ?>
                            <td>
                                <?php if ($reqTypeView === 'grades'): ?>
                                    <?php if (!$gfs || $gfs === ''): ?>
                                    <button class="action-btn btn-forward" onclick="openForwardModal(<?= $tid ?>,'<?= $tnum ?>','<?= $sname ?>')">
                                        <i class="fas fa-forward"></i> Forward to Teacher
                                    </button>
                                    <?php elseif ($gfs === 'pending_teacher'): ?>
                                    <span style="font-size:0.78rem;color:#f59e0b"><i class="fas fa-clock"></i> Waiting for teacher</span>
                                    <?php elseif ($gfs === 'teacher_submitted'): ?>
                                    <button class="action-btn btn-approve" onclick="openApproveGradesModal(<?= $tid ?>,'<?= $tnum ?>','<?= $sname ?>')">
                                        <i class="fas fa-check-double"></i> Approve & Send
                                    </button>
                                    <?php elseif ($gfs === 'admin_approved'): ?>
                                    <span style="font-size:0.78rem;color:#34d399"><i class="fas fa-circle-check"></i> Sent to student</span>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <?php if ($t['status'] !== 'ready' && $t['status'] !== 'claimed'): ?>
                                    <?php
                                    $docBtnFn = '';
                                    switch($reqTypeView) {
                                        case 'permit':    $docBtnFn = "openPermitModal($tid,'$tnum','$sname',$suid,'$sem','$sy','$course','$yl')"; break;
                                        case 'tor':       $docBtnFn = "openTorModal($tid,'$tnum','$sname',$suid)"; break;
                                        case 'soa':       $docBtnFn = "openSoaModal($tid,'$tnum','$sname',$suid,'$sem','$sy')"; break;
                                        case 'study_load':$docBtnFn = "openStudyLoadModal($tid,'$tnum','$sname',$suid,'$sem','$sy','$course','$yl')"; break;
                                        case 'form137':   $docBtnFn = "openForm137Modal($tid,'$tnum','$sname',$suid,'$sy')"; break;
                                        case 'form138':   $docBtnFn = "openForm138Modal($tid,'$tnum','$sname',$suid,'$sy')"; break;
                                        case 'coe':       $docBtnFn = "openCoeModal($tid,'$tnum','$sname',$suid,'$sem','$sy','$course','$yl')"; break;
                                        case 'good_moral':$docBtnFn = "openGoodMoralModal($tid,'$tnum','$sname',$suid)"; break;
                                        case 'honorable': $docBtnFn = "openHonorableModal($tid,'$tnum','$sname',$suid,'$sy')"; break;
                                        case 'diploma':   $docBtnFn = "openDiplomaModal($tid,'$tnum','$sname',$suid)"; break;
                                        case 'other':     $docBtnFn = "openOtherModal($tid,'$tnum','$sname',$suid)"; break;
                                    }
                                    ?>
                                    <?php if ($docBtnFn): ?>
                                    <button class="action-btn btn-doc" onclick="<?= $docBtnFn ?>">
                                        <i class="fas fa-file-pen"></i> Issue
                                    </button>
                                    <?php endif; ?>
                                    <?php else: ?>
                                    <span style="font-size:0.77rem;color:#34d399"><i class="fas fa-check"></i> Issued</span>
                                    <?php endif; ?>
                                <?php endif; ?>
                                <button class="action-btn btn-edit" onclick="openStatusModal(<?= $tid ?>,'<?= $tnum ?>','<?= $t['status'] ?>','<?= addslashes($t['admin_remarks']??'') ?>')">
                                    <i class="fas fa-pen"></i>
                                </button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>

        <?php /* ════════════ MESSAGES ════════════ */ elseif ($view === 'messages'): ?>
        <div style="margin-bottom:1.4rem;display:flex;align-items:center;justify-content:space-between">
            <h1 style="font-family:'Syne',sans-serif;font-size:1.45rem;font-weight:800">Messages</h1>
            <button class="action-btn btn-edit" style="padding:0.52rem 1.1rem;font-size:0.83rem" onclick="openMsgModal(0,'',0)">
                <i class="fas fa-pen-to-square"></i> Compose
            </button>
        </div>
        <?php if (empty($messages)): ?>
        <div class="empty-state" style="border:1px solid var(--border);border-radius:12px"><i class="fas fa-inbox"></i><p>No messages.</p></div>
        <?php else: ?>
        <?php foreach ($messages as $m):
            $isUnread   = !$m['is_read'] && $m['receiver_id'] == $user['id'];
            $isSentByMe = $m['sender_id'] == $user['id'];
            $otherName  = $isSentByMe ? ($m['recv_fname'].' '.$m['recv_lname']) : ($m['sender_fname'].' '.$m['sender_lname']);
        ?>
        <div class="msg-card <?= $isUnread ? 'unread' : '' ?>"
             onclick="openReadMsgModal(<?= $m['id'] ?>,'<?= addslashes($otherName) ?>','<?= addslashes($m['subject']??'') ?>',`<?= addslashes($m['body']) ?>`, '<?= $m['ticket_number']??'' ?>', '<?= date('M d, Y g:i A', strtotime($m['created_at'])) ?>', <?= $isUnread ? 'true' : 'false' ?>)">
            <div style="display:flex;justify-content:space-between;align-items:center">
                <div style="font-weight:600;font-size:0.84rem">
                    <?= $isSentByMe ? '→ ' : '' ?><?= htmlspecialchars($otherName) ?>
                    <?php if ($isUnread): ?><span style="display:inline-block;width:7px;height:7px;border-radius:50%;background:var(--accent2);margin-left:6px;vertical-align:middle"></span><?php endif; ?>
                </div>
                <div style="font-size:0.71rem;color:var(--gray)"><?= date('M d, Y g:i A', strtotime($m['created_at'])) ?></div>
            </div>
            <div style="font-size:0.81rem;color:var(--gray);margin-top:2px"><?= htmlspecialchars($m['subject'] ?? '(no subject)') ?></div>
            <div style="font-size:0.77rem;color:var(--gray);margin-top:4px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?= htmlspecialchars($m['body']) ?></div>
        </div>
        <?php endforeach; ?>
        <?php endif; ?>

        <?php /* ════════════ TICKETS ════════════ */ elseif ($view === 'tickets'): ?>
        <div style="margin-bottom:1.5rem">
            <h1 style="font-family:'Syne',sans-serif;font-size:1.45rem;font-weight:800">Ticket Management</h1>
        </div>
        <div class="card">
            <div class="card-header">
                <span class="card-title"><i class="fas fa-ticket" style="margin-right:8px;color:var(--accent2)"></i>
                    <?php $vl=['all'=>'All Tickets','pending'=>'Pending','approved'=>'Approved','ready'=>'Ready','claimed'=>'Claimed']; echo $vl[$filter]??'Tickets'; ?>
                </span>
                <form class="search-form" method="GET">
                    <input type="hidden" name="view" value="tickets">
                    <input type="hidden" name="filter" value="<?= htmlspecialchars($filter) ?>">
                    <input type="text" name="s" class="search-input" placeholder="Search tickets…" value="<?= htmlspecialchars($search) ?>">
                    <button type="submit" class="search-btn"><i class="fas fa-search"></i></button>
                </form>
            </div>
            <div style="padding:0.75rem 1.4rem;border-bottom:1px solid var(--border);display:flex;gap:0.45rem;flex-wrap:wrap">
                <?php
                $ftabs=['all'=>'All','pending'=>'Pending','approved'=>'Approved','ready'=>'Ready','claimed'=>'Claimed'];
                $ftc  =['all'=>'#7d8590','pending'=>'#f59e0b','approved'=>'#34d399','ready'=>'#60a5fa','claimed'=>'#a78bfa'];
                foreach ($ftabs as $fk=>$fl) {
                    $act=($filter===$fk); $c=$ftc[$fk];
                    $st=$act?"background:rgba(0,0,0,0.2);color:$c;border-color:$c":"background:transparent;color:var(--gray);border-color:var(--border)";
                    echo "<a href='admin.php?view=tickets&filter=$fk' class='ftab' style='$st'>$fl</a>";
                }
                ?>
            </div>
            <div class="table-wrap">
                <?php if (empty($tickets)): ?>
                <div class="empty-state"><i class="fas fa-inbox"></i><p>No tickets found.</p></div>
                <?php else: ?>
                <table>
                    <thead><tr><th>Ticket #</th><th>Student</th><th>School</th><th>Request</th><th>Assigned</th><th>Copies</th><th>Date</th><th>Status</th><th>Action</th></tr></thead>
                    <tbody>
                        <?php foreach ($tickets as $t): ?>
                        <tr>
                            <td><span class="tnum"><?= htmlspecialchars($t['ticket_number']) ?></span></td>
                            <td>
                                <div style="font-weight:600;font-size:0.84rem"><?= htmlspecialchars($t['first_name'].' '.$t['last_name']) ?></div>
                                <div style="font-size:0.73rem;color:var(--gray)"><?= htmlspecialchars($t['student_code']) ?></div>
                            </td>
                            <td><span class="school-chip"><?= htmlspecialchars($t['school']??'—') ?></span></td>
                            <td style="font-size:0.81rem"><?= htmlspecialchars($requestLabels[$t['request_type']]??$t['request_type']) ?></td>
                            <td>
                                <?php if ($t['assigned_teacher_id'] && $t['teacher_fname']): ?>
                                <span class="teacher-chip"><i class="fas fa-chalkboard-teacher"></i><?= htmlspecialchars($t['teacher_fname'].' '.$t['teacher_lname']) ?></span>
                                <?php elseif ($t['request_type']==='grades'): ?>
                                <span style="color:var(--gray);font-size:0.77rem">Not forwarded</span>
                                <?php else: ?>
                                <span style="color:var(--gray);font-size:0.77rem">Admin</span>
                                <?php endif; ?>
                            </td>
                            <td style="font-size:0.82rem"><?= $t['copies'] ?></td>
                            <td style="font-size:0.78rem;color:var(--gray)"><?= date('M d, Y', strtotime($t['created_at'])) ?></td>
                            <td><?= sBadge($t['status']) ?><?= gradeFlowBadge($t['grade_flow_status']??null) ?></td>
                            <td>
                                <button class="action-btn btn-edit" onclick="openStatusModal(<?= $t['id'] ?>,'<?= $t['ticket_number'] ?>','<?= $t['status'] ?>','<?= addslashes($t['admin_remarks']??'') ?>')">
                                    <i class="fas fa-pen"></i> Update
                                </button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- ══ STATUS MODAL ══════════════════════════════════════════════════════════ -->
<div class="modal-overlay" id="statusModalOverlay">
    <div class="modal modal-sm">
        <div class="modal-title"><i class="fas fa-pen" style="margin-right:8px;color:var(--accent2)"></i>Update Ticket Status</div>
        <form method="POST">
            <input type="hidden" name="update_status" value="1">
            <input type="hidden" name="ticket_id" id="statusTicketId">
            <div style="margin-bottom:1rem">
                <div style="font-size:0.78rem;color:var(--gray)">Ticket Number</div>
                <div id="statusTicketNum" style="font-family:'Syne',sans-serif;font-weight:700;color:var(--accent2);font-size:0.98rem;margin-top:2px"></div>
            </div>
            <label>Status *</label>
            <select name="status" id="statusSelect">
                <option value="approved">Approved</option>
                <option value="ready">Ready for Pickup</option>
                <option value="claimed">Claimed</option>
            </select>
            <label>Admin Remarks</label>
            <textarea name="remarks" id="statusRemarks" rows="3" placeholder="Add remarks for the student…"></textarea>
            <div class="modal-btns">
                <button type="button" class="modal-cancel" onclick="closeModal('statusModalOverlay')">Cancel</button>
                <button type="submit" class="modal-save"><i class="fas fa-check" style="margin-right:6px"></i>Save</button>
            </div>
        </form>
    </div>
</div>

<!-- ══ FORWARD TO TEACHER MODAL ════════════════════════════════════════════ -->
<div class="modal-overlay" id="forwardModal">
    <div class="modal modal-sm">
        <div class="modal-title"><i class="fas fa-forward" style="margin-right:8px;color:#f59e0b"></i>Forward Grade Request to Teacher</div>
        <div id="forwardModalSub" style="font-size:0.81rem;color:var(--gray);margin-bottom:1.2rem"></div>
        <form method="POST">
            <input type="hidden" name="forward_to_teacher" value="1">
            <input type="hidden" name="ticket_id" id="forwardTicketId">
            <label>Select Teacher *</label>
            <select name="teacher_id" required>
                <option value="">— Choose a teacher —</option>
                <?php foreach ($allTeachers as $t): ?>
                <option value="<?= $t['id'] ?>"><?= htmlspecialchars($t['first_name'].' '.$t['last_name']) ?></option>
                <?php endforeach; ?>
            </select>
            <div class="info-box"><i class="fas fa-info-circle" style="color:#f59e0b;margin-right:6px"></i>The teacher will be notified and asked to submit the student's grades.</div>
            <div class="modal-btns">
                <button type="button" class="modal-cancel" onclick="closeModal('forwardModal')">Cancel</button>
                <button type="submit" class="modal-warn"><i class="fas fa-forward" style="margin-right:6px"></i>Forward</button>
            </div>
        </form>
    </div>
</div>

<!-- ══ APPROVE GRADES MODAL ════════════════════════════════════════════════ -->
<div class="modal-overlay" id="approveGradesModal">
    <div class="modal modal-sm">
        <div class="modal-title"><i class="fas fa-check-double" style="margin-right:8px;color:#34d399"></i>Approve & Send Grades to Student</div>
        <div id="approveGradesModalSub" style="font-size:0.81rem;color:var(--gray);margin-bottom:0.8rem"></div>
        <div style="background:rgba(16,185,129,0.07);border:1px solid rgba(16,185,129,0.2);border-radius:8px;padding:0.75rem 1rem;font-size:0.82rem;color:rgba(230,237,243,0.75);margin-bottom:1.2rem">
            <i class="fas fa-info-circle" style="color:#34d399;margin-right:6px"></i>
            The teacher has submitted the grades. By approving, the student will be notified that their grade report is ready.
        </div>
        <form method="POST">
            <input type="hidden" name="approve_grades" value="1">
            <input type="hidden" name="ticket_id" id="approveGradesTicketId">
            <div class="modal-btns">
                <button type="button" class="modal-cancel" onclick="closeModal('approveGradesModal')">Cancel</button>
                <button type="submit" class="modal-save"><i class="fas fa-paper-plane" style="margin-right:6px"></i>Approve & Send to Student</button>
            </div>
        </form>
    </div>
</div>

<!-- ══ ADD TEACHER MODAL ════════════════════════════════════════════════════ -->
<div class="modal-overlay" id="addTeacherModal">
    <div class="modal">
        <div class="modal-title"><i class="fas fa-user-plus" style="margin-right:8px;color:var(--emerald)"></i>Add Teacher Account</div>
        <div class="info-box"><i class="fas fa-info-circle" style="color:#f59e0b;margin-right:6px"></i>Teacher will be assigned to <strong style="color:#f59e0b"><?= htmlspecialchars($adminSchoolLabel) ?></strong> and handles <strong>Grade Reports only</strong>.</div>
        <form method="POST">
            <input type="hidden" name="add_teacher" value="1">
            <div class="form-row-2">
                <div><label>First Name *</label><input type="text" name="first_name" placeholder="Maria" required></div>
                <div><label>Last Name *</label><input type="text" name="last_name" placeholder="Santos" required></div>
            </div>
            <div class="form-row-2">
                <div><label>Teacher ID Code *</label><input type="text" name="teacher_id_code" placeholder="TCH-001" required></div>
                <div><label>Email *</label><input type="email" name="email" placeholder="teacher@school.edu" required></div>
            </div>
            <label>Password (default: teacher123)</label>
            <input type="text" name="password" value="teacher123">
            <div class="modal-btns">
                <button type="button" class="modal-cancel" onclick="closeModal('addTeacherModal')">Cancel</button>
                <button type="submit" class="modal-save"><i class="fas fa-user-plus" style="margin-right:6px"></i>Create Teacher</button>
            </div>
        </form>
    </div>
</div>

<!-- ══ COMPOSE MESSAGE MODAL ════════════════════════════════════════════════ -->
<div class="modal-overlay" id="msgModal">
    <div class="modal modal-sm">
        <div class="modal-title"><i class="fas fa-envelope" style="margin-right:8px;color:#a78bfa"></i>Send Message to Teacher</div>
        <form method="POST">
            <input type="hidden" name="send_message" value="1">
            <input type="hidden" name="msg_ticket_id" id="msgTicketId" value="0">
            <label>To (Teacher) *</label>
            <select name="receiver_id" id="msgReceiverId" required>
                <option value="">Select Teacher…</option>
                <?php foreach ($allTeachers as $t): ?>
                <option value="<?= $t['id'] ?>"><?= htmlspecialchars($t['first_name'].' '.$t['last_name']) ?></option>
                <?php endforeach; ?>
            </select>
            <label>Subject *</label>
            <input type="text" name="msg_subject" id="msgSubject" required>
            <label>Message *</label>
            <textarea name="msg_body" rows="5" required></textarea>
            <div class="modal-btns">
                <button type="button" class="modal-cancel" onclick="closeModal('msgModal')">Cancel</button>
                <button type="submit" class="modal-save"><i class="fas fa-paper-plane" style="margin-right:6px"></i>Send</button>
            </div>
        </form>
    </div>
</div>

<!-- ══ READ MESSAGE MODAL ═══════════════════════════════════════════════════ -->
<div class="modal-overlay" id="readMsgModal">
    <div class="modal modal-sm">
        <div class="modal-title" id="readMsgFrom" style="color:var(--accent2)">—</div>
        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:0.8rem;flex-wrap:wrap;gap:0.4rem">
            <div id="readMsgSubject" style="font-size:0.86rem;color:rgba(230,237,243,0.7)"></div>
            <div id="readMsgTime"    style="font-size:0.73rem;color:var(--gray)"></div>
        </div>
        <div id="readMsgTicketRef" style="margin-bottom:0.7rem"></div>
        <div style="background:rgba(255,255,255,0.03);border:1px solid var(--border);border-radius:8px;padding:1rem">
            <div class="msg-body-full" id="readMsgBody"></div>
        </div>
        <div class="modal-btns"><button type="button" class="modal-cancel" onclick="closeModal('readMsgModal')">Close</button></div>
    </div>
    <form method="POST" id="markReadForm" style="display:none">
        <input type="hidden" name="mark_read" value="1">
        <input type="hidden" name="message_id" id="markReadId">
    </form>
</div>

<!-- ══ DELETE TEACHER FORM ══════════════════════════════════════════════════ -->
<form method="POST" id="deleteTeacherForm" style="display:none">
    <input type="hidden" name="delete_teacher" value="1">
    <input type="hidden" name="teacher_id" id="deleteTeacherId">
</form>

<!-- ══ ENROLLMENT PERMIT MODAL ═════════════════════════════════════════════ -->
<div class="modal-overlay" id="permitModal">
    <div class="modal modal-lg">
        <div class="modal-title"><i class="fas fa-id-badge" style="margin-right:8px;color:#f5a623"></i>Issue Enrollment Permit</div>
        <div id="permitModalSub" style="font-size:0.81rem;color:var(--gray);margin-bottom:1rem"></div>
        <form method="POST">
            <input type="hidden" name="submit_permit" value="1">
            <input type="hidden" name="ticket_id" id="permitTicketId">
            <input type="hidden" name="student_user_id" id="permitStudentUserId">
            <div class="modal-grid">
                <div class="fi"><label>Academic Year</label><input type="text" name="permit_ay" id="permitAY" placeholder="2024-2025"></div>
                <div class="fi"><label>Semester</label><select name="permit_sem" id="permitSem"><option>1st Semester</option><option>2nd Semester</option><option>Summer</option></select></div>
                <div class="fi"><label>Course</label><input type="text" name="permit_course" id="permitCourse"></div>
                <div class="fi"><label>Year Level</label><input type="text" name="permit_year_level" id="permitYL"></div>
                <div class="fi modal-full"><label>Section</label><input type="text" name="permit_section" placeholder="BSIT-2A"></div>
            </div>
            <div style="font-size:0.74rem;font-weight:700;color:var(--gray);text-transform:uppercase;letter-spacing:0.5px;margin-bottom:0.45rem">Subjects</div>
            <table class="doc-table-m"><thead><tr><th>Code</th><th>Subject *</th><th>Units</th><th>Days</th><th>Time</th><th>Room</th><th>Instructor</th><th></th></tr></thead><tbody id="permitSubjectsBody"></tbody></table>
            <button type="button" class="add-row-btn" onclick="addPermitRow()"><i class="fas fa-plus" style="margin-right:5px"></i>Add Subject</button>
            <div class="fi"><label>Remarks</label><textarea name="permit_remarks" rows="2"></textarea></div>
            <div class="modal-btns"><button type="button" class="modal-cancel" onclick="closeModal('permitModal')">Cancel</button><button type="submit" class="modal-save"><i class="fas fa-paper-plane" style="margin-right:6px"></i>Issue Permit</button></div>
        </form>
    </div>
</div>

<!-- ══ TOR MODAL ════════════════════════════════════════════════════════════ -->
<div class="modal-overlay" id="torModal">
    <div class="modal modal-lg">
        <div class="modal-title"><i class="fas fa-scroll" style="margin-right:8px;color:#af52de"></i>Issue Transcript of Records</div>
        <div id="torModalSub" style="font-size:0.81rem;color:var(--gray);margin-bottom:1rem"></div>
        <form method="POST">
            <input type="hidden" name="submit_tor" value="1">
            <input type="hidden" name="ticket_id" id="torTicketId">
            <input type="hidden" name="student_user_id" id="torStudentUserId">
            <div id="torSemestersContainer"></div>
            <button type="button" class="add-sem-btn" onclick="addTorSemester()"><i class="fas fa-plus" style="margin-right:5px"></i>Add Semester Block</button>
            <div class="fi"><label>Remarks</label><textarea name="tor_remarks" rows="2"></textarea></div>
            <div class="modal-btns"><button type="button" class="modal-cancel" onclick="closeModal('torModal')">Cancel</button><button type="submit" class="modal-save"><i class="fas fa-paper-plane" style="margin-right:6px"></i>Submit TOR</button></div>
        </form>
    </div>
</div>

<!-- ══ SOA MODAL ════════════════════════════════════════════════════════════ -->
<div class="modal-overlay" id="soaModal">
    <div class="modal modal-lg">
        <div class="modal-title"><i class="fas fa-receipt" style="margin-right:8px;color:#e94560"></i>Issue Statement of Account</div>
        <div id="soaModalSub" style="font-size:0.81rem;color:var(--gray);margin-bottom:1rem"></div>
        <form method="POST">
            <input type="hidden" name="submit_soa" value="1">
            <input type="hidden" name="ticket_id" id="soaTicketId">
            <input type="hidden" name="student_user_id" id="soaStudentUserId">
            <div class="modal-grid">
                <div class="fi"><label>Academic Year</label><input type="text" name="soa_ay" id="soaAY" placeholder="2024-2025"></div>
                <div class="fi"><label>Semester</label><select name="soa_sem" id="soaSem"><option>1st Semester</option><option>2nd Semester</option><option>Summer</option></select></div>
            </div>
            <div style="font-size:0.74rem;font-weight:700;color:var(--gray);text-transform:uppercase;letter-spacing:0.5px;margin-bottom:0.45rem">Fee Breakdown</div>
            <table class="doc-table-m"><thead><tr><th>Description *</th><th>Amount (₱) *</th><th></th></tr></thead><tbody id="soaFeesBody"></tbody></table>
            <button type="button" class="add-row-btn" onclick="addSoaFeeRow()"><i class="fas fa-plus" style="margin-right:5px"></i>Add Fee</button>
            <div class="modal-grid">
                <div class="fi"><label>Tuition (₱)</label><input type="number" name="soa_tuition" id="soaTuition" step="0.01" min="0" value="0" oninput="calcSoa()"></div>
                <div class="fi"><label>Miscellaneous (₱)</label><input type="number" name="soa_misc" id="soaMisc" step="0.01" min="0" value="0" oninput="calcSoa()"></div>
                <div class="fi"><label>Other Fees (₱)</label><input type="number" name="soa_other" id="soaOther" step="0.01" min="0" value="0" oninput="calcSoa()"></div>
                <div class="fi"><label>Amount Paid (₱)</label><input type="number" name="soa_paid" id="soaPaid" step="0.01" min="0" value="0" oninput="calcSoa()"></div>
            </div>
            <div class="soa-totals">
                <div class="soa-total-row"><span>Total Assessment</span><span id="soaTotalAss">₱0.00</span></div>
                <div class="soa-total-row"><span>Amount Paid</span><span id="soaTotalPd">₱0.00</span></div>
                <div class="soa-total-row"><span>Balance Due</span><span id="soaBal">₱0.00</span></div>
            </div>
            <div class="fi"><label>Remarks</label><textarea name="soa_remarks" rows="2"></textarea></div>
            <div class="modal-btns"><button type="button" class="modal-cancel" onclick="closeModal('soaModal')">Cancel</button><button type="submit" class="modal-save"><i class="fas fa-paper-plane" style="margin-right:6px"></i>Issue SOA</button></div>
        </form>
    </div>
</div>

<!-- ══ STUDY LOAD MODAL ════════════════════════════════════════════════════ -->
<div class="modal-overlay" id="studyLoadModal">
    <div class="modal modal-lg">
        <div class="modal-title"><i class="fas fa-calendar-days" style="margin-right:8px;color:#af52de"></i>Issue Study Load</div>
        <div id="slModalSub" style="font-size:0.81rem;color:var(--gray);margin-bottom:1rem"></div>
        <form method="POST">
            <input type="hidden" name="submit_studyload" value="1">
            <input type="hidden" name="ticket_id" id="slTicketId">
            <input type="hidden" name="student_user_id" id="slStudentUserId">
            <div class="modal-grid">
                <div class="fi"><label>Academic Year</label><input type="text" name="sl_ay" id="slAY"></div>
                <div class="fi"><label>Semester</label><select name="sl_sem" id="slSem"><option>1st Semester</option><option>2nd Semester</option><option>Summer</option></select></div>
                <div class="fi"><label>Course</label><input type="text" name="sl_course" id="slCourse"></div>
                <div class="fi"><label>Year Level</label><input type="text" name="sl_year_level" id="slYL"></div>
                <div class="fi modal-full"><label>Section</label><input type="text" name="sl_section"></div>
            </div>
            <table class="doc-table-m"><thead><tr><th>Code</th><th>Subject *</th><th>Units</th><th>Days</th><th>Time</th><th>Room</th><th>Instructor</th><th></th></tr></thead><tbody id="slSubjectsBody"></tbody></table>
            <button type="button" class="add-row-btn" onclick="addSlRow()"><i class="fas fa-plus" style="margin-right:5px"></i>Add Subject</button>
            <div class="fi"><label>Remarks</label><textarea name="sl_remarks" rows="2"></textarea></div>
            <div class="modal-btns"><button type="button" class="modal-cancel" onclick="closeModal('studyLoadModal')">Cancel</button><button type="submit" class="modal-save"><i class="fas fa-paper-plane" style="margin-right:6px"></i>Issue Study Load</button></div>
        </form>
    </div>
</div>

<!-- ══ FORM 137 MODAL ══════════════════════════════════════════════════════ -->
<div class="modal-overlay" id="form137Modal">
    <div class="modal modal-lg">
        <div class="modal-title"><i class="fas fa-file-lines" style="margin-right:8px;color:#ff9500"></i>Issue Form 137</div>
        <div id="f137ModalSub" style="font-size:0.81rem;color:var(--gray);margin-bottom:1rem"></div>
        <form method="POST">
            <input type="hidden" name="submit_form137" value="1">
            <input type="hidden" name="ticket_id" id="f137TicketId">
            <input type="hidden" name="student_user_id" id="f137StudentUserId">
            <div class="modal-grid">
                <div class="fi"><label>LRN</label><input type="text" name="f137_lrn"></div>
                <div class="fi"><label>School Year</label><input type="text" name="f137_sy" id="f137SY"></div>
                <div class="fi"><label>School Name</label><input type="text" name="f137_school"></div>
                <div class="fi"><label>Grade Level</label><input type="text" name="f137_grade_level"></div>
                <div class="fi"><label>Section</label><input type="text" name="f137_section"></div>
                <div class="fi"><label>General Average</label><input type="number" name="f137_gen_avg" step="0.01" min="60" max="100"></div>
                <div class="fi modal-full"><label>Conduct</label><input type="text" name="f137_conduct" placeholder="Outstanding / Satisfactory"></div>
            </div>
            <table class="doc-table-m"><thead><tr><th>Subject</th><th>Q1</th><th>Q2</th><th>Q3</th><th>Q4</th><th>Final</th><th></th></tr></thead><tbody id="f137RecordsBody"></tbody></table>
            <button type="button" class="add-row-btn" onclick="addF137Row()"><i class="fas fa-plus" style="margin-right:5px"></i>Add Subject</button>
            <div class="fi"><label>Remarks</label><textarea name="f137_remarks" rows="2"></textarea></div>
            <div class="modal-btns"><button type="button" class="modal-cancel" onclick="closeModal('form137Modal')">Cancel</button><button type="submit" class="modal-save"><i class="fas fa-paper-plane" style="margin-right:6px"></i>Submit Form 137</button></div>
        </form>
    </div>
</div>

<!-- ══ FORM 138 MODAL ══════════════════════════════════════════════════════ -->
<div class="modal-overlay" id="form138Modal">
    <div class="modal modal-lg">
        <div class="modal-title"><i class="fas fa-file-certificate" style="margin-right:8px;color:#32ade6"></i>Issue Form 138</div>
        <div id="f138ModalSub" style="font-size:0.81rem;color:var(--gray);margin-bottom:1rem"></div>
        <form method="POST">
            <input type="hidden" name="submit_form138" value="1">
            <input type="hidden" name="ticket_id" id="f138TicketId">
            <input type="hidden" name="student_user_id" id="f138StudentUserId">
            <div class="modal-grid">
                <div class="fi"><label>LRN</label><input type="text" name="f138_lrn"></div>
                <div class="fi"><label>School Year</label><input type="text" name="f138_sy" id="f138SY"></div>
                <div class="fi"><label>School Name</label><input type="text" name="f138_school"></div>
                <div class="fi"><label>Grade Level</label><input type="text" name="f138_grade_level"></div>
                <div class="fi"><label>Section</label><input type="text" name="f138_section"></div>
                <div class="fi"><label>General Average</label><input type="number" name="f138_gen_avg" step="0.01" min="60" max="100"></div>
            </div>
            <table class="doc-table-m"><thead><tr><th>Subject</th><th>Q1</th><th>Q2</th><th>Q3</th><th>Q4</th><th>Final</th><th></th></tr></thead><tbody id="f138RecordsBody"></tbody></table>
            <button type="button" class="add-row-btn" onclick="addF138Row()"><i class="fas fa-plus" style="margin-right:5px"></i>Add Subject</button>
            <div class="fi"><label>Remarks</label><textarea name="f138_remarks" rows="2"></textarea></div>
            <div class="modal-btns"><button type="button" class="modal-cancel" onclick="closeModal('form138Modal')">Cancel</button><button type="submit" class="modal-save"><i class="fas fa-paper-plane" style="margin-right:6px"></i>Submit Form 138</button></div>
        </form>
    </div>
</div>

<!-- ══ COE MODAL ════════════════════════════════════════════════════════════ -->
<div class="modal-overlay" id="coeModal">
    <div class="modal">
        <div class="modal-title"><i class="fas fa-certificate" style="margin-right:8px;color:#34c759"></i>Issue Certificate of Enrollment</div>
        <div id="coeModalSub" style="font-size:0.81rem;color:var(--gray);margin-bottom:1rem"></div>
        <form method="POST">
            <input type="hidden" name="submit_coe" value="1">
            <input type="hidden" name="ticket_id" id="coeTicketId">
            <input type="hidden" name="student_user_id" id="coeStudentUserId">
            <div class="modal-grid">
                <div class="fi"><label>Academic Year</label><input type="text" name="coe_ay" placeholder="2024-2025"></div>
                <div class="fi"><label>Semester</label><select name="coe_sem" id="coeSem"><option>1st Semester</option><option>2nd Semester</option><option>Summer</option></select></div>
                <div class="fi"><label>Course</label><input type="text" name="coe_course" id="coeCourse"></div>
                <div class="fi"><label>Year Level</label><input type="text" name="coe_year_level" id="coeYL"></div>
                <div class="fi modal-full"><label>Section</label><input type="text" name="coe_section"></div>
                <div class="fi modal-full"><label>Purpose</label><input type="text" name="coe_purpose" placeholder="For employment, scholarship, etc."></div>
                <div class="fi modal-full"><label>Remarks</label><textarea name="coe_remarks" rows="2"></textarea></div>
            </div>
            <div class="modal-btns"><button type="button" class="modal-cancel" onclick="closeModal('coeModal')">Cancel</button><button type="submit" class="modal-save"><i class="fas fa-paper-plane" style="margin-right:6px"></i>Issue COE</button></div>
        </form>
    </div>
</div>

<!-- ══ GOOD MORAL MODAL ════════════════════════════════════════════════════ -->
<div class="modal-overlay" id="goodMoralModal">
    <div class="modal">
        <div class="modal-title"><i class="fas fa-award" style="margin-right:8px;color:#ff3b30"></i>Issue Good Moral Certificate</div>
        <div id="goodMoralModalSub" style="font-size:0.81rem;color:var(--gray);margin-bottom:1rem"></div>
        <form method="POST">
            <input type="hidden" name="submit_good_moral" value="1">
            <input type="hidden" name="ticket_id" id="gmTicketId">
            <input type="hidden" name="student_user_id" id="gmStudentUserId">
            <div class="fi"><label>Academic Year</label><input type="text" name="gm_ay" placeholder="2024-2025"></div>
            <div class="fi"><label>Character Description</label><textarea name="gm_desc" rows="3" placeholder="e.g. is known to be of good moral character…"></textarea></div>
            <div class="fi"><label>Purpose</label><input type="text" name="gm_purpose" placeholder="For employment, school transfer, etc."></div>
            <div class="fi"><label>Remarks</label><textarea name="gm_remarks" rows="2"></textarea></div>
            <div class="modal-btns"><button type="button" class="modal-cancel" onclick="closeModal('goodMoralModal')">Cancel</button><button type="submit" class="modal-save"><i class="fas fa-paper-plane" style="margin-right:6px"></i>Issue Certificate</button></div>
        </form>
    </div>
</div>

<!-- ══ HONORABLE DISMISSAL MODAL ══════════════════════════════════════════ -->
<div class="modal-overlay" id="honorableModal">
    <div class="modal">
        <div class="modal-title"><i class="fas fa-handshake" style="margin-right:8px;color:#ff9f0a"></i>Issue Honorable Dismissal</div>
        <div id="honorableModalSub" style="font-size:0.81rem;color:var(--gray);margin-bottom:1rem"></div>
        <form method="POST">
            <input type="hidden" name="submit_honorable" value="1">
            <input type="hidden" name="ticket_id" id="hdTicketId">
            <input type="hidden" name="student_user_id" id="hdStudentUserId">
            <div class="modal-grid">
                <div class="fi"><label>Academic Year</label><input type="text" name="hd_ay" id="hdAY"></div>
                <div class="fi"><label>Last Semester</label><select name="hd_last_sem"><option>1st Semester</option><option>2nd Semester</option><option>Summer</option></select></div>
                <div class="fi"><label>Last GPA</label><input type="number" name="hd_last_gpa" step="0.0001" min="1" max="5"></div>
                <div class="fi"><label>Total Units Earned</label><input type="number" name="hd_units" min="0"></div>
                <div class="fi modal-full"><label>Reason for Dismissal</label><input type="text" name="hd_reason" placeholder="Transferring to another institution / graduation, etc."></div>
                <div class="fi modal-full"><label>Remarks</label><textarea name="hd_remarks" rows="2"></textarea></div>
            </div>
            <div class="modal-btns"><button type="button" class="modal-cancel" onclick="closeModal('honorableModal')">Cancel</button><button type="submit" class="modal-save"><i class="fas fa-paper-plane" style="margin-right:6px"></i>Issue Honorable Dismissal</button></div>
        </form>
    </div>
</div>

<!-- ══ DIPLOMA REPLACEMENT MODAL ══════════════════════════════════════════ -->
<div class="modal-overlay" id="diplomaModal">
    <div class="modal">
        <div class="modal-title"><i class="fas fa-user-graduate" style="margin-right:8px;color:#5e5ce6"></i>Issue Diploma Replacement</div>
        <div id="diplomaModalSub" style="font-size:0.81rem;color:var(--gray);margin-bottom:1rem"></div>
        <form method="POST">
            <input type="hidden" name="submit_diploma" value="1">
            <input type="hidden" name="ticket_id" id="dipTicketId">
            <input type="hidden" name="student_user_id" id="dipStudentUserId">
            <div class="modal-grid">
                <div class="fi"><label>Degree Title</label><input type="text" name="dip_degree" placeholder="Bachelor of Science in..."></div>
                <div class="fi"><label>Major</label><input type="text" name="dip_major" placeholder="Information Technology"></div>
                <div class="fi"><label>Graduation Year</label><input type="text" name="dip_grad_year" placeholder="2023"></div>
                <div class="fi"><label>Latin Honor (if any)</label><input type="text" name="dip_honor" placeholder="Cum Laude, Magna Cum Laude..."></div>
                <div class="fi modal-full"><label>Reason for Replacement</label><input type="text" name="dip_reason" placeholder="Lost, damaged, etc."></div>
                <div class="fi modal-full"><label>Remarks</label><textarea name="dip_remarks" rows="2"></textarea></div>
            </div>
            <div class="modal-btns"><button type="button" class="modal-cancel" onclick="closeModal('diplomaModal')">Cancel</button><button type="submit" class="modal-save"><i class="fas fa-paper-plane" style="margin-right:6px"></i>Issue Authorization</button></div>
        </form>
    </div>
</div>

<!-- ══ OTHER DOCUMENT MODAL ════════════════════════════════════════════════ -->
<div class="modal-overlay" id="otherModal">
    <div class="modal">
        <div class="modal-title"><i class="fas fa-file-pen" style="margin-right:8px;color:#8892a4"></i>Issue Other Document</div>
        <div id="otherModalSub" style="font-size:0.81rem;color:var(--gray);margin-bottom:1rem"></div>
        <form method="POST">
            <input type="hidden" name="submit_other" value="1">
            <input type="hidden" name="ticket_id" id="othTicketId">
            <input type="hidden" name="student_user_id" id="othStudentUserId">
            <div class="fi"><label>Document Title</label><input type="text" name="oth_title" placeholder="Official Document Title"></div>
            <div class="fi"><label>Content / Body *</label><textarea name="oth_content" rows="6" placeholder="Write the document content here…" required></textarea></div>
            <div class="fi"><label>Remarks</label><textarea name="oth_remarks" rows="2"></textarea></div>
            <div class="modal-btns"><button type="button" class="modal-cancel" onclick="closeModal('otherModal')">Cancel</button><button type="submit" class="modal-save"><i class="fas fa-paper-plane" style="margin-right:6px"></i>Issue Document</button></div>
        </form>
    </div>
</div>

<script>
function closeModal(id) { document.getElementById(id).classList.remove('open'); }
document.querySelectorAll('.modal-overlay').forEach(o => {
    o.addEventListener('click', e => { if (e.target === o) o.classList.remove('open'); });
});

function openStatusModal(id, num, status, remarks) {
    document.getElementById('statusTicketId').value    = id;
    document.getElementById('statusTicketNum').textContent = num;
    document.getElementById('statusSelect').value      = status;
    document.getElementById('statusRemarks').value     = remarks;
    document.getElementById('statusModalOverlay').classList.add('open');
}
function openForwardModal(tid, tnum, sname) {
    document.getElementById('forwardTicketId').value      = tid;
    document.getElementById('forwardModalSub').textContent = `Ticket ${tnum} — ${sname}`;
    document.getElementById('forwardModal').classList.add('open');
}
function openApproveGradesModal(tid, tnum, sname) {
    document.getElementById('approveGradesTicketId').value      = tid;
    document.getElementById('approveGradesModalSub').textContent = `Ticket ${tnum} — ${sname}`;
    document.getElementById('approveGradesModal').classList.add('open');
}
function openMsgModal(teacherId, teacherName, ticketId) {
    const sel = document.getElementById('msgReceiverId');
    if (sel && teacherId) sel.value = teacherId;
    document.getElementById('msgTicketId').value  = ticketId || 0;
    document.getElementById('msgSubject').value   = ticketId ? `Regarding ticket #${ticketId}` : '';
    document.getElementById('msgModal').classList.add('open');
}
function openReadMsgModal(id, fromName, subject, body, ticketNum, time, isUnread) {
    document.getElementById('readMsgFrom').textContent    = 'From / To: ' + fromName;
    document.getElementById('readMsgSubject').textContent = subject || '(no subject)';
    document.getElementById('readMsgTime').textContent    = time;
    document.getElementById('readMsgBody').textContent    = body;
    const ticketRef = document.getElementById('readMsgTicketRef');
    ticketRef.innerHTML = ticketNum ? `<span class="ticket-ref"><i class="fas fa-ticket"></i>${ticketNum}</span>` : '';
    if (isUnread) {
        document.getElementById('markReadId').value = id;
        document.getElementById('markReadForm').submit();
    }
    document.getElementById('readMsgModal').classList.add('open');
}
function deleteTeacher(id, name) {
    if (!confirm(`Remove teacher "${name}"? This cannot be undone.`)) return;
    document.getElementById('deleteTeacherId').value = id;
    document.getElementById('deleteTeacherForm').submit();
}

let permitIdx=0, slIdx=0, soaFeeIdx=0, torSemIdx=0, torSubIdx=0, f137Idx=0, f138Idx=0;

function _setDefSem(selId, sem) {
    const s = document.getElementById(selId); if (!s) return;
    for (let o of s.options) if (o.text === sem) o.selected = true;
}

// Permit
function openPermitModal(tid,tnum,sname,suid,sem,sy,course,yl){
    document.getElementById('permitTicketId').value=tid;
    document.getElementById('permitStudentUserId').value=suid;
    document.getElementById('permitModalSub').textContent=`Ticket ${tnum} — ${sname}`;
    document.getElementById('permitAY').value=sy;
    document.getElementById('permitCourse').value=course;
    document.getElementById('permitYL').value=yl;
    _setDefSem('permitSem',sem);
    document.getElementById('permitSubjectsBody').innerHTML=''; permitIdx=0;
    addPermitRow(); addPermitRow(); addPermitRow();
    document.getElementById('permitModal').classList.add('open');
}
function addPermitRow(){
    const b=document.getElementById('permitSubjectsBody'), i=permitIdx++;
    const tr=document.createElement('tr');
    tr.innerHTML=`<td><input class="di" type="text" name="permit_subjects[${i}][code]"></td>
        <td><input class="di" type="text" name="permit_subjects[${i}][name]" required></td>
        <td><input class="di" type="number" name="permit_subjects[${i}][units]" value="3" min="1" max="6" style="width:50px"></td>
        <td><input class="di" type="text" name="permit_subjects[${i}][days]" placeholder="MWF"></td>
        <td><input class="di" type="text" name="permit_subjects[${i}][time]" placeholder="7:30AM"></td>
        <td><input class="di" type="text" name="permit_subjects[${i}][room]"></td>
        <td><input class="di" type="text" name="permit_subjects[${i}][instructor]"></td>
        <td><button type="button" class="remove-row" onclick="this.closest('tr').remove()"><i class="fas fa-times"></i></button></td>`;
    b.appendChild(tr);
}

// TOR
function openTorModal(tid,tnum,sname,suid){
    document.getElementById('torTicketId').value=tid;
    document.getElementById('torStudentUserId').value=suid;
    document.getElementById('torModalSub').textContent=`Ticket ${tnum} — ${sname}`;
    document.getElementById('torSemestersContainer').innerHTML=''; torSemIdx=0; torSubIdx=0;
    addTorSemester();
    document.getElementById('torModal').classList.add('open');
}
function addTorSemester(){
    const c=document.getElementById('torSemestersContainer'), si=torSemIdx++;
    const div=document.createElement('div'); div.className='sem-block';
    div.innerHTML=`<div style="display:grid;grid-template-columns:1fr 1fr auto;gap:0.6rem;margin-bottom:0.6rem;align-items:end">
        <div class="fi" style="margin:0"><label>Semester</label><input class="di" type="text" name="tor_semesters[${si}][semester]" placeholder="1st Semester"></div>
        <div class="fi" style="margin:0"><label>School Year</label><input class="di" type="text" name="tor_semesters[${si}][school_year]" placeholder="2024-2025"></div>
        <button type="button" class="remove-row" onclick="this.closest('.sem-block').remove()"><i class="fas fa-times-circle"></i></button>
        </div>
        <table class="doc-table-m"><thead><tr><th>Code</th><th>Subject *</th><th>Units</th><th>Grade</th><th></th></tr></thead><tbody id="tsub_${si}"></tbody></table>
        <button type="button" class="add-row-btn" style="margin-top:0.2rem" onclick="addTorSubRow(${si})"><i class="fas fa-plus" style="margin-right:4px"></i>Add Subject</button>`;
    c.appendChild(div);
    addTorSubRow(si); addTorSubRow(si);
}
function addTorSubRow(si){
    const b=document.getElementById(`tsub_${si}`), i=torSubIdx++;
    const tr=document.createElement('tr');
    tr.innerHTML=`<td><input class="di" type="text" name="tor_semesters[${si}][subjects][${i}][code]"></td>
        <td><input class="di" type="text" name="tor_semesters[${si}][subjects][${i}][name]" required></td>
        <td><input class="di" type="number" name="tor_semesters[${si}][subjects][${i}][units]" value="3" min="1" max="6" style="width:50px"></td>
        <td><input class="di" type="number" name="tor_semesters[${si}][subjects][${i}][grade]" step="0.25" min="1" max="5" placeholder="1.25" style="width:65px"></td>
        <td><button type="button" class="remove-row" onclick="this.closest('tr').remove()"><i class="fas fa-times"></i></button></td>`;
    b.appendChild(tr);
}

// SOA
function openSoaModal(tid,tnum,sname,suid,sem,sy){
    document.getElementById('soaTicketId').value=tid;
    document.getElementById('soaStudentUserId').value=suid;
    document.getElementById('soaModalSub').textContent=`Ticket ${tnum} — ${sname}`;
    document.getElementById('soaAY').value=sy;
    _setDefSem('soaSem',sem);
    document.getElementById('soaFeesBody').innerHTML=''; soaFeeIdx=0;
    ['Tuition Fee','Laboratory Fee','Miscellaneous Fee','Registration Fee'].forEach(n=>addSoaFeeRow(n));
    ['soaTuition','soaMisc','soaOther','soaPaid'].forEach(id=>document.getElementById(id).value=0);
    calcSoa();
    document.getElementById('soaModal').classList.add('open');
}
function addSoaFeeRow(def=''){
    const b=document.getElementById('soaFeesBody'), i=soaFeeIdx++;
    const tr=document.createElement('tr');
    tr.innerHTML=`<td><input class="di" type="text" name="soa_fees[${i}][description]" value="${def}" required></td>
        <td><input class="di" type="number" name="soa_fees[${i}][amount]" step="0.01" min="0" value="0" style="width:100px"></td>
        <td><button type="button" class="remove-row" onclick="this.closest('tr').remove()"><i class="fas fa-times"></i></button></td>`;
    b.appendChild(tr);
}
function calcSoa(){
    const t=parseFloat(document.getElementById('soaTuition').value)||0;
    const m=parseFloat(document.getElementById('soaMisc').value)||0;
    const o=parseFloat(document.getElementById('soaOther').value)||0;
    const p=parseFloat(document.getElementById('soaPaid').value)||0;
    const total=t+m+o, bal=Math.max(0,total-p);
    document.getElementById('soaTotalAss').textContent='₱'+total.toFixed(2);
    document.getElementById('soaTotalPd').textContent='₱'+p.toFixed(2);
    document.getElementById('soaBal').textContent='₱'+bal.toFixed(2);
    document.getElementById('soaBal').style.color=bal>0?'#e94560':'#34d399';
}

// Study Load
function openStudyLoadModal(tid,tnum,sname,suid,sem,sy,course,yl){
    document.getElementById('slTicketId').value=tid;
    document.getElementById('slStudentUserId').value=suid;
    document.getElementById('slModalSub').textContent=`Ticket ${tnum} — ${sname}`;
    document.getElementById('slAY').value=sy;
    document.getElementById('slCourse').value=course;
    document.getElementById('slYL').value=yl;
    _setDefSem('slSem',sem);
    document.getElementById('slSubjectsBody').innerHTML=''; slIdx=0;
    addSlRow(); addSlRow(); addSlRow();
    document.getElementById('studyLoadModal').classList.add('open');
}
function addSlRow(){
    const b=document.getElementById('slSubjectsBody'), i=slIdx++;
    const tr=document.createElement('tr');
    tr.innerHTML=`<td><input class="di" type="text" name="sl_subjects[${i}][code]"></td>
        <td><input class="di" type="text" name="sl_subjects[${i}][name]" required></td>
        <td><input class="di" type="number" name="sl_subjects[${i}][units]" value="3" min="1" max="6" style="width:50px"></td>
        <td><input class="di" type="text" name="sl_subjects[${i}][days]" placeholder="MWF"></td>
        <td><input class="di" type="text" name="sl_subjects[${i}][time]" placeholder="7:30AM"></td>
        <td><input class="di" type="text" name="sl_subjects[${i}][room]"></td>
        <td><input class="di" type="text" name="sl_subjects[${i}][instructor]"></td>
        <td><button type="button" class="remove-row" onclick="this.closest('tr').remove()"><i class="fas fa-times"></i></button></td>`;
    b.appendChild(tr);
}

// Form 137
function openForm137Modal(tid,tnum,sname,suid,sy){
    document.getElementById('f137TicketId').value=tid;
    document.getElementById('f137StudentUserId').value=suid;
    document.getElementById('f137ModalSub').textContent=`Ticket ${tnum} — ${sname}`;
    document.getElementById('f137SY').value=sy;
    document.getElementById('f137RecordsBody').innerHTML=''; f137Idx=0;
    ['English','Filipino','Mathematics','Science','Social Studies','MAPEH','TLE','Values Education'].forEach(s=>addF137Row(s));
    document.getElementById('form137Modal').classList.add('open');
}
function addF137Row(def=''){
    const b=document.getElementById('f137RecordsBody'), i=f137Idx++;
    const tr=document.createElement('tr');
    tr.innerHTML=`<td><input class="di" type="text" name="f137_records[${i}][subject]" value="${def}" required></td>
        <td><input class="di" type="number" name="f137_records[${i}][q1]" step="0.01" min="0" max="100" placeholder="0" style="width:55px"></td>
        <td><input class="di" type="number" name="f137_records[${i}][q2]" step="0.01" min="0" max="100" placeholder="0" style="width:55px"></td>
        <td><input class="di" type="number" name="f137_records[${i}][q3]" step="0.01" min="0" max="100" placeholder="0" style="width:55px"></td>
        <td><input class="di" type="number" name="f137_records[${i}][q4]" step="0.01" min="0" max="100" placeholder="0" style="width:55px"></td>
        <td><input class="di" type="number" name="f137_records[${i}][final]" step="0.01" min="0" max="100" placeholder="0" style="width:55px"></td>
        <td><button type="button" class="remove-row" onclick="this.closest('tr').remove()"><i class="fas fa-times"></i></button></td>`;
    b.appendChild(tr);
}

// Form 138
function openForm138Modal(tid,tnum,sname,suid,sy){
    document.getElementById('f138TicketId').value=tid;
    document.getElementById('f138StudentUserId').value=suid;
    document.getElementById('f138ModalSub').textContent=`Ticket ${tnum} — ${sname}`;
    document.getElementById('f138SY').value=sy;
    document.getElementById('f138RecordsBody').innerHTML=''; f138Idx=0;
    ['English','Filipino','Mathematics','Science','Social Studies','MAPEH','TLE','Values Education'].forEach(s=>addF138Row(s));
    document.getElementById('form138Modal').classList.add('open');
}
function addF138Row(def=''){
    const b=document.getElementById('f138RecordsBody'), i=f138Idx++;
    const tr=document.createElement('tr');
    tr.innerHTML=`<td><input class="di" type="text" name="f138_records[${i}][subject]" value="${def}" required></td>
        <td><input class="di" type="number" name="f138_records[${i}][q1]" step="0.01" min="0" max="100" placeholder="0" style="width:55px"></td>
        <td><input class="di" type="number" name="f138_records[${i}][q2]" step="0.01" min="0" max="100" placeholder="0" style="width:55px"></td>
        <td><input class="di" type="number" name="f138_records[${i}][q3]" step="0.01" min="0" max="100" placeholder="0" style="width:55px"></td>
        <td><input class="di" type="number" name="f138_records[${i}][q4]" step="0.01" min="0" max="100" placeholder="0" style="width:55px"></td>
        <td><input class="di" type="number" name="f138_records[${i}][final]" step="0.01" min="0" max="100" placeholder="0" style="width:55px"></td>
        <td><button type="button" class="remove-row" onclick="this.closest('tr').remove()"><i class="fas fa-times"></i></button></td>`;
    b.appendChild(tr);
}

// COE
function openCoeModal(tid,tnum,sname,suid,sem,sy,course,yl){
    document.getElementById('coeTicketId').value=tid;
    document.getElementById('coeStudentUserId').value=suid;
    document.getElementById('coeModalSub').textContent=`Ticket ${tnum} — ${sname}`;
    document.getElementById('coeCourse').value=course;
    document.getElementById('coeYL').value=yl;
    _setDefSem('coeSem',sem);
    document.getElementById('coeModal').classList.add('open');
}

// Good Moral
function openGoodMoralModal(tid,tnum,sname,suid){
    document.getElementById('gmTicketId').value=tid;
    document.getElementById('gmStudentUserId').value=suid;
    document.getElementById('goodMoralModalSub').textContent=`Ticket ${tnum} — ${sname}`;
    document.getElementById('goodMoralModal').classList.add('open');
}

// Honorable
function openHonorableModal(tid,tnum,sname,suid,sy){
    document.getElementById('hdTicketId').value=tid;
    document.getElementById('hdStudentUserId').value=suid;
    document.getElementById('honorableModalSub').textContent=`Ticket ${tnum} — ${sname}`;
    document.getElementById('hdAY').value=sy;
    document.getElementById('honorableModal').classList.add('open');
}

// Diploma
function openDiplomaModal(tid,tnum,sname,suid){
    document.getElementById('dipTicketId').value=tid;
    document.getElementById('dipStudentUserId').value=suid;
    document.getElementById('diplomaModalSub').textContent=`Ticket ${tnum} — ${sname}`;
    document.getElementById('diplomaModal').classList.add('open');
}

// Other
function openOtherModal(tid,tnum,sname,suid){
    document.getElementById('othTicketId').value=tid;
    document.getElementById('othStudentUserId').value=suid;
    document.getElementById('otherModalSub').textContent=`Ticket ${tnum} — ${sname}`;
    document.getElementById('otherModal').classList.add('open');
}
</script>
</body>
</html>