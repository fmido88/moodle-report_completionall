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
 * Behat page resolvers for report_completionall.
 *
 * @package    report_completionall
 * @category   test
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// NOTE: no MOODLE_INTERNAL test here, this file may be required by behat before including /config.php.

require_once(__DIR__ . '/../../../../lib/behat/behat_base.php');

/**
 * Behat page resolvers for report_completionall.
 *
 * @package    report_completionall
 * @category   test
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_report_completionall extends behat_base {
    /**
     * Convert page names to URLs.
     *
     * Recognised page names are "Activity completion" and "Course completion",
     * the identifier is the course short name.
     *
     * @param string $type identifies which type of page this is.
     * @param string $identifier the course short name.
     * @return moodle_url the corresponding URL.
     */
    protected function resolve_page_instance_url(string $type, string $identifier): moodle_url {
        $pages = [
            'activity completion' => '/report/completionall/progress.php',
            'course completion' => '/report/completionall/index.php',
        ];
        $type = strtolower($type);
        if (!isset($pages[$type])) {
            throw new Exception("Unrecognised page type '{$type}'");
        }
        return new moodle_url($pages[$type], ['course' => $this->get_course_id($identifier)]);
    }
}
