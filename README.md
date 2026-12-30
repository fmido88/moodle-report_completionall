# moodle-report_completionall
Same as activity completion and course completion reports but showing all students even suspended.

Supports Moodle 5.1 and 5.2. See [CHANGES.md](CHANGES.md) for what is new.

This is just the same as activity completion report and course completion report in the course level but with the option to show all students including the not active and suspended ones.
No credit for me.
Inspired from the ticket MDL-63164 so this is a solution till it resolved.
Most of the code just copied from completionlib.php, report_progress, report_completion and core\course to override the process.
