document.querySelectorAll('form[data-form-wizard]').forEach((form) => {
    const steps = [...form.querySelectorAll('.pk-step')].filter((step) => !step.parentElement.closest('.pk-step'));
    if (steps.length < 2) return;
    const originalOrder = new Map(steps.map((step, index) => [step, index]));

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
    const ordered = () => [...steps].sort((a, b) => Number(a.dataset.wizardOrder ?? originalOrder.get(a))
        - Number(b.dataset.wizardOrder ?? originalOrder.get(b)));
    const live = () => ordered().filter((step) => !step.hasAttribute('data-wizard-skip'));
    let active = live()[0];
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
        const orderedSteps = ordered();
        const targetIndex = orderedSteps.indexOf(target);
        active = list.includes(target) ? target : (list.find((step) => orderedSteps.indexOf(step) > targetIndex) || list[list.length - 1]);
        const activeIndex = list.indexOf(active);
        list.forEach((step) => progressList.append(progressButtons[steps.indexOf(step)].parentElement));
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

    // Inline errors: a message under each invalid field plus a summary at the top of the step,
    // instead of the browser's one-field-at-a-time bubble
    const invalidIn = (step) => {
        const seen = new Set();
        return [...step.querySelectorAll('input, select, textarea')].filter((field) => {
            if (field.disabled || field.type === 'hidden' || field.validity.valid) return false;
            const key = field.type === 'radio' ? `radio:${field.name}` : field;
            if (seen.has(key)) return false;
            seen.add(key);
            return true;
        });
    };
    const labelOf = (field) => {
        // A radio's own label is one option ("Yes"); the group is named by its legend
        const legend = field.type === 'radio' ? field.closest('fieldset')?.querySelector('legend') : null;
        const label = legend || (field.id && form.querySelector(`label[for="${field.id}"]`)) || field.closest('label') || field.closest('fieldset')?.querySelector('legend');
        const text = label?.querySelector('.pk-label')?.textContent || label?.textContent || field.getAttribute('aria-label') || field.name;
        return text.replace('*', '').replace(/\s+/g, ' ').trim();
    };
    const messageOf = (field) => {
        if (field.validity.valueMissing) return field.type === 'radio' || field.tagName === 'SELECT' ? 'Choose an option.' : 'This field is required.';
        if (field.validity.patternMismatch && field.title) return field.title;
        return field.validationMessage;
    };
    const clearError = (field) => {
        const noteId = (field.getAttribute('aria-describedby') || '').match(/\S+-wizard-error/);
        if (noteId) document.getElementById(noteId[0])?.remove();
        field.removeAttribute('aria-invalid');
        field.setAttribute('aria-describedby', (field.getAttribute('aria-describedby') || '').replace(/\s*\S+-wizard-error/, '').trim());
        if (!field.getAttribute('aria-describedby')) field.removeAttribute('aria-describedby');
    };
    const showErrors = (step, fields) => {
        step.querySelectorAll('.form-wizard-field-error').forEach((note) => note.remove());
        fields.forEach((field, index) => {
            const id = `${field.id || field.name.replace(/\W+/g, '-')}-${index}-wizard-error`;
            const note = document.createElement('p');
            note.className = 'pk-error form-wizard-field-error';
            note.id = id;
            note.textContent = messageOf(field);
            (field.closest('.pk-field') || field.parentElement).append(note);
            field.setAttribute('aria-invalid', 'true');
            field.setAttribute('aria-describedby', `${(field.getAttribute('aria-describedby') || '').replace(/\s*\S+-wizard-error/, '')} ${id}`.trim());
        });
        let summary = step.querySelector('.form-wizard-errors');
        if (!summary) {
            summary = document.createElement('div');
            summary.className = 'pk-errors form-wizard-errors';
            summary.setAttribute('role', 'alert');
            const heading = step.querySelector('h2');
            if (heading) heading.after(summary); else step.prepend(summary);
        }
        summary.innerHTML = '<strong></strong><ul class="form-errors-list"></ul>';
        summary.querySelector('strong').textContent = fields.length === 1 ? 'Fix 1 field to continue:' : `Fix ${fields.length} fields to continue:`;
        fields.forEach((field) => {
            const link = document.createElement('a');
            link.href = '#';
            link.textContent = `${labelOf(field)}: ${messageOf(field)}`;
            link.addEventListener('click', (event) => { event.preventDefault(); field.focus(); });
            const item = document.createElement('li');
            item.append(link);
            summary.querySelector('ul').append(item);
        });
    };
    // A fixed field drops its message straight away; the summary goes once the step is clean
    const onFix = (event) => {
        const field = event.target;
        if (!(field instanceof HTMLInputElement || field instanceof HTMLSelectElement || field instanceof HTMLTextAreaElement)) return;
        // A radio group's error sits on its first radio, not necessarily the one just picked
        const target = field.type === 'radio' ? form.querySelector(`[name="${CSS.escape(field.name)}"][aria-invalid="true"]`) : field;
        if (!target || target.getAttribute('aria-invalid') !== 'true' || !target.checkValidity()) return;
        clearError(target);
        if (!active.querySelector('.form-wizard-field-error')) active.querySelector('.form-wizard-errors')?.remove();
    };
    form.addEventListener('input', onFix);
    form.addEventListener('change', onFix);

    progress.addEventListener('click', (event) => {
        const button = event.target.closest('[data-wizard-step]');
        if (button && !button.disabled) setStep(steps[Number(button.dataset.wizardStep)], true);
    });
    back.addEventListener('click', () => setStep(live()[live().indexOf(active) - 1], true));
    next.addEventListener('click', () => {
        const currentStep = active;
        const invalidFields = invalidIn(currentStep);
        if (invalidFields.length) {
            showErrors(currentStep, invalidFields);
            invalidFields[0].focus({ preventScroll: true });
            invalidFields[0].scrollIntoView({ behavior: 'smooth', block: 'center' });
            return;
        }
        currentStep.querySelector('.form-wizard-errors')?.remove();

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
    form.addEventListener('form-wizard:activate', (event) => {
        const target = event.detail?.step;
        if (target instanceof HTMLElement && steps.includes(target)) setStep(target, true);
    });
    setStep(active);
});
