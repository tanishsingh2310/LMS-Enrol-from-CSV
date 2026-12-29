<?php
defined('MOODLE_INTERNAL') || die();

/** Provides an import button without adding a course enrolment instance. */
class enrol_csvstudents_plugin extends enrol_plugin {
    public function can_add_instance($courseid) { return false; }
    public function add_default_instance($course) { return null; }
    public function can_hide_show_instance($instance) { return false; }
    public function can_edit_instance($instance) { return false; }
    public function can_delete_instance($instance) { return false; }

    public function get_manual_enrol_button(course_enrolment_manager $manager) {
        $course = $manager->get_course();
        $context = context_course::instance($course->id);
        if ($course->id == SITEID || !enrol_is_enabled('csvstudents') ||
                !has_capability('enrol/csvstudents:import', $context) ||
                !has_capability('moodle/course:viewparticipants', $context)) {
            return null;
        }
        $url = new moodle_url('/enrol/csvstudents/index.php', ['id' => $course->id]);
        $button = new enrol_user_button($url, get_string('pluginname', 'enrol_csvstudents'), 'get');
        $button->class .= ' ecsv-launch';
        return $button;
    }
}
