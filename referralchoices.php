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

/**
 * Manage the choices displayed in the signup referral dropdown.
 *
 * @package    auth_emailfirst
 * @copyright  2026 Course Commerce Pro
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use auth_emailfirst\local\referral_options;

require_once('../../config.php');
require_once($CFG->libdir . '/adminlib.php');

admin_externalpage_setup('auth_emailfirst_referralchoices');
$url = new moodle_url('/auth/emailfirst/referralchoices.php');
$settingsurl = new moodle_url('/admin/settings.php', ['section' => 'authsettingemailfirst']);
$title = get_string('referralchoices_manage', 'auth_emailfirst');
$PAGE->set_url($url);
$PAGE->set_title($title);
$PAGE->set_heading($title);

if (data_submitted()) {
    require_sesskey();
    $action = required_param('action', PARAM_ALPHA);
    $key = optional_param('choicekey', '', PARAM_ALPHANUMEXT);
    $label = optional_param('choicelabel', '', PARAM_TEXT);
    try {
        referral_options::apply_change($action, $key, $label);
    } catch (moodle_exception $e) {
        if ($e->module !== 'auth_emailfirst') {
            throw $e;
        }
        redirect($url, $e->getMessage(), null, \core\output\notification::NOTIFY_ERROR);
    }
    redirect($url, get_string('changessaved'), null, \core\output\notification::NOTIFY_SUCCESS);
}

$active = [];
$removed = [];
foreach (referral_options::items() as $item) {
    if ($item['enabled']) {
        $item['requiresdetails'] = $item['key'] === 'other';
        $item['editlabel'] = get_string('referralchoices_editlabel', 'auth_emailfirst', $item['label']);
        $item['canmoveup'] = !empty($active);
        $item['canmovedown'] = true;
        $active[] = $item;
    } else {
        $removed[] = $item;
    }
}
if ($active) {
    $active[count($active) - 1]['canmovedown'] = false;
}

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('auth_emailfirst/referralchoices', [
    'actionurl' => $url->out(false),
    'settingsurl' => $settingsurl->out(false),
    'sesskey' => sesskey(),
    'active' => $active,
    'removed' => $removed,
    'hasremoved' => !empty($removed),
]);
echo $OUTPUT->footer();
