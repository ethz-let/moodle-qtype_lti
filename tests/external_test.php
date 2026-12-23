<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Tests for the external functions.
 *
 * @package qtype_lti
 * @author Nexterday
 * @copyright 2019 ETH Zurich
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
namespace qtype_lti;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/question/engine/lib.php');
require_once($CFG->dirroot . '/mod/quiz/locallib.php');

/**
 * Tests for the quiz regrade and course backup external functions.
 *
 * The external library can only be loaded by tests that run in their own process.
 *
 * @package qtype_lti
 * @author Nexterday
 * @copyright 2019 ETH Zurich
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \qtype_lti_external
 * @runTestsInSeparateProcesses
 */
#[\PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses]
class external_test extends \advanced_testcase {

    /** @var \stdClass Course containing the quiz. */
    private $course;

    /** @var \stdClass Quiz with one LTI question. */
    private $quiz;

    /** @var \stdClass Student with a finished attempt. */
    private $student;

    /** @var \stdClass Second student with a finished attempt. */
    private $otherstudent;

    /**
     * Creates a quiz with an LTI question, which the tool graded 80% for one student and 35% for the other.
     */
    protected function setUp(): void {
        global $CFG;

        parent::setUp();
        require_once($CFG->dirroot . '/question/type/lti/classes/external.php');

        $this->resetAfterTest();
        $this->setAdminUser();

        $generator = $this->getDataGenerator();
        $this->course = $generator->create_course();
        $this->student = $generator->create_and_enrol($this->course, 'student');
        $this->otherstudent = $generator->create_and_enrol($this->course, 'student');
        $this->quiz = $generator->create_module('quiz', array('course' => $this->course->id, 'grade' => 100, 'sumgrades' => 1));

        $questiongenerator = $generator->get_plugin_generator('core_question');
        $category = $questiongenerator->create_question_category();
        $question = $questiongenerator->create_question('lti', 'plain', array('category' => $category->id));
        quiz_add_quiz_question($question->id, $this->quiz, 0, 1);

        $this->create_graded_attempt($this->student, 0.8);
        $this->create_graded_attempt($this->otherstudent, 0.35);
        $this->assert_grades(80, 35);
    }

    /**
     * Creates a finished attempt with a grade sent by the tool.
     *
     * @param \stdClass $user
     * @param float $grade the grade sent by the tool, from 0 to 1
     */
    private function create_graded_attempt($user, $grade) {
        global $DB;

        $quizclass = class_exists('\mod_quiz\quiz_settings') ? '\mod_quiz\quiz_settings' : '\quiz';
        $attemptclass = class_exists('\mod_quiz\quiz_attempt') ? '\mod_quiz\quiz_attempt' : '\quiz_attempt';

        $this->setUser($user);
        $now = time();
        $quizobj = $quizclass::create($this->quiz->id, $user->id);
        $quba = \question_engine::make_questions_usage_by_activity('mod_quiz', $quizobj->get_context());
        $quba->set_preferred_behaviour($quizobj->get_quiz()->preferredbehaviour);
        $attempt = quiz_create_attempt($quizobj, 1, false, $now, false, $user->id);
        quiz_start_new_attempt($quizobj, $quba, $attempt, 1, $now);
        quiz_attempt_save_started($quizobj, $quba, $attempt);

        // The grade lookup of the question type has linkid and resultid swapped.
        $DB->insert_record('qtype_lti_submission', array('ltiid' => 1, 'mattempt' => $attempt->id, 'username' => $user->username,
            'linkid' => 'result', 'resultid' => 'link', 'datesubmitted' => $now, 'dateupdated' => $now,
            'gradepercent' => $grade, 'originalgrade' => $grade, 'state' => 1));
        $response = array('answer' => 'LTI Code', 'instanceid' => 1, 'userid' => $user->id, 'attemptid' => $attempt->id,
            'username' => $user->username, 'linkid' => 'link', 'resultid' => 'result');

        $attemptobj = $attemptclass::create($attempt->id);
        $attemptobj->process_submitted_actions($now, false, array(1 => $response));
        $attemptobj = $attemptclass::create($attempt->id);
        if (method_exists($attemptobj, 'process_submit')) {
            $attemptobj->process_submit($now, false);
            $attemptobj = $attemptclass::create($attempt->id);
            $attemptobj->process_grade_submission($now);
        } else {
            $attemptobj->process_finish($now, false);
        }
    }

    /**
     * Lets the tool send a new grade for the first student.
     *
     * @param float $grade
     */
    private function update_tool_grade($grade) {
        global $DB;
        $DB->set_field('qtype_lti_submission', 'gradepercent', $grade, array('username' => $this->student->username));
    }

    /**
     * Checks that the attempts, the quiz grades and the gradebook all hold the expected grades.
     *
     * @param float $expected grade of the first student
     * @param float $otherexpected grade of the second student
     */
    private function assert_grades($expected, $otherexpected) {
        global $DB;

        $users = array($this->student->id => $expected, $this->otherstudent->id => $otherexpected);
        $grades = grade_get_grades($this->course->id, 'mod', 'quiz', $this->quiz->id, array_keys($users));
        foreach ($users as $userid => $grade) {
            $params = array('quiz' => $this->quiz->id, 'userid' => $userid);
            $this->assertEqualsWithDelta($grade / 100, $DB->get_field('quiz_attempts', 'sumgrades', $params), 0.00001);
            $this->assertEqualsWithDelta($grade, $DB->get_field('quiz_grades', 'grade', $params), 0.001);
            $this->assertEqualsWithDelta($grade, $grades->items[0]->grades[$userid]->grade, 0.001);
        }
    }

    /**
     * A user who cannot access the course must not be able to regrade its quizzes.
     */
    public function test_regrade_denied_without_course_access() {
        $this->update_tool_grade(1);
        $othercourse = $this->getDataGenerator()->create_course();
        $this->setUser($this->getDataGenerator()->create_and_enrol($othercourse, 'student'));

        try {
            \qtype_lti_external::regrade_lti_questions($this->quiz->id);
            $this->fail('Exception expected');
        } catch (\require_login_exception $e) {
            $this->assert_grades(80, 35);
        }
    }

    /**
     * A student of the course must not be able to regrade its quizzes, or to clear the regrade records.
     */
    public function test_regrade_denied_without_capability() {
        global $DB;

        $this->update_tool_grade(1);
        $usageid = $DB->get_field('quiz_attempts', 'uniqueid', array('userid' => $this->student->id));
        $DB->insert_record('quiz_overview_regrades', (object) array('questionusageid' => $usageid, 'slot' => 1,
            'newfraction' => 1, 'oldfraction' => 0.8, 'regraded' => 0, 'timemodified' => time()));
        $this->setUser($this->student);

        try {
            \qtype_lti_external::regrade_lti_questions($this->quiz->id);
            $this->fail('Exception expected');
        } catch (\required_capability_exception $e) {
            $this->assert_grades(80, 35);
            $this->assertEquals(1, $DB->count_records('quiz_overview_regrades', array('regraded' => 0)));
        }
    }

    /**
     * A regrade by a teacher picks up the new grade of one student and leaves the other student alone.
     */
    public function test_regrade_by_teacher() {
        global $DB;

        $this->update_tool_grade(1);
        $this->setUser($this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher'));

        $this->assertEquals(1, \qtype_lti_external::regrade_lti_questions($this->quiz->id));
        $this->assert_grades(100, 35);

        $regrades = $DB->get_records('quiz_overview_regrades');
        $this->assertCount(1, $regrades);
        $regrade = reset($regrades);
        $this->assertEquals($DB->get_field('quiz_attempts', 'uniqueid', array('userid' => $this->student->id)),
            $regrade->questionusageid);
        $this->assertEqualsWithDelta(0.8, $regrade->oldfraction, 0.00001);
        $this->assertEqualsWithDelta(1, $regrade->newfraction, 0.00001);
    }

    /**
     * A regrade without new grades from the tool, even when repeated, changes nothing.
     */
    public function test_regrade_without_new_grades() {
        global $DB;

        $this->setUser($this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher'));

        $this->assertEquals(1, \qtype_lti_external::regrade_lti_questions($this->quiz->id));
        $this->assertEquals(1, \qtype_lti_external::regrade_lti_questions($this->quiz->id));
        $this->assert_grades(80, 35);
        $this->assertEquals(0, $DB->count_records('quiz_overview_regrades'));
    }

    /**
     * Returns the number of course backups created by the external function.
     *
     * @return int
     */
    private function count_backups() {
        global $DB;
        return $DB->count_records_select('files', "component = 'qtype_lti' AND filearea = 'backup' AND filename <> '.'");
    }

    /**
     * A user who cannot access the course must not be able to back it up.
     */
    public function test_backup_denied_without_course_access() {
        $othercourse = $this->getDataGenerator()->create_course();
        $this->setUser($this->getDataGenerator()->create_and_enrol($othercourse, 'editingteacher'));

        try {
            \qtype_lti_external::course_backup_by_id($this->course->id);
            $this->fail('Exception expected');
        } catch (\require_login_exception $e) {
            $this->assertEquals(0, $this->count_backups());
        }
    }

    /**
     * A student of the course must not be able to back it up.
     */
    public function test_backup_denied_without_capability() {
        $this->setUser($this->student);

        try {
            \qtype_lti_external::course_backup_by_id($this->course->id);
            $this->fail('Exception expected');
        } catch (\required_capability_exception $e) {
            $this->assertEquals(0, $this->count_backups());
        }
    }

    /**
     * A backup by a teacher is complete, including the attempts and their grades.
     */
    public function test_backup_by_teacher() {
        global $DB;

        $this->setUser($this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher'));

        $result = \qtype_lti_external::course_backup_by_id($this->course->id);
        $this->assertStringContainsString('/qtype_lti/backup/', $result['url']);
        $this->assertEquals(1, $this->count_backups());

        $fileid = $DB->get_field_select('files', 'id', "component = 'qtype_lti' AND filearea = 'backup' AND filename <> '.'");
        $dir = make_request_directory();
        get_file_storage()->get_file_by_id($fileid)->extract_to_pathname(get_file_packer('application/vnd.moodle.backup'), $dir);

        $quizxml = simplexml_load_file($dir . '/activities/quiz_' . $this->quiz->cmid . '/quiz.xml');
        $sumgrades = array();
        foreach ($quizxml->quiz->attempts->attempt as $attempt) {
            $sumgrades[(int) $attempt->userid] = (float) $attempt->sumgrades;
        }
        $this->assertEquals(array($this->student->id => 0.8, $this->otherstudent->id => 0.35), $sumgrades);
        $this->assertStringContainsString('https://tool.org', file_get_contents($dir . '/questions.xml'));
    }

    /**
     * The external tools of a course are listed with formatted names and descriptions.
     */
    public function test_get_ltis_by_courses() {
        $lti = $this->getDataGenerator()->create_module('lti', array('course' => $this->course->id,
            'name' => 'Tool & <b>name</b>', 'intro' => '<p>Tool description</p>', 'introformat' => FORMAT_HTML));

        $this->setUser($this->student);
        $result = \qtype_lti_external::get_ltis_by_courses(array($this->course->id));
        $result = \core_external\external_api::clean_returnvalue(\qtype_lti_external::get_ltis_by_courses_returns(), $result);

        $this->assertCount(1, $result['ltis']);
        $this->assertEquals($lti->id, $result['ltis'][0]['id']);
        $this->assertEquals('Tool &amp; name', $result['ltis'][0]['name']);
        $this->assertStringContainsString('Tool description', $result['ltis'][0]['intro']);
        $this->assertEquals(FORMAT_HTML, $result['ltis'][0]['introformat']);
        $this->assertArrayNotHasKey('password', $result['ltis'][0]);
    }
}
