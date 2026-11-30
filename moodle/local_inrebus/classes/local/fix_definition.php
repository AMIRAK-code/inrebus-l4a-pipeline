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
 * Describes one fix a check offers to the handler.
 *
 * @package    local_inrebus
 * @copyright  2026 inRebus Digital Learning
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class fix_definition {

    /** @var string Low risk: may run after a dry run without a second confirmation. */
    public const RISK_SAFE = 'safe';

    /** @var string Changes configuration or sends mail: the user must confirm after the dry run. */
    public const RISK_CONFIRM = 'confirm';

    /**
     * Constructor.
     *
     * @param string $id Fix id, unique within its check ([a-z0-9_]+).
     * @param string $label Short button label (already translated).
     * @param string $description What the fix does (already translated).
     * @param string $risk One of the RISK_ constants.
     * @param bool $autosafe True if the scheduled task may run it unattended when autofix is on.
     */
    public function __construct(
        public readonly string $id,
        public readonly string $label,
        public readonly string $description,
        public readonly string $risk = self::RISK_CONFIRM,
        public readonly bool $autosafe = false,
    ) {
    }
}
