<?php
namespace enrol_csvstudents\local;
defined('MOODLE_INTERNAL') || die();

/** All identity data is resolved on the server in the destination course. */
final class roster {
    public static function catalog(\context_course $context): array {
        global $DB;
        $out = ['batch' => [], 'div' => [], 'grouperror' => ''];
        if ((int)get_config('enrol_batches', 'version') < 2026122800 || !enrol_is_enabled('batches')) {
            $out['grouperror'] = 'Enable Div / Batch v1.5.0 or later, or leave batch and div blank.';
        } else if (!has_capability('enrol/batches:manage', $context)) {
            $out['grouperror'] = 'Batch and division assignments require the course permission to manage Div / Batch. Leave these cells blank for enrolment only.';
        } else {
            $tables = ['batch' => 'enrol_batches_batch', 'div' => 'enrol_batches_division'];
            foreach ($tables as $kind => $table) {
                foreach ($DB->get_records($table, ['courseid' => $context->instanceid], 'name ASC, id ASC', 'id,name') as $g) {
                    $out[$kind][(int)$g->id] = str_replace('&emp;', '&',
                        html_entity_decode($g->name, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                }
            }
        }
        return $out;
    }

    public static function manual(int $courseid) {
        if (!enrol_is_enabled('manual')) { return null; }
        $plugin = enrol_get_plugin('manual');
        foreach (enrol_get_instances($courseid, true) as $instance) {
            if ($instance->enrol === 'manual' && $plugin && $plugin->allow_enrol($instance)) {
                return $instance;
            }
        }
        return null;
    }

    public static function snapshot(\context_course $context, array $file): array {
        global $DB, $CFG;
        $courseid = (int)$context->instanceid;
        $state = self::catalog($context);
        $roleid = (int)$DB->get_field('role', 'id', ['shortname' => 'students']);
        $instance = self::manual($courseid);
        $state += ['people' => [], 'roleid' => $roleid, 'instanceid' => (int)($instance->id ?? 0),
            'period' => (int)($instance->enrolperiod ?? 0), 'enrolerror' => ''];
        if (!$instance) {
            $state['enrolerror'] = 'Enable Manual enrolments in this course to enrol new students.';
        } else if (!has_capability('enrol/manual:enrol', $context) || !has_capability('moodle/role:assign', $context)
                || !array_key_exists($roleid, get_assignable_roles($context, ROLENAME_ORIGINAL))) {
            $state['enrolerror'] = 'You need manual enrolment permission and permission to assign the students role in this course.';
        }
        $names = array_values(array_unique(array_column($file['rows'], 'number'), SORT_STRING));
        if (!$names) { return $state; }
        [$contexts, $ctxparams] = $DB->get_in_or_equal($context->get_parent_context_ids(true), SQL_PARAMS_NAMED, 'ecctx');
        [$activeql, $activeparams] = get_enrolled_sql($context, '', 0, true);
        foreach (array_chunk($names, 200) as $chunk) {
            [$match, $params] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED, 'ecname');
            $params['echost'] = $CFG->mnet_localhost_id;
            // Local usernames are canonical lowercase in the LMS. Recheck exact keys after SQL collation.
            $accounts = $DB->get_records_select('user', 'username '.$match.' AND mnethostid = :echost AND deleted = 0',
                $params, 'id ASC', 'id,username,firstname,lastname,firstnamephonetic,lastnamephonetic,middlename,alternatename,confirmed,suspended,auth');
            if (!$accounts) { continue; }
            [$in, $ids] = $DB->get_in_or_equal(array_keys($accounts), SQL_PARAMS_NAMED, 'ecuid');
            $roles = $DB->get_records_sql("SELECT DISTINCT userid FROM {role_assignments}
                    WHERE userid $in AND contextid $contexts AND roleid = :ecrole",
                    $ids + $ctxparams + ['ecrole' => $roleid]);
            $enrolled = $DB->get_records_sql("SELECT DISTINCT ue.userid
                    FROM {user_enrolments} ue JOIN {enrol} e ON e.id = ue.enrolid
                    WHERE ue.userid $in AND e.courseid = :eccourse", $ids + ['eccourse' => $courseid]);
            $active = $DB->get_records_sql("SELECT u.id FROM {user} u WHERE u.id $in AND u.id IN ($activeql)",
                $ids + $activeparams);
            $byuserid = [];
            foreach ($accounts as $u) {
                $uid = (int)$u->id;
                $key = csv::key($u->username);
                if (!in_array(\core_text::strtolower($u->username), $chunk, true)) { continue; }
                if (isset($state['people'][$key])) {
                    $state['people'][$key] = ['error' => 'Several accounts match this username. Ask an administrator to check the account.'];
                    unset($byuserid[$uid]);
                    continue;
                }
                $error = '';
                if (!$roleid) {
                    $error = 'The LMS role with shortname students is missing. Contact an administrator.';
                } else if (!isset($roles[$uid]) || isguestuser($uid) || is_siteadmin($uid)) {
                    $error = 'No eligible student with this username and the students role in this course or a parent context.';
                } else if (!$u->confirmed || $u->suspended || $u->auth === 'nologin') {
                    $error = 'Account is unconfirmed, suspended or disabled. Ask an administrator to check it.';
                } else if (isset($enrolled[$uid]) && !isset($active[$uid])) {
                    $error = 'An existing enrolment is inactive, expired or scheduled. Resolve it in Participants before importing.';
                }
                if ($error !== '') {
                    $state['people'][$key] = ['error' => $error];
                    continue;
                }
                $byuserid[$uid] = $key;
                $state['people'][$key] = ['id' => $uid, 'name' => fullname($u), 'active' => isset($active[$uid]),
                    'batches' => [], 'division' => null];
            }
            if ($state['grouperror'] !== '' || !$byuserid) { continue; }
            $params = $ids + ['eccourse' => $courseid];
            $members = $DB->get_records_sql("SELECT s.id, s.userid, s.batchid FROM {enrol_batches_student} s
                JOIN {enrol_batches_batch} b ON b.id = s.batchid WHERE b.courseid = :eccourse AND s.userid $in ORDER BY s.id", $params);
            foreach ($members as $m) {
                $key = $byuserid[$m->userid] ?? null;
                if (isset($state['people'][$key]['id'], $state['batch'][$m->batchid])) {
                    $state['people'][$key]['batches'][(int)$m->batchid] = $state['batch'][$m->batchid];
                }
            }
            $members = $DB->get_records_sql("SELECT s.id, s.userid, s.divisionid FROM {enrol_batches_divstudent} s
                WHERE s.courseid = :eccourse AND s.userid $in ORDER BY s.id", $params);
            foreach ($members as $m) {
                $key = $byuserid[$m->userid] ?? null;
                if (!isset($state['people'][$key]['id'])) { continue; }
                if (!isset($state['div'][$m->divisionid]) || $state['people'][$key]['division']) {
                    $state['people'][$key] = ['error' => 'The existing division assignment needs repair in Div / Batch.'];
                } else {
                    $state['people'][$key]['division'] = ['id' => (int)$m->divisionid, 'name' => $state['div'][$m->divisionid]];
                }
            }
        }
        return $state;
    }
}
