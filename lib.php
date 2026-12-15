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
 * Core library functions for the CollabMatch activity module.
 *
 * @package    mod_collabmatch
 * @copyright  2026 Johan Venter <johan@myfutureway.co.za>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/gradelib.php');

/**
 * Reports support for an activity feature.
 *
 * @param string $feature Moodle feature identifier.
 * @return bool|null Support status or null for unknown features.
 */
function collabmatch_supports($feature) {
    switch ($feature) {
        case FEATURE_MOD_INTRO:
        case FEATURE_SHOW_DESCRIPTION:
        case FEATURE_COMPLETION_TRACKS_VIEWS:
            return true;

        case FEATURE_COMPLETION_HAS_RULES:
            return false;

        case FEATURE_GRADE_HAS_GRADE:
            return true;

        case FEATURE_BACKUP_MOODLE2:
            return true;

        default:
            return null;
    }
}

/**
 * Creates an activity and its grade item.
 *
 * @param stdClass $data Activity settings.
 * @param mod_collabmatch_mod_form $mform Moodle supplies this callback argument even when no form processing is needed.
 * @return int New activity ID.
 * @SuppressWarnings(PHPMD.UnusedFormalParameter)
 */
function collabmatch_add_instance($data, $mform) {
    global $DB;

    $data->timecreated = time();
    $data->timemodified = time();

    if (!isset($data->grade) || $data->grade === '') {
        $data->grade = 100;
    }

    if (!isset($data->passingpercentage) || $data->passingpercentage === '') {
        $data->passingpercentage = 50;
    }

    $id = $DB->insert_record('collabmatch', $data);

    $collabmatch = $DB->get_record('collabmatch', ['id' => $id], '*', MUST_EXIST);
    collabmatch_grade_item_update($collabmatch);

    return $id;
}

/**
 * Updates the activity settings and grades.
 *
 * @param stdClass $data Updated settings.
 * @param mod_collabmatch_mod_form $mform Moodle supplies this callback argument even when no form processing is needed.
 * @return bool Whether the record was updated.
 * @SuppressWarnings(PHPMD.UnusedFormalParameter)
 */
function collabmatch_update_instance($data, $mform) {
    global $DB;

    $data->id = $data->instance;
    $data->timemodified = time();

    if (!isset($data->grade) || $data->grade === '') {
        $data->grade = 100;
    }

    if (!isset($data->passingpercentage) || $data->passingpercentage === '') {
        $data->passingpercentage = 50;
    }

    $result = $DB->update_record('collabmatch', $data);

    $collabmatch = $DB->get_record('collabmatch', ['id' => $data->id], '*', MUST_EXIST);
    collabmatch_grade_item_update($collabmatch);
    collabmatch_update_grades($collabmatch);

    return $result;
}

/**
 * ============================================
 * DELETE A SINGLE GAME SAFELY
 * ============================================
 *
 * This is the single source of truth
 * for deleting a game and its related data.
 *
 * Parent → Child logic:
 *   Game → Moves
 *
 * @param int $gameid
 * @return void
 */
function collabmatch_delete_game($gameid) {
    global $DB;

    // First delete all moves for this game.
    $DB->delete_records('collabmatch_move', ['gameid' => $gameid]);

    // Then delete the game itself.
    $DB->delete_records('collabmatch_game', ['id' => $gameid]);
}

/**
 * Deletes the activity and its associated data.
 *
 * @param int $id Activity instance ID.
 * @return bool Whether deletion succeeded.
 */
function collabmatch_delete_instance($id) {
    global $DB;

    if (!$collabmatch = $DB->get_record('collabmatch', ['id' => $id])) {
        return false;
    }

    // Get all games for this activity.
    $games = $DB->get_records('collabmatch_game', ['collabmatchid' => $collabmatch->id], '', 'id');

    // Delete each game using the shared function.
    foreach ($games as $game) {
        collabmatch_delete_game($game->id);
    }

    // Delete main activity record.
    $DB->delete_records('collabmatch', ['id' => $collabmatch->id]);

    // Clean up gradebook.
    collabmatch_grade_item_delete($collabmatch);

    return true;
}

/**
 * Updates the grade item for the activity.
 *
 * @param stdClass $collabmatch Activity record.
 * @param array|stdClass|null $grades Optional grade data.
 * @return int Grade update status.
 */
function collabmatch_grade_item_update($collabmatch, $grades = null) {
    $itemdetails = [
        'itemname' => $collabmatch->name,
        'idnumber' => $collabmatch->id,
        'gradetype' => GRADE_TYPE_VALUE,
        'grademax' => (float)$collabmatch->grade,
        'grademin' => 0,
    ];

    $passingpercentage = isset($collabmatch->passingpercentage) ? (float)$collabmatch->passingpercentage : 50.0;
    $grademax = isset($collabmatch->grade) ? (float)$collabmatch->grade : 100.0;

    $itemdetails['gradepass'] = round(($passingpercentage / 100) * $grademax, 2);

    return grade_update(
        'mod/collabmatch',
        $collabmatch->course,
        'mod',
        'collabmatch',
        $collabmatch->id,
        0,
        $grades,
        $itemdetails
    );
}

/**
 * Delete the CollabMatch grade item.
 *
 * @param stdClass $collabmatch Activity record.
 * @return int
 */
function collabmatch_grade_item_delete($collabmatch) {
    return grade_update(
        'mod/collabmatch',
        $collabmatch->course,
        'mod',
        'collabmatch',
        $collabmatch->id,
        0,
        null,
        ['deleted' => 1]
    );
}

/**
 * Count valid match pairs configured for an activity.
 *
 * @param stdClass $collabmatch Activity record.
 * @return int
 */
function collabmatch_count_total_pairs($collabmatch) {
    if (empty($collabmatch->matchpairs)) {
        return 0;
    }

    $count = 0;
    $pairlines = preg_split('/\r\n|\r|\n/', $collabmatch->matchpairs);

    foreach ($pairlines as $line) {
        $line = trim($line);
        if ($line === '') {
            continue;
        }

        if (substr_count($line, '|') !== 1) {
            continue;
        }

        [$item, $zone] = array_map('trim', explode('|', $line, 2));
        if ($item !== '' && $zone !== '') {
            $count++;
        }
    }

    return $count;
}

/**
 * Calculate the user's best percentage across finished games.
 *
 * @param stdClass $collabmatch Activity record.
 * @param int $userid User ID.
 * @return float|null
 */
function collabmatch_calculate_user_percentage($collabmatch, $userid) {
    global $DB;

    $totalpairs = collabmatch_count_total_pairs($collabmatch);
    if ($totalpairs <= 0) {
        return null;
    }

    $games = $DB->get_records_select(
        'collabmatch_game',
        'collabmatchid = ? AND status = ? AND (playera = ? OR playerb = ?)',
        [$collabmatch->id, 'finished', $userid, $userid],
        '',
        'id'
    );

    if (!$games) {
        return null;
    }

    $gameids = array_keys($games);
    [$insql, $params] = $DB->get_in_or_equal($gameids, SQL_PARAMS_QM);

    $sql = "SELECT gameid, COUNT(1) AS correctcount
              FROM {collabmatch_move}
             WHERE gameid $insql
               AND userid = ?
               AND correct = ?
          GROUP BY gameid";
    $params[] = $userid;
    $params[] = 1;

    $counts = $DB->get_records_sql($sql, $params);
    $countbygameid = [];

    foreach ($counts as $countrecord) {
        $countbygameid[(int)$countrecord->gameid] = (int)$countrecord->correctcount;
    }

    $bestpercentage = 0.0;

    foreach ($gameids as $gameid) {
        $correctcount = $countbygameid[$gameid] ?? 0;
        $percentage = ($correctcount / $totalpairs) * 100;

        if ($percentage > $bestpercentage) {
            $bestpercentage = $percentage;
        }
    }

    return $bestpercentage;
}

/**
 * Update grades for one user or all users in the activity.
 *
 * @param stdClass $collabmatch Activity record.
 * @param int $userid Optional user ID.
 * @return void
 */
function collabmatch_update_grades($collabmatch, $userid = 0) {
    $grades = [];
    $grademax = isset($collabmatch->grade) ? (float)$collabmatch->grade : 100.0;

    if ($userid) {
        $percentage = collabmatch_calculate_user_percentage($collabmatch, $userid);

        if ($percentage !== null) {
            $grades[$userid] = (object)[
                'userid' => $userid,
                'rawgrade' => round(($percentage / 100) * $grademax, 2),
            ];
        }

        collabmatch_grade_item_update($collabmatch, $grades ? $grades : null);
        return;
    }

    $bestpercentages = collabmatch_best_percentages($collabmatch);
    foreach ($bestpercentages as $uid => $percentage) {
        $grades[$uid] = (object)[
            'userid' => $uid,
            'rawgrade' => round(($percentage / 100) * $grademax, 2),
        ];
    }

    collabmatch_grade_item_update($collabmatch, $grades ? $grades : null);
}

/**
 * Calculate the best percentage for every participant in a finished game.
 *
 * @param stdClass $collabmatch Activity instance.
 * @return array Best percentages keyed by learner ID, including zero scores.
 */
function collabmatch_best_percentages($collabmatch): array {
    global $DB;

    $games = $DB->get_records(
        'collabmatch_game',
        ['collabmatchid' => $collabmatch->id, 'status' => 'finished'],
        '',
        'id, playera, playerb'
    );

    if (!$games) {
        return [];
    }

    $totalpairs = collabmatch_count_total_pairs($collabmatch);
    if ($totalpairs <= 0) {
        return [];
    }

    $bestpercentages = collabmatch_initial_scores($games);
    if (!$bestpercentages) {
        return [];
    }

    $gameids = array_keys($games);
    $userids = array_keys($bestpercentages);
    [$gameinsql, $gameparams] = $DB->get_in_or_equal($gameids, SQL_PARAMS_QM);
    [$userinsql, $userparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_QM);

    $sql = "SELECT MIN(id) AS attemptkey, userid, gameid, COUNT(1) AS correctcount
              FROM {collabmatch_move}
             WHERE gameid $gameinsql
               AND userid $userinsql
               AND correct = ?
          GROUP BY userid, gameid";

    $params = array_merge($gameparams, $userparams, [1]);
    $counts = $DB->get_records_sql($sql, $params);

    foreach ($counts as $countrecord) {
        $percentage = ((int)$countrecord->correctcount / $totalpairs) * 100;
        $countuserid = (int)$countrecord->userid;

        if ($percentage > $bestpercentages[$countuserid]) {
            $bestpercentages[$countuserid] = $percentage;
        }
    }

    return $bestpercentages;
}

/**
 * Start each participant at zero so learners with no correct moves receive a grade.
 *
 * @param array $games Finished games in this activity.
 * @return array Zero scores keyed by learner ID.
 */
function collabmatch_initial_scores(array $games): array {
    $scores = [];
    foreach ($games as $game) {
        foreach ([$game->playera, $game->playerb] as $playerid) {
            if (!empty($playerid)) {
                $scores[(int)$playerid] = 0.0;
            }
        }
    }

    return $scores;
}
