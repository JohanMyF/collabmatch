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
 * Privacy provider for mod_collabmatch.
 *
 * Strategy:
 * - Single-player data for the requesting user is deleted completely.
 * - Two-player shared game rows are retained, but the requesting user's ID
 *   is anonymised to 0 in shared game fields.
 * - Move rows owned by the requesting user are deleted.
 *
 * @package    mod_collabmatch
 * @category   privacy
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_collabmatch\privacy;

use context;
use context_module;
use core_privacy\local\metadata\collection;
use core_privacy\local\metadata\provider as metadata_provider;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\core_userlist_provider;
use core_privacy\local\request\helper;
use core_privacy\local\request\plugin\provider as request_provider;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use dml_exception;
use stdClass;

/**
 * Privacy provider implementation for CollabMatch.
 */
class provider implements core_userlist_provider, metadata_provider, request_provider {
    /**
     * Describe the personal data stored by the plugin.
     *
     * @param collection $collection
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('collabmatch_game', [
            'playera' => 'privacy:metadata:collabmatch_game:playera',
            'playerb' => 'privacy:metadata:collabmatch_game:playerb',
            'currentturn' => 'privacy:metadata:collabmatch_game:currentturn',
            'lastplayer' => 'privacy:metadata:collabmatch_game:lastplayer',
            'lastmove' => 'privacy:metadata:collabmatch_game:lastmove',
            'lastmovetime' => 'privacy:metadata:collabmatch_game:lastmovetime',
            'timecreated' => 'privacy:metadata:collabmatch_game:timecreated',
            'timemodified' => 'privacy:metadata:collabmatch_game:timemodified',
        ], 'privacy:metadata:collabmatch_game');

        $collection->add_database_table('collabmatch_move', [
            'userid' => 'privacy:metadata:collabmatch_move:userid',
            'choice' => 'privacy:metadata:collabmatch_move:choice',
            'correct' => 'privacy:metadata:collabmatch_move:correct',
            'timecreated' => 'privacy:metadata:collabmatch_move:timecreated',
        ], 'privacy:metadata:collabmatch_move');

        $collection->link_subsystem('core_grades', 'privacy:metadata:core_grades');

        return $collection;
    }
    /**
     * Delete all user data for all users in the specified context.
     *
     * @param \context $context The context to delete data from.
     * @throws \dml_exception
     */
    public static function delete_data_for_all_users_in_context(\context $context): void {
        global $DB;

        if (!$context instanceof \context_module) {
            return;
        }

        $cm = get_coursemodule_from_id('collabmatch', $context->instanceid, 0, false, MUST_EXIST);
        $collabmatchid = (int) $cm->instance;

        $games = $DB->get_records('collabmatch_game', ['collabmatchid' => $collabmatchid], '', 'id');

        if ($games) {
            $gameids = array_keys($games);
            [$insql, $params] = $DB->get_in_or_equal($gameids, SQL_PARAMS_QM);

            $DB->delete_records_select('collabmatch_move', "gameid $insql", $params);
        }

        $DB->delete_records('collabmatch_game', ['collabmatchid' => $collabmatchid]);
    }


    /**
     * Get the list of contexts containing user data for the specified user.
     *
     * @param int $userid
     * @return contextlist
     * @throws dml_exception
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $contextlist = new contextlist();

        $sql = "SELECT DISTINCT ctx.id
                  FROM {context} ctx
                  JOIN {course_modules} cm
                    ON cm.id = ctx.instanceid
                   AND ctx.contextlevel = :contextmodule
                  JOIN {modules} m
                    ON m.id = cm.module
                  JOIN {collabmatch} c
                    ON c.id = cm.instance
                 WHERE m.name = :modname
                   AND (
                        EXISTS (
                            SELECT 1
                              FROM {collabmatch_game} g
                             WHERE g.collabmatchid = c.id
                               AND (g.playera = :userid1 OR g.playerb = :userid2
                                    OR g.currentturn = :userid3 OR g.lastplayer = :userid4)
                        )
                        OR EXISTS (
                            SELECT 1
                              FROM {collabmatch_game} g
                              JOIN {collabmatch_move} mv
                                ON mv.gameid = g.id
                             WHERE g.collabmatchid = c.id
                               AND mv.userid = :userid5
                        )
                   )";

        $params = [
            'contextmodule' => CONTEXT_MODULE,
            'modname' => 'collabmatch',
            'userid1' => $userid,
            'userid2' => $userid,
            'userid3' => $userid,
            'userid4' => $userid,
            'userid5' => $userid,
        ];

        $contextlist->add_from_sql($sql, $params);

        return $contextlist;
    }

    /**
     * Export user data for the approved contexts.
     *
     * @param approved_contextlist $contextlist
     * @throws dml_exception
     */
    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;

        $userid = $contextlist->get_user()->id;

        [$modulecontexts, $instanceids] = self::approved_modules($contextlist);

        if (!$instanceids) {
            return;
        }

        [$cminsql, $cmparams] = $DB->get_in_or_equal($instanceids, SQL_PARAMS_QM);

        $cms = $DB->get_records_select(
            'course_modules',
            "id $cminsql",
            $cmparams,
            '',
            'id, instance'
        );

        if (!$cms) {
            return;
        }

        [$collabmatches, $gamesbyactivity, $movesbyactivity] = self::load_export_records($cms, $userid);

        foreach ($cms as $cm) {
            $cmid = (int)$cm->id;
            $collabmatchid = (int)$cm->instance;

            if (!isset($modulecontexts[$cmid]) || !isset($collabmatches[$collabmatchid])) {
                continue;
            }

            $context = $modulecontexts[$cmid];
            $collabmatch = $collabmatches[$collabmatchid];
            $activitygames = $gamesbyactivity[$collabmatchid] ?? [];
            $activitymoves = $movesbyactivity[$collabmatchid] ?? [];

            $exportgames = self::export_games($activitygames, $userid);
            $exportmoves = self::export_moves($activitymoves);

            $data = (object) [
                'activityname' => format_string($collabmatch->name, true, ['context' => $context]),
                'games' => array_values($exportgames),
                'moves' => array_values($exportmoves),
            ];

            $subcontext = [
                get_string('privacy:collabmatchdata', 'mod_collabmatch'),
            ];

            helper::export_context_files($context, $contextlist->get_user());
            writer::with_context($context)->export_data($subcontext, $data);
        }
    }

    /**
     * Select the module contexts from the approved export request.
     *
     * @param approved_contextlist $contextlist Approved export contexts.
     * @return array Module contexts and their course module IDs.
     */
    private static function approved_modules(approved_contextlist $contextlist): array {
        $modulecontexts = [];
        $instanceids = [];
        foreach ($contextlist->get_contexts() as $context) {
            if (!$context instanceof context_module) {
                continue;
            }

            $modulecontexts[(int)$context->instanceid] = $context;
            $instanceids[] = (int)$context->instanceid;
        }

        return [$modulecontexts, $instanceids];
    }

    /**
     * Load activity records and group the requesting user's games and moves by activity.
     *
     * @param array $cms Course modules in the approved contexts.
     * @param int $userid User requesting the export.
     * @return array Activities, games and moves indexed by activity ID.
     * @throws dml_exception
     */
    private static function load_export_records(array $cms, int $userid): array {
        global $DB;

        $collabmatchids = [];
        foreach ($cms as $cm) {
            $collabmatchids[(int)$cm->instance] = (int)$cm->instance;
        }

        [$collabinsql, $collabparams] = $DB->get_in_or_equal(array_values($collabmatchids), SQL_PARAMS_QM);

        $collabmatches = $DB->get_records_select(
            'collabmatch',
            "id $collabinsql",
            $collabparams
        );

        $gamesql = "SELECT *
                      FROM {collabmatch_game}
                     WHERE collabmatchid $collabinsql
                       AND (playera = ? OR playerb = ? OR currentturn = ? OR lastplayer = ?)
                  ORDER BY id ASC";
        $gameparams = array_merge($collabparams, [$userid, $userid, $userid, $userid]);
        $games = $DB->get_records_sql($gamesql, $gameparams);

        $movesql = "SELECT mv.*, g.collabmatchid
                      FROM {collabmatch_move} mv
                      JOIN {collabmatch_game} g
                        ON g.id = mv.gameid
                     WHERE g.collabmatchid $collabinsql
                       AND mv.userid = ?
                  ORDER BY mv.id ASC";
        $moveparams = array_merge($collabparams, [$userid]);
        $moves = $DB->get_records_sql($movesql, $moveparams);

        $gamesbyactivity = [];
        foreach ($games as $game) {
            $gamesbyactivity[(int)$game->collabmatchid][] = $game;
        }

        $movesbyactivity = [];
        foreach ($moves as $move) {
            $movesbyactivity[(int)$move->collabmatchid][] = $move;
        }

        return [$collabmatches, $gamesbyactivity, $movesbyactivity];
    }

    /**
     * Hide partner identifiers and last moves belonging to other players.
     *
     * @param array $activitygames Games for this activity.
     * @param int $userid User requesting the export.
     * @return array Game summaries for the export.
     */
    private static function export_games(array $activitygames, int $userid): array {
        $exportgames = [];
        $you = get_string('privacy:you', 'mod_collabmatch');
        foreach ($activitygames as $game) {
            // Only include the requesting user's role and their own last move.
            $ownlastmove = (int)$game->lastplayer === (int)$userid;
            $exportgames[] = (object) [
                'id' => $game->id,
                'playera' => (int)$game->playera === (int)$userid ? $you : null,
                'playerb' => (int)$game->playerb === (int)$userid ? $you : null,
                'currentturn' => (int)$game->currentturn === (int)$userid ? $you : null,
                'status' => $game->status,
                'lastmove' => $ownlastmove ? $game->lastmove : null,
                'lastplayer' => $ownlastmove ? $you : null,
                'lastmovetime' => $ownlastmove ? transform::datetime($game->lastmovetime) : null,
                'timecreated' => transform::datetime($game->timecreated),
                'timemodified' => transform::datetime($game->timemodified),
            ];
        }

        return $exportgames;
    }

    /**
     * Format the requesting learner's moves for one activity.
     *
     * @param array $activitymoves Moves selected for this user and activity.
     * @return array Move summaries for the export.
     */
    private static function export_moves(array $activitymoves): array {
        $exportmoves = [];
        foreach ($activitymoves as $move) {
            $exportmoves[] = (object) [
                'id' => $move->id,
                'gameid' => $move->gameid,
                'choice' => $move->choice,
                'correct' => (bool) $move->correct,
                'timecreated' => transform::datetime($move->timecreated),
            ];
        }

        return $exportmoves;
    }

    /**
     * Delete all user data in the approved contexts.
     *
     * @param approved_contextlist $contextlist
     * @throws dml_exception
     */
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        $userid = $contextlist->get_user()->id;

        foreach ($contextlist->get_contexts() as $context) {
            if (!$context instanceof context_module) {
                continue;
            }

            $cm = get_coursemodule_from_id('collabmatch', $context->instanceid, 0, false, MUST_EXIST);
            self::delete_user_data_in_activity((int) $cm->instance, $userid);
        }
    }

    /**
     * Get the list of users who have data in the given context.
     *
     * @param userlist $userlist
     * @throws dml_exception
     */
    public static function get_users_in_context(userlist $userlist): void {
        $context = $userlist->get_context();
        if (!$context instanceof context_module) {
            return;
        }

        $cm = get_coursemodule_from_id('collabmatch', $context->instanceid, 0, false, MUST_EXIST);

        $sql = "SELECT DISTINCT u.id
                  FROM {user} u
                 WHERE u.id IN (
                        SELECT g.playera
                          FROM {collabmatch_game} g
                         WHERE g.collabmatchid = :cmid1 AND g.playera > 0
                        UNION
                        SELECT g.playerb
                          FROM {collabmatch_game} g
                         WHERE g.collabmatchid = :cmid2 AND g.playerb > 0
                        UNION
                        SELECT g.currentturn
                          FROM {collabmatch_game} g
                         WHERE g.collabmatchid = :cmid3 AND g.currentturn > 0
                        UNION
                        SELECT g.lastplayer
                          FROM {collabmatch_game} g
                         WHERE g.collabmatchid = :cmid4 AND g.lastplayer > 0
                        UNION
                        SELECT mv.userid
                          FROM {collabmatch_move} mv
                          JOIN {collabmatch_game} g
                            ON g.id = mv.gameid
                         WHERE g.collabmatchid = :cmid5 AND mv.userid > 0
                 )";

        $params = [
            'cmid1' => $cm->instance,
            'cmid2' => $cm->instance,
            'cmid3' => $cm->instance,
            'cmid4' => $cm->instance,
            'cmid5' => $cm->instance,
        ];

        $userlist->add_from_sql('id', $sql, $params);
    }

    /**
     * Delete data for multiple users in a single context.
     *
     * @param approved_userlist $userlist
     * @throws dml_exception
     */
    public static function delete_data_for_users(approved_userlist $userlist): void {
        $context = $userlist->get_context();
        if (!$context instanceof context_module) {
            return;
        }

        $cm = get_coursemodule_from_id('collabmatch', $context->instanceid, 0, false, MUST_EXIST);

        foreach ($userlist->get_userids() as $userid) {
            self::delete_user_data_in_activity((int) $cm->instance, (int) $userid);
        }
    }

    /**
     * Apply the CollabMatch deletion strategy for one user in one activity.
     *
     * Strategy:
     * - Delete the user's move rows.
     * - For games that become single-player-only after deletion, remove the whole game row.
     * - For shared games, retain the row but anonymise user references to 0.
     *
     * @param int $collabmatchid
     * @param int $userid
     * @throws dml_exception
     */
    protected static function delete_user_data_in_activity(int $collabmatchid, int $userid): void {
        global $DB;

        $games = $DB->get_records_select(
            'collabmatch_game',
            'collabmatchid = ? AND (playera = ? OR playerb = ? OR currentturn = ? OR lastplayer = ?)',
            [$collabmatchid, $userid, $userid, $userid, $userid],
            'id ASC'
        );

        if (!$games) {
            return;
        }

        foreach ($games as $game) {
            // Always remove the requesting user's move rows first.
            $DB->delete_records('collabmatch_move', ['gameid' => $game->id, 'userid' => $userid]);

            $otherplayerpresent = (
                ($game->playera > 0 && $game->playera != $userid) ||
                ($game->playerb > 0 && $game->playerb != $userid)
            );

            if (!$otherplayerpresent) {
                // Single-player / requester-only record: delete the whole game row.
                $DB->delete_records('collabmatch_game', ['id' => $game->id]);
                continue;
            }

            self::anonymise_shared_game($game, $userid);
        }
    }

    /**
     * Clear the departing player's references while preserving the partner's data.
     *
     * @param stdClass $game Shared game record.
     * @param int $userid User whose records are being removed.
     * @throws dml_exception
     */
    private static function anonymise_shared_game(stdClass $game, int $userid): void {
        global $DB;

        // Shared record: anonymise the requesting user's references to 0.
        $update = new stdClass();
        $update->id = $game->id;
        $needsupdate = false;

        if ((int)$game->playera === $userid) {
            $update->playera = 0;
            $needsupdate = true;
        }
        if ((int)$game->playerb === $userid) {
            $update->playerb = 0;
            $needsupdate = true;
        }
        if ((int)$game->currentturn === $userid) {
            $update->currentturn = 0;
            $needsupdate = true;
        }
        if ((int)$game->lastplayer === $userid) {
            // A stored timeout message may contain the departing player's full name.
            $update->lastplayer = 0;
            $update->lastmove = '';
            $update->lastmovetime = 0;
            $needsupdate = true;
        }

        if ($needsupdate) {
            $update->timemodified = time();
            $DB->update_record('collabmatch_game', $update);
        }
    }
}
