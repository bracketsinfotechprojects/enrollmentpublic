<?php
include('includes/dbconnect.php');
if (session_status() === PHP_SESSION_NONE) { session_start(); }
if (!isset($_SESSION['user_id']) || $_SESSION['user_id'] === '') {
    header('Location: index.php'); exit;
}
if (@$_SESSION['user_type'] != 1 && @$_SESSION['user_type'] != 2) {
    header('Location: dashboard.php'); exit;
}

$success = false;
$error   = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_enrolment'])) {

    $f  = function($k) use ($connection) {
        return mysqli_real_escape_string($connection, trim((string)($_POST[$k] ?? '')));
    };
    $fi = function($k) { return intval($_POST[$k] ?? 0); };

    // Session info
    $sess_type = @$_SESSION['user_type'];
    if ($sess_type === 1)     $user_type = 'admin';
    elseif ($sess_type === 2) $user_type = 'staff';
    else                      $user_type = 'admin';
    $username_esc = mysqli_real_escape_string($connection, @$_SESSION['user_name'] ?? '');
    $coordinator  = mysqli_real_escape_string($connection, @$_SESSION['user_name'] ?? '');

    // DOB
    $dob_raw = trim((string)($_POST['dob'] ?? ''));
    $dob_sql = '';
    if ($dob_raw) {
        $dobj = DateTime::createFromFormat('d/m/Y', $dob_raw) ?: DateTime::createFromFormat('Y-m-d', $dob_raw);
        if ($dobj) $dob_sql = $dobj->format('Y-m-d');
    }
    $dob_val  = $dob_sql ? "'$dob_sql'" : 'NULL';
    $decl_raw = trim((string)($_POST['declaration_date'] ?? ''));
    $decl_val = "'" . ($decl_raw ?: date('Y-m-d')) . "'";

    // Course: resolve title and build JSON
    $sel_course_id    = intval($_POST['course_id'] ?? 0);
    $sel_course_title = '';
    if ($sel_course_id > 0) {
        $cr = mysqli_query($connection, "SELECT course_sname, course_name FROM courses WHERE course_id = $sel_course_id LIMIT 1");
        if ($cr && $crow = mysqli_fetch_assoc($cr)) {
            $sel_course_title = mysqli_real_escape_string($connection, $crow['course_sname'] . ' – ' . $crow['course_name']);
        }
    }
    $courses_json = mysqli_real_escape_string($connection, json_encode($sel_course_id > 0 ? [$sel_course_id] : []));

    // Gender: Male=1, Female=2, Other=3
    $gender_map   = ['Male' => 1, 'Female' => 2, 'Other' => 3];
    $gender_check = $gender_map[trim($_POST['gender'] ?? '')] ?? 0;

    // English read/write: Yes=1, No=2
    $eng_raw         = trim($_POST['english_literacy'] ?? '');
    $english_read_write = $eng_raw === 'Yes' ? 1 : ($eng_raw === 'No' ? 2 : 0);

    // Language spoken: Yes=1, No=2
    $lang_raw   = trim($_POST['speaks_other_lang'] ?? '');
    $lan_spoken = $lang_raw === 'Yes' ? 1 : ($lang_raw === 'No' ? 2 : 0);

    // Indigenous origin: No=1, Aboriginal=2, Torres Strait Islander=3
    $origin_map = ['No' => 1, 'Yes, Aboriginal' => 2, 'Yes, Torres Strait Islander' => 3];
    $origin     = $origin_map[trim($_POST['indigenous_status'] ?? '')] ?? 0;

    // Disability: Yes=1, No=2
    $dis_raw    = trim($_POST['has_disability'] ?? '');
    $disability = $dis_raw === 'Yes' ? 1 : ($dis_raw === 'No' ? 2 : 0);

    // Disability types (text → int codes matching enrolment_form_new.php)
    $dis_type_map = [
        'Hearing/Deaf' => 0, 'Physical' => 1, 'Intellect' => 2, 'Medical Condition' => 3,
        'Mental Illness' => 4, 'Acquired brain impairment' => 5, 'Learning' => 6, 'Vision' => 7
    ];
    $dis_arr  = isset($_POST['disability_types']) && is_array($_POST['disability_types']) ? $_POST['disability_types'] : [];
    $dis_ints = [];
    foreach ($dis_arr as $dt) {
        foreach ($dis_type_map as $label => $val) {
            if (stripos($dt, $label) !== false || stripos($label, $dt) !== false) {
                $dis_ints[] = $val; break;
            }
        }
    }
    $st_disability_type = mysqli_real_escape_string($connection, implode(',', $dis_ints));

    // Highest school level: Year 12=1, Year 11=2, Year 10=3, Year 9=4, Year 8 or below=5, Never=6
    $school_map   = [
        'Year 12 or equivalent' => 1, 'Year 11 or equivalent' => 2, 'Year 10 or equivalent' => 3,
        'Year 9 or equivalent'  => 4, 'Year 8 or below'       => 5, 'Never attended school'  => 6
    ];
    $highest_school = $school_map[trim($_POST['highest_school_level'] ?? '')] ?? 0;

    // Still in secondary: Yes=1, No=2
    $sec_raw    = trim($_POST['still_in_secondary'] ?? '');
    $sec_school = $sec_raw === 'Yes' ? 1 : ($sec_raw === 'No' ? 2 : 0);

    // Prior qualifications checkboxes → individual columns
    $prior_arr      = isset($_POST['prior_qualifications']) && is_array($_POST['prior_qualifications']) ? $_POST['prior_qualifications'] : [];
    $qual_cert1     = in_array('Certificate I', $prior_arr) ? 1 : 0;
    $qual_cert2     = in_array('Certificate II', $prior_arr) ? 1 : 0;
    $qual_cert3     = in_array('Certificate III (Trade Cert)', $prior_arr) ? 1 : 0;
    $qual_cert4     = in_array('Certificate IV (or advanced certificate/technician)', $prior_arr) ? 1 : 0;
    $qual_diploma   = in_array('Diploma (or associate diploma)', $prior_arr) ? 1 : 0;
    $qual_adv_diploma = in_array('Advanced Diploma/Associate Degree', $prior_arr) ? 1 : 0;
    $qual_bachelor  = in_array("Bachelor's Degree or Higher", $prior_arr) ? 1 : 0;
    $qual_other     = in_array('Other education (including certificates or overseas qualifications not listed above)', $prior_arr) ? 1 : 0;
    $qual_none      = in_array('None', $prior_arr) ? 1 : 0;

    // Employment status (text → int)
    $emp_map = [
        'Full-time employee' => 1, 'Part-time employee' => 2,
        'Self-employed - not employing others' => 3, 'Self-employed - employing others' => 4,
        'Employed - unpaid worker in a family business' => 5,
        'Unemployed - seeking full-time work' => 6, 'Unemployed - seeking part-time work' => 7,
        'Unemployed - not seeking employment' => 8
    ];
    $emp_status = $emp_map[trim($_POST['employment_status'] ?? '')] ?? 0;

    // Study reason (text → int)
    $reason_map = [
        'To get a job' => 1, 'To get a better job or promotion' => 2, 'It was a requirement for my job' => 3,
        'I wanted extra skills for my job' => 4, 'To start my own business' => 5,
        'To get into another course of study' => 6, 'To try for a different career' => 7,
        'To develop my existing business' => 8, 'For personal interest or self-development' => 9,
        'To get skills for community/voluntary work' => 10, 'Other reasons' => 11
    ];
    $study_reason       = $reason_map[trim($_POST['reason_for_course'] ?? '')] ?? 0;
    $study_reason_other = mysqli_real_escape_string($connection, $study_reason === 11 ? trim($_POST['reason_description'] ?? '') : '');

    // Credit transfer: Yes=1, No=2
    $ct_raw     = trim($_POST['credit_transfer'] ?? '');
    $cred_tansf = $ct_raw === 'Yes' ? 1 : ($ct_raw === 'No' ? 2 : 0);

    // Computer access: Yes=1, No=2
    $comp_raw       = trim($_POST['has_computer_internet'] ?? '');
    $computer_access = $comp_raw === 'Yes' ? 1 : ($comp_raw === 'No' ? 2 : 0);

    // Additional support: No=1, Yes=2
    $sup_raw           = trim($_POST['requires_support'] ?? '');
    $additional_support = $sup_raw === 'Yes' ? 2 : ($sup_raw === 'No' ? 1 : 0);

    // Document upload
    $uploadDir = __DIR__ . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR;
    if (!is_dir($uploadDir)) @mkdir($uploadDir, 0755, true);
    $photo_paths_esc = '[]';
    if (!empty($_FILES['image']['name'][0])) {
        // doc_names comes as JSON (set by the submit listener) or as doc_label[] array
        if (isset($_POST['doc_names'])) {
            $doc_names_raw = json_decode($_POST['doc_names'], true);
            if (!is_array($doc_names_raw)) $doc_names_raw = [];
        } else {
            $doc_names_raw = isset($_POST['doc_label']) && is_array($_POST['doc_label']) ? $_POST['doc_label'] : [];
        }
        $uploaded = [];
        foreach ($_FILES['image']['name'] as $k => $fileName) {
            $tmp = $_FILES['image']['tmp_name'][$k];
            if (!is_uploaded_file($tmp)) continue;
            $ext   = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
            $uname = rand(1000, 999999) . '_' . time() . '.' . $ext;
            if (move_uploaded_file($tmp, $uploadDir . $uname)) {
                $label = !empty($doc_names_raw[$k]) ? trim($doc_names_raw[$k]) : $fileName;
                $uploaded[] = ['name' => $label, 'file' => $uname];
            }
        }
        $photo_paths_esc = mysqli_real_escape_string($connection, json_encode($uploaded));
    }

    // Signature image upload
    $sig_img_esc = '';
    if (!empty($_FILES['signature_image']['tmp_name']) && is_uploaded_file($_FILES['signature_image']['tmp_name'])) {
        $sig_ext   = strtolower(pathinfo($_FILES['signature_image']['name'], PATHINFO_EXTENSION));
        $sig_uname = 'sig_' . rand(1000, 999999) . '_' . time() . '.' . $sig_ext;
        if (move_uploaded_file($_FILES['signature_image']['tmp_name'], $uploadDir . $sig_uname)) {
            $sig_img_esc = mysqli_real_escape_string($connection, $sig_uname);
        }
    }

    // Auto-add columns that may be missing from older table versions
    $col_checks = [
        'map_address'    => "ALTER TABLE enrolment_form_new ADD COLUMN `map_address` TEXT DEFAULT NULL AFTER `stu_state`",
        'student_user_id'=> "ALTER TABLE enrolment_form_new ADD COLUMN `student_user_id` INT UNSIGNED DEFAULT NULL",
        'signature_image'=> "ALTER TABLE enrolment_form_new ADD COLUMN `signature_image` VARCHAR(255) DEFAULT NULL",
    ];
    foreach ($col_checks as $col => $alter) {
        $chk = mysqli_query($connection, "SHOW COLUMNS FROM `enrolment_form_new` LIKE '$col'");
        if ($chk && mysqli_num_rows($chk) === 0) mysqli_query($connection, $alter);
    }

    $insert_sql = "INSERT INTO enrolment_form_new (
        user_type, username,
        qualification_code_title,
        usi_id, given_name, surname, age_declaration_18, dob, gender_check,
        street_details, post_code, sub_urb, stu_state, map_address,
        postal_same_as_above, postal_address, english_read_write,
        mobile_num, work_phone, home_phone, email_address,
        em_full_name, em_relation, em_mobile_num,
        birth_country, city_of_birth, lan_spoken, lan_spoken_other, origin,
        disability, st_disability_type, disability_type_other,
        highest_school, sec_school, year_completed_school, mode_delivery, courses,
        qual_cert1, qual_cert2, qual_cert3, qual_cert4,
        qual_diploma, qual_adv_diploma, qual_bachelor, qual_other, qual_none,
        qualification_attained,
        emp_status, industry_of_work,
        study_reason, study_reason_other, study_reason_text, cred_tansf,
        computer_access, computer_literacy, numeracy_skills,
        additional_support, additional_support_specify,
        usi_declaration, privacy_declaration, refund_declaration,
        office_coordinator_name, office_invoice_provided, office_receipt_collected,
        office_lms_access, office_resources_access, office_uploaded_sms, office_welcome_pack_sent,
        candidate_declaration, candidate_full_name, candidate_date, candidate_signature,
        enquiry_id, rto_name, branch_name, photo_paths, updated_status, student_user_id, signature_image
    ) VALUES (
        '$user_type', '$username_esc',
        '$sel_course_title',
        '{$f('usi')}', '{$f('first_name')}', '{$f('last_name')}', {$fi('age_declaration')}, $dob_val, $gender_check,
        '{$f('street_address')}', '{$f('post_code')}', '{$f('suburb')}', '{$f('state')}', '{$f('map_address')}',
        {$fi('postal_same')}, '{$f('postal_address')}', $english_read_write,
        '{$f('mobile_num')}', '{$f('work_phone')}', '{$f('home_phone')}', '{$f('email_address')}',
        '{$f('emergency_contact')}', '', '{$f('emergency_mobile')}',
        '{$f('country_of_birth')}', '{$f('city_of_birth')}', $lan_spoken, '{$f('language_spoken')}', $origin,
        $disability, '$st_disability_type', '{$f('disability_other')}',
        $highest_school, $sec_school, '{$f('school_completion_year')}', '{$f('mode_of_delivery')}', '$courses_json',
        $qual_cert1, $qual_cert2, $qual_cert3, $qual_cert4,
        $qual_diploma, $qual_adv_diploma, $qual_bachelor, $qual_other, $qual_none,
        '{$f('qual_origin')}',
        $emp_status, '{$f('industry_of_work')}',
        $study_reason, '$study_reason_other', '{$f('reason_description')}', $cred_tansf,
        $computer_access, '{$f('computer_literacy')}', '{$f('numeracy_skills')}',
        $additional_support, '{$f('support_details')}',
        {$fi('usi_declaration')}, {$fi('privacy_declaration')}, {$fi('refund_declaration')},
        '$coordinator', 0, 0, 0, 0, 0, 0,
        {$fi('candidate_declaration')}, '{$f('candidate_full_name')}', $decl_val, '{$f('signature')}',
        '', 'National College Australia', '', '$photo_paths_esc', 'pending', 0, '$sig_img_esc'
    )";

    if (mysqli_query($connection, $insert_sql)) {
        $last_id    = mysqli_insert_id($connection);
        $raw_name   = trim((string)($_POST['first_name'] ?? ''));
        $namePrefix = ucfirst(strtolower(substr(preg_replace('/[^a-zA-Z]/', '', $raw_name), 0, 4)));
        $dobTs      = $dob_sql ? strtotime($dob_sql) : false;
        $dobSuffix  = $dobTs ? date('dmy', $dobTs) : '';
        $unique_id  = $namePrefix . $dobSuffix;
        mysqli_query($connection, "UPDATE enrolment_form_new SET office_student_id='" . mysqli_real_escape_string($connection, $unique_id) . "' WHERE id=$last_id");
        $success = true;
    } else {
        $error = 'Database error: ' . mysqli_error($connection);
    }
}

$courses_res = mysqli_query($connection, "SELECT course_id, course_sname, course_name, course_fee FROM courses WHERE course_status != 1 ORDER BY course_sname ASC");
$courses_list = [];
if ($courses_res) while ($c = mysqli_fetch_assoc($courses_res)) $courses_list[] = $c;

$current_page = 'latest_enrolment';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>NCA Enrolment Form – National College Australia</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="shortcut icon" href="assets/images/favicon.ico">
    <?php include('includes/app_includes.php'); ?>
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
    <style>
        #nca-map-modal .modal-dialog { max-width: 720px; }
        #nca-map-container { height: 360px; border-radius: 6px; overflow: hidden; }
        #nca-map-search-results { position:absolute; z-index:1000; background:#fff; border:1px solid #ced4da; border-top:none; width:calc(100% - 54px); max-height:200px; overflow-y:auto; border-radius:0 0 4px 4px; }
        #nca-map-search-results li { padding:8px 12px; cursor:pointer; font-size:.88rem; border-bottom:1px solid #f0f0f0; }
        #nca-map-search-results li:hover { background:#f8f9fa; }
        #nca-map-inline-results { position:absolute; z-index:999; background:#fff; border:1px solid #ced4da; border-top:none; max-height:200px; overflow-y:auto; border-radius:0 0 4px 4px; width:100%; }
        #nca-map-inline-results li { padding:8px 12px; cursor:pointer; font-size:.85rem; border-bottom:1px solid #f0f0f0; }
        #nca-map-inline-results li:hover { background:#f8f9fa; }
        #nca-addr-preview { font-size:.82rem; color:#495057; background:#f8fafc; border-radius:5px; padding:8px 12px; min-height:34px; border:1px solid #dee2e6; }
    </style>
    <style>
        .nca-form-wrap { max-width: 900px; margin: 0 auto; }
        .nca-title {
            background: #fff;
            border: 2px solid #c00;
            padding: 18px 24px 14px;
            margin-bottom: 0;
        }
        .nca-title h2 { font-size: 2rem; font-weight: 900; letter-spacing: 1px; color: #000; margin: 0; }
        .nca-title .qual-row {
            display: flex; align-items: center; gap: 0;
            border: 1.5px solid #c00; margin-top: 10px; background: #fff;
        }
        .nca-title .qual-label { background: #c00; color: #fff; font-weight: 700; font-size: .82rem; padding: 5px 10px; white-space: nowrap; }
        .nca-title .qual-select { border: none; outline: none; flex: 1; padding: 5px 10px; font-size: .9rem; }

        .sec-header {
            background: #c00;
            color: #fff;
            font-weight: 700;
            font-size: .85rem;
            padding: 6px 12px;
            letter-spacing: .5px;
            margin: 0;
        }
        .sec-body {
            border: 1.5px solid #c00;
            border-top: none;
            padding: 14px 16px;
            background: #fff;
            margin-bottom: 18px;
        }
        .field-label { font-weight: 600; font-size: .8rem; color: #222; }
        .field-note  { font-size: .75rem; color: #555; font-style: italic; line-height: 1.4; }
        .nca-input {
            border: none; border-bottom: 1.5px solid #333; border-radius: 0;
            padding: 3px 4px; font-size: .88rem; width: 100%; background: transparent;
            outline: none;
        }
        .nca-input:focus { border-bottom-color: #c00; background: #fffaf8; }
        .nca-select {
            border: 1.5px solid #999; border-radius: 3px; padding: 4px 8px;
            font-size: .85rem; width: 100%; background: #fff;
        }
        .check-label { font-size: .85rem; font-weight: normal; display: inline-flex; align-items: center; gap: 5px; margin-right: 14px; cursor: pointer; }
        .check-label input[type=checkbox], .check-label input[type=radio] { width: 14px; height: 14px; accent-color: #c00; cursor: pointer; }
        .td-label { font-weight: 600; font-size: .82rem; vertical-align: middle; padding: 6px 8px; border: 1px solid #ddd; background: #f9f9f9; white-space: nowrap; }
        .td-val   { font-size: .88rem; vertical-align: middle; padding: 6px 8px; border: 1px solid #ddd; }
        .grid-table { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        .declaration-box { background: #fff8f8; border: 1.5px solid #c00; border-radius: 4px; padding: 14px 16px; margin-bottom: 18px; }
        .declaration-box ul li { font-size: .83rem; margin-bottom: 5px; line-height: 1.6; }
        .office-box { border: 2px solid #c00; padding: 14px; margin-bottom: 18px; }
        .office-header { background: #f8d7da; color: #c00; font-weight: 700; font-size: .85rem; padding: 6px 12px; border-bottom: 1.5px solid #c00; margin: -14px -14px 12px; }
        .sig-input { border: 1.5px solid #999; border-radius: 4px; padding: 10px; font-style: italic; font-size: 1rem; width: 100%; min-height: 60px; }
        .privacy-text { font-size: .8rem; line-height: 1.65; color: #333; }
        .privacy-text h6 { font-size: .84rem; font-weight: 700; text-decoration: underline; }
        @media print { .no-print { display: none !important; } }
    </style>
</head>
<body data-topbar="colored">
<div class="main-wrapper">
    <?php include('includes/header.php'); ?>
    <?php include('includes/sidebar.php'); ?>

    <div class="page-wrapper">
        <div class="content pb-4">
            <div class="container-fluid">

                <!-- Page title -->
                <div class="row no-print mb-3">
                    <div class="col-12">
                        <div class="page-title-box d-sm-flex align-items-center justify-content-between">
                            <h4 class="mb-sm-0">NCA Enrolment Form</h4>
                            <div class="page-title-right d-flex gap-2 align-items-center">
                                <button onclick="window.print()" class="btn btn-outline-secondary btn-sm">
                                    <i class="ti ti-printer me-1"></i>Print
                                </button>
                                <ol class="breadcrumb m-0 ms-2">
                                    <li class="breadcrumb-item"><a href="dashboard.php">Dashboard</a></li>
                                    <li class="breadcrumb-item"><a href="enrolment_list.php">Enrolment</a></li>
                                    <li class="breadcrumb-item active">NCA Enrolment Form</li>
                                </ol>
                            </div>
                        </div>
                    </div>
                </div>

                <?php if ($success): ?>
                <div class="alert alert-success alert-dismissible no-print">
                    <i class="ti ti-circle-check me-2"></i>
                    Enrolment form submitted successfully.
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
                <?php endif; ?>
                <?php if ($error): ?>
                <div class="alert alert-danger no-print">
                    <i class="ti ti-alert-circle me-2"></i><?php echo htmlspecialchars($error); ?>
                </div>
                <?php endif; ?>

                <div class="nca-form-wrap">
                <form method="POST" id="ncaEnrolForm" enctype="multipart/form-data">

                <!-- ═══ FORM HEADER ═══ -->
                <div class="nca-title mb-0">
                    <div class="d-flex justify-content-between align-items-start">
                        <h2>ENROLMENT FORM</h2>
                        <img src="assets/images/logo-dark-flat.jpg" alt="NCA" height="52" onerror="this.style.display='none'">
                    </div>
                    <div class="qual-row mt-2">
                        <span class="qual-label">Qualification Code &amp; Title:</span>
                        <select name="course_id" class="qual-select" required>
                            <option value="">— Choose A Qualification —</option>
                            <?php foreach ($courses_list as $c): ?>
                            <option value="<?php echo (int)$c['course_id']; ?>">
                                <?php echo htmlspecialchars($c['course_sname']); ?>
                                &nbsp;–&nbsp;
                                <?php echo htmlspecialchars($c['course_name']); ?>
                                <?php if (!empty($c['course_fee']) && floatval($c['course_fee']) > 0): ?>
                                &nbsp;($<?php echo number_format(floatval($c['course_fee']), 2); ?>)
                                <?php endif; ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mt-2" style="font-size:.72rem;color:#666;">
                        National College Australia_RTO:91000 &nbsp;|&nbsp; Enrolment Form_V1.0_August 2025
                    </div>
                </div>

                <!-- ═══ STUDENT DETAILS ═══ -->
                <div class="sec-header mt-3">STUDENT DETAILS:</div>
                <div class="sec-body">

                    <!-- USI -->
                    <div class="row mb-3">
                        <div class="col-12">
                            <div style="border:1.5px solid #c00;padding:8px 12px;background:#fff8f0;">
                                <span class="field-label" style="color:#c00;">Unique Student Identifier (USI):</span>
                                <span class="field-note"> &nbsp;*Unique Student Identifier (USI) is a <u>10 Digit</u> Unique identification allocated to each individual user. If you yet do not have a USI, please refer to the USI section of the form for information on how to apply. You must write your name, exactly as written in your personal identity document you choose to use for applying for a USI.</span>
                            </div>
                            <input type="text" name="usi" class="nca-input mt-2" placeholder="USI (10 characters)" maxlength="20">
                        </div>
                    </div>

                    <!-- Name row -->
                    <div class="row mb-2">
                        <div class="col-md-5 mb-2">
                            <div class="field-label">First Name:</div>
                            <input type="text" name="first_name" class="nca-input" required>
                        </div>
                        <div class="col-md-4 mb-2">
                            <div class="field-label">Last Name:</div>
                            <input type="text" name="last_name" class="nca-input" required>
                        </div>
                        <div class="col-md-3 mb-2">
                            <div style="border:1.5px solid #666;padding:6px 10px;" id="ageDeclarationBox">
                                <div class="field-label" style="font-size:.75rem;">Age Declaration: <span class="text-danger">*</span></div>
                                <label class="check-label mt-1">
                                    <input type="checkbox" name="age_declaration" value="1" id="ageDeclarationCb">
                                    I am at least 18 years of age
                                </label>
                                <div id="ageDeclarationError" style="display:none;color:#c00;font-size:.75rem;margin-top:4px;">
                                    <i class="ti ti-alert-circle me-1"></i>You must confirm you are at least 18 years of age.
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- DOB / Gender -->
                    <div class="row mb-2">
                        <div class="col-md-5 mb-2">
                            <div class="field-label">Date of Birth (DD/MM/YYYY):</div>
                            <input type="text" name="dob" class="nca-input" placeholder="DD/MM/YYYY" id="dobInput">
                        </div>
                        <div class="col-md-4 mb-2">
                            <div class="field-label">Gender:</div>
                            <div class="mt-1">
                                <label class="check-label"><input type="radio" name="gender" value="Male"> Male</label>
                                <label class="check-label"><input type="radio" name="gender" value="Female"> Female</label>
                                <label class="check-label"><input type="radio" name="gender" value="Other"> Other</label>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="field-note" style="font-size:.72rem;">NCA does not recommend enrolling students under 18 years of age. All information is collected as per Student Identifiers Act 2014 &amp; Privacy Act 1988.</div>
                        </div>
                    </div>

                    <!-- Address -->
                    <div class="field-label mt-2 mb-1" style="font-size:.9rem;text-decoration:underline;">Address Details</div>

                    <!-- Map address search -->
                    <div class="row mb-2">
                        <div class="col-12">
                            <div class="field-label mb-1">Search Address <span class="field-note">(auto-fills fields below)</span></div>
                            <div class="position-relative">
                                <div class="input-group">
                                    <span class="input-group-text" style="background:#f0fafa;border-color:#3A9898;"><i class="ti ti-map-pin" style="color:#3A9898;"></i></span>
                                    <input type="text" id="ncaMapSearchInput" name="map_address" class="form-control form-control-sm"
                                           placeholder="Start typing an address…" autocomplete="off"
                                           style="border-color:#3A9898;">
                                    <button type="button" class="btn btn-sm" style="background:#3A9898;color:#fff;" onclick="ncaSearchInline()">
                                        <i class="ti ti-search me-1"></i>Search
                                    </button>
                                    <button type="button" class="btn btn-sm btn-outline-secondary" onclick="ncaOpenMap()">
                                        <i class="ti ti-map me-1"></i>Open Map
                                    </button>
                                </div>
                                <ul id="nca-map-inline-results" class="list-unstyled mb-0" style="display:none;"></ul>
                            </div>
                        </div>
                    </div>

                    <div class="row mb-2">
                        <div class="col-md-7 mb-2">
                            <div class="field-label">Street Number and Name:</div>
                            <input type="text" name="street_address" id="nca_field_street" class="nca-input">
                        </div>
                        <div class="col-md-2 mb-2">
                            <div class="field-label">Post Code:</div>
                            <input type="text" name="post_code" id="nca_field_postcode" class="nca-input" maxlength="10">
                        </div>
                        <div class="col-md-3 mb-2 d-flex flex-column justify-content-end">
                            <div class="field-label">Are you able to read, write and understand English?</div>
                            <div class="mt-1">
                                <label class="check-label"><input type="radio" name="english_literacy" value="Yes"> Yes</label>
                                <label class="check-label"><input type="radio" name="english_literacy" value="No"> No</label>
                            </div>
                        </div>
                    </div>
                    <div class="row mb-2">
                        <div class="col-md-4 mb-2">
                            <div class="field-label">Suburb:</div>
                            <input type="text" name="suburb" id="nca_field_suburb" class="nca-input">
                        </div>
                        <div class="col-md-3 mb-2">
                            <div class="field-label">State:</div>
                            <select name="state" id="nca_field_state" class="nca-select">
                                <option value="">— Select —</option>
                                <option>ACT</option><option>NSW</option><option>NT</option>
                                <option>QLD</option><option>SA</option><option>TAS</option>
                                <option>VIC</option><option>WA</option>
                            </select>
                        </div>
                    </div>
                    <div class="row mb-2">
                        <div class="col-12">
                            <div class="field-label">
                                Postal Address (If Any):
                                <label class="check-label ms-2"><input type="checkbox" name="postal_same" value="1" id="postalSameCheck" checked> Same as Above</label>
                                / Enter postal address below
                            </div>
                            <div id="postalEnterDiv" class="mt-2" style="display:none;">
                                <div class="position-relative mb-1">
                                    <div class="input-group input-group-sm">
                                        <span class="input-group-text" style="background:#f0fafa;border-color:#3A9898;"><i class="ti ti-map-pin" style="color:#3A9898;"></i></span>
                                        <input type="text" id="postalMapSearchInput" class="form-control form-control-sm"
                                               placeholder="Search postal address…" autocomplete="off"
                                               style="border-color:#3A9898;">
                                        <button type="button" class="btn btn-sm" style="background:#3A9898;color:#fff;" onclick="postalSearchInline()">
                                            <i class="ti ti-search me-1"></i>Search
                                        </button>
                                        <button type="button" class="btn btn-sm btn-outline-secondary" onclick="ncaOpenPostalMap()">
                                            <i class="ti ti-map me-1"></i>Open Map
                                        </button>
                                    </div>
                                    <ul id="postal-map-inline-results" class="list-unstyled mb-0" style="display:none;position:absolute;z-index:999;background:#fff;border:1px solid #ced4da;border-top:none;width:100%;max-height:200px;overflow-y:auto;border-radius:0 0 4px 4px;"></ul>
                                </div>
                                <input type="text" name="postal_address" class="nca-input" id="postalAddressInput"
                                       placeholder="Postal address appears here after search — or type manually">
                            </div>
                        </div>
                    </div>

                    <!-- Phone / Email -->
                    <div class="row mb-2 mt-3">
                        <div class="col-md-4 mb-2">
                            <div class="field-label">Mobile Number:</div>
                            <input type="text" name="mobile_num" id="mobile_num" class="nca-input" maxlength="20">
                            <div id="mobile_num_error" style="display:none;color:#c00;font-size:.78rem;margin-top:3px;"></div>
                        </div>
                        <div class="col-md-4 mb-2">
                            <div class="field-label">Work Phone:</div>
                            <input type="text" name="work_phone" class="nca-input">
                        </div>
                        <div class="col-md-4 mb-2">
                            <div class="field-label">Home Phone:</div>
                            <input type="text" name="home_phone" class="nca-input">
                        </div>
                    </div>
                    <div class="row mb-2">
                        <div class="col-md-8 mb-2">
                            <div class="field-label">Email Address:</div>
                            <input type="email" name="email_address" class="nca-input" required>
                        </div>
                    </div>
                    <div class="row mb-2">
                        <div class="col-md-7 mb-2">
                            <div class="field-label">Emergency Contact (Name &amp; Relation):</div>
                            <input type="text" name="emergency_contact" class="nca-input">
                        </div>
                        <div class="col-md-4 mb-2">
                            <div class="field-label">Mobile Number:</div>
                            <input type="text" name="emergency_mobile" class="nca-input">
                        </div>
                    </div>

                    <!-- Language & Cultural -->
                    <div class="field-label mt-3 mb-1" style="font-size:.9rem;text-decoration:underline;">Language and Cultural Diversity</div>
                    <div class="row mb-2">
                        <div class="col-md-5 mb-2">
                            <div class="field-label">Country of Birth:</div>
                            <select name="country_of_birth" class="nca-input">
                                <option value="">-- Select Country --</option>
                                <option value="Afghanistan">Afghanistan</option>
                                <option value="Albania">Albania</option>
                                <option value="Algeria">Algeria</option>
                                <option value="Andorra">Andorra</option>
                                <option value="Angola">Angola</option>
                                <option value="Antigua and Barbuda">Antigua and Barbuda</option>
                                <option value="Argentina">Argentina</option>
                                <option value="Armenia">Armenia</option>
                                <option value="Australia">Australia</option>
                                <option value="Austria">Austria</option>
                                <option value="Azerbaijan">Azerbaijan</option>
                                <option value="Bahamas">Bahamas</option>
                                <option value="Bahrain">Bahrain</option>
                                <option value="Bangladesh">Bangladesh</option>
                                <option value="Barbados">Barbados</option>
                                <option value="Belarus">Belarus</option>
                                <option value="Belgium">Belgium</option>
                                <option value="Belize">Belize</option>
                                <option value="Benin">Benin</option>
                                <option value="Bhutan">Bhutan</option>
                                <option value="Bolivia">Bolivia</option>
                                <option value="Bosnia and Herzegovina">Bosnia and Herzegovina</option>
                                <option value="Botswana">Botswana</option>
                                <option value="Brazil">Brazil</option>
                                <option value="Brunei">Brunei</option>
                                <option value="Bulgaria">Bulgaria</option>
                                <option value="Burkina Faso">Burkina Faso</option>
                                <option value="Burundi">Burundi</option>
                                <option value="Cabo Verde">Cabo Verde</option>
                                <option value="Cambodia">Cambodia</option>
                                <option value="Cameroon">Cameroon</option>
                                <option value="Canada">Canada</option>
                                <option value="Central African Republic">Central African Republic</option>
                                <option value="Chad">Chad</option>
                                <option value="Chile">Chile</option>
                                <option value="China">China</option>
                                <option value="Colombia">Colombia</option>
                                <option value="Comoros">Comoros</option>
                                <option value="Congo (Congo-Brazzaville)">Congo (Congo-Brazzaville)</option>
                                <option value="Costa Rica">Costa Rica</option>
                                <option value="Croatia">Croatia</option>
                                <option value="Cuba">Cuba</option>
                                <option value="Cyprus">Cyprus</option>
                                <option value="Czechia">Czechia</option>
                                <option value="Denmark">Denmark</option>
                                <option value="Djibouti">Djibouti</option>
                                <option value="Dominica">Dominica</option>
                                <option value="Dominican Republic">Dominican Republic</option>
                                <option value="DR Congo">DR Congo</option>
                                <option value="Ecuador">Ecuador</option>
                                <option value="Egypt">Egypt</option>
                                <option value="El Salvador">El Salvador</option>
                                <option value="Equatorial Guinea">Equatorial Guinea</option>
                                <option value="Eritrea">Eritrea</option>
                                <option value="Estonia">Estonia</option>
                                <option value="Eswatini">Eswatini</option>
                                <option value="Ethiopia">Ethiopia</option>
                                <option value="Fiji">Fiji</option>
                                <option value="Finland">Finland</option>
                                <option value="France">France</option>
                                <option value="Gabon">Gabon</option>
                                <option value="Gambia">Gambia</option>
                                <option value="Georgia">Georgia</option>
                                <option value="Germany">Germany</option>
                                <option value="Ghana">Ghana</option>
                                <option value="Greece">Greece</option>
                                <option value="Grenada">Grenada</option>
                                <option value="Guatemala">Guatemala</option>
                                <option value="Guinea">Guinea</option>
                                <option value="Guinea-Bissau">Guinea-Bissau</option>
                                <option value="Guyana">Guyana</option>
                                <option value="Haiti">Haiti</option>
                                <option value="Honduras">Honduras</option>
                                <option value="Hungary">Hungary</option>
                                <option value="Iceland">Iceland</option>
                                <option value="India">India</option>
                                <option value="Indonesia">Indonesia</option>
                                <option value="Iran">Iran</option>
                                <option value="Iraq">Iraq</option>
                                <option value="Ireland">Ireland</option>
                                <option value="Israel">Israel</option>
                                <option value="Italy">Italy</option>
                                <option value="Jamaica">Jamaica</option>
                                <option value="Japan">Japan</option>
                                <option value="Jordan">Jordan</option>
                                <option value="Kazakhstan">Kazakhstan</option>
                                <option value="Kenya">Kenya</option>
                                <option value="Kiribati">Kiribati</option>
                                <option value="Kuwait">Kuwait</option>
                                <option value="Kyrgyzstan">Kyrgyzstan</option>
                                <option value="Laos">Laos</option>
                                <option value="Latvia">Latvia</option>
                                <option value="Lebanon">Lebanon</option>
                                <option value="Lesotho">Lesotho</option>
                                <option value="Liberia">Liberia</option>
                                <option value="Libya">Libya</option>
                                <option value="Liechtenstein">Liechtenstein</option>
                                <option value="Lithuania">Lithuania</option>
                                <option value="Luxembourg">Luxembourg</option>
                                <option value="Madagascar">Madagascar</option>
                                <option value="Malawi">Malawi</option>
                                <option value="Malaysia">Malaysia</option>
                                <option value="Maldives">Maldives</option>
                                <option value="Mali">Mali</option>
                                <option value="Malta">Malta</option>
                                <option value="Marshall Islands">Marshall Islands</option>
                                <option value="Mauritania">Mauritania</option>
                                <option value="Mauritius">Mauritius</option>
                                <option value="Mexico">Mexico</option>
                                <option value="Micronesia">Micronesia</option>
                                <option value="Moldova">Moldova</option>
                                <option value="Monaco">Monaco</option>
                                <option value="Mongolia">Mongolia</option>
                                <option value="Montenegro">Montenegro</option>
                                <option value="Morocco">Morocco</option>
                                <option value="Mozambique">Mozambique</option>
                                <option value="Myanmar">Myanmar</option>
                                <option value="Namibia">Namibia</option>
                                <option value="Nauru">Nauru</option>
                                <option value="Nepal">Nepal</option>
                                <option value="Netherlands">Netherlands</option>
                                <option value="New Zealand">New Zealand</option>
                                <option value="Nicaragua">Nicaragua</option>
                                <option value="Niger">Niger</option>
                                <option value="Nigeria">Nigeria</option>
                                <option value="North Korea">North Korea</option>
                                <option value="North Macedonia">North Macedonia</option>
                                <option value="Norway">Norway</option>
                                <option value="Oman">Oman</option>
                                <option value="Pakistan">Pakistan</option>
                                <option value="Palau">Palau</option>
                                <option value="Palestine">Palestine</option>
                                <option value="Panama">Panama</option>
                                <option value="Papua New Guinea">Papua New Guinea</option>
                                <option value="Paraguay">Paraguay</option>
                                <option value="Peru">Peru</option>
                                <option value="Philippines">Philippines</option>
                                <option value="Poland">Poland</option>
                                <option value="Portugal">Portugal</option>
                                <option value="Qatar">Qatar</option>
                                <option value="Romania">Romania</option>
                                <option value="Russia">Russia</option>
                                <option value="Rwanda">Rwanda</option>
                                <option value="Saint Kitts and Nevis">Saint Kitts and Nevis</option>
                                <option value="Saint Lucia">Saint Lucia</option>
                                <option value="Saint Vincent and the Grenadines">Saint Vincent and the Grenadines</option>
                                <option value="Samoa">Samoa</option>
                                <option value="San Marino">San Marino</option>
                                <option value="Sao Tome and Principe">Sao Tome and Principe</option>
                                <option value="Saudi Arabia">Saudi Arabia</option>
                                <option value="Senegal">Senegal</option>
                                <option value="Serbia">Serbia</option>
                                <option value="Seychelles">Seychelles</option>
                                <option value="Sierra Leone">Sierra Leone</option>
                                <option value="Singapore">Singapore</option>
                                <option value="Slovakia">Slovakia</option>
                                <option value="Slovenia">Slovenia</option>
                                <option value="Solomon Islands">Solomon Islands</option>
                                <option value="Somalia">Somalia</option>
                                <option value="South Africa">South Africa</option>
                                <option value="South Korea">South Korea</option>
                                <option value="South Sudan">South Sudan</option>
                                <option value="Spain">Spain</option>
                                <option value="Sri Lanka">Sri Lanka</option>
                                <option value="Sudan">Sudan</option>
                                <option value="Suriname">Suriname</option>
                                <option value="Sweden">Sweden</option>
                                <option value="Switzerland">Switzerland</option>
                                <option value="Syria">Syria</option>
                                <option value="Taiwan">Taiwan</option>
                                <option value="Tajikistan">Tajikistan</option>
                                <option value="Tanzania">Tanzania</option>
                                <option value="Thailand">Thailand</option>
                                <option value="Timor-Leste">Timor-Leste</option>
                                <option value="Togo">Togo</option>
                                <option value="Tonga">Tonga</option>
                                <option value="Trinidad and Tobago">Trinidad and Tobago</option>
                                <option value="Tunisia">Tunisia</option>
                                <option value="Turkey">Turkey</option>
                                <option value="Turkmenistan">Turkmenistan</option>
                                <option value="Tuvalu">Tuvalu</option>
                                <option value="Uganda">Uganda</option>
                                <option value="Ukraine">Ukraine</option>
                                <option value="United Arab Emirates">United Arab Emirates</option>
                                <option value="United Kingdom">United Kingdom</option>
                                <option value="United States">United States</option>
                                <option value="Uruguay">Uruguay</option>
                                <option value="Uzbekistan">Uzbekistan</option>
                                <option value="Vanuatu">Vanuatu</option>
                                <option value="Vatican City">Vatican City</option>
                                <option value="Venezuela">Venezuela</option>
                                <option value="Vietnam">Vietnam</option>
                                <option value="Yemen">Yemen</option>
                                <option value="Zambia">Zambia</option>
                                <option value="Zimbabwe">Zimbabwe</option>
                            </select>
                        </div>
                        <div class="col-md-5 mb-2">
                            <div class="field-label">City of Birth:</div>
                            <input type="text" name="city_of_birth" class="nca-input">
                        </div>
                    </div>
                    <div class="row mb-2">
                        <div class="col-12">
                            <div class="field-label d-inline">Do you speak a language other than English?</div>
                            <label class="check-label ms-2"><input type="radio" name="speaks_other_lang" value="No"> No</label>
                            <label class="check-label"><input type="radio" name="speaks_other_lang" value="Yes"> Yes</label>
                            <span class="field-label ms-3">Language Spoken (at Home):</span>
                            <input type="text" name="language_spoken" class="nca-input d-inline" style="width:180px;" id="langSpokenInput">
                        </div>
                    </div>
                    <div class="mb-2">
                        <div class="field-label">Are you Aboriginal and/or Torres Strait Islander? <span class="field-note">(please tick relevant)</span></div>
                        <div class="mt-1">
                            <label class="check-label"><input type="radio" name="indigenous_status" value="No"> No</label>
                            <label class="check-label"><input type="radio" name="indigenous_status" value="Yes, Aboriginal"> Yes, Aboriginal</label>
                            <label class="check-label"><input type="radio" name="indigenous_status" value="Yes, Torres Strait Islander"> Yes, Torres Strait Islander</label>
                        </div>
                    </div>
                </div>

                <!-- ═══ DISABILITY ═══ -->
                <div class="sec-header">Disability: <span style="font-weight:400;font-style:italic;font-size:.8rem;">Please see Disability Supplement section</span></div>
                <div class="sec-body">
                    <div class="mb-2">
                        <div class="field-label">Do you live with any disability, impairment, or long-term condition physical/mental disability that may affect your participation in the course?</div>
                        <div class="mt-1">
                            <label class="check-label"><input type="radio" name="has_disability" value="Yes" id="disabilityYes"> Yes (if yes, tick relevant)</label>
                            <label class="check-label"><input type="radio" name="has_disability" value="No"> No</label>
                        </div>
                    </div>
                    <div id="disabilityTypes" style="display:none;">
                        <div class="row g-2 mb-2">
                            <?php
                            $dis_types = ['Hearing/Deaf','Physical','Intellect','Medical Condition','Mental Illness','Acquired brain impairment','Learning','Vision'];
                            foreach ($dis_types as $dt):
                            ?>
                            <div class="col-6 col-md-3">
                                <label class="check-label"><input type="checkbox" name="disability_types[]" value="<?php echo htmlspecialchars($dt); ?>"> <?php echo htmlspecialchars($dt); ?></label>
                            </div>
                            <?php endforeach; ?>
                        </div>
                        <div class="row">
                            <div class="col-md-6">
                                <div class="field-label">Other:</div>
                                <input type="text" name="disability_other" class="nca-input">
                            </div>
                        </div>
                    </div>
                </div>

                <!-- ═══ EDUCATION ═══ -->
                <div class="sec-header">Education Details</div>
                <div class="sec-body">
                    <div class="mb-2">
                        <div class="field-label mb-1">What is your highest school level COMPLETED? <span class="field-note">(tick one only)</span></div>
                        <div class="field-note mb-2">If you are currently enrolled under the secondary education, the Highest school level completed refers to the highest school level you have actually completed and not the level you are currently undertaking.</div>
                        <div class="row g-2">
                            <?php
                            $school_levels = ['Year 12 or equivalent','Year 11 or equivalent','Year 10 or equivalent','Year 9 or equivalent','Year 8 or below','Never attended school'];
                            foreach ($school_levels as $lvl):
                            ?>
                            <div class="col-6 col-md-4">
                                <label class="check-label"><input type="radio" name="highest_school_level" value="<?php echo htmlspecialchars($lvl); ?>"> <?php echo htmlspecialchars($lvl); ?></label>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <div class="row mb-2">
                        <div class="col-md-6 mb-2">
                            <div class="field-label">Are you still enrolled in secondary or senior secondary education?</div>
                            <div class="mt-1">
                                <label class="check-label"><input type="radio" name="still_in_secondary" value="Yes"> Yes</label>
                                <label class="check-label"><input type="radio" name="still_in_secondary" value="No"> No</label>
                            </div>
                        </div>
                        <div class="col-md-4 mb-2">
                            <div class="field-label">In which YEAR did you complete the above school level?</div>
                            <input type="text" name="school_completion_year" class="nca-input" placeholder="e.g. 2018" maxlength="4">
                        </div>
                    </div>
                    <div class="mb-2">
                        <div class="field-label mb-1">Mode of Delivery <span class="field-note">(See Course Outline for delivery mode and available durations)</span></div>
                        <div>
                            <?php
                            $modes = ['Classroom','Online (Virtual)','Blended','Workplace Based'];
                            foreach ($modes as $m):
                            ?>
                            <label class="check-label"><input type="radio" name="mode_of_delivery" value="<?php echo htmlspecialchars($m); ?>"<?php echo ($m === 'Blended') ? ' checked' : ''; ?>> <?php echo htmlspecialchars($m); ?></label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>

                <!-- ═══ PRIOR QUALIFICATIONS ═══ -->
                <div class="sec-header">Have you successfully completed any of the following qualifications? <span style="font-weight:400;font-style:italic;">(Tick most relevant)</span></div>
                <div class="sec-body">
                    <div class="row g-2 mb-3" id="priorQualGroup">
                        <?php
                        $quals = ['Certificate I','Certificate II','Certificate III (Trade Cert)','Certificate IV (or advanced certificate/technician)','Diploma (or associate diploma)','Advanced Diploma/Associate Degree','Bachelor\'s Degree or Higher','Other education (including certificates or overseas qualifications not listed above)','None'];
                        foreach ($quals as $q):
                            $isNone = ($q === 'None');
                        ?>
                        <div class="col-12 col-md-6">
                            <label class="check-label">
                                <input type="checkbox"
                                       name="prior_qualifications[]"
                                       value="<?php echo htmlspecialchars($q); ?>"
                                       class="<?php echo $isNone ? 'qual-none-cb' : 'qual-other-cb'; ?>">
                                <?php if ($isNone): ?><strong><?php endif; ?>
                                <?php echo htmlspecialchars($q); ?>
                                <?php if ($isNone): ?></strong><?php endif; ?>
                            </label>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <div class="mb-1">
                        <label class="check-label"><input type="radio" name="qual_origin" value="Attained in Australia"> Attained in Australia</label>
                        <label class="check-label"><input type="radio" name="qual_origin" value="Australian Equivalent"> Australian Equivalent</label>
                        <label class="check-label"><input type="radio" name="qual_origin" value="International"> International</label>
                    </div>
                </div>

                <!-- ═══ EMPLOYMENT ═══ -->
                <div class="sec-header">Employment Details <span style="font-weight:400;font-style:italic;font-size:.8rem;">(If your employment is not related to this course of study, tick most relevant)</span></div>
                <div class="sec-body">
                    <div class="mb-2">
                        <div class="field-label mb-1">Employment Status:</div>
                        <div class="row g-1">
                            <?php
                            $emp_statuses = [
                                'Full-time employee','Part-time employee',
                                'Self-employed - not employing others','Self-employed - employing others',
                                'Employed - unpaid worker in a family business',
                                'Unemployed - seeking full-time work','Unemployed - seeking part-time work',
                                'Unemployed - not seeking employment'
                            ];
                            foreach ($emp_statuses as $es):
                            ?>
                            <div class="col-12 col-md-6">
                                <label class="check-label"><input type="radio" name="employment_status" value="<?php echo htmlspecialchars($es); ?>"> <?php echo htmlspecialchars($es); ?></label>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <div class="mb-0">
                        <div class="field-label">Industry of Work <span class="field-note">(Refer ANZSCO codes online)</span></div>
                        <input type="text" name="industry_of_work" class="nca-input">
                    </div>
                </div>

                <!-- ═══ REASON FOR ENROLLING ═══ -->
                <div class="sec-header">Reason for Enrolling in this Course of Study:</div>
                <div class="sec-body">
                    <div class="mb-2">
                        <div class="field-label mb-1">Of the following categories, which BEST describes your main reason for undertaking this course?</div>
                        <div class="row g-1">
                            <?php
                            $reasons = [
                                'To get a job','To get a better job or promotion','It was a requirement for my job',
                                'I wanted extra skills for my job','To start my own business','To get into another course of study',
                                'To try for a different career','To develop my existing business','For personal interest or self-development',
                                'To get skills for community/voluntary work','Other reasons'
                            ];
                            foreach ($reasons as $r):
                            ?>
                            <div class="col-12 col-md-4">
                                <label class="check-label"><input type="radio" name="reason_for_course" value="<?php echo htmlspecialchars($r); ?>"> <?php echo htmlspecialchars($r); ?></label>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <div class="mb-0">
                        <div class="field-label">Which BEST describes your main reason for undertaking this course? <span class="field-note">Enter Text Below</span></div>
                        <textarea name="reason_description" class="nca-input mt-1" rows="3" style="border:1.5px solid #999;resize:vertical;"></textarea>
                    </div>
                </div>

                <!-- ═══ COURSE ENROLMENT DETAILS ═══ -->
                <div class="sec-header">Course Enrolment Details: <span style="font-weight:400;font-style:italic;font-size:.8rem;">(See Course Outline for delivery mode and available durations)</span></div>
                <div class="sec-body">
                    <div class="mb-2">
                        <div class="field-label d-inline">Do you want to apply for Credit Transfer (CT) / Recognise Prior Learning?</div>
                        <label class="check-label ms-3"><input type="radio" name="credit_transfer" value="Yes"> Yes</label>
                        <label class="check-label"><input type="radio" name="credit_transfer" value="No" checked> No</label>
                        <div class="field-note">A candidate is required to fill additional form with details for CT/RPL application.</div>
                    </div>
                </div>

                <!-- ═══ ADDITIONAL INFORMATION ═══ -->
                <div class="sec-header">Additional Information: <span style="font-weight:400;font-style:italic;font-size:.8rem;">(please answer all questions)</span></div>
                <div class="sec-body">
                    <div class="row mb-2">
                        <div class="col-md-6 mb-2">
                            <div class="field-label d-inline">Do you have access to a computer and the internet?</div>
                            <label class="check-label ms-2"><input type="radio" name="has_computer_internet" value="Yes"> Yes</label>
                            <label class="check-label"><input type="radio" name="has_computer_internet" value="No"> No</label>
                        </div>
                    </div>
                    <div class="row mb-2">
                        <div class="col-md-6 mb-2">
                            <div class="field-label">What level of computer literacy do you have?</div>
                            <div class="mt-1">
                                <?php foreach (['Excellent','Good','Basic','Poor'] as $lvl): ?>
                                <label class="check-label"><input type="radio" name="computer_literacy" value="<?php echo $lvl; ?>"> <?php echo $lvl; ?></label>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <div class="col-md-6 mb-2">
                            <div class="field-label">How do you rate your numeracy skills?</div>
                            <div class="mt-1">
                                <?php foreach (['Excellent','Good','Basic','Poor'] as $lvl): ?>
                                <label class="check-label"><input type="radio" name="numeracy_skills" value="<?php echo $lvl; ?>"> <?php echo $lvl; ?></label>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                    <div class="row mb-2">
                        <div class="col-md-8">
                            <div class="field-label">Do you require additional support?</div>
                            <div class="d-flex align-items-center gap-3 mt-1">
                                <label class="check-label"><input type="radio" name="requires_support" value="No"> No</label>
                                <label class="check-label"><input type="radio" name="requires_support" value="Yes" id="supportYes"> Yes (please specify:</label>
                                <input type="text" name="support_details" class="nca-input" id="supportDetailsInput" style="width:220px;" placeholder="specify…">
                                <span>)</span>
                            </div>
                        </div>
                    </div>
                    <div class="alert alert-warning py-2 mt-2" style="font-size:.8rem;color:#000;">
                        <strong>IMPORTANT NOTE:</strong> National College Australia, RTO 91000 will provide access to additional support services where required. However, where a student is unable to meet minimum course entry requirements such as corresponding Learning, Literacy and Numeracy Skills and/or Physical Fitness requirements of a course, college reserves the right to defer/terminate enrolment. If you are in doubt, please ask our admin staff.
                    </div>
                </div>

                <!-- ═══ UNIQUE STUDENT IDENTIFIER ═══ -->
                <div class="sec-header">UNIQUE STUDENT IDENTIFIER</div>
                <div class="sec-body privacy-text">
                    <p>From 1 January 2015, National College Australia, RTO 91000 can be prevented from issuing you with a nationally recognised VET qualification or statement of attainment when you complete your course if you do not have a Unique Student Identifier (USI). In addition, we are required to include your USI in the data we submit to NCVER. If you have not yet obtained a USI you can apply for it directly at <a href="https://www.usi.gov.au/your-usi/create-usi" target="_blank">https://www.usi.gov.au/your-usi/create-usi</a> on the computer or mobile device.</p>
                    <p>If you don't have a USI number, you can apply for one by going to the USI website: <a href="https://www.usi.gov.au" target="_blank">www.usi.gov.au</a></p>
                    <div class="mb-1"><strong>I understand that my results will be uploaded into USI records as per company policy and information will be found online:</strong></div>
                    <label class="check-label"><input type="checkbox" name="usi_declaration" value="1" required> <strong>&#9746; Yes, I understand and declare</strong></label>
                </div>

                <!-- ═══ PRIVACY NOTICE ═══ -->
                <div class="sec-header">PRIVACY NOTICE</div>
                <div class="sec-body privacy-text">
                    <p>The NCVER will collect, hold, use, and disclose your personal information in accordance with the law, including the Privacy Act 1988 (Cth) (Privacy Act) and the NCVER Act. Your personal information may be used and disclosed by NCVER for purposes that include populating authenticated VET transcripts; administration of VET; facilitation of statistics and research relating to education, including surveys and data linkage; and understanding the VET market.</p>
                    <h6>Why we collect your personal information:</h6>
                    <p>As a registered training organization (RTO), we collect your personal information so we can process and manage your enrolment in a vocational education and training (VET) course with us. The RTO will not be able to enrol students who fail or refuse to provide personal information.</p>
                    <h6>How we use your personal information:</h6>
                    <p>We use your personal information to enable us to deliver VET courses to you, and otherwise, as needed, to comply with our obligations as an RTO.</p>
                    <h6>How we disclose your personal information:</h6>
                    <p>We are required by law (under the National Vocational Education and Training Regulator Act 2011 (Cth) (NVETR Act) and New NCVER regulator (Data Provision Requirements) Instrument 2020) to disclose the personal information we collect about you to the National VET Data Collection kept by the National Centre for Vocational Education Research Ltd (NCVER).</p>
                    <p>For more information about how the NCVER will handle your personal information please refer to the NCVER's Privacy Policy at <a href="https://www.ncver.edu.au/privacy" target="_blank">www.ncver.edu.au/privacy</a>.</p>
                    <label class="check-label mt-2"><input type="checkbox" name="privacy_declaration" value="1" required> <strong>&#9746; Yes, I understand and declare</strong></label>
                </div>

                <!-- ═══ REFUND POLICY ═══ -->
                <div class="sec-header">REFUND POLICY</div>
                <div class="sec-body privacy-text">
                    <p><strong>REFUND POLICY:</strong> Details of the RTO Fees and Charges / Refund Policy and Student Handbook can be found on our website. <a href="https://www.nationalcollege.edu.au/" target="_blank">https://www.nationalcollege.edu.au/</a></p>
                    <label class="check-label"><input type="checkbox" name="refund_declaration" value="1" required> <strong>&#9746; Yes, I understand and declare</strong></label>
                </div>

                <!-- ═══ CANDIDATE DECLARATION ═══ -->
                <div class="sec-header">Candidate Declaration:</div>
                <div class="sec-body">
                    <label class="check-label mb-2"><input type="checkbox" name="candidate_declaration" value="1" required> <strong>&#9746; Yes, I understand and declare.</strong></label>
                    <ul class="ps-3" style="font-size:.82rem;">
                        <li>Have read the student Handbook including the Privacy Policy, Fee Administration and Refund Policy, and other policies and procedures prior to enrolling.</li>
                        <li>By signing this enrolment application, I agree to allow and collect National College Australia for Language, Literacy (including digital), Numeracy test, progression, assessment status, and other course information on a periodic basis, during and/or after my enrolment period.</li>
                        <li>Give my consent to National College Australia to release my name, date of birth, contact details and statistical information, including my USI, to the relevant Federal government bodies for the purpose of auditing, regulation of training, obtaining feedback and as statistical information.</li>
                        <li>Agree to participate in all mandatory course requirements satisfactorily which include assessments, work placement, practical workshops and be deemed competent before release of a final certificate.</li>
                        <li>May receive a student survey which may be run by a government department or an NCVER employee, agent, third-party contractor or another authorised agency. Please note you may opt out of the survey at the time of being contacted.</li>
                        <li>Confirm all the details provided in this form including provision of study rights are true and are presented with the intention of attaining a qualification in accordance with the law, Privacy and NCVER ACT.</li>
                        <li>Assure that I have been informed about the training, assessment and support services to be provided and on my rights and obligations as a student at National College Australia.</li>
                    </ul>
                    <div class="row mt-3">
                        <div class="col-md-6 mb-3">
                            <div class="field-label">Full Name of the Candidate:</div>
                            <input type="text" name="candidate_full_name" class="nca-input" required>
                        </div>
                        <div class="col-md-3 mb-3">
                            <div class="field-label">Date:</div>
                            <input type="date" name="declaration_date" class="nca-input" value="<?php echo date('Y-m-d'); ?>" required>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <div class="field-label">Signature of the Candidate:</div>
                            <div class="field-note mb-1">(Type full name as signature)</div>
                            <input type="text" name="signature" class="sig-input" placeholder="Type your full name as signature">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Signature Image</label>
                            <input type="file" class="form-control" id="signature_image" name="signature_image" accept="image/jpeg,image/png,image/gif">
                            <div id="sig_img_error" class="text-danger mt-1" style="font-size:0.82rem;display:none;"></div>
                            <small class="text-muted d-block mt-1">
                                Accepted: JPG, PNG, GIF &nbsp;|&nbsp; Max size: 500 KB &nbsp;|&nbsp; Dimensions: 300–800 px wide, 100–300 px tall
                            </small>
                        </div>
                    </div>
                </div>

                <!-- DOCUMENT UPLOAD -->
                <div class="card mb-3 no-print">
                    <div class="card-body">
                        <div class="d-flex align-items-center justify-content-between mb-2">
                            <label class="form-label mb-0 fw-semibold">Document Upload</label>
                            <button type="button" class="btn btn-sm btn-outline-primary" id="add_doc_btn">
                                <i class="ti ti-plus me-1"></i>Add Document
                            </button>
                        </div>
                        <div id="doc_upload_list"></div>
                        <small class="text-muted">Accepted: PDF, Word, Excel, PowerPoint, images</small>
                    </div>
                </div>

                <!-- ═══ OFFICE USE ONLY ═══ -->
                <div class="office-box no-print">
                    <div class="office-header">Office Use Only:</div>
                    <div class="row g-2 align-items-center mb-3">
                        <div class="col-md-4">
                            <div class="field-label">Student ID #:</div>
                            <input type="text" class="nca-input" placeholder="Assigned after submission">
                        </div>
                        <div class="col-md-6">
                            <div class="field-label">Enrolment Coordinator/Admin Name:</div>
                            <input type="text" class="nca-input" value="<?php echo htmlspecialchars($_SESSION['user_name'] ?? ''); ?>">
                        </div>
                    </div>
                    <div class="row g-3">
                        <div class="col-auto"><label class="check-label"><input type="checkbox"> Invoice Provided</label></div>
                        <div class="col-auto"><label class="check-label"><input type="checkbox"> Receipt Collected</label></div>
                        <div class="col-auto"><label class="check-label"><input type="checkbox"> LMS Access Granted</label></div>
                        <div class="col-auto"><label class="check-label"><input type="checkbox"> Resources Access</label></div>
                        <div class="col-auto"><label class="check-label"><input type="checkbox"> Uploaded into SMS</label></div>
                        <div class="col-auto"><label class="check-label"><input type="checkbox"> Welcome Pack Sent</label></div>
                    </div>
                </div>

                <!-- Submit -->
                <div class="d-flex gap-3 justify-content-end mt-3 mb-4 no-print">
                    <button type="reset" class="btn btn-outline-secondary">
                        <i class="ti ti-refresh me-1"></i>Reset Form
                    </button>
                    <button type="submit" name="submit_enrolment" class="btn btn-danger btn-lg px-5">
                        <i class="ti ti-send me-2"></i>Submit Enrolment
                    </button>
                </div>

                </form>
                </div><!-- .nca-form-wrap -->

            </div>
        </div>
    </div>
</div>

<div class="rightbar-overlay"></div>

<!-- Map Modal -->
<div class="modal fade" id="nca-map-modal" tabindex="-1" aria-labelledby="ncaMapModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header" style="background:#3A9898;color:#fff;">
                <h5 class="modal-title" id="ncaMapModalLabel"><i class="ti ti-map-pin me-2"></i>Select Address from Map</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-2 position-relative">
                    <div class="input-group">
                        <input type="text" id="nca-map-search-input" class="form-control" placeholder="Search address (e.g. 118 King William St, Adelaide)">
                        <button class="btn btn-primary" type="button" onclick="ncaSearchOnMap()">
                            <i class="ti ti-search"></i>
                        </button>
                    </div>
                    <ul id="nca-map-search-results" class="list-unstyled mb-0" style="display:none;"></ul>
                </div>
                <div id="nca-map-container"></div>
                <div class="mt-2">
                    <small class="text-muted">Click on the map or search to place the pin. You can drag the pin to the exact location.</small>
                </div>
                <div class="mt-2" id="nca-addr-preview">No address selected yet.</div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" id="nca-btn-use-addr" onclick="ncaUseAddress()" disabled>
                    <i class="ti ti-check me-1"></i>Use This Address
                </button>
            </div>
        </div>
    </div>
</div>

<?php include('includes/footer_includes.php'); ?>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
// Real-time mobile validation — strip non-digits and cap at 13
(function() {
    var mobileInput = document.getElementById('mobile_num');
    var mobileErrEl = document.getElementById('mobile_num_error');
    if (!mobileInput || !mobileErrEl) return;
    mobileInput.addEventListener('input', function() {
        var cursor = this.selectionStart;
        // Remove any non-digit characters
        var digits = this.value.replace(/\D/g, '');
        // Cap at 13 digits
        if (digits.length > 13) {
            digits = digits.slice(0, 13);
        }
        this.value = digits;
        // Restore cursor position
        var pos = Math.min(cursor, digits.length);
        this.setSelectionRange(pos, pos);
        mobileErrEl.style.display = 'none';
    });
})();

// Age Declaration + Mobile validation
document.getElementById('ncaEnrolForm').addEventListener('submit', function (e) {
    // Mobile number validation
    var mobileInput  = document.getElementById('mobile_num');
    var mobileErrEl  = document.getElementById('mobile_num_error');
    var mobileVal    = mobileInput ? mobileInput.value.trim() : '';
    var mobileDigits = mobileVal.replace(/\D/g, '');
    if (mobileErrEl) mobileErrEl.style.display = 'none';
    if (mobileVal !== '' && mobileDigits.length > 13) {
        e.preventDefault();
        if (mobileErrEl) { mobileErrEl.textContent = 'Mobile number must not exceed 13 digits.'; mobileErrEl.style.display = 'block'; }
        mobileInput.scrollIntoView({ behavior: 'smooth', block: 'center' });
        return;
    }

    // Age declaration
    var cb  = document.getElementById('ageDeclarationCb');
    var err = document.getElementById('ageDeclarationError');
    var box = document.getElementById('ageDeclarationBox');
    if (!cb.checked) {
        e.preventDefault();
        err.style.display = 'block';
        box.style.borderColor = '#c00';
        cb.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }
});
document.getElementById('ageDeclarationCb').addEventListener('change', function () {
    var err = document.getElementById('ageDeclarationError');
    var box = document.getElementById('ageDeclarationBox');
    if (this.checked) {
        err.style.display = 'none';
        box.style.borderColor = '#666';
    }
});

// DOB → auto-check/uncheck Age Declaration
function applyAgeDeclFromDob(dobStr) {
    var cb  = document.getElementById('ageDeclarationCb');
    var err = document.getElementById('ageDeclarationError');
    var box = document.getElementById('ageDeclarationBox');
    if (!dobStr) return;

    var dob;
    // Support DD/MM/YYYY and YYYY-MM-DD
    if (/^\d{2}\/\d{2}\/\d{4}$/.test(dobStr)) {
        var parts = dobStr.split('/');
        dob = new Date(parseInt(parts[2]), parseInt(parts[1]) - 1, parseInt(parts[0]));
    } else {
        dob = new Date(dobStr);
    }
    if (isNaN(dob.getTime())) return;

    var today = new Date();
    var age   = today.getFullYear() - dob.getFullYear();
    var m     = today.getMonth() - dob.getMonth();
    if (m < 0 || (m === 0 && today.getDate() < dob.getDate())) age--;

    if (age >= 18) {
        cb.checked  = true;
        cb.disabled = false;
        err.style.display   = 'none';
        box.style.borderColor = '#666';
    } else {
        cb.checked  = false;
        cb.disabled = true;
        err.style.display   = 'block';
        box.style.borderColor = '#c00';
    }
}

// Prior qualifications — "None" mutual exclusion
(function () {
    var noneBox   = document.querySelector('.qual-none-cb');
    var otherBoxes = document.querySelectorAll('.qual-other-cb');

    if (!noneBox) return;

    noneBox.addEventListener('change', function () {
        if (this.checked) {
            otherBoxes.forEach(function (cb) { cb.checked = false; });
        }
    });

    otherBoxes.forEach(function (cb) {
        cb.addEventListener('change', function () {
            if (this.checked) {
                noneBox.checked = false;
            }
        });
    });
})();

// Show/hide disability checkboxes
document.querySelectorAll('input[name="has_disability"]').forEach(function(r){
    r.addEventListener('change', function(){
        document.getElementById('disabilityTypes').style.display = this.value === 'Yes' ? 'block' : 'none';
    });
});

// Postal same as above — toggle search+input wrapper
document.getElementById('postalSameCheck').addEventListener('change', function(){
    var div = document.getElementById('postalEnterDiv');
    div.style.display = this.checked ? 'none' : '';
    if (this.checked) {
        document.getElementById('postalAddressInput').value = '';
        document.getElementById('postalMapSearchInput').value = '';
        document.getElementById('postal-map-inline-results').style.display = 'none';
    }
});

function postalSearchInline() {
    var q = document.getElementById('postalMapSearchInput').value.trim();
    if (!q) return;
    var ul = document.getElementById('postal-map-inline-results');
    ul.innerHTML = '<li style="padding:8px 12px;color:#888;">Searching…</li>';
    ul.style.display = 'block';
    fetch('https://nominatim.openstreetmap.org/search?format=json&q=' + encodeURIComponent(q) + '&addressdetails=1&countrycodes=au&limit=6', { headers: { 'Accept-Language': 'en' } })
    .then(function(r){ return r.json(); })
    .then(function(results){
        ul.innerHTML = '';
        if (!results.length) { ul.innerHTML = '<li style="padding:8px 12px;color:#888;">No results found.</li>'; return; }
        results.forEach(function(item){
            var li = document.createElement('li');
            li.textContent = item.display_name;
            li.style.cssText = 'padding:8px 12px;cursor:pointer;font-size:.85rem;border-bottom:1px solid #f0f0f0;';
            li.onmouseover = function(){ this.style.background = '#f8f9fa'; };
            li.onmouseout  = function(){ this.style.background = ''; };
            li.onclick = function(){
                ul.style.display = 'none';
                document.getElementById('postalMapSearchInput').value = item.display_name;
                document.getElementById('postalAddressInput').value = item.display_name;
            };
            ul.appendChild(li);
        });
    })
    .catch(function(){ ul.innerHTML = '<li style="padding:8px 12px;color:red;">Search failed.</li>'; });
}
document.getElementById('postalMapSearchInput').addEventListener('keydown', function(e){ if (e.key === 'Enter') { e.preventDefault(); postalSearchInline(); } });
document.addEventListener('click', function(e){
    var ul = document.getElementById('postal-map-inline-results');
    if (ul && !ul.contains(e.target) && e.target.id !== 'postalMapSearchInput') ul.style.display = 'none';
});

// Language spoken toggle
document.querySelectorAll('input[name="speaks_other_lang"]').forEach(function(r){
    r.addEventListener('change', function(){
        document.getElementById('langSpokenInput').disabled = (this.value === 'No');
    });
});

// DOB: allow DD/MM/YYYY input + trigger age declaration check
document.getElementById('dobInput').addEventListener('blur', function(){
    var v = this.value.trim();
    if (v && !/^\d{2}\/\d{2}\/\d{4}$/.test(v)) {
        // try to parse YYYY-MM-DD and reformat
        var d = new Date(v);
        if (!isNaN(d)) {
            var dd = String(d.getDate()).padStart(2,'0');
            var mm = String(d.getMonth()+1).padStart(2,'0');
            this.value = dd + '/' + mm + '/' + d.getFullYear();
        }
    }
    applyAgeDeclFromDob(this.value.trim());
});

// Scroll to success/error
<?php if ($success || $error): ?>
window.scrollTo({top: 0, behavior: 'smooth'});
<?php endif; ?>

// ── Map logic (Leaflet + Nominatim — no API key) ──────────────────────────
var _ncaMap = null, _ncaMarker = null, _ncaSelectedAddr = null, _postalMapMode = false;

function ncaOpenMap() {
    var modal = new bootstrap.Modal(document.getElementById('nca-map-modal'));
    modal.show();
    document.getElementById('nca-map-modal').addEventListener('shown.bs.modal', function () {
        if (!_ncaMap) {
            _ncaMap = L.map('nca-map-container').setView([-34.9285, 138.6007], 13); // Default: Adelaide
            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>'
            }).addTo(_ncaMap);
            _ncaMap.on('click', function (e) { ncaPlacePin(e.latlng.lat, e.latlng.lng); });
        } else {
            _ncaMap.invalidateSize();
        }
    }, { once: true });
}

function ncaPlacePin(lat, lng) {
    if (_ncaMarker) _ncaMap.removeLayer(_ncaMarker);
    _ncaMarker = L.marker([lat, lng], { draggable: true }).addTo(_ncaMap);
    _ncaMarker.on('dragend', function (e) {
        var p = e.target.getLatLng();
        ncaReverseGeocode(p.lat, p.lng);
    });
    ncaReverseGeocode(lat, lng);
}

function ncaReverseGeocode(lat, lng) {
    document.getElementById('nca-addr-preview').textContent = 'Looking up address…';
    document.getElementById('nca-btn-use-addr').disabled = true;
    fetch('https://nominatim.openstreetmap.org/reverse?format=json&lat=' + lat + '&lon=' + lng + '&addressdetails=1', {
        headers: { 'Accept-Language': 'en' }
    })
    .then(function (r) { return r.json(); })
    .then(function (data) {
        _ncaSelectedAddr = ncaParseNominatim(data);
        document.getElementById('nca-addr-preview').textContent = data.display_name || 'Address found.';
        document.getElementById('nca-btn-use-addr').disabled = false;
    })
    .catch(function () {
        document.getElementById('nca-addr-preview').textContent = 'Could not look up address. Try again.';
    });
}

function ncaParseNominatim(data) {
    var a = data.address || {};
    var stateMap = {
        'new south wales': 'NSW', 'victoria': 'VIC', 'queensland': 'QLD',
        'western australia': 'WA', 'south australia': 'SA', 'tasmania': 'TAS',
        'australian capital territory': 'ACT', 'northern territory': 'NT'
    };
    var street  = ((a.house_number || '') + ' ' + (a.road || a.pedestrian || a.path || '')).trim();
    var suburb  = a.suburb || a.town || a.village || a.city_district || a.city || '';
    var postcode = a.postcode || '';
    var state   = stateMap[(a.state || '').toLowerCase()] || (a.state || '');
    return { street: street, suburb: suburb, postcode: postcode, state: state, full: data.display_name };
}

function ncaFillAddressFields(addr) {
    document.getElementById('nca_field_street').value  = addr.street  || '';
    document.getElementById('nca_field_suburb').value  = addr.suburb  || '';
    document.getElementById('nca_field_postcode').value = addr.postcode || '';
    var sel = document.getElementById('nca_field_state');
    for (var i = 0; i < sel.options.length; i++) {
        if (sel.options[i].value === addr.state) { sel.selectedIndex = i; break; }
    }
}

// Inline search (above address fields)
function ncaSearchInline() {
    var q = document.getElementById('ncaMapSearchInput').value.trim();
    if (!q) return;
    var ul = document.getElementById('nca-map-inline-results');
    ul.innerHTML = '<li style="padding:8px 12px;color:#888;">Searching…</li>';
    ul.style.display = 'block';
    fetch('https://nominatim.openstreetmap.org/search?format=json&q=' + encodeURIComponent(q) + '&addressdetails=1&countrycodes=au&limit=6', {
        headers: { 'Accept-Language': 'en' }
    })
    .then(function (r) { return r.json(); })
    .then(function (results) {
        ul.innerHTML = '';
        if (!results.length) { ul.innerHTML = '<li style="padding:8px 12px;color:#888;">No results found.</li>'; return; }
        results.forEach(function (item) {
            var li = document.createElement('li');
            li.textContent = item.display_name;
            li.onmouseover = function () { this.style.background = '#f8f9fa'; };
            li.onmouseout  = function () { this.style.background = ''; };
            li.onclick = function () {
                ul.style.display = 'none';
                document.getElementById('ncaMapSearchInput').value = item.display_name;
                ncaFillAddressFields(ncaParseNominatim(item));
            };
            ul.appendChild(li);
        });
    })
    .catch(function () { ul.innerHTML = '<li style="padding:8px 12px;color:red;">Search failed.</li>'; });
}

document.getElementById('ncaMapSearchInput').addEventListener('keydown', function (e) {
    if (e.key === 'Enter') { e.preventDefault(); ncaSearchInline(); }
});
document.addEventListener('click', function (e) {
    var ul = document.getElementById('nca-map-inline-results');
    if (ul && !ul.contains(e.target) && e.target.id !== 'ncaMapSearchInput') ul.style.display = 'none';
});

// Modal map search
function ncaSearchOnMap() {
    var q = document.getElementById('nca-map-search-input').value.trim();
    if (!q) return;
    var ul = document.getElementById('nca-map-search-results');
    ul.innerHTML = '<li>Searching…</li>';
    ul.style.display = 'block';
    fetch('https://nominatim.openstreetmap.org/search?format=json&q=' + encodeURIComponent(q) + '&addressdetails=1&countrycodes=au&limit=6', {
        headers: { 'Accept-Language': 'en' }
    })
    .then(function (r) { return r.json(); })
    .then(function (results) {
        ul.innerHTML = '';
        if (!results.length) { ul.innerHTML = '<li class="text-muted" style="padding:8px 12px;">No results found.</li>'; return; }
        results.forEach(function (item) {
            var li = document.createElement('li');
            li.textContent = item.display_name;
            li.onclick = function () {
                ul.style.display = 'none';
                document.getElementById('nca-map-search-input').value = item.display_name;
                var lat = parseFloat(item.lat), lng = parseFloat(item.lon);
                _ncaMap.setView([lat, lng], 16);
                ncaPlacePin(lat, lng);
            };
            ul.appendChild(li);
        });
    })
    .catch(function () { ul.innerHTML = '<li class="text-danger" style="padding:8px 12px;">Search failed.</li>'; });
}

document.getElementById('nca-map-search-input').addEventListener('keydown', function (e) {
    if (e.key === 'Enter') { e.preventDefault(); ncaSearchOnMap(); }
});
document.addEventListener('click', function (e) {
    var ul = document.getElementById('nca-map-search-results');
    if (ul && !ul.contains(e.target) && e.target.id !== 'nca-map-search-input') ul.style.display = 'none';
});

function ncaOpenPostalMap() {
    _postalMapMode = true;
    var modal = new bootstrap.Modal(document.getElementById('nca-map-modal'));
    modal.show();
    document.getElementById('nca-map-modal').addEventListener('shown.bs.modal', function () {
        if (!_ncaMap) {
            _ncaMap = L.map('nca-map-container').setView([-34.9285, 138.6007], 13);
            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>'
            }).addTo(_ncaMap);
            _ncaMap.on('click', function (e) { ncaPlacePin(e.latlng.lat, e.latlng.lng); });
        } else {
            _ncaMap.invalidateSize();
        }
    }, { once: true });
    document.getElementById('nca-map-modal').addEventListener('hidden.bs.modal', function () {
        _postalMapMode = false;
    }, { once: true });
}

function ncaUseAddress() {
    if (!_ncaSelectedAddr) return;
    if (_postalMapMode) {
        var postalField = document.getElementById('postalAddressInput');
        if (postalField) postalField.value = _ncaSelectedAddr.full || '';
        var postalSearch = document.getElementById('postalMapSearchInput');
        if (postalSearch) postalSearch.value = _ncaSelectedAddr.full || '';
    } else {
        document.getElementById('ncaMapSearchInput').value = _ncaSelectedAddr.full || '';
        ncaFillAddressFields(_ncaSelectedAddr);
    }
    bootstrap.Modal.getInstance(document.getElementById('nca-map-modal')).hide();
}

// Document upload slots
var _docSlotCount = 0;
function addDocSlot() {
    _docSlotCount++;
    var id = 'nca_doc_slot_' + _docSlotCount;
    var html =
        '<div class="d-flex align-items-center gap-2 mb-2 doc-slot" id="' + id + '">' +
            '<div class="flex-grow-1">' +
                '<input type="text" name="doc_label[]" class="form-control form-control-sm mb-1" placeholder="Document name (e.g. Passport, ID Proof…)">' +
                '<input type="file" name="image[]" class="form-control form-control-sm" accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.jpg,.jpeg,.png,.gif,.webp">' +
            '</div>' +
            '<button type="button" class="btn btn-sm btn-outline-danger align-self-start mt-1" onclick="document.getElementById(\'' + id + '\').remove()" title="Remove">' +
                '<i class="ti ti-x"></i>' +
            '</button>' +
        '</div>';
    document.getElementById('doc_upload_list').insertAdjacentHTML('beforeend', html);
}
document.getElementById('add_doc_btn').addEventListener('click', addDocSlot);

// Collect doc_names from labels before submit
document.getElementById('ncaEnrolForm').addEventListener('submit', function () {
    var labels = [];
    document.querySelectorAll('#doc_upload_list .doc-slot').forEach(function (slot) {
        var labelInput = slot.querySelector('input[name="doc_label[]"]');
        labels.push(labelInput ? labelInput.value.trim() : '');
    });
    var hidden = document.createElement('input');
    hidden.type = 'hidden';
    hidden.name = 'doc_names';
    hidden.value = JSON.stringify(labels);
    this.appendChild(hidden);
}, true);
</script>
</body>
</html>
