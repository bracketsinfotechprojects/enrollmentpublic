<?php
/**
 * Student-only enquiry page. Same form fields as admin student_enquiry.php
 * but no counselling/follow-up. Clean URL: student_enquiry_form.php or student_enquiry_form.php?eq=xxx
 */
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['user_id'] === '') {
    header('Location: student_login.php');
    exit;
}
// Students only from student_users (user_type = 'student'). user_type=0 is staff, not students.
if (@$_SESSION['user_type'] !== 'student') {
    header('Location: dashboard.php');
    exit;
}
include('includes/dbconnect.php');

$student_user_id = (int)$_SESSION['user_id'];

// Fetch student details from student_users table (always — email may not be in session)
$student_details = array('full_name' => '', 'l_name' => '', 'email' => '', 'phone' => '');
if ($student_user_id > 0) {
    $student_query = mysqli_query($connection, "SELECT full_name, l_name, email, phone FROM student_users WHERE id=$student_user_id AND status=1 LIMIT 1");
    if ($student_query && mysqli_num_rows($student_query) > 0) {
        $student_details = mysqli_fetch_assoc($student_query);
    }
}
$student_email = !empty($student_details['email']) ? $student_details['email'] : (!empty($_SESSION['student_email']) ? $_SESSION['student_email'] : '');

$eq_from_get = isset($_GET['eq']) ? (int)base64_decode($_GET['eq']) : 0;
$existing_st_id = null;

// Primary lookup by student_user_id; fallback to email for older records saved before student_user_id was stored
$_lookup_parts = ["st_enquiry_status != 1"];
if ($student_user_id > 0) {
    $_lookup_parts[] = "student_user_id = $student_user_id";
}
if ($student_email !== '') {
    $esc = mysqli_real_escape_string($connection, $student_email);
    $_lookup_parts[] = "st_email = '$esc'";
}
if (count($_lookup_parts) > 1) {
    $where_clause = $_lookup_parts[0] . " AND (" . implode(" OR ", array_slice($_lookup_parts, 1)) . ")";
    $q = mysqli_query($connection, "SELECT st_id FROM student_enquiry WHERE $where_clause ORDER BY st_id DESC LIMIT 1");
    if ($q && mysqli_num_rows($q) > 0) {
        $existing_st_id = (int)mysqli_fetch_assoc($q)['st_id'];
    }
}
// Enquiry to load: from ?eq=, or from session (set at login), or existing_st_id
$st_id_to_load = $eq_from_get > 0 ? $eq_from_get : (isset($_SESSION['student_eq_id']) && (int)$_SESSION['student_eq_id'] > 0 ? (int)$_SESSION['student_eq_id'] : 0);
if ($st_id_to_load <= 0 && $existing_st_id > 0) {
    $st_id_to_load = $existing_st_id;
}
$eqId = 0;
$queryRes = array();
$form_id = 0;
$rpl_array = ['rpl_exp'=>'','exp_in'=>'','exp_docs'=>'','exp_prev'=>'','exp_name'=>'','exp_years'=>'','exp_prev_name'=>''];
$short_grp = ['short_grp_org_name'=>'','short_grp_org_type'=>'','short_grp_campus'=>'','short_grp_date'=>'','short_grp_num_std'=>'','short_grp_ind_exp'=>'','short_grp_con_type'=>'','short_grp_con_num'=>'','short_grp_con_name'=>'','short_grp_con_email'=>'','short_grp_before'=>''];
$slot_book = ['slot_book_time'=>'','slot_book_purpose'=>'','slot_book_date'=>'','slot_book_by'=>'','slot_book_link'=>''];
$reg_grp = '';
$rpl_status = $short_grp_status = $reg_grp_status = $slot_book_status = 0;

if ($st_id_to_load > 0) {
    $queryRes = mysqli_fetch_array(mysqli_query($connection, "SELECT * FROM student_enquiry WHERE st_enquiry_status!=1 AND st_id=$st_id_to_load"));
    if (!$queryRes) {
        unset($_SESSION['student_eq_id']);
        header('Location: student_enquiry_form.php');
        exit;
    }
    $own = (int)($queryRes['student_user_id']??0) === $student_user_id || trim(strtolower($queryRes['st_email']??'')) === trim(strtolower($student_email));
    if (!$own) {
        unset($_SESSION['student_eq_id']);
        header('Location: student_enquiry_form.php');
        exit;
    }
    $_SESSION['student_eq_id'] = (int)$queryRes['st_id'];
    $eqId = (int)$queryRes['st_id'];
    $form_id = $eqId;
    $queryRes_rpl = mysqli_query($connection, "SELECT * FROM rpl_enquries WHERE enq_form_id=$form_id");
    if ($queryRes_rpl && mysqli_num_rows($queryRes_rpl)) {
        $rpl_status = 1;
        $r = mysqli_fetch_array($queryRes_rpl);
        $rpl_array = ['rpl_exp'=>$r['rpl_exp'],'exp_in'=>$r['rpl_exp_in'],'exp_docs'=>$r['rpl_exp_docs'],'exp_prev'=>$r['rpl_exp_prev_qual'],'exp_name'=>$r['rpl_exp_role'],'exp_years'=>$r['rpl_exp_years'],'exp_prev_name'=>$r['rpl_exp_qual_name']];
    }
    $queryRes_regGrp = mysqli_query($connection, "SELECT * FROM regular_group_form WHERE enq_form_id=$form_id");
    if ($queryRes_regGrp && mysqli_num_rows($queryRes_regGrp)) {
        $reg_grp_status = 1;
        $reg_grp = mysqli_fetch_array($queryRes_regGrp)['reg_grp_names'];
    }
    $queryRes_shortGrp = mysqli_query($connection, "SELECT * FROM short_group_form WHERE enq_form_id=$form_id");
    if ($queryRes_shortGrp && mysqli_num_rows($queryRes_shortGrp)) {
        $short_grp_status = 1;
        $s = mysqli_fetch_array($queryRes_shortGrp);
        $short_grp = ['short_grp_org_name'=>$s['sh_org_name'],'short_grp_org_type'=>$s['sh_grp_org_type'],'short_grp_campus'=>$s['sh_grp_campus'],'short_grp_date'=>$s['sh_grp_date'],'short_grp_num_std'=>$s['sh_grp_num_stds'],'short_grp_ind_exp'=>$s['sh_grp_ind_exp'],'short_grp_con_type'=>$s['sh_grp_con_us'],'short_grp_con_num'=>$s['sh_grp_phone'],'short_grp_con_name'=>$s['sh_grp_name'],'short_grp_con_email'=>$s['sh_grp_email'],'short_grp_before'=>$s['sh_grp_train_bef']];
    }
    $queryRes_slotBook = mysqli_query($connection, "SELECT * FROM slot_book WHERE enq_form_id=$form_id");
    if ($queryRes_slotBook && mysqli_num_rows($queryRes_slotBook)) {
        $slot_book_status = 1;
        $b = mysqli_fetch_array($queryRes_slotBook);
        $slot_book = ['slot_book_time'=>$b['slot_bk_datetime'],'slot_book_purpose'=>$b['slot_bk_purpose'],'slot_book_date'=>$b['slot_bk_on'],'slot_book_by'=>$b['slot_book_by'],'slot_book_link'=>$b['slot_book_email_link']];
    }
} else {
    $queryRes = array(
        'st_email'=>$student_details['email'],'st_enquiry_date'=>'','st_surname'=>$student_details['l_name'],'st_enquiry_for'=>1,'st_name'=>$student_details['full_name'],'st_member_name'=>'','st_course_type'=>'','st_enquiry_source'=>0,'st_enquiry_college'=>0,
        'st_phno'=>$student_details['phone'],'st_dob'=>'','st_street_details'=>'','st_suburb'=>'','st_state'=>'','st_post_code'=>'','st_visited'=>'','st_heared'=>'','st_hearedby'=>'','st_startplan_date'=>'','st_refered'=>'','st_refer_name'=>'','st_visa_status'=>'','st_visa_note'=>'','st_visa_condition'=>'','st_course'=>'','st_ethnicity'=>'','st_fee'=>'','st_comments'=>'','st_appoint_book'=>'','st_remarks'=>'','st_pref_comments'=>''
    );
}
$rpl_arrays = json_encode($rpl_array);
$short_grps = json_encode($short_grp);
$slot_books = json_encode($slot_book);
$enquirySourceStaffUsers = mysqli_query($connection, "SELECT user_id, user_name FROM users WHERE user_status != 1 ORDER BY user_name");
$courses = mysqli_query($connection, "SELECT * FROM courses WHERE course_status!=1");
$visaStatus = mysqli_query($connection, "SELECT * FROM visa_statuses WHERE visa_state_status!=1");
$is_student_portal = true;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>My Enquiry | National College Australia</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="shortcut icon" href="assets/images/favicon.ico">
    <?php include('includes/app_includes.php'); ?>
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"/>
    <style>
        #eq-map { height: 380px; width: 100%; border-radius: 6px; }
        #eq-map-inline-results { position:absolute; z-index:1050; background:#fff; border:1px solid #dee2e6; border-radius:6px; width:100%; max-height:220px; overflow-y:auto; list-style:none; padding:0; margin:0; box-shadow:0 4px 12px rgba(0,0,0,.12); }
        #eq-map-inline-results li { padding:9px 14px; cursor:pointer; font-size:.875rem; border-bottom:1px solid #f0f0f0; }
        #eq-map-inline-results li:last-child { border-bottom:none; }
        #eq-map-inline-results li:hover { background:#f0f4ff; }
    </style>
</head>
<body>
<div id="loader-container" style="display:none;"><div class="loader"></div></div>
<div class="main-wrapper">
    <?php include('includes/header.php'); ?>
    <?php include('includes/sidebar.php'); ?>
    <div class="page-wrapper">
        <div class="content pb-0">
            <div class="container-fluid">
                <div class="row">
                    <div class="col-12">
                        <div class="page-title-box d-sm-flex align-items-center justify-content-between">
                            <h4 class="mb-sm-0">Student – My Enquiry</h4>
                            <div class="page-title-right">
                                <ol class="breadcrumb m-0">
                                    <li class="breadcrumb-item active">My Enquiry</li>
                                </ol>
                            </div>
                        </div>
                    </div>
                </div>
                <?php include('includes/student_enquiry_form_body.inc.php'); ?>
            </div>
        </div>
    </div>
</div>
<div class="rightbar-overlay"></div>

<!-- Map Modal -->
<div class="modal fade" id="eqMapModal" tabindex="-1" aria-labelledby="eqMapModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="eqMapModalLabel"><i class="ti ti-map-pin me-2"></i>Select Address on Map</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body p-2">
        <div class="input-group mb-2">
          <input type="text" class="form-control" id="eq_modal_search_input" placeholder="Search for an address…">
          <button class="btn btn-primary" type="button" id="eq_modal_search_btn"><i class="ti ti-search"></i> Search</button>
        </div>
        <div id="eq-map"></div>
        <div id="eq_selected_address_display" class="mt-2 text-muted small" style="min-height:20px;"></div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="button" class="btn btn-primary" id="eq_confirm_map_address">Confirm Address</button>
      </div>
    </div>
  </div>
</div>

<?php include('includes/footer_includes.php'); ?>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
(function(){
    var eqMap = null, eqMarker = null, eqSelectedAddr = null;

    // State name → select index mapping
    var stateMap = { 'NSW':1,'VIC':2,'ACT':3,'NT':4,'WA':5,'QLD':6,'SA':7,'TAS':8 };
    var stateFullMap = {
        'new south wales':1,'victoria':2,'australian capital territory':3,
        'northern territory':4,'western australia':5,'queensland':6,
        'south australia':7,'tasmania':8
    };

    function parseNominatimAddr(addr) {
        var house  = addr.house_number || '';
        var road   = addr.road || addr.pedestrian || addr.footway || '';
        var street = house ? (house + ' ' + road).trim() : road;
        var suburb = addr.suburb || addr.neighbourhood || addr.city_district || addr.town || addr.village || addr.city || '';
        var postcode = addr.postcode || '';
        var stateRaw = (addr.state || '').trim();
        var stateAbbr = stateRaw.toUpperCase().replace(/\s+/g,'');
        var stateIdx = stateMap[stateAbbr] || stateFullMap[stateRaw.toLowerCase()] || 0;
        return { street: street, suburb: suburb, postcode: postcode, stateIdx: stateIdx };
    }

    function fillEqAddressFields(parsed) {
        $('#street_no').val(parsed.street);
        $('#suburb').val(parsed.suburb);
        $('#post_code').val(parsed.postcode);
        if (parsed.stateIdx > 0) $('#stu_state').val(parsed.stateIdx);
    }

    // Inline search results
    window.eqSearchMapAddress = function() {
        var q = $('#eq_map_address_input').val().trim();
        if (!q) return;
        $('#eq-map-inline-results').html('<li class="text-muted">Searching…</li>').show();
        fetch('https://nominatim.openstreetmap.org/search?format=json&addressdetails=1&countrycodes=au&limit=6&q=' + encodeURIComponent(q))
            .then(function(r){ return r.json(); })
            .then(function(data) {
                if (!data.length) { $('#eq-map-inline-results').html('<li class="text-muted">No results found.</li>'); return; }
                var html = '';
                data.forEach(function(item) {
                    html += '<li data-lat="'+item.lat+'" data-lon="'+item.lon+'" data-display="'+encodeURIComponent(item.display_name)+'" data-addr="'+encodeURIComponent(JSON.stringify(item.address))+'">'+item.display_name+'</li>';
                });
                $('#eq-map-inline-results').html(html).show();
            })
            .catch(function(){ $('#eq-map-inline-results').html('<li class="text-danger">Search failed.</li>'); });
    };

    $(document).on('click', '#eq-map-inline-results li', function() {
        var display = decodeURIComponent($(this).data('display'));
        var addr    = JSON.parse(decodeURIComponent($(this).data('addr')));
        $('#eq_map_address_input').val(display);
        $('#eq-map-inline-results').hide().empty();
        fillEqAddressFields(parseNominatimAddr(addr));
    });

    $('#eq_map_address_input').on('keydown', function(e) {
        if (e.key === 'Enter') { e.preventDefault(); eqSearchMapAddress(); }
    });

    $(document).on('click', function(e) {
        if (!$(e.target).closest('.input-group').length) $('#eq-map-inline-results').hide();
    });

    // Map modal
    window.eqOpenMapModal = function() {
        var modal = new bootstrap.Modal(document.getElementById('eqMapModal'));
        modal.show();
        setTimeout(function() {
            if (!eqMap) {
                eqMap = L.map('eq-map').setView([-34.9285, 138.6007], 12);
                L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                    attribution: '© OpenStreetMap contributors', maxZoom: 19
                }).addTo(eqMap);
                eqMap.on('click', function(e) { eqPlaceMarker(e.latlng.lat, e.latlng.lng, true); });
            }
            eqMap.invalidateSize();
        }, 300);
    };

    function eqPlaceMarker(lat, lng, reverseGeocode) {
        if (eqMarker) eqMap.removeLayer(eqMarker);
        eqMarker = L.marker([lat, lng]).addTo(eqMap);
        eqSelectedAddr = null;
        $('#eq_selected_address_display').text('Loading address…');
        if (reverseGeocode) {
            fetch('https://nominatim.openstreetmap.org/reverse?format=json&addressdetails=1&lat='+lat+'&lon='+lng)
                .then(function(r){ return r.json(); })
                .then(function(data) {
                    eqSelectedAddr = { display: data.display_name, parsed: parseNominatimAddr(data.address || {}) };
                    $('#eq_selected_address_display').text('Selected: ' + data.display_name);
                    eqMarker.bindPopup(data.display_name).openPopup();
                })
                .catch(function(){ $('#eq_selected_address_display').text('Could not retrieve address.'); });
        }
    }

    $('#eq_modal_search_btn, #eq_modal_search_input').on('click keydown', function(e) {
        if (e.type === 'keydown' && e.key !== 'Enter') return;
        var q = $('#eq_modal_search_input').val().trim();
        if (!q) return;
        fetch('https://nominatim.openstreetmap.org/search?format=json&addressdetails=1&countrycodes=au&limit=1&q=' + encodeURIComponent(q))
            .then(function(r){ return r.json(); })
            .then(function(data) {
                if (!data.length) { alert('No results found.'); return; }
                var item = data[0];
                eqMap.setView([item.lat, item.lon], 15);
                eqPlaceMarker(parseFloat(item.lat), parseFloat(item.lon), false);
                eqSelectedAddr = { display: item.display_name, parsed: parseNominatimAddr(item.address || {}) };
                $('#eq_selected_address_display').text('Selected: ' + item.display_name);
                if (eqMarker) eqMarker.bindPopup(item.display_name).openPopup();
            });
    });

    $('#eq_confirm_map_address').on('click', function() {
        if (!eqSelectedAddr) { alert('Please click on the map or search to select an address first.'); return; }
        $('#eq_map_address_input').val(eqSelectedAddr.display);
        fillEqAddressFields(eqSelectedAddr.parsed);
        bootstrap.Modal.getInstance(document.getElementById('eqMapModal')).hide();
    });
})();
</script>
<?php include('includes/student_enquiry_form_script.inc.php'); ?>
</body>
</html>
