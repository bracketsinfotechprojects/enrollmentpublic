<?php
// ============== LIVE SERVER CONFIG ==============
$connection=mysqli_connect('localhost','root','','auztraining');

if (!defined('DB_HOST'))    define('DB_HOST',    'localhost');
if (!defined('DB_NAME'))    define('DB_NAME',    'auztraining');
if (!defined('DB_USER'))    define('DB_USER',    'root');
if (!defined('DB_PASS'))    define('DB_PASS',    '');
if (!defined('DB_CHARSET')) define('DB_CHARSET', 'utf8mb4');
if (!defined('APP_URL'))    define('APP_URL',    'http://localhost/assessment/enrollmentpublic');
// ================================================
require_once(__DIR__ . '/mail_function.php');






// define('MAX_FILE_SIZE', 10 * 1024 * 1024); // 10MB


// Timezone
// date_default_timezone_set('UTC');

// Error reporting — OFF on live (do not show errors to users)
error_reporting(0);
ini_set('display_errors', 0);