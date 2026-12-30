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
 * Hook callbacks.
 *
 * @package    report_completionall
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace report_completionall;

/**
 * Hook callbacks.
 *
 * @package    report_completionall
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class hook_callbacks {
    /** @var string[] path of each core report => path of the page of this plugin that replaces it */
    private const REPLACEMENTS = [
        '/report/completion/index.php' => '/report/completionall/index.php',
        '/report/progress/index.php' => '/report/completionall/progress.php',
    ];

    /**
     * Runs before the headers are sent, so before any menu is rendered.
     *
     * @param \core\hook\output\before_http_headers $hook
     */
    public static function before_http_headers(\core\hook\output\before_http_headers $hook): void {
        global $PAGE;

        self::hide_core_reports($PAGE);
    }

    /**
     * Remove the links of the core reports from the course reports menu, if the setting is on.
     *
     * A link is removed only when the menu has the link of the page replacing it,
     * so nobody is left without a report. The core reports themselves are not touched.
     *
     * @param \moodle_page $page
     */
    public static function hide_core_reports(\moodle_page $page): void {
        if (during_initial_install() || !get_config('report_completionall', 'hidecorereports')) {
            return;
        }

        $levels = [CONTEXT_COURSE, CONTEXT_MODULE];
        if (!in_array($page->context->contextlevel, $levels) || $page->course->id == SITEID) {
            return;
        }

        $reports = $page->settingsnav->find('coursereports', \navigation_node::TYPE_CONTAINER);
        if (!$reports) {
            return;
        }

        $nodes = [];
        foreach ($reports->children as $node) {
            if (!$node->action instanceof \moodle_url) {
                continue;
            }
            $path = $node->action->get_path();
            foreach (array_merge(array_keys(self::REPLACEMENTS), array_values(self::REPLACEMENTS)) as $known) {
                if (str_ends_with($path, $known)) {
                    $nodes[$known] = $node;
                }
            }
        }

        // On a core report itself the link stays, the report selector needs it to show where we are.
        $current = $page->has_set_url() ? $page->url->get_path() : '';

        foreach (self::REPLACEMENTS as $core => $own) {
            if (isset($nodes[$core], $nodes[$own]) && !str_ends_with($current, $core)) {
                $nodes[$core]->remove();
            }
        }
    }
}
