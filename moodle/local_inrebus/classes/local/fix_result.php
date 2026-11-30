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
 * The outcome of one fix run (or dry run).
 *
 * @package    local_inrebus
 * @copyright  2026 inRebus Digital Learning
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class fix_result {

    /**
     * Constructor.
     *
     * @param bool $success Whether the fix (or dry run) completed.
     * @param string $message One line for the user (already translated, plain text).
     * @param int $affected How many records were (or would be) changed.
     * @param string[] $details Plain-text lines, e.g. one per affected learner.
     */
    public function __construct(
        public readonly bool $success,
        public readonly string $message,
        public readonly int $affected = 0,
        public readonly array $details = [],
    ) {
    }

    /**
     * A successful outcome.
     *
     * @param string $message
     * @param int $affected
     * @param string[] $details
     * @return self
     */
    public static function success(string $message, int $affected = 0, array $details = []): self {
        return new self(true, $message, $affected, $details);
    }

    /**
     * A failed outcome.
     *
     * @param string $message
     * @param string[] $details
     * @return self
     */
    public static function failure(string $message, array $details = []): self {
        return new self(false, $message, 0, $details);
    }
}
