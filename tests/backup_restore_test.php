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
 * Course backup and restore checks for Collaborative Match.
 *
 * @package    mod_collabmatch
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_collabmatch;

/**
 * Verify CollabMatch through Moodle's course duplication service.
 *
 * @package    mod_collabmatch
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversNothing]
final class backup_restore_test extends \advanced_testcase {
    /**
     * Prepare a course with non-default teacher settings.
     *
     * @return \stdClass Course and activity records.
     */
    private function prepare_course(): \stdClass {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $activity = $generator->create_module('collabmatch', [
            'course' => $course->id,
            'name' => 'Classify the instruments',
            'intro' => '<p>Work with a partner.</p>',
            'introformat' => FORMAT_HTML,
            'prompttext' => 'Choose the correct instrument family.',
            'targetzones' => "Strings\nBrass",
            'matchpairs' => "Violin|Strings\nTrumpet|Brass",
            'grade' => 80,
            'passingpercentage' => 75,
            'timerenabled' => 0,
            'timeseconds' => 95,
            'howitworkstext' => 'Take turns matching each instrument to its family.',
        ]);
        $source = $DB->get_record('collabmatch', ['id' => $activity->id], '*', MUST_EXIST);
        return (object)['course' => $course, 'source' => $source, 'cmid' => $activity->cmid];
    }

    /**
     * Run Moodle's backup and restore into a different course.
     *
     * @param \stdClass $data Original course and activity.
     * @param array $options Moodle course duplication options. By default omit learner data.
     * @return \stdClass Restored activity.
     */
    private function copy_activity(\stdClass $data, array $options = []): \stdClass {
        global $CFG, $DB;

        require_once($CFG->dirroot . '/course/externallib.php');
        $result = \core_course_external::duplicate_course(
            $data->course->id,
            'Restored instruments',
            'restored' . $data->course->id,
            $data->course->category,
            1,
            [
                ['name' => 'activities', 'value' => 1],
                ['name' => 'users', 'value' => (int)($options['users'] ?? 0)],
            ]
        );
        $this->assertNotEquals($data->course->id, $result['id']);
        $records = $DB->get_records('collabmatch', ['course' => $result['id']]);
        $this->assertCount(1, $records);
        $copy = reset($records);
        $this->assertNotEquals($data->source->id, $copy->id);
        $this->assertEquals($data->source, $DB->get_record('collabmatch', ['id' => $data->source->id], '*', MUST_EXIST));
        return $copy;
    }

    /**
     * Check the matching exercise and grading settings.
     */
    public function test_exercise_settings(): void {
        $data = $this->prepare_course();
        $copy = $this->copy_activity($data);
        $fields = ['name', 'intro', 'introformat', 'prompttext', 'targetzones', 'matchpairs', 'grade', 'passingpercentage'];
        foreach ($fields as $field) {
            $this->assertEquals($data->source->$field, $copy->$field, 'Changed field ' . $field);
        }
    }

    /**
     * Retain both the disabled timer and the teacher's chosen duration.
     */
    public function test_timer_settings(): void {
        $data = $this->prepare_course();
        $this->assertEquals([0, 95], [$data->source->timerenabled, $data->source->timeseconds]);
        $copy = $this->copy_activity($data);
        $this->assertEquals([0, 95], [$copy->timerenabled, $copy->timeseconds], 'Restored timer flag and seconds');
    }

    /**
     * Keep the activity-specific instructions.
     */
    public function test_custom_instructions(): void {
        $data = $this->prepare_course();
        $this->assertNotEmpty($data->source->howitworkstext);
        $copy = $this->copy_activity($data);
        $this->assertSame($data->source->howitworkstext, $copy->howitworkstext);
    }

    /**
     * Check that an embedded description file survives in the new module context.
     */
    public function test_intro_file(): void {
        global $DB;

        $data = $this->prepare_course();
        $context = \context_module::instance($data->cmid);
        $storage = get_file_storage();
        $file = $storage->create_file_from_string([
            'contextid' => $context->id,
            'component' => 'mod_collabmatch',
            'filearea' => 'intro',
            'itemid' => 0,
            'filepath' => '/',
            'filename' => 'guide.txt',
        ], 'A violin has strings.');
        $data->source->intro = '<a href="@@PLUGINFILE@@/guide.txt">Instrument guide</a>';
        $DB->update_record('collabmatch', $data->source);
        $copy = $this->copy_activity($data);
        $cm = get_coursemodule_from_instance('collabmatch', $copy->id, $copy->course, false, MUST_EXIST);
        $target = \context_module::instance($cm->id);
        $restored = $storage->get_file($target->id, 'mod_collabmatch', 'intro', 0, '/', 'guide.txt');
        $this->assertNotFalse($restored, 'Missing guide.txt in the restored description.');
        $this->assertSame($file->get_content(), $restored->get_content());
    }

    /**
     * Locate the activity grade item in its own course.
     *
     * @param \stdClass $activity Activity record.
     * @return \stdClass Grade item.
     */
    private function find_item(\stdClass $activity): \stdClass {
        global $DB;

        return $DB->get_record('grade_items', [
            'courseid' => $activity->course,
            'itemtype' => 'mod',
            'itemmodule' => 'collabmatch',
            'iteminstance' => $activity->id,
            'itemnumber' => 0,
        ], '*', MUST_EXIST);
    }

    /**
     * Check two distinct learner grades and the deliberate omission of live gameplay.
     *
     * @param bool $users Whether to include learner data.
     */
    private function check_learner_data(bool $users): void {
        global $DB;

        $data = $this->prepare_course();
        $generator = $this->getDataGenerator();
        $first = $generator->create_user();
        $second = $generator->create_user();
        $scores = [$first->id => 64, $second->id => 32];
        foreach ($scores as $userid => $score) {
            $generator->enrol_user($userid, $data->course->id, 'student');
            $grade = (object)['userid' => $userid, 'rawgrade' => $score];
            $this->assertEquals(GRADE_UPDATE_OK, collabmatch_grade_item_update($data->source, $grade));
        }
        $gameid = $DB->insert_record('collabmatch_game', [
            'collabmatchid' => $data->source->id,
            'playera' => $first->id,
            'playerb' => $second->id,
            'currentturn' => $second->id,
            'status' => 'active',
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
        $DB->insert_record('collabmatch_move', [
            'gameid' => $gameid,
            'userid' => $first->id,
            'choice' => 'Violin -> Strings',
            'correct' => 1,
            'timecreated' => time(),
        ]);
        $games = $DB->get_records('collabmatch_game');
        $moves = $DB->get_records('collabmatch_move');
        // Set the pass mark through the gradebook, as instructed in the activity form.
        $original = $this->find_item($data->source);
        $gradeitem = \grade_item::fetch(['id' => $original->id]);
        $gradeitem->gradepass = 60;
        $gradeitem->update('mod/collabmatch');
        $original = $this->find_item($data->source);
        $this->assertEquals(60, $original->gradepass, 'Source gradebook before backup');
        $copy = $this->copy_activity($data, ['users' => $users]);
        $this->assertEquals($games, $DB->get_records('collabmatch_game'));
        $this->assertEquals($moves, $DB->get_records('collabmatch_move'));
        $item = $this->find_item($copy);
        $this->assertNotEquals($original->id, $item->id);
        $this->assertEquals(80, $item->grademax);
        $grades = $DB->get_records_menu('grade_grades', ['itemid' => $item->id], '', 'userid, rawgrade');
        $sourcegrades = $DB->get_records_menu('grade_grades', ['itemid' => $original->id], '', 'userid, rawgrade');
        $this->assertEquals($scores, $sourcegrades);
        $this->assertEquals($users ? $scores : [], $grades);
        $this->assertEquals(60, $item->gradepass, 'Restored gradebook after duplication');
    }

    /**
     * Restore the grade item without learner grades.
     */
    public function test_without_user_data(): void {
        $this->check_learner_data(false);
    }

    /**
     * Restore each learner's grade without copying the active game.
     */
    public function test_with_user_data(): void {
        $this->check_learner_data(true);
    }
}
