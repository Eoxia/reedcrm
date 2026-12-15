<?php
if (!defined('NOCSRFCHECK')) define('NOCSRFCHECK', '1');
if (!defined('NOLOGIN')) define('NOLOGIN', 1);
if (file_exists(__DIR__ . '/../saturne/saturne.main.inc.php')) {
    require_once __DIR__ . '/../saturne/saturne.main.inc.php';
} elseif (file_exists(__DIR__ . '/../../saturne/saturne.main.inc.php')) {
    require_once __DIR__ . '/../../saturne/saturne.main.inc.php';
} else {
    die('Include of saturne main fails: install Saturne next to this module (same parent folder, usually custom/; if this module is a symbolic link, next to its target)');
}
global $conf, $db;

require_once __DIR__ . '/../lib/reedcrm_function.lib.php';
require_once __DIR__ . '/../class/reedcrmphonecall.class.php';

function log_to_file($msg) {
    global $conf;

    if (!empty($conf->reedcrm->multidir_output[$conf->entity])) {
        $reedcrmEntityDir = $conf->reedcrm->multidir_output[$conf->entity];
    } else {
        $reedcrmEntityDir = DOL_DATA_ROOT . '/reedcrm/' . $conf->entity;
    }
    // Only the log is in Paris time: the dates stored in database follow the time zone of the server, as everywhere else
    $date = new DateTime('now', new DateTimeZone('Europe/Paris'));
    $line = '['.$date->format('Y-m-d H:i:s').'] '.$msg.PHP_EOL;
    file_put_contents($reedcrmEntityDir .'/keyyo_webhook.log', $line, FILE_APPEND);
}

$expected = $conf->global->REEDCRM_KEYYO_EXPECTED_TOKEN ?? '';
$got = $_GET['token'] ?? '';
if ($expected && $got !== $expected) {
    log_to_file('Forbidden: bad token: '.$got);
    http_response_code(403);
    exit;
}

$headers = [];
foreach ($_SERVER as $k => $v) {
    if (strpos($k, 'HTTP_') === 0) {
        $h = str_replace('_', '-', substr($k, 5));
        $headers[$h] = $v;
    }
}

$raw = file_get_contents('php://input');
$ctype = $_SERVER['CONTENT_TYPE'] ?? '';

$payload = [
    'when'      => date('c'),
    'remote_ip' => $_SERVER['REMOTE_ADDR'] ?? '',
    'method'    => $_SERVER['REQUEST_METHOD'] ?? '',
    'query'     => $_GET,
    'ctype'     => $ctype,
    'headers'   => $headers,
    'raw'       => $raw,
    'post'      => $_POST,
];

log_to_file('REQUEST: '.json_encode($payload, JSON_UNESCAPED_UNICODE));

// Récupération des numéros d'appel
$caller = $_GET['caller'] ?? '';
$callee = $_GET['callee'] ?? '';
$type   = $_GET['type'] ?? '';

// Traitement JSON si présent
$data = json_decode($raw, true);
if (json_last_error() === JSON_ERROR_NONE) {
    $caller = $data['caller'] ?? $caller;
    $callee = $data['callee'] ?? $callee;
    $type   = $data['type'] ?? $type;
    log_to_file('JSON OK: caller='.$caller.' callee='.$callee);
} else {
    if (!empty($_POST)) {
        $caller = $_POST['caller'] ?? $caller;
        $callee = $_POST['callee'] ?? $callee;
        $type   = $_POST['type'] ?? $type;
        log_to_file('FORM DATA: '.json_encode($_POST, JSON_UNESCAPED_UNICODE));
    } else {
        log_to_file('No JSON / No POST fields');
    }
}

// Statistiques de téléphonie : chaque état de l'appel est enregistré, sur la ligne qui le notifie
$notification = [];
foreach (ReedcrmPhoneCall::NOTIFICATION_FIELDS as $field) {
    $value = $data[$field] ?? $_POST[$field] ?? $_GET[$field] ?? '';
    $notification[$field] = is_scalar($value) ? (string) $value : '';
}
$phoneCall   = new ReedcrmPhoneCall($db);
$phoneCallId = $phoneCall->recordNotification($notification, dol_now());
if ($phoneCallId < 0) {
    log_to_file('Error recording the call: ' . $phoneCall->error);
}

// Keyyo notifie chaque appel à chaque changement d'état (SETUP, CONNECT puis RELEASE) :
// seul le début de l'appel est un appel entrant
$type = strtoupper(trim((string) $type));
if ($type !== '' && $type !== 'SETUP') {
    log_to_file('Ignored ' . $type . ' notification');
    http_response_code(200);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'OK';
    exit;
}

// Seule la fenêtre d'appel ferme l'événement de l'appel, en l'affichant : désactivée, il resterait « à faire » dans
// l'agenda de l'utilisateur appelé
if (getDolGlobalInt('REEDCRM_CALL_NOTIFICATIONS_DISABLED')) {
    log_to_file('Call notifications disabled, no call event stored');
} else {
    // Identifier l'utilisateur et le contact
    get_and_show_contact($caller, $callee);
}

http_response_code(200);
header('Content-Type: text/plain; charset=utf-8');
echo 'OK';

require_once __DIR__ . '/../lib/reedcrm_function.lib.php';

