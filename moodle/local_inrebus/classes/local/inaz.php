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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace local_inrebus\local;

/**
 * Read-only access to Dussmann's custom Inaz integration tables.
 *
 * The tables live in the Moodle database but (apart from the re-created legacy SCORM track table) without the
 * mdl_ prefix, so $DB cannot reach them through {braces}: they are queried with raw SQL naming the table
 * directly. They exist only on Dussmann, so every caller must check available() first and fall back to the
 * normal behaviour when a table is missing. Only counts and the import log are read, never tax codes (CF).
 *
 * @package    local_inrebus
 * @copyright  2026 inRebus Digital Learning
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class inaz {

    /** @var bool[] Table existence cache for this request, keyed by lower-case table name. */
    private static array $cache = [];

    /**
     * Whether a table exists in the current database schema (cached for the request).
     *
     * information_schema.tables is queried with table_schema = current_schema() on PostgreSQL and DATABASE() on
     * MySQL/MariaDB. Other database families report false, which means "use today's behaviour".
     *
     * @param string $table Full table name as stored in the database (no braces, prefix included if any).
     * @return bool
     */
    public static function available(string $table): bool {
        global $DB;

        $table = \core_text::strtolower($table);
        if (array_key_exists($table, self::$cache)) {
            return self::$cache[$table];
        }
        $exists = false;
        try {
            $schema = null;
            switch ($DB->get_dbfamily()) {
                case 'postgres':
                    $schema = 'current_schema()';
                    break;
                case 'mysql':
                    $schema = 'DATABASE()';
                    break;
            }
            if ($schema !== null) {
                $exists = $DB->record_exists_sql("SELECT 1
                                                    FROM information_schema.tables
                                                   WHERE table_schema = $schema AND LOWER(table_name) = :tablename",
                    ['tablename' => $table]);
            }
        } catch (\Throwable $e) {
            debugging('local_inrebus: cannot look up table ' . $table . ': ' . $e->getMessage(), DEBUG_DEVELOPER);
            $exists = false;
        }
        self::$cache[$table] = $exists;
        return $exists;
    }

    /**
     * Forget the cached table lookups (tests create and drop the tables).
     */
    public static function reset_cache(): void {
        self::$cache = [];
    }

    /**
     * Name of Moodle's legacy SCORM track table as the database knows it (what {scorm_scoes_track} expands to).
     *
     * @return string
     */
    public static function legacy_track_table(): string {
        global $DB;
        return $DB->get_prefix() . 'scorm_scoes_track';
    }

    /**
     * SQL that selects the ids of every Inaz user, for use inside IN (...) / NOT IN (...).
     *
     * @return array|null [sql, params], or null when erp_user_update does not exist.
     */
    public static function user_ids_sql(): ?array {
        if (!self::available('erp_user_update')) {
            return null;
        }
        return ['SELECT userid FROM erp_user_update', []];
    }

    /**
     * The most recent Inaz import files, newest first.
     *
     * filedate is a timestamp column; it is converted to a Unix time with strtotime() in the PHP time zone,
     * which Moodle sets to the server time zone (the database session is assumed to use the same).
     *
     * @param int $n Number of rows.
     * @return \stdClass[] Each with filedate (int), filename, result, fileinfo (plain text); empty if no table.
     */
    public static function last_files(int $n): array {
        global $DB;

        if (!self::available('erp_file_log')) {
            return [];
        }
        $rows = $DB->get_records_sql(
            "SELECT filedate, filename, result, fileinfo FROM erp_file_log ORDER BY filedate DESC", [], 0, max(1, $n));
        $files = [];
        foreach ($rows as $row) {
            $time = strtotime((string) $row->filedate);
            $files[] = (object) [
                'filedate' => $time === false ? 0 : $time,
                'filename' => (string) $row->filename,
                'result' => (string) $row->result,
                'fileinfo' => (string) $row->fileinfo,
            ];
        }
        return $files;
    }

    /**
     * The most recent rows of the custom task log, newest first.
     *
     * @param int $n Number of rows.
     * @return \stdClass[] Each with date (int Unix time), task, message; empty if no table.
     */
    public static function recent_task_messages(int $n): array {
        global $DB;

        if (!self::available('aux_log_task')) {
            return [];
        }
        $rows = $DB->get_records_sql(
            "SELECT id, date, task, message FROM aux_log_task ORDER BY id DESC", [], 0, max(1, $n));
        $messages = [];
        foreach ($rows as $row) {
            $time = strtotime((string) $row->date);
            $messages[] = (object) [
                'date' => $time === false ? 0 : $time,
                'task' => (string) $row->task,
                'message' => (string) $row->message,
            ];
        }
        return $messages;
    }

    /**
     * Whether the tables needed to compare Inaz completion with Moodle's exist.
     *
     * @return bool
     */
    public static function completion_available(): bool {
        return self::available('erp_courses') && self::available('erp_courses_users');
    }

    /**
     * Per mapped course, learners Inaz counts as passed (passed = 'SI' or a completion date) without a Moodle
     * course completion, and learners Moodle completed that Inaz does not count as passed.
     *
     * Only active Inaz enrolments (active is 1 or null) of users who are not deleted are compared. erp_courses.courseid
     * is mdl_course.id; erp_courses_users.id_course is erp_courses.id. Counts only, no user data.
     *
     * @return \stdClass[] Courses with a difference: erpid, coursecode, courseid, coursename, inazonly, moodleonly.
     */
    public static function completion_mismatches(): array {
        global $DB;

        if (!self::completion_available()) {
            return [];
        }
        $passed = "CASE WHEN ecu.passed = 'SI' OR ecu.completiondate IS NOT NULL THEN 1 ELSE 0 END";
        $done = "CASE WHEN cc.timecompleted IS NOT NULL AND cc.timecompleted > 0 THEN 1 ELSE 0 END";
        $rows = $DB->get_records_sql("SELECT t.*
                                        FROM (SELECT ec.id AS erpid, ec.coursecode AS coursecode, c.id AS courseid,
                                                     c.fullname AS coursename,
                                                     SUM(CASE WHEN $passed = 1 AND $done = 0 THEN 1 ELSE 0 END) AS inazonly,
                                                     SUM(CASE WHEN $passed = 0 AND $done = 1 THEN 1 ELSE 0 END) AS moodleonly
                                                FROM erp_courses ec
                                                JOIN {course} c ON c.id = ec.courseid
                                                JOIN erp_courses_users ecu ON ecu.id_course = ec.id
                                                JOIN {user} u ON u.id = ecu.userid AND u.deleted = 0
                                           LEFT JOIN {course_completions} cc ON cc.course = c.id AND cc.userid = u.id
                                               WHERE COALESCE(ecu.active, 1) = 1
                                            GROUP BY ec.id, ec.coursecode, c.id, c.fullname) t
                                       WHERE t.inazonly > 0 OR t.moodleonly > 0
                                    ORDER BY t.coursename, t.erpid");
        $result = [];
        foreach ($rows as $row) {
            $result[] = (object) [
                'erpid' => (int) $row->erpid,
                'coursecode' => (string) $row->coursecode,
                'courseid' => (int) $row->courseid,
                'coursename' => (string) $row->coursename,
                'inazonly' => (int) $row->inazonly,
                'moodleonly' => (int) $row->moodleonly,
            ];
        }
        return $result;
    }

    /**
     * Latest write times of the legacy SCORM track table and of Moodle's current SCORM values table.
     *
     * @return array|null [legacy max timemodified, current max timemodified] (0 for an empty table), or null
     *                    when the legacy table does not exist.
     */
    public static function scorm_track_times(): ?array {
        global $DB;

        if (!self::available(self::legacy_track_table())) {
            return null;
        }
        // The legacy table is named through {scorm_scoes_track}: Moodle adds the prefix, as in legacy_track_table().
        $old = (int) $DB->get_field_sql("SELECT COALESCE(MAX(timemodified), 0) FROM {scorm_scoes_track}");
        $new = (int) $DB->get_field_sql("SELECT COALESCE(MAX(timemodified), 0) FROM {scorm_scoes_value}");
        return [$old, $new];
    }
}
