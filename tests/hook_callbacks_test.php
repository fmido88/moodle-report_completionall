<?php
// This file is part of Moodle - http://moodle.org/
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
 * Tests for the setting hiding the core reports.
 *
 * @package    report_completionall
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace report_completionall;

/**
 * Tests for the setting hiding the core reports.
 *
 * @package    report_completionall
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(hook_callbacks::class)]
final class hook_callbacks_test extends \advanced_testcase {
    /** @var \stdClass the course */
    private $course;

    /**
     * A course where both completion reports have something to show.
     */
    protected function setUp(): void {
        global $DB;
        parent::setUp();
        $this->resetAfterTest();

        $generator = $this->getDataGenerator();
        $this->course = $generator->create_course(['enablecompletion' => 1]);
        $page = $generator->create_module('page', ['course' => $this->course->id, 'completion' => 1]);
        $DB->insert_record('course_completion_criteria', [
            'course' => $this->course->id,
            'criteriatype' => 4,
            'module' => 'page',
            'moduleinstance' => $page->cmid,
        ]);
    }

    /**
     * The paths of the links in the course reports menu, after the callback has run.
     *
     * @param string $url the page the menu is shown on.
     * @return string[]
     */
    private function report_links(string $url = '/course/view.php'): array {
        global $PAGE;

        // The page must be the global one, as other plugins read it while the menu is built.
        $PAGE = new \moodle_page();
        $page = $PAGE;
        $page->set_course($this->course);
        $page->set_url($url, ['id' => $this->course->id]);
        hook_callbacks::hide_core_reports($page);

        $links = [];
        $reports = $page->settingsnav->find('coursereports', \navigation_node::TYPE_CONTAINER);
        foreach ($reports->children as $node) {
            if ($node->action instanceof \moodle_url) {
                $links[] = preg_replace('~^.*(/report/)~', '$1', $node->action->get_path());
            }
        }
        return $links;
    }

    /**
     * Core links are hidden only when the setting is on.
     */
    public function test_setting(): void {
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $this->setUser($teacher);

        $links = $this->report_links();
        $this->assertContains('/report/completion/index.php', $links);
        $this->assertContains('/report/progress/index.php', $links);
        $this->assertContains('/report/completionall/index.php', $links);
        $this->assertContains('/report/completionall/progress.php', $links);

        set_config('hidecorereports', 1, 'report_completionall');
        $links = $this->report_links();
        $this->assertNotContains('/report/completion/index.php', $links);
        $this->assertNotContains('/report/progress/index.php', $links);
        $this->assertContains('/report/completionall/index.php', $links);
        $this->assertContains('/report/completionall/progress.php', $links);

        // On a core report its own link stays.
        $links = $this->report_links('/report/progress/index.php');
        $this->assertContains('/report/progress/index.php', $links);
        $this->assertNotContains('/report/completion/index.php', $links);
    }

    /**
     * A user who cannot open the pages of this plugin keeps the core links.
     */
    public function test_core_links_stay_without_the_plugin_permission(): void {
        global $DB;
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $role = $DB->get_field('role', 'id', ['shortname' => 'editingteacher'], MUST_EXIST);
        assign_capability(
            'report/completionall:view',
            CAP_PROHIBIT,
            $role,
            \context_course::instance($this->course->id),
            true
        );
        $this->setUser($teacher);
        set_config('hidecorereports', 1, 'report_completionall');

        $links = $this->report_links();
        $this->assertContains('/report/completion/index.php', $links);
        $this->assertContains('/report/progress/index.php', $links);
        $this->assertNotContains('/report/completionall/index.php', $links);
    }
}
