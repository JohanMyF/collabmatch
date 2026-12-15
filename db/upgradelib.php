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
 * Upgrade helpers for the collabmatch activity module.
 *
 * @package    mod_collabmatch
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

/**
 * Fill blank instructions when upgrading activities created before April 2026.
 */
function collabmatch_upgrade_fill_missing_instructions(): void {
    global $DB;

    $defaulttext = get_string('defaulthowitworkstext', 'mod_collabmatch');

    $recordset = $DB->get_recordset('collabmatch', null, '', 'id, howitworkstext');
    foreach ($recordset as $record) {
        if (!isset($record->howitworkstext) || trim((string)$record->howitworkstext) === '') {
            $updaterecord = new stdClass();
            $updaterecord->id = $record->id;
            $updaterecord->howitworkstext = $defaulttext;
            $DB->update_record('collabmatch', $updaterecord);
        }
    }
    $recordset->close();
}

/**
 * Replace only the exact placeholder stored by the legacy instructions upgrade.
 */
function collabmatch_upgrade_repair_instruction_placeholder(): void {
    global $DB;

    // Match the exact stored placeholder, even on case-insensitive databases.
    $defaulttext = get_string('defaulthowitworkstext', 'mod_collabmatch');
    $records = $DB->get_recordset('collabmatch', null, '', 'id, howitworkstext');
    try {
        foreach ($records as $record) {
            if ($record->howitworkstext === '[[default_howitworks]]') {
                $DB->set_field('collabmatch', 'howitworkstext', $defaulttext, ['id' => $record->id]);
            }
        }
    } finally {
        $records->close();
    }
}
