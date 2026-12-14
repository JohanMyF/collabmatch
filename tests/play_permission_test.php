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
 * Single-player permission checks for Collaborative Match.
 *
 * @package    mod_collabmatch
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_collabmatch;

use mod_collabmatch\external\start_single_player;

/**
 * Check single-player access in Moodle's isolated PHPUnit database.
 *
 * @package    mod_collabmatch
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversNothing]
final class play_permission_test extends \advanced_testcase {
    /**
     * Enrol one student and optionally prohibit play for this activity only.
     *
     * @param bool $viewonly Whether to prohibit play.
     * @return \stdClass Activity under test.
     */
    private function prepare_activity(bool $viewonly): \stdClass {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $activity = $generator->create_module('collabmatch', ['course' => $course->id]);
        $student = $generator->create_user();
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST);
        $generator->enrol_user($student->id, $course->id, $roleid);
        $context = \context_module::instance($activity->cmid);
        if ($viewonly) {
            assign_capability('mod/collabmatch:play', CAP_PROHIBIT, $roleid, $context->id, true);
        }
        $this->setUser($student);
        $this->assertTrue(has_capability('mod/collabmatch:view', $context));
        $this->assertSame(!$viewonly, has_capability('mod/collabmatch:play', $context));
        return $activity;
    }

    /**
     * A student with play permission can start a solo game.
     */
    public function test_player_can_start(): void {
        global $DB, $USER;

        $activity = $this->prepare_activity(false);
        $result = start_single_player::execute($activity->cmid);
        $this->assertTrue($result['success']);
        $this->assertSame('active', $result['status']);
        $this->assertTrue($DB->record_exists('collabmatch_game', [
            'id' => $result['gameid'],
            'collabmatchid' => $activity->id,
            'playera' => $USER->id,
        ]));
    }

    /**
     * A viewing student denied play must leave games, moves and grades unchanged.
     */
    public function test_view_only_cannot_start(): void {
        global $DB;

        $activity = $this->prepare_activity(true);
        $tables = ['collabmatch_game', 'collabmatch_move', 'grade_grades'];
        $before = [];
        foreach ($tables as $table) {
            $before[$table] = $DB->get_records($table, [], 'id');
        }
        $denied = false;
        try {
            start_single_player::execute($activity->cmid);
        } catch (\required_capability_exception $exception) {
            $denied = true;
        }
        $this->assertTrue($denied, 'Starting a solo game must require play permission.');
        foreach ($tables as $table) {
            $this->assertEquals($before[$table], $DB->get_records($table, [], 'id'), "Unexpected change in $table");
        }
    }
}
