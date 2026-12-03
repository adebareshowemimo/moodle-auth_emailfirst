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

namespace auth_emailfirst\external;

use auth_emailfirst\local\referral_options;
use auth_emailfirst\output\referral_choices;
use external_api;
use external_function_parameters;
use external_single_structure;
use external_value;

defined('MOODLE_INTERNAL') || die();

// Load the external API classes on Moodle versions supported before 4.2.
require_once($CFG->libdir . '/externallib.php');

/**
 * Apply an administrator's referral change without reloading the manager.
 *
 * @package    auth_emailfirst
 * @copyright  2026 Course Commerce Pro
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class update_referral_choice extends external_api {
    /**
     * Describe the referral action and its input values.
     *
     * @return external_function_parameters Input description.
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'action' => new external_value(PARAM_ALPHA, 'The action to apply'),
            'key' => new external_value(PARAM_ALPHANUMEXT, 'The existing referral key, or an empty string for a new choice'),
            'label' => new external_value(PARAM_TEXT, 'The choice label for an add or edit action'),
        ]);
    }

    /**
     * Save the change and render the updated list.
     *
     * @param string $action The action to apply.
     * @param string $key The referral key.
     * @param string $label The new label, if applicable.
     * @return array The replacement list markup.
     */
    public static function execute(string $action, string $key, string $label): array {
        global $PAGE;

        $params = self::validate_parameters(self::execute_parameters(), ['action' => $action, 'key' => $key, 'label' => $label]);
        $context = \context_system::instance();
        self::validate_context($context);
        require_capability('moodle/site:config', $context);

        referral_options::apply_change($params['action'], $params['key'], $params['label']);
        $renderer = $PAGE->get_renderer('core');
        $view = new referral_choices();
        $html = $renderer->render_from_template('auth_emailfirst/referralchoices_list', $view->export_for_template($renderer));
        return ['html' => $html];
    }

    /**
     * Describe the rendered response.
     *
     * @return external_single_structure Response description.
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'html' => new external_value(PARAM_RAW, 'Rendered HTML for the referral lists'),
        ]);
    }
}
