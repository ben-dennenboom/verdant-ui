import { formatNumber, sync as syncBulk, updateBanner } from './dynamic-table-bulk.js';

const BODIES = ['grid', 'cards'];
const CACHED_PAGES = 10;
const CHUNK_ROWS = 25;
const STATE_KEY = 'verdantInfinite';

function scrollerFor(el) {
    for (let node = el.parentElement; node; node = node.parentElement) {
        if (node === document.body || node === document.documentElement) break;

        if (/(auto|scroll|overlay)/.test(getComputedStyle(node).overflowY)) return node;
    }

    return null;
}

function isShown(el) {
    return el.getClientRects().length > 0;
}

function format(template, values) {
    return Object.entries(values).reduce(
        (text, [key, value]) => text.replace(`:${key}`, value),
        template,
    );
}

/**
 * Alpine walks every element added to or removed from the page. For a hundred rows at a time
 * that walk costs more than the rows themselves, so pages are swapped with its observer paused.
 */
function withoutAlpineObserver(callback) {
    if (window.Alpine?.mutateDom) {
        window.Alpine.mutateDom(callback);
    } else {
        callback();
    }
}

function element(tag, attribute, text = '') {
    const el = document.createElement(tag);
    el.setAttribute(attribute, '');
    el.textContent = text;

    return el;
}

class InfiniteTable {
    constructor(table, position) {
        const data = table.dataset;

        this.table = table;
        this.key = `${data.vPersist ?? ''}#${position}`;
        this.position = position;
        this.url = data.vInfiniteUrl;
        this.pageName = data.vInfinitePageName || 'page';
        this.perPage = Number(data.vInfinitePerPage) || 1;
        this.threshold = Number(data.vInfiniteThreshold) || 30;
        this.maxPages = Number(data.vInfiniteMaxPages) || 3;
        this.restoreContext = Number(data.vInfiniteRestore) || 0;
        this.total = data.vInfiniteTotal ? Number(data.vInfiniteTotal) : null;
        this.hasMore = data.vInfiniteHasMore === '1';
        this.bulkFormId = data.vBulkForm ?? null;

        this.bodies = {
            grid: table.querySelector('[data-v-body="grid"]'),
            cards: table.querySelector('[data-v-body="cards"]'),
        };
        this.footer = table.querySelector('[data-v-infinite-footer]');
        this.texts = this.footer?.dataset ?? {};

        const page = Number(data.vInfinitePage) || 1;
        const blocks = Object.fromEntries(
            BODIES.map((body) => [
                body,
                this.bodies[body]?.querySelector(':scope > [data-v-block]'),
            ]),
        );

        if (!blocks.grid || !blocks.cards) return;

        this.pages = new Map([[page, this.createPage(blocks, true)]]);
        this.first = this.last = this.lo = this.hi = page;
        this.scroller = scrollerFor(table);
        this.lastScrollTop = this.scrollTop();
        this.direction = 'down';
        this.busy = false;
        this.failed = null;

        this.buildChrome(blocks);
        this.bind();
        this.layoutSpacers();
        this.restore().finally(() => this.schedule());
    }

    createPage(nodes, attached = false) {
        return {
            nodes,
            attached,
            alpine: attached,
            rows: nodes.grid.children.length,
            heights: { grid: null, cards: null },
        };
    }

    buildChrome(blocks) {
        this.chrome = {};
        this.holders = {};
        this.kept = { grid: new Map(), cards: new Map() };

        BODIES.forEach((body) => {
            const previous = element('div', 'data-v-infinite-prev');
            const button = element(
                'button',
                'data-v-infinite-prev-button',
                this.texts.vTextLoadPrevious,
            );
            button.type = 'button';
            button.addEventListener('click', () => this.loadPrevious());
            previous.append(button);

            const top = element('div', 'data-v-infinite-spacer');
            const bottom = element('div', 'data-v-infinite-spacer');
            const loader = element('div', 'data-v-infinite-loader', this.texts.vTextLoading);
            const holder = element('div', 'data-v-infinite-holder');
            holder.inert = true;
            holder.setAttribute('aria-hidden', 'true');

            blocks[body].before(previous, top);
            blocks[body].after(bottom, loader, holder);

            this.chrome[body] = { previous, top, bottom, loader };
            this.holders[body] = holder;
        });

        this.table.addEventListener('verdant:select-everything', () => this.selectRemoved(true));

        document.addEventListener('change', (e) => {
            if (!this.bulkFormId) return;

            if (e.target.dataset?.vSelectAll === this.bulkFormId) {
                this.selectRemoved(e.target.checked);
            } else if (e.target.getAttribute?.('form') === this.bulkFormId) {
                this.syncSelection();
            }
        });

        this.footer
            ?.querySelector('[data-v-infinite-retry]')
            ?.addEventListener('click', () => this.retry());

        this.topButton = this.footer?.querySelector('[data-v-infinite-top]');
        this.topButton?.addEventListener('click', () => this.goTop());
        this.endButton = this.footer?.querySelector('[data-v-infinite-end]');
        this.endButton?.addEventListener('click', () => this.goEnd());
    }

    bind() {
        const target = this.scroller ?? window;

        target.addEventListener(
            'scroll',
            () => {
                const top = this.scrollTop();
                if (top !== this.lastScrollTop) {
                    this.direction = top < this.lastScrollTop ? 'up' : 'down';
                }
                this.lastScrollTop = top;
                this.schedule();
                this.scheduleSave();
            },
            { passive: true },
        );

        let width = this.table.offsetWidth;
        new ResizeObserver(() => {
            if (this.table.offsetWidth === width) return;
            width = this.table.offsetWidth;
            this.layoutSpacers();
            this.schedule();
        }).observe(this.table);

        if (history.scrollRestoration) {
            history.scrollRestoration = 'manual';
        }
    }

    scrollTop() {
        return this.scroller ? this.scroller.scrollTop : window.scrollY;
    }

    scrollBy(delta) {
        if (this.scroller) {
            this.scroller.scrollTop += delta;
        } else {
            window.scrollBy(0, delta);
        }
    }

    viewport() {
        const footer = this.footer?.getBoundingClientRect().height ?? 0;

        if (!this.scroller) return { top: 0, bottom: window.innerHeight - footer };

        const rect = this.scroller.getBoundingClientRect();

        return {
            top: Math.max(rect.top, 0),
            bottom: Math.min(rect.bottom, window.innerHeight) - footer,
        };
    }

    visibleBody() {
        return isShown(this.bodies.grid) ? 'grid' : 'cards';
    }

    schedule() {
        if (this.frame) return;

        this.frame = requestAnimationFrame(() => {
            this.frame = null;
            this.update();
        });
    }

    scheduleSave() {
        clearTimeout(this.saveTimer);
        this.saveTimer = setTimeout(() => this.save(), 200);
    }

    update() {
        const body = this.visibleBody();
        const viewport = this.viewport();

        this.updateRange(body, viewport);
        this.updateEdgeButtons(body, viewport);

        if (this.busy || this.failed || this.chunking) return;

        const { top, bottom } = this.chrome[body];

        if (this.intersects(top, viewport) || this.intersects(bottom, viewport)) {
            this.jumpToSpacer(body, viewport);

            return;
        }

        const hiRows = this.pages.get(this.hi).nodes[body].children;
        const nextSentinel = hiRows[Math.max(0, hiRows.length - this.threshold)];
        const canGoDown = this.hi < this.last || this.hasMore;

        if (
            canGoDown &&
            nextSentinel &&
            nextSentinel.getBoundingClientRect().top < viewport.bottom
        ) {
            this.show(this.lo, this.hi + 1);

            return;
        }

        const loRows = this.pages.get(this.lo).nodes[body].children;
        const previousSentinel = loRows[Math.min(loRows.length - 1, this.threshold - 1)];
        const reachedPrevious =
            previousSentinel && previousSentinel.getBoundingClientRect().bottom > viewport.top;

        if (reachedPrevious && this.lo > this.first) {
            this.show(this.lo - 1, this.hi);
        } else if (reachedPrevious && this.lo > 1 && this.direction === 'up') {
            this.loadPrevious();
        }
    }

    intersects(el, viewport) {
        if (!el.offsetHeight) return false;

        const rect = el.getBoundingClientRect();

        return rect.bottom > viewport.top && rect.top < viewport.bottom;
    }

    loadPrevious() {
        if (this.busy || this.lo <= 1) return;

        this.show(this.lo - 1, this.hi);
    }

    retry() {
        const failed = this.failed;
        this.failed = null;
        this.setStatus();

        if (failed) this.show(failed.lo, failed.hi);
    }

    async show(lo, hi, keepVisible = true) {
        this.busy = true;

        try {
            const missing = [];
            for (let page = lo; page <= hi; page++) {
                if (!this.pages.get(page)?.nodes) missing.push(page);
            }

            if (missing.length) this.setStatus(lo < this.lo ? 'previous' : 'next');

            const fetched = await Promise.all(missing.map((page) => this.fetchPage(page)));
            fetched.forEach((nodes, i) => this.store(missing[i], nodes));

            while (hi > lo && !this.pages.get(hi)?.nodes) hi--;
            while (lo < hi && !this.pages.get(lo)?.nodes) lo++;

            if (this.pages.get(lo)?.nodes) this.setWindow(lo, hi, keepVisible);
            this.setStatus();
        } catch {
            this.failed = { lo, hi };
            this.setStatus('failed');
        } finally {
            this.busy = false;
            this.layoutSpacers(false);
            this.schedule();
        }
    }

    store(page, nodes) {
        if (!nodes) {
            if (page > this.last) this.hasMore = false;

            return;
        }

        const existing = this.pages.get(page);
        if (existing) {
            existing.nodes = nodes;
            existing.alpine = false;
        } else {
            this.pages.set(page, this.createPage(nodes));
        }

        this.first = Math.min(this.first, page);
        this.last = Math.max(this.last, page);
    }

    async fetchPage(page) {
        const url = new URL(this.url, window.location.href);
        url.searchParams.set(this.pageName, page);

        const response = await fetch(url, {
            headers: { Accept: 'text/html' },
            credentials: 'same-origin',
        });

        if (!response.ok || new URL(response.url).pathname !== url.pathname) {
            throw new Error(`Could not load page ${page}`);
        }

        const html = new DOMParser().parseFromString(await response.text(), 'text/html');
        const tables = [...html.querySelectorAll('[data-v-table][data-v-infinite]')];
        const remote =
            tables.find((t) => t.dataset.vPersist === this.table.dataset.vPersist) ??
            tables[this.position];

        if (!remote) throw new Error(`Page ${page} has no table`);

        if (page >= this.last) this.hasMore = remote.dataset.vInfiniteHasMore === '1';
        if (remote.dataset.vInfiniteTotal) this.total = Number(remote.dataset.vInfiniteTotal);

        if (Number(remote.dataset.vInfinitePage) !== page) return null;

        const nodes = Object.fromEntries(
            BODIES.map((body) => [
                body,
                remote.querySelector(`[data-v-body="${body}"] > [data-v-block]`),
            ]),
        );

        return nodes.grid && nodes.cards ? nodes : null;
    }

    /**
     * Shows pages lo..hi. Moving to a neighbouring page only adds it: the page scrolled away
     * from is removed later, when the browser is idle, so one frame never does both.
     */
    setWindow(lo, hi, keepVisible = true) {
        if (keepVisible) {
            this.applyWindow(Math.min(lo, this.lo), Math.max(hi, this.hi));
            this.scheduleTrim();

            return;
        }

        this.applyWindow(lo, Math.min(hi, lo + this.maxPages - 1));
    }

    scheduleTrim() {
        if (this.trimPending) return;

        this.trimPending = true;

        const run = () => {
            this.trimPending = false;
            this.trim();
        };

        if (window.requestIdleCallback) {
            window.requestIdleCallback(run, { timeout: 300 });
        } else {
            setTimeout(run, 100);
        }
    }

    /**
     * Brings the rendered pages back to the limit, removing pages on the side the user is
     * scrolling away from. A page that is still on screen is never removed.
     */
    trim() {
        if (this.busy || this.chunking) {
            this.scheduleTrim();

            return;
        }

        const body = this.visibleBody();
        const viewport = this.viewport();
        const onScreen = (page) => this.intersects(this.pages.get(page).nodes[body], viewport);
        let lo = this.lo;
        let hi = this.hi;

        while (hi - lo + 1 > this.maxPages) {
            const order = this.direction === 'up' ? ['hi', 'lo'] : ['lo', 'hi'];
            const side = order.find((end) => !onScreen(end === 'lo' ? lo : hi));

            if (!side) break;

            if (side === 'lo') {
                lo++;
            } else {
                hi--;
            }
        }

        if (lo !== this.lo || hi !== this.hi) this.applyWindow(lo, hi);
    }

    /**
     * Swaps pages outside lo..hi for spacer height and adds the missing ones, keeping the first
     * visible row where it is on screen. All measuring happens before the DOM changes, so the
     * browser lays the table out only once.
     */
    applyWindow(lo, hi) {
        const body = this.visibleBody();
        const viewport = this.viewport();

        const anchor = this.firstVisibleRow(body, viewport);
        const before = anchor?.el.getBoundingClientRect().top;
        const leaving = [];

        for (let page = this.lo; page <= this.hi; page++) {
            if (page < lo || page > hi) {
                leaving.push(page);
                this.measure(page);
            }
        }

        this.measureRowHeight();

        const entering = [];
        for (let page = lo; page <= hi; page++) {
            if (!this.pages.get(page).attached) entering.push(page);
        }

        withoutAlpineObserver(() => {
            leaving.forEach((page) => this.detach(page));
            entering.forEach((page) => this.attach(page, hi, page < this.lo ? 'start' : 'end'));
        });

        this.lo = lo;
        this.hi = hi;
        this.layoutSpacers(false);

        if (anchor?.el.isConnected) {
            const delta = anchor.el.getBoundingClientRect().top - before;
            if (Math.abs(delta) >= 1) this.scrollBy(delta);
        }

        this.evict();
        this.finishAttached();

        if (entering.some((page) => this.pages.get(page).pending)) this.scheduleChunk();
    }

    /**
     * Only the first rows of a page go in right away; the rest follow a few at a time, one
     * batch per frame, with the spacer standing in for them meanwhile. Rendering a hundred rows
     * at once takes longer than a frame, a batch of 25 does not.
     */
    scheduleChunk() {
        if (this.chunkFrame) return;

        this.chunking = true;
        this.chunkFrame = requestAnimationFrame(() => {
            this.chunkFrame = null;

            const entry = [...this.pages.values()].find((candidate) => candidate.pending);

            if (!entry) {
                this.chunking = false;
                this.schedule();

                return;
            }

            const { body, rows, side } = entry.pending;
            const block = entry.nodes[body];
            const viewport = this.viewport();
            const anchor = this.firstVisibleRow(body, viewport);
            const before = anchor?.el.getBoundingClientRect().top;

            withoutAlpineObserver(() => {
                if (side === 'end') {
                    block.append(...rows.splice(0, CHUNK_ROWS));
                } else {
                    block.prepend(...rows.splice(-CHUNK_ROWS));
                }
            });

            if (!rows.length) entry.pending = null;

            this.layoutSpacers(false);

            if (anchor?.el.isConnected) {
                const delta = anchor.el.getBoundingClientRect().top - before;
                if (Math.abs(delta) >= 1) this.scrollBy(delta);
            }

            if (!entry.pending) this.finishAttached();

            this.scheduleChunk();
        });
    }

    finishAttached() {
        for (let page = this.lo; page <= this.hi; page++) {
            const entry = this.pages.get(page);
            if (!entry.pending) this.initAlpine(entry);
        }

        this.syncSelection();
    }

    /**
     * The bulk script only sees checkboxes in the document; "select all" must not look fully
     * checked while rows of a removed page are still unchecked.
     */
    syncSelection() {
        if (!this.bulkFormId) return;

        this.table.dataset.vLoadedCount = [...this.pages.values()].reduce(
            (count, entry) => count + entry.rows,
            0,
        );

        syncBulk(this.bulkFormId);

        const unchecked = [...this.kept.grid.values()].some((checkbox) => !checkbox.checked);
        if (!unchecked) return;

        document
            .querySelectorAll(`input[data-v-select-all="${CSS.escape(this.bulkFormId)}"]`)
            .forEach((el) => {
                if (!el.checked) return;
                el.checked = false;
                el.indeterminate = true;
            });

        updateBanner(this.bulkFormId);
    }

    /**
     * Puts back the rows of a page that were still waiting to be shown, so the cached page is
     * complete. Only called on a page that is out of the document.
     */
    completePending(entry) {
        if (!entry.pending) return;

        const { body, rows, side } = entry.pending;
        if (side === 'end') {
            entry.nodes[body].append(...rows);
        } else {
            entry.nodes[body].prepend(...rows);
        }

        entry.pending = null;
    }

    attach(page, hi, side, chunked = true) {
        const entry = this.pages.get(page);
        const columns = this.columns();
        const visible = this.visibleBody();

        entry.rows = entry.nodes.grid.children.length;

        BODIES.forEach((body) => {
            const block = entry.nodes[body];
            let next = this.chrome[body].bottom;

            for (let other = page + 1; other <= hi; other++) {
                if (this.pages.get(other)?.attached) {
                    next = this.pages.get(other).nodes[body];
                    break;
                }
            }

            const everything = this.table.hasAttribute('data-v-all-selected');

            block.querySelectorAll('input[data-v-row-checkbox]').forEach((checkbox) => {
                if (this.bulkFormId) checkbox.setAttribute('form', this.bulkFormId);

                const kept = this.kept[body].get(checkbox.value);
                if (kept) {
                    this.kept[body].delete(checkbox.value);
                    checkbox.replaceWith(kept);
                } else if (everything) {
                    checkbox.checked = true;
                }
            });

            if (columns) this.applyColumns(block, columns);

            if (chunked && body === visible && block.children.length > CHUNK_ROWS) {
                const rows = [...block.children];
                const shown =
                    side === 'end' ? rows.splice(0, CHUNK_ROWS) : rows.splice(-CHUNK_ROWS);

                block.replaceChildren(...shown);
                entry.pending = { body, rows, side };
            }

            next.before(block);
        });

        entry.attached = true;
    }

    /**
     * Rows are moved in and out without Alpine watching (see {@link withoutAlpineObserver}), so
     * components in rows fetched from the server are started here, once, and keep their state
     * when their page is removed and shown again.
     */
    initAlpine(entry) {
        if (entry.alpine || !window.Alpine) return;

        entry.alpine = true;
        BODIES.forEach((body) => {
            const block = entry.nodes[body];
            if (block.querySelector('[x-data], [x-init]')) window.Alpine.initTree(block);
        });
    }

    /**
     * "Select all" covers every loaded row, including rows whose page was removed from view.
     */
    selectRemoved(checked) {
        BODIES.forEach((body) => {
            const moved = [];

            this.kept[body].forEach((checkbox) => {
                checkbox.checked = checked;
                if (checked && !checkbox.isConnected) moved.push(checkbox);
            });

            if (moved.length) this.holders[body].append(...moved);
        });

        this.syncSelection();
    }

    measure(page) {
        const entry = this.pages.get(page);

        BODIES.forEach((body) => {
            if (entry.pending?.body === body) return;

            const height = entry.nodes[body].getBoundingClientRect().height;
            if (height > 0) entry.heights[body] = height;
        });
    }

    /**
     * Rows of a removed page keep their checkboxes, so their selection comes back with them.
     * Checked ones wait in a hidden holder inside the table, where they still count as
     * selected and are still submitted; unchecked ones only need to be remembered.
     */
    detach(page) {
        const entry = this.pages.get(page);

        BODIES.forEach((body) => {
            const block = entry.nodes[body];
            const kept = [];

            block.remove();
            if (entry.pending?.body === body) this.completePending(entry);

            block.querySelectorAll('input[data-v-row-checkbox]').forEach((checkbox) => {
                checkbox.replaceWith(checkbox.cloneNode(false));
                this.kept[body].set(checkbox.value, checkbox);
                if (checkbox.checked) kept.push(checkbox);
            });

            if (kept.length) this.holders[body].append(...kept);
        });

        entry.attached = false;
    }

    evict() {
        const cached = [...this.pages.entries()]
            .filter(([, entry]) => !entry.attached && entry.nodes)
            .sort(([a], [b]) => Math.abs(b - this.lo) - Math.abs(a - this.lo));

        cached.slice(0, Math.max(0, cached.length - CACHED_PAGES)).forEach(([, entry]) => {
            if (entry.alpine && window.Alpine) {
                BODIES.forEach((body) => window.Alpine.destroyTree(entry.nodes[body]));
            }

            entry.nodes = null;
            entry.alpine = false;
        });
    }

    pageHeight(page, body) {
        const entry = this.pages.get(page);

        return entry.heights[body] ?? entry.rows * (this.rowHeight?.[body] ?? 0);
    }

    pendingHeight(page, body) {
        const entry = this.pages.get(page);
        if (entry.pending?.body !== body) return 0;

        const rendered = entry.nodes[body].getBoundingClientRect().height;

        return Math.max(0, this.pageHeight(page, body) - rendered);
    }

    measureRowHeight() {
        this.rowHeight = {};

        BODIES.forEach((body) => {
            let height = 0;
            let rows = 0;

            for (let page = this.lo; page <= this.hi; page++) {
                const block = this.pages.get(page).nodes[body];
                height += block.getBoundingClientRect().height;
                rows += block.children.length;
            }

            if (height > 0) this.rowHeight[body] = height / rows;
        });
    }

    layoutSpacers(measure = true) {
        if (measure) this.measureRowHeight();

        BODIES.forEach((body) => {
            if (!isShown(this.bodies[body])) return;

            let top = 0;
            let bottom = 0;
            for (let page = this.first; page < this.lo; page++) top += this.pageHeight(page, body);
            for (let page = this.hi + 1; page <= this.last; page++) {
                bottom += this.pageHeight(page, body);
            }

            for (let page = this.lo; page <= this.hi; page++) {
                const side = this.pages.get(page).pending?.side;
                if (side === 'start') top += this.pendingHeight(page, body);
                if (side === 'end') bottom += this.pendingHeight(page, body);
            }

            this.chrome[body].top.style.height = `${top}px`;
            this.chrome[body].bottom.style.height = `${bottom}px`;
            this.chrome[body].previous.hidden = this.first <= 1;
            this.chrome[body].loader.hidden = !(this.hasMore && this.hi === this.last);
        });
    }

    /**
     * The user dragged the scrollbar into rows that were removed: show the page under the
     * top of the view, plus its neighbours, in place of the spacer.
     */
    jumpToSpacer(body, viewport) {
        let y = this.chrome[body].top.getBoundingClientRect().top;
        let target = this.last;

        for (let page = this.first; page <= this.last; page++) {
            if (page >= this.lo && page <= this.hi) {
                y += this.pages.get(page).nodes[body].getBoundingClientRect().height;
                continue;
            }

            const height = this.pageHeight(page, body);
            if (y + height > viewport.top) {
                target = page;
                break;
            }
            y += height;
        }

        const lo = Math.max(this.first, target - 1);
        const hi = Math.min(this.last, lo + this.maxPages - 1);

        this.show(lo, hi, false);
    }

    firstVisibleRow(body, viewport) {
        for (let page = this.lo; page <= this.hi; page++) {
            const rows = this.pages.get(page).nodes[body].children;
            const blockRect = this.pages.get(page).nodes[body].getBoundingClientRect();
            if (blockRect.bottom <= viewport.top) continue;
            if (blockRect.top >= viewport.bottom) return null;

            let low = 0;
            let high = rows.length - 1;
            while (low < high) {
                const middle = (low + high) >> 1;
                if (rows[middle].getBoundingClientRect().bottom <= viewport.top) {
                    low = middle + 1;
                } else {
                    high = middle;
                }
            }

            return { page, index: low + this.hiddenBefore(page, body), el: rows[low] };
        }

        return null;
    }

    lastVisibleRow(body, viewport) {
        for (let page = this.hi; page >= this.lo; page--) {
            const rows = this.pages.get(page).nodes[body].children;
            const blockRect = this.pages.get(page).nodes[body].getBoundingClientRect();
            if (blockRect.top >= viewport.bottom) continue;
            if (blockRect.bottom <= viewport.top) return null;

            let low = 0;
            let high = rows.length - 1;
            while (low < high) {
                const middle = (low + high + 1) >> 1;
                if (rows[middle].getBoundingClientRect().top >= viewport.bottom) {
                    high = middle - 1;
                } else {
                    low = middle;
                }
            }

            return { page, index: low + this.hiddenBefore(page, body) };
        }

        return null;
    }

    hiddenBefore(page, body) {
        const pending = this.pages.get(page).pending;

        return pending?.body === body && pending.side === 'start' ? pending.rows.length : 0;
    }

    updateRange(body, viewport) {
        const range = this.footer?.querySelector('[data-v-infinite-range]');
        if (!range) return;

        const first = this.firstVisibleRow(body, viewport);
        const last = this.lastVisibleRow(body, viewport);

        if (!first || !last) {
            range.textContent = '';

            return;
        }

        const values = {
            from: formatNumber((first.page - 1) * this.perPage + first.index + 1),
            to: formatNumber((last.page - 1) * this.perPage + last.index + 1),
            total: this.total === null ? '' : formatNumber(this.total),
        };

        range.textContent = format(
            this.total === null ? this.texts.vTextShowingRange : this.texts.vTextShowing,
            values,
        );
    }

    lastPage() {
        return this.total === null ? null : Math.max(1, Math.ceil(this.total / this.perPage));
    }

    updateEdgeButtons(body, viewport) {
        const toggle = (button, visible) => {
            if (!button) return;
            button.toggleAttribute('data-v-visible', visible);
            button.tabIndex = visible ? 0 : -1;
        };

        const far = this.scrollTop() > (viewport.bottom - viewport.top) * 1.5;
        toggle(this.topButton, far || this.lo > 1);

        const lastPage = this.lastPage();
        const last = this.lastVisibleRow(body, viewport);
        const atEnd =
            this.hi === lastPage &&
            last &&
            (last.page - 1) * this.perPage + last.index + 1 >= this.total;
        toggle(this.endButton, lastPage !== null && !atEnd);
    }

    /**
     * Back to the first row. Near the top this is a smooth scroll; from further down the
     * first pages are put in place and the view jumps there.
     */
    async goTop() {
        if (this.lo > 1 || this.first > 1) {
            await this.jumpTo(1, Math.min(2, this.lastPage() ?? 2), 'top');

            return;
        }

        (this.scroller ?? window).scrollTo({ top: 0, behavior: 'smooth' });
    }

    /**
     * To the last row, for when the sort leaves the rows that matter at the end.
     */
    async goEnd() {
        const lastPage = this.lastPage();
        if (lastPage === null) return;

        await this.jumpTo(Math.max(1, lastPage - 1), lastPage, 'end');
    }

    /**
     * Shows pages lo..hi in place of what is on screen, all at once, then scrolls to the top or
     * the bottom. Pages that are not next to the loaded ones start a new loaded range; the
     * rows in between load again when scrolled to.
     */
    async jumpTo(lo, hi, edge) {
        if (this.busy) return;

        this.busy = true;

        try {
            const adjacent = lo <= this.last + 1 && hi >= this.first - 1;
            const missing = [];
            for (let page = lo; page <= hi; page++) {
                if (!adjacent || !this.pages.get(page)?.nodes) missing.push(page);
            }

            if (missing.length) this.setStatus('next');

            const fetched = await Promise.all(missing.map((page) => this.fetchPage(page)));

            withoutAlpineObserver(() => {
                for (let page = this.lo; page <= this.hi; page++) this.detach(page);
            });

            if (!adjacent) {
                this.pages.forEach((entry) => {
                    if (entry.alpine && entry.nodes && window.Alpine) {
                        BODIES.forEach((body) => window.Alpine.destroyTree(entry.nodes[body]));
                    }
                });
                this.pages = new Map();
                this.first = lo;
                this.last = hi;
            }

            fetched.forEach((nodes, i) => this.store(missing[i], nodes));

            while (hi > lo && !this.pages.get(hi)?.nodes) hi--;

            const lastPage = this.lastPage();
            if (lastPage !== null) this.hasMore = this.last < lastPage;

            this.lo = lo;
            this.hi = hi;

            withoutAlpineObserver(() => {
                for (let page = lo; page <= hi; page++) this.attach(page, hi, 'end', false);
            });

            this.layoutSpacers();
            this.finishAttached();
            this.setStatus();

            const target = this.scroller ?? window;
            const height = this.scroller?.scrollHeight ?? document.documentElement.scrollHeight;
            target.scrollTo({ top: edge === 'end' ? height : 0, behavior: 'instant' });
        } catch {
            this.setStatus('failed');
        } finally {
            this.busy = false;
            this.schedule();
        }
    }

    setStatus(state = null) {
        const status = this.footer?.querySelector('[data-v-infinite-status]');
        const retry = this.footer?.querySelector('[data-v-infinite-retry]');

        if (status) {
            status.textContent =
                state === 'failed' ? this.texts.vTextFailed : state ? this.texts.vTextLoading : '';
        }

        if (retry) retry.hidden = state !== 'failed';

        BODIES.forEach((body) => {
            this.chrome[body].previous.toggleAttribute('data-v-loading', state === 'previous');
        });
    }

    columns() {
        try {
            const columns = JSON.parse(this.table.dataset.vColumns ?? 'null');

            return Array.isArray(columns) ? columns : null;
        } catch {
            return null;
        }
    }

    /**
     * Column visibility and order can change in the browser after the page was rendered, so
     * rows coming from the server get the current choice before they are shown.
     */
    applyColumns(block, columns) {
        const header = this.table.querySelector('[data-v-table-header] [data-v-col]');
        const ordered = Boolean(header?.style.order);

        columns.forEach((column, i) => {
            block.querySelectorAll(`[data-v-col="${CSS.escape(column.key)}"]`).forEach((el) => {
                el.style.display = column.visible ? '' : 'none';
                if (ordered) el.style.order = i + 1;
            });
        });
    }

    save() {
        const anchor = this.firstVisibleRow(this.visibleBody(), this.viewport());
        if (!anchor) return;

        const viewport = this.viewport();
        const saved = {
            page: anchor.page,
            index: anchor.index,
            offset: anchor.el.getBoundingClientRect().top - viewport.top,
        };

        const url = new URL(window.location.href);
        if (anchor.page > 1) {
            url.searchParams.set(this.pageName, anchor.page);
        } else {
            url.searchParams.delete(this.pageName);
        }

        const state = history.state && typeof history.state === 'object' ? history.state : {};

        history.replaceState(
            { ...state, [STATE_KEY]: { ...state[STATE_KEY], [this.key]: saved } },
            '',
            url,
        );
    }

    /**
     * Coming back to the table: scroll the row the user was looking at back into place, and
     * load enough rows around it so it is not at the edge of what is loaded.
     */
    async restore() {
        const saved = history.state?.[STATE_KEY]?.[this.key];
        if (!saved || saved.page !== this.lo) return;

        const body = this.visibleBody();
        const rows = this.pages.get(this.lo).nodes[body].children;
        const row = rows[Math.min(saved.index, rows.length - 1)];
        if (!row) return;

        this.scrollBy(row.getBoundingClientRect().top - this.viewport().top - saved.offset);

        if (saved.index < this.restoreContext && this.lo > 1) {
            await this.show(this.lo - 1, this.hi);
        }

        if (rows.length - saved.index - 1 < this.restoreContext && this.hasMore) {
            await this.show(this.lo, this.hi + 1);
        }
    }
}

function init() {
    document.querySelectorAll('[data-v-table][data-v-infinite]').forEach((table, position) => {
        if (table.verdantInfinite) return;

        table.verdantInfinite = new InfiniteTable(table, position);
    });
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
} else {
    init();
}
