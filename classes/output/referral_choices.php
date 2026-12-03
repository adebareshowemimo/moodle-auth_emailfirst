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

namespace auth_emailfirst\output;

use auth_emailfirst\local\referral_options;

/**
 * Template context for the referral manager and its AJAX list updates.
 *
 * @package    auth_emailfirst
 * @copyright  2026 Course Commerce Pro
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class referral_choices implements \templatable {
    /**
     * Export the current list in signup order with its reporting history.
     *
     * @param \renderer_base $output Renderer for the template.
     * @return array Template data.
     */
    public function export_for_template(\renderer_base $output): array {
        $active = [];
        $removed = [];
        $items = referral_options::items();
        $movable = array_values(array_filter($items, static function (array $item): bool {
            return $item['enabled'] && $item['key'] !== referral_options::OTHER_KEY;
        }));
        $first = $movable[0]['key'] ?? null;
        $last = $movable[count($movable) - 1]['key'] ?? null;
        foreach ($items as $item) {
            $item['protected'] = $item['key'] === referral_options::OTHER_KEY;
            if ($item['enabled']) {
                $item['editlabel'] = get_string('referralchoices_editlabel', 'auth_emailfirst', $item['label']);
                $item['canmoveup'] = $item['key'] !== $first;
                $item['canmovedown'] = $item['key'] !== $last;
                $active[] = $item;
            } else {
                $removed[] = $item;
            }
        }
        $url = new \moodle_url('/auth/emailfirst/referralchoices.php');
        return [
            'actionurl' => $url->out(false),
            'sesskey' => sesskey(),
            'active' => $active,
            'removed' => $removed,
            'hasremoved' => !empty($removed),
        ];
    }
}
