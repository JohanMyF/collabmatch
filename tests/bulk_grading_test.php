<?php
// This file is part of Moodle - https://moodle.org/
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
 * Bulk grading checks for Collaborative Match.
 *
 * @package    mod_collabmatch
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_collabmatch;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/collabmatch/lib.php');

/**
 * Check gradebook recalculation across repeated attempts.
 *
 * @package    mod_collabmatch
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversNothing]
final class bulk_grading_test extends \advanced_testcase {
    /**
     * Store a finished two-question solo attempt with one or two correct answers.
     *
     * @param int $activityid Activity instance.
     * @param int $userid Learner ID.
     * @param int $correct Number of correct answers.
     */
    private function add_attempt(int $activityid, int $userid, int $correct): void {
        global $DB;

        $gameid = $DB->insert_record('collabmatch_game', [
            'collabmatchid' => $activityid,
            'playera' => $userid,
            'playerb' => 0,
            'status' => 'finished',
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
        $answers = ['Owl -> Bird', $correct === 2 ? 'Otter -> Mammal' : 'Otter -> Bird'];
        foreach ($answers as $index => $answer) {
            $DB->insert_record('collabmatch_move', [
                'gameid' => $gameid,
                'userid' => $userid,
                'choice' => $answer,
                'correct' => (int)($index < $correct),
                'timecreated' => time(),
            ]);
        }
    }

    /**
     * A class-wide recalculation should keep the best result in either attempt order.
     */
    public function test_best_grade_in_both_orders(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $activity = $generator->create_module('collabmatch', [
            'course' => $course->id,
            'grade' => 100,
            'matchpairs' => "Owl|Bird\nOtter|Mammal",
        ]);
        $expected = [];
        foreach (['Charlie' => [2, 1], 'Johnny' => [1, 2]] as $name => $attempts) {
            $student = $generator->create_user(['firstname' => $name]);
            $generator->enrol_user($student->id, $course->id, 'student');
            foreach ($attempts as $correct) {
                $this->add_attempt($activity->id, $student->id, $correct);
            }
            $this->assertEquals(100, collabmatch_calculate_user_percentage($activity, $student->id), $name);
            $expected[$student->id] = 100.0;
        }

        // Recalculate all learners in one call, without passing an individual user ID.
        collabmatch_update_grades($activity);
        $itemid = $DB->get_field('grade_items', 'id', [
            'courseid' => $course->id,
            'itemtype' => 'mod',
            'itemmodule' => 'collabmatch',
            'iteminstance' => $activity->id,
            'itemnumber' => 0,
        ], MUST_EXIST);
        $actual = $DB->get_records_menu('grade_grades', ['itemid' => $itemid], '', 'userid, rawgrade');
        $this->assertEquals($expected, $actual, 'Both learners should retain 100 after bulk recalculation.');
    }
}
