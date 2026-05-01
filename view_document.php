<?php
session_start();
require_once 'config.php';

if (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'student') {
    header('Location: login.php');
    exit;
}

$user = $_SESSION['user'];
$db = getDB();

$ticket_id = intval($_GET['ticket_id'] ?? 0);
if (!$ticket_id) { header('Location: dashboard.php'); exit; }

$ticket = $db->query("
    SELECT t.*, u.first_name, u.last_name, u.student_id AS student_code, u.course, u.year_level, u.school, u.email
    FROM tickets t JOIN users u ON t.user_id=u.id
    WHERE t.id=$ticket_id AND t.user_id={$user['id']}
")->fetch_assoc();

if (!$ticket) { header('Location: dashboard.php'); exit; }

$doc = null;
$docType = $ticket['request_type'];

switch($docType) {
    case 'grades':
        $doc = $db->query("
            SELECT g.*, u.first_name AS teacher_fname, u.last_name AS teacher_lname
            FROM grades g
            LEFT JOIN users u ON g.teacher_id=u.id
            WHERE g.ticket_id=$ticket_id
            ORDER BY g.semester, g.subject_name
        ")->fetch_all(MYSQLI_ASSOC);
        // If grades table is empty, $doc will be an empty array — treat as not ready
        if (empty($doc)) $doc = null;
        break;

    case 'permit':
        $doc = $db->query("
            SELECT ep.*,
                   COALESCE(ut.first_name, ua.first_name) AS teacher_fname,
                   COALESCE(ut.last_name,  ua.last_name)  AS teacher_lname
            FROM enrollment_permits ep
            LEFT JOIN users ut ON ep.teacher_id = ut.id
            LEFT JOIN users ua ON ep.admin_id   = ua.id
            WHERE ep.ticket_id=$ticket_id
        ")->fetch_assoc();
        if ($doc && $doc['subjects']) $doc['subjects'] = json_decode($doc['subjects'], true);
        break;

    case 'tor':
        $doc = $db->query("
            SELECT tr.*,
                   COALESCE(ut.first_name, ua.first_name) AS teacher_fname,
                   COALESCE(ut.last_name,  ua.last_name)  AS teacher_lname
            FROM tor_records tr
            LEFT JOIN users ut ON tr.teacher_id = ut.id
            LEFT JOIN users ua ON tr.admin_id   = ua.id
            WHERE tr.ticket_id=$ticket_id
        ")->fetch_assoc();
        if ($doc && $doc['records']) $doc['records'] = json_decode($doc['records'], true);
        break;

    case 'soa':
        $doc = $db->query("
            SELECT sr.*,
                   COALESCE(ut.first_name, ua.first_name) AS teacher_fname,
                   COALESCE(ut.last_name,  ua.last_name)  AS teacher_lname
            FROM soa_records sr
            LEFT JOIN users ut ON sr.teacher_id = ut.id
            LEFT JOIN users ua ON sr.admin_id   = ua.id
            WHERE sr.ticket_id=$ticket_id
        ")->fetch_assoc();
        if ($doc && $doc['fee_breakdown']) $doc['fee_breakdown'] = json_decode($doc['fee_breakdown'], true);
        break;

    case 'study_load':
        $doc = $db->query("
            SELECT sl.*,
                   COALESCE(ut.first_name, ua.first_name) AS teacher_fname,
                   COALESCE(ut.last_name,  ua.last_name)  AS teacher_lname
            FROM study_load_records sl
            LEFT JOIN users ut ON sl.teacher_id = ut.id
            LEFT JOIN users ua ON sl.admin_id   = ua.id
            WHERE sl.ticket_id=$ticket_id
        ")->fetch_assoc();
        if ($doc && $doc['subjects']) $doc['subjects'] = json_decode($doc['subjects'], true);
        break;

    case 'form137':
        $doc = $db->query("
            SELECT fr.*,
                   COALESCE(ut.first_name, ua.first_name) AS teacher_fname,
                   COALESCE(ut.last_name,  ua.last_name)  AS teacher_lname
            FROM form137_records fr
            LEFT JOIN users ut ON fr.teacher_id = ut.id
            LEFT JOIN users ua ON fr.admin_id   = ua.id
            WHERE fr.ticket_id=$ticket_id
        ")->fetch_assoc();
        if ($doc && $doc['records']) $doc['records'] = json_decode($doc['records'], true);
        break;

    case 'form138':
        $doc = $db->query("
            SELECT fr.*,
                   COALESCE(ut.first_name, ua.first_name) AS teacher_fname,
                   COALESCE(ut.last_name,  ua.last_name)  AS teacher_lname
            FROM form138_records fr
            LEFT JOIN users ut ON fr.teacher_id = ut.id
            LEFT JOIN users ua ON fr.admin_id   = ua.id
            WHERE fr.ticket_id=$ticket_id
        ")->fetch_assoc();
        if ($doc && $doc['records']) $doc['records'] = json_decode($doc['records'], true);
        break;

    case 'coe':
        $doc = $db->query("
            SELECT cr.*,
                   COALESCE(ut.first_name, ua.first_name) AS teacher_fname,
                   COALESCE(ut.last_name,  ua.last_name)  AS teacher_lname
            FROM coe_records cr
            LEFT JOIN users ut ON cr.teacher_id = ut.id
            LEFT JOIN users ua ON cr.admin_id   = ua.id
            WHERE cr.ticket_id=$ticket_id
        ")->fetch_assoc();
        break;

    case 'good_moral':
        $doc = $db->query("
            SELECT gm.*,
                   COALESCE(ut.first_name, ua.first_name) AS teacher_fname,
                   COALESCE(ut.last_name,  ua.last_name)  AS teacher_lname
            FROM good_moral_records gm
            LEFT JOIN users ut ON gm.teacher_id = ut.id
            LEFT JOIN users ua ON gm.admin_id   = ua.id
            WHERE gm.ticket_id=$ticket_id
        ")->fetch_assoc();
        break;

    case 'honorable':
        $doc = $db->query("
            SELECT hd.*,
                   COALESCE(ut.first_name, ua.first_name) AS teacher_fname,
                   COALESCE(ut.last_name,  ua.last_name)  AS teacher_lname
            FROM honorable_dismissal_records hd
            LEFT JOIN users ut ON hd.teacher_id = ut.id
            LEFT JOIN users ua ON hd.admin_id   = ua.id
            WHERE hd.ticket_id=$ticket_id
        ")->fetch_assoc();
        break;

    case 'diploma':
        $doc = $db->query("
            SELECT dr.*,
                   COALESCE(ut.first_name, ua.first_name) AS teacher_fname,
                   COALESCE(ut.last_name,  ua.last_name)  AS teacher_lname
            FROM diploma_records dr
            LEFT JOIN users ut ON dr.teacher_id = ut.id
            LEFT JOIN users ua ON dr.admin_id   = ua.id
            WHERE dr.ticket_id=$ticket_id
        ")->fetch_assoc();
        break;

    case 'other':
        $doc = $db->query("
            SELECT od.*,
                   COALESCE(ut.first_name, ua.first_name) AS teacher_fname,
                   COALESCE(ut.last_name,  ua.last_name)  AS teacher_lname
            FROM other_doc_records od
            LEFT JOIN users ut ON od.teacher_id = ut.id
            LEFT JOIN users ua ON od.admin_id   = ua.id
            WHERE od.ticket_id=$ticket_id
        ")->fetch_assoc();
        break;
}

$db->close();

$schoolName  = SCHOOLS[$ticket['school']]['name'] ?? $ticket['school'];
$studentName = $ticket['first_name'] . ' ' . $ticket['last_name'];
$docTitles   = [
    'grades'     => 'Grade Report',
    'permit'     => 'Enrollment Permit',
    'tor'        => 'Transcript of Records',
    'soa'        => 'Statement of Account',
    'study_load' => 'Study Load',
    'form137'    => 'Form 137 — Permanent Record',
    'form138'    => 'Form 138 — Report Card',
    'coe'        => 'Certificate of Enrollment',
    'good_moral' => 'Good Moral Certificate',
    'honorable'  => 'Honorable Dismissal',
    'diploma'    => 'Diploma Replacement',
    'other'      => 'Official Document',
];
$docTitle = $docTitles[$docType] ?? 'Document';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($docTitle) ?> — RTS</title>
    <link href="https://fonts.googleapis.com/css2?family=Syne:wght@400;600;700;800&family=DM+Sans:wght@300;400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        :root{--primary:#0d1117;--secondary:#161b22;--card:#1c2128;--accent:#0a84ff;--gold:#e94560;--white:#e6edf3;--gray:#7d8590;--border:rgba(255,255,255,0.06);}
        *{margin:0;padding:0;box-sizing:border-box;}
        body{font-family:'DM Sans',sans-serif;background:var(--primary);color:var(--white);min-height:100vh;}

        .screen-bar{background:var(--secondary);border-bottom:1px solid var(--border);padding:0.8rem 2rem;display:flex;align-items:center;justify-content:space-between;position:sticky;top:0;z-index:50;}
        .back-btn{display:flex;align-items:center;gap:8px;color:var(--gray);text-decoration:none;font-size:0.88rem;transition:color 0.2s;}
        .back-btn:hover{color:var(--white);}
        .bar-title{font-family:'Syne',sans-serif;font-size:1rem;font-weight:700;}
        .print-btn{background:linear-gradient(135deg,var(--accent),#005ec2);border:none;padding:0.6rem 1.4rem;border-radius:8px;color:white;font-family:'Syne',sans-serif;font-weight:700;font-size:0.88rem;cursor:pointer;display:flex;align-items:center;gap:8px;transition:all 0.2s;}
        .print-btn:hover{transform:translateY(-1px);box-shadow:0 6px 20px rgba(10,132,255,0.35);}

        .not-ready{background:rgba(245,166,35,0.15);border:1px solid rgba(245,166,35,0.3);border-radius:8px;padding:1.5rem 2rem;margin:3rem auto;max-width:600px;text-align:center;color:#f5a623;}
        .not-ready i{font-size:2.5rem;display:block;margin-bottom:1rem;opacity:0.7;}
        .not-ready strong{display:block;font-size:1rem;margin-bottom:0.5rem;}
        .not-ready p{font-size:0.88rem;opacity:0.85;line-height:1.6;}

        .doc-wrap{max-width:860px;margin:2rem auto;padding:0 1rem 4rem;}
        .doc-sheet{background:white;color:#1a1a2a;border-radius:8px;overflow:hidden;box-shadow:0 20px 60px rgba(0,0,0,0.5);}

        /* ── Document Header ── */
        .doc-header{background:linear-gradient(135deg,#0a3460,#0a84ff);color:white;padding:1.8rem 2rem;display:flex;align-items:center;justify-content:space-between;gap:1rem;flex-wrap:wrap;}
        .doc-school{font-family:'Syne',sans-serif;font-size:1.1rem;font-weight:800;margin-bottom:3px;}
        .doc-school-sub{font-size:0.78rem;opacity:0.75;}
        .doc-type-badge{background:rgba(255,255,255,0.15);border:1px solid rgba(255,255,255,0.3);padding:0.4rem 1rem;border-radius:6px;font-size:0.82rem;font-weight:700;text-transform:uppercase;letter-spacing:0.5px;text-align:right;white-space:nowrap;}
        .doc-ticket{font-size:0.7rem;opacity:0.7;margin-top:3px;}

        /* ── Student Info Band ── */
        .student-band{background:#f8f9ff;border-bottom:2px solid #e5e7f0;padding:1rem 2rem;display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:0.8rem;}
        .sinfo-item label{font-size:0.65rem;text-transform:uppercase;letter-spacing:0.5px;color:#8892a4;font-weight:700;display:block;margin-bottom:2px;}
        .sinfo-item span{font-size:0.88rem;font-weight:600;color:#1a1a2a;}

        /* ── Doc Body ── */
        .doc-body{padding:1.5rem 2rem 2rem;}
        .doc-section-title{font-family:'Syne',sans-serif;font-size:0.78rem;font-weight:800;text-transform:uppercase;letter-spacing:1px;color:#0a84ff;border-bottom:2px solid #e5e7f0;padding-bottom:0.4rem;margin-bottom:0.8rem;margin-top:1.2rem;}

        /* ── Tables ── */
        .doc-table{width:100%;border-collapse:collapse;margin-bottom:1rem;font-size:0.85rem;}
        .doc-table th{padding:0.55rem 0.8rem;text-align:left;font-size:0.72rem;text-transform:uppercase;color:white;font-weight:700;background:#0a3460;letter-spacing:0.3px;}
        .doc-table td{padding:0.55rem 0.8rem;border-bottom:1px solid #e5e7f0;color:#2d3748;}
        .doc-table tr:last-child td{border-bottom:none;}
        .doc-table tr:nth-child(even) td{background:#f8f9ff;}
        .grade-pass{color:#059669;font-weight:700;}
        .grade-fail{color:#dc2626;font-weight:700;}
        .grade-val{font-weight:700;text-align:center;}

        /* ── Summary Box ── */
        .summary-box{background:#f8f9ff;border:1px solid #e5e7f0;border-radius:8px;padding:1rem 1.2rem;margin-top:1rem;}
        .summary-row{display:flex;justify-content:space-between;align-items:center;padding:0.35rem 0;border-bottom:1px solid #e5e7f0;font-size:0.88rem;color:#2d3748;}
        .summary-row:last-child{border-bottom:none;font-weight:700;font-size:0.95rem;color:#0a3460;}
        .balance-due{color:#dc2626!important;}

        /* ── TOR Semester Block ── */
        .tor-sem-block{margin-bottom:1.2rem;}
        .tor-sem-header{background:#0a3460;color:white;padding:0.5rem 0.8rem;border-radius:4px 4px 0 0;font-size:0.8rem;font-weight:700;display:flex;justify-content:space-between;}

        /* ── Certificate Style ── */
        .cert-body{text-align:center;padding:2rem 3rem;}
        .cert-title{font-family:'Syne',sans-serif;font-size:1.6rem;font-weight:800;color:#0a3460;margin-bottom:0.5rem;text-transform:uppercase;letter-spacing:2px;}
        .cert-subtitle{font-size:0.85rem;color:#8892a4;text-transform:uppercase;letter-spacing:1px;margin-bottom:2rem;}
        .cert-to{font-size:0.85rem;color:#4a5568;margin-bottom:0.5rem;}
        .cert-name{font-family:'Syne',sans-serif;font-size:2rem;font-weight:800;color:#0a3460;border-bottom:2px solid #0a84ff;display:inline-block;padding-bottom:4px;margin-bottom:1.5rem;}
        .cert-text{font-size:0.95rem;color:#2d3748;line-height:1.8;max-width:560px;margin:0 auto 1.5rem;}
        .cert-detail-grid{display:grid;grid-template-columns:1fr 1fr;gap:1rem;text-align:left;background:#f8f9ff;border:1px solid #e5e7f0;border-radius:8px;padding:1.2rem;margin:1.5rem 0;}
        .cert-detail-item label{font-size:0.68rem;text-transform:uppercase;letter-spacing:0.5px;color:#8892a4;font-weight:700;display:block;margin-bottom:2px;}
        .cert-detail-item span{font-size:0.9rem;font-weight:600;color:#1a1a2a;}

        /* ── SOA Payment Badge ── */
        .pay-badge{display:inline-block;padding:3px 10px;border-radius:50px;font-size:0.72rem;font-weight:700;}
        .pay-paid{background:#d1fae5;color:#059669;}
        .pay-partial{background:#fef3c7;color:#d97706;}
        .pay-unpaid{background:#fee2e2;color:#dc2626;}

        /* ── Formal Box (Honorable/Diploma) ── */
        .formal-box{border:2px solid #0a3460;border-radius:8px;padding:1.5rem 2rem;margin:1rem 0;}
        .formal-box-title{font-family:'Syne',sans-serif;font-size:0.78rem;font-weight:800;text-transform:uppercase;letter-spacing:1px;color:#0a84ff;margin-bottom:0.8rem;}
        .info-grid{display:grid;grid-template-columns:1fr 1fr;gap:0.8rem;}
        .info-item label{font-size:0.65rem;text-transform:uppercase;letter-spacing:0.5px;color:#8892a4;font-weight:700;display:block;margin-bottom:2px;}
        .info-item span{font-size:0.9rem;font-weight:600;color:#1a1a2a;}

        /* ── Signature Block ── */
        .sig-block{margin-top:2rem;display:grid;grid-template-columns:1fr 1fr;gap:2rem;padding-top:1.5rem;border-top:1px solid #e5e7f0;}
        .sig-line{border-top:1.5px solid #1a1a2a;padding-top:0.4rem;font-size:0.8rem;color:#4a5568;text-align:center;}
        .sig-label{font-size:0.7rem;color:#8892a4;margin-top:2px;text-align:center;}

        /* ── Watermark ── */
        .doc-watermark{text-align:center;padding:1rem;border-top:1px dashed #e5e7f0;font-size:0.72rem;color:#a0aec0;}

        /* ── Print ── */
        @media print {
            body{background:white!important;}
            .screen-bar{display:none!important;}
            .doc-wrap{margin:0;padding:0;max-width:100%;}
            .doc-sheet{box-shadow:none;border-radius:0;}
            @page{margin:1.5cm;size:A4;}
        }
    </style>
</head>
<body>

<!-- ── Top Bar ── -->
<div class="screen-bar">
    <a href="dashboard.php?page=my_requests" class="back-btn">
        <i class="fas fa-arrow-left"></i> Back to My Requests
    </a>
    <div class="bar-title">
        <i class="fas fa-file-alt" style="margin-right:8px;color:var(--accent)"></i>
        <?= htmlspecialchars($docTitle) ?>
    </div>
    <?php if ($doc): ?>
    <button class="print-btn" onclick="window.print()">
        <i class="fas fa-print"></i> Print / Save PDF
    </button>
    <?php else: ?>
    <div></div>
    <?php endif; ?>
</div>

<?php if (!$doc): ?>
<!-- ── Not Ready ── -->
<div class="not-ready">
    <i class="fas fa-hourglass-half"></i>
    <strong>Document Not Yet Available</strong>
    <p>This document has not been issued yet. You will receive a notification once it is ready for viewing and printing.</p>
    <a href="dashboard.php?page=my_requests" style="display:inline-block;margin-top:1.2rem;color:#f5a623;font-size:0.88rem;text-decoration:none;font-weight:600">
        <i class="fas fa-arrow-left" style="margin-right:5px"></i>Back to My Requests
    </a>
</div>

<?php else: ?>
<!-- ── Document Sheet ── -->
<div class="doc-wrap">
<div class="doc-sheet">

    <!-- HEADER -->
    <div class="doc-header">
        <div>
            <div class="doc-school"><?= htmlspecialchars($schoolName) ?></div>
            <div class="doc-school-sub">Registrar's Office — Official Document</div>
        </div>
        <div style="text-align:right">
            <div class="doc-type-badge"><?= htmlspecialchars($docTitle) ?></div>
            <div class="doc-ticket">Ticket #: <?= htmlspecialchars($ticket['ticket_number']) ?></div>
            <div class="doc-ticket">Issued: <?= date('F d, Y') ?></div>
        </div>
    </div>

    <!-- STUDENT INFO BAND — shown for table-based docs -->
    <?php if (!in_array($docType, ['coe','good_moral','honorable','diploma','other'])): ?>
    <div class="student-band">
        <div class="sinfo-item"><label>Student Name</label><span><?= htmlspecialchars($studentName) ?></span></div>
        <div class="sinfo-item"><label>Student ID</label><span><?= htmlspecialchars($ticket['student_code']) ?></span></div>
        <div class="sinfo-item"><label>Course</label><span><?= htmlspecialchars($ticket['course'] ?? '—') ?></span></div>
        <div class="sinfo-item"><label>Year Level</label><span><?= htmlspecialchars($ticket['year_level'] ?? '—') ?></span></div>
        <div class="sinfo-item"><label>Email</label><span><?= htmlspecialchars($ticket['email']) ?></span></div>
    </div>
    <?php endif; ?>

    <div class="doc-body">

    <?php
    // ══════════════════════════════════════════════════
    // GRADES
    // ══════════════════════════════════════════════════
    if ($docType === 'grades' && is_array($doc)):
        $semesters = [];
        foreach ($doc as $g) {
            $key = $g['semester'] . '_' . $g['school_year'];
            $semesters[$key][] = $g;
        }
    ?>
    <div class="doc-section-title">Grade Report</div>
    <?php foreach ($semesters as $semKey => $subs): ?>
    <div class="tor-sem-block">
        <div class="tor-sem-header">
            <span><?= htmlspecialchars($subs[0]['semester']) ?></span>
            <span>S.Y. <?= htmlspecialchars($subs[0]['school_year']) ?></span>
        </div>
        <table class="doc-table">
            <thead>
                <tr>
                    <th>Subject Code</th>
                    <th>Subject Name</th>
                    <th style="text-align:center">Units</th>
                    <th style="text-align:center">Grade</th>
                    <th style="text-align:center">Remarks</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($subs as $g): ?>
                <tr>
                    <td><?= htmlspecialchars($g['subject_code']) ?></td>
                    <td><?= htmlspecialchars($g['subject_name']) ?></td>
                    <td class="grade-val"><?= $g['units'] ?></td>
                    <td class="grade-val"><?= number_format($g['grade'], 2) ?></td>
                    <td style="text-align:center">
                        <span class="<?= $g['remarks'] === 'PASSED' ? 'grade-pass' : 'grade-fail' ?>">
                            <?= htmlspecialchars($g['remarks']) ?>
                        </span>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endforeach; ?>
    <?php
        $gtotal_u = 0; $gtotal_gp = 0;
        foreach ($doc as $g) { $gtotal_u += $g['units']; $gtotal_gp += $g['grade'] * $g['units']; }
        $gpa = $gtotal_u > 0 ? round($gtotal_gp / $gtotal_u, 4) : 0;
    ?>
    <div class="summary-box">
        <div class="summary-row"><span>Total Units</span><span><?= $gtotal_u ?></span></div>
        <div class="summary-row"><span>Grade Point Average (GPA)</span><span><?= number_format($gpa, 4) ?></span></div>
    </div>
    <?php
        $teacherName = trim(($doc[0]['teacher_fname'] ?? '') . ' ' . ($doc[0]['teacher_lname'] ?? ''));

    // ══════════════════════════════════════════════════
    // ENROLLMENT PERMIT
    // ══════════════════════════════════════════════════
    elseif ($docType === 'permit' && $doc):
        $teacherName = trim(($doc['teacher_fname'] ?? '') . ' ' . ($doc['teacher_lname'] ?? ''));
    ?>
    <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:1rem;margin-bottom:1rem">
        <div>
            <label style="font-size:0.7rem;color:#8892a4;display:block">Academic Year</label>
            <strong><?= htmlspecialchars($doc['academic_year']) ?></strong>
        </div>
        <div>
            <label style="font-size:0.7rem;color:#8892a4;display:block">Semester</label>
            <strong><?= htmlspecialchars($doc['semester']) ?></strong>
        </div>
        <div>
            <label style="font-size:0.7rem;color:#8892a4;display:block">Section</label>
            <strong><?= htmlspecialchars($doc['section'] ?? '—') ?></strong>
        </div>
    </div>
    <div class="doc-section-title">Enrolled Subjects</div>
    <table class="doc-table">
        <thead>
            <tr>
                <th>Code</th><th>Subject Name</th><th>Units</th>
                <th>Days</th><th>Time</th><th>Room</th><th>Instructor</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach (($doc['subjects'] ?? []) as $s): ?>
            <tr>
                <td><?= htmlspecialchars($s['code'] ?? '') ?></td>
                <td><?= htmlspecialchars($s['name'] ?? '') ?></td>
                <td style="text-align:center"><?= intval($s['units'] ?? 3) ?></td>
                <td><?= htmlspecialchars($s['days'] ?? '') ?></td>
                <td><?= htmlspecialchars($s['time'] ?? '') ?></td>
                <td><?= htmlspecialchars($s['room'] ?? '') ?></td>
                <td><?= htmlspecialchars($s['instructor'] ?? '') ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    <div class="summary-box">
        <div class="summary-row"><span>Total Enrolled Units</span><span><?= $doc['total_units'] ?></span></div>
        <div class="summary-row"><span>Date Issued</span><span><?= htmlspecialchars($doc['issued_date']) ?></span></div>
    </div>

    <?php
    // ══════════════════════════════════════════════════
    // TRANSCRIPT OF RECORDS
    // ══════════════════════════════════════════════════
    elseif ($docType === 'tor' && $doc):
        $teacherName = trim(($doc['teacher_fname'] ?? '') . ' ' . ($doc['teacher_lname'] ?? ''));
    ?>
    <div class="doc-section-title">Academic Records</div>
    <?php foreach (($doc['records'] ?? []) as $sem_block): ?>
    <div class="tor-sem-block">
        <div class="tor-sem-header">
            <span><?= htmlspecialchars($sem_block['semester']) ?></span>
            <span>S.Y. <?= htmlspecialchars($sem_block['school_year']) ?></span>
        </div>
        <table class="doc-table">
            <thead>
                <tr>
                    <th>Code</th><th>Subject Name</th>
                    <th style="text-align:center">Units</th>
                    <th style="text-align:center">Grade</th>
                    <th style="text-align:center">Remarks</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($sem_block['subjects'] as $s): ?>
                <tr>
                    <td><?= htmlspecialchars($s['code'] ?? '') ?></td>
                    <td><?= htmlspecialchars($s['name']) ?></td>
                    <td style="text-align:center"><?= $s['units'] ?></td>
                    <td class="grade-val"><?= number_format($s['grade'], 2) ?></td>
                    <td style="text-align:center">
                        <span class="<?= ($s['remarks'] ?? 'PASSED') === 'PASSED' ? 'grade-pass' : 'grade-fail' ?>">
                            <?= htmlspecialchars($s['remarks'] ?? 'PASSED') ?>
                        </span>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endforeach; ?>
    <div class="summary-box">
        <div class="summary-row"><span>Total Units Earned</span><span><?= $doc['total_units'] ?></span></div>
        <div class="summary-row"><span>Cumulative GPA</span><span><?= $doc['gpa'] ? number_format($doc['gpa'], 4) : 'N/A' ?></span></div>
    </div>

    <?php
    // ══════════════════════════════════════════════════
    // STATEMENT OF ACCOUNT
    // ══════════════════════════════════════════════════
    elseif ($docType === 'soa' && $doc):
        $teacherName = trim(($doc['teacher_fname'] ?? '') . ' ' . ($doc['teacher_lname'] ?? ''));
        $payClass = ['paid'=>'pay-paid','partial'=>'pay-partial','unpaid'=>'pay-unpaid'][$doc['payment_status']] ?? 'pay-unpaid';
        $payLabel = ['paid'=>'FULLY PAID','partial'=>'PARTIALLY PAID','unpaid'=>'UNPAID'][$doc['payment_status']] ?? 'UNPAID';
    ?>
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:1rem;flex-wrap:wrap;gap:0.5rem">
        <div>
            <div style="font-size:0.8rem;color:#8892a4">
                Academic Year: <strong style="color:#1a1a2a"><?= htmlspecialchars($doc['academic_year']) ?></strong>
            </div>
            <div style="font-size:0.8rem;color:#8892a4;margin-top:3px">
                Semester: <strong style="color:#1a1a2a"><?= htmlspecialchars($doc['semester']) ?></strong>
            </div>
        </div>
        <span class="pay-badge <?= $payClass ?>"><?= $payLabel ?></span>
    </div>
    <?php if (!empty($doc['fee_breakdown'])): ?>
    <div class="doc-section-title">Fee Breakdown</div>
    <table class="doc-table">
        <thead><tr><th>Description</th><th style="text-align:right">Amount</th></tr></thead>
        <tbody>
            <?php foreach ($doc['fee_breakdown'] as $fee): ?>
            <tr>
                <td><?= htmlspecialchars($fee['description'] ?? '') ?></td>
                <td style="text-align:right">₱<?= number_format(floatval($fee['amount'] ?? 0), 2) ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>
    <div class="summary-box">
        <div class="summary-row"><span>Tuition Fee</span><span>₱<?= number_format($doc['tuition_fee'], 2) ?></span></div>
        <div class="summary-row"><span>Miscellaneous Fees</span><span>₱<?= number_format($doc['misc_fees'], 2) ?></span></div>
        <div class="summary-row"><span>Other Fees</span><span>₱<?= number_format($doc['other_fees'], 2) ?></span></div>
        <div class="summary-row"><span>Total Assessment</span><span>₱<?= number_format($doc['total_assessment'], 2) ?></span></div>
        <div class="summary-row"><span>Amount Paid</span><span style="color:#059669">₱<?= number_format($doc['amount_paid'], 2) ?></span></div>
        <div class="summary-row balance-due"><span>Balance Due</span><span>₱<?= number_format($doc['balance'], 2) ?></span></div>
    </div>

    <?php
    // ══════════════════════════════════════════════════
    // STUDY LOAD
    // ══════════════════════════════════════════════════
    elseif ($docType === 'study_load' && $doc):
        $teacherName = trim(($doc['teacher_fname'] ?? '') . ' ' . ($doc['teacher_lname'] ?? ''));
    ?>
    <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:1rem;margin-bottom:1rem">
        <div>
            <label style="font-size:0.7rem;color:#8892a4;display:block">Academic Year</label>
            <strong><?= htmlspecialchars($doc['academic_year']) ?></strong>
        </div>
        <div>
            <label style="font-size:0.7rem;color:#8892a4;display:block">Semester</label>
            <strong><?= htmlspecialchars($doc['semester']) ?></strong>
        </div>
        <div>
            <label style="font-size:0.7rem;color:#8892a4;display:block">Section</label>
            <strong><?= htmlspecialchars($doc['section'] ?? '—') ?></strong>
        </div>
    </div>
    <div class="doc-section-title">Subject Schedule</div>
    <table class="doc-table">
        <thead>
            <tr>
                <th>Code</th><th>Subject Name</th><th>Units</th>
                <th>Days</th><th>Time</th><th>Room</th><th>Instructor</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach (($doc['subjects'] ?? []) as $s): ?>
            <tr>
                <td><?= htmlspecialchars($s['code'] ?? '') ?></td>
                <td><?= htmlspecialchars($s['name'] ?? '') ?></td>
                <td style="text-align:center"><?= intval($s['units'] ?? 3) ?></td>
                <td><?= htmlspecialchars($s['days'] ?? '') ?></td>
                <td><?= htmlspecialchars($s['time'] ?? '') ?></td>
                <td><?= htmlspecialchars($s['room'] ?? '') ?></td>
                <td><?= htmlspecialchars($s['instructor'] ?? '') ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    <div class="summary-box">
        <div class="summary-row"><span>Total Units</span><span><?= $doc['total_units'] ?></span></div>
    </div>

    <?php
    // ══════════════════════════════════════════════════
    // FORM 137
    // ══════════════════════════════════════════════════
    elseif ($docType === 'form137' && $doc):
        $teacherName = trim(($doc['teacher_fname'] ?? '') . ' ' . ($doc['teacher_lname'] ?? ''));
    ?>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:1rem;margin-bottom:1rem">
        <div><label style="font-size:0.7rem;color:#8892a4;display:block">LRN</label><strong><?= htmlspecialchars($doc['lrn'] ?? '—') ?></strong></div>
        <div><label style="font-size:0.7rem;color:#8892a4;display:block">School Year</label><strong><?= htmlspecialchars($doc['school_year'] ?? '—') ?></strong></div>
        <div><label style="font-size:0.7rem;color:#8892a4;display:block">Grade Level</label><strong><?= htmlspecialchars($doc['grade_level'] ?? '—') ?></strong></div>
        <div><label style="font-size:0.7rem;color:#8892a4;display:block">Section</label><strong><?= htmlspecialchars($doc['section'] ?? '—') ?></strong></div>
        <div><label style="font-size:0.7rem;color:#8892a4;display:block">Gen. Average</label><strong><?= $doc['general_average'] ? number_format($doc['general_average'], 2) : '—' ?></strong></div>
        <div><label style="font-size:0.7rem;color:#8892a4;display:block">Conduct</label><strong><?= htmlspecialchars($doc['conduct_grade'] ?? '—') ?></strong></div>
    </div>
    <div class="doc-section-title">Subject Grades by Quarter</div>
    <table class="doc-table">
        <thead>
            <tr>
                <th>Subject</th>
                <th style="text-align:center">Q1</th><th style="text-align:center">Q2</th>
                <th style="text-align:center">Q3</th><th style="text-align:center">Q4</th>
                <th style="text-align:center">Final</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach (($doc['records'] ?? []) as $r): ?>
            <tr>
                <td><?= htmlspecialchars($r['subject'] ?? '') ?></td>
                <td style="text-align:center"><?= $r['q1'] ?? '—' ?></td>
                <td style="text-align:center"><?= $r['q2'] ?? '—' ?></td>
                <td style="text-align:center"><?= $r['q3'] ?? '—' ?></td>
                <td style="text-align:center"><?= $r['q4'] ?? '—' ?></td>
                <td class="grade-val"><?= $r['final'] ?? '—' ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <?php
    // ══════════════════════════════════════════════════
    // FORM 138
    // ══════════════════════════════════════════════════
    elseif ($docType === 'form138' && $doc):
        $teacherName = trim(($doc['teacher_fname'] ?? '') . ' ' . ($doc['teacher_lname'] ?? ''));
    ?>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:1rem;margin-bottom:1rem">
        <div><label style="font-size:0.7rem;color:#8892a4;display:block">LRN</label><strong><?= htmlspecialchars($doc['lrn'] ?? '—') ?></strong></div>
        <div><label style="font-size:0.7rem;color:#8892a4;display:block">School Year</label><strong><?= htmlspecialchars($doc['school_year'] ?? '—') ?></strong></div>
        <div><label style="font-size:0.7rem;color:#8892a4;display:block">Grade Level</label><strong><?= htmlspecialchars($doc['grade_level'] ?? '—') ?></strong></div>
        <div><label style="font-size:0.7rem;color:#8892a4;display:block">Section</label><strong><?= htmlspecialchars($doc['section'] ?? '—') ?></strong></div>
        <div><label style="font-size:0.7rem;color:#8892a4;display:block">Gen. Average</label><strong><?= $doc['general_average'] ? number_format($doc['general_average'], 2) : '—' ?></strong></div>
    </div>
    <div class="doc-section-title">Report Card Grades</div>
    <table class="doc-table">
        <thead>
            <tr>
                <th>Subject</th>
                <th style="text-align:center">Q1</th><th style="text-align:center">Q2</th>
                <th style="text-align:center">Q3</th><th style="text-align:center">Q4</th>
                <th style="text-align:center">Final</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach (($doc['records'] ?? []) as $r): ?>
            <tr>
                <td><?= htmlspecialchars($r['subject'] ?? '') ?></td>
                <td style="text-align:center"><?= $r['q1'] ?? '—' ?></td>
                <td style="text-align:center"><?= $r['q2'] ?? '—' ?></td>
                <td style="text-align:center"><?= $r['q3'] ?? '—' ?></td>
                <td style="text-align:center"><?= $r['q4'] ?? '—' ?></td>
                <td class="grade-val"><?= $r['final'] ?? '—' ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <?php
    // ══════════════════════════════════════════════════
    // CERTIFICATE OF ENROLLMENT
    // ══════════════════════════════════════════════════
    elseif ($docType === 'coe' && $doc):
        $teacherName = trim(($doc['teacher_fname'] ?? '') . ' ' . ($doc['teacher_lname'] ?? ''));
    ?>
    <div class="cert-body">
        <div class="cert-title">Certificate of Enrollment</div>
        <div class="cert-subtitle">Official Certification</div>
        <div class="cert-to">This is to certify that</div>
        <div class="cert-name"><?= htmlspecialchars($studentName) ?></div>
        <div class="cert-text">
            with Student ID <strong><?= htmlspecialchars($ticket['student_code']) ?></strong>
            is officially enrolled at <strong><?= htmlspecialchars($schoolName) ?></strong>
            for the <strong><?= htmlspecialchars($doc['semester']) ?></strong>
            of Academic Year <strong><?= htmlspecialchars($doc['academic_year']) ?></strong>.
        </div>
        <div class="cert-detail-grid">
            <div class="cert-detail-item">
                <label>Course / Program</label>
                <span><?= htmlspecialchars($doc['course'] ?: ($ticket['course'] ?? '—')) ?></span>
            </div>
            <div class="cert-detail-item">
                <label>Year Level</label>
                <span><?= htmlspecialchars($doc['year_level'] ?: ($ticket['year_level'] ?? '—')) ?></span>
            </div>
            <div class="cert-detail-item">
                <label>Semester</label>
                <span><?= htmlspecialchars($doc['semester']) ?></span>
            </div>
            <div class="cert-detail-item">
                <label>Academic Year</label>
                <span><?= htmlspecialchars($doc['academic_year']) ?></span>
            </div>
            <div class="cert-detail-item">
                <label>Date Issued</label>
                <span><?= htmlspecialchars($doc['issued_date']) ?></span>
            </div>
            <div class="cert-detail-item">
                <label>Purpose</label>
                <span><?= htmlspecialchars($doc['purpose'] ?: 'General purposes') ?></span>
            </div>
        </div>
        <?php if ($doc['remarks']): ?>
        <p style="font-size:0.82rem;color:#4a5568;margin-top:0.5rem">
            <strong>Remarks:</strong> <?= htmlspecialchars($doc['remarks']) ?>
        </p>
        <?php endif; ?>
    </div>

    <?php
    // ══════════════════════════════════════════════════
    // GOOD MORAL CERTIFICATE
    // ══════════════════════════════════════════════════
    elseif ($docType === 'good_moral' && $doc):
        $teacherName = trim(($doc['teacher_fname'] ?? '') . ' ' . ($doc['teacher_lname'] ?? ''));
    ?>
    <div class="cert-body">
        <div class="cert-title">Certificate of Good Moral Character</div>
        <div class="cert-subtitle">Official Certification</div>
        <div class="cert-to">This is to certify that</div>
        <div class="cert-name"><?= htmlspecialchars($studentName) ?></div>
        <div class="cert-text">
            with Student ID <strong><?= htmlspecialchars($ticket['student_code']) ?></strong>,
            a student of <strong><?= htmlspecialchars($schoolName) ?></strong>
            for Academic Year <strong><?= htmlspecialchars($doc['academic_year']) ?></strong>,
            <?php if ($doc['character_description']): ?>
                <?= htmlspecialchars($doc['character_description']) ?>
            <?php else: ?>
                is known to be of good moral character and has not been involved in any disciplinary action during their enrollment in this institution.
            <?php endif; ?>
        </div>
        <div class="cert-detail-grid">
            <div class="cert-detail-item">
                <label>Academic Year</label>
                <span><?= htmlspecialchars($doc['academic_year']) ?></span>
            </div>
            <div class="cert-detail-item">
                <label>Date Issued</label>
                <span><?= htmlspecialchars($doc['issued_date']) ?></span>
            </div>
            <div class="cert-detail-item" style="grid-column:1/-1">
                <label>Purpose</label>
                <span><?= htmlspecialchars($doc['purpose'] ?: 'General purposes') ?></span>
            </div>
        </div>
        <?php if ($doc['remarks']): ?>
        <p style="font-size:0.82rem;color:#4a5568;margin-top:0.5rem">
            <strong>Remarks:</strong> <?= htmlspecialchars($doc['remarks']) ?>
        </p>
        <?php endif; ?>
    </div>

    <?php
    // ══════════════════════════════════════════════════
    // HONORABLE DISMISSAL
    // ══════════════════════════════════════════════════
    elseif ($docType === 'honorable' && $doc):
        $teacherName = trim(($doc['teacher_fname'] ?? '') . ' ' . ($doc['teacher_lname'] ?? ''));
    ?>
    <div class="student-band" style="margin:-1.5rem -2rem 1.5rem;padding:1rem 2rem">
        <div class="sinfo-item"><label>Student Name</label><span><?= htmlspecialchars($studentName) ?></span></div>
        <div class="sinfo-item"><label>Student ID</label><span><?= htmlspecialchars($ticket['student_code']) ?></span></div>
        <div class="sinfo-item"><label>Course</label><span><?= htmlspecialchars($ticket['course'] ?? '—') ?></span></div>
        <div class="sinfo-item"><label>Email</label><span><?= htmlspecialchars($ticket['email']) ?></span></div>
    </div>
    <div class="formal-box">
        <div class="formal-box-title">Honorable Dismissal</div>
        <p style="font-size:0.9rem;color:#2d3748;line-height:1.7;margin-bottom:1rem">
            This is to certify that <strong><?= htmlspecialchars($studentName) ?></strong>
            (Student ID: <?= htmlspecialchars($ticket['student_code']) ?>) was a bona fide student of
            <strong><?= htmlspecialchars($schoolName) ?></strong> and is hereby honorably dismissed
            from this institution.
        </p>
        <div class="info-grid">
            <div class="info-item"><label>Last Academic Year</label><span><?= htmlspecialchars($doc['academic_year']) ?></span></div>
            <div class="info-item"><label>Last Semester</label><span><?= htmlspecialchars($doc['last_semester']) ?></span></div>
            <?php if ($doc['last_gpa']): ?>
            <div class="info-item"><label>Last GPA</label><span><?= number_format($doc['last_gpa'], 4) ?></span></div>
            <?php endif; ?>
            <?php if ($doc['units_earned']): ?>
            <div class="info-item"><label>Total Units Earned</label><span><?= $doc['units_earned'] ?></span></div>
            <?php endif; ?>
            <div class="info-item" style="grid-column:1/-1">
                <label>Reason</label>
                <span><?= htmlspecialchars($doc['reason'] ?: '—') ?></span>
            </div>
            <div class="info-item"><label>Date Issued</label><span><?= htmlspecialchars($doc['issued_date']) ?></span></div>
        </div>
    </div>
    <?php if ($doc['remarks']): ?>
    <p style="margin-top:0.8rem;font-size:0.82rem;color:#4a5568">
        <strong>Remarks:</strong> <?= htmlspecialchars($doc['remarks']) ?>
    </p>
    <?php endif; ?>

    <?php
    // ══════════════════════════════════════════════════
    // DIPLOMA REPLACEMENT
    // ══════════════════════════════════════════════════
    elseif ($docType === 'diploma' && $doc):
        $teacherName = trim(($doc['teacher_fname'] ?? '') . ' ' . ($doc['teacher_lname'] ?? ''));
    ?>
    <div class="student-band" style="margin:-1.5rem -2rem 1.5rem;padding:1rem 2rem">
        <div class="sinfo-item"><label>Student Name</label><span><?= htmlspecialchars($studentName) ?></span></div>
        <div class="sinfo-item"><label>Student ID</label><span><?= htmlspecialchars($ticket['student_code']) ?></span></div>
        <div class="sinfo-item"><label>Course</label><span><?= htmlspecialchars($ticket['course'] ?? '—') ?></span></div>
        <div class="sinfo-item"><label>Email</label><span><?= htmlspecialchars($ticket['email']) ?></span></div>
    </div>
    <div class="formal-box">
        <div class="formal-box-title">Diploma Replacement Authorization</div>
        <p style="font-size:0.9rem;color:#2d3748;line-height:1.7;margin-bottom:1rem">
            This is to certify that <strong><?= htmlspecialchars($studentName) ?></strong>
            successfully completed the requirements for the degree of
            <strong><?= htmlspecialchars($doc['degree_title']) ?></strong>
            <?php if ($doc['major']): ?>
                major in <strong><?= htmlspecialchars($doc['major']) ?></strong>
            <?php endif; ?>
            and graduated from <strong><?= htmlspecialchars($schoolName) ?></strong>
            in <strong><?= htmlspecialchars($doc['graduation_year']) ?></strong>.
            This document serves as an official authorization for diploma replacement.
        </p>
        <div class="info-grid">
            <div class="info-item"><label>Degree Title</label><span><?= htmlspecialchars($doc['degree_title']) ?></span></div>
            <?php if ($doc['major']): ?>
            <div class="info-item"><label>Major</label><span><?= htmlspecialchars($doc['major']) ?></span></div>
            <?php endif; ?>
            <div class="info-item"><label>Graduation Year</label><span><?= htmlspecialchars($doc['graduation_year']) ?></span></div>
            <?php if ($doc['latin_honor']): ?>
            <div class="info-item"><label>Latin Honor</label><span><?= htmlspecialchars($doc['latin_honor']) ?></span></div>
            <?php endif; ?>
            <div class="info-item" style="grid-column:1/-1">
                <label>Reason for Replacement</label>
                <span><?= htmlspecialchars($doc['reason_for_replacement'] ?: '—') ?></span>
            </div>
            <div class="info-item"><label>Date Issued</label><span><?= htmlspecialchars($doc['issued_date']) ?></span></div>
        </div>
    </div>
    <?php if ($doc['remarks']): ?>
    <p style="margin-top:0.8rem;font-size:0.82rem;color:#4a5568">
        <strong>Remarks:</strong> <?= htmlspecialchars($doc['remarks']) ?>
    </p>
    <?php endif; ?>

    <?php
    // ══════════════════════════════════════════════════
    // OTHER / GENERAL DOCUMENT
    // ══════════════════════════════════════════════════
    elseif ($docType === 'other' && $doc):
        $teacherName = trim(($doc['teacher_fname'] ?? '') . ' ' . ($doc['teacher_lname'] ?? ''));
    ?>
    <div class="cert-body">
        <div class="cert-title"><?= htmlspecialchars($doc['doc_title'] ?: 'Official Document') ?></div>
        <div class="cert-subtitle">Issued by the Registrar's Office</div>
        <div class="cert-to">Issued to</div>
        <div class="cert-name"><?= htmlspecialchars($studentName) ?></div>
        <div class="cert-text">
            <?= nl2br(htmlspecialchars($doc['content'] ?: "This document has been officially issued by the Registrar's Office.")) ?>
        </div>
        <div class="cert-detail-grid">
            <div class="cert-detail-item">
                <label>Student ID</label>
                <span><?= htmlspecialchars($ticket['student_code']) ?></span>
            </div>
            <div class="cert-detail-item">
                <label>Date Issued</label>
                <span><?= htmlspecialchars($doc['issued_date']) ?></span>
            </div>
        </div>
        <?php if ($doc['remarks']): ?>
        <p style="font-size:0.82rem;color:#4a5568;margin-top:0.5rem">
            <strong>Remarks:</strong> <?= htmlspecialchars($doc['remarks']) ?>
        </p>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <!-- ── SIGNATURE BLOCK ── -->
    <?php
    $signatoryName = !empty($teacherName) ? $teacherName : 'The Registrar';
    if (!in_array($docType, ['coe','good_moral','other'])):
    ?>
    <div class="sig-block">
        <div>
            <div style="height:2.5rem"></div>
            <div class="sig-line"><?= htmlspecialchars($studentName) ?></div>
            <div class="sig-label">Student's Signature over Printed Name</div>
        </div>
        <div>
            <div style="height:2.5rem"></div>
            <div class="sig-line"><?= htmlspecialchars($signatoryName) ?></div>
            <div class="sig-label">Authorized Signatory / Registrar</div>
        </div>
    </div>
    <?php else: ?>
    <!-- Single centered signature for certificate-style docs -->
    <div style="margin-top:3rem;text-align:center;padding-top:1.5rem;border-top:1px solid #e5e7f0">
        <div style="display:inline-block;min-width:260px">
            <div style="height:2.5rem"></div>
            <div style="border-top:1.5px solid #1a1a2a;padding-top:0.4rem;font-size:0.9rem;color:#1a1a2a;font-weight:600">
                <?= htmlspecialchars($signatoryName) ?>
            </div>
            <div style="font-size:0.72rem;color:#8892a4;margin-top:2px">Registrar / Authorized Signatory</div>
        </div>
    </div>
    <?php endif; ?>

    </div><!-- end doc-body -->

    <!-- WATERMARK -->
    <div class="doc-watermark">
        <i class="fas fa-shield-check" style="margin-right:5px;color:#a0aec0"></i>
        This document is officially issued by <?= htmlspecialchars($schoolName) ?> through the RTS Portal.
        Ticket: <?= htmlspecialchars($ticket['ticket_number']) ?> &middot; Generated: <?= date('F d, Y g:i A') ?>
    </div>

</div><!-- end doc-sheet -->
</div><!-- end doc-wrap -->
<?php endif; ?>

</body>
</html>