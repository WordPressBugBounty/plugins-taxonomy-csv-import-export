(() => {
    const data = window.taxocsieSearch;
    const trigger = document.querySelector('[data-taxocsie-search-open]');
    if (!data || !trigger) {
        return;
    }
    const text = data.text || {};

    const el = (tag, className, content) => {
        const node = document.createElement(tag);
        if (className) node.className = className;
        if (content !== undefined) node.textContent = content;
        return node;
    };
    const icon = (name) => {
        const span = el('span', 'dashicons ' + name);
        span.setAttribute('aria-hidden', 'true');
        return span;
    };

    // Dialog. It lives in <body> so it sits above the WordPress admin menu and bar.
    const root = el('div', 'taxocsie-gs');
    root.hidden = true;
    const backdrop = el('div', 'taxocsie-gs__backdrop');
    const panel = el('div', 'taxocsie-gs__panel');
    panel.setAttribute('role', 'dialog');
    panel.setAttribute('aria-modal', 'true');
    panel.setAttribute('aria-label', text.title || 'Search');
    const field = el('div', 'taxocsie-gs__field');
    const input = el('input', 'taxocsie-gs__input');
    input.type = 'text';
    input.placeholder = text.placeholder || '';
    input.autocomplete = 'off';
    input.spellcheck = false;
    input.setAttribute('role', 'combobox');
    input.setAttribute('aria-expanded', 'true');
    input.setAttribute('aria-controls', 'taxocsie-gs-list');
    input.setAttribute('aria-autocomplete', 'list');
    input.setAttribute('aria-label', text.title || 'Search');
    const esc = el('kbd', 'taxocsie-gs__esc', 'Esc');
    field.append(icon('dashicons-search'), input, esc);
    const list = el('div', 'taxocsie-gs__results');
    list.id = 'taxocsie-gs-list';
    list.setAttribute('role', 'listbox');
    const foot = el('div', 'taxocsie-gs__foot', text.hint || '');
    panel.append(field, list, foot);
    root.append(backdrop, panel);
    document.body.appendChild(root);

    let rows = [];          // current option links, in display order
    let active = -1;
    let termState = { query: '', status: 'idle', terms: [] };
    let timer = null;
    let controller = null;
    let previousFocus = null;

    const score = (item, words) => {
        const title = item.title.toLowerCase();
        const hay = (item.title + ' ' + (item.desc || '') + ' ' + (item.keywords || '')).toLowerCase();
        let total = 0;
        for (const word of words) {
            if (!hay.includes(word)) return -1;
            total += title.startsWith(word) ? 4 : title.includes(word) ? 3 : 1;
        }
        return total;
    };

    const option = (item) => {
        const link = el('a', 'taxocsie-gs__item');
        link.href = item.url;
        link.setAttribute('role', 'option');
        link.id = 'taxocsie-gs-opt-' + rows.length;
        link.append(icon(item.icon || 'dashicons-admin-page'));
        const body = el('span', 'taxocsie-gs__item-text');
        body.append(el('strong', '', item.title));
        if (item.desc) body.append(el('small', '', item.desc));
        link.append(body);
        if (item.meta) link.append(el('span', 'taxocsie-gs__meta', item.meta));
        link.addEventListener('mousemove', () => setActive(rows.indexOf(link), false));
        rows.push(link);
        return link;
    };

    const section = (title) => {
        const wrap = el('div', 'taxocsie-gs__group');
        wrap.setAttribute('role', 'group');
        wrap.setAttribute('aria-label', title);
        wrap.append(el('div', 'taxocsie-gs__group-title', title));
        return wrap;
    };

    const note = (message, className) => el('div', 'taxocsie-gs__note' + (className ? ' ' + className : ''), message);

    function render() {
        rows = [];
        list.textContent = '';
        const query = input.value.trim().toLowerCase();
        const words = query.split(/\s+/).filter(Boolean);
        const groups = { pages: [], actions: [] };
        data.items.forEach((item) => {
            const s = words.length ? score(item, words) : (item.group === 'pages' ? 1 : -1);
            if (s >= 0 && groups[item.group]) groups[item.group].push({ item, s });
        });
        let shown = 0;
        [['pages', text.pages], ['actions', text.actions]].forEach(([key, title]) => {
            const found = groups[key].sort((a, b) => b.s - a.s).slice(0, words.length ? 6 : 8);
            if (!found.length) return;
            const wrap = section(title);
            found.forEach(({ item }) => wrap.append(option(item)));
            list.append(wrap);
            shown += found.length;
        });

        if (query.length >= data.minChars) {
            const wrap = section(text.terms);
            if (termState.query === query && termState.status === 'done') {
                termState.terms.forEach((term) => wrap.append(option({
                    title: term.name,
                    desc: term.taxonomy + ' · ' + term.slug,
                    url: term.url,
                    icon: 'dashicons-tag',
                    meta: (text.itemsCount || '%d').replace('%d', term.count),
                })));
                if (termState.terms.length) {
                    list.append(wrap);
                    shown += termState.terms.length;
                }
            } else if (termState.query === query && termState.status === 'error') {
                wrap.append(note(text.failed, 'is-error'));
                list.append(wrap);
            } else {
                wrap.append(note(text.searching));
                list.append(wrap);
            }
        }
        if (!shown && !(termState.status === 'loading' || termState.query !== query) && query) {
            list.append(note(text.noResults));
        } else if (!shown && !query) {
            list.append(note(text.noResults));
        }
        active = -1; // the rows are new elements, so the highlight must be applied again
        setActive(rows.length ? 0 : -1, false);
    }

    function setActive(index, scroll = true) {
        if (index === active && rows[index]) return;
        rows.forEach((row) => row.classList.remove('is-active'));
        active = index;
        if (rows[index]) {
            rows[index].classList.add('is-active');
            input.setAttribute('aria-activedescendant', rows[index].id);
            if (scroll) rows[index].scrollIntoView({ block: 'nearest' });
        } else {
            input.removeAttribute('aria-activedescendant');
        }
    }

    function fetchTerms() {
        const query = input.value.trim().toLowerCase();
        clearTimeout(timer);
        if (controller) controller.abort();
        if (query.length < data.minChars) {
            termState = { query: '', status: 'idle', terms: [] };
            return;
        }
        termState = { query, status: 'loading', terms: [] };
        timer = setTimeout(() => {
            controller = new AbortController();
            const body = new URLSearchParams({ action: data.action, nonce: data.nonce, q: input.value.trim() });
            fetch(data.ajaxUrl, { method: 'POST', body, credentials: 'same-origin', signal: controller.signal })
                .then((r) => r.json())
                .then((json) => {
                    if (input.value.trim().toLowerCase() !== query) return;
                    termState = json && json.success
                        ? { query, status: 'done', terms: json.data.terms || [] }
                        : { query, status: 'error', terms: [] };
                    const keep = rows[active] ? rows[active].getAttribute('href') : null;
                    render();
                    const again = rows.findIndex((row) => row.getAttribute('href') === keep);
                    if (again > 0) setActive(again, false);
                })
                .catch((error) => {
                    if (error && error.name === 'AbortError') return;
                    if (input.value.trim().toLowerCase() === query) {
                        termState = { query, status: 'error', terms: [] };
                        render();
                    }
                });
        }, 220);
    }

    function open() {
        if (!root.hidden) return;
        previousFocus = document.activeElement;
        root.hidden = false;
        document.body.classList.add('taxocsie-gs-open');
        input.value = '';
        termState = { query: '', status: 'idle', terms: [] };
        render();
        input.focus();
    }

    function close() {
        if (root.hidden) return;
        root.hidden = true;
        document.body.classList.remove('taxocsie-gs-open');
        clearTimeout(timer);
        if (controller) controller.abort();
        if (previousFocus && previousFocus.focus) previousFocus.focus();
    }

    trigger.addEventListener('click', open);
    backdrop.addEventListener('click', close);
    input.addEventListener('input', () => {
        fetchTerms();
        render();
    });
    list.addEventListener('click', (event) => {
        if (event.target.closest('a.taxocsie-gs__item')) close();
    });

    document.addEventListener('keydown', (event) => {
        if (root.hidden) {
            const target = event.target;
            const typing = target && (target.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(target.tagName));
            if (event.key === '/' && !typing && !event.ctrlKey && !event.metaKey && !event.altKey) {
                event.preventDefault();
                open();
            }
            return;
        }
        if (event.key === 'Escape') {
            event.preventDefault();
            event.stopPropagation();
            close();
        } else if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            if (rows.length) setActive((active + (event.key === 'ArrowDown' ? 1 : -1) + rows.length) % rows.length);
        } else if (event.key === 'Enter') {
            event.preventDefault();
            if (rows[active]) {
                const href = rows[active].href;
                close();
                window.location.assign(href);
            }
        } else if (event.key === 'Tab') {
            // Keep focus in the dialog.
            event.preventDefault();
            input.focus();
        }
    }, true);
})();
