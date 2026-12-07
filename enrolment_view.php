<?php
include('includes/dbconnect.php');
require_once('includes/course_label_helper.php');
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['user_id'] === '') {
    header('Location: index.php');
    exit;
}
if (@$_SESSION['user_type'] != 1 && @$_SESSION['user_type'] != 2) {
    header('Location: dashboard.php');
    exit;
}

$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
if ($id <= 0) {
    header('Location: enrolment_list.php');
    exit;
}

$result = mysqli_query($connection, "SELECT * FROM enrolment_form_new WHERE id = $id LIMIT 1");
if (!$result || mysqli_num_rows($result) === 0) {
    header('Location: enrolment_list.php');
    exit;
}
$r = mysqli_fetch_assoc($result);

// Helpers
function val($v, $fallback = '—') {
    return (isset($v) && $v !== '' && $v !== null) ? htmlspecialchars($v) : $fallback;
}
function yn($v) {
    if ($v == 1) return '<span class="badge bg-success">Yes</span>';
    if ($v == 2) return '<span class="badge bg-danger">No</span>';
    return '—';
}
function chk($v) {
    return $v ? '<span class="badge bg-success">Yes</span>' : '<span class="badge bg-secondary">No</span>';
}
function tick($v) {
    return $v ? '<i class="ti ti-circle-check text-success fs-5"></i>' : '<i class="ti ti-circle-x text-secondary fs-5"></i>';
}

$gender_map  = [1 => 'Male', 2 => 'Female', 3 => 'Other'];
$school_map  = [1 => 'Year 12 or equivalent', 2 => 'Year 11 or equivalent', 3 => 'Year 10 or equivalent',
                4 => 'Year 9 or equivalent',  5 => 'Year 8 or below',       6 => 'Never attended school'];
$emp_map     = [1 => 'Full-time employee', 2 => 'Part-time employee', 3 => 'Self-employed – not employing others',
                4 => 'Self-employed – employing others', 5 => 'Employed – unpaid worker in a family business',
                6 => 'Unemployed – seeking full-time work', 7 => 'Unemployed – seeking part-time work',
                8 => 'Unemployed – not seeking employment'];
$reason_map  = [1 => 'To get a job', 2 => 'To get a better job or promotion', 3 => 'It was a requirement for my job',
                4 => 'I wanted extra skills for my job', 5 => 'To start my own business',
                6 => 'To get into another course of study', 7 => 'To try for a different career',
                8 => 'To develop my existing business', 9 => 'For personal interest or self-development',
                10 => 'To get skills for community/voluntary work', 11 => 'Other reasons'];
$origin_map  = [1 => 'No', 2 => 'Yes – Aboriginal', 3 => 'Yes – Torres Strait Islander'];
$dis_map     = [0 => 'Hearing/Deaf', 1 => 'Physical', 2 => 'Intellectual', 3 => 'Medical Condition',
                4 => 'Mental Illness', 5 => 'Acquired brain impairment', 6 => 'Learning', 7 => 'Vision', 8 => 'Other'];

// Courses
$courses_arr   = json_decode($r['courses'] ?? '[]', true) ?: [];
$courses_label = '—';
if (!empty($courses_arr)) {
    $in   = implode(',', array_map('intval', $courses_arr));
    $cr   = mysqli_query($connection, "SELECT course_sname, course_name FROM courses WHERE course_id IN ($in)");
    $names = [];
    while ($c = mysqli_fetch_assoc($cr)) $names[] = htmlspecialchars($c['course_name'] . '-' . $c['course_sname']);
    $courses_label = implode('<br>', $names);
}

// Disability types
$dis_types_label = '—';
if ($r['st_disability_type'] !== '') {
    $bits = array_filter(explode(',', $r['st_disability_type']), 'is_numeric');
    $dis_types_label = implode(', ', array_map(fn($v) => $dis_map[(int)$v] ?? $v, $bits));
}

// Photo paths
$photos = json_decode($r['photo_paths'] ?? '[]', true) ?: [];
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Enrolment Detail – <?php echo val($r['office_student_id']); ?></title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="shortcut icon" href="assets/images/favicon.ico">
    <?php include('includes/app_includes.php'); ?>
    <style>
        .nca-form-wrap {
            background: #fff;
            border: 2px solid #c00;
            padding: 20px 24px 20px;
            margin-bottom: 20px;
        }
        .nca-title h2 { font-size: 1.9rem; font-weight: 900; letter-spacing: 1px; color: #000; margin: 0; }
        .nca-title .qual-row {
            display: flex; align-items: stretch; gap: 0;
            border: 1.5px solid #c00; margin-top: 10px; background: #fff;
        }
        .nca-title .qual-label { background: #c00; color: #fff; font-weight: 700; font-size: .82rem; padding: 6px 10px; white-space: nowrap; display: flex; align-items: center; }
        .nca-title .qual-value { flex: 1; padding: 6px 10px; font-size: .9rem; color: #111; }
        .nca-title .meta-row { font-size: .72rem; color: #666; border-top: 1px solid #eee; padding-top: 6px; margin-top: 8px; }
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
        .field-label { font-size: 0.78rem; color: #6c757d; font-weight: 600; text-transform: uppercase; letter-spacing: .4px; margin-bottom: 2px; }
        .field-value { font-size: 0.92rem; color: #212529; }
        .office-box { border: 2px solid #c00; padding: 0; margin-bottom: 18px; }
        .office-header { background: #f8d7da; color: #c00; font-weight: 700; font-size: .85rem; padding: 6px 12px; border-bottom: 1.5px solid #c00; margin: 0; }
        .office-body { padding: 14px 16px; }
        @media print { .no-print { display: none !important; } }
    </style>
</head>
<body data-topbar="colored">
<div class="main-wrapper">
    <?php include('includes/header.php'); ?>
    <?php include('includes/sidebar.php'); ?>

    <div class="page-wrapper">
        <div class="content pb-0">
            <div class="container-fluid">

                <!-- Page title -->
                <div class="row">
                    <div class="col-12">
                        <div class="page-title-box d-sm-flex align-items-center justify-content-between">
                            <h4 class="mb-sm-0">Enrolment Detail</h4>
                            <div class="page-title-right d-flex gap-2 align-items-center">
                                <a href="enrolment_list.php" class="btn btn-outline-secondary btn-sm no-print">
                                    <i class="ti ti-arrow-left me-1"></i>Back to List
                                </a>
                                <button onclick="window.print()" class="btn btn-outline-primary btn-sm no-print">
                                    <i class="ti ti-printer me-1"></i>Print
                                </button>
                                <a href="enrolment_download_pdf.php?id=<?php echo $id; ?>" class="btn btn-outline-danger btn-sm no-print">
                                    <i class="ti ti-file-type-pdf me-1"></i>Download PDF
                                </a>
                                <ol class="breadcrumb m-0 ms-2">
                                    <li class="breadcrumb-item"><a href="dashboard.php">Dashboard</a></li>
                                    <li class="breadcrumb-item"><a href="enrolment_list.php">Enrolment List</a></li>
                                    <li class="breadcrumb-item active">Detail</li>
                                </ol>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- NCA Form Wrap -->
                <div class="nca-form-wrap">

                <!-- Form Header -->
                <div class="nca-title mb-0">
                    <div class="d-flex justify-content-between align-items-start flex-wrap gap-2">
                        <h2>ENROLMENT FORM</h2>
                        <img src="assets/images/logo-dark-flat.jpg" alt="NCA" height="52" onerror="this.src='assets/images/logo-dark.webp';this.onerror=null;">
                    </div>
                    <div class="qual-row mt-2">
                        <span class="qual-label">Qualification Code &amp; Title:</span>
                        <span class="qual-value"><?php
                            $qual_display = nca_course_code_first(val($r['qualification_code_title'], ''));
                            if ($qual_display === '' && $courses_label !== '—') {
                                $qual_display = strip_tags(str_replace('<br>', ' | ', $courses_label));
                            }
                            echo $qual_display ?: '—';
                        ?></span>
                    </div>
                    <div class="meta-row d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <span>National College Australia_RTO:91000 &nbsp;|&nbsp; Enrolment Form_V1.0_August 2025</span>
                        <span>
                            <?php if ($r['office_student_id']): ?>
                                Student ID: <strong><?php echo val($r['office_student_id']); ?></strong>
                            <?php endif; ?>
                            <?php if ($r['enquiry_id']): ?>
                                &nbsp;|&nbsp; Enquiry: <strong><?php echo val($r['enquiry_id']); ?></strong>
                            <?php endif; ?>
                            &nbsp;|&nbsp; By <strong><?php echo val($r['username']); ?></strong>
                            <?php if ($r['user_type']): ?>
                                <span class="badge bg-secondary ms-1" style="font-size:.65rem;"><?php echo val($r['user_type']); ?></span>
                            <?php endif; ?>
                            &nbsp;on <?php echo date('d M Y, h:i A', strtotime($r['created_at'])); ?>
                        </span>
                    </div>
                </div>

                <?php if ($r['status'] === 'cancelled' || $r['updated_status'] === 'cancelled'): ?>
                <div class="alert alert-danger d-flex justify-content-between align-items-center mt-3 mb-0 no-print" role="alert">
                    <div>
                        <i class="ti ti-alert-triangle-filled me-2 fs-5"></i>
                        <strong>This enrolment is currently cancelled.</strong> Student application history has been preserved.
                    </div>
                    <?php if (@$_SESSION['user_type'] == 1 || @$_SESSION['user_type'] == 2): ?>
                    <a href="enrolment_reactivate.php?id=<?php echo $id; ?>&return_to=view" class="btn btn-sm btn-success" onclick="return confirm('Reactivate / Reaccept this cancelled enrolment for admission?')">
                        <i class="ti ti-rotate-clockwise me-1"></i>Reactivate / Reaccept Enrolment
                    </a>
                    <?php endif; ?>
                </div>
                <?php endif; ?>

                <!-- STUDENT DETAILS -->
                <div class="sec-header mt-3">STUDENT DETAILS</div>
                <div class="sec-body">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <div class="field-label">USI</div>
                            <div class="field-value"><?php echo val($r['usi_id']); ?></div>
                        </div>
                        <div class="col-md-4">
                            <div class="field-label">First Name</div>
                            <div class="field-value"><?php echo val($r['given_name']); ?></div>
                        </div>
                        <div class="col-md-4">
                            <div class="field-label">Last Name</div>
                            <div class="field-value"><?php echo val($r['surname']); ?></div>
                        </div>
                        <div class="col-md-3">
                            <div class="field-label">Date of Birth</div>
                            <div class="field-value"><?php echo $r['dob'] ? date('d/m/Y', strtotime($r['dob'])) : '—'; ?></div>
                        </div>
                        <div class="col-md-3">
                            <div class="field-label">Gender</div>
                            <div class="field-value"><?php echo val($gender_map[$r['gender_check']] ?? '—'); ?></div>
                        </div>
                        <div class="col-md-3">
                            <div class="field-label">Age Declaration (18+)</div>
                            <div class="field-value"><?php echo chk($r['age_declaration_18']); ?></div>
                        </div>
                        <div class="col-md-3">
                            <div class="field-label">Qualification Code & Title</div>
                            <div class="field-value"><?php echo nca_course_code_first(val($r['qualification_code_title'])); ?></div>
                        </div>
                    </div>
                </div>

                <!-- ADDRESS DETAILS -->
                <div class="sec-header">ADDRESS DETAILS</div>
                <div class="sec-body">
                    <div class="row g-3">
                        <div class="col-md-5">
                            <div class="field-label">Street Address</div>
                            <div class="field-value"><?php echo val($r['street_details']); ?></div>
                        </div>
                        <div class="col-md-2">
                            <div class="field-label">Suburb</div>
                            <div class="field-value"><?php echo val($r['sub_urb']); ?></div>
                        </div>
                        <div class="col-md-2">
                            <div class="field-label">State</div>
                            <div class="field-value"><?php echo val($r['stu_state']); ?></div>
                        </div>
                        <div class="col-md-3">
                            <div class="field-label">Post Code</div>
                            <div class="field-value"><?php echo val($r['post_code']); ?></div>
                        </div>
                        <div class="col-md-4">
                            <div class="field-label">Postal Address</div>
                            <div class="field-value">
                                <?php if ($r['postal_same_as_above'] == 1): ?>
                                <em class="text-muted">Same as above</em>
                                <?php else: ?>
                                <?php echo val($r['postal_address']); ?>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="field-label">Reads/Writes English</div>
                            <div class="field-value"><?php echo yn($r['english_read_write']); ?></div>
                        </div>
                        <div class="col-md-4">
                            <div class="field-label">Mobile</div>
                            <div class="field-value"><?php echo val($r['mobile_num']); ?></div>
                        </div>
                        <div class="col-md-4">
                            <div class="field-label">Work Phone</div>
                            <div class="field-value"><?php echo val($r['work_phone']); ?></div>
                        </div>
                        <div class="col-md-4">
                            <div class="field-label">Home Phone</div>
                            <div class="field-value"><?php echo val($r['home_phone']); ?></div>
                        </div>
                        <div class="col-md-4">
                            <div class="field-label">Email Address</div>
                            <div class="field-value"><?php echo val($r['email_address']); ?></div>
                        </div>
                        <div class="col-md-4">
                            <div class="field-label">Emergency Contact</div>
                            <div class="field-value">
                                <?php echo val($r['em_full_name']); ?>
                                <?php if ($r['em_relation']): ?> <small class="text-muted">(<?php echo val($r['em_relation']); ?>)</small><?php endif; ?>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="field-label">Emergency Mobile</div>
                            <div class="field-value"><?php echo val($r['em_mobile_num']); ?></div>
                        </div>
                    </div>
                </div>

                <!-- LANGUAGE & CULTURAL DIVERSITY -->
                <div class="sec-header">LANGUAGE AND CULTURAL DIVERSITY</div>
                <div class="sec-body">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <div class="field-label">Country of Birth</div>
                            <div class="field-value"><?php echo val($r['birth_country']); ?></div>
                        </div>
                        <div class="col-md-4">
                            <div class="field-label">City of Birth</div>
                            <div class="field-value"><?php echo val($r['city_of_birth']); ?></div>
                        </div>
                        <div class="col-md-4">
                            <div class="field-label">Aboriginal / Torres Strait Islander</div>
                            <div class="field-value"><?php echo val($origin_map[$r['origin']] ?? '—'); ?></div>
                        </div>
                        <div class="col-md-4">
                            <div class="field-label">Speaks Language Other Than English</div>
                            <div class="field-value"><?php echo yn($r['lan_spoken']); ?></div>
                        </div>
                        <?php if ($r['lan_spoken'] == 1): ?>
                        <div class="col-md-4">
                            <div class="field-label">Language Spoken</div>
                            <div class="field-value" style="word-break:break-word;overflow-wrap:break-word;white-space:normal;"><?php echo val($r['lan_spoken_other']); ?></div>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- DISABILITY -->
                <div class="sec-header">DISABILITY</div>
                <div class="sec-body">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <div class="field-label">Has Disability / Impairment</div>
                            <div class="field-value"><?php echo yn($r['disability']); ?></div>
                        </div>
                        <?php if ($r['disability'] == 1): ?>
                        <div class="col-md-5">
                            <div class="field-label">Disability Types</div>
                            <div class="field-value"><?php echo $dis_types_label; ?></div>
                        </div>
                        <?php if ($r['disability_type_other']): ?>
                        <div class="col-md-3">
                            <div class="field-label">Other (specify)</div>
                            <div class="field-value"><?php echo val($r['disability_type_other']); ?></div>
                        </div>
                        <?php endif; ?>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- EDUCATION & TRAINING -->
                <div class="sec-header">EDUCATION AND TRAINING DETAILS</div>
                <div class="sec-body">
                    <div class="row g-3">
                        <div class="col-md-5">
                            <div class="field-label">Highest School Level Completed</div>
                            <div class="field-value"><?php echo val($school_map[$r['highest_school']] ?? '—'); ?></div>
                        </div>
                        <div class="col-md-3">
                            <div class="field-label">Year Completed</div>
                            <div class="field-value"><?php echo val($r['year_completed_school']); ?></div>
                        </div>
                        <div class="col-md-4">
                            <div class="field-label">Still in Secondary Education</div>
                            <div class="field-value"><?php echo yn($r['sec_school']); ?></div>
                        </div>
                        <div class="col-md-4">
                            <div class="field-label">Mode of Delivery</div>
                            <div class="field-value"><?php echo val($r['mode_delivery']); ?></div>
                        </div>
                        <div class="col-md-8">
                            <div class="field-label">Course(s) Enrolled</div>
                            <div class="field-value"><?php echo $courses_label; ?></div>
                        </div>
                    </div>
                </div>

                <!-- QUALIFICATIONS -->
                <div class="sec-header">QUALIFICATIONS COMPLETED</div>
                <div class="sec-body">
                    <div class="row g-2 mb-2">
                        <?php
                        $quals = [
                            'qual_cert1'      => 'Certificate I',
                            'qual_cert2'      => 'Certificate II',
                            'qual_cert3'      => 'Certificate III (Trade Cert)',
                            'qual_cert4'      => 'Certificate IV',
                            'qual_diploma'    => 'Diploma',
                            'qual_adv_diploma'=> 'Advanced Diploma / Associate Degree',
                            'qual_bachelor'   => "Bachelor's Degree or Higher",
                            'qual_other'      => 'Other Education',
                            'qual_none'       => 'None',
                        ];
                        $qual_detail = [];
                        $qual_detail_raw = $r['qualification_attained_detail'] ?? '';
                        if ($qual_detail_raw !== '') {
                            $decoded = json_decode($qual_detail_raw, true);
                            if (is_array($decoded)) $qual_detail = $decoded;
                        }
                        $qual_attained_labels = [
                            'Australia'     => 'Attained in Australia',
                            'Equivalent'    => 'Australian Equivalent',
                            'International' => 'International',
                        ];
                        foreach ($quals as $key => $label):
                            $detailKey = substr($key, 5); // strip 'qual_' prefix
                            $attained  = $qual_detail[$detailKey] ?? '';
                        ?>
                        <div class="col-md-4">
                            <?php echo tick($r[$key]); ?> <span style="font-size:0.875rem;"><?php echo $label; ?></span>
                            <?php if ($attained !== ''): ?>
                            <br><small class="text-muted ms-4"><?php echo htmlspecialchars($qual_attained_labels[$attained] ?? $attained); ?></small>
                            <?php endif; ?>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- EMPLOYMENT -->
                <div class="sec-header">EMPLOYMENT DETAILS</div>
                <div class="sec-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <div class="field-label">Employment Status</div>
                            <div class="field-value"><?php echo val($emp_map[$r['emp_status']] ?? '—'); ?></div>
                        </div>
                        <div class="col-md-6">
                            <div class="field-label">Industry of Work</div>
                            <div class="field-value"><?php echo val($r['industry_of_work']); ?></div>
                        </div>
                    </div>
                </div>

                <!-- REASON FOR ENROLLING -->
                <div class="sec-header">REASON FOR ENROLLING</div>
                <div class="sec-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <div class="field-label">Main Reason(s)</div>
                            <?php
                                $reason_ids = !empty($r['study_reason_multi']) ? (json_decode($r['study_reason_multi'], true) ?: []) : [];
                                if (empty($reason_ids) && !empty($r['study_reason'])) $reason_ids = [$r['study_reason']];
                                $reason_labels = array_map(function($rid) use ($reason_map) { return $reason_map[$rid] ?? null; }, $reason_ids);
                                $reason_labels = array_filter($reason_labels);
                            ?>
                            <div class="field-value"><?php echo val(!empty($reason_labels) ? implode(', ', $reason_labels) : '—'); ?>
                                <?php if (in_array(11, $reason_ids) && $r['study_reason_other']): ?>
                                <br><small class="text-muted"><?php echo val($r['study_reason_other']); ?></small>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="field-label">Credit Transfer / RPL</div>
                            <div class="field-value"><?php echo yn($r['cred_tansf']); ?></div>
                        </div>
                        <?php if ($r['study_reason_text']): ?>
                        <div class="col-12">
                            <div class="field-label">Additional Notes</div>
                            <div class="field-value"><?php echo nl2br(val($r['study_reason_text'])); ?></div>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- ADDITIONAL INFORMATION -->
                <div class="sec-header">ADDITIONAL INFORMATION</div>
                <div class="sec-body">
                    <div class="row g-3">
                        <div class="col-md-3">
                            <div class="field-label">Computer & Internet Access</div>
                            <div class="field-value"><?php echo yn($r['computer_access']); ?></div>
                        </div>
                        <div class="col-md-3">
                            <div class="field-label">Computer Literacy</div>
                            <div class="field-value"><?php echo val($r['computer_literacy']); ?></div>
                        </div>
                        <div class="col-md-3">
                            <div class="field-label">Numeracy Skills</div>
                            <div class="field-value"><?php echo val($r['numeracy_skills']); ?></div>
                        </div>
                        <div class="col-md-3">
                            <div class="field-label">Requires Additional Support</div>
                            <div class="field-value">
                                <?php echo yn($r['additional_support']); ?>
                                <?php if ($r['additional_support'] == 2 && $r['additional_support_specify']): ?>
                                <br><small class="text-muted"><?php echo val($r['additional_support_specify']); ?></small>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- DECLARATIONS -->
                <div class="sec-header">DECLARATIONS</div>
                <div class="sec-body">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <div class="field-label">USI Declaration</div>
                            <div class="field-value"><?php echo chk($r['usi_declaration']); ?></div>
                        </div>
                        <div class="col-md-4">
                            <div class="field-label">Privacy Notice</div>
                            <div class="field-value"><?php echo chk($r['privacy_declaration']); ?></div>
                        </div>
                        <div class="col-md-4">
                            <div class="field-label">Refund Policy</div>
                            <div class="field-value"><?php echo chk($r['refund_declaration']); ?></div>
                        </div>
                    </div>
                </div>

                <!-- OFFICE USE ONLY -->
                <div class="office-box mb-3">
                    <div class="office-header">OFFICE USE ONLY</div>
                    <div class="office-body">
                        <div class="row g-3 mb-3">
                            <div class="col-md-3">
                                <div class="field-label">Student ID #</div>
                                <div class="field-value"><strong><?php echo val($r['office_student_id']); ?></strong></div>
                            </div>
                            <div class="col-md-5">
                                <div class="field-label">Enrolment Coordinator / Admin Name</div>
                                <div class="field-value"><?php echo val($r['office_coordinator_name']); ?></div>
                            </div>
                            <div class="col-md-4">
                                <div class="field-label">RTO Name</div>
                                <div class="field-value"><?php echo val($r['rto_name']); ?></div>
                            </div>
                        </div>
                        <div class="d-flex flex-wrap gap-4">
                            <div><?php echo tick($r['office_invoice_provided']); ?> Invoice Provided</div>
                            <div><?php echo tick($r['office_receipt_collected']); ?> Receipt Collected</div>
                            <div><?php echo tick($r['office_lms_access']); ?> LMS Access Granted</div>
                            <div><?php echo tick($r['office_resources_access']); ?> Resources Access</div>
                            <div><?php echo tick($r['office_uploaded_sms']); ?> Uploaded into SMS</div>
                            <div><?php echo tick($r['office_welcome_pack_sent']); ?> Welcome Pack Sent</div>
                        </div>
                    </div>
                </div>

                <!-- CANDIDATE DECLARATION -->
                <div class="sec-header">CANDIDATE DECLARATION</div>
                <div class="sec-body">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <div class="field-label">Declaration Agreed</div>
                            <div class="field-value"><?php echo chk($r['candidate_declaration']); ?></div>
                        </div>
                        <div class="col-md-4">
                            <div class="field-label">Full Name of Candidate</div>
                            <div class="field-value"><?php echo val($r['candidate_full_name']); ?></div>
                        </div>
                        <div class="col-md-2">
                            <div class="field-label">Date</div>
                            <div class="field-value"><?php echo $r['candidate_date'] ? date('d/m/Y', strtotime($r['candidate_date'])) : '—'; ?></div>
                        </div>
                        <div class="col-md-2">
                            <div class="field-label">Signature</div>
                            <div class="field-value" style="color:#1a237e;font-style:italic;font-family:'Segoe Script','Brush Script MT',cursive,sans-serif;font-size:1.15rem;word-wrap:break-word;white-space:pre-wrap;"><?php echo val($r['candidate_signature']); ?></div>
                        </div>
                        <?php if (!empty($r['signature_image'])): ?>
                        <div class="col-md-3">
                            <div class="field-label">Signature Image</div>
                            <div class="field-value mt-1">
                                <img src="uploads/<?php echo htmlspecialchars($r['signature_image']); ?>"
                                     alt="Signature Image"
                                     class="img-thumbnail sig-zoom-thumb"
                                     style="max-height:80px;max-width:220px;cursor:zoom-in;transition:box-shadow .15s;"
                                     data-src="uploads/<?php echo htmlspecialchars($r['signature_image']); ?>"
                                     onerror="this.style.display='none'">
                            </div>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- UPLOADED DOCUMENTS -->
                <div class="sec-header d-flex justify-content-between align-items-center">
                    <span>UPLOADED DOCUMENTS</span>
                    <button type="button" class="btn btn-sm btn-light no-print" data-bs-toggle="modal" data-bs-target="#uploadDocModal">
                        <i class="ti ti-upload me-1"></i>Upload Doc
                    </button>
                </div>
                <div class="sec-body">
                    <?php if (empty($photos)): ?>
                    <p class="text-muted small mb-0">No documents uploaded yet.</p>
                    <?php else: ?>
                    <div class="d-flex flex-wrap gap-3">
                        <?php foreach ($photos as $photo):
                            $is_obj   = is_array($photo);
                            $doc_file = $is_obj ? ($photo['file'] ?? '') : $photo;
                            $doc_name = $is_obj ? ($photo['name'] ?? basename($doc_file)) : basename($photo);
                            $ext      = strtolower(pathinfo($doc_file, PATHINFO_EXTENSION));
                            $is_image = in_array($ext, ['jpg','jpeg','png','gif','webp']);
                        ?>
                        <a href="uploads/<?php echo htmlspecialchars($doc_file); ?>"
                           target="_blank"
                           class="text-decoration-none"
                           title="<?php echo htmlspecialchars($doc_name); ?>">
                            <div class="d-flex flex-column align-items-center gap-1" style="width:100px;">
                                <?php if ($is_image): ?>
                                <img src="uploads/<?php echo htmlspecialchars($doc_file); ?>"
                                     alt="<?php echo htmlspecialchars($doc_name); ?>"
                                     class="doc-img-thumb"
                                     data-src="uploads/<?php echo htmlspecialchars($doc_file); ?>"
                                     data-name="<?php echo htmlspecialchars($doc_name); ?>"
                                     style="width:100px;height:80px;object-fit:cover;border-radius:6px;border:1px solid #dee2e6;cursor:zoom-in;transition:box-shadow .15s,transform .15s;"
                                     onerror="this.closest('a').setAttribute('href','uploads/<?php echo htmlspecialchars($doc_file); ?>');this.closest('.d-flex').querySelector('.doc-img-thumb')&&this.classList.remove('doc-img-thumb');this.style.display='none'">
                                <?php else: ?>
                                <div class="d-flex align-items-center justify-content-center bg-light border rounded"
                                     style="width:100px;height:80px;border-radius:6px;">
                                    <?php
                                    $icon = 'ti-file';
                                    if ($ext === 'pdf')                         $icon = 'ti-file-type-pdf';
                                    elseif (in_array($ext, ['doc','docx']))     $icon = 'ti-file-type-doc';
                                    elseif (in_array($ext, ['xls','xlsx']))     $icon = 'ti-file-type-xls';
                                    elseif (in_array($ext, ['ppt','pptx']))     $icon = 'ti-file-type-ppt';
                                    ?>
                                    <i class="ti <?php echo $icon; ?> text-primary" style="font-size:2.2rem;"></i>
                                </div>
                                <?php endif; ?>
                                <span class="text-truncate text-dark" style="font-size:.75rem;max-width:100px;"><?php echo htmlspecialchars($doc_name); ?></span>
                            </div>
                        </a>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>
                </div>

                </div><!-- /nca-form-wrap -->

                <!-- Action buttons -->
                <div class="mb-4 no-print d-flex gap-2 align-items-center flex-wrap">
                    <a href="enrolment_list.php" class="btn btn-outline-secondary">
                        <i class="ti ti-arrow-left me-1"></i>Back to Enrolment List
                    </a>
                    <button type="button" class="btn btn-warning" data-bs-toggle="modal" data-bs-target="#raiseQueryModal">
                        <i class="ti ti-message-report me-1"></i>Raise Query
                    </button>
                    <?php if ($r['status'] === 'complete' || $r['updated_status'] === 'completed'): ?>
                    <span class="badge bg-success fs-12 px-3 py-2">
                        <i class="ti ti-circle-check me-1"></i>Enrolment Completed
                    </span>
                    <?php elseif ($r['status'] === 'cancelled' || $r['updated_status'] === 'cancelled'): ?>
                    <span class="badge bg-danger fs-12 px-3 py-2 me-2">
                        <i class="ti ti-x me-1"></i>Enrolment Cancelled
                    </span>
                    <?php if (@$_SESSION['user_type'] == 1 || @$_SESSION['user_type'] == 2): ?>
                    <a href="enrolment_reactivate.php?id=<?php echo $id; ?>&return_to=view" class="btn btn-success" onclick="return confirm('Reactivate / Reaccept this cancelled enrolment for admission?')">
                        <i class="ti ti-rotate-clockwise me-1"></i>Reactivate / Reaccept Enrolment
                    </a>
                    <?php endif; ?>
                    <?php else: ?>
                    <button type="button" class="btn btn-success" id="completeEnrolBtn">
                        <i class="ti ti-check me-1"></i>Complete Enrolment
                    </button>
                    <?php endif; ?>
                    <?php if ((int)@$_SESSION['user_type'] === 1 && $r['status'] !== 'cancelled' && $r['updated_status'] !== 'cancelled'): ?>
                    <a href="enrolment_cancel.php?id=<?php echo $id; ?>&return_to=view" class="btn btn-outline-danger" onclick="return confirm('Are you sure you want to cancel this enrolment?')">
                        <i class="ti ti-x me-1"></i>Cancel Enrolment
                    </a>
                    <?php endif; ?>
                </div>

                <!-- Raise Query Modal -->
                <div class="modal fade" id="raiseQueryModal" tabindex="-1" aria-labelledby="raiseQueryModalLabel" aria-hidden="true">
                    <div class="modal-dialog modal-dialog-centered">
                        <div class="modal-content">
                            <div class="modal-header">
                                <h5 class="modal-title" id="raiseQueryModalLabel">
                                    <i class="ti ti-message-report me-1 text-warning"></i>Raise Query
                                </h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                            </div>
                            <div class="modal-body">
                                <p class="text-muted small mb-3">
                                    Student: <strong><?php echo val(trim($r['given_name'] . ' ' . $r['surname'])); ?></strong>
                                    &nbsp;|&nbsp; ID: <strong><?php echo val($r['office_student_id']); ?></strong>
                                </p>
                                <div class="mb-3">
                                    <label class="form-label fw-semibold">Subject <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control" id="query_subject" placeholder="e.g. Missing document, USI mismatch…">
                                    <div class="invalid-feedback">Please enter a subject.</div>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label fw-semibold">Message <span class="text-danger">*</span></label>
                                    <textarea class="form-control" id="query_message" rows="4" placeholder="Describe the query in detail…"></textarea>
                                    <div class="invalid-feedback">Please enter a message.</div>
                                </div>
                                <div id="query_feedback" class="d-none"></div>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                                <button type="button" class="btn btn-warning" id="query_submit_btn">
                                    <i class="ti ti-send me-1"></i>Submit Query
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Upload Doc Modal -->
                <div class="modal fade" id="uploadDocModal" tabindex="-1" aria-labelledby="uploadDocModalLabel" aria-hidden="true">
                    <div class="modal-dialog modal-dialog-centered">
                        <div class="modal-content">
                            <div class="modal-header">
                                <h5 class="modal-title" id="uploadDocModalLabel">
                                    <i class="ti ti-upload me-1 text-primary"></i>Upload Doc
                                </h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                            </div>
                            <div class="modal-body">
                                <div id="doc_rows_container">
                                    <div class="doc-upload-row d-flex gap-2 align-items-start mb-2">
                                        <div class="flex-grow-1">
                                            <input type="text" class="form-control form-control-sm doc-name-input mb-1" placeholder="Document name (e.g. Passport)">
                                            <input type="file" class="form-control form-control-sm doc-file-input"
                                                   accept=".pdf,.jpg,.jpeg,.png,.gif,.webp,.doc,.docx,.xls,.xlsx,.ppt,.pptx">
                                        </div>
                                        <button type="button" class="btn btn-sm btn-outline-danger remove-doc-row" title="Remove" style="margin-top:2px;">
                                            <i class="ti ti-trash"></i>
                                        </button>
                                    </div>
                                </div>
                                <button type="button" class="btn btn-sm btn-outline-primary" id="add_doc_row_btn">
                                    <i class="ti ti-plus me-1"></i>Add Another Document
                                </button>
                                <div id="doc_upload_feedback" class="d-none mt-3"></div>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                                <button type="button" class="btn btn-primary" id="doc_upload_submit_btn">
                                    <i class="ti ti-upload me-1"></i>Upload
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

            </div>
        </div>
    </div>
</div>

<div class="rightbar-overlay"></div>
<?php include('includes/footer_includes.php'); ?>
<script>
$(function(){
    $('#query_submit_btn').on('click', function(){
        var subject = $('#query_subject').val().trim();
        var message = $('#query_message').val().trim();
        var $fb     = $('#query_feedback');
        var valid   = true;

        $('#query_subject').removeClass('is-invalid');
        $('#query_message').removeClass('is-invalid');
        $fb.addClass('d-none').removeClass('alert alert-danger alert-success').text('');

        if (!subject) { $('#query_subject').addClass('is-invalid'); valid = false; }
        if (!message) { $('#query_message').addClass('is-invalid'); valid = false; }
        if (!valid) return;

        var $btn = $(this).prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1"></span>Submitting…');

        $.ajax({
            url: 'includes/datacontrol.php',
            method: 'POST',
            data: {
                action:       'raise_enrolment_query',
                enrolment_id: <?php echo $r['id']; ?>,
                subject:      subject,
                message:      message
            },
            dataType: 'json',
            success: function(res){
                if (res.success) {
                    window.location.href = 'enrolment_list.php';
                } else {
                    $fb.removeClass('d-none alert-success').addClass('alert alert-danger').text(res.message || 'Failed to submit query.');
                }
            },
            error: function(){
                $fb.removeClass('d-none alert-success').addClass('alert alert-danger').text('Server error. Please try again.');
            },
            complete: function(){
                $btn.prop('disabled', false).html('<i class="ti ti-send me-1"></i>Submit Query');
            }
        });
    });

    // Clear modal state on close
    $('#raiseQueryModal').on('hidden.bs.modal', function(){
        $('#query_subject, #query_message').val('').removeClass('is-invalid');
        $('#query_feedback').addClass('d-none').text('');
    });

    // Upload Doc — add another name+file row
    $('#add_doc_row_btn').on('click', function(){
        var $row = $('.doc-upload-row').first().clone();
        $row.find('.doc-name-input').val('');
        $row.find('.doc-file-input').val('').removeClass('is-invalid');
        $('#doc_rows_container').append($row);
    });

    // Upload Doc — remove a row (always keep at least one)
    $('#doc_rows_container').on('click', '.remove-doc-row', function(){
        if ($('.doc-upload-row').length > 1) {
            $(this).closest('.doc-upload-row').remove();
        } else {
            $(this).closest('.doc-upload-row').find('.doc-name-input').val('');
            $(this).closest('.doc-upload-row').find('.doc-file-input').val('').removeClass('is-invalid');
        }
    });

    // Upload Doc — submit all rows
    $('#doc_upload_submit_btn').on('click', function(){
        var $fb        = $('#doc_upload_feedback');
        var formData   = new FormData();
        var fileCount  = 0;

        $('.doc-file-input').removeClass('is-invalid');
        $fb.addClass('d-none').removeClass('alert alert-danger alert-success').text('');

        $('.doc-upload-row').each(function(){
            var fileEl = $(this).find('.doc-file-input')[0];
            var name   = $(this).find('.doc-name-input').val().trim();
            if (fileEl.files && fileEl.files.length) {
                formData.append('documents[]', fileEl.files[0]);
                formData.append('doc_names[]', name);
                fileCount++;
            }
        });

        if (!fileCount) {
            $('.doc-file-input').addClass('is-invalid');
            $fb.removeClass('d-none alert-success').addClass('alert alert-danger').text('Please choose at least one file to upload.');
            return;
        }

        formData.append('action', 'upload_enrolment_document');
        formData.append('enrolment_id', <?php echo $r['id']; ?>);

        var $btn = $(this).prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1"></span>Uploading…');

        $.ajax({
            url: 'includes/datacontrol.php',
            method: 'POST',
            data: formData,
            contentType: false,
            processData: false,
            dataType: 'json',
            success: function(res){
                if (res.success) {
                    window.location.reload();
                } else {
                    $fb.removeClass('d-none alert-success').addClass('alert alert-danger').text(res.message || 'Failed to upload document(s).');
                }
            },
            error: function(){
                $fb.removeClass('d-none alert-success').addClass('alert alert-danger').text('Server error. Please try again.');
            },
            complete: function(){
                $btn.prop('disabled', false).html('<i class="ti ti-upload me-1"></i>Upload');
            }
        });
    });

    // Clear upload modal state on close (collapse back to a single empty row)
    $('#uploadDocModal').on('hidden.bs.modal', function(){
        $('#doc_rows_container .doc-upload-row:gt(0)').remove();
        $('#doc_rows_container .doc-name-input').val('');
        $('#doc_rows_container .doc-file-input').val('').removeClass('is-invalid');
        $('#doc_upload_feedback').addClass('d-none').text('');
    });

    // Complete Enrolment
    $('#completeEnrolBtn').on('click', function(){
        if (!confirm('Mark this enrolment as Complete? This cannot be undone.')) return;
        var $btn = $(this).prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1"></span>Processing…');
        $.ajax({
            url: 'includes/datacontrol.php',
            method: 'POST',
            data: { action: 'complete_enrolment', enrolment_id: <?php echo $r['id']; ?> },
            dataType: 'json',
            success: function(res){
                if (res.success) {
                    $btn.closest('.d-flex')
                        .find('#completeEnrolBtn')
                        .replaceWith('<span class="badge bg-success fs-12 px-3 py-2"><i class="ti ti-circle-check me-1"></i>Enrolment Completed</span>');
                } else {
                    alert(res.message || 'Could not complete enrolment.');
                    $btn.prop('disabled', false).html('<i class="ti ti-check me-1"></i>Complete Enrolment');
                }
            },
            error: function(){
                alert('Server error. Please try again.');
                $btn.prop('disabled', false).html('<i class="ti ti-check me-1"></i>Complete Enrolment');
            }
        });
    });
});
</script>
<!-- Signature Lightbox Modal -->
<div class="modal fade" id="sigLightboxModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" style="max-width:90vw;width:auto;">
        <div class="modal-content bg-transparent border-0 shadow-none">
            <div class="modal-body p-0 text-center position-relative">
                <button type="button" class="btn-close btn-close-black position-absolute"
                        data-bs-dismiss="modal"
                        style="top:-10px;right:-10px;background-color:#f2eded;border-radius:50%;padding:8px;z-index:10;"></button>
                <img id="sigLightboxImg" src="" alt="Signature"
                     style="max-width:90vw;max-height:85vh;border-radius:6px;box-shadow:0 8px 32px rgba(0,0,0,.6);">
            </div>
        </div>
    </div>
</div>
<style>
.sig-zoom-thumb:hover { box-shadow: 0 0 0 3px #0d6efd55; }
.photo-thumb:hover { box-shadow: 0 4px 16px rgba(0,0,0,.22); transform: scale(1.04); }
.doc-img-thumb:hover { box-shadow: 0 4px 16px rgba(0,0,0,.22); transform: scale(1.04); }
</style>
<!-- Photo / Document Lightbox Modal -->
<div class="modal fade" id="photoLightboxModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" style="max-width:90vw;width:auto;">
        <div class="modal-content bg-transparent border-0 shadow-none">
            <div class="modal-body p-0 text-center position-relative">
                <button type="button" class="btn-close btn-close-white position-absolute"
                        data-bs-dismiss="modal"
                        style="top:-10px;right:-10px;background-color:#333;border-radius:50%;padding:8px;z-index:10;"></button>
                <div id="photoLightboxTitle" class="text-white fw-semibold mb-2" style="font-size:.95rem;text-shadow:0 1px 4px rgba(0,0,0,.7);"></div>
                <img id="photoLightboxImg" src="" alt="Photo"
                     style="max-width:90vw;max-height:85vh;border-radius:8px;box-shadow:0 8px 32px rgba(0,0,0,.6);">
            </div>
        </div>
    </div>
</div>
<script>
$(function(){
    $(document).on('click', '.sig-zoom-thumb', function(){
        $('#sigLightboxImg').attr('src', $(this).data('src'));
        var modal = new bootstrap.Modal(document.getElementById('sigLightboxModal'));
        modal.show();
    });

    $(document).on('click', '.photo-thumb', function(){
        $('#photoLightboxImg').attr('src', $(this).data('src'));
        var modal = new bootstrap.Modal(document.getElementById('photoLightboxModal'));
        modal.show();
    });

    $(document).on('click', '.doc-img-thumb', function(e){
        e.preventDefault();
        $('#photoLightboxImg').attr('src', $(this).data('src'));
        $('#photoLightboxTitle').text($(this).data('name') || '');
        var modal = new bootstrap.Modal(document.getElementById('photoLightboxModal'));
        modal.show();
    });

    // Clear title when modal closes (so it doesn't show on sig lightbox usage)
    $('#photoLightboxModal').on('hidden.bs.modal', function(){
        $('#photoLightboxTitle').text('');
    });

    <?php if (($r['cred_tansf'] ?? 0) == 1): ?>
    // Auto-show CT/RPL notice if student applied
    $(document).ready(function() {
        var ctModal = new bootstrap.Modal(document.getElementById('ctRplModal'));
        ctModal.show();
    });
    <?php endif; ?>
});
</script>

<!-- CT / RPL Notice Modal -->
<div class="modal fade" id="ctRplModal" tabindex="-1" aria-labelledby="ctRplModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-warning-subtle">
                <h5 class="modal-title" id="ctRplModalLabel">
                    <i class="ti ti-file-certificate me-2 text-warning"></i>Credit Transfer / RPL Application
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="d-flex align-items-start gap-3">
                    <i class="ti ti-alert-circle text-warning fs-3 mt-1"></i>
                    <div>
                        <p class="mb-2 fw-semibold">This student wants to apply for Credit Transfer (CT) / Recognise Prior Learning (RPL).</p>
                        <p class="mb-0 text-muted small">Please ensure the student completes the additional CT/RPL application form with full details before proceeding with enrolment.</p>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-warning" data-bs-dismiss="modal">
                    <i class="ti ti-check me-1"></i>Acknowledged
                </button>
            </div>
        </div>
    </div>
</div>

</body>
</html>
