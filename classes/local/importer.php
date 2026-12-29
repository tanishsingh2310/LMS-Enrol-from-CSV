<?php
namespace enrol_csvstudents\local;
defined('MOODLE_INTERNAL') || die();

/** One-use, course-specific previews. Store a digest only, no uploaded roster in session storage. */
final class importer {
    const LIFETIME = 900;

    public static function preview(\context_course $context, string $raw): array {
        $file = csv::parse($raw);
        $state = roster::snapshot($context, $file);
        return plan::build($file, $state);
    }

    private static function prune(): void {
        global $SESSION;
        if (!isset($SESSION->ecsvpreviews)) { $SESSION->ecsvpreviews = []; }
        foreach ($SESSION->ecsvpreviews as $key => $record) {
            if ($record['until'] <= time()) { unset($SESSION->ecsvpreviews[$key]); }
        }
    }

    public static function remember(int $courseid, string $raw, array $plan): string {
        global $SESSION, $USER;
        if ($plan['issues'] || !$plan['items']) { throw new \coding_exception('Invalid import preview'); }
        self::prune();
        while (count($SESSION->ecsvpreviews) >= 5) { array_shift($SESSION->ecsvpreviews); }
        $key = bin2hex(random_bytes(16));
        $SESSION->ecsvpreviews[$key] = ['course' => $courseid, 'actor' => (int)$USER->id,
            'until' => time() + self::LIFETIME, 'file' => hash('sha256', $raw),
            'plan' => hash('sha256', serialize($plan))];
        return $key;
    }

    public static function consume(int $courseid, string $key, string $raw): ?string {
        global $SESSION, $USER;
        self::prune();
        $record = $SESSION->ecsvpreviews[$key] ?? null;
        if (!$record || $record['course'] !== $courseid || $record['actor'] !== (int)$USER->id) { return null; }
        unset($SESSION->ecsvpreviews[$key]);
        return hash_equals($record['file'], hash('sha256', $raw)) ? $record['plan'] : null;
    }

    /** Re-resolve identities, permissions, course assignments and conflicts under the Div / Batch lock. */
    public static function commit(\context_course $context, string $raw, string $reviewed, bool $overlap): array {
        global $DB;
        require_sesskey();
        require_capability('enrol/csvstudents:import', $context);
        require_capability('moodle/course:viewparticipants', $context);
        $courseid = (int)$context->instanceid;
        if ($courseid === SITEID || !enrol_is_enabled('csvstudents') || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            throw new \invalid_parameter_exception('Invalid import request');
        }
        $lock = \core\lock\lock_config::get_lock_factory('enrol_batches')->get_lock('course:'.$courseid, 10);
        if (!$lock) {
            return ['message' => 'Another import or Div / Batch update is running. Preview the file again shortly.'];
        }
        try {
            $plan = self::preview($context, $raw);
            if ($plan['issues']) { return ['issues' => $plan['issues']]; }
            if (!$plan['items'] || !hash_equals($reviewed, hash('sha256', serialize($plan)))) {
                return ['message' => 'The roster, permissions or enrolment settings changed after preview. Upload the file again to review the new result.'];
            }
            $counts = $plan['counts'];
            if ($counts['overlap'] && !$overlap) {
                return ['message' => 'Additional batch memberships need confirmation. Preview the file and check the confirmation box.'];
            }
            if ($counts['batches'] || $counts['divisions']) {
                require_capability('enrol/batches:manage', $context);
            }
            $manual = null;
            $instance = null;
            if ($counts['enrol']) {
                require_capability('enrol/manual:enrol', $context);
                require_capability('moodle/role:assign', $context);
                $manual = enrol_get_plugin('manual');
                $instance = roster::manual($courseid);
                if (!$manual || !$instance || (int)$instance->id !== $plan['instanceid'] ||
                        (int)$instance->enrolperiod !== $plan['period']) {
                    return ['message' => 'Manual enrolment settings changed. Preview the file again.'];
                }
            }
            $start = time();
            $end = $plan['period'] > 0 ? $start + $plan['period'] : 0;
            $tx = $DB->start_delegated_transaction();
            $current = null;
            try {
                // Materialize only the reviewed definitions inside the same transaction and course lock.
                // A negative preview ID is never written into the membership tables.
                $created = ['batch' => [], 'div' => []];
                foreach (['batch' => 'enrol_batches_batch', 'div' => 'enrol_batches_division'] as $kind => $table) {
                    foreach ($plan['create'][$kind] as $tempid => $name) {
                        $created[$kind][$tempid] = $DB->insert_record($table, (object)[
                            'courseid' => $courseid, 'name' => $name,
                            'timecreated' => $start, 'timemodified' => $start,
                        ]);
                        if (!$created[$kind][$tempid]) {
                            throw new \RuntimeException('Could not create batch or division');
                        }
                    }
                }
                foreach ($plan['items'] as $item) {
                    $current = $item;
                    $uid = $item['uid'];
                    if ($item['enrol']) {
                        // Existing inactive/other enrolments must never be silently altered.
                        if ($DB->record_exists_sql('SELECT 1 FROM {user_enrolments} ue JOIN {enrol} e
                                ON e.id = ue.enrolid WHERE ue.userid = :uid AND e.courseid = :cid',
                                ['uid' => $uid, 'cid' => $courseid])) {
                            throw new \RuntimeException('Concurrent enrolment');
                        }
                        $manual->enrol_user($instance, $uid, $plan['roleid'], $start, $end, ENROL_USER_ACTIVE);
                        if (!$DB->record_exists('user_enrolments', ['enrolid' => $instance->id,
                                'userid' => $uid, 'status' => ENROL_USER_ACTIVE])) {
                            throw new \RuntimeException('Enrolment not created');
                        }
                    }
                    foreach ($item['add'] as $bid => $name) {
                        if ($bid < 0) { $bid = $created['batch'][$bid]; }
                        $DB->insert_record('enrol_batches_student', (object)['batchid' => $bid, 'userid' => $uid]);
                    }
                    foreach ($item['div'] as $did => $name) {
                        if ($did < 0) { $did = $created['div'][$did]; }
                        $DB->insert_record('enrol_batches_divstudent', (object)[
                            'courseid' => $courseid, 'divisionid' => $did, 'userid' => $uid,
                        ]);
                    }
                }
            } catch (\Throwable $error) {
                // Rollback rethrows the original exception after undoing the transaction.
                try { $tx->rollback($error); } catch (\Throwable $rolledback) {
                    if ($rolledback !== $error) { throw $rolledback; }
                    return ['issues' => [[$current['rows'] ?? 'File', $current['number'] ?? '',
                        'The import could not be saved. The transaction was rolled back. Check the student, course settings and memberships, then preview again.']]];
                }
                throw $error;
            }
            $tx->allow_commit();
            return ['done' => $counts];
        } finally {
            $lock->release();
        }
    }
}
