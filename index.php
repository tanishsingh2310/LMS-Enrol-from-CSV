<?php
require_once(__DIR__.'/../../config.php');
require_once($CFG->libdir.'/enrollib.php');
use enrol_csvstudents\local\csv;
use enrol_csvstudents\local\importer;
use enrol_csvstudents\local\roster;

$id = required_param('id', PARAM_INT);
$course = get_course($id);
require_login($course, false);
$context = context_course::instance($id);
require_capability('enrol/csvstudents:import', $context);
require_capability('moodle/course:viewparticipants', $context);
$title = get_string('pluginname', 'enrol_csvstudents');
if ($id == SITEID || !enrol_is_enabled('csvstudents')) {
    throw new moodle_exception('nopermissions', 'error', '', $title);
}
$base = new moodle_url('/enrol/csvstudents/index.php', ['id' => $id]);
$back = new moodle_url('/user/index.php', ['id' => $id]);
$action = optional_param('action', '', PARAM_ALPHA);
if ($action === 'template') {
    $template = file_get_contents(__DIR__.'/enrolment-template.csv');
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="enrolment-template.csv"');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store');
    echo $template;
    exit;
}
$PAGE->set_url($base);
$PAGE->set_context($context);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title($title);
$PAGE->set_heading($course->fullname);
$PAGE->navbar->add($title, $base);

$issues = [];
$message = '';
$preview = null;
$raw = '';
$token = '';
$uncertain = false;
if ($action !== '') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') { throw new invalid_parameter_exception('POST required'); }
    require_sesskey();
    if ($action === 'preview') {
        $upload = $_FILES['roster'] ?? null;
        if (in_array($upload['error'] ?? -1, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
            $message = 'The file exceeds the upload limit. Split it into files of 512 KiB or less, or use the smaller site limit. Include the header in each file.';
        } else if (!$upload || !is_string($upload['tmp_name'] ?? null) || !is_string($upload['name'] ?? null)
                || ($upload['error'] ?? -1) !== UPLOAD_ERR_OK || !is_uploaded_file($upload['tmp_name'])) {
            $message = 'Choose a CSV file and try again. The file must fit the site upload limit.';
        } else if (strtolower(pathinfo($upload['name'], PATHINFO_EXTENSION)) !== 'csv') {
            $message = 'Choose a .csv file. Save Excel files as CSV UTF-8 before uploading.';
        } else {
            $raw = file_get_contents($upload['tmp_name'], false, null, 0, csv::MAXBYTES + 1);
            if ($raw === false || $raw === '') {
                $message = 'The file is empty or could not be read. Choose a filled CSV.';
            } else {
                $result = importer::preview($context, $raw);
                $issues = $result['issues'];
                if (!$issues) {
                    $preview = $result;
                    if ($preview['counts']['unchanged'] !== count($preview['items'])) {
                        $token = importer::remember($id, $raw, $preview);
                    }
                }
            }
        }
    } else if ($action === 'confirm' || $action === 'cancel') {
        $token = required_param('ticket', PARAM_ALPHANUM);
        $encoded = optional_param('payload', '', PARAM_RAW);
        $raw = strlen($encoded) <= 700000 ? base64_decode($encoded, true) : false;
        $fingerprint = importer::consume($id, $token, $raw === false ? '' : $raw);
        if ($action === 'cancel') { redirect($base); }
        if ($raw === false || !$fingerprint || strlen($raw) > csv::MAXBYTES) {
            $message = 'The preview expired, changed or was already used. Upload your CSV again.';
        } else {
            $overlap = optional_param('overlap', 0, PARAM_BOOL);
            \core_php_time_limit::raise(300);
            try {
                $result = importer::commit($context, $raw, $fingerprint, (bool)$overlap);
            } catch (\Throwable $e) {
                // A failure after commit may come from a downstream event listener.
                // Never tell the operator to retry blindly or display database diagnostics.
                $uncertain = true;
                $result = ['message' => 'The import result could not be verified. Review Participants and Div / Batch before retrying.'];
                error_log('enrol_csvstudents course '.$id.' import failed ('.get_class($e).')');
            }
            if (isset($result['done'])) {
                $done = $result['done'];
                $notice = 'CSV import complete. New enrolments: '.$done['enrol'].'. Batch assignments added: '.
                    $done['batches'].'. New batches: '.$done['newbatches'].'. New divisions: '.$done['newdivisions'].'. Division assignments added: '.$done['divisions'].'. Unchanged students: '.$done['unchanged'].'.';
                redirect($back, $notice, null, \core\output\notification::NOTIFY_SUCCESS);
            }
            $issues = $result['issues'] ?? [];
            $message = $result['message'] ?? '';
        }
    } else {
        throw new invalid_parameter_exception('Unknown action');
    }
} else if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $message = 'No file data was received. Check the upload size and try again.';
}
$catalog = !$preview ? roster::catalog($context) : [];
header('Cache-Control: private, no-store');
echo $OUTPUT->header();
require(__DIR__.'/view.php');
echo $OUTPUT->footer();
