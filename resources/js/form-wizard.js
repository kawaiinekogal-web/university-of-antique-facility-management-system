document.querySelectorAll('form[data-form-wizard]').forEach((form) => {
    const steps = [...form.querySelectorAll('.pk-step')].filter((step) => !step.parentElement.closest('.pk-step'));
    if (steps.length < 2) return;

    const progress = document.createElement('nav');
    progress.className = 'form-wizard-progress';
    progress.setAttribute('aria-label', 'Form progress');
    const progressList = document.createElement('ol');
    const progressButtons = steps.map((step, index) => {
        const title = step.querySelector('h2')?.textContent.replace('*', '').trim() || `Step ${index + 1}`;
        const item = document.createElement('li');
        const button = document.createElement('button');
        button.type = 'button';
        button.dataset.wizardStep = String(index);
        button.innerHTML = `<span class="form-wizard-number">${index + 1}</span><span class="form-wizard-title"></span>`;
        button.querySelector('.form-wizard-title').textContent = title;
        item.append(button);
        progressList.append(item);
        return button;
    });
    progress.append(progressList);
    steps[0].before(progress);

    const back = document.createElement('button');
    back.type = 'button';
    back.className = 'pk-btn-outline';
    back.textContent = 'Back';
    const status = document.createElement('p');
    status.className = 'form-wizard-status';
    status.setAttribute('aria-live', 'polite');
    const next = document.createElement('button');
    next.type = 'button';
    next.className = 'pk-btn';
    next.textContent = 'Continue';
    // One button row: Back · step label · Cancel · Continue/Submit
    const actions = form.querySelector('.pk-form-actions');
    if (actions) {
        actions.classList.add('form-wizard-actions');
        actions.prepend(back, status);
        actions.append(next);
    }

    // Steps marked data-wizard-skip (e.g. single-day sections in multi-day mode) drop out of the flow
    const live = () => steps.filter((step) => !step.hasAttribute('data-wizard-skip'));
    let active = steps[0];
    const indexFromErrorKey = (key) => {
        const [base] = key.split('.');
        const field = form.querySelector(`[name="${CSS.escape(key)}"]`)
            || form.querySelector(`[name="${CSS.escape(base)}[]"]`)
            || form.querySelector(`[name^="${CSS.escape(base)}["]`)
            || form.querySelector(`#${CSS.escape(base)}`);
        return field ? steps.findIndex((step) => step.contains(field)) : -1;
    };

    const setStep = (target, focusHeading = false) => {
        const list = live();
        // A skipped step hands over to the next step still in play
        active = list.includes(target) ? target : (list.find((step) => steps.indexOf(step) > steps.indexOf(target)) || list[list.length - 1]);
        const activeIndex = list.indexOf(active);
        steps.forEach((step, stepIndex) => {
            step.hidden = step !== active;
            const button = progressButtons[stepIndex];
            const position = list.indexOf(step);
            button.parentElement.hidden = position < 0;
            button.querySelector('.form-wizard-number').textContent = String(position + 1);
            button.disabled = position > activeIndex;
            button.classList.toggle('is-current', step === active);
            button.classList.toggle('is-complete', position >= 0 && position < activeIndex);
            if (step === active) button.setAttribute('aria-current', 'step');
            else button.removeAttribute('aria-current');
        });
        status.textContent = `Step ${activeIndex + 1} of ${list.length}: ${progressButtons[steps.indexOf(active)].querySelector('.form-wizard-title').textContent}`;
        back.hidden = activeIndex === 0;
        next.hidden = activeIndex === list.length - 1;
        form.querySelectorAll('.pk-form-actions button[type="submit"], .pk-form-actions input[type="submit"]')
            .forEach((button) => { button.hidden = activeIndex !== list.length - 1; });

        if (focusHeading) {
            const heading = active.querySelector('h2');
            heading?.setAttribute('tabindex', '-1');
            heading?.focus({ preventScroll: true });
            active.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
    };

    const firstServerError = form.querySelector('.form-errors-list [data-error-key]');
    if (firstServerError) {
        const errorIndex = indexFromErrorKey(firstServerError.dataset.errorKey);
        if (errorIndex >= 0) active = steps[errorIndex];
    }

    progress.addEventListener('click', (event) => {
        const button = event.target.closest('[data-wizard-step]');
        if (button && !button.disabled) setStep(steps[Number(button.dataset.wizardStep)], true);
    });
    back.addEventListener('click', () => setStep(live()[live().indexOf(active) - 1], true));
    next.addEventListener('click', () => {
        const currentStep = active;
        const invalidField = [...currentStep.querySelectorAll('input, select, textarea')]
            .find((field) => !field.disabled && field.type !== 'hidden' && !field.validity.valid);
        if (invalidField) {
            invalidField.setAttribute('aria-invalid', 'true');
            invalidField.focus({ preventScroll: true });
            invalidField.reportValidity();
            invalidField.scrollIntoView({ behavior: 'smooth', block: 'center' });
            return;
        }

        const venueBoxes = currentStep.querySelectorAll('input[name="facility_ids[]"]');
        if (venueBoxes.length && ![...venueBoxes].some((checkbox) => checkbox.checked)) {
            const note = currentStep.querySelector('#facility-selection-error');
            if (note) {
                note.hidden = false;
                note.focus?.({ preventScroll: true });
                note.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }
            return;
        }

        setStep(live()[live().indexOf(active) + 1], true);
    });

    form.querySelector('.form-errors-list')?.addEventListener('click', (event) => {
        const link = event.target.closest('[data-error-key]');
        if (!link) return;
        const errorIndex = indexFromErrorKey(link.dataset.errorKey);
        if (errorIndex >= 0 && steps[errorIndex] !== active) setStep(steps[errorIndex]);
    }, true);

    form.addEventListener('form-wizard:refresh', () => setStep(active));
    setStep(active);
});
