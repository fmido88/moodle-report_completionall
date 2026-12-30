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

namespace report_completionall;

/**
 * Tests for the enrolment status filters of the reports.
 *
 * @package    report_completionall
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(completion_info::class)]
final class completion_info_test extends \advanced_testcase {
    /** @var \stdClass the course */
    private $course;

    /** @var int[] user ids indexed by a name describing their enrolments */
    private $users = [];

    /**
     * Create users with every kind of enrolment.
     */
    protected function setUp(): void {
        global $DB, $CFG;
        parent::setUp();
        require_once($CFG->libdir . '/completionlib.php');
        $this->resetAfterTest();
        // Allowed to see the users who are not active.
        $this->setAdminUser();

        $generator = $this->getDataGenerator();
        $this->course = $generator->create_course(['enablecompletion' => 1]);
        $courseid = $this->course->id;
        $student = $DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST);

        $manual = enrol_get_plugin('manual');
        $self = enrol_get_plugin('self');
        $manualinstance = $DB->get_record('enrol', ['courseid' => $courseid, 'enrol' => 'manual'], '*', MUST_EXIST);
        $selfinstance = $DB->get_record('enrol', ['courseid' => $courseid, 'enrol' => 'self'], '*', MUST_EXIST);
        $self->update_status($selfinstance, ENROL_INSTANCE_ENABLED);
        $disabledid = $self->add_instance($this->course, ['status' => ENROL_INSTANCE_DISABLED, 'roleid' => $student]);
        $disabledinstance = $DB->get_record('enrol', ['id' => $disabledid], '*', MUST_EXIST);

        $past = time() - WEEKSECS;
        $older = time() - 2 * WEEKSECS;

        $names = [
            'active', 'suspended', 'expired', 'expiredsuspended', 'twosuspended',
            'mixed', 'disabledmethod', 'tworoles', 'categoryrole', 'expiredandsuspended', 'expiredanddisabled',
        ];
        foreach ($names as $name) {
            $this->users[$name] = $generator->create_user(['firstname' => 'User', 'lastname' => $name])->id;
        }

        $manual->enrol_user($manualinstance, $this->users['active'], $student);
        $manual->enrol_user($manualinstance, $this->users['suspended'], $student, 0, 0, ENROL_USER_SUSPENDED);
        $manual->enrol_user($manualinstance, $this->users['expired'], $student, $older, $past);
        $manual->enrol_user($manualinstance, $this->users['expiredsuspended'], $student, $older, $past, ENROL_USER_SUSPENDED);
        $manual->enrol_user($manualinstance, $this->users['twosuspended'], $student, 0, 0, ENROL_USER_SUSPENDED);
        $self->enrol_user($selfinstance, $this->users['twosuspended'], $student, 0, 0, ENROL_USER_SUSPENDED);
        $manual->enrol_user($manualinstance, $this->users['mixed'], $student, 0, 0, ENROL_USER_SUSPENDED);
        $self->enrol_user($selfinstance, $this->users['mixed'], $student, $past);
        $self->enrol_user($disabledinstance, $this->users['disabledmethod'], $student);
        $manual->enrol_user($manualinstance, $this->users['tworoles'], $student);
        $generator->role_assign('teacher', $this->users['tworoles'], \context_course::instance($courseid));
        $manual->enrol_user($manualinstance, $this->users['expiredandsuspended'], $student, $older, $past);
        $self->enrol_user($selfinstance, $this->users['expiredandsuspended'], $student, 0, 0, ENROL_USER_SUSPENDED);
        $manual->enrol_user($manualinstance, $this->users['expiredanddisabled'], $student, $older, $past);
        $self->enrol_user($disabledinstance, $this->users['expiredanddisabled'], $student);
        // Enrolled in the course, but the role is given at the category level only.
        $manual->enrol_user($manualinstance, $this->users['categoryrole']);
        $generator->role_assign(
            'student',
            $this->users['categoryrole'],
            \context_coursecat::instance($this->course->category)
        );
    }

    /**
     * The users expected by each filter.
     *
     * @return array
     */
    public static function filter_provider(): array {
        return [
            'all' => ['all', [
                'active', 'suspended', 'expired', 'expiredsuspended', 'twosuspended',
                'mixed', 'disabledmethod', 'tworoles', 'categoryrole', 'expiredandsuspended', 'expiredanddisabled',
            ]],
            'active' => ['active', ['active', 'mixed', 'tworoles', 'categoryrole']],
            'suspended' => ['suspended', ['suspended', 'expiredsuspended', 'twosuspended', 'disabledmethod']],
            'notsuspended' => ['notsuspended', [
                'active', 'mixed', 'tworoles', 'categoryrole', 'expired', 'expiredandsuspended', 'expiredanddisabled',
            ]],
            'notactive' => ['notactive', [
                'suspended', 'expired', 'expiredsuspended', 'twosuspended', 'disabledmethod',
                'expiredandsuspended', 'expiredanddisabled',
            ]],
            'notcurrent' => ['notcurrent', ['expired', 'expiredandsuspended', 'expiredanddisabled']],
        ];
    }

    /**
     * The list of users matches the count and every user has the right label.
     *
     * @param string $filter
     * @param string[] $expected
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('filter_provider')]
    public function test_filters(string $filter, array $expected): void {
        $labels = [
            'active' => 'active',
            'suspended' => 'suspended',
            'expired' => 'notcurrent',
            'expiredsuspended' => 'suspended',
            'twosuspended' => 'suspended',
            'mixed' => 'active',
            'disabledmethod' => 'suspended',
            'tworoles' => 'active',
            'categoryrole' => 'active',
            'expiredandsuspended' => 'notcurrent',
            'expiredanddisabled' => 'notcurrent',
        ];
        $completion = new completion_info($this->course, $filter);
        $users = $completion->get_progress_all('', [], 0, 'u.lastname ASC', 0, 0);

        $expectedids = array_map(function ($name) {
            return $this->users[$name];
        }, $expected);
        $this->assertEqualsCanonicalizing($expectedids, array_keys($users));
        $this->assertEquals(count($expected), $completion->get_num_tracked_users());

        foreach ($expected as $name) {
            $this->assertSame($labels[$name], $users[$this->users[$name]]->enrolstatus, $name);
        }
    }

    /**
     * Pages are full and the name filter works with the status filter.
     */
    public function test_paging_and_name_filter(): void {
        global $DB;
        $completion = new completion_info($this->course, 'notactive');

        $seen = [];
        foreach ([0 => 2, 2 => 2, 4 => 2, 6 => 1] as $start => $count) {
            $users = $completion->get_progress_all('', [], 0, 'u.lastname ASC', 2, $start);
            $this->assertCount($count, $users);
            $seen = array_merge($seen, array_keys($users));
        }
        $this->assertCount(7, array_unique($seen));

        $where = $DB->sql_like('u.lastname', ':silast', false, false);
        $params = ['silast' => 'e%'];
        $users = $completion->get_progress_all($where, $params, 0, 'u.lastname ASC', 0, 0);
        $this->assertEqualsCanonicalizing(
            [
                    $this->users['expired'], $this->users['expiredsuspended'],
                    $this->users['expiredandsuspended'], $this->users['expiredanddisabled'],
            ],
            array_keys($users)
        );
        $this->assertEquals(4, $completion->get_num_tracked_users($where, $params));
    }

    /**
     * Every user is exactly one of active, not current or suspended.
     */
    public function test_statuses_are_a_partition(): void {
        $ids = [];
        foreach (['all', 'active', 'notcurrent', 'suspended'] as $filter) {
            $completion = new completion_info($this->course, $filter);
            $ids[$filter] = array_keys($completion->get_progress_all('', [], 0, 'u.lastname ASC', 0, 0));
        }
        $parts = array_merge($ids['active'], $ids['notcurrent'], $ids['suspended']);
        $this->assertEqualsCanonicalizing($ids['all'], $parts);
    }

    /**
     * Without the capability to view suspended users, only the active users can be seen,
     * whatever filter is asked for.
     */
    public function test_suspended_users_need_the_capability(): void {
        $generator = $this->getDataGenerator();
        $active = ['active', 'mixed', 'tworoles', 'categoryrole'];
        $activeids = array_map(function ($name) {
            return $this->users[$name];
        }, $active);

        foreach (['teacher' => false, 'editingteacher' => true] as $role => $allowed) {
            $staff = $generator->create_user();
            $generator->enrol_user($staff->id, $this->course->id, $role);
            $this->setUser($staff);

            foreach (completion_info::STATS as $filter) {
                $completion = new completion_info($this->course, $filter);
                $this->assertSame(!$allowed, $completion->onlyactiveallowed);
                $ids = array_keys($completion->get_progress_all('', [], 0, 'u.lastname ASC', 0, 0));
                if (!$allowed) {
                    $this->assertEqualsCanonicalizing($activeids, $ids, $filter);
                    $this->assertEquals(count($activeids), $completion->get_num_tracked_users(), $filter);
                }
            }

            $completion = new completion_info($this->course);
            $this->assertTrue($completion->is_tracked_user($this->users['active']));
            $this->assertSame($allowed, $completion->is_tracked_user($this->users['suspended']), $role);
            $this->assertSame($allowed, $completion->is_tracked_user($this->users['expired']), $role);
        }
    }

    /**
     * The activity report needs both the progress capability and the one of this plugin.
     */
    public function test_progress_report_needs_both_capabilities(): void {
        $generator = $this->getDataGenerator();
        $context = \context_course::instance($this->course->id);
        $capabilities = completion_info::PROGRESS_CAPABILITIES;

        foreach ([[$capabilities[0]], [$capabilities[1]], $capabilities] as $allowed) {
            $roleid = $generator->create_role();
            foreach ($allowed as $capability) {
                assign_capability($capability, CAP_ALLOW, $roleid, $context);
            }
            $user = $generator->create_user();
            role_assign($roleid, $user->id, $context);
            $this->setUser($user);

            $both = count($allowed) == 2;
            $this->assertSame($both, completion_info::can_view_progress($context));
            try {
                completion_info::require_view_progress($context);
                $this->assertTrue($both, 'No exception with ' . implode(', ', $allowed));
            } catch (\required_capability_exception $e) {
                $this->assertFalse($both, $e->getMessage());
            }
        }
    }

    /**
     * Unknown filter values fall back to all.
     */
    public function test_clean_enrolstat(): void {
        $this->assertSame('all', completion_info::clean_enrolstat('" onmouseover="x'));
        $this->assertSame('notactive', completion_info::clean_enrolstat('notactive'));
        $completion = new completion_info($this->course, 'nonsense');
        $this->assertSame('all', $completion->enrolstat);
    }

    /**
     * The inherited methods can use the course.
     */
    public function test_inherited_methods_have_the_course(): void {
        $completion = new completion_info($this->course);
        $this->assertFalse($completion->has_activities());
    }
}
