(() => {
    const eligible = 'body[data-appearance-role] select, select[data-supply-form-picker]';
    const widgets = new Map();
    let openWidget = null;
    let positionFrame = 0;
    let sequence = 0;

    function isEligible(select) {
        return select.matches(eligible) && !select.multiple && select.size <= 1 &&
            !select.matches('[data-medical-autocomplete], [data-native-select]');
    }

    function initialize(select) {
        const existing = widgets.get(select);
        if (!isEligible(select)) {
            existing?.destroy();
            return;
        }
        if (existing) {
            existing.attach();
            return;
        }

        let id = select.id;
        if (!id || document.getElementById(`${id}_trigger`) || document.getElementById(`${id}_options`)) {
            do { id = `select-picker-${++sequence}`; }
            while (document.getElementById(`${id}_trigger`) || document.getElementById(`${id}_options`));
        }
        const labels = Array.from(select.labels);
        const tabindex = select.getAttribute('tabindex');
        const ariaHidden = select.getAttribute('aria-hidden');
        const listeners = new AbortController();
        const trigger = document.createElement('button');
        trigger.type = 'button';
        trigger.id = `${id}_trigger`;
        trigger.className = 'select-picker-trigger';
        trigger.setAttribute('role', 'combobox');
        trigger.setAttribute('aria-haspopup', 'listbox');
        trigger.setAttribute('aria-expanded', 'false');
        if (tabindex !== null) trigger.setAttribute('tabindex', tabindex);

        const caption = document.createElement('span');
        caption.className = 'select-picker-value';
        trigger.append(caption);

        const labelIds = labels.map((label, index) => {
            if (!label.id) label.id = `${id}_label_${index}`;
            label.addEventListener('click', event => {
                if (event.target.closest('button, a, input, textarea')) return;
                event.preventDefault();
                trigger.focus();
                open();
            }, { signal: listeners.signal });
            return label.id;
        });
        const explicitLabel = select.getAttribute('aria-label');
        const labelledBy = select.getAttribute('aria-labelledby') || (!explicitLabel && labelIds.join(' '));
        if (labelledBy) {
            trigger.setAttribute('aria-labelledby', labelledBy);
        } else {
            const field = select.name.split(/[\[\]]/).filter(Boolean).pop()?.replaceAll('_', ' ');
            trigger.setAttribute('aria-label', explicitLabel || field || 'Choose an option');
        }

        const list = document.createElement('div');
        list.id = `${id}_options`;
        list.className = 'select-picker-options';
        list.setAttribute('role', 'listbox');
        if (labelledBy) list.setAttribute('aria-labelledby', labelledBy);
        else list.setAttribute('aria-label', trigger.getAttribute('aria-label'));
        list.hidden = true;
        if (typeof list.showPopover === 'function') list.popover = 'manual';
        trigger.setAttribute('aria-controls', list.id);

        if (select.hasAttribute('data-supply-form-picker')) {
            trigger.classList.add('supply-form-trigger');
            list.classList.add('supply-form-options');
        }

        const error = document.createElement('div');
        error.id = `${id}_error`;
        error.className = 'select-picker-error';
        error.hidden = true;
        error.setAttribute('role', 'status');
        trigger.setAttribute('aria-describedby', [select.getAttribute('aria-describedby'), error.id].filter(Boolean).join(' '));

        attach();
        select.classList.add('select-picker-native');
        select.setAttribute('aria-hidden', 'true');
        select.tabIndex = -1;

        let rows = [];
        let active = -1;
        let prefix = '';
        let lastTyped = 0;
        const widget = { trigger, list, attach, close, position, refresh, destroy };
        widgets.set(select, widget);

        // Update the displayed choice when forms and modal scripts set the native value.
        const observedProperties = ['value', 'selectedIndex'].filter(property => !Object.hasOwn(select, property));
        for (const property of observedProperties) {
            const descriptor = Object.getOwnPropertyDescriptor(HTMLSelectElement.prototype, property);
            Object.defineProperty(select, property, {
                configurable: true,
                get: descriptor.get,
                set(value) {
                    descriptor.set.call(this, value);
                    refresh();
                },
            });
        }

        function attach() {
            const host = select.closest('dialog') || document.body;
            if (select.nextElementSibling !== trigger) select.after(trigger, error);
            if (list.parentElement !== host) {
                if (!list.hidden) close();
                host.append(list);
            }
        }

        function destroy() {
            close();
            listeners.abort();
            for (const property of observedProperties) delete select[property];
            select.classList.remove('select-picker-native');
            for (const [name, value] of [['tabindex', tabindex], ['aria-hidden', ariaHidden]]) {
                if (value === null) select.removeAttribute(name);
                else select.setAttribute(name, value);
            }
            trigger.remove();
            list.remove();
            error.remove();
            widgets.delete(select);
        }

        function sync() {
            const selected = select.selectedOptions[0];
            caption.textContent = selected?.label.trim() || 'Choose an option';
            trigger.dataset.placeholder = String(!selected || (selected.disabled && selected.value === ''));
            trigger.disabled = select.matches(':disabled');
            trigger.hidden = select.matches('[hidden], .hidden, .d-none') || select.style.display === 'none';
            trigger.setAttribute('aria-required', String(select.required));
            if (select.validity.valid || trigger.disabled) error.hidden = true;
            if (select.getAttribute('aria-invalid') === 'true' || !error.hidden) trigger.setAttribute('aria-invalid', 'true');
            else trigger.removeAttribute('aria-invalid');
            if (trigger.disabled || trigger.hidden) close();
        }

        function rebuild() {
            const options = document.createDocumentFragment();
            rows = [];

            function addOption(option, parent) {
                if (option.hidden) return;
                const row = document.createElement('div');
                row.id = `${id}_option_${option.index}`;
                row.className = 'select-picker-option';
                if (select.hasAttribute('data-supply-form-picker')) row.classList.add('supply-form-option');
                row.textContent = option.label.trim();
                row.dataset.optionIndex = option.index;
                row.setAttribute('role', 'option');
                row.setAttribute('aria-selected', String(option.selected));
                const disabled = option.disabled || !!option.closest('optgroup:disabled');
                if (disabled) row.setAttribute('aria-disabled', 'true');
                else rows.push({ option, row });
                parent.append(row);
            }

            for (const node of select.children) {
                if (node instanceof HTMLOptionElement) {
                    if (node.disabled && node.value === '') continue;
                    addOption(node, options);
                } else if (node instanceof HTMLOptGroupElement && !node.hidden) {
                    const group = document.createElement('div');
                    group.className = 'select-picker-group';
                    group.setAttribute('role', 'group');
                    group.setAttribute('aria-label', node.label);
                    const heading = document.createElement('div');
                    heading.className = 'select-picker-group-label';
                    heading.setAttribute('aria-hidden', 'true');
                    heading.textContent = node.label;
                    group.append(heading);
                    Array.from(node.children).forEach(option => addOption(option, group));
                    options.append(group);
                }
            }
            list.replaceChildren(options);
        }

        function close() {
            if (list.hidden) return;
            if (list.popover && list.matches(':popover-open')) list.hidePopover();
            list.hidden = true;
            trigger.setAttribute('aria-expanded', 'false');
            trigger.removeAttribute('aria-activedescendant');
            if (openWidget === widget) openWidget = null;
            active = -1;
            prefix = '';
        }

        function highlight(index, scroll = true) {
            if (!rows.length) return;
            rows[active]?.row.classList.remove('is-active');
            active = Math.max(0, Math.min(rows.length - 1, index));
            const row = rows[active].row;
            row.classList.add('is-active');
            trigger.setAttribute('aria-activedescendant', row.id);
            if (!scroll) return;
            const rowBounds = row.getBoundingClientRect();
            const listBounds = list.getBoundingClientRect();
            if (rowBounds.top < listBounds.top) list.scrollTop += rowBounds.top - listBounds.top;
            else if (rowBounds.bottom > listBounds.bottom) list.scrollTop += rowBounds.bottom - listBounds.bottom;
        }

        function position() {
            const bounds = trigger.getBoundingClientRect();
            const viewport = window.visualViewport;
            const left = viewport?.offsetLeft ?? 0;
            const top = viewport?.offsetTop ?? 0;
            const width = viewport?.width ?? document.documentElement.clientWidth;
            const height = viewport?.height ?? window.innerHeight;
            const bottom = top + height;
            if (!bounds.width || !bounds.height || bounds.bottom < top || bounds.top > bottom || trigger.closest('[inert]')) {
                close();
                return;
            }
            const menuWidth = Math.min(Math.max(bounds.width, 176), Math.max(0, width - 16));
            const below = bottom - bounds.bottom - 14;
            const above = bounds.top - top - 14;
            list.style.width = `${menuWidth}px`;
            list.style.left = `${Math.max(left + 8, Math.min(bounds.left, left + width - menuWidth - 8))}px`;
            const up = below < Math.min(260, list.scrollHeight + 2) && above > below;
            list.style.maxHeight = `${Math.max(0, Math.min(260, up ? above : below))}px`;
            list.style.top = `${up ? bounds.top - list.offsetHeight - 6 : bounds.bottom + 6}px`;
        }

        function open() {
            sync();
            if (trigger.disabled || trigger.hidden || !list.hidden) return;
            rebuild();
            if (!list.childElementCount) return;
            openWidget?.close();
            openWidget = widget;
            list.hidden = false;
            if (list.popover) list.showPopover();
            trigger.setAttribute('aria-expanded', 'true');
            position();
            highlight(rows.findIndex(({ option }) => option.selected));
        }

        function refresh() {
            sync();
            if (list.hidden) return;
            rebuild();
            position();
            highlight(rows.findIndex(({ option }) => option.selected));
        }

        function choose(index) {
            const choice = rows[index];
            if (!choice) return;
            const changed = select.selectedIndex !== choice.option.index;
            close();
            select.selectedIndex = choice.option.index;
            sync();
            trigger.focus({ preventScroll: true });
            if (changed) {
                select.dispatchEvent(new Event('input', { bubbles: true }));
                select.dispatchEvent(new Event('change', { bubbles: true }));
            }
        }

        trigger.addEventListener('click', () => list.hidden ? open() : close());
        trigger.addEventListener('focus', sync);
        trigger.addEventListener('keydown', event => {
            const key = event.key;
            if (key === 'Tab') {
                close();
            } else if (key === 'Escape' && !list.hidden) {
                event.preventDefault();
                event.stopPropagation();
                close();
            } else if (key === 'Enter' || key === ' ') {
                event.preventDefault();
                if (list.hidden) open();
                else choose(active);
            } else if (['ArrowDown', 'ArrowUp', 'Home', 'End', 'PageUp', 'PageDown'].includes(key)) {
                event.preventDefault();
                open();
                const shift = { ArrowDown: 1, ArrowUp: -1, PageUp: -5, PageDown: 5 };
                highlight(key === 'Home' ? 0 : key === 'End' ? rows.length - 1 : active + shift[key]);
            } else if (key.length === 1 && !event.ctrlKey && !event.metaKey && !event.altKey) {
                const text = key.toLocaleLowerCase();
                prefix = Date.now() - lastTyped > 700 || prefix === text ? text : prefix + text;
                lastTyped = Date.now();
                const typed = prefix;
                open();
                if (!rows.length) return;
                const start = typed.length > 1 ? Math.max(0, active) : active + 1;
                const options = [...rows.slice(start), ...rows.slice(0, start)];
                const match = options.find(({ option }) => option.label.trim().toLocaleLowerCase().startsWith(typed));
                if (match) {
                    event.preventDefault();
                    highlight(rows.indexOf(match));
                }
            }
        });

        function optionIndex(event) {
            const row = event.target.closest('[data-option-index]');
            return rows.findIndex(item => item.row === row);
        }

        list.addEventListener('mousedown', event => {
            if (event.target.closest('[data-option-index]')) event.preventDefault();
        });
        list.addEventListener('pointermove', event => {
            if (event.pointerType !== 'mouse') return;
            const index = optionIndex(event);
            if (index >= 0 && index !== active) highlight(index, false);
        });
        list.addEventListener('click', event => choose(optionIndex(event)));

        select.addEventListener('invalid', event => {
            if (trigger.hidden) return;
            event.preventDefault();
            trigger.setAttribute('aria-invalid', 'true');
            error.textContent = select.validationMessage;
            error.hidden = false;
            const firstInvalid = Array.from(select.form?.elements || [select])
                .find(field => field.willValidate && !field.validity.valid);
            if (firstInvalid === select) trigger.focus();
        }, { signal: listeners.signal });

        sync();
    }

    function scan(root) {
        if (root instanceof HTMLSelectElement && root.isConnected) initialize(root);
        root.querySelectorAll?.('select').forEach(initialize);
    }

    function start() {
        scan(document);
        new MutationObserver(records => {
            const refresh = new Set();
            let removed = false;
            for (const record of records) {
                const select = record.target.closest?.('select');
                if (select) {
                    if (record.type === 'attributes' && ['size', 'multiple', 'data-native-select', 'data-medical-autocomplete'].includes(record.attributeName)) initialize(select);
                    refresh.add(select);
                }
                if (record.type === 'attributes' && record.target instanceof HTMLFieldSetElement) {
                    record.target.querySelectorAll('select').forEach(select => refresh.add(select));
                }
                record.addedNodes.forEach(node => {
                    if (node.isConnected) scan(node);
                });
                if (record.removedNodes.length) removed = true;
            }
            if (removed) {
                widgets.forEach((widget, select) => {
                    if (select.isConnected) return;
                    widget.destroy();
                });
            }
            refresh.forEach(select => widgets.get(select)?.refresh());
        }).observe(document.body, {
            subtree: true,
            childList: true,
            characterData: true,
            attributes: true,
            attributeFilter: ['aria-invalid', 'class', 'disabled', 'hidden', 'label', 'multiple', 'required', 'selected', 'size', 'style', 'data-medical-autocomplete', 'data-native-select']
        });

        function closeOutside(event) {
            if (openWidget && !openWidget.trigger.contains(event.target) && !openWidget.list.contains(event.target)) {
                openWidget.close();
            }
        }
        document.addEventListener('pointerdown', closeOutside);
        document.addEventListener('focusin', closeOutside);
        function updatePosition(event) {
            if (!openWidget || positionFrame || openWidget.list.contains(event.target instanceof Node ? event.target : null)) return;
            positionFrame = requestAnimationFrame(() => {
                positionFrame = 0;
                openWidget?.position();
            });
        }
        document.addEventListener('scroll', updatePosition, true);
        document.addEventListener('close', event => {
            if (openWidget && event.target.matches?.('dialog') && event.target.contains(openWidget.trigger)) openWidget.close();
        }, true);
        window.addEventListener('resize', updatePosition);
        window.visualViewport?.addEventListener('resize', updatePosition);
        window.visualViewport?.addEventListener('scroll', updatePosition);
        document.addEventListener('change', event => {
            if (event.target instanceof HTMLSelectElement) queueMicrotask(() => widgets.get(event.target)?.refresh());
        });
        document.addEventListener('reset', () => setTimeout(() => widgets.forEach(widget => widget.refresh()), 0));
        window.addEventListener('pageshow', () => widgets.forEach(widget => widget.refresh()));
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start, { once: true });
    else start();
})();
