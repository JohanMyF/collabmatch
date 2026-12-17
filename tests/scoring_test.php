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
 * Scoring checks for Collaborative Match.
 *
 * @package    mod_collabmatch
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_collabmatch;

use mod_collabmatch\external\submit_move;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/collabmatch/lib.php');

/**
 * Exercise scoring against Moodle's isolated test database.
 *
 * @package    mod_collabmatch
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversNothing]
final class scoring_test extends \advanced_testcase {
    /**
     * Ignore blank lines and incomplete pairs when counting questions.
     */
    public function test_count_valid_pairs(): void {
        $activity = (object)['matchpairs' => "Owl|Bird\r\n\r\nOtter|Mammal\nBad\n|Missing\nEmpty|\nA|B|C"];
        $this->assertSame(2, collabmatch_count_total_pairs($activity));
    }

    /**
     * A learner without a completed attempt has no percentage yet.
     */
    public function test_no_finished_game(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $activity = $generator->create_module('collabmatch', ['course' => $course->id]);
        $student = $generator->create_user();
        $this->assertNull(collabmatch_calculate_user_percentage($activity, $student->id));
    }

    /**
     * Both learners should have a grade immediately after B finishes the game.
     */
    public function test_both_grades_after_second_player_finishes(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $activity = $generator->create_module('collabmatch', ['course' => $course->id]);
        $first = $generator->create_user();
        $second = $generator->create_user();
        foreach ([$first, $second] as $student) {
            $generator->enrol_user($student->id, $course->id, 'student');
        }

        // Begin after the invitation has been accepted.
        $gameid = $DB->insert_record('collabmatch_game', (object)[
            'collabmatchid' => $activity->id,
            'playera' => $first->id,
            'playerb' => $second->id,
            'currentturn' => $first->id,
            'status' => 'active',
            'timecreated' => time(),
            'timemodified' => time(),
        ]);

        $this->setUser($first);
        $result = submit_move::execute($activity->cmid, 'Owl', 'Bird');
        $this->assertSame('active', $result['status']);
        $this->assertEquals($second->id, $result['currentturn']);
        $this->assertNull(collabmatch_calculate_user_percentage($activity, $first->id));

        $this->setUser($second);
        $result = submit_move::execute($activity->cmid, 'Otter', 'Mammal');
        $this->assertSame('finished', $result['status']);
        $this->assertEquals(2, $DB->count_records('collabmatch_move', ['gameid' => $gameid, 'correct' => 1]));

        $this->setAdminUser();
        $itemid = $DB->get_field('grade_items', 'id', [
            'courseid' => $course->id,
            'itemtype' => 'mod',
            'itemmodule' => 'collabmatch',
            'iteminstance' => $activity->id,
            'itemnumber' => 0,
        ], MUST_EXIST);

        // Compare both stored grades with the plugin's individual calculation.
        $actual = [];
        foreach (['A' => $first, 'B' => $second] as $label => $student) {
            $score = collabmatch_calculate_user_percentage($activity, $student->id);
            $this->assertEquals(50, $score, "Calculated percentage for player $label");
            $grade = $DB->get_record('grade_grades', ['itemid' => $itemid, 'userid' => $student->id]);
            $actual[$label] = isset($grade->rawgrade) ? (float)$grade->rawgrade : null;
        }
        $this->assertSame(['A' => 50.0, 'B' => 50.0], $actual, 'Raw grades after the final move by B');
    }
}
