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
 * Activity isolation checks for Collaborative Match.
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
 * Exercise identically named activities against Moodle's isolated test database.
 *
 * @package    mod_collabmatch
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversNothing]
final class activity_isolation_test extends \advanced_testcase {
    /**
     * Give each simulated request its own page and restore the calling environment.
     *
     * @param callable $operation External function call.
     * @return array External function response.
     */
    private function activity_request(callable $operation): array {
        global $PAGE, $COURSE;

        $originalpage = $PAGE;
        $originalcourse = $COURSE;
        try {
            $PAGE = new \moodle_page();
            return $operation();
        } finally {
            $PAGE = $originalpage;
            $COURSE = $originalcourse;
        }
    }

    /**
     * A learner plays three games with identical titles, two in the same course.
     */
    public function test_identical_names_keep_games_and_grades_separate(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $student = $generator->create_user();
        $first = $generator->create_course();
        $second = $generator->create_course();
        foreach ([$first, $second] as $course) {
            $generator->enrol_user($student->id, $course->id, 'student');
        }

        $activities = [];
        foreach ([$first, $first, $second] as $course) {
            $activities[] = $generator->create_module('collabmatch', [
                'course' => $course->id,
                'name' => 'Animal groups',
                'grade' => 100,
            ]);
        }

        $this->setUser($student);
        $games = [];
        foreach ($activities as $activity) {
            $game = $this->activity_request(
                fn() => external\start_single_player::execute($activity->cmid)
            );
            $games[] = $game['gameid'];
        }
        $this->assertCount(3, array_unique($games));

        // Interleave moves so that selecting the newest game globally would fail.
        $answers = [['Bird', 'Mammal'], ['Bird', 'Bird'], ['Mammal', 'Bird']];
        foreach ($activities as $index => $activity) {
            $state = $this->activity_request(
                fn() => external\get_state::execute($activity->cmid)
            );
            $this->assertEquals($games[$index], $state['gameid']);
            $this->activity_request(
                fn() => submit_move::execute($activity->cmid, 'Owl', $answers[$index][0])
            );
        }
        foreach ($activities as $index => $activity) {
            $result = $this->activity_request(
                fn() => submit_move::execute($activity->cmid, 'Otter', $answers[$index][1])
            );
            $this->assertSame('finished', $result['status']);
        }

        $this->setAdminUser();
        $expected = [100, 50, 0];
        foreach ($activities as $index => $activity) {
            $this->assertEquals(2, $DB->count_records('collabmatch_move', ['gameid' => $games[$index]]));
            $score = collabmatch_calculate_user_percentage($activity, $student->id);
            $this->assertNotNull($score);
            $this->assertEquals($expected[$index], $score);
            collabmatch_update_grades($activity);
        }
        foreach ($activities as $index => $activity) {
            $itemid = $DB->get_field('grade_items', 'id', [
                'courseid' => $activity->course,
                'itemtype' => 'mod',
                'itemmodule' => 'collabmatch',
                'iteminstance' => $activity->id,
                'itemnumber' => 0,
            ], MUST_EXIST);
            $grade = $DB->get_field('grade_grades', 'rawgrade', [
                'itemid' => $itemid,
                'userid' => $student->id,
            ], MUST_EXIST);
            $this->assertNotNull($grade);
            $this->assertEquals($expected[$index], $grade);
        }
    }
}
