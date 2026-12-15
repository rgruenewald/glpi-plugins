(() => {
    let dock;

    const drafts = new Map();

    // GLPI scrolls the native timeline in a reverse column on desktop and in
    // the document on mobile. Preserve a visible entry, not a raw scrollTop.
    function scrollPane(state) {
        if (state.left.classList.contains('ticketmailer-dock-open')) {
            if (!state.history.getClientRects().length) return null;
            return singlePane(state) ? document.scrollingElement : state.history;
        }
        return /^(auto|scroll)$/.test(getComputedStyle(state.left).overflowY)
            && state.left.scrollHeight > state.left.clientHeight ? state.left : document.scrollingElement;
    }

    function singlePane(state) {
        return state.controls.getClientRects().length > 0;
    }

    // The container queries decide the layout; JS mirrors the rendered controls.
    function layoutMode(state) {
        if (singlePane(state)) return 'single';
        return state.splitter?.bar.getClientRects().length ? 'split' : 'stacked';
    }

    const splitKey = 'ticketmailer.dock.timelinePercent';
    const defaultSplit = 40;

    function readSplit() {
        try {
            const value = Number(sessionStorage.getItem(splitKey));
            if (value > 0 && value < 100) return value;
        } catch { /* Storage can be disabled. */ }
        return defaultSplit;
    }

    function createSplitter(state) {
        const { left, modal, history, panel } = state;
        const bar = document.createElement('div');
        bar.className = 'ticketmailer-dock-splitter';
        bar.tabIndex = 0;
        bar.setAttribute('role', 'separator');
        bar.setAttribute('aria-orientation', 'vertical');
        bar.setAttribute('aria-label', modal.dataset.dockResizeLabel || modal.dataset.dockHistoryLabel);
        bar.setAttribute('aria-controls', 'ticketmailer-dock');
        bar.title = bar.getAttribute('aria-label');
        bar.innerHTML = '<i class="ti ti-grip-vertical" aria-hidden="true"></i>';
        let preferred = readSplit();
        let value, min, max, width, direction, drag, renderFrame = null, pendingRender;

        function render(percent) {
            value = Math.max(min, Math.min(max, percent));
            left.style.setProperty('--ticketmailer-split', value + 'fr');
            left.style.setProperty('--ticketmailer-draft', (100 - value) + 'fr');
            bar.setAttribute('aria-valuenow', String(Math.round(value)));
        }

        function scheduleRender(percent) {
            pendingRender = percent;
            if (renderFrame !== null) return;
            renderFrame = requestAnimationFrame(() => {
                renderFrame = null;
                render(pendingRender);
            });
        }

        function clearFrame() {
            if (renderFrame !== null) {
                cancelAnimationFrame(renderFrame);
                renderFrame = null;
            }
        }

        function save(percent) {
            clearFrame();
            render(percent);
            preferred = value;
            try {
                sessionStorage.setItem(splitKey, String(value));
            } catch { /* Retain the preference in this view. */ }
        }

        function cancel() {
            if (!drag) return;
            clearFrame();
            const { id } = drag;
            drag = null;
            if (bar.hasPointerCapture(id)) bar.releasePointerCapture(id);
            render(preferred);
        }

        function fit() {
            if (!bar.getClientRects().length) return cancel();
            const available = history.getBoundingClientRect().width + panel.getBoundingClientRect().width;
            if (!available || (drag && available === width)) return;
            cancel();
            width = available;
            direction = getComputedStyle(left).direction === 'rtl' ? -1 : 1;
            // Enforce 20rem for the timeline and 30rem for the draft, without
            // overwriting a wider layout's preference when the window shrinks.
            const rem = parseFloat(getComputedStyle(document.documentElement).fontSize);
            min = Math.ceil(100 * 20 * rem / width);
            max = Math.floor(100 * (1 - 30 * rem / width));
            bar.setAttribute('aria-valuemin', String(min));
            bar.setAttribute('aria-valuemax', String(max));
            render(preferred);
        }

        bar.addEventListener('pointerdown', (event) => {
            if (drag || event.button !== 0 || !event.isPrimary) return;
            event.preventDefault(); // Keep the active field or TinyMCE selection.
            bar.setPointerCapture(event.pointerId);
            drag = { id: event.pointerId, x: event.clientX, start: value };
        });
        bar.addEventListener('pointermove', (event) => {
            if (drag?.id !== event.pointerId) return;
            scheduleRender(drag.start + direction * (event.clientX - drag.x) * 100 / width);
        });
        bar.addEventListener('pointerup', (event) => {
            if (drag?.id !== event.pointerId) return;
            if (renderFrame !== null) {
                clearFrame();
                render(pendingRender);
            }
            if (value !== drag.start) save(value);
            drag = null;
        });
        for (const type of ['pointercancel', 'lostpointercapture']) {
            bar.addEventListener(type, (event) => {
                if (drag?.id === event.pointerId) cancel();
            });
        }
        bar.addEventListener('dblclick', () => save(defaultSplit));
        bar.addEventListener('keydown', (event) => {
            if (drag || event.altKey || event.ctrlKey || event.metaKey) return;
            const step = direction * (event.shiftKey ? 5 : 1);
            const keys = { ArrowLeft: value - step, ArrowRight: value + step, Home: min, End: max, Enter: defaultSplit };
            if (!Object.hasOwn(keys, event.key)) return;
            event.preventDefault();
            save(keys[event.key]);
        });
        return { bar, fit, cancel };
    }

    function stickyEdge(state) {
        return (parseFloat(getComputedStyle(state.controls).top) || 0) + state.controls.offsetHeight;
    }

    function visibleTop(state, pane) {
        if (pane !== document.scrollingElement) return Math.max(0, pane.getBoundingClientRect().top);
        return singlePane(state) ? stickyEdge(state) : 0;
    }

    function saveDraftScroll(state) {
        if (!state.body.getClientRects().length) return;
        if (singlePane(state)) state.draftOffset = stickyEdge(state) - state.panel.getBoundingClientRect().top;
        else state.draftScroll = state.body.scrollTop;
    }

    function restoreDraftScroll(state) {
        if (singlePane(state)) {
            // Measure relative to the draft, not the document header that can reflow.
            window.scrollBy({
                top: state.panel.getBoundingClientRect().top - stickyEdge(state) + (state.draftOffset ?? 0),
                behavior: 'instant',
            });
        } else state.body.scrollTop = state.draftScroll;
    }

    function captureScroll(state) {
        const pane = scrollPane(state);
        // The narrow layout hides the history; keep the last measurable position.
        if (!pane) return state.anchor ?? null;
        const top = visibleTop(state, pane);
        let bottom = Math.min(pane.getBoundingClientRect().bottom, window.innerHeight);
        if (pane === document.scrollingElement) {
            bottom = window.innerHeight;
            // GLPI's fixed footer covers the lower part of the native mobile timeline.
            const footer = state.left.closest('#itil-object-container')?.querySelector(':scope > .itil-footer');
            if (footer?.getClientRects().length && getComputedStyle(footer).position === 'fixed') {
                bottom = Math.min(bottom, footer.getBoundingClientRect().top);
            }
        }
        for (const item of state.history.children) {
            if (!item.classList.contains('timeline-item')) continue;
            const rect = item.getBoundingClientRect();
            if (rect.height && rect.bottom > top + 1 && rect.top < bottom) return { item, offset: rect.top - top };
        }
        return null;
    }

    function applyScroll(state, anchor) {
        if (!anchor?.item.isConnected) return;
        const pane = scrollPane(state);
        // Applied later, once the history view becomes visible again.
        if (!pane) return;
        const offset = anchor.item.getBoundingClientRect().top - visibleTop(state, pane);
        pane.scrollBy({ top: offset - anchor.offset, behavior: 'instant' });
    }

    function fitDesktop(state) {
        // Wide workspaces use the side-by-side dock, medium ones stack both
        // panes, and narrow ones fall back to the single-pane switch.
        const mode = layoutMode(state);
        const twoPanes = mode === 'split';
        const wasTwoPanes = document.body.classList.contains('ticketmailer-dock-two-panes');
        document.body.classList.toggle('ticketmailer-dock-two-panes', twoPanes);
        state.left.dataset.ticketmailerDockLayout = mode;
        if (twoPanes && !wasTwoPanes) document.querySelector('#navigationheader')?.scrollIntoView({ block: 'nearest' });
        state.splitter.fit();
        if (mode === 'single') {
            // At GLPI's desktop breakpoint a narrow workspace can still sit under the sticky site header.
            const header = state.siteHeader;
            const top = header && getComputedStyle(header).position === 'sticky' ? header.offsetHeight : 0;
            state.controls.style.setProperty('--ticketmailer-dock-sticky-top', top + 'px');
        }
        // Keep viewport-height sizing tied to GLPI's desktop breakpoint.
        const desktop = twoPanes && matchMedia('(min-width: 992px)').matches;
        document.body.classList.toggle('ticketmailer-dock-desktop', desktop);
        if (desktop) {
            // The native heading can reflow after the list link is hidden.
            const top = state.left.getBoundingClientRect().top + window.scrollY;
            state.left.parentElement.style.setProperty('--ticketmailer-dock-top', top + 'px');
        }
    }

    function close(restoreFocus = true, keyboard = false) {
        if (!dock) return;
        const state = dock;
        dock = null;
        state.anchor = captureScroll(state);
        document.body.classList.add('ticketmailer-dock-layout-change');
        if (state.history.getClientRects().length) state.historyScroll = state.history.scrollTop;
        saveDraftScroll(state);
        // Keep the draft and the native editor mounted, only for this ticket view.
        state.panel.classList.add('d-none');
        state.panel.removeAttribute('id');
        state.controls.classList.add('d-none');
        state.splitter.cancel();
        state.splitter.bar.remove();
        state.left.style.removeProperty('--ticketmailer-split');
        state.left.style.removeProperty('--ticketmailer-draft');
        state.left.classList.remove('ticketmailer-dock-open');
        state.tabs?.classList.remove('ticketmailer-dock-tabs');
        state.desktopObserver.disconnect();
        document.body.classList.remove('ticketmailer-docking', 'ticketmailer-dock-desktop', 'ticketmailer-dock-two-panes');
        delete state.left.dataset.ticketmailerDockLayout;
        state.left.parentElement?.style.removeProperty('--ticketmailer-dock-top');
        delete state.left.dataset.ticketmailerDockPanel;
        applyScroll(state, state.anchor);
        // Commit the restored widths before GLPI's own transitions are re-enabled.
        state.left.getBoundingClientRect();
        document.body.classList.remove('ticketmailer-dock-layout-change');
        if (restoreFocus) {
            const target = state.trigger.getClientRects().length ? state.trigger
                : state.trigger.closest('.dropdown')?.querySelector('[data-bs-toggle="dropdown"]');
            // The fixed mobile footer is already visible; keep the restored anchor.
            if (target && keyboard) {
                // Key input inside TinyMCE's iframe does not update the outer document's focus modality.
                target.classList.add('ticketmailer-dock-return-focus');
                const clear = () => {
                    target.classList.remove('ticketmailer-dock-return-focus');
                    target.removeEventListener('blur', clear);
                    target.removeEventListener('pointerdown', clear);
                };
                target.addEventListener('blur', clear);
                target.addEventListener('pointerdown', clear);
            }
            target?.focus({ preventScroll: true });
        }
    }

    function destroy(state) {
        if (dock === state) close(false);
        state.listeners.abort();
        state.body.querySelectorAll('textarea').forEach((element) => {
            const editor = window.tinymce?.get(element.id);
            if (editor?.getElement() === element) editor.remove();
        });
        state.panel.remove();
        state.controls.remove();
        drafts.delete(state.modal);
    }

    function switchPanel(state, next) {
        const current = state.left.dataset.ticketmailerDockPanel;
        if (current === next) return;
        if (current) {
            // Leaving the history captures its visible entry before it is hidden.
            if (current === 'history') state.anchor = captureScroll(state);
            if (state.history.getClientRects().length) state.historyScroll = state.history.scrollTop;
            saveDraftScroll(state);
        }
        state.left.dataset.ticketmailerDockPanel = next;
        state.controls.querySelectorAll('[data-panel]').forEach((button) => {
            const active = button.dataset.panel === next;
            button.setAttribute('aria-pressed', String(active));
            button.classList.toggle('btn-primary', active);
            button.classList.toggle('btn-outline-secondary', !active);
        });
        // Never detach or reload the editor, including across responsive breakpoints.
        // The iframe keeps its own selection. Don't focus it on touch devices:
        // bringing up the keyboard would jump past the view controls.
        if (!state.left.classList.contains('ticketmailer-dock-open')) return;
        if (next === 'history') {
            if (!singlePane(state)) state.history.scrollTop = state.historyScroll;
            if (state.anchor) applyScroll(state, state.anchor);
            else if (singlePane(state)) state.history.scrollIntoView({ block: 'start', behavior: 'instant' });
        } else {
            restoreDraftScroll(state);
        }
    }

    function show(state, trigger) {
        const { left, history, panel, controls } = state;
        dock = state;
        state.trigger = trigger;
        state.anchor = captureScroll(state);
        panel.id = 'ticketmailer-dock';
        panel.before(state.splitter.bar);
        panel.classList.remove('d-none');
        controls.classList.remove('d-none');
        switchPanel(state, 'draft');
        const body = document.body;
        body.classList.add('ticketmailer-dock-layout-change');
        left.classList.add('ticketmailer-dock-open');
        state.tabs?.classList.add('ticketmailer-dock-tabs');
        body.classList.add('ticketmailer-docking');
        const heading = document.querySelector('#navigationheader');
        fitDesktop(state);
        state.desktopObserver.observe(left);
        if (heading) state.desktopObserver.observe(heading);
        if (state.siteHeader) state.desktopObserver.observe(state.siteHeader);
        // Reset the old reverse scroller before restoring the timeline itself.
        left.scrollTop = 0;
        applyScroll(state, state.anchor);
        if (history.getClientRects().length) state.historyScroll = history.scrollTop;
        body.classList.remove('ticketmailer-dock-layout-change');
        const mode = layoutMode(state);
        // Keep the native ticket heading in view on the first opening.
        if (mode !== 'single' || state.draftOffset === null) heading?.scrollIntoView({ block: 'nearest' });
        if (mode === 'split' || (mode === 'single' && state.draftOffset !== null)) restoreDraftScroll(state);
        const focus = mode === 'single'
            ? controls.querySelector('[data-panel="draft"]') : panel.querySelector('.btn-close');
        focus.focus({ preventScroll: true });
        // A short viewport may not fit the heading and view controls together.
        focus.scrollIntoView({ block: 'nearest', inline: 'nearest', behavior: 'instant' });
    }

    function open(left, history, trigger, modal, load) {
        const panel = document.createElement('section');
        panel.className = 'ticketmailer-dock';
        panel.innerHTML = '<header class="ticketmailer-dock-header">'
            + '<h2 class="ticketmailer-dock-title"></h2>'
            + '<button type="button" class="btn-close"></button>'
            + '</header><div class="ticketmailer-dock-body">'
            + '<div class="spinner-border" aria-hidden="true"></div></div>';
        const title = panel.querySelector('h2');
        title.id = modal.id + '-dock-title';
        panel.setAttribute('aria-labelledby', title.id);
        title.textContent = modal.querySelector('.modal-title').textContent;
        const dismiss = (button) => {
            button.type = 'button';
            button.className = 'btn-close';
            button.setAttribute('aria-label', modal.dataset.dockCloseLabel);
            button.addEventListener('click', () => close());
            return button;
        };
        dismiss(panel.querySelector('.btn-close'));
        const controls = document.createElement('div');
        controls.className = 'ticketmailer-dock-switch';
        const state = { left, history, modal, panel, controls, body: panel.querySelector('.ticketmailer-dock-body'),
            tabs: left.closest('.card-tabs'), siteHeader: document.querySelector('header.navbar.sticky-lg-top'),
            historyScroll: 0, draftScroll: 0, draftOffset: null, anchor: null,
            listeners: new AbortController() };
        state.splitter = createSplitter(state);
        state.desktopObserver = new ResizeObserver(() => {
            if (dock === state) fitDesktop(state);
        });
        drafts.set(modal, state);
        for (const [view, label] of [['history', modal.dataset.dockHistoryLabel], ['draft', modal.dataset.dockDraftLabel]]) {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'btn ' + (view === 'draft' ? 'btn-primary' : 'btn-outline-secondary');
            button.dataset.panel = view;
            button.textContent = label;
            button.setAttribute('aria-pressed', String(view === 'draft'));
            button.addEventListener('click', () => switchPanel(state, view));
            controls.append(button);
        }
        // Shared by Timeline and Draft when only one pane fits.
        controls.append(dismiss(document.createElement('button')));
        // Track the last visible positions, including while mobile hides one pane.
        history.addEventListener('scroll', () => {
            if (dock === state && history.getClientRects().length) state.historyScroll = history.scrollTop;
        }, { passive: true, signal: state.listeners.signal });
        left.prepend(controls);
        left.append(panel);
        show(state, trigger);

        panel.addEventListener('click', (event) => {
            if (!event.target.closest('.ticketmailer-actions [data-ticketmailer-dock-cancel], .ticketmailer-note-cancel')) return;
            event.preventDefault();
            event.stopPropagation();
            close();
        });
        panel.addEventListener('ticketmailer:discard', () => {
            close();
            destroy(state);
        });
        const escapeEditor = (event) => {
            if (dock === state) escape(event);
        };
        panel.addEventListener('load', (event) => {
            if (event.target.matches?.('iframe.tox-edit-area__iframe')) {
                event.target.contentDocument?.addEventListener('keydown', escapeEditor);
            }
        }, true);
        const updateTitle = () => {
            const mode = state.body.querySelector('[data-delivery-mode]:checked');
            const delivery = mode?.closest('[data-ticketmailer-delivery]');
            if (delivery) title.textContent = mode.value === 'internal_note' ? delivery.dataset.noteTitle : delivery.dataset.emailTitle;
        };
        panel.addEventListener('change', (event) => {
            if (event.target.matches('[data-delivery-mode]')) updateTitle();
        });
        // Bootstrap's dismiss plugin listens on document and would look for a modal
        // parent that the dock copy does not have. The modal host keeps the attribute.
        panel.addEventListener('ticketmailer:compose-mounted', () => {
            state.body.querySelectorAll('.ticketmailer-actions [data-bs-dismiss="modal"]').forEach((link) => {
                link.removeAttribute('data-bs-dismiss');
                link.dataset.ticketmailerDockCancel = '';
            });
        }, { signal: state.listeners.signal });

        load(state.body).then(updateTitle).catch(() => {
            if (drafts.get(modal) !== state) return;
            const fallback = dock === state && left.isConnected && modal.isConnected;
            destroy(state);
            if (fallback) modal.dispatchEvent(new CustomEvent('ticketmailer:compose-fallback', { bubbles: true, detail: trigger }));
        });
    }

    function escape(event) {
        if (!dock || event.key !== 'Escape' || event.defaultPrevented
            || document.querySelector('.modal.show, .tox-dialog, .tox-menu:not([style*="display: none"]), .select2-container--open .select2-dropdown')
            || dock.panel.querySelector('[data-ticketmailer-sending]')) return;
        event.preventDefault();
        close(true, true);
    }

    document.addEventListener('keydown', escape);
    window.addEventListener('pagehide', () => close(false));
    document.addEventListener('hide.bs.tab', (event) => {
        if (dock?.tabs && dock.tabs.contains(event.target) && event.target.closest('#tabspanel')) close(false);
    });
    document.addEventListener('ticketmailer:compose-open', (event) => {
        const modal = event.target;
        if (!modal.hasAttribute('data-ticketmailer-dock-entry') || modal.querySelector('.ticketmailer-compose')) return;
        const { trigger, load } = event.detail;
        const left = trigger.closest('#itil-object-container')?.querySelector('.itil-object > .itil-left-side');
        const history = left?.querySelector(':scope > .itil-timeline');
        const draft = drafts.get(modal);
        if (draft && (draft.left !== left || draft.history !== history)) destroy(draft);
        // Fail closed on markup variants: leave the modal in charge.
        if (!history?.querySelector('#new-itilobject-form') || left.closest('form')) return;
        event.preventDefault();
        if (dock) return;
        if (drafts.has(modal)) show(drafts.get(modal), trigger);
        else open(left, history, trigger, modal, load);
    });
    $(document).on('show.bs.collapse', '#new-itilobject-form > .collapse', function () {
        if (dock?.history.contains(this) && dock.controls.getClientRects().length) switchPanel(dock, 'history');
    }).ajaxComplete(() => {
        drafts.forEach((state) => {
            if (!state.modal.isConnected || !state.left.isConnected || !state.history.isConnected) destroy(state);
        });
    });
})();
