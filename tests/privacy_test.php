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

use core_privacy\local\request\writer;
use mod_collabmatch\privacy\provider;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/privacy_records.php');

/**
 * Exercise CollabMatch exports and deletion with synthetic records.
 *
 * @package    mod_collabmatch
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversNothing]
final class privacy_test extends \advanced_testcase {
    use privacy_records;

    /**
     * Find both activities holding Peter's data.
     */
    public function test_find_activity_contexts(): void {
        $data = $this->prepare_records(['second' => true]);
        $ids = provider::get_contexts_for_userid($data->peter->id)->get_contextids();
        $this->assertEqualsCanonicalizing([$data->context->id, $data->othercontext->id], array_values($ids));
    }

    /**
     * Export Peter's own move in the approved activity.
     */
    public function test_export_own_move(): void {
        $data = $this->prepare_records(['second' => true]);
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

        $data = $this->prepare_records(['solo' => true]);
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

        $data = $this->prepare_records(['second' => true]);
        $key = ['id' => $data->othergame];
        $before = $DB->get_record('collabmatch_game', $key, '*', MUST_EXIST);
        $moves = $DB->get_records('collabmatch_move', ['gameid' => $data->othergame], 'id');
        $this->assertCount(2, $moves);
        provider::delete_data_for_user($data->scope);
        $this->assertEquals($before, $DB->get_record('collabmatch_game', $key, '*', MUST_EXIST));
        $this->assertEquals($moves, $DB->get_records('collabmatch_move', ['gameid' => $data->othergame], 'id'));
    }
}
