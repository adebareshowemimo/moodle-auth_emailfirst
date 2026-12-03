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
 * Update the referral manager without navigating away from it.
 *
 * @module     auth_emailfirst/referral_choices
 * @copyright  2026 Course Commerce Pro
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {call} from 'core/ajax';
import {replaceNodeContents} from 'core/templates';

const formSelector = 'form[data-referral-form]';
const choiceSelector = 'form[data-choice-key]';
const labelSelector = 'input[name="choicelabel"]';

/**
 * Check the browser and motion preference before animating.
 *
 * @param {HTMLElement} element Element to animate.
 * @return {boolean} Whether animation is available and preferred.
 */
const shouldAnimate = (element) => typeof element.animate === 'function'
    && !window.matchMedia('(prefers-reduced-motion: reduce)').matches;

/**
 * Enable Save when an administrator changes the label.
 *
 * @param {HTMLInputElement} input The choice label.
 */
const updateSave = (input) => {
    const save = input.form.querySelector('button[value="edit"]');
    save.disabled = input.value === input.defaultValue;
};

/**
 * Get each row's position so moves can animate from the previous order.
 *
 * @param {HTMLElement} list Container for both lists.
 * @return {Map} Row positions keyed by choice and list.
 */
const getRowPositions = (list) => new Map(Array.from(list.querySelectorAll(choiceSelector), form => {
    const row = form.closest('li');
    return [`${form.dataset.referralForm}:${form.dataset.choiceKey}`, {row, top: row.getBoundingClientRect().top}];
}));

/**
 * Briefly slide relocated rows and fade in new or edited choices.
 *
 * @param {HTMLElement} list Container for both lists.
 * @param {Map} previous Positions before replacing the markup.
 * @param {Object} change The action just saved.
 */
const animateRows = (list, previous, change) => {
    getRowPositions(list).forEach(({row, top}, key) => {
        const previousRow = previous.get(key);
        const shift = previousRow ? previousRow.top - top : 0;
        if (shift && Math.abs(shift) <= 120) {
            row.animate([{transform: `translateY(${shift}px)`}, {transform: 'translateY(0)'}],
                {duration: 180, easing: 'ease-out'});
        } else if (!previousRow || (change.action === 'edit' && key === `edit:${change.key}`)) {
            row.animate([{opacity: 0.55}, {opacity: 1}], {duration: 170, easing: 'ease-out'});
        }
    });
};

/**
 * Replace both lists while keeping other edits and the current keyboard focus.
 *
 * @param {HTMLElement} list Container for both lists.
 * @param {string} html Fresh list markup from Moodle.
 * @param {Object} change Submitted action and saved value.
 * @param {HTMLInputElement} addInput Focus fallback when the last row disappears.
 */
const updateList = (list, html, change, addInput) => {
    const previous = shouldAnimate(list) ? getRowPositions(list) : null;
    const focused = document.activeElement;
    const focusedForm = list.contains(focused) ? focused.closest(choiceSelector) : null;
    const row = focusedForm?.closest('li');
    const nearbyForm = (row?.nextElementSibling || row?.previousElementSibling)?.querySelector(choiceSelector);
    const drafts = new Map();
    list.querySelectorAll(labelSelector).forEach(input => {
        const saved = change.action === 'edit' && change.key === input.form.dataset.choiceKey && change.label === input.value;
        if (!saved && input.value !== input.defaultValue) {
            drafts.set(input.id, input.value);
        }
    });

    replaceNodeContents(list, html, '');
    list.querySelectorAll(labelSelector).forEach(input => {
        if (drafts.has(input.id)) {
            input.value = drafts.get(input.id);
        }
        updateSave(input);
    });

    if (focusedForm) {
        const findForm = (form) => Array.from(list.querySelectorAll(choiceSelector)).find(candidate =>
            candidate.dataset.choiceKey === form.dataset.choiceKey && candidate.dataset.referralForm === form.dataset.referralForm);
        const newForm = findForm(focusedForm) || (nearbyForm && findForm(nearbyForm));
        const actionButton = newForm && focused.matches('button')
            && Array.from(newForm.querySelectorAll('button:not(:disabled)')).find(button => button.value === focused.value);
        const newFocus = actionButton || newForm?.querySelector(labelSelector) || newForm?.querySelector('button') || addInput;
        newFocus.focus({preventScroll: newFocus !== addInput});
    }
    if (previous) {
        animateRows(list, previous, change);
    }
};

/**
 * Intercept referral forms when JavaScript is available.
 */
export const init = () => {
    const root = document.querySelector('[data-referral-manager]');
    if (!root) {
        return;
    }

    const list = root.querySelector('[data-referral-list]');
    const status = root.querySelector('[data-referral-status]');
    const feedback = status.querySelector('[data-referral-feedback]');
    const message = status.querySelector('[data-referral-status-message]');
    const addInput = root.querySelector('#auth-emailfirst-new-choice');
    let saving = false;

    list.querySelectorAll(labelSelector).forEach(updateSave);
    list.addEventListener('input', event => {
        if (event.target.matches(labelSelector)) {
            updateSave(event.target);
        }
    });

    root.addEventListener('submit', async event => {
        const form = event.target;
        if (!form.matches(formSelector)) {
            return;
        }
        event.preventDefault();
        if (saving) {
            return;
        }

        const action = event.submitter?.value || form.dataset.referralForm;
        const input = form.querySelector(labelSelector);
        const change = {
            action,
            key: form.dataset.choiceKey || '',
            label: action === 'add' || action === 'edit' ? input.value : '',
        };
        saving = true;
        list.setAttribute('aria-busy', 'true');
        feedback.hidden = true;
        message.textContent = '';

        try {
            const [request] = call([{methodname: 'auth_emailfirst_update_referral_choice', args: change}]);
            const {html} = await request;
            updateList(list, html, change, addInput);
            if (action === 'add' && addInput.value === change.label) {
                addInput.value = '';
            }
            feedback.dataset.state = 'saved';
            feedback.hidden = false;
            message.textContent = root.dataset.successMessage;
            if (shouldAnimate(feedback)) {
                feedback.animate([{opacity: 0.45, transform: 'translateY(-4px)'}, {opacity: 1, transform: 'translateY(0)'}],
                    {duration: 220, easing: 'ease-out'});
            }
        } catch (error) {
            feedback.dataset.state = 'error';
            feedback.hidden = false;
            message.textContent = error?.message || root.dataset.errorMessage;
        } finally {
            saving = false;
            list.removeAttribute('aria-busy');
        }
    });
};
