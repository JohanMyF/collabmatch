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
 * Upgrade checks for Collaborative Match.
 *
 * @package    mod_collabmatch
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_collabmatch;

/**
 * Exercise the upgrade callbacks against populated, current-schema PHPUnit tables.
 *
 * @package    mod_collabmatch
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversNothing]
final class upgrade_test extends \advanced_testcase {
    /**
     * Create an activity containing distinctive teacher settings.
     *
     * @return \stdClass Stored activity.
     */
    private function prepare_activity(): \stdClass {
        global $CFG, $DB;

        $this->resetAfterTest();
        $this->setAdminUser();
        require_once($CFG->libdir . '/upgradelib.php');
        require_once($CFG->dirroot . '/mod/collabmatch/db/upgrade.php');
        require_once($CFG->dirroot . '/mod/collabmatch/lib.php');
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $activity = $generator->create_module('collabmatch', [
            'course' => $course->id,
            'name' => 'South African wildlife',
            'matchpairs' => "Heron|Bird\nZebra|Mammal",
            'targetzones' => "Bird\nMammal",
            'timerenabled' => 0,
            'timeseconds' => 95,
            'howitworkstext' => 'Take turns identifying the animals.',
        ]);
        return $DB->get_record('collabmatch', ['id' => $activity->id], '*', MUST_EXIST);
    }

    /**
     * Run the real callback from a simulated savepoint in the PHPUnit database.
     *
     * @param int $version Previous version to simulate.
     */
    private function run_upgrade(int $version): void {
        $installed = get_config('mod_collabmatch', 'version');
        try {
            set_config('version', $version, 'mod_collabmatch');
            $this->assertTrue(xmldb_collabmatch_upgrade($version));
            $this->assertGreaterThanOrEqual(2026041000, (int)get_config('mod_collabmatch', 'version'));
        } finally {
            set_config('version', $installed, 'mod_collabmatch');
        }
    }

    /**
     * Populate missing instructions and leave a teacher's custom text alone.
     */
    public function test_upgrade_missing_instructions(): void {
        global $DB;

        $source = $this->prepare_activity();
        $expected = get_string('defaulthowitworkstext', 'mod_collabmatch');
        $this->assertNotEmpty(trim($expected));
        $ids = [];
        foreach ([null, '', '   '] as $value) {
            $copy = clone $source;
            unset($copy->id);
            $copy->howitworkstext = $value;
            $ids[] = $DB->insert_record('collabmatch', $copy);
        }
        $this->run_upgrade(2026031900);
        foreach ($ids as $id) {
            $actual = $DB->get_field('collabmatch', 'howitworkstext', ['id' => $id], MUST_EXIST);
            $this->assertSame($expected, $actual, 'Missing instructions must receive the standard teacher guidance.');
        }
        $this->assertEquals($source, $DB->get_record('collabmatch', ['id' => $source->id], '*', MUST_EXIST));
    }

    /**
     * Preserve both players, their moves and their separate gradebook records.
     */
    public function test_upgrade_preserves_game_and_grades(): void {
        global $DB;

        $source = $this->prepare_activity();
        $generator = $this->getDataGenerator();
        $first = $generator->create_user();
        $second = $generator->create_user();
        $gameid = $DB->insert_record('collabmatch_game', [
            'collabmatchid' => $source->id,
            'playera' => $first->id,
            'playerb' => $second->id,
            'currentturn' => $first->id,
            'status' => 'active',
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
        foreach ([$first->id => 75, $second->id => 25] as $userid => $score) {
            $generator->enrol_user($userid, $source->course, 'student');
            $grade = (object)['userid' => $userid, 'rawgrade' => $score];
            $this->assertEquals(GRADE_UPDATE_OK, collabmatch_grade_item_update($source, $grade));
            $DB->insert_record('collabmatch_move', [
                'gameid' => $gameid,
                'userid' => $userid,
                'choice' => $score === 75 ? 'Heron -> Bird' : 'Zebra -> Bird',
                'correct' => (int)($score === 75),
                'timecreated' => time(),
            ]);
        }
        $item = $DB->get_record('grade_items', [
            'courseid' => $source->course,
            'itemtype' => 'mod',
            'itemmodule' => 'collabmatch',
            'iteminstance' => $source->id,
            'itemnumber' => 0,
        ], '*', MUST_EXIST);
        $game = $DB->get_record('collabmatch_game', ['id' => $gameid], '*', MUST_EXIST);
        $moves = $DB->get_records('collabmatch_move', ['gameid' => $gameid], 'id');
        $grades = $DB->get_records('grade_grades', ['itemid' => $item->id], 'id');
        $this->assertCount(2, $moves);
        $this->assertCount(2, $grades);
        $this->run_upgrade(2026031800);
        $this->assertEquals($source, $DB->get_record('collabmatch', ['id' => $source->id], '*', MUST_EXIST));
        $this->assertEquals($game, $DB->get_record('collabmatch_game', ['id' => $gameid], '*', MUST_EXIST));
        $this->assertEquals($moves, $DB->get_records('collabmatch_move', ['gameid' => $gameid], 'id'));
        $this->assertEquals($item, $DB->get_record('grade_items', ['id' => $item->id], '*', MUST_EXIST));
        $this->assertEquals($grades, $DB->get_records('grade_grades', ['itemid' => $item->id], 'id'));
    }

    /**
     * A current installation must not repeat earlier data migrations.
     */
    public function test_current_version_is_unchanged(): void {
        global $DB;

        $source = $this->prepare_activity();
        $version = get_config('mod_collabmatch', 'version');
        $this->assertGreaterThanOrEqual(2026041700, (int)$version);
        $DB->set_field('collabmatch', 'howitworkstext', null, ['id' => $source->id]);
        $before = $DB->get_record('collabmatch', ['id' => $source->id], '*', MUST_EXIST);
        $this->assertTrue(xmldb_collabmatch_upgrade((int)$version));
        $this->assertSame($version, get_config('mod_collabmatch', 'version'));
        $this->assertEquals($before, $DB->get_record('collabmatch', ['id' => $source->id], '*', MUST_EXIST));
    }

    /**
     * Reconstruct the missing April fields in the isolated PHPUnit database.
     */
    public function test_add_missing_activity_fields(): void {
        global $DB;

        $this->preventResetByRollback();
        $source = $this->prepare_activity();
        $this->assertTrue(defined('PHPUNIT_TEST') && PHPUNIT_TEST);
        $manager = $DB->get_manager();
        $table = new \xmldb_table('collabmatch');
        $fields = [
            new \xmldb_field('timerenabled', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '1', 'passingpercentage'),
            new \xmldb_field('timeseconds', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '60', 'timerenabled'),
            new \xmldb_field('howitworkstext', XMLDB_TYPE_TEXT, null, null, null, null, null, 'timeseconds'),
        ];
        try {
            foreach (array_reverse($fields) as $field) {
                $manager->drop_field($table, $field);
                $this->assertFalse($manager->field_exists($table, $field));
            }
            $this->run_upgrade(2026031900);
            foreach ($fields as $field) {
                $this->assertTrue($manager->field_exists($table, $field));
            }
            $after = $DB->get_record('collabmatch', ['id' => $source->id], '*', MUST_EXIST);
            $this->assertEquals(1, $after->timerenabled);
            $this->assertEquals(60, $after->timeseconds);
            $this->assertSame(get_string('defaulthowitworkstext', 'mod_collabmatch'), $after->howitworkstext);
            foreach (['id', 'course', 'name', 'matchpairs', 'targetzones', 'grade', 'passingpercentage'] as $name) {
                $this->assertEquals($source->$name, $after->$name, $name);
            }
        } finally {
            foreach ($fields as $field) {
                if (!$manager->field_exists($table, $field)) {
                    $manager->add_field($table, $field);
                }
            }
        }
    }

    /**
     * Repair a placeholder saved by the April release without changing other fields.
     */
    public function test_repair_saved_placeholder(): void {
        global $DB;

        $source = $this->prepare_activity();
        $key = ['id' => $source->id];
        $DB->set_field('collabmatch', 'howitworkstext', '[[default_howitworks]]', $key);
        $this->run_upgrade(2026041700);
        $source->howitworkstext = get_string('defaulthowitworkstext', 'mod_collabmatch');
        $this->assertEquals($source, $DB->get_record('collabmatch', $key, '*', MUST_EXIST));
    }

    /**
     * Preserve teacher text that mentions the placeholder and deliberate empty values.
     */
    public function test_repair_preserves_teacher_content(): void {
        global $DB;

        $source = $this->prepare_activity();
        foreach (['Discuss [[default_howitworks]] with your partner.', '[[DEFAULT_HOWITWORKS]]', '', null] as $text) {
            $copy = clone $source;
            unset($copy->id);
            $copy->howitworkstext = $text;
            $DB->insert_record('collabmatch', $copy);
        }
        $key = ['course' => $source->course];
        $before = $DB->get_records('collabmatch', $key, 'id');
        $this->assertCount(5, $before);
        $this->run_upgrade(2026041700);
        $this->assertEquals($before, $DB->get_records('collabmatch', $key, 'id'));
    }
}
