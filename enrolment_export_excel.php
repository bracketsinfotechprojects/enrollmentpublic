<?php
include('includes/dbconnect.php');
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['user_id'] === '') {
    header('Location: index.php');
    exit;
}
if (@$_SESSION['user_type'] != 1 && @$_SESSION['user_type'] != 2) {
    header('Location: dashboard.php');
    exit;
}

require_once __DIR__ . '/includes/vendor/autoload.php';
require_once __DIR__ . '/includes/course_label_helper.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

// Same filters as enrolment_list.php so the export matches what the list shows
$search        = isset($_GET['search'])    ? trim($_GET['search'])    : '';
$filter_status = isset($_GET['status'])    ? trim($_GET['status'])    : '';
$date_from     = isset($_GET['date_from']) ? trim($_GET['date_from']) : '';
$date_to       = isset($_GET['date_to'])   ? trim($_GET['date_to'])   : '';
$date_single   = isset($_GET['date'])      ? trim($_GET['date'])      : '';

$where = "WHERE 1=1";
if ($search !== '') {
    $s = mysqli_real_escape_string($connection, $search);
    $where .= " AND (office_student_id LIKE '%$s%' OR given_name LIKE '%$s%' OR surname LIKE '%$s%' OR email_address LIKE '%$s%' OR mobile_num LIKE '%$s%' OR enquiry_id LIKE '%$s%')";
}
if ($filter_status !== '') {
    $fs = mysqli_real_escape_string($connection, $filter_status);
    $where .= " AND updated_status = '$fs'";
}
if ($date_single !== '' && $date_from === '' && $date_to === '') {
    $ds = mysqli_real_escape_string($connection, $date_single);
    $where .= " AND DATE(created_at) = '$ds'";
} else {
    if ($date_from !== '') {
        $df = mysqli_real_escape_string($connection, $date_from);
        $where .= " AND DATE(created_at) >= '$df'";
    }
    if ($date_to !== '') {
        $dt = mysqli_real_escape_string($connection, $date_to);
        $where .= " AND DATE(created_at) <= '$dt'";
    }
}

$result = mysqli_query($connection, "SELECT * FROM enrolment_form_new $where ORDER BY created_at DESC");
$rows = [];
if ($result) {
    while ($row = mysqli_fetch_assoc($result)) $rows[] = $row;
}

// Nothing to export: go back to the list (keeping the filters) and show a message there
if (count($rows) === 0) {
    $back = $_GET;
    $back['export_empty'] = 1;
    header('Location: enrolment_list.php?' . http_build_query($back));
    exit;
}

// Course id => [code, title], loaded once instead of per row (course_name holds the code, course_sname the title)
$courses_by_id = [];
$cr = mysqli_query($connection, "SELECT course_id, course_name, course_sname FROM courses");
if ($cr) {
    while ($c = mysqli_fetch_assoc($cr)) {
        $courses_by_id[(int) $c['course_id']] = [trim($c['course_name']), trim($c['course_sname'])];
    }
}

// Value lists follow the "Samples" sheet of the NCA Importer template
$not_stated = 'Not Stated - @@';
$gender_labels = [
    1 => 'Male',
    2 => 'Female',
    3 => 'Indeterminate/Intersex/Unspecified',
];
$school_level_labels = [
    1 => 'Completed Year 12',
    2 => 'Completed Year 11',
    3 => 'Completed Year 10',
    4 => 'Year 9 or equivalent',
    5 => 'Year 8 or below',
    6 => 'Did not go to school',
];
$labour_force_labels = [
    1 => 'Full time employee',
    2 => 'Part time employee',
    3 => 'Self employed - not employing others',
    4 => 'Self employed - employing others',
    5 => 'Employed - unpaid worker in a family business',
    6 => 'Unemployed - seeking full time work',
    7 => 'Unemployed - seeking part time work',
    8 => 'Not employed - not seeking employment',
];
$indigenous_labels = [
    1 => 'Neither Aboriginal nor Torres Strait Islander',
    2 => 'Aboriginal',
    3 => 'Torres Strait Islander',
];
// Highest level first; the first ticked one becomes "Prior education Name"
$prior_education_labels = [
    'qual_bachelor'    => 'Bachelor Degree or Higher Degree level',
    'qual_adv_diploma' => 'Advanced Diploma or Associate Degree Level',
    'qual_diploma'     => 'Diploma Level',
    'qual_cert4'       => 'Certificate IV',
    'qual_cert3'       => 'Certificate III',
    'qual_cert2'       => 'Certificate II',
    'qual_cert1'       => 'Certificate I',
    'qual_other'       => 'Miscellaneous Education',
];

// Enrolment form radios store 1 = Yes, 2 = No
function nca_yes_no($value, $default) {
    $v = (int) $value;
    if ($v === 1) return 'Yes';
    if ($v === 2) return 'No';
    return $default;
}

// "12A Smith Street" => ["12A", "Smith Street"]; "Unit 3/12 Smith St" => ["3/12", "Smith St"]
function nca_split_street($street) {
    $street = trim(preg_replace('/\s+/', ' ', (string) $street));
    if ($street === '') return ['', ''];
    if (preg_match('/^(?:(?:unit|u|apt|flat|shop|suite|lot)\.?\s*)?(\d+[A-Za-z]?(?:\s*[\/\-]\s*\d+[A-Za-z]?)?)\s*,?\s+(.+)$/i', $street, $m)) {
        return [str_replace(' ', '', $m[1]), trim($m[2])];
    }
    return ['', $street];
}

// Headers as in "NCA Importer Sheet" (note the trailing spaces on A and Z), with the
// "Usual address -> " prefix dropped from the address columns
$headers = [
    'Qualification ',
    'Title',
    'Given name',
    'Surname',
    'Date of birth',
    'Gender',
    'Division',
    'USI',
    'Email',
    'Mobile phone',
    'Street number',
    'Street name',
    'City',
    'Postcode',
    'State -> Short name',
    'Indigenous status',
    'At school',
    'School Level',
    'Year School Completed',
    'Has prior education',
    'Prior education Name',
    'Has disability',
    'Labour Force Status',
    'Country of birth',
    'Language Spoken at Home',
    'Proficiency in spoken English ',
];
// Column widths copied from the template (A/B sized for course code / course title)
$widths = [
    'A' => 14, 'B' => 46.5, 'C' => 13.38, 'D' => 10.5, 'E' => 14.13, 'F' => 8.63, 'G' => 8.63,
    'H' => 19.63, 'I' => 27.63, 'J' => 14.63, 'K' => 24, 'L' => 23.63, 'M' => 26.88, 'N' => 17.63,
    'O' => 10.38, 'P' => 19.38, 'Q' => 13.38, 'R' => 13.38, 'S' => 10.63, 'T' => 21, 'U' => 14,
    'V' => 18.5, 'W' => 14.13, 'X' => 18, 'Y' => 18, 'Z' => 18,
];
// Text-formatted columns so leading zeros / long digit strings are kept as typed
$text_columns = ['H', 'J', 'K', 'N', 'S'];

$spreadsheet = new Spreadsheet();
$sheet = $spreadsheet->getActiveSheet();
$sheet->setTitle('NCA Importer Sheet');
$sheet->fromArray($headers, NULL, 'A1');
$sheet->getStyle('A1:Z1')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('D9D9D9');
foreach ($widths as $col => $w) {
    $sheet->getColumnDimension($col)->setWidth($w);
}

$rowNum = 2;
foreach ($rows as $r) {
    // Qualification = course code(s), Title = course title(s); falls back to the stored code/title text
    $courses_arr = json_decode($r['courses'] ?? '[]', true);
    $course_codes  = [];
    $course_titles = [];
    if (is_array($courses_arr)) {
        foreach ($courses_arr as $cid) {
            if (isset($courses_by_id[(int) $cid])) {
                [$code, $title] = $courses_by_id[(int) $cid];
                if ($code !== '')  $course_codes[]  = $code;
                if ($title !== '') $course_titles[] = $title;
            }
        }
    }
    if (!$course_codes && !$course_titles) {
        $stored = trim(nca_course_code_first($r['qualification_code_title'] ?? ''));
        foreach ($stored === '' ? [] : preg_split('/,\s*(?=[A-Za-z])/u', $stored) as $item) {
            // nca_course_code_first() gives "CODE-Title"; anything else is treated as a title
            if (preg_match('/^([A-Z]{2,5}\d{4,6}[A-Z]?)(?:\s*-\s*(.*))?$/u', trim($item), $m)) {
                $course_codes[] = $m[1];
                if (trim($m[2] ?? '') !== '') $course_titles[] = trim($m[2]);
            } else {
                $course_titles[] = trim($item);
            }
        }
    }
    $qualification = implode(', ', $course_codes);
    $course_title  = implode(', ', $course_titles);

    [$street_number, $street_name] = nca_split_street($r['street_details'] ?? '');

    $prior_name = '';
    foreach ($prior_education_labels as $field => $label) {
        if ((int) ($r[$field] ?? 0) === 1) { $prior_name = $label; break; }
    }
    if ($prior_name !== '')                     $has_prior = 'Yes';
    elseif ((int) ($r['qual_none'] ?? 0) === 1) $has_prior = 'No';
    else                                        $has_prior = 'Yes'; // template default

    // lan_spoken: 1 = speaks another language (named in lan_spoken_other), 2 = English only
    $lan = (int) ($r['lan_spoken'] ?? 0);
    if ($lan === 2)     $language = 'English';
    elseif ($lan === 1) $language = trim($r['lan_spoken_other'] ?? '');
    else                $language = '';

    $values = [
        'A' => $qualification,
        'B' => $course_title,
        'C' => trim($r['given_name'] ?? ''),
        'D' => trim($r['surname'] ?? ''),
        'F' => $gender_labels[(int) ($r['gender_check'] ?? 0)] ?? '',
        'G' => 'NCA',
        'H' => trim($r['usi_id'] ?? ''),
        'I' => trim($r['email_address'] ?? ''),
        'J' => trim($r['mobile_num'] ?? ''),
        'K' => $street_number,
        'L' => $street_name,
        'M' => trim($r['sub_urb'] ?? ''),
        'N' => trim($r['post_code'] ?? ''),
        'O' => strtoupper(trim($r['stu_state'] ?? '')),
        'P' => $indigenous_labels[(int) ($r['origin'] ?? 0)] ?? 'Neither Aboriginal nor Torres Strait Islander',
        'Q' => nca_yes_no($r['sec_school'] ?? 0, 'No'),
        'R' => $school_level_labels[(int) ($r['highest_school'] ?? 0)] ?? $not_stated,
        'S' => trim($r['year_completed_school'] ?? ''),
        'T' => $has_prior,
        'U' => $prior_name,
        'V' => nca_yes_no($r['disability'] ?? 0, 'No'),
        'W' => $labour_force_labels[(int) ($r['emp_status'] ?? 0)] ?? $not_stated,
        'X' => trim($r['birth_country'] ?? ''),
        'Y' => $language,
        'Z' => ((int) ($r['english_read_write'] ?? 0) === 2) ? 'Not well' : 'Well',
    ];
    foreach ($values as $col => $val) {
        $sheet->setCellValueExplicit($col . $rowNum, (string) $val, DataType::TYPE_STRING);
    }

    // Date of birth as a real Excel date shown as DD/MM/YYYY
    $dob = $r['dob'] ?? '';
    if ($dob !== '' && $dob !== '0000-00-00' && ($ts = strtotime($dob)) !== false) {
        $sheet->setCellValue('E' . $rowNum, ExcelDate::PHPToExcel(new DateTime(date('Y-m-d', $ts))));
        $sheet->getStyle('E' . $rowNum)->getNumberFormat()->setFormatCode('dd/mm/yyyy');
    }

    $rowNum++;
}

foreach ($text_columns as $col) {
    $sheet->getStyle($col . '2:' . $col . ($rowNum - 1))->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
}

if (function_exists('ob_get_length') && ob_get_length()) {
    @ob_clean();
}

$filename = 'NCA_Importer_Export_' . date('Y-m-d') . '.xlsx';
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Cache-Control: max-age=0');
$writer = new Xlsx($spreadsheet);
$writer->save('php://output');
exit;
