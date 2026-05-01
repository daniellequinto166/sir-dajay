<?php
// Database configuration
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'rts_database');

// All schools — key = school code, prefix = LRN prefix
define('SCHOOLS', [
    'SCC'   => ['name' => "St. Cecilia's College - Cebu",                  'prefix' => 'SCC',  'example' => 'SCC-24-0000001'],
    'TCC'   => ['name' => 'Talisay City College',                           'prefix' => 'TCC',  'example' => 'TCC-24-0000001'],
    'USC'   => ['name' => 'University of San Carlos',                       'prefix' => 'USC',  'example' => 'USC-24-0000001'],
    'CIT'   => ['name' => 'Cebu Institute of Technology - University',      'prefix' => 'CIT',  'example' => 'CIT-24-0000001'],
    'UC'    => ['name' => 'University of Cebu',                             'prefix' => 'UC',   'example' => 'UC-24-0000001'],
    'UV'    => ['name' => 'University of the Visayas',                      'prefix' => 'UV',   'example' => 'UV-24-0000001'],
    'CSU'   => ['name' => 'Cebu State University (formerly CSCST)',         'prefix' => 'CSU',  'example' => 'CSU-24-0000001'],
    'CEBCU' => ['name' => 'Cebu Normal University',                         'prefix' => 'CNU',  'example' => 'CNU-24-0000001'],
    'SWU'   => ['name' => 'Southwestern University PHINMA',                 'prefix' => 'SWU',  'example' => 'SWU-24-0000001'],
    'USJR'  => ['name' => 'University of San Jose-Recoletos',               'prefix' => 'USJR', 'example' => 'USJR-24-0000001'],
    'ADCU'  => ['name' => 'Ateneo de Cebu',                                 'prefix' => 'ADC',  'example' => 'ADC-24-0000001'],
    'BISU'  => ['name' => 'Bohol Island State University - Cebu Campus',    'prefix' => 'BISU', 'example' => 'BISU-24-0000001'],
    'CCIT'  => ['name' => 'Cebu College of Commerce and Technology',        'prefix' => 'CCIT', 'example' => 'CCIT-24-0000001'],
    'CCTC'  => ['name' => 'Cebu Technological College',                     'prefix' => 'CCTC', 'example' => 'CCTC-24-0000001'],
    'CMC'   => ['name' => 'Cebu Medical Center College',                    'prefix' => 'CMC',  'example' => 'CMC-24-0000001'],
    'CTU'   => ['name' => 'Cebu Technological University',                  'prefix' => 'CTU',  'example' => 'CTU-24-0000001'],
    'DCC'   => ['name' => 'Don Carlos A. Gothong Memorial College',         'prefix' => 'DCC',  'example' => 'DCC-24-0000001'],
    'HCC'   => ['name' => 'Holy Cross College - Cebu',                      'prefix' => 'HCC',  'example' => 'HCC-24-0000001'],
    'IHK'   => ['name' => 'Instituto de Hijas de Kasiglahan',               'prefix' => 'IHK',  'example' => 'IHK-24-0000001'],
    'JMC'   => ['name' => 'Jagobiao Maritime College',                      'prefix' => 'JMC',  'example' => 'JMC-24-0000001'],
    'MCC'   => ['name' => 'Mandaue City College',                           'prefix' => 'MCC',  'example' => 'MCC-24-0000001'],
    'MGC'   => ['name' => 'Marian College of Tagum - Cebu Campus',          'prefix' => 'MGC',  'example' => 'MGC-24-0000001'],
    'PCCR'  => ['name' => 'Philippine College of Criminology - Cebu',       'prefix' => 'PCCR', 'example' => 'PCCR-24-0000001'],
    'RCC'   => ['name' => 'Ramos College - Cebu',                           'prefix' => 'RCC',  'example' => 'RCC-24-0000001'],
    'SBC'   => ['name' => 'Saint Benedict College of Cebu',                 'prefix' => 'SBC',  'example' => 'SBC-24-0000001'],
    'SPC'   => ['name' => 'Saint Paul College - Cebu',                      'prefix' => 'SPC',  'example' => 'SPC-24-0000001'],
    'SSC'   => ['name' => "Saint Scholastica's College - Cebu",             'prefix' => 'SSC',  'example' => 'SSC-24-0000001'],
    'STI'   => ['name' => 'STI College Cebu',                               'prefix' => 'STI',  'example' => 'STI-24-0000001'],
    'UACP'  => ['name' => 'University of the Assumption - Cebu Campus',     'prefix' => 'UACP', 'example' => 'UACP-24-0000001'],
    'VCC'   => ['name' => 'Visayas Community College',                      'prefix' => 'VCC',  'example' => 'VCC-24-0000001'],
]);

define('YEAR_LEVELS', ['1st Year','2nd Year','3rd Year','4th Year','5th Year','Graduate','Alumni']);

define('COURSES', [
    'BS Computer Science','BS Information Technology','BS Engineering','BS Education',
    'BS Nursing','BS Accountancy','BS Business Administration','AB Communication',
    'BS Psychology','BS Architecture','BS Criminal Justice','BS Tourism',
    'BS Hospitality Management','BS Medical Technology','BS Pharmacy',
    'BS Dentistry','BS Medicine','BS Law','BS Social Work','Other'
]);

// Request types
define('REQUEST_TYPES', [
    'grades'     => 'Grade Report',
    'permit'     => 'Enrollment Permit',
    'tor'        => 'Transcript of Records',
    'soa'        => 'Statement of Account',
    'study_load' => 'Study Load',
    'form137'    => 'Form 137',
    'form138'    => 'Form 138',
    'coe'        => 'Certificate of Enrollment',
    'good_moral' => 'Good Moral Certificate',
    'honorable'  => 'Honorable Dismissal',
    'diploma'    => 'Diploma Replacement',
    'other'      => 'Other',
]);

function getDB() {
    $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
    if ($conn->connect_error) {
        die("Connection failed: " . $conn->connect_error);
    }
    return $conn;
}

// Self-registration is DISABLED — always returns false
function isFirstUser(): bool {
    return false;
}

/**
 * Generate a school-specific LRN student ID.
 * Format: PREFIX-YY-NNNNNNN  e.g. SCC-25-0000042
 */
function generateStudentLRN(string $schoolKey): string {
    $prefix = SCHOOLS[$schoolKey]['prefix'] ?? $schoolKey;
    $year   = date('y');
    $db     = getDB();
    $esc    = $db->real_escape_string($schoolKey);
    $row    = $db->query("SELECT COUNT(*) c FROM users WHERE school='$esc' AND role='student'")->fetch_assoc();
    $seq    = intval($row['c']) + 1;
    $db->close();
    return strtoupper($prefix) . '-' . $year . '-' . str_pad($seq, 7, '0', STR_PAD_LEFT);
}

function initDB() {
    $conn = new mysqli(DB_HOST, DB_USER, DB_PASS);
    if ($conn->connect_error) die("Connection failed: " . $conn->connect_error);

    if (!$conn->query("CREATE DATABASE IF NOT EXISTS `" . DB_NAME . "`")) {
        die("Database creation failed: " . $conn->error);
    }
    if (!$conn->select_db(DB_NAME)) {
        die("Database selection failed: " . $conn->error);
    }

    // ── Users table ─────────────────────────────────────────────────────────
    $conn->query("CREATE TABLE IF NOT EXISTS users (
        id INT AUTO_INCREMENT PRIMARY KEY,
        student_id VARCHAR(100) NOT NULL,
        first_name VARCHAR(100) NOT NULL,
        last_name VARCHAR(100) NOT NULL,
        email VARCHAR(150) NOT NULL,
        password VARCHAR(255) NOT NULL,
        course VARCHAR(100),
        year_level VARCHAR(20),
        school VARCHAR(20),
        role ENUM('student','teacher','admin') DEFAULT 'student',
        created_by_admin TINYINT(1) DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY unique_student_id (student_id),
        UNIQUE KEY unique_email (email)
    )");

    $conn->query("ALTER TABLE users MODIFY COLUMN student_id VARCHAR(100) NOT NULL");
    $conn->query("ALTER TABLE users MODIFY COLUMN role ENUM('student','teacher','admin') DEFAULT 'student'");
    $conn->query("ALTER TABLE users ADD COLUMN IF NOT EXISTS school VARCHAR(20) AFTER year_level");
    $conn->query("ALTER TABLE users ADD COLUMN IF NOT EXISTS created_by_admin TINYINT(1) DEFAULT 0 AFTER role");

    // ── Tickets table ────────────────────────────────────────────────────────
    $conn->query("CREATE TABLE IF NOT EXISTS tickets (
        id INT AUTO_INCREMENT PRIMARY KEY,
        ticket_number VARCHAR(30) UNIQUE NOT NULL,
        user_id INT NOT NULL,
        request_type VARCHAR(100) NOT NULL,
        purpose TEXT,
        semester VARCHAR(50),
        school_year VARCHAR(20),
        copies INT DEFAULT 1,
        notes TEXT,
        status ENUM('pending','approved','ready','claimed') DEFAULT 'pending',
        admin_remarks TEXT,
        assigned_teacher_id INT DEFAULT NULL,
        grade_flow_status VARCHAR(30) DEFAULT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    )");

    $conn->query("ALTER TABLE tickets ADD COLUMN IF NOT EXISTS assigned_teacher_id INT DEFAULT NULL");
    $conn->query("ALTER TABLE tickets ADD COLUMN IF NOT EXISTS grade_flow_status VARCHAR(30) DEFAULT NULL");

    // ── Notifications ────────────────────────────────────────────────────────
    $conn->query("CREATE TABLE IF NOT EXISTS notifications (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        ticket_id INT,
        message TEXT NOT NULL,
        is_read TINYINT(1) DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    )");

    // ── Grades table (teacher can attach at ANY TIME, independent of tickets) ─
    $conn->query("CREATE TABLE IF NOT EXISTS grades (
        id           INT AUTO_INCREMENT PRIMARY KEY,
        student_id   INT NOT NULL,
        teacher_id   INT NOT NULL,
        ticket_id    INT DEFAULT NULL,
        subject_code VARCHAR(50)  DEFAULT NULL,
        subject_name VARCHAR(200) NOT NULL,
        grade        DECIMAL(5,2) NOT NULL,
        units        INT DEFAULT 3,
        semester     VARCHAR(50)  DEFAULT NULL,
        school_year  VARCHAR(20)  DEFAULT NULL,
        remarks      VARCHAR(50)  DEFAULT 'PASSED',
        date_attached TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        created_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE,
        FOREIGN KEY (teacher_id) REFERENCES users(id) ON DELETE CASCADE,
        FOREIGN KEY (ticket_id)  REFERENCES tickets(id) ON DELETE SET NULL
    )");

    // Add subject_name alias column if old schema used 'subject'
    $conn->query("ALTER TABLE grades ADD COLUMN IF NOT EXISTS subject_name VARCHAR(200) NOT NULL DEFAULT '' AFTER subject_code");
    $conn->query("ALTER TABLE grades ADD COLUMN IF NOT EXISTS date_attached TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER remarks");

    // ── Teacher assignments ──────────────────────────────────────────────────
    $conn->query("CREATE TABLE IF NOT EXISTS teacher_assignments (
        id INT AUTO_INCREMENT PRIMARY KEY,
        teacher_id INT NOT NULL,
        request_type VARCHAR(100) NOT NULL DEFAULT 'grades',
        school VARCHAR(20),
        year_level VARCHAR(20),
        section VARCHAR(50),
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY unique_assignment (teacher_id, request_type, school),
        FOREIGN KEY (teacher_id) REFERENCES users(id) ON DELETE CASCADE
    )");

    $conn->query("ALTER TABLE teacher_assignments ADD COLUMN IF NOT EXISTS year_level VARCHAR(20) AFTER school");
    $conn->query("ALTER TABLE teacher_assignments ADD COLUMN IF NOT EXISTS section VARCHAR(50) AFTER year_level");

    // ── Messages ─────────────────────────────────────────────────────────────
    $conn->query("CREATE TABLE IF NOT EXISTS messages (
        id INT AUTO_INCREMENT PRIMARY KEY,
        sender_id INT NOT NULL,
        receiver_id INT NOT NULL,
        ticket_id INT DEFAULT NULL,
        subject VARCHAR(255),
        body TEXT NOT NULL,
        is_read TINYINT(1) DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (sender_id) REFERENCES users(id) ON DELETE CASCADE,
        FOREIGN KEY (receiver_id) REFERENCES users(id) ON DELETE CASCADE
    )");

    // ── Document tables ───────────────────────────────────────────────────────
    $conn->query("CREATE TABLE IF NOT EXISTS enrollment_permits (
        id INT AUTO_INCREMENT PRIMARY KEY,
        ticket_id INT NOT NULL UNIQUE,
        student_id INT NOT NULL,
        admin_id INT DEFAULT NULL,
        teacher_id INT DEFAULT NULL,
        academic_year VARCHAR(20),
        semester VARCHAR(50),
        course VARCHAR(100),
        year_level VARCHAR(20),
        section VARCHAR(50),
        subjects TEXT,
        total_units INT DEFAULT 0,
        status ENUM('draft','issued') DEFAULT 'issued',
        issued_date DATE,
        remarks TEXT,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (ticket_id) REFERENCES tickets(id) ON DELETE CASCADE,
        FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE
    )");
    $conn->query("ALTER TABLE enrollment_permits ADD COLUMN IF NOT EXISTS teacher_id INT DEFAULT NULL AFTER admin_id");

    $conn->query("CREATE TABLE IF NOT EXISTS tor_records (
        id INT AUTO_INCREMENT PRIMARY KEY,
        ticket_id INT NOT NULL UNIQUE,
        student_id INT NOT NULL,
        admin_id INT DEFAULT NULL,
        teacher_id INT DEFAULT NULL,
        records TEXT,
        gpa DECIMAL(5,2) DEFAULT NULL,
        total_units INT DEFAULT 0,
        remarks TEXT,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (ticket_id) REFERENCES tickets(id) ON DELETE CASCADE,
        FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE
    )");

    $conn->query("CREATE TABLE IF NOT EXISTS soa_records (
        id INT AUTO_INCREMENT PRIMARY KEY,
        ticket_id INT NOT NULL UNIQUE,
        student_id INT NOT NULL,
        admin_id INT DEFAULT NULL,
        teacher_id INT DEFAULT NULL,
        academic_year VARCHAR(20),
        semester VARCHAR(50),
        tuition_fee DECIMAL(10,2) DEFAULT 0,
        misc_fees DECIMAL(10,2) DEFAULT 0,
        other_fees DECIMAL(10,2) DEFAULT 0,
        total_assessment DECIMAL(10,2) DEFAULT 0,
        amount_paid DECIMAL(10,2) DEFAULT 0,
        balance DECIMAL(10,2) DEFAULT 0,
        payment_status ENUM('paid','partial','unpaid') DEFAULT 'unpaid',
        fee_breakdown TEXT,
        remarks TEXT,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (ticket_id) REFERENCES tickets(id) ON DELETE CASCADE,
        FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE
    )");

    $conn->query("CREATE TABLE IF NOT EXISTS study_load_records (
        id INT AUTO_INCREMENT PRIMARY KEY,
        ticket_id INT NOT NULL UNIQUE,
        student_id INT NOT NULL,
        admin_id INT DEFAULT NULL,
        teacher_id INT DEFAULT NULL,
        academic_year VARCHAR(20),
        semester VARCHAR(50),
        course VARCHAR(100),
        year_level VARCHAR(20),
        section VARCHAR(50),
        subjects TEXT,
        total_units INT DEFAULT 0,
        remarks TEXT,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (ticket_id) REFERENCES tickets(id) ON DELETE CASCADE,
        FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE
    )");

    $conn->query("CREATE TABLE IF NOT EXISTS form137_records (
        id INT AUTO_INCREMENT PRIMARY KEY,
        ticket_id INT NOT NULL UNIQUE,
        student_id INT NOT NULL,
        admin_id INT DEFAULT NULL,
        teacher_id INT DEFAULT NULL,
        lrn VARCHAR(50),
        school_name VARCHAR(200),
        school_year VARCHAR(20),
        grade_level VARCHAR(20),
        section VARCHAR(50),
        general_average DECIMAL(5,2),
        conduct_grade VARCHAR(20),
        records TEXT,
        remarks TEXT,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (ticket_id) REFERENCES tickets(id) ON DELETE CASCADE,
        FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE
    )");

    $conn->query("CREATE TABLE IF NOT EXISTS form138_records (
        id INT AUTO_INCREMENT PRIMARY KEY,
        ticket_id INT NOT NULL UNIQUE,
        student_id INT NOT NULL,
        admin_id INT DEFAULT NULL,
        teacher_id INT DEFAULT NULL,
        lrn VARCHAR(50),
        school_name VARCHAR(200),
        school_year VARCHAR(20),
        grade_level VARCHAR(20),
        section VARCHAR(50),
        general_average DECIMAL(5,2),
        records TEXT,
        remarks TEXT,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (ticket_id) REFERENCES tickets(id) ON DELETE CASCADE,
        FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE
    )");

    $conn->query("CREATE TABLE IF NOT EXISTS coe_records (
        id INT AUTO_INCREMENT PRIMARY KEY,
        ticket_id INT NOT NULL UNIQUE,
        student_id INT NOT NULL,
        admin_id INT DEFAULT NULL,
        teacher_id INT DEFAULT NULL,
        academic_year VARCHAR(20),
        semester VARCHAR(50),
        course VARCHAR(100),
        year_level VARCHAR(20),
        section VARCHAR(50),
        purpose TEXT,
        issued_date DATE,
        remarks TEXT,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (ticket_id) REFERENCES tickets(id) ON DELETE CASCADE,
        FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE
    )");

    $conn->query("CREATE TABLE IF NOT EXISTS good_moral_records (
        id INT AUTO_INCREMENT PRIMARY KEY,
        ticket_id INT NOT NULL UNIQUE,
        student_id INT NOT NULL,
        admin_id INT DEFAULT NULL,
        teacher_id INT DEFAULT NULL,
        academic_year VARCHAR(20),
        character_description TEXT,
        purpose TEXT,
        issued_date DATE,
        remarks TEXT,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (ticket_id) REFERENCES tickets(id) ON DELETE CASCADE,
        FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE
    )");

    $conn->query("CREATE TABLE IF NOT EXISTS honorable_dismissal_records (
        id INT AUTO_INCREMENT PRIMARY KEY,
        ticket_id INT NOT NULL UNIQUE,
        student_id INT NOT NULL,
        admin_id INT DEFAULT NULL,
        teacher_id INT DEFAULT NULL,
        academic_year VARCHAR(20),
        last_semester VARCHAR(50),
        last_gpa DECIMAL(5,2),
        units_earned INT,
        reason TEXT,
        issued_date DATE,
        remarks TEXT,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (ticket_id) REFERENCES tickets(id) ON DELETE CASCADE,
        FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE
    )");

    $conn->query("CREATE TABLE IF NOT EXISTS diploma_records (
        id INT AUTO_INCREMENT PRIMARY KEY,
        ticket_id INT NOT NULL UNIQUE,
        student_id INT NOT NULL,
        admin_id INT DEFAULT NULL,
        teacher_id INT DEFAULT NULL,
        degree_title VARCHAR(200),
        major VARCHAR(100),
        graduation_year VARCHAR(10),
        latin_honor VARCHAR(50),
        reason_for_replacement TEXT,
        issued_date DATE,
        remarks TEXT,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (ticket_id) REFERENCES tickets(id) ON DELETE CASCADE,
        FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE
    )");

    $conn->query("CREATE TABLE IF NOT EXISTS other_doc_records (
        id INT AUTO_INCREMENT PRIMARY KEY,
        ticket_id INT NOT NULL UNIQUE,
        student_id INT NOT NULL,
        admin_id INT DEFAULT NULL,
        teacher_id INT DEFAULT NULL,
        doc_title VARCHAR(200),
        content TEXT,
        issued_date DATE,
        remarks TEXT,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (ticket_id) REFERENCES tickets(id) ON DELETE CASCADE,
        FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE
    )");

    // ── Seed built-in admin accounts for every school ────────────────────────
    $adminPassword = password_hash('admin123', PASSWORD_DEFAULT);
    foreach (SCHOOLS as $schoolKey => $school) {
        $prefix = strtolower($school['prefix']);
        $email  = "admin.{$prefix}@school.com";
        $sid    = "ADMIN-{$schoolKey}";
        $fname  = 'Admin';
        $lname  = $school['name'];

        $chk = $conn->prepare("SELECT id FROM users WHERE school=? AND role='admin' LIMIT 1");
        $chk->bind_param("s", $schoolKey);
        $chk->execute();
        $exists = $chk->get_result()->num_rows > 0;
        $chk->close();

        if (!$exists) {
            $emailChk = $conn->prepare("SELECT id FROM users WHERE email=? LIMIT 1");
            $emailChk->bind_param("s", $email);
            $emailChk->execute();
            $emailExists = $emailChk->get_result()->num_rows > 0;
            $emailChk->close();
            if ($emailExists) $email = "admin.{$prefix}." . strtolower($schoolKey) . "@school.com";

            $sidChk = $conn->prepare("SELECT id FROM users WHERE student_id=? LIMIT 1");
            $sidChk->bind_param("s", $sid);
            $sidChk->execute();
            $sidExists = $sidChk->get_result()->num_rows > 0;
            $sidChk->close();
            if ($sidExists) $sid = "ADMIN-{$schoolKey}-" . time();

            $ins = $conn->prepare("INSERT INTO users (student_id, first_name, last_name, email, password, role, school, created_by_admin) VALUES (?,?,?,?,?,'admin',?,1)");
            $ins->bind_param("ssssss", $sid, $fname, $lname, $email, $adminPassword, $schoolKey);
            $ins->execute();
            $ins->close();
        }
    }

    $conn->close();
}

initDB();