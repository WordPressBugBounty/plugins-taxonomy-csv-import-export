// Help button: open the help panel and copy the site details. Nothing is sent from the site.
(() => {
    'use strict';

    const dialog = document.getElementById('taxocsie-support-dialog');
    const openers = Array.from(document.querySelectorAll('[data-support-open]'));
    if (!dialog || !openers.length) {
        return;
    }

    const labels = window.taxocsieSupport || {};
    const details = dialog.querySelector('[data-support-details]');
    const copyButton = dialog.querySelector('[data-support-copy]');
    let opener = null;

    // Without <dialog> support, send people to the contact page instead.
    if (typeof dialog.showModal !== 'function') {
        openers.forEach((button) => button.addEventListener('click', () => {
            if (labels.contactUrl) {
                window.open(labels.contactUrl, '_blank', 'noopener');
            }
        }));
        return;
    }

    const open = (event) => {
        opener = event.currentTarget;
        dialog.showModal();
    };

    const close = () => {
        dialog.close();
    };

    const copy = async () => {
        if (!details) {
            return;
        }
        try {
            await navigator.clipboard.writeText(details.value);
        } catch (e) {
            // Older browsers or non-secure pages: select the text and use the legacy command.
            details.focus();
            details.select();
            document.execCommand('copy');
        }
        copyButton.textContent = labels.copied || 'Copied';
        window.setTimeout(() => {
            copyButton.textContent = labels.copy || 'Copy details';
        }, 2000);
    };

    openers.forEach((button) => button.addEventListener('click', open));
    dialog.querySelectorAll('[data-support-close]').forEach((button) => button.addEventListener('click', close));
    if (copyButton) {
        copyButton.addEventListener('click', copy);
    }

    // Click on the backdrop closes the panel.
    dialog.addEventListener('click', (event) => {
        if (event.target === dialog) {
            close();
        }
    });

    dialog.addEventListener('close', () => {
        if (opener) {
            opener.focus();
        }
    });
})();
