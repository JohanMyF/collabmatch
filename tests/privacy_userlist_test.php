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

use mod_collabmatch\privacy\provider;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/privacy_records.php');

/**
 * Check activity user lists and bulk deletion.
 *
 * @package    mod_collabmatch
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversNothing]
final class privacy_userlist_test extends \advanced_testcase {
    use privacy_records;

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
        $data = $this->prepare_records(['solo' => true, 'second' => true]);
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

        $data = $this->prepare_records(['second' => true]);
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
