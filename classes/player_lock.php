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
 * Coordinate changes made by concurrent CollabMatch requests.
 *
 * @package    mod_collabmatch
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_collabmatch;

/**
 * Protect a player's state within a single activity across Moodle sessions.
 *
 * @package    mod_collabmatch
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class player_lock {
    /**
     * Read mutable state and commit the change while holding all required locks.
     *
     * @param int $activityid CollabMatch instance ID.
     * @param int[] $userids Players whose requests must be serialised.
     * @param callable $operation Operation returning an external API response.
     * @return array External API response.
     * @throws \moodle_exception If the lock could not be acquired.
     */
    public static function run(int $activityid, array $userids, callable $operation): array {
        $factory = \core\lock\lock_config::get_lock_factory('mod_collabmatch_player');
        // Reciprocal invitations must take both locks in the same order.
        $userids = array_unique($userids);
        sort($userids, SORT_NUMERIC);
        $locks = [];
        try {
            foreach ($userids as $userid) {
                $lock = $factory->get_lock($activityid . '_' . $userid, 5);
                if (!$lock) {
                    throw new \moodle_exception('locktimeout');
                }
                $locks[] = $lock;
            }
            return $operation();
        } finally {
            foreach (array_reverse($locks) as $heldlock) {
                $heldlock->release();
            }
        }
    }
}
