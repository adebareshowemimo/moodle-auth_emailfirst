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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace auth_emailfirst\local;

/**
 * Referral choices used on the Starter U signup form.
 *
 * @package    auth_emailfirst
 * @copyright  2026 Course Commerce Pro
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class referral_options {
    /** @var string Prefix for choices entered in the plugin settings. */
    private const ADDITIONAL_KEY_PREFIX = 'emailfirst_additional_';

    /** @var string[] Original choice keys, including the catch-all last. */
    private const DEFAULT_KEYS = [
        'search_engine', 'social_media', 'friend_family', 'colleague', 'online_ad',
        'blog_article', 'email_newsletter', 'event_conference', 'youtube', 'podcast',
        'billboard', 'ai_chat', 'black_chamber_raleigh', 'carolinas_aacc',
        'flywheel_foundation', 'livingstone_college', 'mitchell_cc_sbc',
        'rocky_mount_chamber', 'southeastern_cc_sbc', 'other',
    ];

    /**
     * Return active choices, preserving existing site-specific wording and order.
     *
     * The former plugin stored editable options in auth_emailfirst_referral. Older
     * installations without that table still get the original Starter U choices.
     *
     * @param bool $enabledonly Include only choices currently available at signup.
     * @return array<string, string> Choice key to display label.
     */
    public static function choices(bool $enabledonly = true): array {
        global $DB;

        $choices = [];
        $enabledchoices = [];
        if ($DB->get_manager()->table_exists('auth_emailfirst_referral')) {
            $records = $DB->get_records(
                'auth_emailfirst_referral',
                $enabledonly ? ['enabled' => 1] : null,
                'sortorder ASC, id ASC'
            );
            foreach ($records as $record) {
                $choices[$record->optionkey] = format_string(
                    $record->label,
                    true,
                    ['context' => \context_system::instance()]
                );
                if ($record->enabled) {
                    $enabledchoices[] = $choices[$record->optionkey];
                }
            }
        } else {
            foreach (self::DEFAULT_KEYS as $key) {
                $choices[$key] = get_string('referral_' . $key, 'auth_emailfirst');
            }
            $enabledchoices = $choices;
        }

        $configured = (string) get_config('auth_emailfirst', 'additionalreferraloptions');
        if (trim($configured) === '') {
            return $choices;
        }
        $additional = [];
        $seen = array_fill_keys(array_map([\core_text::class, 'strtolower'], $enabledchoices), true);
        foreach (preg_split('/\r\n|\r|\n/', $configured) as $line) {
            $label = trim($line);
            $normalized = \core_text::strtolower($label);
            $key = self::ADDITIONAL_KEY_PREFIX . bin2hex($label);
            if ($label === '' || isset($seen[$normalized]) || isset($choices[$key])) {
                continue;
            }
            $additional[$key] = $label;
            $seen[$normalized] = true;
        }

        $otherposition = array_search('other', array_keys($choices), true);
        if ($otherposition === false) {
            return $choices + $additional;
        }
        return array_slice($choices, 0, $otherposition, true) + $additional
            + array_slice($choices, $otherposition, null, true);
    }

    /**
     * Recover the saved label even after an administrator removes the option.
     *
     * @param string $key Stored referral source.
     * @return string|null Label for a configured option, or null for other source keys.
     */
    public static function additional_label(string $key): ?string {
        $prefixlength = strlen(self::ADDITIONAL_KEY_PREFIX);
        $encoded = substr($key, $prefixlength);
        if (
            strncmp($key, self::ADDITIONAL_KEY_PREFIX, $prefixlength) !== 0
            || !ctype_xdigit($encoded)
            || strlen($encoded) % 2 !== 0
        ) {
            return null;
        }
        return hex2bin($encoded);
    }
}
