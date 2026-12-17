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
 * Endurance checks for Collaborative Match.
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
 * Exercise repeated play and cleanup against Moodle's isolated test database.
 *
 * @package    mod_collabmatch
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversNothing]
final class endurance_test extends \advanced_testcase {
    /**
     * Create a two-question activity and sign in an enrolled learner.
     *
     * @return \stdClass Activity instance.
     */
    private function prepare_activity(): \stdClass {
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $activity = $generator->create_module('collabmatch', ['course' => $course->id]);
        $student = $generator->create_user();
        $generator->enrol_user($student->id, $course->id, 'student');
        $this->setUser($student);
        return $activity;
    }

    /**
     * A hundred complete solo games should produce exactly two moves each.
     */
    public function test_repeated_games(): void {
        global $DB;

        $activity = $this->prepare_activity();
        for ($i = 0; $i < 100; $i++) {
            $game = external\start_single_player::execute($activity->cmid);
            submit_move::execute($activity->cmid, 'Owl', 'Bird');
            $result = submit_move::execute($activity->cmid, 'Otter', 'Mammal');
            $this->assertSame('finished', $result['status']);
            $this->assertEquals(2, $DB->count_records('collabmatch_move', ['gameid' => $game['gameid']]));
        }
        $this->assertEquals(100, $DB->count_records('collabmatch_game'));
        $this->assertEquals(200, $DB->count_records('collabmatch_move'));
        $this->assertEquals(100, collabmatch_calculate_user_percentage($activity, $game['currentturn']));
    }

    /**
     * Sequential retries and state checks should leave one game and one move.
     */
    public function test_repeated_requests(): void {
        global $DB;

        $activity = $this->prepare_activity();
        $game = external\start_single_player::execute($activity->cmid);
        submit_move::execute($activity->cmid, 'Owl', 'Bird');
        $before = $DB->get_records('collabmatch_game');
        for ($i = 0; $i < 100; $i++) {
            $state = external\get_state::execute($activity->cmid);
            $this->assertSame($game['gameid'], $state['gameid']);
        }
        $this->assertEquals($before, $DB->get_records('collabmatch_game'));
        for ($i = 0; $i < 10; $i++) {
            $retry = external\start_single_player::execute($activity->cmid);
            $this->assertSame($game['gameid'], $retry['gameid']);
            try {
                submit_move::execute($activity->cmid, 'Owl', 'Bird');
                $this->fail('A repeated move was accepted.');
            } catch (\moodle_exception $exception) {
                $this->assertSame('itemalreadyused', $exception->errorcode);
            }
        }
        $this->assertEquals(1, $DB->count_records('collabmatch_game'));
        $this->assertEquals(1, $DB->count_records('collabmatch_move'));
    }

    /**
     * Remove expired records twice while preserving current games and finished history.
     */
    public function test_cleanup_twice(): void {
        global $DB, $USER;

        $activity = $this->prepare_activity();
        $userid = $USER->id;
        $this->setAdminUser();
        $old = time() - 30 * DAYSECS;
        $now = time();
        $keep = [];
        $moves = [];
        $cases = [
            ['invited', $old, 0, false],
            ['waiting', $old, 0, false],
            ['active', $old, $old, false],
            ['invited', $now, 0, true],
            ['waiting', $now, 0, true],
            ['active', $old, $now, true],
            ['finished', $old, $old, true],
        ];
        foreach ($cases as [$status, $created, $last, $retain]) {
            $id = $DB->insert_record('collabmatch_game', [
                'collabmatchid' => $activity->id,
                'playera' => $userid,
                'playerb' => 0,
                'status' => $status,
                'timecreated' => $created,
                'timemodified' => $last ? $last : $created,
                'lastmovetime' => $last,
            ]);
            if ($retain) {
                $keep[] = $id;
            }
            if ($last) {
                $moveid = $DB->insert_record('collabmatch_move', [
                    'gameid' => $id,
                    'userid' => $userid,
                    'choice' => 'Owl -> Bird',
                    'correct' => 1,
                    'timecreated' => $last,
                ]);
                if ($retain) {
                    $moves[] = $moveid;
                }
            }
        }
        $task = new task\cleanup_stale_games();
        for ($i = 0; $i < 2; $i++) {
            ob_start();
            try {
                $task->execute();
            } finally {
                ob_end_clean();
            }
            $this->assertEquals($keep, $DB->get_fieldset_select('collabmatch_game', 'id', '1 = 1 ORDER BY id'));
            $this->assertEquals($moves, $DB->get_fieldset_select('collabmatch_move', 'id', '1 = 1 ORDER BY id'));
        }
    }
}
