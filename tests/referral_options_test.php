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

namespace auth_emailfirst;

use auth_emailfirst\local\referral_options;

/**
 * Referral list changes must preserve the keys stored by existing responses.
 *
 * @package    auth_emailfirst
 * @copyright  2026 Course Commerce Pro
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \auth_emailfirst\local\referral_options
 */
final class referral_options_test extends \advanced_testcase {
    /**
     * Built-in and previously configured choices become editable without changing their keys.
     */
    public function test_existing_choices_keep_their_keys_and_initial_order(): void {
        $this->resetAfterTest();
        set_config('additionalreferraloptions', 'Community partner', 'auth_emailfirst');

        $original = referral_options::choices();
        $partnerkey = array_search('Community partner', $original, true);
        $this->assertIsString($partnerkey);
        $this->assertSame(['Community partner', 'Other'], array_slice(array_values($original), -2));

        referral_options::apply_change('edit', $partnerkey, 'Local partner');
        referral_options::apply_change('edit', 'other', 'Somewhere else');
        $updated = referral_options::choices();
        $this->assertSame(array_keys($original), array_keys($updated));
        $this->assertSame('Local partner', $updated[$partnerkey]);
        $this->assertSame('Somewhere else', $updated['other']);

        referral_options::apply_change('remove', $partnerkey, '');
        $this->assertArrayNotHasKey($partnerkey, referral_options::choices());
        $this->assertSame('Local partner', referral_options::choices(false)[$partnerkey]);

        referral_options::apply_change('restore', $partnerkey, '');
        $this->assertSame($updated, referral_options::choices());
    }

    /**
     * New choices can move and stay identified by the same key.
     */
    public function test_new_choice_can_move_without_changing_its_key(): void {
        $this->resetAfterTest();

        referral_options::apply_change('add', '', 'Library event');
        $initial = referral_options::choices();
        $newkey = array_search('Library event', $initial, true);
        $this->assertIsString($newkey);
        $this->assertSame([$newkey, 'other'], array_keys(array_slice($initial, -2, null, true)));

        referral_options::apply_change('down', $newkey, '');
        $moved = referral_options::choices();
        $this->assertSame(['other', $newkey], array_keys(array_slice($moved, -2, null, true)));
        $this->assertSame('Library event', $moved[$newkey]);

        referral_options::apply_change('up', $newkey, '');
        $this->assertSame($initial, referral_options::choices());
    }
}
