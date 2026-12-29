<?php
defined('MOODLE_INTERNAL') || die();
$capabilities = [
    'enrol/csvstudents:import' => [
        'captype' => 'write',
        'riskbitmask' => RISK_PERSONAL | RISK_SPAM,
        'contextlevel' => CONTEXT_COURSE,
        'archetypes' => ['manager' => CAP_ALLOW, 'editingteacher' => CAP_ALLOW],
    ],
];
