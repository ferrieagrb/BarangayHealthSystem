(() => {
    function initialize() {
        document.querySelectorAll('[data-supply-form-picker]').forEach(select => {
            if (select.dataset.pickerReady) return;
            select.dataset.pickerReady = 'true';
            const label = document.querySelector(`label[for="${select.id}"]`);
            const trigger = document.createElement('button');
            trigger.type = 'button';
            trigger.className = 'supply-form-trigger';
            trigger.id = `${select.id}_trigger`;
            trigger.setAttribute('role', 'combobox');
            trigger.setAttribute('aria-haspopup', 'listbox');
            trigger.setAttribute('aria-expanded', 'false');
            trigger.setAttribute('aria-label', label?.textContent.trim() || 'Medicine form');
            const list = document.createElement('div');
            list.id = `${select.id}_options`;
            list.className = 'supply-form-options';
            list.setAttribute('role', 'listbox');
            list.setAttribute('aria-label', 'Medicine form');
            list.hidden = true;
            trigger.setAttribute('aria-controls', list.id);
            const options = Array.from(select.options).filter(option => !option.disabled);
            let active = 0;
            let prefix = '';
            let timer;
            const rows = options.map((option, index) => {
                const row = document.createElement('div');
                row.id = `${select.id}_option_${index}`;
                row.className = 'supply-form-option';
                row.setAttribute('role', 'option');
                row.textContent = option.textContent;
                row.addEventListener('pointermove', () => highlight(index, false));
                row.addEventListener('pointerdown', event => event.preventDefault());
                row.addEventListener('click', () => {
                    select.value = option.value;
                    select.dispatchEvent(new Event('change', { bubbles: true }));
                    close();
                    trigger.focus({ preventScroll: true });
                });
                list.appendChild(row);
                return row;
            });
            select.after(trigger);
            document.body.appendChild(list);
            select.hidden = true;
            if (label) label.htmlFor = trigger.id;

            function sync() {
                trigger.textContent = select.selectedOptions[0]?.textContent || 'Select form';
                trigger.disabled = select.disabled;
                rows.forEach((row, index) => row.setAttribute('aria-selected', String(options[index].selected)));
            }
            function close() {
                list.hidden = true;
                trigger.setAttribute('aria-expanded', 'false');
                trigger.removeAttribute('aria-activedescendant');
            }
            function highlight(index, scroll = true) {
                active = Math.max(0, Math.min(rows.length - 1, index));
                rows.forEach((row, i) => row.classList.toggle('is-active', i === active));
                const row = rows[active];
                if (!row) return;
                trigger.setAttribute('aria-activedescendant', row.id);
                if (scroll) {
                    if (row.offsetTop < list.scrollTop) list.scrollTop = row.offsetTop;
                    else if (row.offsetTop + row.offsetHeight > list.scrollTop + list.clientHeight) {
                        list.scrollTop = row.offsetTop + row.offsetHeight - list.clientHeight;
                    }
                }
            }
            function position() {
                const bounds = trigger.getBoundingClientRect();
                const viewport = window.visualViewport;
                const top = viewport?.offsetTop || 0;
                const bottom = top + (viewport?.height || window.innerHeight);
                const below = Math.max(0, bottom - bounds.bottom - 12);
                const above = Math.max(0, bounds.top - top - 12);
                const up = below < 260 && above > below;
                const height = Math.min(260, up ? above : below);
                list.style.width = `${Math.min(bounds.width, document.documentElement.clientWidth - 16)}px`;
                list.style.left = `${Math.max(8, Math.min(bounds.left, document.documentElement.clientWidth - list.offsetWidth - 8))}px`;
                list.style.maxHeight = `${height}px`;
                list.style.top = `${up ? bounds.top - list.offsetHeight - 6 : bounds.bottom + 6}px`;
            }
            function open(index = options.findIndex(option => option.selected)) {
                if (select.disabled || !rows.length) return;
                list.hidden = false;
                trigger.setAttribute('aria-expanded', 'true');
                position();
                highlight(index);
            }
            trigger.addEventListener('click', () => list.hidden ? open() : close());
            trigger.addEventListener('keydown', event => {
                if (event.key === 'Tab' || event.key === 'Escape') {
                    if (event.key === 'Escape' && !list.hidden) event.preventDefault();
                    close();
                    return;
                }
                if (['ArrowDown', 'ArrowUp', 'Home', 'End'].includes(event.key)) {
                    event.preventDefault();
                    if (list.hidden) open();
                    highlight(event.key === 'Home' ? 0 : event.key === 'End' ? rows.length - 1 : active + (event.key === 'ArrowDown' ? 1 : -1));
                } else if (event.key === 'Enter' || event.key === ' ') {
                    event.preventDefault();
                    if (list.hidden) open();
                    else rows[active]?.click();
                } else if (event.key.length === 1 && !event.ctrlKey && !event.metaKey && !event.altKey) {
                    prefix += event.key.toLowerCase();
                    clearTimeout(timer);
                    timer = setTimeout(() => { prefix = ''; }, 700);
                    const index = options.findIndex(option => option.textContent.toLowerCase().startsWith(prefix));
                    if (index >= 0) {
                        event.preventDefault();
                        if (list.hidden) open(index);
                        else highlight(index);
                    }
                }
            });
            document.addEventListener('pointerdown', event => {
                if (!trigger.contains(event.target) && !list.contains(event.target)) close();
            });
            document.addEventListener('scroll', event => {
                if (!list.hidden && !list.contains(event.target)) close();
            }, true);
            window.addEventListener('resize', close);
            select.addEventListener('change', sync);
            select.form?.addEventListener('reset', () => setTimeout(() => { sync(); close(); }, 0));
            sync();
        });
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initialize);
    else initialize();
})();
