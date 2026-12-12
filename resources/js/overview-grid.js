/**
 * Overview grid: one controller for every row, so a line costs plain markup and nothing else. Cells save on blur or
 * Enter (record data asks old → new first), one popup of each kind serves the whole grid, the server answers each
 * save with the line's fresh HTML, and pinned columns are CSS generated from the person's choice.
 */
function registerOverviewGrid() {
    window.Alpine.data('overviewGrid', (config) => ({
        config,
        pins: [],
        shown: 0,
        total: 0,
        allOpen: false,
        columnsOpen: false,
        // Popups always carry a style object: a null style binding would wipe the display that x-show manages.
        pop: { type: null, style: {} },
        confirm: { open: false, style: {} },
        timer: null,

        init() {
            this.pins = this.loadPins();
            const grid = this.$refs.grid;
            grid.addEventListener('focusout', (event) => this.onFocusOut(event));
            grid.addEventListener('keydown', (event) => this.onKeyDown(event));
            grid.addEventListener('change', (event) => this.onChange(event));
            grid.addEventListener('click', (event) => this.onClick(event));
            window.addEventListener('keydown', (event) => {
                if (event.key !== 'Escape') {
                    return;
                }
                if (this.confirm.open) {
                    this.cancelConfirm();
                } else if (this.pop.type) {
                    this.closePop(true);
                }
                this.columnsOpen = false;
            });
            new MutationObserver(() => this.recount()).observe(this.$refs.body, { childList: true });
            this.recount();
            this.timer = setInterval(() => this.poll(), 30000);
        },

        destroy() {
            clearInterval(this.timer);
        },

        recount() {
            this.shown = this.$refs.body.querySelectorAll('tr.is-line').length;
            this.total = Number(this.$refs.total?.dataset.total || 0);
            this.$refs.body.querySelectorAll('input[data-indeterminate]').forEach((input) => { input.indeterminate = true; });
        },

        // Pinned columns ---------------------------------------------------------------------------------------------

        loadPins() {
            try {
                const saved = JSON.parse(window.localStorage.getItem('overview.pins') || 'null');
                if (Array.isArray(saved)) {
                    return saved;
                }
            } catch (error) {}
            return [...this.config.defaultPins];
        },

        savePins() {
            try { window.localStorage.setItem('overview.pins', JSON.stringify(this.pins)); } catch (error) {}
        },

        togglePin(key) {
            this.pins = this.pins.includes(key) ? this.pins.filter((each) => each !== key) : [...this.pins, key];
            this.savePins();
        },

        resetPins() {
            this.pins = [...this.config.defaultPins];
            this.savePins();
        },

        get pinCss() {
            const pinned = this.config.columns.filter((column) => this.pins.includes(column.key));
            let left = 0;
            const rules = pinned.map((column, index) => {
                const last = index === pinned.length - 1
                    ? 'box-shadow: inset -1px 0 0 var(--color-line-strong), 6px 0 8px -6px rgb(0 0 0 / 0.18);'
                    : '';
                const rule = `.ov-grid .ov-c-${column.key} { position: sticky; left: ${left}px; z-index: 10; ${last} } .ov-grid thead .ov-c-${column.key} { z-index: 30; }`;
                left += column.width;
                return rule;
            });
            // Keeps a focused cell out from under the pinned columns when the browser scrolls it into view.
            rules.push(`[data-overview-grid] { scroll-padding-left: ${left}px; }`);
            return `@media (min-width: 1024px) { ${rules.join(' ')} }`;
        },

        // Cells ------------------------------------------------------------------------------------------------------

        onKeyDown(event) {
            const input = event.target.closest?.('input.ui-cell-input');
            if (! input) {
                return;
            }
            if (event.key === 'Enter') {
                event.preventDefault();
                input.blur();
            }
            if (event.key === 'Escape') {
                event.preventDefault();
                input.value = input.dataset.original || '';
                input.blur();
            }
        },

        onFocusOut(event) {
            const input = event.target.closest?.('input.ui-cell-input');
            if (input && ! this.confirm.open) {
                this.commit(input);
            }
        },

        onChange(event) {
            const box = event.target;
            if (box.matches('input[type="checkbox"][data-field]')) {
                this.save(box, box.checked ? '1' : '');
            }
        },

        commit(input) {
            const next = input.value.trim();
            if (next === (input.dataset.original || '') || input.dataset.pending === next) {
                return;
            }
            if (input.dataset.confirm) {
                this.openConfirm(input, next);
                return;
            }
            this.save(input, next);
        },

        async save(input, value) {
            const line = input.closest('[data-wo]');
            const workOrderId = Number(line.dataset.wo);
            const deliverableId = input.dataset.deliverable ? Number(input.dataset.deliverable) : null;
            input.dataset.pending = value;
            input.classList.add('is-saving');
            let result = null;
            try {
                result = await this.$wire.saveField(workOrderId, input.dataset.field, value, deliverableId);
            } catch (error) {}
            delete input.dataset.pending;
            input.classList.remove('is-saving');

            if (result?.ok) {
                if (input.type !== 'checkbox') {
                    input.dataset.original = result.value == null ? '' : String(result.value);
                    input.value = input.dataset.original;
                }
                this.apply(workOrderId, result);
                return;
            }

            if (input.type === 'checkbox') {
                input.checked = ! input.checked;
            } else {
                input.value = input.dataset.original || '';
            }
            this.refuse(input, result?.message);
        },

        refuse(element, message) {
            element.classList.add('is-refused');
            element.title = message || this.config.notSaved;
            setTimeout(() => element.classList.remove('is-refused'), 4000);
            window.dispatchEvent(new CustomEvent('toast', { detail: { message: message || this.config.notSaved, type: 'error' } }));
        },

        apply(workOrderId, result) {
            if (! result?.ok) {
                window.dispatchEvent(new CustomEvent('toast', { detail: { message: result?.message || this.config.notSaved, type: 'error' } }));
                return;
            }
            this.patchRow(workOrderId, result.row);
            if (result.detail) {
                this.patchDetail(workOrderId, result.detail);
            }
        },

        /**
         * Swaps a line's cells for fresh ones, except the cell someone is typing in.
         */
        patchRow(workOrderId, html) {
            const line = this.$refs.body.querySelector(`tr.is-line[data-wo="${workOrderId}"]`);
            if (! line || ! html) {
                return;
            }
            const template = document.createElement('template');
            template.innerHTML = html.trim();
            const fresh = template.content.querySelector('tr');
            if (! fresh) {
                return;
            }
            const open = line.classList.contains('is-open');
            line.className = fresh.className + (open ? ' is-open' : '');
            const focused = document.activeElement;
            [...fresh.children].forEach((cell) => {
                const current = line.querySelector(`:scope > td[data-col="${cell.dataset.col}"]`);
                if (! current) {
                    return;
                }
                if (current.contains(focused)) {
                    current.className = cell.className;
                    return;
                }
                current.replaceWith(cell);
            });
            line.querySelectorAll('input[data-indeterminate]').forEach((input) => { input.indeterminate = true; });
        },

        patchDetail(workOrderId, html) {
            const detail = this.$refs.body.querySelector(`tr.is-detail[data-detail-for="${workOrderId}"]`);
            if (! detail || detail.contains(document.activeElement)) {
                return;
            }
            const template = document.createElement('template');
            template.innerHTML = html.trim();
            const fresh = template.content.querySelector('tr');
            if (fresh) {
                detail.replaceWith(fresh);
            }
        },

        // Confirm for record data (WO #, estimate) --------------------------------------------------------------------

        openConfirm(input, next) {
            this.confirm = {
                open: true,
                input,
                label: input.dataset.confirm,
                from: input.dataset.original || '',
                to: next,
                style: this.place(input, 0),
                opened: Date.now(),
            };
            this.$nextTick(() => this.$refs.confirmSave?.focus());
        },

        acceptConfirm() {
            const { input, to } = this.confirm;
            this.confirm = { open: false, style: {} };
            this.save(input, to);
        },

        cancelConfirm() {
            if (! this.confirm.open) {
                return;
            }
            const { input } = this.confirm;
            this.confirm = { open: false, style: {} };
            input.value = input.dataset.original || '';
            input.focus();
        },

        // Buttons in the grid -----------------------------------------------------------------------------------------

        onClick(event) {
            if (event.target.matches?.('input[type="date"].ui-cell-input')) {
                try { event.target.showPicker(); } catch (error) {}
            }
            const button = event.target.closest?.('[data-action]');
            if (! button) {
                return;
            }
            const workOrderId = Number(button.closest('[data-wo]')?.dataset.wo);
            const deliverableId = button.dataset.deliverable ? Number(button.dataset.deliverable) : null;

            switch (button.dataset.action) {
                case 'expand':
                    this.toggleDetail(workOrderId);
                    break;
                case 'open-deliverable':
                    this.$dispatch('open-deliverable', { deliverableId });
                    break;
                case 'designer':
                    this.openPop('designer', button, workOrderId, { deliverableId });
                    break;
                case 'review':
                    this.openPop('review', button, workOrderId, { value: button.dataset.value || '' });
                    break;
                case 'installation':
                    this.openPop('installation', button, workOrderId, { value: JSON.parse(button.dataset.value || '[]') });
                    break;
            }
        },

        // Shared popups ----------------------------------------------------------------------------------------------

        /**
         * Fixed position under the anchor (above it near the bottom of the window). An object, so it merges with
         * the display style x-show manages instead of replacing it.
         */
        place(anchor, width) {
            const rect = anchor.getBoundingClientRect();
            const left = Math.max(8, Math.min(rect.left, window.innerWidth - (width || 360) - 8));
            const below = rect.bottom + 4;
            const top = below + 320 > window.innerHeight ? Math.max(8, rect.top - 324) : below;
            return width ? { left: `${left}px`, top: `${top}px`, width: `${width}px` } : { left: `${left}px`, top: `${top}px` };
        },

        openPop(type, anchor, workOrderId, extra = {}) {
            const widths = { designer: 230, review: 190, installation: 320 };
            this.pop = { type, workOrderId, deliverableId: null, value: null, query: '', opened: Date.now(), style: this.place(anchor, widths[type]), anchor, ...extra };
            requestAnimationFrame(() => this.$refs[`search_${type}`]?.focus());
        },

        outside() {
            if (this.pop.type && Date.now() - this.pop.opened > 250) {
                this.closePop();
            }
        },

        /**
         * Scrolling the grid moves the cell away from its popup, so the popup closes (not right after opening, when
         * the browser may still be scrolling the clicked cell into view).
         */
        scrolled() {
            if (this.pop.type && Date.now() - this.pop.opened > 400) {
                this.closePop();
            }
            if (this.confirm.open && Date.now() - this.confirm.opened > 400) {
                this.cancelConfirm();
            }
        },

        closePop(refocus = false) {
            const anchor = this.pop.anchor;
            this.pop = { type: null, style: {} };
            if (refocus && anchor?.isConnected) {
                anchor.focus();
            }
        },

        get designerMatches() {
            const term = (this.pop.query || '').trim().toLowerCase();
            return term === '' ? this.config.designers : this.config.designers.filter((person) => person.name.toLowerCase().includes(term));
        },

        async pickDesigner(userId) {
            const { workOrderId, deliverableId } = this.pop;
            this.closePop();
            this.apply(workOrderId, await this.$wire.assignDesigner(workOrderId, userId, deliverableId));
        },

        async pickReview(value) {
            const { workOrderId } = this.pop;
            this.closePop();
            this.apply(workOrderId, await this.$wire.saveField(workOrderId, 'review_status', value));
        },

        kindOf(name) {
            return this.config.installationTypes.find((type) => type.name.toUpperCase() === String(name).toUpperCase())?.kind || '';
        },

        hasType(name) {
            return (this.pop.value || []).some((tag) => String(tag).toUpperCase() === name.toUpperCase());
        },

        get installationMatches() {
            const term = (this.pop.query || '').trim().toLowerCase();
            return term === '' ? this.config.installationTypes : this.config.installationTypes.filter((type) => type.name.toLowerCase().includes(term));
        },

        /**
         * Ticks or unticks a tag and saves at once. "How it gets there" allows one: picking another replaces it.
         */
        async toggleType(name) {
            let tags = [...(this.pop.value || [])];
            if (this.hasType(name)) {
                tags = tags.filter((tag) => String(tag).toUpperCase() !== name.toUpperCase());
            } else {
                if (this.kindOf(name) === 'fulfillment') {
                    tags = tags.filter((tag) => this.kindOf(tag) !== 'fulfillment');
                }
                tags.push(name);
            }
            const workOrderId = this.pop.workOrderId;
            this.pop.value = tags;
            this.pop.query = '';
            const result = await this.$wire.saveField(workOrderId, 'installation_types', tags);
            if (result?.ok && this.pop.type === 'installation' && this.pop.workOrderId === workOrderId) {
                this.pop.value = Array.isArray(result.value) ? result.value : [];
            }
            this.apply(workOrderId, result);
        },

        // Accordion --------------------------------------------------------------------------------------------------

        async toggleDetail(workOrderId) {
            const line = this.$refs.body.querySelector(`tr.is-line[data-wo="${workOrderId}"]`);
            const detail = this.$refs.body.querySelector(`tr.is-detail[data-detail-for="${workOrderId}"]`);
            if (detail) {
                detail.remove();
                line?.classList.remove('is-open');
                return;
            }
            const html = (await this.$wire.deliverables([workOrderId]))[workOrderId];
            this.insertDetail(line, html);
        },

        insertDetail(line, html) {
            if (! line || ! html || line.nextElementSibling?.matches('tr.is-detail')) {
                return;
            }
            const template = document.createElement('template');
            template.innerHTML = html.trim();
            line.after(template.content);
            line.classList.add('is-open');
        },

        async toggleAll() {
            if (this.allOpen) {
                this.$refs.body.querySelectorAll('tr.is-detail').forEach((detail) => detail.remove());
                this.$refs.body.querySelectorAll('tr.is-open').forEach((line) => line.classList.remove('is-open'));
                this.allOpen = false;
                return;
            }
            const lines = [...this.$refs.body.querySelectorAll('tr.is-line:not(.is-open)')].slice(0, 300);
            const html = await this.$wire.deliverables(lines.map((line) => Number(line.dataset.wo)));
            lines.forEach((line) => this.insertDetail(line, html[line.dataset.wo]));
            this.allOpen = true;
        },

        // Changes made elsewhere ------------------------------------------------------------------------------------

        async poll() {
            if (document.visibilityState !== 'visible' || this.pop.type || this.confirm.open) {
                return;
            }
            try {
                const result = await this.$wire.checkForChanges();
                Object.entries(result?.rows || {}).forEach(([workOrderId, html]) => this.patchRow(Number(workOrderId), html));
            } catch (error) {}
        },
    }));
}

if (window.Alpine) {
    registerOverviewGrid();
} else {
    document.addEventListener('alpine:init', registerOverviewGrid);
}
