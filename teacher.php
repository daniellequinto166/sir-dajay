<?php
session_start();
require_once 'config.php';

header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");

if (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'teacher') {
    header('Location: login.php');
    exit;
}

$user = $_SESSION['user'];
$db   = getDB();
$msg  = '';
$err  = '';

// Get teacher's assigned request types (with year_level and section)
$assignedTypes = [];
$aRes = $db->query("
    SELECT request_type, year_level, section
    FROM teacher_assignments
    WHERE teacher_id={$user['id']}
");
while ($row = $aRes->fetch_assoc()) {
    $assignedTypes[] = $row;
}

// ── Handle grade submission ────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_grades'])) {
    $ticket_id  = intval($_POST['ticket_id']);
    $student_id = intval($_POST['student_user_id']);
    $subjects   = $_POST['subjects'] ?? [];
    if (empty($subjects)) {
        $err = 'Please add at least one subject/grade.';
    } else {
        $db->query("DELETE FROM grades WHERE ticket_id=$ticket_id");
        $gStmt = $db->prepare("INSERT INTO grades (ticket_id, student_id, teacher_id, subject_code, subject_name, grade, units, semester, school_year, remarks) VALUES (?,?,?,?,?,?,?,?,?,?)");
        foreach ($subjects as $sub) {
            $code  = trim($sub['code'] ?? '');
            $name  = trim($sub['name'] ?? '');
            $grade = floatval($sub['grade'] ?? 0);
            $units = intval($sub['units'] ?? 3);
            $sem   = trim($sub['semester'] ?? '');
            $sy    = trim($sub['school_year'] ?? '');
            $rmk   = $grade <= 3.0 ? 'PASSED' : 'FAILED';
            if (empty($name)) continue;
            $gStmt->bind_param("iiissdisss", $ticket_id, $student_id, $user['id'], $code, $name, $grade, $units, $sem, $sy, $rmk);
            $gStmt->execute();
        }
        $gStmt->close();
        $db->query("UPDATE tickets SET status='ready', admin_remarks='Your grades have been submitted by your teacher. You may now view and print your grade report from your dashboard.' WHERE id=$ticket_id");
        $tRow = $db->query("SELECT ticket_number, user_id FROM tickets WHERE id=$ticket_id")->fetch_assoc();
        if ($tRow) {
            $nm = "✅ Your grade report for ticket {$tRow['ticket_number']} is now ready! You can view and print it directly from your dashboard.";
            $ns = $db->prepare("INSERT INTO notifications (user_id, ticket_id, message) VALUES (?,?,?)");
            $ns->bind_param("iis", $tRow['user_id'], $ticket_id, $nm);
            $ns->execute(); $ns->close();
        }
        $msg = 'Grades submitted! Student has been notified.';
    }
}

// ── Handle "No Record" message to registrar ────────────────────────────────────
// Teacher clicks "No Record Found" → sends a message to the registrar/admin
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['no_record_msg'])) {
    $ticket_id   = intval($_POST['ticket_id']);
    $tnum        = trim($_POST['ticket_number'] ?? '');
    $student_name= trim($_POST['student_name'] ?? '');
    $msg_body    = trim($_POST['msg_body'] ?? '');

    // Find the registrar (admin) for this school
    $teacherSchool = $db->real_escape_string($user['school'] ?? '');
    $adminRow = $db->query("SELECT id FROM users WHERE role='admin' AND school='$teacherSchool' LIMIT 1")->fetch_assoc();
    if (!$adminRow) {
        // fallback: any admin
        $adminRow = $db->query("SELECT id FROM users WHERE role='admin' LIMIT 1")->fetch_assoc();
    }

    if ($adminRow && $msg_body) {
        $sender    = intval($user['id']);
        $recv      = intval($adminRow['id']);
        $subject   = "No Grade Record Found — Ticket $tnum";
        $mStmt = $db->prepare("INSERT INTO messages (sender_id, receiver_id, ticket_id, subject, body) VALUES (?,?,?,?,?)");
        $mStmt->bind_param("iiiss", $sender, $recv, $ticket_id, $subject, $msg_body);
        $mStmt->execute(); $mStmt->close();

        // Notify the admin
        $nm = "📩 Teacher {$user['name']} reported: No grade record found for ticket $tnum ($student_name).";
        $nStmt = $db->prepare("INSERT INTO notifications (user_id, ticket_id, message) VALUES (?,?,?)");
        $nStmt->bind_param("iis", $recv, $ticket_id, $nm);
        $nStmt->execute(); $nStmt->close();

        $msg = "Message sent to the Registrar about ticket $tnum.";
    } else {
        $err = 'Could not send message. Please try again.';
    }
}

// ── Handle Enrollment Permit submission ────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_permit'])) {
    $ticket_id  = intval($_POST['ticket_id']);
    $student_id = intval($_POST['student_user_id']);
    $subjects_raw = $_POST['permit_subjects'] ?? [];
    $subjects_json = json_encode($subjects_raw);
    $total_units = array_sum(array_column($subjects_raw, 'units'));
    $ay   = trim($_POST['permit_ay'] ?? '');
    $sem  = trim($_POST['permit_sem'] ?? '');
    $course = trim($_POST['permit_course'] ?? '');
    $yl   = trim($_POST['permit_year_level'] ?? '');
    $sec  = trim($_POST['permit_section'] ?? '');
    $rmk  = trim($_POST['permit_remarks'] ?? '');
    $issued = date('Y-m-d');

    $db->query("DELETE FROM enrollment_permits WHERE ticket_id=$ticket_id");
    $pStmt = $db->prepare("INSERT INTO enrollment_permits (ticket_id, student_id, teacher_id, academic_year, semester, course, year_level, section, subjects, total_units, issued_date, remarks) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)");
    $pStmt->bind_param("iiiisssssiss", $ticket_id, $student_id, $user['id'], $ay, $sem, $course, $yl, $sec, $subjects_json, $total_units, $issued, $rmk);
    $pStmt->execute(); $pStmt->close();
    $db->query("UPDATE tickets SET status='ready', admin_remarks='Your enrollment permit has been issued. You may now view and print it from your dashboard.' WHERE id=$ticket_id");
    $tRow = $db->query("SELECT ticket_number, user_id FROM tickets WHERE id=$ticket_id")->fetch_assoc();
    if ($tRow) {
        $nm = "✅ Your Enrollment Permit for ticket {$tRow['ticket_number']} has been issued! View and print it from your dashboard.";
        $ns = $db->prepare("INSERT INTO notifications (user_id, ticket_id, message) VALUES (?,?,?)");
        $ns->bind_param("iis", $tRow['user_id'], $ticket_id, $nm);
        $ns->execute(); $ns->close();
    }
    $msg = 'Enrollment Permit issued! Student has been notified.';
}

// ── Handle TOR submission ──────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_tor'])) {
    $ticket_id  = intval($_POST['ticket_id']);
    $student_id = intval($_POST['student_user_id']);
    $tor_semesters = $_POST['tor_semesters'] ?? [];
    $tor_records = [];
    $total_units = 0; $total_grade_points = 0; $total_graded_units = 0;
    foreach ($tor_semesters as $sem_block) {
        $subs = $sem_block['subjects'] ?? []; $processed_subs = [];
        foreach ($subs as $s) {
            if (empty($s['name'])) continue;
            $g = floatval($s['grade'] ?? 0); $u = intval($s['units'] ?? 3);
            $total_units += $u;
            if ($g > 0) { $total_grade_points += $g * $u; $total_graded_units += $u; }
            $processed_subs[] = ['code'=>$s['code']??'','name'=>$s['name'],'units'=>$u,'grade'=>$g,'remarks'=>$g<=3.0?'PASSED':'FAILED'];
        }
        if (!empty($processed_subs))
            $tor_records[] = ['semester'=>$sem_block['semester']??'','school_year'=>$sem_block['school_year']??'','subjects'=>$processed_subs];
    }
    $gpa = $total_graded_units > 0 ? round($total_grade_points / $total_graded_units, 4) : null;
    $records_json = json_encode($tor_records);
    $rmk = trim($_POST['tor_remarks'] ?? '');
    $db->query("DELETE FROM tor_records WHERE ticket_id=$ticket_id");
    $tStmt = $db->prepare("INSERT INTO tor_records (ticket_id, student_id, teacher_id, records, gpa, total_units, remarks) VALUES (?,?,?,?,?,?,?)");
    $tStmt->bind_param("iiisdis", $ticket_id, $student_id, $user['id'], $records_json, $gpa, $total_units, $rmk);
    $tStmt->execute(); $tStmt->close();
    $db->query("UPDATE tickets SET status='ready', admin_remarks='Your Transcript of Records has been prepared. View and print it from your dashboard.' WHERE id=$ticket_id");
    $tRow = $db->query("SELECT ticket_number, user_id FROM tickets WHERE id=$ticket_id")->fetch_assoc();
    if ($tRow) {
        $nm = "✅ Your TOR for ticket {$tRow['ticket_number']} is ready! View and print from your dashboard.";
        $ns = $db->prepare("INSERT INTO notifications (user_id, ticket_id, message) VALUES (?,?,?)");
        $ns->bind_param("iis", $tRow['user_id'], $ticket_id, $nm);
        $ns->execute(); $ns->close();
    }
    $msg = 'Transcript of Records submitted! Student notified.';
}

// ── Handle SOA submission ──────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_soa'])) {
    $ticket_id  = intval($_POST['ticket_id']);
    $student_id = intval($_POST['student_user_id']);
    $ay=$_POST['soa_ay']??''; $sem=$_POST['soa_sem']??'';
    $tuition=floatval($_POST['soa_tuition']??0); $misc=floatval($_POST['soa_misc']??0); $other=floatval($_POST['soa_other']??0); $paid=floatval($_POST['soa_paid']??0);
    $total=$tuition+$misc+$other; $balance=max(0,$total-$paid);
    $pay_status=$balance==0?'paid':($paid>0?'partial':'unpaid');
    $fee_items=$_POST['soa_fees']??[]; $fee_json=json_encode($fee_items); $rmk=trim($_POST['soa_remarks']??'');
    $db->query("DELETE FROM soa_records WHERE ticket_id=$ticket_id");
    $sStmt=$db->prepare("INSERT INTO soa_records (ticket_id,student_id,teacher_id,academic_year,semester,tuition_fee,misc_fees,other_fees,total_assessment,amount_paid,balance,payment_status,fee_breakdown,remarks) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
    $sStmt->bind_param("iiissddddddsss",$ticket_id,$student_id,$user['id'],$ay,$sem,$tuition,$misc,$other,$total,$paid,$balance,$pay_status,$fee_json,$rmk);
    $sStmt->execute(); $sStmt->close();
    $db->query("UPDATE tickets SET status='ready',admin_remarks='Your SOA is ready. View and print from your dashboard.' WHERE id=$ticket_id");
    $tRow=$db->query("SELECT ticket_number,user_id FROM tickets WHERE id=$ticket_id")->fetch_assoc();
    if($tRow){$nm="✅ Your SOA for ticket {$tRow['ticket_number']} is ready!";$ns=$db->prepare("INSERT INTO notifications (user_id,ticket_id,message) VALUES (?,?,?)");$ns->bind_param("iis",$tRow['user_id'],$ticket_id,$nm);$ns->execute();$ns->close();}
    $msg='SOA submitted! Student notified.';
}

// ── Handle Study Load submission ───────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_studyload'])) {
    $ticket_id=$_POST['ticket_id']; $student_id=$_POST['student_user_id'];
    $ay=$_POST['sl_ay']??''; $sem=$_POST['sl_sem']??''; $course=trim($_POST['sl_course']??''); $yl=trim($_POST['sl_year_level']??''); $sec=trim($_POST['sl_section']??'');
    $subs=$_POST['sl_subjects']??[]; $subs_json=json_encode($subs); $total_units=array_sum(array_column($subs,'units')); $rmk=trim($_POST['sl_remarks']??'');
    $db->query("DELETE FROM study_load_records WHERE ticket_id=$ticket_id");
    $slStmt=$db->prepare("INSERT INTO study_load_records (ticket_id,student_id,teacher_id,academic_year,semester,course,year_level,section,subjects,total_units,remarks) VALUES (?,?,?,?,?,?,?,?,?,?,?)");
    $slStmt->bind_param("iiissssssis",$ticket_id,$student_id,$user['id'],$ay,$sem,$course,$yl,$sec,$subs_json,$total_units,$rmk);
    $slStmt->execute(); $slStmt->close();
    $db->query("UPDATE tickets SET status='ready',admin_remarks='Your Study Load is ready. View and print from your dashboard.' WHERE id=$ticket_id");
    $tRow=$db->query("SELECT ticket_number,user_id FROM tickets WHERE id=$ticket_id")->fetch_assoc();
    if($tRow){$nm="✅ Your Study Load for ticket {$tRow['ticket_number']} is ready!";$ns=$db->prepare("INSERT INTO notifications (user_id,ticket_id,message) VALUES (?,?,?)");$ns->bind_param("iis",$tRow['user_id'],$ticket_id,$nm);$ns->execute();$ns->close();}
    $msg='Study Load submitted! Student notified.';
}

// ── Handle Form 137 submission ─────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_form137'])) {
    $ticket_id=$_POST['ticket_id']; $student_id=$_POST['student_user_id'];
    $lrn=trim($_POST['f137_lrn']??''); $school=trim($_POST['f137_school']??''); $sy=trim($_POST['f137_sy']??'');
    $grade=trim($_POST['f137_grade_level']??''); $sec=trim($_POST['f137_section']??''); $gen_avg=floatval($_POST['f137_gen_avg']??0);
    $conduct=trim($_POST['f137_conduct']??''); $records=$_POST['f137_records']??[]; $rec_json=json_encode($records); $rmk=trim($_POST['f137_remarks']??'');
    $db->query("DELETE FROM form137_records WHERE ticket_id=$ticket_id");
    $fStmt=$db->prepare("INSERT INTO form137_records (ticket_id,student_id,teacher_id,lrn,school_name,school_year,grade_level,section,general_average,conduct_grade,records,remarks) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)");
    $fStmt->bind_param("iiisssssdss",$ticket_id,$student_id,$user['id'],$lrn,$school,$sy,$grade,$sec,$gen_avg,$conduct,$rec_json,$rmk);
    $fStmt->execute(); $fStmt->close();
    $db->query("UPDATE tickets SET status='ready',admin_remarks='Your Form 137 is ready. View from dashboard.' WHERE id=$ticket_id");
    $tRow=$db->query("SELECT ticket_number,user_id FROM tickets WHERE id=$ticket_id")->fetch_assoc();
    if($tRow){$nm="✅ Form 137 for ticket {$tRow['ticket_number']} is ready!";$ns=$db->prepare("INSERT INTO notifications (user_id,ticket_id,message) VALUES (?,?,?)");$ns->bind_param("iis",$tRow['user_id'],$ticket_id,$nm);$ns->execute();$ns->close();}
    $msg='Form 137 submitted! Student notified.';
}

// ── Handle Form 138 submission ─────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_form138'])) {
    $ticket_id=$_POST['ticket_id']; $student_id=$_POST['student_user_id'];
    $lrn=trim($_POST['f138_lrn']??''); $school=trim($_POST['f138_school']??''); $sy=trim($_POST['f138_sy']??'');
    $grade=trim($_POST['f138_grade_level']??''); $sec=trim($_POST['f138_section']??''); $gen_avg=floatval($_POST['f138_gen_avg']??0);
    $records=$_POST['f138_records']??[]; $rec_json=json_encode($records); $rmk=trim($_POST['f138_remarks']??'');
    $db->query("DELETE FROM form138_records WHERE ticket_id=$ticket_id");
    $fStmt=$db->prepare("INSERT INTO form138_records (ticket_id,student_id,teacher_id,lrn,school_name,school_year,grade_level,section,general_average,records,remarks) VALUES (?,?,?,?,?,?,?,?,?,?,?)");
    $fStmt->bind_param("iiisssssds",$ticket_id,$student_id,$user['id'],$lrn,$school,$sy,$grade,$sec,$gen_avg,$rec_json,$rmk);
    $fStmt->execute(); $fStmt->close();
    $db->query("UPDATE tickets SET status='ready',admin_remarks='Your Form 138 is ready. View from dashboard.' WHERE id=$ticket_id");
    $tRow=$db->query("SELECT ticket_number,user_id FROM tickets WHERE id=$ticket_id")->fetch_assoc();
    if($tRow){$nm="✅ Form 138 for ticket {$tRow['ticket_number']} is ready!";$ns=$db->prepare("INSERT INTO notifications (user_id,ticket_id,message) VALUES (?,?,?)");$ns->bind_param("iis",$tRow['user_id'],$ticket_id,$nm);$ns->execute();$ns->close();}
    $msg='Form 138 submitted! Student notified.';
}

// ── Handle ticket status update ────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_ticket_status'])) {
    $tid=intval($_POST['ticket_id']); $status=$_POST['status']??''; $rmk=trim($_POST['remarks']??'');
    $allowed=['approved','ready','claimed'];
    if(in_array($status,$allowed)){
        $rmkEsc=$db->real_escape_string($rmk);
        $db->query("UPDATE tickets SET status='$status'".($rmk?",admin_remarks='$rmkEsc'":'')." WHERE id=$tid AND assigned_teacher_id={$user['id']}");
        $tRow=$db->query("SELECT ticket_number,user_id FROM tickets WHERE id=$tid")->fetch_assoc();
        if($tRow){
            $labels=['approved'=>'Approved','ready'=>'Ready for Pickup','claimed'=>'Claimed'];
            $nm="Your ticket {$tRow['ticket_number']} status updated to: {$labels[$status]}.".($rmk?" Remarks: $rmk":'');
            $ns=$db->prepare("INSERT INTO notifications (user_id,ticket_id,message) VALUES (?,?,?)");
            $ns->bind_param("iis",$tRow['user_id'],$tid,$nm);
            $ns->execute();$ns->close();
        }
        $msg='Ticket status updated.';
    }
}

// ── Handle read message ────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['mark_read_teacher'])) {
    $mid = intval($_POST['message_id']);
    $db->query("UPDATE messages SET is_read=1 WHERE id=$mid AND receiver_id={$user['id']}");
}

$view   = $_GET['view']   ?? 'dashboard';
$filter = $_GET['filter'] ?? 'all';
$search = trim($_GET['s'] ?? '');

$teacherId = intval($user['id']);
$baseWhere = "t.assigned_teacher_id = $teacherId";

$totalAssigned = $db->query("SELECT COUNT(*) c FROM tickets t WHERE $baseWhere")->fetch_assoc()['c'];
$pendingCount  = $db->query("SELECT COUNT(*) c FROM tickets t WHERE $baseWhere AND t.status='pending'")->fetch_assoc()['c'];
$approvedCount = $db->query("SELECT COUNT(*) c FROM tickets t WHERE $baseWhere AND t.status='approved'")->fetch_assoc()['c'];
$readyCount    = $db->query("SELECT COUNT(*) c FROM tickets t WHERE $baseWhere AND t.status='ready'")->fetch_assoc()['c'];
$unreadMsgs    = $db->query("SELECT COUNT(*) c FROM messages WHERE receiver_id=$teacherId AND is_read=0")->fetch_assoc()['c'];

$tickets = [];
if ($view === 'tickets' || $view === 'dashboard') {
    $filterWhere = $filter !== 'all' ? "AND t.status='$filter'" : '';
    if ($search) $filterWhere .= " AND (t.ticket_number LIKE '%$search%' OR u.first_name LIKE '%$search%' OR u.last_name LIKE '%$search%')";
    $limit = $view === 'dashboard' ? 'LIMIT 8' : '';
    $tickets = $db->query("
        SELECT t.*, u.first_name, u.last_name, u.student_id AS student_code, u.email, u.course, u.year_level, u.school
        FROM tickets t
        JOIN users u ON t.user_id = u.id
        WHERE $baseWhere $filterWhere
        ORDER BY t.created_at DESC $limit
    ")->fetch_all(MYSQLI_ASSOC);
}

// Inbox messages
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
        WHERE m.sender_id=$teacherId OR m.receiver_id=$teacherId
        ORDER BY m.created_at DESC
    ")->fetch_all(MYSQLI_ASSOC);
}

$db->close();

$requestLabels = [
    'grades'=>'Grade Report','permit'=>'Enrollment Permit','tor'=>'Transcript of Records',
    'soa'=>'Statement of Account','study_load'=>'Study Load','form137'=>'Form 137',
    'form138'=>'Form 138','coe'=>'Certificate of Enrollment','good_moral'=>'Good Moral Certificate',
    'honorable'=>'Honorable Dismissal','diploma'=>'Diploma Replacement','other'=>'Other',
];

function sBadge($s) {
    $map = [
        'pending'  => ['bg'=>'rgba(245,166,35,0.15)','color'=>'#f5a623','label'=>'Pending'],
        'approved' => ['bg'=>'rgba(52,199,89,0.15)', 'color'=>'#34c759','label'=>'Approved'],
        'ready'    => ['bg'=>'rgba(0,122,255,0.15)', 'color'=>'#007aff','label'=>'Ready for Pickup'],
        'claimed'  => ['bg'=>'rgba(88,86,214,0.15)', 'color'=>'#5e5ce6','label'=>'Claimed'],
    ];
    $d = $map[$s] ?? $map['pending'];
    return "<span style='background:{$d['bg']};color:{$d['color']};padding:3px 10px;border-radius:50px;font-size:0.72rem;font-weight:700'>{$d['label']}</span>";
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Teacher Panel — RTS</title>
    <link href="https://fonts.googleapis.com/css2?family=Syne:wght@400;600;700;800&family=DM+Sans:wght@300;400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        :root{--primary:#0d1117;--secondary:#161b22;--sidebar:#0c1117;--card:#1c2128;--card2:#21262d;--accent:#0a84ff;--accent2:#30d158;--white:#e6edf3;--gray:#7d8590;--border:rgba(255,255,255,0.06);--hover:rgba(255,255,255,0.04);}
        *{margin:0;padding:0;box-sizing:border-box;}
        body{font-family:'DM Sans',sans-serif;background:var(--primary);color:var(--white);display:flex;min-height:100vh;}
        .sidebar{width:240px;flex-shrink:0;background:var(--sidebar);border-right:1px solid var(--border);display:flex;flex-direction:column;position:fixed;top:0;left:0;bottom:0;z-index:50;}
        .sidebar-logo{padding:1.4rem;display:flex;align-items:center;gap:10px;border-bottom:1px solid var(--border);text-decoration:none;}
        .logo-box{width:36px;height:36px;border-radius:10px;background:linear-gradient(135deg,var(--accent),var(--accent2));display:flex;align-items:center;justify-content:center;font-size:0.95rem;}
        .logo-text{font-family:'Syne',sans-serif;font-size:0.93rem;font-weight:800;color:var(--white);}
        .logo-sub{font-size:0.66rem;color:var(--gray);}
        .teacher-info{padding:0.9rem 1.4rem;border-bottom:1px solid var(--border);}
        .teacher-avatar{width:36px;height:36px;border-radius:50%;background:linear-gradient(135deg,var(--accent),var(--accent2));display:inline-flex;align-items:center;justify-content:center;font-family:'Syne',sans-serif;font-weight:800;font-size:0.88rem;color:white;}
        .teacher-badge{display:inline-block;font-size:0.64rem;padding:2px 7px;background:rgba(10,132,255,0.15);color:var(--accent);border-radius:50px;font-weight:700;text-transform:uppercase;}
        .nav-section{padding:0.8rem 1rem 0.3rem 1.4rem;font-size:0.63rem;text-transform:uppercase;letter-spacing:1.5px;color:var(--gray);font-weight:700;}
        .nav-item{display:flex;align-items:center;gap:10px;padding:0.58rem 1rem 0.58rem 1.4rem;margin:1px 0.5rem;border-radius:8px;text-decoration:none;color:var(--gray);font-size:0.84rem;font-weight:500;transition:all 0.2s;border:1px solid transparent;}
        .nav-item:hover{background:var(--hover);color:var(--white);}
        .nav-item.active{background:rgba(10,132,255,0.12);color:var(--accent);border-color:rgba(10,132,255,0.2);}
        .nav-item i{width:18px;text-align:center;font-size:0.88rem;}
        .nav-badge{margin-left:auto;background:rgba(255,59,48,0.8);color:white;font-size:0.62rem;font-weight:800;padding:2px 7px;border-radius:50px;}
        .main{margin-left:240px;flex:1;display:flex;flex-direction:column;}
        .topbar{height:56px;padding:0 2rem;display:flex;align-items:center;justify-content:space-between;background:var(--secondary);border-bottom:1px solid var(--border);position:sticky;top:0;z-index:40;}
        .topbar-title{font-family:'Syne',sans-serif;font-size:1.04rem;font-weight:700;}
        .content{flex:1;padding:1.8rem;}

        .stats-row{display:grid;grid-template-columns:repeat(auto-fit,minmax(165px,1fr));gap:1rem;margin-bottom:1.8rem;}
        .stat-card{background:var(--card);border:1px solid var(--border);border-radius:12px;padding:1.2rem 1.4rem;display:flex;align-items:center;justify-content:space-between;}
        .stat-val{font-family:'Syne',sans-serif;font-size:1.8rem;font-weight:800;}
        .stat-lbl{font-size:0.74rem;color:var(--gray);margin-top:2px;}
        .stat-icon{width:44px;height:44px;border-radius:10px;display:flex;align-items:center;justify-content:center;font-size:1.1rem;}
        .card{background:var(--card);border:1px solid var(--border);border-radius:12px;overflow:hidden;}
        .card-header{padding:1.1rem 1.4rem;border-bottom:1px solid var(--border);display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:0.8rem;}
        .card-title{font-family:'Syne',sans-serif;font-size:0.94rem;font-weight:700;}
        .search-form{display:flex;gap:0.5rem;}
        .search-input{padding:0.48rem 0.9rem;background:var(--card2);border:1px solid var(--border);border-radius:8px;color:var(--white);font-size:0.82rem;outline:none;width:195px;}
        .search-input:focus{border-color:var(--accent);}
        .search-btn{padding:0.48rem 0.9rem;background:var(--accent);border:none;border-radius:8px;color:white;cursor:pointer;}
        .ftab{padding:0.32rem 0.85rem;border-radius:6px;font-size:0.77rem;font-weight:600;text-decoration:none;border:1px solid;transition:all 0.2s;}
        .table-wrap{overflow-x:auto;}
        table{width:100%;border-collapse:collapse;}
        th{padding:0.62rem 1rem;text-align:left;font-size:0.71rem;text-transform:uppercase;letter-spacing:0.5px;color:var(--gray);font-weight:700;border-bottom:1px solid var(--border);white-space:nowrap;}
        td{padding:0.75rem 1rem;border-bottom:1px solid var(--border);font-size:0.83rem;color:rgba(230,237,243,0.85);vertical-align:middle;}
        tr:last-child td{border-bottom:none;}
        tr:hover td{background:var(--hover);}
        .tnum{font-family:'Syne',sans-serif;font-size:0.74rem;font-weight:700;color:var(--accent);}
        .action-btn{padding:0.28rem 0.75rem;border-radius:6px;font-size:0.74rem;font-weight:600;border:none;cursor:pointer;transition:all 0.2s;margin-right:3px;display:inline-flex;align-items:center;gap:4px;}
        .btn-grade{background:rgba(48,209,88,0.15);color:#30d158;}.btn-grade:hover{background:rgba(48,209,88,0.3);}
        .btn-edit{background:rgba(10,132,255,0.15);color:var(--accent);}.btn-edit:hover{background:rgba(10,132,255,0.3);}
        .btn-doc{background:rgba(245,166,35,0.15);color:#f5a623;}.btn-doc:hover{background:rgba(245,166,35,0.3);}
        .btn-warn{background:rgba(255,59,48,0.12);color:#ff6b6b;}.btn-warn:hover{background:rgba(255,59,48,0.25);}
        .alert-s{padding:0.75rem 1rem;border-radius:8px;font-size:0.85rem;margin-bottom:1.2rem;background:rgba(52,199,89,0.1);border:1px solid rgba(52,199,89,0.25);color:#30d158;}
        .alert-e{padding:0.75rem 1rem;border-radius:8px;font-size:0.85rem;margin-bottom:1.2rem;background:rgba(255,59,48,0.1);border:1px solid rgba(255,59,48,0.25);color:#ff6b6b;}
        .empty-state{text-align:center;padding:3rem;color:var(--gray);}
        .empty-state i{font-size:2.5rem;opacity:0.3;display:block;margin-bottom:1rem;}
        .assign-info{display:flex;flex-wrap:wrap;gap:0.4rem;margin-bottom:1.4rem;}
        .assign-chip{padding:3px 10px;border-radius:6px;font-size:0.72rem;font-weight:600;background:rgba(10,132,255,0.12);border:1px solid rgba(10,132,255,0.2);color:#60a5fa;}

        /* ── MODAL ── */
        .modal-overlay{display:none;position:fixed;inset:0;background:rgba(0,0,0,0.82);z-index:1000;align-items:flex-start;justify-content:center;overflow-y:auto;padding:2rem 1rem;}
        .modal-overlay.open{display:flex;}
        .modal{background:var(--secondary);border:1px solid var(--border);border-radius:16px;padding:2rem;width:820px;max-width:98vw;margin:auto;}
        .modal-sm{width:480px;}
        .modal-title{font-family:'Syne',sans-serif;font-size:1.1rem;font-weight:800;margin-bottom:0.3rem;}
        .modal-sub{font-size:0.8rem;color:var(--gray);margin-bottom:1.4rem;}
        .modal-grid{display:grid;grid-template-columns:1fr 1fr;gap:0.8rem;margin-bottom:0.8rem;}
        .modal-full{grid-column:1/-1;}
        .fi{margin-bottom:0.8rem;}
        .fi label{display:block;font-size:0.75rem;font-weight:700;color:var(--gray);margin-bottom:0.3rem;text-transform:uppercase;letter-spacing:0.4px;}
        .fi input,.fi select,.fi textarea{width:100%;padding:0.55rem 0.8rem;background:rgba(255,255,255,0.05);border:1px solid var(--border);border-radius:8px;color:var(--white);font-size:0.85rem;font-family:'DM Sans',sans-serif;outline:none;}
        .fi input:focus,.fi select:focus,.fi textarea:focus{border-color:var(--accent);}
        .fi select option{background:var(--secondary);}
        .doc-table{width:100%;border-collapse:collapse;margin-bottom:0.8rem;}
        .doc-table th{padding:0.42rem 0.5rem;text-align:left;font-size:0.67rem;text-transform:uppercase;color:var(--gray);font-weight:700;border-bottom:1px solid var(--border);}
        .doc-table td{padding:0.32rem 0.32rem;border-bottom:1px solid rgba(255,255,255,0.03);}
        .di{width:100%;padding:0.38rem 0.52rem;background:rgba(255,255,255,0.05);border:1px solid var(--border);border-radius:6px;color:var(--white);font-size:0.8rem;font-family:'DM Sans',sans-serif;outline:none;}
        .di:focus{border-color:var(--accent);}
        .di-center{text-align:center;}
        .add-row-btn{padding:0.42rem 0.9rem;background:rgba(48,209,88,0.1);border:1px dashed rgba(48,209,88,0.3);border-radius:7px;color:#30d158;font-size:0.8rem;font-weight:600;cursor:pointer;margin-bottom:0.8rem;}
        .add-sem-btn{padding:0.42rem 0.9rem;background:rgba(10,132,255,0.1);border:1px dashed rgba(10,132,255,0.3);border-radius:7px;color:var(--accent);font-size:0.8rem;font-weight:600;cursor:pointer;margin-bottom:0.8rem;}
        .remove-row{background:none;border:none;color:var(--gray);cursor:pointer;padding:2px 6px;border-radius:4px;font-size:0.8rem;}
        .remove-row:hover{color:#ff3b30;background:rgba(255,59,48,0.1);}
        .modal-btns{display:flex;gap:0.8rem;justify-content:flex-end;margin-top:1rem;}
        .modal-cancel{padding:0.58rem 1.3rem;background:var(--card2);border:1px solid var(--border);border-radius:8px;color:var(--gray);cursor:pointer;font-size:0.85rem;}
        .modal-save{padding:0.58rem 1.3rem;background:linear-gradient(135deg,var(--accent),#005ec2);border:none;border-radius:8px;color:white;font-weight:700;font-family:'Syne',sans-serif;cursor:pointer;font-size:0.85rem;}
        .modal-warn{padding:0.58rem 1.3rem;background:linear-gradient(135deg,#e94560,#c73652);border:none;border-radius:8px;color:white;font-weight:700;font-family:'Syne',sans-serif;cursor:pointer;font-size:0.85rem;}
        .info-box{background:rgba(245,166,35,0.07);border:1px solid rgba(245,166,35,0.15);border-radius:8px;padding:0.7rem 1rem;font-size:0.79rem;color:rgba(230,237,243,0.6);margin-bottom:0.9rem;}
        .warn-box{background:rgba(255,59,48,0.07);border:1px solid rgba(255,59,48,0.2);border-radius:8px;padding:0.7rem 1rem;font-size:0.82rem;color:rgba(230,237,243,0.75);margin-bottom:0.9rem;}
        .sem-block{background:rgba(255,255,255,0.02);border:1px solid var(--border);border-radius:10px;padding:0.9rem;margin-bottom:0.9rem;}
        .sem-block-header{display:flex;align-items:center;gap:0.8rem;margin-bottom:0.8rem;}
        .soa-totals{background:rgba(10,132,255,0.06);border:1px solid rgba(10,132,255,0.15);border-radius:10px;padding:0.9rem;margin-bottom:0.9rem;}
        .soa-total-row{display:flex;justify-content:space-between;align-items:center;padding:0.32rem 0;border-bottom:1px solid rgba(255,255,255,0.04);font-size:0.84rem;}
        .soa-total-row:last-child{border-bottom:none;font-weight:700;font-size:0.94rem;color:var(--accent);}
        .status-modal label{display:block;font-size:0.79rem;font-weight:600;color:rgba(230,237,243,0.6);margin-bottom:0.38rem;}
        .status-modal select,.status-modal textarea{width:100%;padding:0.68rem 1rem;background:rgba(255,255,255,0.04);border:1.5px solid var(--border);border-radius:8px;color:var(--white);font-family:'DM Sans',sans-serif;font-size:0.87rem;outline:none;margin-bottom:0.9rem;-webkit-appearance:none;appearance:none;}
        .status-modal select:focus,.status-modal textarea:focus{border-color:var(--accent);}
        .status-modal select option{background:var(--secondary);}

        /* messages */
        .msg-card{background:var(--card);border:1px solid var(--border);border-radius:10px;padding:0.9rem 1.1rem;margin-bottom:0.7rem;transition:all 0.2s;cursor:pointer;}
        .msg-card:hover{border-color:rgba(255,255,255,0.1);}
        .msg-card.unread{border-left:3px solid var(--accent);}
        .msg-from{font-weight:600;font-size:0.84rem;}
        .msg-subject{font-size:0.81rem;color:var(--gray);margin-top:2px;}
        .msg-preview{font-size:0.77rem;color:var(--gray);margin-top:3px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;}
        .msg-time{font-size:0.71rem;color:var(--gray);}
        .msg-body-full{font-size:0.85rem;line-height:1.6;color:rgba(230,237,243,0.85);white-space:pre-wrap;}
        .ticket-ref{display:inline-flex;align-items:center;gap:5px;padding:2px 8px;border-radius:50px;background:rgba(245,166,35,0.1);color:#f5a623;font-size:0.72rem;font-weight:700;}
    </style>
</head>
<body>

<div class="sidebar">
    <a href="teacher.php" class="sidebar-logo">
        <div class="logo-box"><i class="fas fa-chalkboard-teacher"></i></div>
        <div><div class="logo-text">RTS Teacher</div><div class="logo-sub">Faculty Portal</div></div>
    </a>
    <div class="teacher-info">
        <div style="display:flex;align-items:center;gap:10px">
            <div class="teacher-avatar"><?= strtoupper(substr($user['name'],0,1)) ?></div>
            <div>
                <div style="font-size:0.84rem;font-weight:600"><?= htmlspecialchars($user['name']) ?></div>
                <div class="teacher-badge"><i class="fas fa-chalkboard" style="margin-right:3px"></i>Teacher</div>
            </div>
        </div>
    </div>
    <nav style="flex:1;overflow-y:auto;padding:0.5rem 0">
        <div class="nav-section">Overview</div>
        <a href="teacher.php?view=dashboard" class="nav-item <?= $view==='dashboard'?'active':'' ?>"><i class="fas fa-gauge-high"></i> Dashboard</a>
        <a href="teacher.php?view=messages"  class="nav-item <?= $view==='messages'?'active':'' ?>">
            <i class="fas fa-envelope"></i> Inbox
            <?php if ($unreadMsgs > 0): ?><span class="nav-badge"><?= $unreadMsgs ?></span><?php endif; ?>
        </a>
        <div class="nav-section" style="margin-top:0.5rem">My Requests</div>
        <a href="teacher.php?view=tickets&filter=all"      class="nav-item <?= ($view==='tickets'&&$filter==='all')     ?'active':'' ?>"><i class="fas fa-ticket"></i> All Requests</a>
        <a href="teacher.php?view=tickets&filter=pending"  class="nav-item <?= ($view==='tickets'&&$filter==='pending') ?'active':'' ?>">
            <i class="fas fa-clock" style="color:#f5a623"></i> Pending
            <?php if ($pendingCount > 0): ?><span class="nav-badge"><?= $pendingCount ?></span><?php endif; ?>
        </a>
        <a href="teacher.php?view=tickets&filter=approved" class="nav-item <?= ($view==='tickets'&&$filter==='approved')?'active':'' ?>"><i class="fas fa-check" style="color:#30d158"></i> Approved</a>
        <a href="teacher.php?view=tickets&filter=ready"    class="nav-item <?= ($view==='tickets'&&$filter==='ready')   ?'active':'' ?>"><i class="fas fa-circle-check" style="color:#0a84ff"></i> Ready</a>
        <div class="nav-section" style="margin-top:0.5rem">Account</div>
        <a href="logout.php" class="nav-item"><i class="fas fa-sign-out-alt" style="color:#ff3b30"></i> Sign Out</a>
    </nav>
</div>

<div class="main">
    <div class="topbar">
        <div class="topbar-title"><i class="fas fa-chalkboard-teacher" style="margin-right:8px;color:var(--accent)"></i>Teacher Panel</div>
        <div style="display:flex;align-items:center;gap:1rem">
            <span style="background:rgba(10,132,255,0.15);color:var(--accent);font-size:0.72rem;font-weight:700;padding:3px 10px;border-radius:50px;text-transform:uppercase"><i class="fas fa-star" style="margin-right:4px"></i>Faculty</span>
            <span style="font-size:0.82rem;color:var(--gray)"><?= htmlspecialchars($user['name']) ?></span>
        </div>
    </div>

    <div class="content">
        <?php if ($msg): ?>
        <div class="alert-s"><i class="fas fa-circle-check" style="margin-right:8px"></i><?= htmlspecialchars($msg) ?></div>
        <?php endif; ?>
        <?php if ($err): ?>
        <div class="alert-e"><i class="fas fa-circle-exclamation" style="margin-right:8px"></i><?= htmlspecialchars($err) ?></div>
        <?php endif; ?>

        <!-- Assignment chips -->
        <?php if (!empty($assignedTypes)): ?>
        <div style="margin-bottom:1.2rem">
            <div style="font-size:0.7rem;color:var(--gray);margin-bottom:0.5rem;text-transform:uppercase;letter-spacing:1px;font-weight:700">Your Assignments</div>
            <div class="assign-info">
                <?php foreach ($assignedTypes as $a): ?>
                <span class="assign-chip">
                    <?= htmlspecialchars($requestLabels[$a['request_type']]??$a['request_type']) ?>
                    <?php if ($a['year_level'] || $a['section']): ?>
                    — <?= htmlspecialchars(implode(' · ', array_filter([$a['year_level'],$a['section']]))) ?>
                    <?php endif; ?>
                </span>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>

        <?php if ($view === 'dashboard'): ?>
        <div style="margin-bottom:1.4rem">
            <h1 style="font-family:'Syne',sans-serif;font-size:1.4rem;font-weight:800">Welcome, <?= htmlspecialchars(explode(' ', $user['name'])[0]) ?>! 👋</h1>
            <p style="color:var(--gray);margin-top:4px;font-size:0.88rem">Student requests assigned to you appear below.</p>
        </div>
        <div class="stats-row">
            <div class="stat-card"><div><div class="stat-val"><?= $totalAssigned ?></div><div class="stat-lbl">Total Assigned</div></div><div class="stat-icon" style="background:rgba(10,132,255,0.12)"><i class="fas fa-ticket" style="color:var(--accent)"></i></div></div>
            <div class="stat-card"><div><div class="stat-val"><?= $pendingCount ?></div><div class="stat-lbl">Pending</div></div><div class="stat-icon" style="background:rgba(245,166,35,0.12)"><i class="fas fa-clock" style="color:#f5a623"></i></div></div>
            <div class="stat-card"><div><div class="stat-val"><?= $approvedCount ?></div><div class="stat-lbl">Approved</div></div><div class="stat-icon" style="background:rgba(52,199,89,0.12)"><i class="fas fa-check" style="color:#30d158"></i></div></div>
            <div class="stat-card"><div><div class="stat-val"><?= $readyCount ?></div><div class="stat-lbl">Ready</div></div><div class="stat-icon" style="background:rgba(10,132,255,0.12)"><i class="fas fa-circle-check" style="color:var(--accent)"></i></div></div>
        </div>
        <?php endif; ?>

        <?php if ($view === 'messages'): ?>
        <div style="margin-bottom:1.5rem">
            <h1 style="font-family:'Syne',sans-serif;font-size:1.4rem;font-weight:800">Messages / Inbox</h1>
            <p style="color:var(--gray);margin-top:4px;font-size:0.88rem">Messages from the Registrar.</p>
        </div>
        <?php if (empty($messages)): ?>
        <div class="empty-state" style="border:1px solid var(--border);border-radius:12px"><i class="fas fa-inbox"></i><p>No messages yet.</p></div>
        <?php else: ?>
        <?php foreach ($messages as $m):
            $isUnread  = !$m['is_read'] && $m['receiver_id'] == $user['id'];
            $isSentByMe = $m['sender_id'] == $user['id'];
            $otherName  = $isSentByMe ? ('Registrar') : ('Registrar');
        ?>
        <div class="msg-card <?= $isUnread ? 'unread' : '' ?>"
             onclick="openReadMsg(<?= $m['id'] ?>,'<?= addslashes($otherName) ?>','<?= addslashes($m['subject']??'') ?>',`<?= addslashes($m['body']) ?>`, '<?= $m['ticket_number']??'' ?>', '<?= date('M d, Y g:i A', strtotime($m['created_at'])) ?>', <?= $isUnread ? 'true' : 'false' ?>)">
            <div style="display:flex;justify-content:space-between;align-items:center">
                <div class="msg-from">
                    <?= $isSentByMe ? '→ Registrar (Sent)' : '← Registrar' ?>
                    <?php if ($isUnread): ?><span style="display:inline-block;width:7px;height:7px;border-radius:50%;background:var(--accent);margin-left:6px;vertical-align:middle"></span><?php endif; ?>
                </div>
                <div class="msg-time"><?= date('M d, Y g:i A', strtotime($m['created_at'])) ?></div>
            </div>
            <div class="msg-subject"><?= htmlspecialchars($m['subject'] ?? '(no subject)') ?></div>
            <?php if ($m['ticket_number']): ?>
            <span class="ticket-ref"><i class="fas fa-ticket"></i><?= htmlspecialchars($m['ticket_number']) ?></span>
            <?php endif; ?>
            <div class="msg-preview"><?= htmlspecialchars($m['body']) ?></div>
        </div>
        <?php endforeach; ?>
        <?php endif; ?>
        <?php endif; ?>

        <?php if ($view === 'dashboard' || $view === 'tickets'): ?>
        <div class="card">
            <div class="card-header">
                <span class="card-title"><i class="fas fa-ticket" style="margin-right:8px;color:var(--accent)"></i><?= $view==='dashboard' ? 'Recent Requests' : 'Student Requests' ?></span>
                <?php if ($view === 'tickets'): ?>
                <form class="search-form" method="GET">
                    <input type="hidden" name="view" value="tickets">
                    <input type="hidden" name="filter" value="<?= htmlspecialchars($filter) ?>">
                    <input type="text" name="s" class="search-input" placeholder="Search…" value="<?= htmlspecialchars($search) ?>">
                    <button type="submit" class="search-btn"><i class="fas fa-search"></i></button>
                </form>
                <?php else: ?>
                <a href="teacher.php?view=tickets" style="font-size:0.8rem;color:var(--accent);text-decoration:none">View All →</a>
                <?php endif; ?>
            </div>
            <?php if ($view === 'tickets'): ?>
            <div style="padding:0.8rem 1.4rem;border-bottom:1px solid var(--border);display:flex;gap:0.5rem;flex-wrap:wrap">
                <?php
                $ftabs=['all'=>'All','pending'=>'Pending','approved'=>'Approved','ready'=>'Ready','claimed'=>'Claimed'];
                $ftc  =['all'=>'#8892a4','pending'=>'#f5a623','approved'=>'#30d158','ready'=>'#0a84ff','claimed'=>'#5e5ce6'];
                foreach ($ftabs as $fk=>$fl) {
                    $act=($filter===$fk); $c=$ftc[$fk];
                    $st=$act?"background:rgba(0,0,0,0.2);color:$c;border-color:$c":"background:transparent;color:var(--gray);border-color:var(--border)";
                    echo "<a href='teacher.php?view=tickets&filter=$fk' class='ftab' style='$st'>$fl</a>";
                }
                ?>
            </div>
            <?php endif; ?>
            <div class="table-wrap">
                <?php if (empty($tickets)): ?>
                <div class="empty-state"><i class="fas fa-inbox"></i><p>No requests assigned to you yet.</p></div>
                <?php else: ?>
                <table>
                    <thead>
                        <tr><th>Ticket #</th><th>Student</th><th>Request Type</th><th>Sem / SY</th><th>Date</th><th>Status</th><th>Actions</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($tickets as $t):
                            $rt   = $t['request_type'];
                            $sid  = $t['id'];
                            $suid = $t['user_id'];
                            $tnum = $t['ticket_number'];
                            $sname= addslashes($t['first_name'].' '.$t['last_name']);
                            $sem  = htmlspecialchars($t['semester']??'');
                            $sy   = htmlspecialchars($t['school_year']??'');
                            $course = addslashes($t['course']??'');
                            $yl   = addslashes($t['year_level']??'');
                        ?>
                        <tr>
                            <td><span class="tnum"><?= htmlspecialchars($t['ticket_number']) ?></span></td>
                            <td>
                                <div style="font-weight:600;font-size:0.85rem"><?= htmlspecialchars($t['first_name'].' '.$t['last_name']) ?></div>
                                <div style="font-size:0.74rem;color:var(--gray)"><?= htmlspecialchars($t['student_code']) ?> · <?= htmlspecialchars($t['course']??'') ?></div>
                                <?php if ($t['year_level']): ?>
                                <div style="font-size:0.71rem;color:var(--accent)"><?= htmlspecialchars($t['year_level']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td style="font-size:0.82rem"><?= htmlspecialchars($requestLabels[$rt]??$rt) ?></td>
                            <td style="font-size:0.79rem;color:var(--gray)"><?= htmlspecialchars(($t['semester']??'—').' / '.($t['school_year']??'—')) ?></td>
                            <td style="font-size:0.79rem;color:var(--gray)"><?= date('M d, Y', strtotime($t['created_at'])) ?></td>
                            <td><?= sBadge($t['status']) ?></td>
                            <td>
                                <?php if ($rt === 'grades'): ?>
                                <button class="action-btn btn-grade" onclick="openGradeModal(<?= $sid ?>,'<?= $tnum ?>','<?= $sname ?>',<?= $suid ?>,'<?= $sem ?>','<?= $sy ?>')">
                                    <i class="fas fa-star-half-stroke"></i>Grades
                                </button>
                                <button class="action-btn btn-warn" onclick="openNoRecordModal(<?= $sid ?>,'<?= $tnum ?>','<?= $sname ?>')">
                                    <i class="fas fa-triangle-exclamation"></i>No Record
                                </button>
                                <?php elseif ($rt === 'permit'): ?>
                                <button class="action-btn btn-doc" onclick="openPermitModal(<?= $sid ?>,'<?= $tnum ?>','<?= $sname ?>',<?= $suid ?>,'<?= $sem ?>','<?= $sy ?>','<?= $course ?>','<?= $yl ?>')">
                                    <i class="fas fa-id-badge"></i>Issue Permit
                                </button>
                                <?php elseif ($rt === 'tor'): ?>
                                <button class="action-btn btn-doc" onclick="openTorModal(<?= $sid ?>,'<?= $tnum ?>','<?= $sname ?>',<?= $suid ?>)">
                                    <i class="fas fa-scroll"></i>Issue TOR
                                </button>
                                <?php elseif ($rt === 'soa'): ?>
                                <button class="action-btn btn-doc" onclick="openSoaModal(<?= $sid ?>,'<?= $tnum ?>','<?= $sname ?>',<?= $suid ?>,'<?= $sem ?>','<?= $sy ?>')">
                                    <i class="fas fa-receipt"></i>Issue SOA
                                </button>
                                <?php elseif ($rt === 'study_load'): ?>
                                <button class="action-btn btn-doc" onclick="openStudyLoadModal(<?= $sid ?>,'<?= $tnum ?>','<?= $sname ?>',<?= $suid ?>,'<?= $sem ?>','<?= $sy ?>','<?= $course ?>','<?= $yl ?>')">
                                    <i class="fas fa-calendar-days"></i>Study Load
                                </button>
                                <?php elseif ($rt === 'form137'): ?>
                                <button class="action-btn btn-doc" onclick="openForm137Modal(<?= $sid ?>,'<?= $tnum ?>','<?= $sname ?>',<?= $suid ?>,'<?= $sy ?>')">
                                    <i class="fas fa-file-lines"></i>Form 137
                                </button>
                                <?php elseif ($rt === 'form138'): ?>
                                <button class="action-btn btn-doc" onclick="openForm138Modal(<?= $sid ?>,'<?= $tnum ?>','<?= $sname ?>',<?= $suid ?>,'<?= $sy ?>')">
                                    <i class="fas fa-file-certificate"></i>Form 138
                                </button>
                                <?php endif; ?>
                                <button class="action-btn btn-edit" onclick="openStatusModal(<?= $sid ?>,'<?= $tnum ?>','<?= $t['status'] ?>','<?= addslashes($t['admin_remarks']??'') ?>')">
                                    <i class="fas fa-pen"></i>Status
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

<!-- ══ NO RECORD MODAL ══════════════════════════════════════════════════════ -->
<div class="modal-overlay" id="noRecordModal">
    <div class="modal modal-sm">
        <div class="modal-title"><i class="fas fa-triangle-exclamation" style="margin-right:8px;color:#f5a623"></i>No Grade Record Found</div>
        <div class="warn-box">
            <i class="fas fa-info-circle" style="color:#f5a623;margin-right:6px"></i>
            Use this if the student has no grade record in the system. A message will be sent automatically to the <strong>Registrar</strong> to inform them.
        </div>
        <form method="POST">
            <input type="hidden" name="no_record_msg" value="1">
            <input type="hidden" name="ticket_id"     id="nrTicketId">
            <input type="hidden" name="ticket_number" id="nrTicketNum">
            <input type="hidden" name="student_name"  id="nrStudentName">
            <div class="fi">
                <label>Message to Registrar *</label>
                <textarea name="msg_body" id="nrMsgBody" rows="5" required
                          placeholder="e.g. The student [name] has requested a grade report via ticket [number], but no grade record exists in the system. Please advise."></textarea>
            </div>
            <div class="modal-btns">
                <button type="button" class="modal-cancel" onclick="closeModal('noRecordModal')">Cancel</button>
                <button type="submit" class="modal-warn"><i class="fas fa-paper-plane" style="margin-right:6px"></i>Send to Registrar</button>
            </div>
        </form>
    </div>
</div>

<!-- ══ READ MESSAGE MODAL ══════════════════════════════════════════════════ -->
<div class="modal-overlay" id="readMsgModalT">
    <div class="modal modal-sm">
        <div class="modal-title" id="tReadFrom" style="color:var(--accent)">—</div>
        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:0.8rem;flex-wrap:wrap;gap:0.4rem">
            <div id="tReadSubject" style="font-size:0.87rem;color:rgba(230,237,243,0.7)"></div>
            <div id="tReadTime" style="font-size:0.73rem;color:var(--gray)"></div>
        </div>
        <div id="tReadTicket" style="margin-bottom:0.7rem"></div>
        <div style="background:rgba(255,255,255,0.03);border:1px solid var(--border);border-radius:8px;padding:1rem">
            <div class="msg-body-full" id="tReadBody"></div>
        </div>
        <div class="modal-btns"><button type="button" class="modal-cancel" onclick="closeModal('readMsgModalT')">Close</button></div>
    </div>
    <form method="POST" id="tMarkReadForm" style="display:none">
        <input type="hidden" name="mark_read_teacher" value="1">
        <input type="hidden" name="message_id" id="tMarkReadId">
    </form>
</div>

<!-- ══ STATUS MODAL ════════════════════════════════════════════════════════ -->
<div class="modal-overlay" id="statusModal">
    <div class="modal modal-sm status-modal">
        <div class="modal-title"><i class="fas fa-pen" style="margin-right:8px;color:var(--accent)"></i>Update Ticket Status</div>
        <div style="font-size:0.8rem;color:var(--gray);margin-bottom:1.2rem" id="statusModalSub">—</div>
        <form method="POST">
            <input type="hidden" name="update_ticket_status" value="1">
            <input type="hidden" name="ticket_id" id="statusTicketId">
            <label>Status *</label>
            <select name="status" id="statusSelect">
                <option value="approved">Approved</option>
                <option value="ready">Ready for Pickup</option>
                <option value="claimed">Claimed</option>
            </select>
            <label>Remarks (optional)</label>
            <textarea name="remarks" id="statusRemarks" rows="3" placeholder="Notes for the student…"></textarea>
            <div class="modal-btns">
                <button type="button" class="modal-cancel" onclick="closeModal('statusModal')">Cancel</button>
                <button type="submit" class="modal-save"><i class="fas fa-check" style="margin-right:6px"></i>Save</button>
            </div>
        </form>
    </div>
</div>

<!-- ══ GRADE MODAL ═════════════════════════════════════════════════════════ -->
<div class="modal-overlay" id="gradeModal">
    <div class="modal">
        <div class="modal-title"><i class="fas fa-star-half-stroke" style="margin-right:8px;color:#30d158"></i>Submit Grades</div>
        <div class="modal-sub" id="gradeModalSub"></div>
        <form method="POST" id="gradeForm">
            <input type="hidden" name="submit_grades" value="1">
            <input type="hidden" name="ticket_id" id="gradeTicketId">
            <input type="hidden" name="student_user_id" id="gradeStudentUserId">
            <div class="table-wrap" style="margin-bottom:0.8rem">
                <table class="doc-table" id="gradesTable">
                    <thead><tr><th>Code</th><th style="min-width:130px">Subject *</th><th>Grade *</th><th>Units</th><th>Semester</th><th>School Year</th><th></th></tr></thead>
                    <tbody id="gradesBody"></tbody>
                </table>
            </div>
            <button type="button" class="add-row-btn" onclick="addGradeRow()"><i class="fas fa-plus" style="margin-right:5px"></i>Add Subject</button>
            <div class="info-box"><i class="fas fa-info-circle" style="color:#f5a623;margin-right:6px"></i>Grade scale: 1.00 (Excellent) — 5.00 (Failed). Grades above 3.00 are FAILED. Student can view &amp; print once submitted.</div>
            <div class="modal-btns">
                <button type="button" class="modal-cancel" onclick="closeModal('gradeModal')">Cancel</button>
                <button type="submit" class="modal-save"><i class="fas fa-check" style="margin-right:6px"></i>Submit Grades</button>
            </div>
        </form>
    </div>
</div>

<!-- ══ ENROLLMENT PERMIT MODAL ═════════════════════════════════════════════ -->
<div class="modal-overlay" id="permitModal">
    <div class="modal">
        <div class="modal-title"><i class="fas fa-id-badge" style="margin-right:8px;color:#f5a623"></i>Issue Enrollment Permit</div>
        <div class="modal-sub" id="permitModalSub"></div>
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
            <div style="font-size:0.76rem;font-weight:700;color:var(--gray);text-transform:uppercase;letter-spacing:0.5px;margin-bottom:0.5rem">Subjects</div>
            <table class="doc-table"><thead><tr><th>Code</th><th>Subject *</th><th>Units</th><th>Days</th><th>Time</th><th>Room</th><th>Instructor</th><th></th></tr></thead><tbody id="permitSubjectsBody"></tbody></table>
            <button type="button" class="add-row-btn" onclick="addPermitRow()"><i class="fas fa-plus" style="margin-right:5px"></i>Add Subject</button>
            <div class="fi"><label>Remarks</label><textarea name="permit_remarks" rows="2"></textarea></div>
            <div class="modal-btns"><button type="button" class="modal-cancel" onclick="closeModal('permitModal')">Cancel</button><button type="submit" class="modal-save"><i class="fas fa-paper-plane" style="margin-right:6px"></i>Issue Permit</button></div>
        </form>
    </div>
</div>

<!-- ══ TOR MODAL ═══════════════════════════════════════════════════════════ -->
<div class="modal-overlay" id="torModal">
    <div class="modal">
        <div class="modal-title"><i class="fas fa-scroll" style="margin-right:8px;color:#af52de"></i>Issue Transcript of Records</div>
        <div class="modal-sub" id="torModalSub"></div>
        <form method="POST" id="torForm">
            <input type="hidden" name="submit_tor" value="1">
            <input type="hidden" name="ticket_id" id="torTicketId">
            <input type="hidden" name="student_user_id" id="torStudentUserId">
            <div id="torSemestersContainer"></div>
            <button type="button" class="add-sem-btn" onclick="addTorSemester()"><i class="fas fa-plus" style="margin-right:5px"></i>Add Semester Block</button>
            <div class="fi"><label>Remarks</label><textarea name="tor_remarks" rows="2"></textarea></div>
            <div class="info-box"><i class="fas fa-info-circle" style="color:#f5a623;margin-right:6px"></i>GPA is computed automatically. Student is notified on submit.</div>
            <div class="modal-btns"><button type="button" class="modal-cancel" onclick="closeModal('torModal')">Cancel</button><button type="submit" class="modal-save"><i class="fas fa-paper-plane" style="margin-right:6px"></i>Submit TOR</button></div>
        </form>
    </div>
</div>

<!-- ══ SOA MODAL ═══════════════════════════════════════════════════════════ -->
<div class="modal-overlay" id="soaModal">
    <div class="modal">
        <div class="modal-title"><i class="fas fa-receipt" style="margin-right:8px;color:#e94560"></i>Issue Statement of Account</div>
        <div class="modal-sub" id="soaModalSub"></div>
        <form method="POST" id="soaForm">
            <input type="hidden" name="submit_soa" value="1">
            <input type="hidden" name="ticket_id" id="soaTicketId">
            <input type="hidden" name="student_user_id" id="soaStudentUserId">
            <div class="modal-grid">
                <div class="fi"><label>Academic Year</label><input type="text" name="soa_ay" id="soaAY" placeholder="2024-2025"></div>
                <div class="fi"><label>Semester</label><select name="soa_sem" id="soaSem"><option>1st Semester</option><option>2nd Semester</option><option>Summer</option></select></div>
            </div>
            <div style="font-size:0.76rem;font-weight:700;color:var(--gray);text-transform:uppercase;letter-spacing:0.5px;margin-bottom:0.5rem">Fee Breakdown</div>
            <table class="doc-table"><thead><tr><th>Description *</th><th>Amount (₱) *</th><th></th></tr></thead><tbody id="soaFeesBody"></tbody></table>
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
                <div class="soa-total-row"><span style="color:var(--accent)">Balance Due</span><span id="soaBal" style="color:#e94560">₱0.00</span></div>
            </div>
            <div class="fi"><label>Remarks</label><textarea name="soa_remarks" rows="2"></textarea></div>
            <div class="modal-btns"><button type="button" class="modal-cancel" onclick="closeModal('soaModal')">Cancel</button><button type="submit" class="modal-save"><i class="fas fa-paper-plane" style="margin-right:6px"></i>Issue SOA</button></div>
        </form>
    </div>
</div>

<!-- ══ STUDY LOAD MODAL ════════════════════════════════════════════════════ -->
<div class="modal-overlay" id="studyLoadModal">
    <div class="modal">
        <div class="modal-title"><i class="fas fa-calendar-days" style="margin-right:8px;color:#af52de"></i>Issue Study Load</div>
        <div class="modal-sub" id="slModalSub"></div>
        <form method="POST">
            <input type="hidden" name="submit_studyload" value="1">
            <input type="hidden" name="ticket_id" id="slTicketId">
            <input type="hidden" name="student_user_id" id="slStudentUserId">
            <div class="modal-grid">
                <div class="fi"><label>Academic Year</label><input type="text" name="sl_ay" id="slAY"></div>
                <div class="fi"><label>Semester</label><select name="sl_sem" id="slSem"><option>1st Semester</option><option>2nd Semester</option><option>Summer</option></select></div>
                <div class="fi"><label>Course</label><input type="text" name="sl_course" id="slCourse"></div>
                <div class="fi"><label>Year Level</label><input type="text" name="sl_year_level" id="slYL"></div>
                <div class="fi modal-full"><label>Section</label><input type="text" name="sl_section" placeholder="BSIT-2A"></div>
            </div>
            <table class="doc-table"><thead><tr><th>Code</th><th>Subject *</th><th>Units</th><th>Days</th><th>Time</th><th>Room</th><th>Instructor</th><th></th></tr></thead><tbody id="slSubjectsBody"></tbody></table>
            <button type="button" class="add-row-btn" onclick="addSlRow()"><i class="fas fa-plus" style="margin-right:5px"></i>Add Subject</button>
            <div class="fi"><label>Remarks</label><textarea name="sl_remarks" rows="2"></textarea></div>
            <div class="modal-btns"><button type="button" class="modal-cancel" onclick="closeModal('studyLoadModal')">Cancel</button><button type="submit" class="modal-save"><i class="fas fa-paper-plane" style="margin-right:6px"></i>Issue Study Load</button></div>
        </form>
    </div>
</div>

<!-- ══ FORM 137 MODAL ══════════════════════════════════════════════════════ -->
<div class="modal-overlay" id="form137Modal">
    <div class="modal">
        <div class="modal-title"><i class="fas fa-file-lines" style="margin-right:8px;color:#ff9500"></i>Issue Form 137</div>
        <div class="modal-sub" id="f137ModalSub"></div>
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
            <div style="font-size:0.76rem;font-weight:700;color:var(--gray);text-transform:uppercase;letter-spacing:0.5px;margin-bottom:0.5rem">Subject Grades by Quarter</div>
            <table class="doc-table"><thead><tr><th>Subject</th><th>Q1</th><th>Q2</th><th>Q3</th><th>Q4</th><th>Final</th><th></th></tr></thead><tbody id="f137RecordsBody"></tbody></table>
            <button type="button" class="add-row-btn" onclick="addF137Row()"><i class="fas fa-plus" style="margin-right:5px"></i>Add Subject</button>
            <div class="fi"><label>Remarks</label><textarea name="f137_remarks" rows="2"></textarea></div>
            <div class="modal-btns"><button type="button" class="modal-cancel" onclick="closeModal('form137Modal')">Cancel</button><button type="submit" class="modal-save"><i class="fas fa-paper-plane" style="margin-right:6px"></i>Submit Form 137</button></div>
        </form>
    </div>
</div>

<!-- ══ FORM 138 MODAL ══════════════════════════════════════════════════════ -->
<div class="modal-overlay" id="form138Modal">
    <div class="modal">
        <div class="modal-title"><i class="fas fa-file-certificate" style="margin-right:8px;color:#32ade6"></i>Issue Form 138</div>
        <div class="modal-sub" id="f138ModalSub"></div>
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
            <table class="doc-table"><thead><tr><th>Subject</th><th>Q1</th><th>Q2</th><th>Q3</th><th>Q4</th><th>Final</th><th></th></tr></thead><tbody id="f138RecordsBody"></tbody></table>
            <button type="button" class="add-row-btn" onclick="addF138Row()"><i class="fas fa-plus" style="margin-right:5px"></i>Add Subject</button>
            <div class="fi"><label>Remarks</label><textarea name="f138_remarks" rows="2"></textarea></div>
            <div class="modal-btns"><button type="button" class="modal-cancel" onclick="closeModal('form138Modal')">Cancel</button><button type="submit" class="modal-save"><i class="fas fa-paper-plane" style="margin-right:6px"></i>Submit Form 138</button></div>
        </form>
    </div>
</div>

<script>
function closeModal(id){ document.getElementById(id).classList.remove('open'); }
document.querySelectorAll('.modal-overlay').forEach(o=>{
    o.addEventListener('click',e=>{ if(e.target===o) o.classList.remove('open'); });
});

// ── No Record Modal ───────────────────────────────────────────────────────────
function openNoRecordModal(tid, tnum, sname) {
    document.getElementById('nrTicketId').value   = tid;
    document.getElementById('nrTicketNum').value  = tnum;
    document.getElementById('nrStudentName').value = sname;
    document.getElementById('nrMsgBody').value =
        `The student ${sname} (Ticket: ${tnum}) has requested a Grade Report, but no grade record was found in the system. Please advise on how to proceed.`;
    document.getElementById('noRecordModal').classList.add('open');
}

// ── Read message ──────────────────────────────────────────────────────────────
function openReadMsg(id, from, subject, body, ticketNum, time, isUnread) {
    document.getElementById('tReadFrom').textContent    = from;
    document.getElementById('tReadSubject').textContent = subject || '(no subject)';
    document.getElementById('tReadTime').textContent    = time;
    document.getElementById('tReadBody').textContent    = body;
    const tr = document.getElementById('tReadTicket');
    tr.innerHTML = ticketNum ? `<span class="ticket-ref"><i class="fas fa-ticket"></i>${ticketNum}</span>` : '';
    if (isUnread) {
        document.getElementById('tMarkReadId').value = id;
        document.getElementById('tMarkReadForm').submit();
    }
    document.getElementById('readMsgModalT').classList.add('open');
}

// ── Status modal ──────────────────────────────────────────────────────────────
function openStatusModal(id, num, status, remarks) {
    document.getElementById('statusTicketId').value = id;
    document.getElementById('statusModalSub').textContent = 'Ticket: ' + num;
    document.getElementById('statusSelect').value = status;
    document.getElementById('statusRemarks').value = remarks;
    document.getElementById('statusModal').classList.add('open');
}

// ── Grades ────────────────────────────────────────────────────────────────────
let defSem='', defSY='', gradeIdx=0;
function openGradeModal(tid, tnum, sname, suid, sem, sy) {
    document.getElementById('gradeTicketId').value = tid;
    document.getElementById('gradeStudentUserId').value = suid;
    document.getElementById('gradeModalSub').textContent = `Ticket ${tnum} — ${sname}`;
    defSem=sem; defSY=sy;
    document.getElementById('gradesBody').innerHTML=''; gradeIdx=0;
    addGradeRow(); addGradeRow(); addGradeRow();
    document.getElementById('gradeModal').classList.add('open');
}
function addGradeRow(){
    const b=document.getElementById('gradesBody'), i=gradeIdx++;
    const tr=document.createElement('tr');
    tr.innerHTML=`<td><input class="di" type="text" name="subjects[${i}][code]" placeholder="CS101"></td>
        <td><input class="di" type="text" name="subjects[${i}][name]" placeholder="Subject" required></td>
        <td><input class="di di-center" type="number" name="subjects[${i}][grade]" step="0.25" min="1" max="5" placeholder="1.00" required></td>
        <td><input class="di di-center" type="number" name="subjects[${i}][units]" min="1" max="6" value="3"></td>
        <td><input class="di" type="text" name="subjects[${i}][semester]" value="${defSem}"></td>
        <td><input class="di" type="text" name="subjects[${i}][school_year]" value="${defSY}"></td>
        <td><button type="button" class="remove-row" onclick="this.closest('tr').remove()"><i class="fas fa-trash-can"></i></button></td>`;
    b.appendChild(tr);
}

// ── Permit ────────────────────────────────────────────────────────────────────
let permitIdx=0;
function openPermitModal(tid,tnum,sname,suid,sem,sy,course,yl){
    document.getElementById('permitTicketId').value=tid; document.getElementById('permitStudentUserId').value=suid;
    document.getElementById('permitModalSub').textContent=`Ticket ${tnum} — ${sname}`;
    document.getElementById('permitAY').value=sy; document.getElementById('permitCourse').value=course; document.getElementById('permitYL').value=yl;
    const s=document.getElementById('permitSem'); for(let o of s.options) if(o.text===sem) o.selected=true;
    document.getElementById('permitSubjectsBody').innerHTML=''; permitIdx=0;
    addPermitRow(); addPermitRow(); addPermitRow();
    document.getElementById('permitModal').classList.add('open');
}
function addPermitRow(){
    const b=document.getElementById('permitSubjectsBody'), i=permitIdx++;
    const tr=document.createElement('tr');
    tr.innerHTML=`<td><input class="di" type="text" name="permit_subjects[${i}][code]"></td>
        <td><input class="di" type="text" name="permit_subjects[${i}][name]" required></td>
        <td><input class="di di-center" type="number" name="permit_subjects[${i}][units]" value="3" min="1" max="6"></td>
        <td><input class="di" type="text" name="permit_subjects[${i}][days]" placeholder="MWF"></td>
        <td><input class="di" type="text" name="permit_subjects[${i}][time]" placeholder="7:30AM"></td>
        <td><input class="di" type="text" name="permit_subjects[${i}][room]" placeholder="Rm201"></td>
        <td><input class="di" type="text" name="permit_subjects[${i}][instructor]"></td>
        <td><button type="button" class="remove-row" onclick="this.closest('tr').remove()"><i class="fas fa-trash-can"></i></button></td>`;
    b.appendChild(tr);
}

// ── TOR ───────────────────────────────────────────────────────────────────────
let torSemIdx=0, torSubIdx=0;
function openTorModal(tid,tnum,sname,suid){
    document.getElementById('torTicketId').value=tid; document.getElementById('torStudentUserId').value=suid;
    document.getElementById('torModalSub').textContent=`Ticket ${tnum} — ${sname}`;
    document.getElementById('torSemestersContainer').innerHTML=''; torSemIdx=0; torSubIdx=0;
    addTorSemester();
    document.getElementById('torModal').classList.add('open');
}
function addTorSemester(){
    const c=document.getElementById('torSemestersContainer'), si=torSemIdx++;
    const div=document.createElement('div'); div.className='sem-block';
    div.innerHTML=`<div class="sem-block-header">
        <div class="fi" style="flex:1;margin:0"><label>Semester</label><input class="di" type="text" name="tor_semesters[${si}][semester]" placeholder="1st Semester"></div>
        <div class="fi" style="flex:1;margin:0 0 0 0.8rem"><label>School Year</label><input class="di" type="text" name="tor_semesters[${si}][school_year]" placeholder="2024-2025"></div>
        <button type="button" class="remove-row" style="margin-top:1.3rem;margin-left:0.5rem" onclick="this.closest('.sem-block').remove()"><i class="fas fa-times-circle"></i></button>
        </div>
        <table class="doc-table"><thead><tr><th>Code</th><th>Subject *</th><th>Units</th><th>Grade</th><th></th></tr></thead><tbody id="tsub_${si}"></tbody></table>
        <button type="button" class="add-row-btn" style="margin-top:0.3rem" onclick="addTorSubRow(${si})"><i class="fas fa-plus" style="margin-right:5px"></i>Add Subject</button>`;
    c.appendChild(div);
    addTorSubRow(si); addTorSubRow(si);
}
function addTorSubRow(si){
    const b=document.getElementById(`tsub_${si}`), i=torSubIdx++;
    const tr=document.createElement('tr');
    tr.innerHTML=`<td><input class="di" type="text" name="tor_semesters[${si}][subjects][${i}][code]" placeholder="CS101"></td>
        <td><input class="di" type="text" name="tor_semesters[${si}][subjects][${i}][name]" placeholder="Subject" required></td>
        <td><input class="di di-center" type="number" name="tor_semesters[${si}][subjects][${i}][units]" value="3" min="1" max="6"></td>
        <td><input class="di di-center" type="number" name="tor_semesters[${si}][subjects][${i}][grade]" step="0.25" min="1" max="5" placeholder="1.25"></td>
        <td><button type="button" class="remove-row" onclick="this.closest('tr').remove()"><i class="fas fa-trash-can"></i></button></td>`;
    b.appendChild(tr);
}

// ── SOA ───────────────────────────────────────────────────────────────────────
let soaFeeIdx=0;
function openSoaModal(tid,tnum,sname,suid,sem,sy){
    document.getElementById('soaTicketId').value=tid; document.getElementById('soaStudentUserId').value=suid;
    document.getElementById('soaModalSub').textContent=`Ticket ${tnum} — ${sname}`;
    document.getElementById('soaAY').value=sy;
    const s=document.getElementById('soaSem'); for(let o of s.options) if(o.text===sem) o.selected=true;
    document.getElementById('soaFeesBody').innerHTML=''; soaFeeIdx=0;
    ['Tuition Fee','Laboratory Fee','Miscellaneous Fee','Registration Fee'].forEach(n=>addSoaFeeRow(n));
    ['soaTuition','soaMisc','soaOther','soaPaid'].forEach(id=>document.getElementById(id).value=0);
    calcSoa();
    document.getElementById('soaModal').classList.add('open');
}
function addSoaFeeRow(defName=''){
    const b=document.getElementById('soaFeesBody'), i=soaFeeIdx++;
    const tr=document.createElement('tr');
    tr.innerHTML=`<td><input class="di" type="text" name="soa_fees[${i}][description]" value="${defName}" required></td>
        <td><input class="di di-center" type="number" name="soa_fees[${i}][amount]" step="0.01" min="0" value="0"></td>
        <td><button type="button" class="remove-row" onclick="this.closest('tr').remove()"><i class="fas fa-trash-can"></i></button></td>`;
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
    document.getElementById('soaBal').style.color=bal>0?'#e94560':'#30d158';
}

// ── Study Load ────────────────────────────────────────────────────────────────
let slIdx=0;
function openStudyLoadModal(tid,tnum,sname,suid,sem,sy,course,yl){
    document.getElementById('slTicketId').value=tid; document.getElementById('slStudentUserId').value=suid;
    document.getElementById('slModalSub').textContent=`Ticket ${tnum} — ${sname}`;
    document.getElementById('slAY').value=sy; document.getElementById('slCourse').value=course; document.getElementById('slYL').value=yl;
    const s=document.getElementById('slSem'); for(let o of s.options) if(o.text===sem) o.selected=true;
    document.getElementById('slSubjectsBody').innerHTML=''; slIdx=0;
    addSlRow(); addSlRow(); addSlRow();
    document.getElementById('studyLoadModal').classList.add('open');
}
function addSlRow(){
    const b=document.getElementById('slSubjectsBody'), i=slIdx++;
    const tr=document.createElement('tr');
    tr.innerHTML=`<td><input class="di" type="text" name="sl_subjects[${i}][code]"></td>
        <td><input class="di" type="text" name="sl_subjects[${i}][name]" required></td>
        <td><input class="di di-center" type="number" name="sl_subjects[${i}][units]" value="3" min="1" max="6"></td>
        <td><input class="di" type="text" name="sl_subjects[${i}][days]" placeholder="MWF"></td>
        <td><input class="di" type="text" name="sl_subjects[${i}][time]" placeholder="7:30AM"></td>
        <td><input class="di" type="text" name="sl_subjects[${i}][room]"></td>
        <td><input class="di" type="text" name="sl_subjects[${i}][instructor]"></td>
        <td><button type="button" class="remove-row" onclick="this.closest('tr').remove()"><i class="fas fa-trash-can"></i></button></td>`;
    b.appendChild(tr);
}

// ── Form 137 ──────────────────────────────────────────────────────────────────
let f137Idx=0;
function openForm137Modal(tid,tnum,sname,suid,sy){
    document.getElementById('f137TicketId').value=tid; document.getElementById('f137StudentUserId').value=suid;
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
        <td><input class="di di-center" type="number" name="f137_records[${i}][q1]" step="0.01" min="0" max="100" placeholder="0"></td>
        <td><input class="di di-center" type="number" name="f137_records[${i}][q2]" step="0.01" min="0" max="100" placeholder="0"></td>
        <td><input class="di di-center" type="number" name="f137_records[${i}][q3]" step="0.01" min="0" max="100" placeholder="0"></td>
        <td><input class="di di-center" type="number" name="f137_records[${i}][q4]" step="0.01" min="0" max="100" placeholder="0"></td>
        <td><input class="di di-center" type="number" name="f137_records[${i}][final]" step="0.01" min="0" max="100" placeholder="0"></td>
        <td><button type="button" class="remove-row" onclick="this.closest('tr').remove()"><i class="fas fa-trash-can"></i></button></td>`;
    b.appendChild(tr);
}

// ── Form 138 ──────────────────────────────────────────────────────────────────
let f138Idx=0;
function openForm138Modal(tid,tnum,sname,suid,sy){
    document.getElementById('f138TicketId').value=tid; document.getElementById('f138StudentUserId').value=suid;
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
        <td><input class="di di-center" type="number" name="f138_records[${i}][q1]" step="0.01" min="0" max="100" placeholder="0"></td>
        <td><input class="di di-center" type="number" name="f138_records[${i}][q2]" step="0.01" min="0" max="100" placeholder="0"></td>
        <td><input class="di di-center" type="number" name="f138_records[${i}][q3]" step="0.01" min="0" max="100" placeholder="0"></td>
        <td><input class="di di-center" type="number" name="f138_records[${i}][q4]" step="0.01" min="0" max="100" placeholder="0"></td>
        <td><input class="di di-center" type="number" name="f138_records[${i}][final]" step="0.01" min="0" max="100" placeholder="0"></td>
        <td><button type="button" class="remove-row" onclick="this.closest('tr').remove()"><i class="fas fa-trash-can"></i></button></td>`;
    b.appendChild(tr);
}
</script>
</body>
</html>