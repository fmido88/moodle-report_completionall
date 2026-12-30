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
 * Course completion progress report
 *
 * Copied from report_completion and modified
 * @package    report_completionall
 * @copyright  2009 Catalyst IT Ltd
 * @author     Aaron Barnes <aaronb@catalyst.net.nz>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use core\report_helper;

require_once(__DIR__ . '/../../config.php');
require_once("{$CFG->libdir}/completionlib.php");

// Configuration.
define('COMPLETION_REPORT_PAGE', 25);
define('COMPLETION_REPORT_COL_TITLES', true);

// Setup page, check permissions.

// Get course.
$courseid  = required_param('course', PARAM_INT);
$format    = optional_param('format', '', PARAM_ALPHA);
$sort      = optional_param('sort', '', PARAM_ALPHA);
$edituser  = optional_param('edituser', 0, PARAM_INT);
$enrolstat = report_completionall\completion_info::clean_enrolstat(
    optional_param('enrolstat', 'all', PARAM_ALPHA)
);

$course = $DB->get_record('course', ['id' => $courseid], '*', MUST_EXIST);
$context = context_course::instance($course->id);

$url = new moodle_url('/report/completionall/index.php', ['course' => $course->id, 'enrolstat' => $enrolstat]);
if ($sort !== '') {
    $url->param('sort', $sort);
}
$PAGE->set_url($url);
// Highlight the report in the navigation whatever the filters are.
$PAGE->navigation->override_active_url(
    new moodle_url('/report/completionall/index.php', ['course' => $course->id])
);
$PAGE->set_pagelayout('report');

$firstnamesort = ($sort == 'firstname');
$excel = ($format == 'excelcsv');
$csv = ($format == 'csv' || $excel);
$dateformat = $csv ? '%F %T' : get_string('strftimedatetimeshort', 'langconfig');

// Load CSV library.
if ($csv) {
    require_once("{$CFG->libdir}/csvlib.class.php");
}

// Paging.
$start   = optional_param('start', 0, PARAM_INT);
$sifirst = optional_param('sifirst', 'all', PARAM_NOTAGS);
$silast  = optional_param('silast', 'all', PARAM_NOTAGS);

// Whether to show extra user identity information.
$extrafields = \core_user\fields::get_identity_fields($context, true);

$leftcols = 2 + count($extrafields);

// Check permissions.
require_login($course);

require_capability('report/completionall:view', $context);

// Get group mode.
$group = groups_get_course_group($course, true); // Supposed to verify group.
if ($group === 0 && $course->groupmode == SEPARATEGROUPS) {
    require_capability('moodle/site:accessallgroups', $context);
}

// Load data.

// Retrieve course_module data for all modules in the course.
$modinfo = get_fast_modinfo($course);

// Get criteria for course.
$completion = new report_completionall\completion_info($course, $enrolstat);


if (!$completion->has_criteria()) {
    throw new \moodle_exception('nocriteriaset', 'completion', $CFG->wwwroot . '/course/report.php?id=' . $course->id);
}

// Get criteria and put in correct order.
$criteria = [];

foreach ($completion->get_criteria(COMPLETION_CRITERIA_TYPE_COURSE) as $criterion) {
    $criteria[] = $criterion;
}

foreach ($completion->get_criteria(COMPLETION_CRITERIA_TYPE_ACTIVITY) as $criterion) {
    $criteria[] = $criterion;
}

foreach ($completion->get_criteria() as $criterion) {
    if (
        !in_array($criterion->criteriatype, [
            COMPLETION_CRITERIA_TYPE_COURSE, COMPLETION_CRITERIA_TYPE_ACTIVITY])
    ) {
        $criteria[] = $criterion;
    }
}

// Can logged in user mark users as complete?
// (if the logged in user has a role defined in the role criteria).
$allowmarking = false;
$allowmarkingcriteria = null;

if (!$csv) {
    // Get role criteria.
    $rcriteria = $completion->get_criteria(COMPLETION_CRITERIA_TYPE_ROLE);

    if (!empty($rcriteria)) {
        foreach ($rcriteria as $rcriterion) {
            $users = get_role_users($rcriterion->role, $context, true);

            // If logged in user has this role, allow marking complete.
            if ($users && in_array($USER->id, array_keys($users))) {
                $allowmarking = true;
                $allowmarkingcriteria = $rcriterion->id;
                break;
            }
        }
    }
}

/*
 * Setup page header
 */
if ($csv) {
    $shortname = format_string($course->shortname, true, ['context' => $context]);
    $shortname = preg_replace('/[^a-z0-9-]/', '_', core_text::strtolower(strip_tags($shortname)));

    $export = new csv_export_writer('comma', '"', 'application/download', $excel);
    $export->set_filename('completion-' . $shortname);
} else {
    // Navigation and header.
    $strcompletion = get_string('coursecompletion');

    $PAGE->set_title($strcompletion);
    $PAGE->set_heading($course->fullname);

    echo $OUTPUT->header();
    // Print the selected dropdown.
    $pluginname = get_string('pluginname', 'report_completionall');
    report_helper::print_report_selector($pluginname);

    // Handle groups (if enabled).
    groups_print_course_menu($course, $url);

    if (!$completion->onlyactiveallowed) {
        echo get_string('filter_user_state', 'report_completionall');
        echo $OUTPUT->single_select($url, 'enrolstat', [
            'all' => get_string('all'),
            'active' => get_string('filter_active', 'report_completionall'),
            'suspended' => get_string('filter_suspended', 'report_completionall'),
            'notcurrent' => get_string('filter_notcurrent', 'report_completionall'),
            'notsuspended' => get_string('filter_notsuspended', 'report_completionall'),
            'notactive' => get_string('filter_notactive', 'report_completionall'),
        ], $enrolstat, []);
    }
}

if ($sifirst !== 'all') {
    set_user_preference('ifirst', $sifirst);
}
if ($silast !== 'all') {
    set_user_preference('ilast', $silast);
}

if (!empty($USER->preference['ifirst'])) {
    $sifirst = $USER->preference['ifirst'];
} else {
    $sifirst = 'all';
}

if (!empty($USER->preference['ilast'])) {
    $silast = $USER->preference['ilast'];
} else {
    $silast = 'all';
}

// Generate where clause.
$where = [];
$whereparams = [];

if ($sifirst !== 'all') {
    $where[] = $DB->sql_like('u.firstname', ':sifirst', false, false);
    $whereparams['sifirst'] = $sifirst . '%';
}

if ($silast !== 'all') {
    $where[] = $DB->sql_like('u.lastname', ':silast', false, false);
    $whereparams['silast'] = $silast . '%';
}

// Get user match count.
$total = $completion->get_num_tracked_users(implode(' AND ', $where), $whereparams, $group);

// Total user count.
$grandtotal = $completion->get_num_tracked_users('', [], $group);

// If no users in this course what-so-ever.
if (!$grandtotal) {
    echo $OUTPUT->container(get_string('err_nousers', 'completion'), 'errorbox errorboxcontent');
    echo $OUTPUT->footer();
    exit;
}

// Get user data.
$progress = [];

if ($total) {
    $progress = $completion->get_progress_all(
        implode(' AND ', $where),
        $whereparams,
        $group,
        $firstnamesort ? 'u.firstname ASC' : 'u.lastname ASC',
        $csv ? 0 : COMPLETION_REPORT_PAGE,
        $csv ? 0 : $start,
        $context
    );
}

$pagingbar = '';

// Initials bar.
$prefixfirst = 'sifirst';
$prefixlast = 'silast';
$pagingbar .= $OUTPUT->initials_bar($sifirst, 'firstinitial', get_string('firstname'), $prefixfirst, $url);
$pagingbar .= $OUTPUT->initials_bar($silast, 'lastinitial', get_string('lastname'), $prefixlast, $url);

// Parameters to be kept in the paging and sorting links.
$nameparams = [];
if ($sifirst !== 'all') {
    $nameparams['sifirst'] = $sifirst;
}
if ($silast !== 'all') {
    $nameparams['silast'] = $silast;
}

// Do we need a paging bar?
if ($total > COMPLETION_REPORT_PAGE) {
    $pageurl = new moodle_url($url, $nameparams);
    $pagelink = function ($pagestart, $text, $attributes = []) use ($pageurl) {
        return html_writer::link(new moodle_url($pageurl, ['start' => $pagestart]), $text, $attributes);
    };

    // Paging bar.
    $pagingbar .= '<div class="paging">';
    $pagingbar .= get_string('page') . ': ';

    // Display previous link.
    if ($start > 0) {
        $pstart = max($start - COMPLETION_REPORT_PAGE, 0);
        $pagingbar .= '(' . $pagelink($pstart, get_string('previous'), ['class' => 'previous']) . ')&nbsp;';
    }

    // Create page links.
    $curstart = 0;
    $curpage = 0;
    while ($curstart < $total) {
        $curpage++;

        if ($curstart == $start) {
            $pagingbar .= '&nbsp;' . $curpage . '&nbsp;';
        } else {
            $pagingbar .= '&nbsp;' . $pagelink($curstart, $curpage) . '&nbsp;';
        }

        $curstart += COMPLETION_REPORT_PAGE;
    }

    // Display next link.
    $nstart = $start + COMPLETION_REPORT_PAGE;
    if ($nstart < $total) {
        $pagingbar .= '&nbsp;(' . $pagelink($nstart, get_string('next'), ['class' => 'next']) . ')';
    }

    $pagingbar .= '</div>';
}

/*
 * Draw table header.
 */

// Start of table.
if (!$csv) {
    print '<br class="clearer"/>';

    $totalheader = ($total == $grandtotal) ? $total : "{$total}/{$grandtotal}";
    echo $OUTPUT->heading(get_string('allparticipants') . ": {$totalheader}", 3);

    print $pagingbar;

    if (!$total) {
        echo $OUTPUT->heading(get_string('nothingtodisplay'), 2);
        echo $OUTPUT->footer();
        exit;
    }

    print '<table id="completion-progress" class="table table-bordered generaltable flexible boxaligncenter
        completionreport" cellpadding="5" border="1">';

    // Print criteria group names.
    print PHP_EOL . '<thead><tr style="vertical-align: top">';
    echo '<th scope="row" class="rowheader" colspan="' . $leftcols . '">' .
            get_string('criteriagroup', 'completion') . '</th>';

    $currentgroup = false;
    $colcount = 0;
    for ($i = 0; $i <= count($criteria); $i++) {
        if (isset($criteria[$i])) {
            $criterion = $criteria[$i];

            if ($currentgroup && $criterion->criteriatype === $currentgroup->criteriatype) {
                ++$colcount;
                continue;
            }
        }

        // Print header cell.
        if ($colcount) {
            print '<th scope="col" colspan="' . $colcount . '" class="colheader criteriagroup">'
                    . $currentgroup->get_type_title() . '</th>';
        }

        if (isset($criteria[$i])) {
            // Move to next criteria type.
            $currentgroup = $criterion;
            $colcount = 1;
        }
    }

    // Overall course completion status.
    print '<th style="text-align: center;">' . get_string('course') . '</th>';

    print '</tr>';

    // Print aggregation methods.
    print PHP_EOL . '<tr style="vertical-align: top">';
    echo '<th scope="row" class="rowheader" colspan="' . $leftcols . '">' .
            get_string('aggregationmethod', 'completion') . '</th>';

    $currentgroup = false;
    $colcount = 0;
    for ($i = 0; $i <= count($criteria); $i++) {
        if (isset($criteria[$i])) {
            $criterion = $criteria[$i];

            if ($currentgroup && $criterion->criteriatype === $currentgroup->criteriatype) {
                ++$colcount;
                continue;
            }
        }

        // Print header cell.
        if ($colcount) {
            $hasagg = [
                COMPLETION_CRITERIA_TYPE_COURSE,
                COMPLETION_CRITERIA_TYPE_ACTIVITY,
                COMPLETION_CRITERIA_TYPE_ROLE,
            ];

            if (in_array($currentgroup->criteriatype, $hasagg)) {
                // Try load a aggregation method.
                $method = $completion->get_aggregation_method($currentgroup->criteriatype);

                $method = $method == 1 ? get_string('all') : get_string('any');
            } else {
                $method = '-';
            }

            print '<th scope="col" colspan="' . $colcount . '" class="colheader aggheader">' . $method . '</th>';
        }

        if (isset($criteria[$i])) {
            // Move to next criteria type.
            $currentgroup = $criterion;
            $colcount = 1;
        }
    }

    // Overall course aggregation method.
    print '<th scope="col" class="colheader aggheader aggcriteriacourse">';

    // Get course aggregation.
    $method = $completion->get_aggregation_method();

    print $method == 1 ? get_string('all') : get_string('any');
    print '</th>';

    print '</tr>';

    // Print criteria titles.
    if (COMPLETION_REPORT_COL_TITLES) {
        print PHP_EOL . '<tr>';
        echo '<th scope="row" class="rowheader" colspan="' . $leftcols . '">' .
                get_string('criteria', 'completion') . '</th>';

        foreach ($criteria as $criterion) {
            // Get criteria details.
            $details = $criterion->get_title_detailed();
            print '<th scope="col" class="colheader criterianame">';
            print '<div class="rotated-text-container"><span class="rotated-text">' . $details . '</span></div>';
            print '</th>';
        }

        // Overall course completion status.
        print '<th scope="col" class="colheader criterianame">';
        print '<div class="rotated-text-container"><span class="rotated-text">'
                    . get_string('coursecomplete', 'completion') . '</span></div>';
        print '</th></tr>';
    }

    // Print user heading and icons.
    print '<tr>';

    // User heading / sort option.
    print '<th scope="col" class="completion-sortchoice" style="clear: both;">';

    $sorturl = new moodle_url($url, $nameparams);
    if ($firstnamesort) {
        $sorturl->remove_params('sort');
        print get_string('firstname') . ' / ' . html_writer::link($sorturl, get_string('lastname'));
    } else {
        $sorturl->param('sort', 'firstname');
        print html_writer::link($sorturl, get_string('firstname')) . ' / ' . get_string('lastname');
    }
    print '</th>';

    // Print user identity columns.
    foreach ($extrafields as $field) {
        echo '<th scope="col" class="completion-identifyfield">' .
                \core_user\fields::get_display_name($field) . '</th>';
    }
    echo '<th scope="col" class="completion-identifyfield">' .
            get_string('enrol_status', 'report_completionall') . '</th>';

    // Print criteria icons.
    foreach ($criteria as $criterion) {
        // Generate icon details.
        $iconlink = '';
        $iconalt = ''; // Required.
        $iconattributes = ['class' => 'icon'];
        switch ($criterion->criteriatype) {
            case COMPLETION_CRITERIA_TYPE_ACTIVITY:
                // Display icon.
                $iconlink = $CFG->wwwroot . '/mod/' . $criterion->module . '/view.php?id=' . $criterion->moduleinstance;
                $iconattributes['title'] = $modinfo->cms[$criterion->moduleinstance]->get_formatted_name();
                $iconalt = get_string('modulename', $criterion->module);
                break;

            case COMPLETION_CRITERIA_TYPE_COURSE:
                // Load course.
                $crs = $DB->get_record('course', ['id' => $criterion->courseinstance]);

                // Display icon.
                $iconlink = $CFG->wwwroot . '/course/view.php?id=' . $criterion->courseinstance;
                $iconattributes['title'] = format_string($crs->fullname, true, [
                                                'context' => context_course::instance($crs->id, MUST_EXIST),
                                            ]);
                $iconalt = format_string($crs->shortname, true, ['context' => context_course::instance($crs->id)]);
                break;

            case COMPLETION_CRITERIA_TYPE_ROLE:
                // Load role.
                $role = $DB->get_record('role', ['id' => $criterion->role]);

                // Display icon.
                $iconalt = $role->name;
                break;
        }

        // Create icon alt if not supplied.
        if (!$iconalt) {
            $iconalt = $criterion->get_title();
        }

        // Print icon and cell.
        print '<th class="criteriaicon">';

        print ($iconlink ? '<a href="' . $iconlink . '" title="' . $iconattributes['title'] . '">' : '');
        print $OUTPUT->render($criterion->get_icon($iconalt, $iconattributes));
        print ($iconlink ? '</a>' : '');

        print '</th>';
    }

    // Overall course completion status.
    print '<th class="criteriaicon">';
    print $OUTPUT->pix_icon('i/course', get_string('coursecomplete', 'completion'));
    print '</th>';

    print '</tr></thead>';

    echo '<tbody>';
} else {
    // The CSV headers.
    $row = [];

    $row[] = get_string('id', 'report_completionall');
    $row[] = get_string('name', 'report_completionall');
    foreach ($extrafields as $field) {
        $row[] = \core_user\fields::get_display_name($field);
    }
    $row[] = get_string('enrol_status', 'report_completionall');
    // Add activity headers.
    foreach ($criteria as $criterion) {
        // Handle activity completion differently.
        if ($criterion->criteriatype == COMPLETION_CRITERIA_TYPE_ACTIVITY) {
            // Load activity.
            $mod = $criterion->get_mod_instance();
            $row[] = $formattedname = format_string(
                $mod->name,
                true,
                ['context' => context_module::instance($criterion->moduleinstance)]
            );
            $row[] = $formattedname . ' - ' . get_string('completiondate', 'report_completionall');
        } else {
            // Handle all other criteria.
            $row[] = strip_tags($criterion->get_title_detailed());
        }
    }

    $row[] = get_string('coursecomplete', 'completion');

    $export->add_data($row);
}


// Display a row for each user.
foreach ($progress as $user) {
    $enrolstatus = get_string('enrol_' . $user->enrolstatus, 'report_completionall');
    // User name.
    if ($csv) {
        $row = [];
        $row[] = $user->id;
        $row[] = fullname($user, has_capability('moodle/site:viewfullnames', $context));
        foreach ($extrafields as $field) {
            $row[] = $user->{$field};
        }
        $row[] = clean_param($enrolstatus, PARAM_NOTAGS);
    } else {
        print PHP_EOL . '<tr id="user-' . $user->id . '">';

        if (completion_can_view_data($user->id, $course) && $user->enrolstatus == 'active') {
            $userurl = new moodle_url('/blocks/completionstatus/details.php', ['course' => $course->id, 'user' => $user->id]);
        } else {
            $userurl = new moodle_url('/user/view.php', ['id' => $user->id, 'course' => $course->id]);
        }

        print '<th scope="row"><a href="' . $userurl->out() . '">' .
            fullname($user, has_capability('moodle/site:viewfullnames', $context)) . '</a></th>';
        foreach ($extrafields as $field) {
            echo '<td>' . s($user->{$field}) . '</td>';
        }
        echo '<td>' . $enrolstatus . '</td>';
    }

    // Progress for each course completion criteria.
    foreach ($criteria as $criterion) {
        $criteriacompletion = $completion->get_user_completion($user->id, $criterion);
        $iscomplete = $criteriacompletion->is_complete();

        // Handle activity completion differently.
        if ($criterion->criteriatype == COMPLETION_CRITERIA_TYPE_ACTIVITY) {
            // Load activity.
            $activity = $modinfo->cms[$criterion->moduleinstance];

            // Get progress information and state.
            if (array_key_exists($activity->id, $user->progress)) {
                $state = $user->progress[$activity->id]->completionstate;
            } else if ($iscomplete) {
                $state = COMPLETION_COMPLETE;
            } else {
                $state = COMPLETION_INCOMPLETE;
            }
            if ($iscomplete) {
                $date = userdate($criteriacompletion->timecompleted, $dateformat);
            } else {
                $date = '';
            }

            // Work out how it corresponds to an icon.
            switch ($state) {
                case COMPLETION_INCOMPLETE:
                    $completiontype = 'n';
                    break;
                case COMPLETION_COMPLETE:
                    $completiontype = 'y';
                    break;
                case COMPLETION_COMPLETE_PASS:
                    $completiontype = 'pass';
                    break;
                case COMPLETION_COMPLETE_FAIL:
                    $completiontype = 'fail';
                    break;
            }

            $auto = $activity->completion == COMPLETION_TRACKING_AUTOMATIC;
            $completionicon = 'completion-' . ($auto ? 'auto' : 'manual') . '-' . $completiontype;

            $describe = get_string('completion-' . $completiontype, 'completion');
            $a = new StdClass();
            $a->state     = $describe;
            $a->date      = $date;
            $a->user      = fullname($user);
            $a->activity  = $activity->get_formatted_name();
            $fulldescribe = get_string('progress-title', 'completion', $a);

            if ($csv) {
                $row[] = $describe;
                $row[] = $date;
            } else {
                print '<td class="completion-progresscell">';

                print $OUTPUT->pix_icon('i/' . $completionicon, $fulldescribe);

                print '</td>';
            }

            continue;
        }

        // Handle all other criteria.
        $completiontype = $iscomplete ? 'y' : 'n';
        $completionicon = 'completion-auto-' . $completiontype;

        $describe = get_string('completion-' . $completiontype, 'completion');

        $a = new stdClass();
        $a->state    = $describe;

        if ($iscomplete) {
            $a->date = userdate($criteriacompletion->timecompleted, $dateformat);
        } else {
            $a->date = '';
        }

        $a->user     = fullname($user);
        $a->activity = strip_tags($criterion->get_title());
        $fulldescribe = get_string('progress-title', 'completion', $a);

        if ($csv) {
            $row[] = $a->date;
        } else {
            print '<td class="completion-progresscell">';

            if ($allowmarkingcriteria === $criterion->id) {
                $describe = get_string('completion-' . $completiontype, 'completion');

                $toggleurl = new moodle_url(
                    '/report/completionall/togglecompletion.php',
                    [
                        'user' => $user->id,
                        'course' => $course->id,
                        'rolec' => $allowmarkingcriteria,
                        'sesskey' => sesskey(),
                    ]
                );

                print '<a href="' . $toggleurl->out() . '" title="'
                    . s(get_string('clicktomarkusercomplete', 'report_completionall')) . '">' .
                    $OUTPUT->pix_icon('i/completion-manual-' . ($iscomplete ? 'y' : 'n'), $describe) . '</a>';
            } else {
                print $OUTPUT->pix_icon('i/' . $completionicon, $fulldescribe);
            }

            print '</td>';
        }
    }

    // Handle overall course completion.

    // Load course completion.
    $params = [
        'userid' => $user->id,
        'course' => $course->id,
    ];

    $ccompletion = new completion_completion($params);
    $completiontype = $ccompletion->is_complete() ? 'y' : 'n';

    $describe = get_string('completion-' . $completiontype, 'completion');

    $a = new StdClass();

    if ($ccompletion->is_complete()) {
        $a->date = userdate($ccompletion->timecompleted, $dateformat);
    } else {
        $a->date = '';
    }

    $a->state    = $describe;
    $a->user     = fullname($user);
    $a->activity = strip_tags(get_string('coursecomplete', 'completion'));
    $fulldescribe = get_string('progress-title', 'completion', $a);

    if ($csv) {
        $row[] = $a->date;
    } else {
        print '<td class="completion-progresscell">';

        // Display course completion status icon.
        print $OUTPUT->pix_icon('i/completion-auto-' . $completiontype, $fulldescribe);

        print '</td>';
    }

    if ($csv) {
        $export->add_data($row);
    } else {
        print '</tr>';
    }
}

if ($csv) {
    $export->download_file();
} else {
    echo '</tbody>';
}

print '</table>';

$csvurl = new moodle_url($url, ['format' => 'csv']);
$excelurl = new moodle_url($url, ['format' => 'excelcsv']);

print '<ul class="export-actions">';
print '<li><a href="' . $csvurl->out() . '">' . get_string('csvdownload', 'completion') . '</a></li>';
print '<li><a href="' . $excelurl->out() . '">' . get_string('excelcsvdownload', 'completion') . '</a></li>';
print '</ul>';

echo $OUTPUT->footer($course);

// Trigger a report viewed event.
$event = \report_completionall\event\report_viewed::create(['context' => $context]);
$event->trigger();
