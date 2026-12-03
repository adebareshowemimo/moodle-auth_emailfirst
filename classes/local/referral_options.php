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
    /** @var string The built-in choice that collects a free-text explanation. */
    public const OTHER_KEY = 'other';

    /** @var string Prefix for choices entered in the plugin settings. */
    private const ADDITIONAL_KEY_PREFIX = 'emailfirst_additional_';

    /** @var string Config key for the ordered list maintained by administrators. */
    private const MANAGED_SETTING = 'managedreferraloptions';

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
        $items = self::managed_items();
        if ($items === null) {
            return self::existing_choices($enabledonly);
        }
        if ($enabledonly) {
            $items = array_filter($items, static function (array $item): bool {
                return $item['enabled'];
            });
        }
        return array_column($items, 'label', 'key');
    }

    /**
     * Read the ordered list, initializing it from existing choices for the first edit.
     *
     * @param bool $fresh Bypass the application config cache for a write under the manager lock.
     * @return array[] Choices, including removed choices used by past responses.
     */
    public static function items(bool $fresh = false): array {
        $items = self::managed_items($fresh);
        if ($items !== null) {
            return $items;
        }

        $items = [];
        $enabled = self::existing_choices(true);
        foreach ($enabled + self::existing_choices(false) as $key => $label) {
            $items[] = ['key' => (string) $key, 'label' => $label, 'enabled' => isset($enabled[$key])];
        }
        return $items;
    }

    /**
     * Apply one edit to the current list, keeping source keys stable for reporting.
     *
     * @param string $action Action requested on the management page.
     * @param string $key Existing referral key, if applicable.
     * @param string $label New label when adding or renaming a choice.
     */
    public static function apply_change(string $action, string $key, string $label): void {
        global $DB;

        $lock = \core\lock\lock_config::get_lock_factory('auth_emailfirst_referral')->get_lock('choices', 5);
        if (!$lock) {
            throw new \moodle_exception('referralchoices_busy', 'auth_emailfirst');
        }

        try {
            $items = self::items(true);
            $index = array_search($key, array_column($items, 'key'), true);
            if ($action !== 'add' && $index === false) {
                throw new \moodle_exception('referralchoices_missing', 'auth_emailfirst');
            }
            if ($key === self::OTHER_KEY && !in_array($action, ['add', 'restore'], true)) {
                throw new \moodle_exception('referralchoices_locked', 'auth_emailfirst');
            }

            switch ($action) {
                case 'add':
                    $label = self::validate_label($items, $label, '');
                    $key = 'emailfirst_managed_' . bin2hex(random_bytes(12));
                    $other = array_search(self::OTHER_KEY, array_column($items, 'key'), true);
                    $position = ($other !== false && $items[$other]['enabled']) ? $other : count($items);
                    array_splice($items, $position, 0, [['key' => $key, 'label' => $label, 'enabled' => true]]);
                    break;
                case 'edit':
                    $items[$index]['label'] = self::validate_label($items, $label, $key);
                    break;
                case 'remove':
                    $items[$index]['enabled'] = false;
                    break;
                case 'restore':
                    self::validate_label($items, $items[$index]['label'], $key);
                    $items[$index]['enabled'] = true;
                    break;
                case 'delete':
                    if ($items[$index]['enabled']) {
                        throw new \moodle_exception('referralchoices_deleteinactive', 'auth_emailfirst');
                    }
                    $responselock = self::lock_response($key);
                    try {
                        $field = $DB->sql_compare_text('referral_source', strlen($key) + 1);
                        if ($DB->record_exists_select('auth_emailfirst_survey', "$field = :source", ['source' => $key])) {
                            throw new \moodle_exception('referralchoices_deleteused', 'auth_emailfirst');
                        }
                        array_splice($items, $index, 1);
                        set_config(self::MANAGED_SETTING, json_encode($items, JSON_THROW_ON_ERROR), 'auth_emailfirst');
                    } finally {
                        $responselock->release();
                    }
                    return;
                case 'up':
                case 'down':
                    $positions = array_keys(array_filter($items, static function (array $item): bool {
                        return $item['enabled'] && $item['key'] !== self::OTHER_KEY;
                    }));
                    $position = array_search($index, $positions, true);
                    if ($position === false) {
                        return;
                    }
                    $neighbor = $positions[$position + ($action === 'up' ? -1 : 1)] ?? null;
                    if ($neighbor === null) {
                        return;
                    }
                    [$items[$index], $items[$neighbor]] = [$items[$neighbor], $items[$index]];
                    break;
                default:
                    throw new \invalid_parameter_exception('Unknown referral choice action');
            }

            set_config(self::MANAGED_SETTING, json_encode($items, JSON_THROW_ON_ERROR), 'auth_emailfirst');
        } finally {
            $lock->release();
        }
    }

    /**
     * Serialize signup response creation with permanent deletion of the same choice.
     *
     * @param string $key The referral key.
     * @return \core\lock\lock Acquired choice lock.
     */
    public static function lock_response(string $key): \core\lock\lock {
        $factory = \core\lock\lock_config::get_lock_factory('auth_emailfirst_referral');
        $lock = $factory->get_lock('source-' . hash('sha256', $key), 10);
        if (!$lock) {
            throw new \moodle_exception('referralchoices_busy', 'auth_emailfirst');
        }
        return $lock;
    }

    /**
     * Check that a signup response still has a choice to reference under its lock.
     *
     * @param string $key The referral key.
     * @return bool Whether the key can be saved.
     */
    public static function has_choice(string $key): bool {
        $items = self::managed_items(true);
        return $items === null || in_array($key, array_column($items, 'key'), true);
    }

    /**
     * Validate a new or edited label against the enabled choices.
     *
     * @param array[] $items Current choices.
     * @param string $label Label submitted by the administrator.
     * @param string $key Current key to exclude when editing or restoring.
     * @return string Trimmed and validated label.
     */
    private static function validate_label(array $items, string $label, string $key): string {
        $label = trim($label);
        if ($label === '') {
            throw new \moodle_exception('referralchoices_labelrequired', 'auth_emailfirst');
        }
        $normalized = \core_text::strtolower($label);
        foreach ($items as $item) {
            if ($item['enabled'] && $item['key'] !== $key && \core_text::strtolower($item['label']) === $normalized) {
                throw new \moodle_exception('referralchoices_duplicate', 'auth_emailfirst');
            }
        }
        return $label;
    }

    /**
     * Read the saved list, distinguishing an untouched site from an intentionally empty dropdown.
     *
     * @param bool $fresh Read from the database while holding the manager lock.
     * @return array[]|null Saved choices, or null until the first change.
     */
    private static function managed_items(bool $fresh = false): ?array {
        global $DB;

        $params = ['plugin' => 'auth_emailfirst', 'name' => self::MANAGED_SETTING];
        $value = $fresh ? $DB->get_field('config_plugins', 'value', $params)
            : get_config('auth_emailfirst', self::MANAGED_SETTING);
        return $value === false ? null : json_decode($value, true, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * Read the built-in or legacy list and additional choices saved before the manager was introduced.
     *
     * @param bool $enabledonly Include only choices currently available at signup.
     * @return array<string, string> Choice key to display label.
     */
    private static function existing_choices(bool $enabledonly): array {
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
