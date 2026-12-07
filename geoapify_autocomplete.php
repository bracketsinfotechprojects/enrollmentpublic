<?php
/**
 * Geoapify Address Autocomplete Proxy
 * NCA Enrolment System
 */
header('Content-Type: application/json; charset=UTF-8');

$configFile = __DIR__ . '/includes/geoapify_config.php';
if (file_exists($configFile)) {
    require_once $configFile;
}

$text = trim((string)($_GET['text'] ?? ''));
if (mb_strlen($text) < 3) {
    echo json_encode(['status' => 'ok', 'results' => []]);
    exit;
}

$apiKey = defined('GEOAPIFY_API_KEY') ? constant('GEOAPIFY_API_KEY') : (getenv('GEOAPIFY_API_KEY') ?: '');

if (empty($apiKey) || $apiKey === 'YOUR_GEOAPIFY_API_KEY') {
    echo json_encode([
        'status' => 'key_required',
        'message' => 'Please set your Geoapify API key in includes/geoapify_config.php',
        'results' => []
    ]);
    exit;
}

$url = 'https://api.geoapify.com/v1/geocode/autocomplete?' . http_build_query([
    'text' => $text,
    'filter' => 'countrycode:au',
    'lang' => 'en',
    'limit' => 8,
    'apiKey' => $apiKey
]);

$ch = curl_init($url);
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT => 6,
    CURLOPT_SSL_VERIFYPEER => false,
    CURLOPT_HTTPHEADER => ['Accept: application/json']
]);
$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($response === false || $httpCode !== 200) {
    if ($httpCode === 401 || $httpCode === 403) {
        echo json_encode([
            'status' => 'error',
            'message' => 'Invalid Geoapify API key. Check includes/geoapify_config.php',
            'results' => []
        ]);
        exit;
    }
    echo json_encode([
        'status' => 'error',
        'message' => 'Could not fetch addresses. Please try again.',
        'results' => []
    ]);
    exit;
}

$data = json_decode($response, true);
$features = $data['features'] ?? [];

$stateMap = [
    'new south wales' => 'NSW',
    'nsw' => 'NSW',
    'victoria' => 'VIC',
    'vic' => 'VIC',
    'queensland' => 'QLD',
    'qld' => 'QLD',
    'western australia' => 'WA',
    'wa' => 'WA',
    'south australia' => 'SA',
    'sa' => 'SA',
    'tasmania' => 'TAS',
    'tas' => 'TAS',
    'australian capital territory' => 'ACT',
    'act' => 'ACT',
    'northern territory' => 'NT',
    'nt' => 'NT'
];

$results = [];

foreach ($features as $f) {
    $props = $f['properties'] ?? [];
    if (empty($props)) continue;

    $formatted = $props['formatted'] ?? '';
    if (!$formatted) {
        $formatted = trim(($props['address_line1'] ?? '') . ', ' . ($props['address_line2'] ?? ''));
    }

    $streetNum = trim((string)($props['housenumber'] ?? ''));
    $streetName = trim((string)($props['street'] ?? ''));
    $street = '';
    if ($streetNum !== '' && $streetName !== '') {
        $street = $streetNum . ' ' . $streetName;
    } elseif ($streetName !== '') {
        $street = $streetName;
    } elseif (!empty($props['address_line1'])) {
        $street = $props['address_line1'];
    }

    $suburb = $props['suburb'] ?? $props['city'] ?? $props['district'] ?? $props['county'] ?? '';

    $postcode = preg_replace('/[^0-9]/', '', (string)($props['postcode'] ?? ''));
    $postcode = substr($postcode, 0, 4);

    $stRaw = strtolower(trim((string)($props['state_code'] ?? $props['state'] ?? '')));
    $state = $stateMap[$stRaw] ?? strtoupper((string)($props['state_code'] ?? ''));
    if (!in_array($state, ['ACT', 'NSW', 'NT', 'QLD', 'SA', 'TAS', 'VIC', 'WA'])) {
        $state = '';
    }

    $resultType = $props['result_type'] ?? '';
    // Priority 1: street addresses and buildings; Priority 2: general landmarks/cities
    $isStreetPriority = in_array($resultType, ['street', 'building']) || ($streetNum !== '' && $streetName !== '');

    $results[] = [
        'full' => $formatted,
        'street' => $street,
        'suburb' => $suburb,
        'state' => $state,
        'postcode' => $postcode,
        'lat' => $props['lat'] ?? null,
        'lon' => $props['lon'] ?? null,
        'priority' => $isStreetPriority ? 1 : 2
    ];
}

usort($results, function($a, $b) {
    return $a['priority'] <=> $b['priority'];
});

foreach ($results as &$r) {
    unset($r['priority']);
}
unset($r);

echo json_encode([
    'status' => 'ok',
    'results' => array_slice($results, 0, 6)
]);
