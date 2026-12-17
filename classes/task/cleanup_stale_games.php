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
 * Scheduled task to clean up stale CollabMatch games.
 *
 * @package    mod_collabmatch
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_collabmatch\task;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/mod/collabmatch/lib.php');

/**
 * Class cleanup_stale_games
 *
 * Scheduled cleanup of stale games.
 *
 * This first version is intentionally conservative.
 *
 * It deletes:
 * 1. invited games older than 48 hours
 * 2. active/waiting games with no moves ever made, older than 7 days
 * 3. active/waiting games with a recorded last move older than 14 days
 *
 * Each batch rechecks expiry before deleting games and their associated moves.
 *
 * @package mod_collabmatch
 */
class cleanup_stale_games extends \core\task\scheduled_task {
    /** @var int Maximum number of candidate games in a transaction. */
    private const BATCH_SIZE = 500;

    /**
     * Human-readable task name shown in the Moodle scheduled tasks UI.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('cleanupstalegamestask', 'mod_collabmatch');
    }

    /**
     * Run the cleanup.
     *
     * @return void
     */
    public function execute(): void {
        global $DB;

        $now = time();
        $expiry = "(status = ? AND timecreated < ?)
                OR (status IN (?, ?) AND (
                       (lastmovetime = 0 AND timecreated < ?)
                    OR (lastmovetime > 0 AND lastmovetime < ?)
                ))";
        $params = [
            'invited',
            $now - 2 * DAYSECS,
            'active',
            'waiting',
            $now - 7 * DAYSECS,
            $now - 14 * DAYSECS,
        ];

        $lastid = 0;
        $deleted = 0;
        do {
            $games = $DB->get_records_select(
                'collabmatch_game',
                "id > ? AND ($expiry)",
                array_merge([$lastid], $params),
                'id ASC',
                'id',
                0,
                self::BATCH_SIZE
            );
            if (!$games) {
                break;
            }

            $lastid = (int)array_key_last($games);
            $deleted += $this->delete_expired_batch(array_keys($games), $expiry, $params);
        } while (count($games) === self::BATCH_SIZE);

        mtrace('CollabMatch cleanup removed ' . $deleted . ' stale games.');
    }

    /**
     * Recheck each candidate and preserve moves for any games that resumed.
     *
     * @param int[] $ids Candidate game IDs.
     * @param string $expiry Expiry conditions for this run.
     * @param array $params Positional parameters for the expiry conditions.
     * @return int Number of candidate games no longer present.
     */
    private function delete_expired_batch(array $ids, string $expiry, array $params): int {
        global $DB;

        $transaction = $DB->start_delegated_transaction();
        try {
            // Delete conditionally before touching moves, as a player may have just resumed a game.
            [$insql, $idparams] = $DB->get_in_or_equal($ids);
            $DB->delete_records_select(
                'collabmatch_game',
                "id $insql AND ($expiry)",
                array_merge($idparams, $params)
            );
            $remaining = $DB->get_records_list('collabmatch_game', 'id', $ids, '', 'id');
            $removed = array_diff($ids, array_keys($remaining));
            if ($removed) {
                $DB->delete_records_list('collabmatch_move', 'gameid', array_values($removed));
            }
            $transaction->allow_commit();
            return count($removed);
        } catch (\Throwable $exception) {
            $transaction->rollback($exception);
            throw $exception;
        }
    }
}
