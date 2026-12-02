function rowCheckboxes(formId) {
    return [
        ...document.querySelectorAll(`input[data-v-row-checkbox][form="${CSS.escape(formId)}"]`),
    ];
}

function syncMulti(details) {
    const boxes = [...details.querySelectorAll('input[type="checkbox"]')];
    const checked = boxes.filter((b) => b.checked);
    const label = details.querySelector('[data-v-multi-label]');
    if (!label) return;

    if (checked.some((b) => b.value === '_none')) {
        label.textContent = details.dataset.vNoneLabel;
    } else if (checked.length) {
        label.textContent = `${checked.length} ${details.dataset.vCountLabel}`;
    } else {
        label.textContent = details.dataset.vPlaceholder;
    }
}

function tableFor(formId) {
    return document.querySelector(`[data-v-table][data-v-bulk-form="${CSS.escape(formId)}"]`);
}

function selectAllBoxes(formId) {
    return document.querySelectorAll(`input[data-v-select-all="${CSS.escape(formId)}"]`);
}

export function sync(formId) {
    const boxes = rowCheckboxes(formId);
    const all = new Set(boxes.map((b) => b.value));
    const selected = new Set(boxes.filter((b) => b.checked).map((b) => b.value));

    tableFor(formId)?.toggleAttribute('data-v-has-selection', selected.size > 0);

    selectAllBoxes(formId).forEach((el) => {
        el.checked = all.size > 0 && selected.size === all.size;
        el.indeterminate = selected.size > 0 && selected.size < all.size;
    });

    updateBanner(formId, all.size);
}

/**
 * Once every row on screen is selected, the banner offers to select every row of the table,
 * across all pages, the way Gmail does. In that mode the form sends `_all=1` instead of ids.
 */
export function formatNumber(value) {
    return new Intl.NumberFormat(document.documentElement.lang || undefined).format(value);
}

export function updateBanner(formId, loaded = null) {
    const table = tableFor(formId);
    const banner = table?.querySelector('[data-v-select-banner]');
    if (!banner) return;

    const everything = table.hasAttribute('data-v-all-selected');
    const pageSelected = [...selectAllBoxes(formId)].some((el) => el.checked);
    const count =
        Number(table.dataset.vLoadedCount) ||
        loaded ||
        new Set(rowCheckboxes(formId).map((b) => b.value)).size;
    const total = banner.dataset.vTotal ? formatNumber(banner.dataset.vTotal) : '';
    const text = (template) =>
        template.replace(':count', formatNumber(count)).replace(':total', total);

    banner.hidden = !everything && !pageSelected;
    banner.querySelector('[data-v-select-banner-text]').textContent = text(
        everything ? banner.dataset.vTextEverything : banner.dataset.vTextPage,
    );

    const selectEverything = banner.querySelector('[data-v-select-everything]');
    selectEverything.textContent = text(banner.dataset.vTextSelectEverything);
    selectEverything.hidden = everything;
    banner.querySelector('[data-v-select-clear]').hidden = !everything;
}

function setEverything(formId, on) {
    const table = tableFor(formId);
    if (!table || table.hasAttribute('data-v-all-selected') === on) return;

    table.toggleAttribute('data-v-all-selected', on);

    if (on) {
        rowCheckboxes(formId).forEach((b) => {
            b.checked = true;
        });
        table.dispatchEvent(new CustomEvent('verdant:select-everything'));
    }

    sync(formId);
}

document.addEventListener('click', (e) => {
    const button = e.target.closest('[data-v-select-everything], [data-v-select-clear]');
    const formId = button?.closest('[data-v-table]')?.dataset.vBulkForm;
    if (!formId) return;

    if (button.hasAttribute('data-v-select-everything')) {
        setEverything(formId, true);
    } else {
        document.getElementById(formId)?.reset();
    }
});

/**
 * With every row selected, only that fact is sent: `_all=1`, no ids, and the table's current
 * search, filters and sort in the query string so the server can run the same query.
 */
document.addEventListener('submit', (e) => {
    const form = e.target;
    const table = form.id ? tableFor(form.id) : null;
    if (!table?.hasAttribute('data-v-all-selected')) return;

    form.dataset.vAction ??= form.getAttribute('action') ?? '';

    const action = new URL(form.dataset.vAction, window.location.href);
    const pageName = table.dataset.vInfinitePageName || 'page';
    new URLSearchParams(window.location.search).forEach((value, key) => {
        if (key !== pageName) action.searchParams.append(key, value);
    });
    form.action = action.toString();

    form.addEventListener(
        'formdata',
        (event) => {
            event.formData.delete('_ids[]');
            event.formData.set('_all', '1');
        },
        { once: true },
    );
});

document.addEventListener('change', (e) => {
    const el = e.target;

    const multi = el.closest('[data-v-multi]');
    if (multi && el.checked) {
        multi.querySelectorAll('input[type="checkbox"]').forEach((b) => {
            if (b !== el && (el.value === '_none' || b.value === '_none')) b.checked = false;
        });
    }
    if (multi) {
        syncMulti(multi);

        return;
    }

    if (el.matches('input[data-v-select-all]')) {
        const formId = el.dataset.vSelectAll;
        if (!el.checked) tableFor(formId)?.removeAttribute('data-v-all-selected');
        rowCheckboxes(formId).forEach((b) => {
            b.checked = el.checked;
        });
        sync(formId);
    } else if (el.matches('input[data-v-row-checkbox][form]')) {
        const formId = el.getAttribute('form');
        if (!el.checked) tableFor(formId)?.removeAttribute('data-v-all-selected');
        rowCheckboxes(formId)
            .filter((b) => b.value === el.value)
            .forEach((b) => {
                b.checked = el.checked;
            });
        sync(formId);
    }
});

document.addEventListener('reset', (e) => {
    const formId = e.target.id;
    if (!formId) return;
    setTimeout(() => {
        tableFor(formId)?.removeAttribute('data-v-all-selected');
        sync(formId);
        e.target.querySelectorAll('[data-v-multi]').forEach(syncMulti);
    });
});

window.addEventListener('pageshow', () => {
    document.querySelectorAll('input[data-v-select-all]').forEach((el) => {
        sync(el.dataset.vSelectAll);
    });
});
