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
 * Finds learners who completed a course but lack details a certificate needs (issue 2).
 *
 * The required details come from the requiredfields setting: one line per core user field
 * (firstname, idnumber, city, ...) or per custom profile field written as profile_field_<shortname>.
 * Only active users (not deleted, not suspended) with course_completions.timecompleted > 0 are listed.
 *
 * @package    local_inrebus
 * @copyright  2026 inRebus Digital Learning
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class cert_gaps {

    /** @var string[] Core user fields that may be required (all are columns of the user table). */
    public const CORE_FIELDS = [
        'firstname', 'lastname', 'email', 'idnumber', 'institution', 'department',
        'city', 'country', 'phone1', 'phone2', 'address',
    ];

    /** @var string Prefix of a custom profile field entry, as used by Upload users. */
    public const PROFILE_PREFIX = 'profile_field_';

    /** @var int Users per profile data query, to keep the IN list short. */
    private const CHUNK = 1000;

    /**
     * Parse the requiredfields setting.
     *
     * @return array{fields: array[], errors: string[]} fields: list of
     *      ['type' => 'core'|'profile', 'name' => string, 'label' => string, 'fieldid' => int, 'datatype' => string];
     *      errors: the configured names that are neither an allowed core field nor an existing profile field.
     */
    public static function required_fields(): array {
        global $DB;

        $setting = (string) get_config('local_inrebus', 'requiredfields');
        $names = [];
        foreach (preg_split('/[\r\n]+/', $setting) as $line) {
            $line = trim($line);
            if ($line !== '' && !in_array($line, $names, true)) {
                $names[] = $line;
            }
        }

        // One query for every configured profile field (table user_info_field, see lib/db/install.xml).
        $shortnames = [];
        foreach ($names as $name) {
            if (str_starts_with($name, self::PROFILE_PREFIX)) {
                $shortnames[] = substr($name, strlen(self::PROFILE_PREFIX));
            }
        }
        $profilefields = [];
        if ($shortnames) {
            foreach ($DB->get_records_list('user_info_field', 'shortname', $shortnames) as $record) {
                $profilefields[$record->shortname] = $record;
            }
        }

        $fields = [];
        $errors = [];
        foreach ($names as $name) {
            $shortname = str_starts_with($name, self::PROFILE_PREFIX) ? substr($name, strlen(self::PROFILE_PREFIX)) : null;
            if (in_array($name, self::CORE_FIELDS, true)) {
                $fields[] = [
                    'type' => 'core',
                    'name' => $name,
                    'label' => get_string('certs_field_' . $name, 'local_inrebus'),
                    'fieldid' => 0,
                    'datatype' => '',
                ];
            } else if ($shortname !== null && isset($profilefields[$shortname])) {
                $record = $profilefields[$shortname];
                $fields[] = [
                    'type' => 'profile',
                    'name' => $name,
                    'label' => format_string($record->name, true,
                        ['context' => \context_system::instance(), 'escape' => false]),
                    'fieldid' => (int) $record->id,
                    'datatype' => (string) $record->datatype,
                ];
            } else {
                $errors[] = $name;
            }
        }
        return ['fields' => $fields, 'errors' => $errors];
    }

    /**
     * Learners with missing details, one row per completed course.
     *
     * @param int|null $courseid Only this course, or null for all courses.
     * @param int $limitfrom Rows to skip.
     * @param int $limitnum Most rows to return; 0 for all.
     * @return \stdClass[] Each with userid, username, fullname, email, courseid, coursename (plain text),
     *      timecompleted, missing (labels) and missingnames (field names, as Upload users spells them).
     */
    public static function find(?int $courseid = null, int $limitfrom = 0, int $limitnum = 0): array {
        $rows = self::compute($courseid);
        if ($limitfrom > 0 || $limitnum > 0) {
            $rows = array_slice($rows, max(0, $limitfrom), $limitnum > 0 ? $limitnum : null);
        }
        return $rows;
    }

    /**
     * Number of rows find() returns for the same course filter.
     *
     * @param int|null $courseid
     * @return int
     */
    public static function count(?int $courseid = null): int {
        return count(self::compute($courseid));
    }

    /**
     * Build the full list: one query for completions with the core fields, then the profile data
     * of the candidate users in chunks. No per-user queries.
     *
     * @param int|null $courseid
     * @return \stdClass[]
     */
    private static function compute(?int $courseid): array {
        global $DB;

        $config = self::required_fields();
        $fields = $config['fields'];
        if (!$fields) {
            return [];
        }
        $corefields = array_values(array_filter($fields, fn($f) => $f['type'] === 'core'));
        $profilefields = array_values(array_filter($fields, fn($f) => $f['type'] === 'profile'));

        // Name fields that fullname() may need, plus the required core fields. Names are whitelisted, safe to inline.
        $columns = ['username', 'email', 'firstname', 'lastname', 'firstnamephonetic', 'lastnamephonetic',
            'middlename', 'alternatename'];
        foreach ($corefields as $field) {
            $columns[] = $field['name'];
        }
        $select = implode(', ', array_map(fn($c) => "u.$c", array_unique($columns)));

        $params = ['siteid' => SITEID];
        $where = "cc.timecompleted > 0 AND u.deleted = 0 AND u.suspended = 0 AND c.id <> :siteid";
        if ($courseid) {
            $where .= " AND cc.course = :courseid";
            $params['courseid'] = $courseid;
        }
        $sql = "SELECT cc.id AS ccid, cc.userid, cc.course AS courseid, cc.timecompleted,
                       c.fullname AS coursename, $select
                  FROM {course_completions} cc
                  JOIN {user} u ON u.id = cc.userid
                  JOIN {course} c ON c.id = cc.course
                 WHERE $where
              ORDER BY c.fullname, u.lastname, u.firstname, u.id, cc.id";

        // Without a custom profile field the rows can be dropped while reading; with one, every
        // completed learner stays a candidate until the profile data is known.
        $candidates = [];
        $rs = $DB->get_recordset_sql($sql, $params);
        foreach ($rs as $record) {
            $missing = [];
            $missingnames = [];
            foreach ($corefields as $field) {
                if (trim((string) $record->{$field['name']}) === '') {
                    $missing[] = $field['label'];
                    $missingnames[] = $field['name'];
                }
            }
            if (!$missing && !$profilefields) {
                continue;
            }
            $row = new \stdClass();
            $row->userid = (int) $record->userid;
            $row->username = (string) $record->username;
            $row->fullname = fullname($record);
            $row->email = (string) $record->email;
            $row->courseid = (int) $record->courseid;
            $row->coursename = format_string($record->coursename, true,
                ['context' => \context_system::instance(), 'escape' => false]);
            $row->timecompleted = (int) $record->timecompleted;
            $row->missing = $missing;
            $row->missingnames = $missingnames;
            $candidates[] = $row;
        }
        $rs->close();

        if ($profilefields) {
            $candidates = self::apply_profile_data($candidates, $profilefields);
        }
        return $candidates;
    }

    /**
     * Add missing custom profile fields to the candidate rows and drop rows with nothing missing.
     *
     * @param \stdClass[] $candidates
     * @param array[] $profilefields Entries of required_fields() with type 'profile'.
     * @return \stdClass[]
     */
    private static function apply_profile_data(array $candidates, array $profilefields): array {
        global $DB;

        $userids = [];
        foreach ($candidates as $row) {
            $userids[$row->userid] = $row->userid;
        }
        $fieldids = array_column($profilefields, 'fieldid');
        $datatypes = array_column($profilefields, 'datatype', 'fieldid');
        $present = []; // Key "userid:fieldid" for every non-empty value.

        foreach (array_chunk(array_values($userids), self::CHUNK) as $chunk) {
            [$usql, $uparams] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED, 'uid');
            [$fsql, $fparams] = $DB->get_in_or_equal($fieldids, SQL_PARAMS_NAMED, 'fid');
            $rs = $DB->get_recordset_sql(
                "SELECT d.id, d.userid, d.fieldid, d.data
                   FROM {user_info_data} d
                  WHERE d.userid $usql AND d.fieldid $fsql",
                $uparams + $fparams);
            foreach ($rs as $data) {
                $value = trim((string) $data->data);
                // Date/time stores 0 when unset (its is_empty() in user/profile/field/datetime). A checkbox
                // counts as filled once any value is stored, as in core, so an unticked box is not a gap.
                $unset = ($datatypes[$data->fieldid] ?? '') === 'datetime' && $value === '0';
                if ($value === '' || $unset) {
                    continue;
                }
                $present[$data->userid . ':' . $data->fieldid] = true;
            }
            $rs->close();
        }

        $result = [];
        foreach ($candidates as $row) {
            foreach ($profilefields as $field) {
                if (!isset($present[$row->userid . ':' . $field['fieldid']])) {
                    $row->missing[] = $field['label'];
                    $row->missingnames[] = $field['name'];
                }
            }
            if ($row->missing) {
                $result[] = $row;
            }
        }
        return $result;
    }
}
