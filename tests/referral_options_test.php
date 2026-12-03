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
        $updated = referral_options::choices();
        $this->assertSame(array_keys($original), array_keys($updated));
        $this->assertSame('Local partner', $updated[$partnerkey]);
        $this->assertSame('Other', $updated['other']);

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

        referral_options::apply_change('up', $newkey, '');
        $moved = referral_options::choices();
        $this->assertSame($newkey, array_keys(array_slice($moved, -3, 1, true))[0]);
        $this->assertSame('other', array_key_last($moved));
        $this->assertSame('Library event', $moved[$newkey]);

        referral_options::apply_change('down', $newkey, '');
        $this->assertSame($initial, referral_options::choices());
    }

    /**
     * The special explanation choice remains available and cannot be changed by normal edits.
     */
    public function test_other_is_protected(): void {
        $this->resetAfterTest();
        $original = referral_options::choices();
        foreach (['edit', 'remove', 'up', 'down', 'delete'] as $action) {
            try {
                referral_options::apply_change($action, 'other', 'Alternate label');
                $this->fail("The $action action changed the protected referral choice.");
            } catch (\moodle_exception $e) {
                $this->assertSame('referralchoices_locked', $e->errorcode);
            }
        }
        $lastmovable = array_keys(array_slice($original, -2, 1, true))[0];
        referral_options::apply_change('down', $lastmovable, '');
        $this->assertSame($original, referral_options::choices());
    }

    /**
     * A choice eligible for deletion is removed from the saved list, not just hidden from signup.
     */
    public function test_delete_unused_choice(): void {
        $this->resetAfterTest();
        referral_options::apply_change('add', '', 'Delete this choice');
        $key = array_search('Delete this choice', referral_options::choices(), true);
        $this->assertIsString($key);
        try {
            referral_options::apply_change('delete', $key, '');
            $this->fail('An active choice was deleted.');
        } catch (\moodle_exception $e) {
            $this->assertSame('referralchoices_deleteinactive', $e->errorcode);
        }

        referral_options::apply_change('remove', $key, '');
        referral_options::apply_change('delete', $key, '');
        $this->assertArrayNotHasKey($key, referral_options::choices(false));
        $this->assertFalse(referral_options::has_choice($key));
    }

    /**
     * Removed choices with survey responses must continue to resolve for reporting.
     */
    public function test_delete_preserves_referenced_choice(): void {
        global $DB;
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $key = 'search_engine';
        $DB->insert_record('auth_emailfirst_survey', (object) ['userid' => $user->id, 'referral_source' => $key]);
        referral_options::apply_change('remove', $key, '');

        try {
            referral_options::apply_change('delete', $key, '');
            $this->fail('A choice with a historic response was deleted.');
        } catch (\moodle_exception $e) {
            $this->assertSame('referralchoices_deleteused', $e->errorcode);
        }
        $this->assertTrue(referral_options::has_choice($key));
        $this->assertArrayNotHasKey($key, referral_options::choices());
        $this->assertArrayHasKey($key, referral_options::choices(false));
    }
}
