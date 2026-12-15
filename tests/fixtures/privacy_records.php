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

/**
 * Shared synthetic activity and learner records for privacy tests.
 *
 * @package    mod_collabmatch
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
trait privacy_records {
    /**
     * Seed a separate test course, two people and one or two activities.
     *
     * @param array $options Use 'solo' for a single player and 'second' to add another activity.
     * @return \stdClass Test records and approved scope.
     */
    private function prepare_records(array $options = []): \stdClass {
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
            'game' => $this->seed_game($activity->id, $peter, !empty($options['solo']) ? null : $mary),
        ];
        if (!empty($options['second'])) {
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
}
