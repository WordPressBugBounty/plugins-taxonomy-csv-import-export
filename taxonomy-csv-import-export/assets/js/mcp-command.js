/* MCP Abilities: AI Command screen. */
(() => {
    const form = document.querySelector('[data-mcp-command]');
    const config = window.taxocsieMcpCommand;
    if (!form || !config) return;

    const i18n = config.i18n || {};
    const target = form.querySelector('[data-mcp-target]');
    const allow = form.querySelector('[data-mcp-allow]');
    const allowWrap = form.querySelector('[data-mcp-allow-wrap]');
    const text = form.querySelector('[data-mcp-text]');
    const run = form.querySelector('[data-mcp-run]');
    const chips = form.querySelector('[data-mcp-abilities]');
    const result = document.querySelector('[data-mcp-result]');
    const reply = document.querySelector('[data-mcp-reply]');
    const stepsBox = document.querySelector('[data-mcp-steps]');

    const el = (tag, className, content) => {
        const node = document.createElement(tag);
        if (className) node.className = className;
        if (content !== undefined) node.textContent = content;
        return node;
    };

    // Show which abilities the chosen item has, and only offer "Allow changes" when it has write abilities.
    const syncTarget = () => {
        const option = target.selectedOptions[0];
        if (!option) return;
        let abilities = { read: [], write: [] };
        try {
            abilities = JSON.parse(option.dataset.abilities || '{}');
        } catch (e) {
            // Keep the empty lists.
        }
        const hasWrite = (abilities.write || []).length > 0;
        allowWrap.hidden = !hasWrite;
        if (!hasWrite) allow.checked = false;
        chips.replaceChildren();
        const list = allow.checked ? [...(abilities.read || []), ...(abilities.write || [])] : abilities.read || [];
        list.forEach((label) => chips.append(el('span', 'taxocsie-mcp__badge is-on', label)));
        const kind = option.value.split(':')[0];
        form.querySelectorAll('[data-example-kind]').forEach((button) => {
            button.hidden = button.dataset.exampleKind !== kind;
        });
    };

    target.addEventListener('change', syncTarget);
    allow.addEventListener('change', syncTarget);
    syncTarget();

    form.querySelectorAll('[data-example-kind]').forEach((button) => {
        button.addEventListener('click', () => {
            text.value = button.textContent.trim();
            text.focus();
        });
    });

    const showSteps = (steps) => {
        stepsBox.replaceChildren();
        stepsBox.append(el('h3', '', i18n.steps));
        if (!steps.length) {
            stepsBox.append(el('p', 'taxocsie-mcp__muted', i18n.noSteps));
            return;
        }
        const list = el('ol', 'taxocsie-mcp-command__step-list');
        steps.forEach((step) => {
            const item = el('li', step.ok ? 'is-ok' : 'is-error');
            const details = el('details');
            const summary = el('summary');
            summary.append(el('span', `taxocsie-mcp__badge ${step.ok ? 'is-on' : 'is-off'}`, step.ok ? i18n.ok : i18n.error));
            summary.append(document.createTextNode(` ${step.label} `));
            summary.append(el('code', '', step.ability));
            details.append(summary);
            details.append(el('strong', '', i18n.input));
            details.append(el('pre', '', step.input));
            details.append(el('strong', '', i18n.result));
            details.append(el('pre', '', step.output));
            item.append(details);
            list.append(item);
        });
        stepsBox.append(list);
    };

    const showMessage = (message, isError) => {
        result.hidden = false;
        reply.replaceChildren();
        // Plain text only: the reply comes from the AI, never insert it as HTML.
        message.split(/\n{2,}/).forEach((paragraph) => {
            reply.append(el('p', isError ? 'taxocsie-mcp-command__error' : '', paragraph));
        });
    };

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const command = text.value.trim();
        if (!command) {
            showMessage(i18n.empty, true);
            stepsBox.replaceChildren();
            text.focus();
            return;
        }
        if (allow.checked && !window.confirm(i18n.confirmEdit)) return;

        const body = new FormData();
        body.append('action', config.action);
        body.append('nonce', config.nonce);
        body.append('target', target.value);
        body.append('command', command);
        if (allow.checked) body.append('allow_changes', '1');

        run.disabled = true;
        run.textContent = i18n.running;
        form.setAttribute('aria-busy', 'true');
        try {
            const response = await fetch(config.ajaxUrl, { method: 'POST', credentials: 'same-origin', body });
            let json = null;
            try {
                json = await response.json();
            } catch (e) {
                json = null;
            }
            if (!json || !json.success) {
                showMessage((json && json.data && json.data.message) || i18n.failed, true);
                stepsBox.replaceChildren();
                return;
            }
            showMessage(json.data.reply || '', !!json.data.stopped);
            showSteps(json.data.steps || []);
        } catch (e) {
            showMessage(i18n.network, true);
            stepsBox.replaceChildren();
        } finally {
            run.disabled = false;
            run.textContent = i18n.run;
            form.removeAttribute('aria-busy');
        }
    });
})();
