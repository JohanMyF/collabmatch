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
 * Privacy checks for Collaborative Match.
 *
 * @package    mod_collabmatch
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_collabmatch;

use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\writer;
use mod_collabmatch\privacy\provider;

/**
 * Exercise CollabMatch exports and deletion with synthetic records.
 *
 * @package    mod_collabmatch
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversNothing]
final class privacy_test extends \advanced_testcase {
    /**
     * Seed a separate test course, two people and one or two activities.
     *
     * @param bool $solo Whether the first game is single-player.
     * @param bool $second Whether to include a second activity.
     * @return \stdClass Test records and approved scope.
     */
    private function prepare_records(bool $solo = false, bool $second = false): \stdClass {
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $peter = $generator->create_user(['firstname' => 'Peter', 'lastname' => 'Testlearner']);
        $mary = $generator->create_user(['firstname' => 'Mary', 'lastname' => 'Testpartner']);
        foreach ([$peter, $mary] as $user) {
            $generator->enrol_user($user->id, $course->id, 'student');
        }
        $activity = $generator->create_module('collabmatch', ['course' => $course->id]);
        $context = \context_module::instance($activity->cmid);
        $data = (object)[
            'peter' => $peter,
            'mary' => $mary,
            'context' => $context,
            'scope' => new approved_contextlist($peter, 'mod_collabmatch', [$context->id]),
            'game' => $this->seed_game($activity->id, $peter, $solo ? null : $mary),
        ];
        if ($second) {
            $other = $generator->create_module('collabmatch', ['course' => $course->id, 'name' => 'Other activity']);
            $data->othergame = $this->seed_game($other->id, $peter, $mary);
            $data->othercontext = \context_module::instance($other->cmid);
        }
        return $data;
    }

    /**
     * Store representative gameplay records without relying on the browser.
     *
     * @param int $activityid Activity instance.
     * @param \stdClass $peter First learner.
     * @param \stdClass|null $mary Optional partner.
     * @return int Game ID.
     */
    private function seed_game(int $activityid, \stdClass $peter, ?\stdClass $mary): int {
        global $DB;

        $gameid = $DB->insert_record('collabmatch_game', (object)[
            'collabmatchid' => $activityid,
            'playera' => $peter->id,
            'playerb' => $mary->id ?? 0,
            'currentturn' => $peter->id,
            'lastplayer' => $mary->id ?? $peter->id,
            'lastmove' => $mary ? 'Otter -> Mammal' : 'Owl -> Bird',
            'lastmovetime' => time(),
            'status' => 'finished',
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
        $moves = [$peter->id => 'Owl -> Bird'];
        if ($mary) {
            $moves[$mary->id] = 'Otter -> Mammal';
        }
        foreach ($moves as $userid => $choice) {
            $DB->insert_record('collabmatch_move', (object)[
                'gameid' => $gameid,
                'userid' => $userid,
                'choice' => $choice,
                'correct' => 1,
                'timecreated' => time(),
            ]);
        }
        return $gameid;
    }

    /**
     * Find both activities holding Peter's data.
     */
    public function test_find_activity_contexts(): void {
        $data = $this->prepare_records(false, true);
        $ids = provider::get_contexts_for_userid($data->peter->id)->get_contextids();
        $this->assertEqualsCanonicalizing([$data->context->id, $data->othercontext->id], array_values($ids));
    }

    /**
     * Export Peter's own move in the approved activity.
     */
    public function test_export_own_move(): void {
        $data = $this->prepare_records(false, true);
        provider::export_user_data($data->scope);
        $path = [get_string('privacy:collabmatchdata', 'mod_collabmatch')];
        $export = writer::with_context($data->context)->get_data($path);
        $this->assertCount(1, $export->moves);
        $this->assertSame('Owl -> Bird', $export->moves[0]->choice);
        $this->assertTrue($export->moves[0]->correct);
        $this->assertFalse(writer::with_context($data->othercontext)->has_any_data());
    }

    /**
     * Apply a conservative policy for partner details in the personal export.
     */
    public function test_export_excludes_partner_details(): void {
        $data = $this->prepare_records();
        provider::export_user_data($data->scope);
        $path = [get_string('privacy:collabmatchdata', 'mod_collabmatch')];
        $export = writer::with_context($data->context)->get_data($path);
        $this->assertCount(1, $export->games);
        $game = $export->games[0];
        $this->assertNotEquals($data->mary->id, $game->playerb ?? null);
        $this->assertNotEquals($data->mary->id, $game->lastplayer ?? null);
        $this->assertStringNotContainsString('Otter -> Mammal', (string)($game->lastmove ?? ''));
    }

    /**
     * Delete a solo game and its moves.
     */
    public function test_delete_solo_game(): void {
        global $DB;

        $data = $this->prepare_records(true);
        provider::delete_data_for_user($data->scope);
        $this->assertFalse($DB->record_exists('collabmatch_game', ['id' => $data->game]));
        $this->assertFalse($DB->record_exists('collabmatch_move', ['gameid' => $data->game]));
    }

    /**
     * Remove Peter's references and moves from a shared game.
     */
    public function test_delete_shared_player(): void {
        global $DB;

        $data = $this->prepare_records();
        provider::delete_data_for_user($data->scope);
        $game = $DB->get_record('collabmatch_game', ['id' => $data->game], '*', MUST_EXIST);
        $this->assertEquals(0, $game->playera);
        $this->assertEquals(0, $game->currentturn);
        $this->assertFalse($DB->record_exists('collabmatch_move', ['gameid' => $data->game, 'userid' => $data->peter->id]));
        $this->assertEmpty(provider::get_contexts_for_userid($data->peter->id)->get_contextids());
    }

    /**
     * Keep Mary's own move intact.
     */
    public function test_preserve_partner_move(): void {
        global $DB;

        $data = $this->prepare_records();
        $key = ['gameid' => $data->game, 'userid' => $data->mary->id];
        $before = $DB->get_record('collabmatch_move', $key, '*', MUST_EXIST);
        provider::delete_data_for_user($data->scope);
        $this->assertEquals($before, $DB->get_record('collabmatch_move', $key, '*', MUST_EXIST));
        $this->assertEquals($data->mary->id, $DB->get_field('collabmatch_game', 'playerb', ['id' => $data->game]));
    }

    /**
     * Remove the former player's name from a stored timeout message.
     */
    public function test_remove_timeout_name(): void {
        global $DB;

        $data = $this->prepare_records();
        $name = fullname($data->peter);
        $message = get_string('turnexpiredmessage', 'mod_collabmatch', $name);
        $this->assertStringContainsString($name, $message);
        $DB->update_record('collabmatch_game', (object)[
            'id' => $data->game,
            'status' => 'active',
            'lastplayer' => $data->peter->id,
            'currentturn' => $data->mary->id,
            'lastmove' => $message,
        ]);
        provider::delete_data_for_user($data->scope);
        $game = $DB->get_record('collabmatch_game', ['id' => $data->game], '*', MUST_EXIST);
        $this->assertEquals(0, $game->lastplayer);
        $this->assertStringNotContainsString($name, (string)$game->lastmove);
    }

    /**
     * Delete all participants' games and moves in an activity.
     */
    public function test_delete_all_in_activity(): void {
        global $DB;

        $data = $this->prepare_records();
        provider::delete_data_for_all_users_in_context($data->context);
        $this->assertFalse($DB->record_exists('collabmatch_game', ['id' => $data->game]));
        $this->assertFalse($DB->record_exists('collabmatch_move', ['gameid' => $data->game]));
    }

    /**
     * Preserve the second activity when deleting in the first.
     */
    public function test_deletion_stays_in_scope(): void {
        global $DB;

        $data = $this->prepare_records(false, true);
        $key = ['id' => $data->othergame];
        $before = $DB->get_record('collabmatch_game', $key, '*', MUST_EXIST);
        $moves = $DB->get_records('collabmatch_move', ['gameid' => $data->othergame], 'id');
        $this->assertCount(2, $moves);
        provider::delete_data_for_user($data->scope);
        $this->assertEquals($before, $DB->get_record('collabmatch_game', $key, '*', MUST_EXIST));
        $this->assertEquals($moves, $DB->get_records('collabmatch_move', ['gameid' => $data->othergame], 'id'));
    }

    /**
     * Confirm that Moodle can recognise the provider by its user-list interface.
     */
    public function test_userlist_interface(): void {
        $this->assertTrue(
            is_a(provider::class, \core_privacy\local\request\core_userlist_provider::class, true),
            'CollabMatch must implement core_userlist_provider.'
        );
    }

    /**
     * List only participants in the requested activity, even within the same course.
     */
    public function test_list_activity_users(): void {
        $data = $this->prepare_records(true, true);
        $first = new \core_privacy\local\request\userlist($data->context, 'mod_collabmatch');
        $second = new \core_privacy\local\request\userlist($data->othercontext, 'mod_collabmatch');
        provider::get_users_in_context($first);
        provider::get_users_in_context($second);
        $this->assertEqualsCanonicalizing([$data->peter->id], array_values($first->get_userids()));
        $this->assertEqualsCanonicalizing([$data->peter->id, $data->mary->id], array_values($second->get_userids()));
    }

    /**
     * Delete two approved participants while preserving Mary's move and player slot.
     */
    public function test_bulk_preserves_unlisted_partner(): void {
        global $DB;

        $data = $this->prepare_records();
        $third = $this->getDataGenerator()->create_user();
        $key = ['id' => $data->game];
        $activityid = $DB->get_field('collabmatch_game', 'collabmatchid', $key, MUST_EXIST);
        $solo = $this->seed_game($activityid, $third, null);
        $marykey = ['gameid' => $data->game, 'userid' => $data->mary->id];
        $before = $DB->get_record('collabmatch_move', $marykey, '*', MUST_EXIST);
        $approved = new \core_privacy\local\request\approved_userlist(
            $data->context,
            'mod_collabmatch',
            [$data->peter->id, $third->id]
        );
        provider::delete_data_for_users($approved);
        $game = $DB->get_record('collabmatch_game', $key, '*', MUST_EXIST);
        $this->assertEquals(0, $game->playera);
        $this->assertEquals(0, $game->currentturn);
        $this->assertEquals($data->mary->id, $game->playerb);
        $this->assertEquals($before, $DB->get_record('collabmatch_move', $marykey, '*', MUST_EXIST));
        $this->assertFalse($DB->record_exists('collabmatch_move', ['gameid' => $data->game, 'userid' => $data->peter->id]));
        $this->assertFalse($DB->record_exists('collabmatch_game', ['id' => $solo]));
        $this->assertFalse($DB->record_exists('collabmatch_move', ['gameid' => $solo]));
        $remaining = new \core_privacy\local\request\userlist($data->context, 'mod_collabmatch');
        provider::get_users_in_context($remaining);
        $this->assertEqualsCanonicalizing([$data->mary->id], array_values($remaining->get_userids()));
    }

    /**
     * Remove both partners from one activity and leave their other activity intact.
     */
    public function test_bulk_stays_in_activity(): void {
        global $DB;

        $data = $this->prepare_records(false, true);
        $key = ['id' => $data->othergame];
        $before = $DB->get_record('collabmatch_game', $key, '*', MUST_EXIST);
        $moves = $DB->get_records('collabmatch_move', ['gameid' => $data->othergame], 'id');
        $this->assertCount(2, $moves);
        $approved = new \core_privacy\local\request\approved_userlist(
            $data->context,
            'mod_collabmatch',
            [$data->mary->id, $data->peter->id]
        );
        provider::delete_data_for_users($approved);
        $this->assertFalse($DB->record_exists('collabmatch_game', ['id' => $data->game]));
        $this->assertFalse($DB->record_exists('collabmatch_move', ['gameid' => $data->game]));
        $this->assertEquals($before, $DB->get_record('collabmatch_game', $key, '*', MUST_EXIST));
        $this->assertEquals($moves, $DB->get_records('collabmatch_move', ['gameid' => $data->othergame], 'id'));
    }
}
