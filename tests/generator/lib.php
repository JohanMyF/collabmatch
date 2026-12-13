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
 * Test data generator for Collaborative Match.
 *
 * @package    mod_collabmatch
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

/**
 * Creates a test activity using the standard Moodle module generator.
 *
 * @package    mod_collabmatch
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mod_collabmatch_generator extends testing_module_generator {
    /**
     * Create an activity with two pairs unless overridden.
     *
     * @param array|stdClass|null $record Activity settings.
     * @param array|null $options Course module options.
     * @return stdClass Created activity.
     */
    public function create_instance($record = null, $options = null): stdClass {
        $record = (array)$record;
        $record += [
            'name' => 'Animal groups',
            'targetzones' => "Bird\nMammal",
            'matchpairs' => "Owl|Bird\nOtter|Mammal",
            'grade' => 100,
            'passingpercentage' => 50,
        ];
        return parent::create_instance((object)$record, $options);
    }
}
