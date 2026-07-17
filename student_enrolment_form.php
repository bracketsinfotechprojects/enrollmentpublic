<?php
include('includes/dbconnect.php');
if (session_status() === PHP_SESSION_NONE) { session_start(); }

if (!isset($_SESSION['user_id']) || $_SESSION['user_id'] === '') {
    header('Location: student_login.php');
    exit;
}
$ut = @$_SESSION['user_type'];
if ($ut !== 0 && $ut !== 'student') {
    header('Location: dashboard.php');
    exit;
}

$student_user_id = intval($_SESSION['user_id']);

// Pre-fetch student details from enquiry table
$_has_map_addr = (bool) mysqli_fetch_assoc(mysqli_query($connection,
    "SHOW COLUMNS FROM student_enquiry LIKE 'map_address'"));
$_map_addr_col = $_has_map_addr ? ', se.map_address' : '';

$student_info = [];
$infoRes = mysqli_query($connection,
    "SELECT se.st_name, se.st_surname, se.st_email, se.st_phno,
            se.st_street_details, se.st_suburb, se.st_state,
            se.st_post_code, se.st_course, se.st_comments $_map_addr_col,
            cd.st_enquiry_id
     FROM counseling_details cd
     LEFT JOIN student_enquiry se ON se.st_enquiry_id = cd.st_enquiry_id
     WHERE cd.student_user_id = $student_user_id LIMIT 1"
);
if ($infoRes && mysqli_num_rows($infoRes) > 0) {
    $student_info = mysqli_fetch_assoc($infoRes);
}

$_state_map = ['', 'NSW', 'VIC', 'ACT', 'NT', 'WA', 'QLD', 'SA', 'TAS'];
$student_info['st_state_abbr'] = $_state_map[intval($student_info['st_state'] ?? 0)] ?? '';

$_enq_courses = [];
if (!empty($student_info['st_course'])) {
    $decoded = json_decode($student_info['st_course'], true);
    if (is_array($decoded)) $_enq_courses = array_map('strval', $decoded);
}

$enquiry_id_val = $student_info['st_enquiry_id'] ?? '';

// Check already submitted
$already_submitted   = false;
$existing_student_id = '';
$enrolment_completed = false;
if ($enquiry_id_val !== '') {
    $esc_enq = mysqli_real_escape_string($connection, $enquiry_id_val);
    $existing = mysqli_query($connection,
        "SELECT office_student_id, status FROM enrolment_form_new WHERE enquiry_id = '$esc_enq' LIMIT 1"
    );
    if ($existing && mysqli_num_rows($existing) > 0) {
        $existing_row        = mysqli_fetch_assoc($existing);
        $already_submitted   = true;
        $existing_student_id = $existing_row['office_student_id'] ?? '';
        $enrolment_completed = ($existing_row['status'] ?? '') === 'complete';
    }
}

$edit_mode = isset($_GET['edit']) && $_GET['edit'] == '1' && !$enrolment_completed;
$ef = [];
$enrolment_id_edit = 0;

if ($edit_mode) {
    $su_res = mysqli_query($connection, "SELECT email FROM student_users WHERE id = $student_user_id LIMIT 1");
    $st_email_edit = ($su_res && mysqli_num_rows($su_res) > 0) ? mysqli_fetch_assoc($su_res)['email'] : '';
    if ($st_email_edit !== '') {
        $esc_e = mysqli_real_escape_string($connection, $st_email_edit);
        $ef_res = mysqli_query($connection,
            "SELECT * FROM enrolment_form_new WHERE email_address = '$esc_e' ORDER BY id DESC LIMIT 1"
        );
        if ($ef_res && mysqli_num_rows($ef_res) > 0) {
            $ef = mysqli_fetch_assoc($ef_res);
            $enrolment_id_edit = intval($ef['id']);
        }
    }
}

$courses = mysqli_query($connection, "SELECT * FROM courses WHERE course_status != 1");
$current_page = 'student_enrolment_form';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Enrolment Form – National College Australia</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="shortcut icon" href="assets/images/favicon.ico">
    <?php include('includes/app_includes.php'); ?>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/bootstrap-select/1.14.0-beta2/css/bootstrap-select.min.css">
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
        .nca-title { background:#fff; border:2px solid #c00; padding:18px 24px 14px; margin-bottom:0; }
        .nca-title h2 { font-size:2rem; font-weight:900; letter-spacing:1px; color:#000; margin:0; }
        .nca-title .qual-row { display:flex; align-items:center; border:1.5px solid #c00; margin-top:10px; background:#fff; }
        .nca-title .qual-label { background:#c00; color:#fff; font-weight:700; font-size:.82rem; padding:5px 10px; white-space:nowrap; }
        .sec-header { background:#c00; color:#fff; font-weight:700; font-size:.85rem; padding:6px 12px; letter-spacing:.5px; margin:0; }
        .sec-body { border:1.5px solid #c00; border-top:none; padding:14px 16px; background:#fff; margin-bottom:18px; }
        .field-label { font-weight:600; font-size:.8rem; color:#222; }
        .field-note { font-size:.75rem; color:#555; font-style:italic; line-height:1.4; }
        .nca-input { border:none; border-bottom:1.5px solid #333; border-radius:0; padding:3px 4px; font-size:.88rem; width:100%; background:transparent; outline:none; }
        .nca-input:focus { border-bottom-color:#c00; background:#fffaf8; }
        .nca-select { border:1.5px solid #999; border-radius:3px; padding:4px 8px; font-size:.85rem; width:100%; background:#fff; }
        .check-label { font-size:.85rem; font-weight:normal; display:inline-flex; align-items:center; gap:5px; margin-right:14px; cursor:pointer; }
        .check-label input[type=checkbox], .check-label input[type=radio] { width:14px; height:14px; accent-color:#c00; cursor:pointer; }
        .declaration-box { background:#fff8f8; border:1.5px solid #c00; border-radius:4px; padding:14px 16px; margin-bottom:18px; }
        .declaration-box ul li { font-size:.83rem; margin-bottom:5px; line-height:1.6; }
        .sig-input { border:1.5px solid #999; border-radius:4px; padding:10px; font-style:italic; font-size:1rem; width:100%; min-height:60px; }
        .privacy-text { font-size:.8rem; line-height:1.65; color:#333; }
        .privacy-text h6 { font-size:.84rem; font-weight:700; text-decoration:underline; }
        @media print { .no-print { display:none !important; } }
    </style>
</head>
<body data-topbar="colored">
<div class="main-wrapper">
    <?php include('includes/header.php'); ?>
    <?php include('includes/sidebar.php'); ?>

    <div class="page-wrapper">
        <div class="content pb-4">
            <div class="container-fluid">

                <div class="row no-print mb-3">
                    <div class="col-12">
                        <div class="page-title-box d-sm-flex align-items-center justify-content-between">
                            <h4 class="mb-sm-0">NCA Enrolment Form</h4>
                            <ol class="breadcrumb m-0">
                                <li class="breadcrumb-item"><a href="student_docs.php">Dashboard</a></li>
                                <li class="breadcrumb-item active">Enrolment Form</li>
                            </ol>
                        </div>
                    </div>
                </div>

                <?php if ($already_submitted && !$edit_mode): ?>
                <div class="alert alert-success d-flex align-items-center no-print">
                    <i class="ti ti-circle-check fs-4 me-2"></i>
                    <div>
                        You have already submitted your enrolment form.
                        <?php if ($existing_student_id): ?>
                        Your Student ID is: <strong><?php echo htmlspecialchars($existing_student_id); ?></strong>
                        <?php endif; ?>
                        <?php if (!$enrolment_completed): ?>
                        <a href="student_enrolment_form.php?edit=1" class="btn btn-sm btn-outline-primary ms-3">
                            <i class="ti ti-edit me-1"></i>Edit Enrolment
                        </a>
                        <?php else: ?>
                        <span class="badge bg-success ms-3 fs-6"><i class="ti ti-circle-check me-1"></i>Enrolment Completed</span>
                        <?php endif; ?>
                    </div>
                </div>
                <?php else: ?>

                <?php if ($edit_mode): ?>
                <div class="alert alert-info d-flex align-items-center mb-3 no-print">
                    <i class="ti ti-edit fs-4 me-2"></i>
                    <div>You are editing your previously submitted enrolment form. Changes will update your existing record.</div>
                </div>
                <?php endif; ?>

                <div class="nca-form-wrap">
                <form id="student_enrolment_form">
                    <input type="hidden" name="form_source" value="student_portal">
                    <input type="hidden" name="enquiry_id" value="<?php echo htmlspecialchars($enquiry_id_val); ?>">
                    <input type="hidden" name="rto_name" value="National College Australia">
                    <input type="hidden" name="enrolment_id" value="<?php echo $enrolment_id_edit; ?>">
                    <input type="hidden" name="student_user_id" value="<?php echo $student_user_id; ?>">

                <!-- ═══ FORM HEADER ═══ -->
                <div class="nca-title mb-0">
                    <div class="d-flex justify-content-between align-items-start">
                        <h2>ENROLMENT FORM</h2>
                        <img src="assets/images/logo-dark-flat.jpg" alt="NCA" height="52" onerror="this.style.display='none'">
                    </div>
                    <div class="qual-row mt-2">
                        <span class="qual-label">Qualification Code &amp; Title:</span>
                        <select name="courses" id="courses" class="selectpicker form-control" data-live-search="true" title="— Choose A Qualification —" multiple style="border:none;border-radius:0;flex:1;">
                            <?php mysqli_data_seek($courses, 0); while ($c = mysqli_fetch_array($courses)): ?>
                            <option value="<?php echo (int)$c['course_id']; ?>"><?php echo htmlspecialchars($c['course_sname'] . ' – ' . $c['course_name']); ?></option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                    <input type="text" name="qualification_code_title" class="nca-input mt-1" placeholder="Qualification name (auto-filled)" readonly style="font-size:.78rem;color:#555;">
                    <div id="courses_error" class="text-danger mt-1" style="font-size:.78rem;display:none;">Please select at least one qualification.</div>
                    <div class="mt-1" style="font-size:.72rem;color:#666;">National College Australia_RTO:91000 &nbsp;|&nbsp; Enrolment Form_V1.0_August 2025</div>
                </div>

                <!-- ═══ STUDENT DETAILS ═══ -->
                <div class="sec-header mt-3">STUDENT DETAILS:</div>
                <div class="sec-body">
                    <div class="row mb-3">
                        <div class="col-12">
                            <div style="border:1.5px solid #c00;padding:8px 12px;background:#fff8f0;">
                                <span class="field-label" style="color:#c00;">Unique Student Identifier (USI):</span>
                                <span class="field-note"> &nbsp;*USI is a <u>10 Digit</u> unique identification. You must write your name exactly as written in your personal identity document.</span>
                            </div>
                            <input type="text" name="usi_id" class="nca-input mt-2" placeholder="USI (10 characters)" maxlength="10">
                        </div>
                    </div>
                    <div class="row mb-2">
                        <div class="col-md-5 mb-2">
                            <div class="field-label">First Name: <span class="text-danger">*</span></div>
                            <input type="text" name="given_name" class="nca-input" value="<?php echo htmlspecialchars($student_info['st_name'] ?? ''); ?>" required>
                        </div>
                        <div class="col-md-4 mb-2">
                            <div class="field-label">Last Name: <span class="text-danger">*</span></div>
                            <input type="text" name="surname" class="nca-input" value="<?php echo htmlspecialchars($student_info['st_surname'] ?? ''); ?>" required>
                        </div>
                        <div class="col-md-3 mb-2">
                            <div style="border:1.5px solid #666;padding:6px 10px;" id="ageDeclarationBox">
                                <div class="field-label" style="font-size:.75rem;">Age Declaration: <span class="text-danger">*</span></div>
                                <label class="check-label mt-1">
                                    <input type="checkbox" name="age_declaration_18" value="1" id="ageDeclarationCb">
                                    I am at least 18 years of age
                                </label>
                                <div id="ageDeclarationError" style="display:none;color:#c00;font-size:.75rem;margin-top:4px;">
                                    <i class="ti ti-alert-circle me-1"></i>You must confirm you are at least 18 years of age.
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="row mb-2">
                        <div class="col-md-4 mb-2">
                            <div class="field-label">Date of Birth: <span class="text-danger">*</span></div>
                            <input type="date" name="dob" class="nca-input" value="<?php echo !empty($student_info['st_dob']) ? date('Y-m-d', strtotime($student_info['st_dob'])) : ''; ?>" required>
                        </div>
                        <div class="col-md-4 mb-2">
                            <div class="field-label">Gender:</div>
                            <div class="mt-1">
                                <label class="check-label"><input type="radio" name="gender_check" value="1"> Male</label>
                                <label class="check-label"><input type="radio" name="gender_check" value="2"> Female</label>
                                <label class="check-label"><input type="radio" name="gender_check" value="3"> Other</label>
                            </div>
                        </div>
                    </div>

                    <!-- Address -->
                    <div class="field-label mt-2 mb-1" style="font-size:.9rem;text-decoration:underline;">Address Details</div>
                    <div class="row mb-2">
                        <div class="col-12">
                            <div class="field-label mb-1">Search Address <span class="field-note">(auto-fills fields below)</span></div>
                            <div class="position-relative">
                                <div class="input-group">
                                    <span class="input-group-text" style="background:#f0fafa;border-color:#3A9898;"><i class="ti ti-map-pin" style="color:#3A9898;"></i></span>
                                    <input type="text" name="map_address" id="ncaMapSearchInput" class="form-control form-control-sm"
                                           placeholder="Start typing an address…" autocomplete="off"
                                           style="border-color:#3A9898;"
                                           value="<?php echo htmlspecialchars($student_info['map_address'] ?? ''); ?>">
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
                            <input type="text" name="street_details" id="nca_field_street" class="nca-input" value="<?php echo htmlspecialchars($student_info['st_street_details'] ?? ''); ?>">
                        </div>
                        <div class="col-md-2 mb-2">
                            <div class="field-label">Post Code:</div>
                            <input type="text" name="post_code" id="nca_field_postcode" class="nca-input" maxlength="10" value="<?php echo htmlspecialchars($student_info['st_post_code'] ?? ''); ?>">
                        </div>
                        <div class="col-md-3 mb-2 d-flex flex-column justify-content-end">
                            <div class="field-label">Are you able to read, write and understand English?</div>
                            <div class="mt-1">
                                <label class="check-label"><input type="radio" name="english_read_write" value="1"> Yes</label>
                                <label class="check-label"><input type="radio" name="english_read_write" value="2"> No</label>
                            </div>
                        </div>
                    </div>
                    <div class="row mb-2">
                        <div class="col-md-4 mb-2">
                            <div class="field-label">Suburb:</div>
                            <input type="text" name="sub_urb" id="nca_field_suburb" class="nca-input" value="<?php echo htmlspecialchars($student_info['st_suburb'] ?? ''); ?>">
                        </div>
                        <div class="col-md-3 mb-2">
                            <div class="field-label">State:</div>
                            <select name="stu_state" id="nca_field_state" class="nca-select">
                                <option value="">— Select —</option>
                                <?php foreach (['ACT','NSW','NT','QLD','SA','TAS','VIC','WA'] as $_s): ?>
                                <option value="<?php echo $_s; ?>" <?php echo ($student_info['st_state_abbr'] === $_s) ? 'selected' : ''; ?>><?php echo $_s; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="row mb-2">
                        <div class="col-12">
                            <div class="field-label">
                                Postal Address (If Any):
                                <label class="check-label ms-2"><input type="radio" name="postal_same_as_above" value="1" class="postal_same_radio"> Same as Above</label>
                                <label class="check-label"><input type="radio" name="postal_same_as_above" value="0" class="postal_same_radio"> Enter below</label>
                            </div>
                            <div class="postal_address_field mt-2" style="display:none;">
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
                                <textarea name="postal_address" class="nca-input" rows="2"
                                          placeholder="Postal address appears here after search — or type manually"
                                          style="border:1.5px solid #999;resize:vertical;width:100%;"></textarea>
                            </div>
                        </div>
                    </div>

                    <!-- Phone / Email -->
                    <div class="row mb-2 mt-2">
                        <div class="col-md-4 mb-2">
                            <div class="field-label">Mobile Number:</div>
                            <input type="text" name="mobile_num" id="mobile_num" class="nca-input" maxlength="13" value="<?php echo htmlspecialchars(preg_replace('/\D/', '', $student_info['st_phno'] ?? '')); ?>">
                            <div id="mobile_num_error" class="text-danger mt-1" style="font-size:0.8rem;display:none;"></div>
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
                            <div class="field-label">Email Address: <span class="text-danger">*</span></div>
                            <input type="email" name="emailAddress" class="nca-input" value="<?php echo htmlspecialchars($student_info['st_email'] ?? ''); ?>" required>
                        </div>
                    </div>
                    <div class="row mb-2">
                        <div class="col-md-5 mb-2">
                            <div class="field-label">Emergency Contact (Full Name):</div>
                            <input type="text" name="em_full_name" class="nca-input">
                        </div>
                        <div class="col-md-3 mb-2">
                            <div class="field-label">Relationship:</div>
                            <input type="text" name="em_relation" class="nca-input">
                        </div>
                        <div class="col-md-4 mb-2">
                            <div class="field-label">Emergency Mobile:</div>
                            <input type="text" name="em_mobile_num" class="nca-input">
                        </div>
                    </div>

                    <!-- Language & Cultural -->
                    <div class="field-label mt-3 mb-1" style="font-size:.9rem;text-decoration:underline;">Language and Cultural Diversity</div>
                    <div class="row mb-2">
                        <div class="col-md-5 mb-2">
                            <div class="field-label">Country of Birth:</div>
                            <select name="birth_country" class="nca-input">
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
                            <label class="check-label ms-2"><input type="radio" name="lan_spoken" value="2"> No</label>
                            <label class="check-label"><input type="radio" name="lan_spoken" value="1"> Yes</label>
                            <span class="field-label ms-3">Language Spoken (at Home):</span>
                            <input type="text" name="lan_spoken_other" class="nca-input d-inline lan_spoken_other_wrap" style="width:180px;display:none!important;" id="lanSpokenInput">
                        </div>
                    </div>
                    <div class="mb-2">
                        <div class="field-label">Are you Aboriginal and/or Torres Strait Islander?</div>
                        <div class="mt-1">
                            <label class="check-label"><input type="radio" name="origin" value="1"> No</label>
                            <label class="check-label"><input type="radio" name="origin" value="2"> Yes, Aboriginal</label>
                            <label class="check-label"><input type="radio" name="origin" value="3"> Yes, Torres Strait Islander</label>
                        </div>
                    </div>
                </div>

                <!-- ═══ DISABILITY ═══ -->
                <div class="sec-header">Disability:</div>
                <div class="sec-body">
                    <div class="mb-2">
                        <div class="field-label">Do you live with any disability, impairment, or long-term condition that may affect your participation in the course?</div>
                        <div class="mt-1">
                            <label class="check-label"><input type="radio" name="disability" value="1" class="disability_opt"> Yes (if yes, tick relevant)</label>
                            <label class="check-label"><input type="radio" name="disability" value="2" class="disability_opt"> No</label>
                        </div>
                    </div>
                    <div class="disability_types_wrap" style="display:none;">
                        <div class="row g-2 mb-2">
                            <div class="col-6 col-md-3"><label class="check-label"><input type="checkbox" name="st_disability_type[]" value="0"> Hearing/Deaf</label></div>
                            <div class="col-6 col-md-3"><label class="check-label"><input type="checkbox" name="st_disability_type[]" value="1"> Physical</label></div>
                            <div class="col-6 col-md-3"><label class="check-label"><input type="checkbox" name="st_disability_type[]" value="2"> Intellectual</label></div>
                            <div class="col-6 col-md-3"><label class="check-label"><input type="checkbox" name="st_disability_type[]" value="3"> Medical Condition</label></div>
                            <div class="col-6 col-md-3"><label class="check-label"><input type="checkbox" name="st_disability_type[]" value="4"> Mental Illness</label></div>
                            <div class="col-6 col-md-3"><label class="check-label"><input type="checkbox" name="st_disability_type[]" value="5"> Acquired brain impairment</label></div>
                            <div class="col-6 col-md-3"><label class="check-label"><input type="checkbox" name="st_disability_type[]" value="6"> Learning</label></div>
                            <div class="col-6 col-md-3"><label class="check-label"><input type="checkbox" name="st_disability_type[]" value="7"> Vision</label></div>
                            <div class="col-6 col-md-3"><label class="check-label"><input type="checkbox" name="st_disability_type[]" value="8" id="dis_other_chk"> Other:</label></div>
                            <div class="col-md-6 disability_other_wrap" style="display:none;">
                                <input type="text" name="disability_type_other" class="nca-input" placeholder="Please specify">
                            </div>
                        </div>
                    </div>
                </div>

                <!-- ═══ EDUCATION ═══ -->
                <div class="sec-header">Education Details</div>
                <div class="sec-body">
                    <div class="mb-2">
                        <div class="field-label mb-1">What is your highest school level COMPLETED? <span class="field-note">(tick one only)</span> <span class="text-danger">*</span></div>
                        <div class="row g-2">
                            <div class="col-6 col-md-4"><label class="check-label"><input type="radio" name="highest_school" value="1" required> Year 12 or equivalent</label></div>
                            <div class="col-6 col-md-4"><label class="check-label"><input type="radio" name="highest_school" value="2" required> Year 11 or equivalent</label></div>
                            <div class="col-6 col-md-4"><label class="check-label"><input type="radio" name="highest_school" value="3" required> Year 10 or equivalent</label></div>
                            <div class="col-6 col-md-4"><label class="check-label"><input type="radio" name="highest_school" value="4" required> Year 9 or equivalent</label></div>
                            <div class="col-6 col-md-4"><label class="check-label"><input type="radio" name="highest_school" value="5" required> Year 8 or below</label></div>
                            <div class="col-6 col-md-4"><label class="check-label"><input type="radio" name="highest_school" value="6" required> Never attended school</label></div>
                        </div>
                    </div>
                    <div class="row mb-2">
                        <div class="col-md-6 mb-2">
                            <div class="field-label">Are you still enrolled in secondary or senior secondary education? <span class="text-danger">*</span></div>
                            <div class="mt-1">
                                <label class="check-label"><input type="radio" name="sec_school" value="1" required> Yes</label>
                                <label class="check-label"><input type="radio" name="sec_school" value="2" required> No</label>
                            </div>
                        </div>
                        <div class="col-md-4 mb-2">
                            <div class="field-label">In which YEAR did you complete the above school level? <span class="text-danger">*</span></div>
                            <input type="text" name="year_completed_school" class="nca-input" placeholder="e.g. 2018" maxlength="4" required>
                        </div>
                    </div>
                    <div class="mb-2">
                        <div class="field-label mb-1">Mode of Delivery <small class="text-muted">(See Course Outline for delivery mode and available durations)</small> <span class="text-danger">*</span></div>
                        <div>
                            <label class="check-label"><input type="radio" name="mode_delivery" value="Classroom" required> Classroom</label>
                            <label class="check-label"><input type="radio" name="mode_delivery" value="Online" required> Online (Virtual)</label>
                            <label class="check-label"><input type="radio" name="mode_delivery" value="Blended" checked required> Blended</label>
                            <label class="check-label"><input type="radio" name="mode_delivery" value="Workplace" required> Workplace Based</label>
                        </div>
                    </div>
                </div>

                <!-- ═══ PRIOR QUALIFICATIONS ═══ -->
                <div class="sec-header">Have you successfully completed any of the following qualifications? <span style="font-weight:400;font-style:italic;">(Tick most relevant)</span></div>
                <div class="sec-body">
                    <div class="row g-2 mb-3" id="priorQualGroup">
                        <div class="col-12 col-md-6"><label class="check-label"><input type="checkbox" name="qual_cert1" value="1" class="qual-option"> Certificate I</label></div>
                        <div class="col-12 col-md-6"><label class="check-label"><input type="checkbox" name="qual_cert2" value="1" class="qual-option"> Certificate II</label></div>
                        <div class="col-12 col-md-6"><label class="check-label"><input type="checkbox" name="qual_cert3" value="1" class="qual-option"> Certificate III (Trade Cert)</label></div>
                        <div class="col-12 col-md-6"><label class="check-label"><input type="checkbox" name="qual_cert4" value="1" class="qual-option"> Certificate IV (or advanced certificate/technician)</label></div>
                        <div class="col-12 col-md-6"><label class="check-label"><input type="checkbox" name="qual_diploma" value="1" class="qual-option"> Diploma (or associate diploma)</label></div>
                        <div class="col-12 col-md-6"><label class="check-label"><input type="checkbox" name="qual_adv_diploma" value="1" class="qual-option"> Advanced Diploma/Associate Degree</label></div>
                        <div class="col-12 col-md-6"><label class="check-label"><input type="checkbox" name="qual_bachelor" value="1" class="qual-option"> Bachelor's Degree or Higher</label></div>
                        <div class="col-12 col-md-6"><label class="check-label"><input type="checkbox" name="qual_other" value="1" class="qual-option"> Other education (including overseas qualifications not listed above)</label></div>
                        <div class="col-12 col-md-6"><label class="check-label"><input type="checkbox" name="qual_none" value="1" id="qual_none"> <strong>None</strong></label></div>
                    </div>
                    <div class="mb-1">
                        <label class="check-label"><input type="radio" name="qualification_attained" value="Australia"> Attained in Australia</label>
                        <label class="check-label"><input type="radio" name="qualification_attained" value="Equivalent"> Australian Equivalent</label>
                        <label class="check-label"><input type="radio" name="qualification_attained" value="International"> International</label>
                    </div>
                </div>

                <!-- ═══ EMPLOYMENT ═══ -->
                <div class="sec-header">Employment Details</div>
                <div class="sec-body">
                    <div class="mb-2">
                        <div class="field-label mb-1">Employment Status:</div>
                        <div class="row g-1">
                            <div class="col-12 col-md-6"><label class="check-label"><input type="radio" name="emp_status" value="1"> Full-time employee</label></div>
                            <div class="col-12 col-md-6"><label class="check-label"><input type="radio" name="emp_status" value="2"> Part-time employee</label></div>
                            <div class="col-12 col-md-6"><label class="check-label"><input type="radio" name="emp_status" value="3"> Self-employed - not employing others</label></div>
                            <div class="col-12 col-md-6"><label class="check-label"><input type="radio" name="emp_status" value="4"> Self-employed - employing others</label></div>
                            <div class="col-12 col-md-6"><label class="check-label"><input type="radio" name="emp_status" value="5"> Employed - unpaid worker in a family business</label></div>
                            <div class="col-12 col-md-6"><label class="check-label"><input type="radio" name="emp_status" value="6"> Unemployed - seeking full-time work</label></div>
                            <div class="col-12 col-md-6"><label class="check-label"><input type="radio" name="emp_status" value="7"> Unemployed - seeking part-time work</label></div>
                            <div class="col-12 col-md-6"><label class="check-label"><input type="radio" name="emp_status" value="8"> Unemployed - not seeking employment</label></div>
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
                            <div class="col-12 col-md-4"><label class="check-label"><input type="radio" name="study_reason" value="1"> To get a job</label></div>
                            <div class="col-12 col-md-4"><label class="check-label"><input type="radio" name="study_reason" value="2"> To get a better job or promotion</label></div>
                            <div class="col-12 col-md-4"><label class="check-label"><input type="radio" name="study_reason" value="3"> It was a requirement for my job</label></div>
                            <div class="col-12 col-md-4"><label class="check-label"><input type="radio" name="study_reason" value="4"> I wanted extra skills for my job</label></div>
                            <div class="col-12 col-md-4"><label class="check-label"><input type="radio" name="study_reason" value="5"> To start my own business</label></div>
                            <div class="col-12 col-md-4"><label class="check-label"><input type="radio" name="study_reason" value="6"> To get into another course of study</label></div>
                            <div class="col-12 col-md-4"><label class="check-label"><input type="radio" name="study_reason" value="7"> To try for a different career</label></div>
                            <div class="col-12 col-md-4"><label class="check-label"><input type="radio" name="study_reason" value="8"> To develop my existing business</label></div>
                            <div class="col-12 col-md-4"><label class="check-label"><input type="radio" name="study_reason" value="9"> For personal interest or self-development</label></div>
                            <div class="col-12 col-md-4"><label class="check-label"><input type="radio" name="study_reason" value="10"> To get skills for community/voluntary work</label></div>
                            <div class="col-12 col-md-4"><label class="check-label"><input type="radio" name="study_reason" value="11"> Other reasons</label></div>
                        </div>
                        <div class="study_reason_other_wrap mt-2" style="display:none;">
                            <div class="field-label">Please specify:</div>
                            <input type="text" name="study_reason_other" class="nca-input">
                        </div>
                    </div>
                    <div class="mb-0">
                        <div class="field-label">Additional comments / reason description:</div>
                        <textarea name="study_reason_text" class="nca-input mt-1" rows="3" style="border:1.5px solid #999;resize:vertical;"><?php echo htmlspecialchars($student_info['st_comments'] ?? ''); ?></textarea>
                    </div>
                </div>

                <!-- ═══ COURSE ENROLMENT DETAILS ═══ -->
                <div class="sec-header">Course Enrolment Details:</div>
                <div class="sec-body">
                    <div class="mb-2">
                        <div class="field-label d-inline">Do you want to apply for Credit Transfer (CT) / Recognise Prior Learning?</div>
                        <label class="check-label ms-3"><input type="radio" name="cred_tansf" value="1"> Yes</label>
                        <label class="check-label"><input type="radio" name="cred_tansf" value="2" checked> No</label>
                        <div class="field-note">A candidate is required to fill an additional form with details for CT/RPL application.</div>
                    </div>
                </div>

                <!-- ═══ ADDITIONAL INFORMATION ═══ -->
                <div class="sec-header">Additional Information:</div>
                <div class="sec-body">
                    <div class="row mb-2">
                        <div class="col-md-6 mb-2">
                            <div class="field-label">Do you have access to a computer and the internet?</div>
                            <div class="mt-1">
                                <label class="check-label"><input type="radio" name="computer_access" value="1"> Yes</label>
                                <label class="check-label"><input type="radio" name="computer_access" value="2"> No</label>
                            </div>
                        </div>
                        <div class="col-md-6 mb-2">
                            <div class="field-label">What level of computer literacy do you have?</div>
                            <div class="mt-1">
                                <label class="check-label"><input type="radio" name="computer_literacy" value="Excellent"> Excellent</label>
                                <label class="check-label"><input type="radio" name="computer_literacy" value="Good"> Good</label>
                                <label class="check-label"><input type="radio" name="computer_literacy" value="Basic"> Basic</label>
                                <label class="check-label"><input type="radio" name="computer_literacy" value="Poor"> Poor</label>
                            </div>
                        </div>
                    </div>
                    <div class="row mb-2">
                        <div class="col-md-6 mb-2">
                            <div class="field-label">How do you rate your numeracy skills?</div>
                            <div class="mt-1">
                                <label class="check-label"><input type="radio" name="numeracy_skills" value="Excellent"> Excellent</label>
                                <label class="check-label"><input type="radio" name="numeracy_skills" value="Good"> Good</label>
                                <label class="check-label"><input type="radio" name="numeracy_skills" value="Basic"> Basic</label>
                                <label class="check-label"><input type="radio" name="numeracy_skills" value="Poor"> Poor</label>
                            </div>
                        </div>
                        <div class="col-md-6 mb-2">
                            <div class="field-label">Do you require additional support?</div>
                            <div class="d-flex align-items-center gap-3 mt-1">
                                <label class="check-label"><input type="radio" name="additional_support" value="1"> No</label>
                                <label class="check-label"><input type="radio" name="additional_support" value="2"> Yes (please specify:</label>
                                <input type="text" name="additional_support_specify" class="nca-input additional_support_specify_wrap" style="width:200px;display:none;" placeholder="specify…">
                                <span>)</span>
                            </div>
                        </div>
                    </div>
                    <div class="alert alert-warning py-2 mt-1" style="font-size:.8rem;color:#000;">
                        <strong>IMPORTANT NOTE:</strong> NCA, RTO 91000 will provide access to additional support services where required. However, where a student is unable to meet minimum course entry requirements, the college reserves the right to defer/terminate enrolment.
                    </div>
                </div>

                <!-- ═══ UNIQUE STUDENT IDENTIFIER ═══ -->
                <div class="sec-header">UNIQUE STUDENT IDENTIFIER</div>
                <div class="sec-body privacy-text">
                    <p>From 1 January 2015, National College Australia, RTO 91000 can be prevented from issuing you with a nationally recognised VET qualification if you do not have a USI. Apply at <a href="https://www.usi.gov.au/your-usi/create-usi" target="_blank">https://www.usi.gov.au/your-usi/create-usi</a>.</p>
                    <label class="check-label"><input type="checkbox" name="usi_declaration" value="1" required> <strong>&#9746; Yes, I understand and declare</strong></label>
                </div>

                <!-- ═══ PRIVACY NOTICE ═══ -->
                <div class="sec-header">PRIVACY NOTICE</div>
                <div class="sec-body privacy-text">
                    <p>The NCVER will collect, hold, use, and disclose your personal information in accordance with the Privacy Act 1988 (Cth) and the NCVER Act. Your personal information may be used and disclosed by NCVER for purposes that include populating authenticated VET transcripts, administration of VET, and facilitation of statistics and research relating to education.</p>
                    <h6>Why we collect your personal information:</h6>
                    <p>As a registered training organization (RTO), we collect your personal information so we can process and manage your enrolment in a vocational education and training (VET) course with us.</p>
                    <h6>How we disclose your personal information:</h6>
                    <p>We are required by law to disclose your information to the National VET Data Collection kept by NCVER. See the <a href="https://www.ncver.edu.au/privacy" target="_blank">NCVER Privacy Policy</a>.</p>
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
                        <li>By signing this enrolment application, I agree to allow National College Australia to collect Language, Literacy, Numeracy test, progression, assessment status, and other course information on a periodic basis.</li>
                        <li>Give my consent to National College Australia to release my name, date of birth, contact details and statistical information, including my USI, to the relevant Federal government bodies.</li>
                        <li>Agree to participate in all mandatory course requirements satisfactorily which include assessments, work placement, practical workshops and be deemed competent before release of a final certificate.</li>
                        <li>May receive a student survey which may be run by a government department or an NCVER employee, agent, or third-party contractor.</li>
                        <li>Confirm all the details provided in this form are true and are presented with the intention of attaining a qualification in accordance with the law, Privacy and NCVER ACT.</li>
                        <li>Assure that I have been informed about the training, assessment and support services to be provided and on my rights and obligations as a student at National College Australia.</li>
                    </ul>
                    <div class="row mt-3">
                        <div class="col-md-6 mb-3">
                            <div class="field-label">Full Name of the Candidate: <span class="text-danger">*</span></div>
                            <input type="text" name="candidate_full_name" class="nca-input" value="<?php echo htmlspecialchars(trim(($student_info['st_name'] ?? '') . ' ' . ($student_info['st_surname'] ?? ''))); ?>" required>
                        </div>
                        <div class="col-md-3 mb-3">
                            <div class="field-label">Date:</div>
                            <input type="date" name="candidate_date" class="nca-input" value="<?php echo date('Y-m-d'); ?>" required>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <div class="field-label">Signature of the Candidate: <span class="field-note">(Type full name as signature)</span></div>
                            <input type="text" name="candidate_signature" class="sig-input" placeholder="Type your full name as signature" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Signature Image <span class="text-danger">*</span></label>
                            <?php if ($edit_mode && !empty($ef['signature_image'])): ?>
                            <div class="mb-2">
                                <small class="text-muted d-block mb-1">Current signature:</small>
                                <img src="uploads/<?php echo htmlspecialchars($ef['signature_image']); ?>"
                                     alt="Signature"
                                     class="img-thumbnail"
                                     style="max-height:80px;"
                                     onerror="this.style.display='none'">
                            </div>
                            <input type="file" class="form-control" id="signature_image" name="signature_image" accept="image/jpeg,image/png,image/gif">
                            <small class="text-muted">Upload a new image to replace the existing one.</small>
                            <?php else: ?>
                            <input type="file" class="form-control" id="signature_image" name="signature_image" accept="image/jpeg,image/png,image/gif" required>
                            <?php endif; ?>
                            <div id="sig_img_error" class="text-danger mt-1" style="font-size:0.82rem;display:none;"></div>
                            <small class="text-muted d-block mt-1">
                                Accepted: JPG, PNG, GIF &nbsp;|&nbsp; Max size: 500 KB &nbsp;|&nbsp; Dimensions: 300–800 px wide, 100–300 px tall
                            </small>
                        </div>
                    </div>
                </div>

                <!-- DOCUMENT UPLOAD -->
                <div class="card mb-3">
                    <div class="card-body">
                        <div class="d-flex align-items-center justify-content-between mb-2">
                            <label class="form-label mb-0 fw-semibold">Document Upload</label>
                            <button type="button" class="btn btn-sm btn-outline-primary" id="add_doc_btn">
                                <i class="ti ti-plus me-1"></i>Add Document
                            </button>
                        </div>
                        <?php
                        $existing_photos = [];
                        if ($edit_mode && !empty($ef['photo_paths'])) {
                            $decoded = json_decode($ef['photo_paths'], true);
                            if (is_array($decoded)) $existing_photos = $decoded;
                        }
                        ?>
                        <input type="hidden" id="kept_docs" name="kept_docs" value="<?php echo htmlspecialchars(json_encode($existing_photos)); ?>">
                        <?php if (!empty($existing_photos)): ?>
                        <div class="mb-3" id="existing_docs_wrap">
                            <small class="text-muted d-block mb-1">Previously uploaded documents:</small>
                            <div class="d-flex flex-wrap gap-2" id="existing_photos_preview">
                                <?php foreach ($existing_photos as $idx => $photo):
                                    $doc_label = is_array($photo)
                                        ? ($photo['name'] ?? basename($photo['file'] ?? ''))
                                        : basename($photo);
                                    $doc_file = is_array($photo) ? ($photo['file'] ?? $photo) : $photo;
                                ?>
                                <div class="d-flex align-items-center gap-2 border rounded px-2 py-1 existing-doc-item" data-idx="<?php echo $idx; ?>" style="font-size:.82rem;max-width:280px;">
                                    <i class="ti ti-file text-primary flex-shrink-0"></i>
                                    <a href="uploads/<?php echo htmlspecialchars($doc_file); ?>" target="_blank" class="text-truncate text-decoration-none flex-grow-1">
                                        <?php echo htmlspecialchars($doc_label); ?>
                                    </a>
                                    <button type="button" class="btn btn-link btn-sm text-danger p-0 ms-1 remove-existing-doc" title="Remove" style="line-height:1;">
                                        <i class="ti ti-x" style="font-size:.9rem;"></i>
                                    </button>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <?php endif; ?>
                        <div id="doc_upload_list"></div>
                        <small class="text-muted">Accepted: PDF, Word, Excel, PowerPoint, images</small>
                    </div>
                </div>

                <!-- Submit -->
                <div class="d-flex gap-3 justify-content-end mt-3 mb-4 no-print">
                    <span id="submit_status" class="align-self-center"></span>
                    <button type="submit" class="btn btn-danger btn-lg px-5" id="enrolment_submit_btn">
                        <i class="ti ti-send me-2"></i><?php echo $edit_mode ? 'Update Enrolment' : 'Submit Enrolment'; ?>
                    </button>
                </div>

                </form>
                </div><!-- .nca-form-wrap -->

                <?php endif; ?>

            </div>
        </div>
    </div>
</div>

<div class="rightbar-overlay"></div>

<!-- Map Modal -->
<div class="modal fade" id="nca-map-modal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header" style="background:#3A9898;color:#fff;">
                <h5 class="modal-title"><i class="ti ti-map-pin me-2"></i>Select Address from Map</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-2 position-relative">
                    <div class="input-group">
                        <input type="text" id="nca-map-search-input" class="form-control" placeholder="Search address (e.g. 118 King William St, Adelaide)">
                        <button class="btn btn-primary" type="button" onclick="ncaSearchOnMap()"><i class="ti ti-search"></i></button>
                    </div>
                    <ul id="nca-map-search-results" class="list-unstyled mb-0" style="display:none;"></ul>
                </div>
                <div id="nca-map-container"></div>
                <div class="mt-2"><small class="text-muted">Click on the map or search to place the pin. You can drag the pin to the exact location.</small></div>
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
<script src="https://cdnjs.cloudflare.com/ajax/libs/bootstrap-select/1.14.0-beta2/js/bootstrap-select.min.js"></script>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
var isEditMode = <?php echo $edit_mode ? 'true' : 'false'; ?>;
<?php if ($edit_mode && !empty($ef)): ?>
var existingData = <?php echo json_encode($ef); ?>;
<?php else: ?>
var existingData = {};
<?php endif; ?>

$(function(){
    // Mobile number — digits only, max 13
    $('#mobile_num').on('input', function() {
        var cursor = this.selectionStart;
        var digits = this.value.replace(/\D/g, '').slice(0, 13);
        this.value = digits;
        var pos = Math.min(cursor, digits.length);
        this.setSelectionRange(pos, pos);
        $('#mobile_num_error').hide().text('');
    });

    // Course selectpicker
    $('.selectpicker').selectpicker('refresh');

    function syncQualTitle() {
        var selected = $('#courses').find('option:selected').map(function(){ return $(this).text(); }).get();
        $('input[name="qualification_code_title"]').val(selected.join(', '));
    }
    $('#courses').on('changed.bs.select', syncQualTitle);

    <?php if (!$edit_mode && !empty($_enq_courses)): ?>
    $('#courses').selectpicker('val', <?php echo json_encode($_enq_courses); ?>);
    <?php endif; ?>
    syncQualTitle();

    // Edit mode: pre-fill all fields
    <?php if ($edit_mode && !empty($ef)): ?>
    $.each(existingData, function(key, val){
        if (val === null || val === '') return;
        var $el = $('[name="' + key + '"]');
        if ($el.is('input[type="text"], input[type="date"], input[type="email"], input[type="number"], textarea')) {
            $el.val(val);
        } else if ($el.is('select:not(.selectpicker)')) {
            $el.val(val);
        }
    });
    $('input[type="radio"]').each(function(){
        var key = $(this).attr('name');
        if (existingData[key] !== undefined && $(this).val() == existingData[key]) $(this).prop('checked', true);
    });
    $('input[type="checkbox"]:not([name$="[]"])').each(function(){
        var key = $(this).attr('name');
        if (existingData[key] !== undefined) $(this).prop('checked', parseInt(existingData[key]) === 1);
    });
    if (existingData.st_disability_type) {
        var disTypes = String(existingData.st_disability_type).split(',');
        $('input[name="st_disability_type[]"]').each(function(){
            if (disTypes.indexOf($(this).val()) !== -1) $(this).prop('checked', true);
        });
    }
    try {
        var cArr = existingData.courses ? (typeof existingData.courses === 'string' ? JSON.parse(existingData.courses) : existingData.courses) : [];
        if (cArr.length) { $('#courses').selectpicker('val', cArr.map(String)); syncQualTitle(); }
    } catch(e) {}
    if (existingData.postal_same_as_above == 0) $('.postal_address_field').show();
    if (existingData.lan_spoken == 1) { $('#lanSpokenInput').show().css('display','inline-block'); }
    if (existingData.disability == 1) $('.disability_types_wrap').show();
    if (existingData.disability_type_other) { $('#dis_other_chk').prop('checked', true); $('.disability_other_wrap').show(); }
    if (existingData.study_reason == 11) $('.study_reason_other_wrap').show();
    if (existingData.additional_support == 2) { $('.additional_support_specify_wrap').show().css('display','inline-block'); }
    if ($('#qual_none').is(':checked')) { $('.qual-option').prop('checked', false).prop('disabled', true); }
    <?php endif; ?>

    // Conditional show/hide
    $('.postal_same_radio').on('change', function(){
        $('.postal_address_field').toggle($(this).val() === '0');
    });
    $('input[name="lan_spoken"]').on('change', function(){
        var show = $(this).val() === '1';
        $('#lanSpokenInput').css('display', show ? 'inline-block' : 'none');
    });
    $('.disability_opt').on('change', function(){
        $('.disability_types_wrap').toggle($(this).val() === '1');
    });
    $('#dis_other_chk').on('change', function(){
        $('.disability_other_wrap').toggle(this.checked);
    });
    $('input[name="study_reason"]').on('change', function(){
        $('.study_reason_other_wrap').toggle($(this).val() === '11');
    });
    $('input[name="additional_support"]').on('change', function(){
        $('.additional_support_specify_wrap').css('display', $(this).val() === '2' ? 'inline-block' : 'none');
    });

    // Qual "None" mutual exclusion
    $('#qual_none').on('change', function(){
        if ($(this).is(':checked')) $('.qual-option').prop('checked', false).prop('disabled', true);
        else $('.qual-option').prop('disabled', false);
    });
    $('.qual-option').on('change', function(){
        if ($(this).is(':checked')) $('#qual_none').prop('checked', false);
    });

    // Age Declaration required
    $('#student_enrolment_form').on('submit', function(e){
        var cb  = document.getElementById('ageDeclarationCb');
        var err = document.getElementById('ageDeclarationError');
        var box = document.getElementById('ageDeclarationBox');
        if (!cb.checked) {
            e.stopImmediatePropagation();
            err.style.display = 'block';
            box.style.borderColor = '#c00';
            cb.scrollIntoView({ behavior: 'smooth', block: 'center' });
            return false;
        }
    });
    document.getElementById('ageDeclarationCb').addEventListener('change', function(){
        if (this.checked) {
            document.getElementById('ageDeclarationError').style.display = 'none';
            document.getElementById('ageDeclarationBox').style.borderColor = '#666';
        }
    });

    // DOB → auto-check/uncheck Age Declaration
    function applyAgeDeclFromDob(dobVal) {
        var cb  = document.getElementById('ageDeclarationCb');
        var err = document.getElementById('ageDeclarationError');
        var box = document.getElementById('ageDeclarationBox');
        if (!dobVal) return;
        var dob   = new Date(dobVal);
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
    $('input[name="dob"]').on('change', function() {
        applyAgeDeclFromDob(this.value);
    });
    // Also run on page load if DOB already has a value (edit mode)
    var _dobInit = $('input[name="dob"]').val();
    if (_dobInit) applyAgeDeclFromDob(_dobInit);

    // Signature image validation
    function validateSignatureImage(file) {
        return new Promise(function(resolve, reject) {
            if (!file) { resolve(); return; }
            var allowed = ['image/jpeg','image/png','image/gif'];
            if (allowed.indexOf(file.type) === -1) { reject('Signature image must be JPG, PNG, or GIF.'); return; }
            if (file.size > 500*1024) { reject('Signature image must be 500 KB or smaller.'); return; }
            var url = URL.createObjectURL(file);
            var img = new Image();
            img.onload = function(){
                URL.revokeObjectURL(url);
                if (img.width < 300 || img.width > 800) { reject('Width must be 300–800 px (current: ' + img.width + ' px).'); return; }
                if (img.height < 100 || img.height > 300) { reject('Height must be 100–300 px (current: ' + img.height + ' px).'); return; }
                resolve();
            };
            img.onerror = function(){ URL.revokeObjectURL(url); reject('Could not read signature image.'); };
            img.src = url;
        });
    }

    // Form submit via AJAX
    $('#student_enrolment_form').on('submit', function(e){
        e.preventDefault();
        var $form   = $(this);
        var $btn    = $('#enrolment_submit_btn');
        var $status = $('#submit_status');
        var $sigErr = $('#sig_img_error');
        $sigErr.hide().text('');
        $status.text('').removeClass('text-danger text-success');

        var selectedCourses = $('#courses').val();
        if (!selectedCourses || selectedCourses.length === 0) {
            $('#courses_error').show();
            document.getElementById('courses').scrollIntoView({ behavior: 'smooth', block: 'center' });
            return;
        }
        $('#courses_error').hide();

        // Mobile number validation
        var mobileVal  = $('#mobile_num').val().trim();
        var $mobileErr = $('#mobile_num_error');
        $mobileErr.hide().text('');
        if (mobileVal !== '' && mobileVal.replace(/\D/g, '').length > 13) {
            $mobileErr.text('Mobile number must not exceed 13 digits.').show();
            document.getElementById('mobile_num').scrollIntoView({ behavior: 'smooth', block: 'center' });
            return;
        }

        var sigFile = $('#signature_image')[0].files[0];
        $btn.prop('disabled', true).html('<i class="ti ti-loader me-1"></i>Submitting…');

        validateSignatureImage(sigFile).then(function(){
            var formData = new FormData($form[0]);
            formData.append('formName', isEditMode ? 'update_enrolment_form_new' : 'save_enrolment_form_new');

            var details = {};
            $form.find('input, select, textarea').each(function(){
                var $el = $(this), name = $el.attr('name');
                if (!name || name === 'signature_image') return;
                if ($el.attr('type') === 'file') return;
                if ($el.attr('type') === 'radio') {
                    if ($el.is(':checked')) details[name] = $el.val();
                } else if ($el.attr('type') === 'checkbox') {
                    if (name.indexOf('[]') !== -1) {
                        var base = name.replace('[]','');
                        if (!details[base]) details[base] = [];
                        if ($el.is(':checked')) details[base].push($el.val());
                    } else {
                        details[name] = $el.is(':checked') ? 1 : 0;
                    }
                } else {
                    details[name] = $el.val();
                }
            });
            details.courses = $('#courses').val() || [];
            formData.append('details', JSON.stringify(details));

            var docNames = [];
            $('#doc_upload_list .doc-slot').each(function(){
                var $slot = $(this);
                var docName = $slot.find('[data-doc-name]').val().trim();
                var fileInput = $slot.find('input[type="file"]')[0];
                if (fileInput && fileInput.files[0]) {
                    formData.append('image[]', fileInput.files[0]);
                    docNames.push(docName || fileInput.files[0].name);
                }
            });
            formData.append('doc_names', JSON.stringify(docNames));
            if (sigFile) formData.append('signature_image', sigFile);

            $.ajax({
                url: 'includes/datacontrol',
                type: 'POST',
                data: formData,
                processData: false,
                contentType: false,
                success: function(res){
                    try {
                        var data = typeof res === 'string' ? JSON.parse(res) : res;
                        if (data.success) {
                            window.location.href = isEditMode ? 'student_queries.php' : 'enrolment_status.php';
                        } else {
                            $status.text(data.message || 'Error saving enrolment.').addClass('text-danger');
                            $btn.prop('disabled', false).html('<i class="ti ti-send me-2"></i>' + (isEditMode ? 'Update Enrolment' : 'Submit Enrolment'));
                        }
                    } catch(err) {
                        $status.text(isEditMode ? 'Updated.' : 'Submitted.').addClass('text-success');
                        $btn.prop('disabled', false).html('<i class="ti ti-send me-2"></i>' + (isEditMode ? 'Update Enrolment' : 'Submit Enrolment'));
                    }
                },
                error: function(xhr){
                    $status.text('Error: ' + (xhr.responseText || 'Request failed.')).addClass('text-danger');
                    $btn.prop('disabled', false).html('<i class="ti ti-send me-2"></i>' + (isEditMode ? 'Update Enrolment' : 'Submit Enrolment'));
                }
            });
        }).catch(function(errMsg){
            $sigErr.text(errMsg).show();
            document.getElementById('signature_image').scrollIntoView({ behavior: 'smooth', block: 'center' });
            $btn.prop('disabled', false).html('<i class="ti ti-send me-2"></i>' + (isEditMode ? 'Update Enrolment' : 'Submit Enrolment'));
        });
    });

    // Document upload slots
    var docSlotCount = 0;
    function addDocSlot(){
        docSlotCount++;
        var id = 'doc_slot_' + docSlotCount;
        $('#doc_upload_list').append(
            '<div class="d-flex align-items-center gap-2 mb-2 doc-slot" id="' + id + '">' +
                '<div class="flex-grow-1">' +
                    '<input type="text" class="form-control form-control-sm mb-1" data-doc-name="true" placeholder="Document name (e.g. Passport, ID Proof…)">' +
                    '<input type="file" class="form-control form-control-sm" accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.jpg,.jpeg,.png,.gif,.webp">' +
                '</div>' +
                '<button type="button" class="btn btn-sm btn-outline-danger align-self-start mt-1" onclick="$(\'#' + id + '\').remove()" title="Remove"><i class="ti ti-x"></i></button>' +
            '</div>'
        );
    }
    $('#add_doc_btn').on('click', addDocSlot);

    // Remove existing doc — update hidden kept_docs JSON
    $(document).on('click', '.remove-existing-doc', function(){
        var $item = $(this).closest('.existing-doc-item');
        var idx   = parseInt($item.data('idx'), 10);
        var kept  = JSON.parse($('#kept_docs').val() || '[]');
        kept.splice(idx, 1);
        // Re-index data-idx on remaining items
        $('#existing_photos_preview .existing-doc-item').each(function(i){
            $(this).data('idx', i);
            $(this).attr('data-idx', i);
        });
        $('#kept_docs').val(JSON.stringify(kept));
        $item.remove();
        if ($('#existing_photos_preview .existing-doc-item').length === 0) {
            $('#existing_docs_wrap').hide();
        }
    });
});

// ── Map logic ──────────────────────────────────────────────────────────────
var _ncaMap = null, _ncaMarker = null, _ncaSelectedAddr = null, _postalMapMode = false;

function ncaOpenMap() {
    var modal = new bootstrap.Modal(document.getElementById('nca-map-modal'));
    modal.show();
    document.getElementById('nca-map-modal').addEventListener('shown.bs.modal', function(){
        if (!_ncaMap) {
            _ncaMap = L.map('nca-map-container').setView([-34.9285, 138.6007], 13);
            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>'
            }).addTo(_ncaMap);
            _ncaMap.on('click', function(e){ ncaPlacePin(e.latlng.lat, e.latlng.lng); });
        } else {
            _ncaMap.invalidateSize();
        }
    }, { once: true });
}

function ncaPlacePin(lat, lng) {
    if (_ncaMarker) _ncaMap.removeLayer(_ncaMarker);
    _ncaMarker = L.marker([lat, lng], { draggable: true }).addTo(_ncaMap);
    _ncaMarker.on('dragend', function(e){ var p = e.target.getLatLng(); ncaReverseGeocode(p.lat, p.lng); });
    ncaReverseGeocode(lat, lng);
}

function ncaReverseGeocode(lat, lng) {
    document.getElementById('nca-addr-preview').textContent = 'Looking up address…';
    document.getElementById('nca-btn-use-addr').disabled = true;
    fetch('https://nominatim.openstreetmap.org/reverse?format=json&lat=' + lat + '&lon=' + lng + '&addressdetails=1', { headers: { 'Accept-Language': 'en' } })
    .then(function(r){ return r.json(); })
    .then(function(data){
        _ncaSelectedAddr = ncaParseNominatim(data);
        document.getElementById('nca-addr-preview').textContent = data.display_name || 'Address found.';
        document.getElementById('nca-btn-use-addr').disabled = false;
    })
    .catch(function(){ document.getElementById('nca-addr-preview').textContent = 'Could not look up address.'; });
}

function ncaParseNominatim(data) {
    var a = data.address || {};
    var stateMap = { 'new south wales':'NSW','victoria':'VIC','queensland':'QLD','western australia':'WA','south australia':'SA','tasmania':'TAS','australian capital territory':'ACT','northern territory':'NT' };
    var street  = ((a.house_number||'') + ' ' + (a.road||a.pedestrian||a.path||'')).trim();
    var suburb  = a.suburb||a.town||a.village||a.city_district||a.city||'';
    var postcode = a.postcode||'';
    var state   = stateMap[(a.state||'').toLowerCase()]||(a.state||'');
    return { street: street, suburb: suburb, postcode: postcode, state: state, full: data.display_name };
}

function ncaFillAddressFields(addr) {
    document.getElementById('nca_field_street').value   = addr.street  || '';
    document.getElementById('nca_field_suburb').value   = addr.suburb  || '';
    document.getElementById('nca_field_postcode').value = addr.postcode || '';
    var sel = document.getElementById('nca_field_state');
    for (var i = 0; i < sel.options.length; i++) {
        if (sel.options[i].value === addr.state) { sel.selectedIndex = i; break; }
    }
}

function ncaSearchInline() {
    var q = document.getElementById('ncaMapSearchInput').value.trim();
    if (!q) return;
    var ul = document.getElementById('nca-map-inline-results');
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
            li.onmouseover = function(){ this.style.background='#f8f9fa'; };
            li.onmouseout  = function(){ this.style.background=''; };
            li.onclick = function(){
                ul.style.display = 'none';
                document.getElementById('ncaMapSearchInput').value = item.display_name;
                ncaFillAddressFields(ncaParseNominatim(item));
            };
            ul.appendChild(li);
        });
    })
    .catch(function(){ ul.innerHTML = '<li style="padding:8px 12px;color:red;">Search failed.</li>'; });
}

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
                document.querySelector('textarea[name="postal_address"]').value = item.display_name;
            };
            ul.appendChild(li);
        });
    })
    .catch(function(){ ul.innerHTML = '<li style="padding:8px 12px;color:red;">Search failed.</li>'; });
}

function ncaSearchOnMap() {
    var q = document.getElementById('nca-map-search-input').value.trim();
    if (!q) return;
    var ul = document.getElementById('nca-map-search-results');
    ul.innerHTML = '<li>Searching…</li>';
    ul.style.display = 'block';
    fetch('https://nominatim.openstreetmap.org/search?format=json&q=' + encodeURIComponent(q) + '&addressdetails=1&countrycodes=au&limit=6', { headers: { 'Accept-Language': 'en' } })
    .then(function(r){ return r.json(); })
    .then(function(results){
        ul.innerHTML = '';
        if (!results.length) { ul.innerHTML = '<li class="text-muted" style="padding:8px 12px;">No results found.</li>'; return; }
        results.forEach(function(item){
            var li = document.createElement('li');
            li.textContent = item.display_name;
            li.onclick = function(){
                ul.style.display = 'none';
                document.getElementById('nca-map-search-input').value = item.display_name;
                _ncaMap.setView([parseFloat(item.lat), parseFloat(item.lon)], 16);
                ncaPlacePin(parseFloat(item.lat), parseFloat(item.lon));
            };
            ul.appendChild(li);
        });
    })
    .catch(function(){ ul.innerHTML = '<li class="text-danger" style="padding:8px 12px;">Search failed.</li>'; });
}

function ncaOpenPostalMap() {
    _postalMapMode = true;
    var modal = new bootstrap.Modal(document.getElementById('nca-map-modal'));
    modal.show();
    document.getElementById('nca-map-modal').addEventListener('shown.bs.modal', function(){
        if (!_ncaMap) {
            _ncaMap = L.map('nca-map-container').setView([-34.9285, 138.6007], 13);
            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>'
            }).addTo(_ncaMap);
            _ncaMap.on('click', function(e){ ncaPlacePin(e.latlng.lat, e.latlng.lng); });
        } else {
            _ncaMap.invalidateSize();
        }
    }, { once: true });
    document.getElementById('nca-map-modal').addEventListener('hidden.bs.modal', function(){
        _postalMapMode = false;
    }, { once: true });
}

function ncaUseAddress() {
    if (!_ncaSelectedAddr) return;
    if (_postalMapMode) {
        var postalField = document.querySelector('textarea[name="postal_address"]');
        if (postalField) postalField.value = _ncaSelectedAddr.full || '';
        var postalSearch = document.getElementById('postalMapSearchInput');
        if (postalSearch) postalSearch.value = _ncaSelectedAddr.full || '';
    } else {
        document.getElementById('ncaMapSearchInput').value = _ncaSelectedAddr.full || '';
        ncaFillAddressFields(_ncaSelectedAddr);
    }
    bootstrap.Modal.getInstance(document.getElementById('nca-map-modal')).hide();
}

document.getElementById('nca-map-search-input').addEventListener('keydown', function(e){ if (e.key === 'Enter') { e.preventDefault(); ncaSearchOnMap(); } });
document.getElementById('ncaMapSearchInput').addEventListener('keydown', function(e){ if (e.key === 'Enter') { e.preventDefault(); ncaSearchInline(); } });
document.getElementById('postalMapSearchInput').addEventListener('keydown', function(e){ if (e.key === 'Enter') { e.preventDefault(); postalSearchInline(); } });
document.addEventListener('click', function(e){
    var ul = document.getElementById('nca-map-inline-results');
    if (ul && !ul.contains(e.target) && e.target.id !== 'ncaMapSearchInput') ul.style.display = 'none';
    var ul2 = document.getElementById('nca-map-search-results');
    if (ul2 && !ul2.contains(e.target) && e.target.id !== 'nca-map-search-input') ul2.style.display = 'none';
    var ul3 = document.getElementById('postal-map-inline-results');
    if (ul3 && !ul3.contains(e.target) && e.target.id !== 'postalMapSearchInput') ul3.style.display = 'none';
});
</script>
</body>
</html>
