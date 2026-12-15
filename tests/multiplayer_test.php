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
 * Multiplayer permission checks for Collaborative Match.
 *
 * @package    mod_collabmatch
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_collabmatch;

use mod_collabmatch\external\expire_turn;
use mod_collabmatch\external\get_state;
use mod_collabmatch\external\invite_player;
use mod_collabmatch\external\join_game;
use mod_collabmatch\external\submit_move;

/**
 * Verify multiplayer permissions in an isolated course.
 *
 * @package    mod_collabmatch
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversNothing]
final class multiplayer_test extends \advanced_testcase {
    /**
     * Prepare two participants with independent roles for the activity.
     *
     * @param int $permission Student play capability override for this activity.
     * @return array Activity, student, partner and course.
     */
    private function prepare_players(int $permission = CAP_PROHIBIT): array {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $activity = $generator->create_module('collabmatch', ['course' => $course->id]);
        $student = $generator->create_user();
        $partner = $generator->create_user();
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST);
        $generator->enrol_user($student->id, $course->id, $roleid);
        $generator->enrol_user($partner->id, $course->id, 'teacher');
        $context = \context_module::instance($activity->cmid);
        if ($permission !== CAP_INHERIT) {
            assign_capability('mod/collabmatch:play', $permission, $roleid, $context->id, true);
        }
        $this->setUser($student);
        $this->assertTrue(has_capability('mod/collabmatch:view', $context));
        $this->assertSame($permission === CAP_INHERIT, has_capability('mod/collabmatch:play', $context));
        $this->assertTrue(has_capability('mod/collabmatch:play', $context, $partner->id));
        return [$activity, $student, $partner, $course];
    }

    /**
     * Model an existing invitation or game when a student's permission changes.
     *
     * @param string $status Invited or active game.
     * @return array Course module ID and game ID.
     */
    private function prepare_game(string $status): array {
        global $DB;

        [$activity, $student, $partner] = $this->prepare_players();
        $id = $DB->insert_record('collabmatch_game', (object)[
            'collabmatchid' => $activity->id,
            'playera' => $partner->id,
            'playerb' => $student->id,
            'currentturn' => $status === 'active' ? $student->id : $partner->id,
            'status' => $status,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
        return [$activity->cmid, $id];
    }

    /**
     * Confirm permission denial and compare the affected records.
     *
     * @param callable $action Gameplay action under test.
     */
    private function check_denial(callable $action): void {
        global $DB;

        $before = [];
        foreach (['collabmatch_game', 'collabmatch_move', 'grade_grades'] as $table) {
            $before[$table] = $DB->get_records($table, [], 'id');
        }
        $denied = false;
        try {
            $action();
        } catch (\required_capability_exception $exception) {
            $denied = true;
        }
        foreach ($before as $table => $rows) {
            $this->assertEquals($rows, $DB->get_records($table, [], 'id'), "Unexpected change in $table");
        }
        $this->assertTrue($denied, 'This action requires play permission.');
    }

    /**
     * A viewer cannot send an invitation.
     */
    public function test_viewer_cannot_invite(): void {
        [$activity, , $partner] = $this->prepare_players();
        $sink = $this->redirectMessages();
        $this->check_denial(fn() => invite_player::execute($activity->cmid, $partner->id));
        $this->assertCount(0, $sink->get_messages());
        $sink->close();
    }

    /**
     * A viewer cannot accept a pending invitation.
     */
    public function test_viewer_cannot_join(): void {
        [$cmid, $gameid] = $this->prepare_game('invited');
        $this->check_denial(fn() => join_game::execute($cmid, $gameid));
    }

    /**
     * A viewer cannot submit a move.
     */
    public function test_viewer_cannot_move(): void {
        [$cmid] = $this->prepare_game('active');
        $this->check_denial(fn() => submit_move::execute($cmid, 'Owl', 'Bird'));
    }

    /**
     * A viewer cannot pass the turn through the expiry action.
     */
    public function test_viewer_cannot_expire_turn(): void {
        [$cmid] = $this->prepare_game('active');
        $this->check_denial(fn() => expire_turn::execute($cmid));
    }

    /**
     * Invitations must target eligible participants.
     */
    public function test_no_invitation_to_viewer(): void {
        global $DB;

        [$activity, $student, $partner] = $this->prepare_players();
        $this->setUser($partner);
        $sink = $this->redirectMessages();
        $code = null;
        try {
            invite_player::execute($activity->cmid, $student->id);
        } catch (\moodle_exception $exception) {
            $code = $exception->errorcode;
        }
        $this->assertSame('invalidinvitee', $code);
        $this->assertFalse($DB->record_exists('collabmatch_game', ['collabmatchid' => $activity->id]));
        $this->assertCount(0, $sink->get_messages());
        $sink->close();
    }

    /**
     * Eligible players can invite and join. Other learners see no shared game.
     */
    public function test_invitation_join_and_private_state(): void {
        [$activity, $student, $partner, $course] = $this->prepare_players(CAP_INHERIT);
        $sink = $this->redirectMessages();
        $invite = invite_player::execute($activity->cmid, $partner->id);
        $this->assertSame('invited', $invite['status']);
        $sink->close();
        $this->setUser($partner);
        $joined = join_game::execute($activity->cmid, $invite['gameid']);
        $this->assertSame('active', $joined['status']);
        $state = get_state::execute($activity->cmid);
        $this->assertSame($invite['gameid'], $state['gameid']);
        $this->assertEquals($student->id, $state['currentturn']);

        $this->setAdminUser();
        $other = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($other->id, $course->id, 'student');
        $this->setUser($other);
        $state = get_state::execute($activity->cmid);
        $this->assertFalse($state['hasgame']);
        $this->assertSame(0, $state['gameid']);
        $this->assertSame(0, $state['currentturn']);
    }
}
