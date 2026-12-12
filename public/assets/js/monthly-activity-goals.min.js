/*
 * Monthly activity planning form: event goals and media coverage types.
 * - "Other" goal shows a required explanation field.
 * - Goals that require an amount (raising revenue) show a required amount field.
 * - Goals linked to an execution need switch that need on and keep it on
 *   while the goal stays selected (the server enforces the same rule).
 * - Media coverage "other" type shows a required explanation field.
 */
document.addEventListener('DOMContentLoaded', function () {
    const form = document.querySelector('.monthly-plan-form');
    if (!form) return;

    const goalCheckboxes = Array.from(form.querySelectorAll('.js-event-goal-checkbox'));
    const otherField = form.querySelector('.js-event-goal-other');
    const amountField = form.querySelector('.js-event-goal-amount');
    const needHint = form.querySelector('.js-event-goal-need-hint');
    const mediaTypeCheckboxes = Array.from(form.querySelectorAll('.js-media-coverage-type'));
    const mediaOtherField = form.querySelector('.js-media-coverage-other');
    const lockedNeedFields = new Map();

    function setVisible(wrapper, visible) {
        if (!wrapper) return;
        wrapper.classList.toggle('d-none', !visible);
        wrapper.querySelectorAll('input, select, textarea').forEach(function (input) {
            input.required = visible;
        });
    }

    function needToggle(fieldName) {
        return form.querySelector('input[type="checkbox"][name="' + fieldName + '"]');
    }

    function blockUncheck(event) {
        const toggle = event.currentTarget;
        if (lockedNeedFields.has(toggle.name) && toggle.checked) {
            event.preventDefault();
        }
    }

    function syncGoals() {
        const selected = goalCheckboxes.filter(function (checkbox) { return checkbox.checked; });

        setVisible(otherField, selected.some(function (checkbox) { return checkbox.dataset.isOther === '1'; }));
        setVisible(amountField, selected.some(function (checkbox) { return checkbox.dataset.requiresAmount === '1'; }));

        const required = new Map();
        selected.forEach(function (checkbox) {
            const field = checkbox.dataset.requiredNeedField;
            if (field) required.set(field, checkbox.dataset.requiredNeedName || field);
        });

        lockedNeedFields.forEach(function (_name, field) {
            if (required.has(field)) return;
            const toggle = needToggle(field);
            if (toggle) {
                toggle.removeAttribute('aria-disabled');
                toggle.title = '';
            }
            lockedNeedFields.delete(field);
        });

        required.forEach(function (needName, field) {
            const toggle = needToggle(field);
            if (!toggle) return;
            if (!toggle.checked) {
                toggle.checked = true;
                toggle.dispatchEvent(new Event('change', { bubbles: true }));
            }
            toggle.setAttribute('aria-disabled', 'true');
            toggle.title = 'هذا الاحتياج إلزامي بسبب هدف الفعالية المختار.';
            if (!lockedNeedFields.has(field)) {
                toggle.addEventListener('click', blockUncheck);
            }
            lockedNeedFields.set(field, needName);
        });

        if (needHint) {
            const names = Array.from(required.values());
            needHint.textContent = names.length
                ? 'الأهداف المختارة تجعل الاحتياجات التالية إلزامية: ' + names.join('، ') + '.'
                : '';
            needHint.classList.toggle('d-none', names.length === 0);
        }
    }

    function syncMediaTypes() {
        setVisible(mediaOtherField, mediaTypeCheckboxes.some(function (checkbox) {
            return checkbox.checked && checkbox.dataset.isOther === '1';
        }));
    }

    goalCheckboxes.forEach(function (checkbox) { checkbox.addEventListener('change', syncGoals); });
    mediaTypeCheckboxes.forEach(function (checkbox) { checkbox.addEventListener('change', syncMediaTypes); });

    syncGoals();
    syncMediaTypes();
});
