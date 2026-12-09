import './bootstrap';
import './reservation-calendar';
import './form-wizard';

let confirmedForm = null;

document.addEventListener('submit', (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement)) {
        return;
    }

    if (confirmedForm === form) {
        confirmedForm = null;
        return;
    }

    if (!form.hasAttribute('data-confirm')) {
        return;
    }

    const dialog = document.getElementById('ua-confirm-dialog');
    if (!(dialog instanceof HTMLDialogElement)) {
        return;
    }

    event.preventDefault();

    const title = dialog.querySelector('[data-confirm-title]');
    const message = dialog.querySelector('[data-confirm-message]');
    const confirmButton = dialog.querySelector('[data-confirm-submit]');
    const cancelButton = dialog.querySelector('[data-confirm-cancel]');
    if (!(title instanceof HTMLElement) || !(message instanceof HTMLElement)
        || !(confirmButton instanceof HTMLButtonElement) || !(cancelButton instanceof HTMLButtonElement)) {
        return;
    }

    const submitter = event.submitter instanceof HTMLElement ? event.submitter : null;
    const previousFocus = document.activeElement instanceof HTMLElement ? document.activeElement : null;
    title.textContent = form.dataset.confirmTitle || 'Please confirm';
    message.textContent = form.dataset.confirm;
    confirmButton.textContent = form.dataset.confirmAction || 'Continue';
    dialog.dataset.tone = form.dataset.confirmTone || 'default';
    dialog.showModal();
    cancelButton.focus();

    const close = () => {
        dialog.close();
        previousFocus?.focus();
    };

    cancelButton.onclick = close;
    confirmButton.onclick = () => {
        if (!form.isConnected || !form.reportValidity()) {
            close();
            return;
        }

        dialog.close();
        confirmedForm = form;
        form.requestSubmit(submitter instanceof HTMLButtonElement || submitter instanceof HTMLInputElement
            ? submitter
            : undefined);
    };

    dialog.oncancel = () => previousFocus?.focus();
    dialog.onclick = (clickEvent) => {
        if (clickEvent.target === dialog) {
            close();
        }
    };
});

// Chart.js plugin: prints each non-zero value above its bar or point, in the chart's own text colour
// (legend label colour), so values stay readable in dark mode where series are greys.
window.uaValueLabels = {
    id: 'uaValueLabels',
    afterDatasetsDraw(chart) {
        const { ctx } = chart;
        ctx.save();
        ctx.font = '600 11px Inter, sans-serif';
        ctx.fillStyle = chart.options.plugins.legend.labels.color;
        ctx.textAlign = 'center';
        ctx.textBaseline = 'bottom';
        chart.data.datasets.forEach((dataset, i) => {
            const meta = chart.getDatasetMeta(i);
            if (meta.hidden) return;
            meta.data.forEach((el, j) => {
                const value = Number(dataset.data[j]);
                if (value > 0) ctx.fillText(value, el.x, el.y - 4);
            });
        });
        ctx.restore();
    },
};

// Phones: list filters fold behind a "Filters" button so results start on the first screen.
// The button shows how many filters are set; above 640px the form shows as before (CSS).
document.querySelectorAll('form[data-mobile-filters]').forEach((form, index) => {
    form.id ||= `list-filters-${index}`;
    const active = [...form.elements].filter((el) => el.name && el.type !== 'hidden' && el.type !== 'submit' && el.value).length;
    const toggle = document.createElement('button');
    toggle.type = 'button';
    toggle.className = 'pk-btn-outline mobile-filter-toggle';
    toggle.setAttribute('aria-controls', form.id);
    toggle.setAttribute('aria-expanded', 'false');
    toggle.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 5h18l-7 8v6l-4 2v-8z"/></svg><span></span>';
    toggle.querySelector('span').textContent = active ? `Filters (${active})` : 'Filters';
    toggle.addEventListener('click', () => {
        const open = form.classList.toggle('is-open');
        toggle.setAttribute('aria-expanded', String(open));
    });
    form.classList.add('mobile-filters');
    form.before(toggle);
});

// Wide tables scroll inside their box; say so when (and only while) columns are out of view
const tableHints = [...document.querySelectorAll('.pk-table-wrap, .records-table-wrap')].map((wrap) => {
    const hint = document.createElement('p');
    hint.className = 'table-scroll-hint';
    hint.hidden = true;
    hint.textContent = 'Scroll sideways to see all columns →';
    wrap.after(hint);
    return () => { hint.hidden = wrap.scrollWidth <= wrap.clientWidth + 1; };
});
if (tableHints.length) {
    const syncHints = () => tableHints.forEach((sync) => sync());
    window.addEventListener('resize', syncHints);
    window.addEventListener('load', syncHints);
    syncHints();
}

// Status tabs scroll sideways on phones: start with the selected tab in view
document.querySelectorAll('.appr-tabs, .creq-tabs, .rsv-tabs, .crsv-tabs').forEach((tabs) => {
    const current = tabs.querySelector('.is-active');
    if (!current || tabs.scrollWidth <= tabs.clientWidth) return;
    const offset = current.getBoundingClientRect().left - tabs.getBoundingClientRect().left;
    tabs.scrollLeft += offset - (tabs.clientWidth - current.offsetWidth) / 2;
});
