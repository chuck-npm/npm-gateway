const modal = document.querySelector('#quick-info');
const search = modal.querySelector('input[type="search"]');
const groups = modal.querySelectorAll('[data-group]');
const feedback = modal.querySelector('.qi-feedback');
let confirmationTimer;

function filterDirectory() {
    const query = search.value.trim().toLowerCase();
    const digits = /^[\d\s()+.-]+$/.test(query) ? query.replace(/\D/g, '') : '';
    let matches = 0;
    for (const group of groups) {
        let count = 0;
        for (const record of group.querySelectorAll('[data-record]')) {
            const text = record.querySelector('[data-kind="all"], [data-kind="contact"]').dataset.copy.toLowerCase().replace(/\s+/g, ' ');
            const phoneMatch = digits && [...record.querySelectorAll('a[href^="tel:"]')]
                .some(link => link.getAttribute('href').replace(/\D/g, '').includes(digits));
            record.hidden = !(text.includes(query) || phoneMatch);
            if (!record.hidden) count++;
        }
        group.hidden = count === 0;
        matches += count;
    }
    modal.querySelector('.qi-empty').hidden = matches > 0;
}

search.addEventListener('input', filterDirectory);
modal.querySelector('.qi-clear').addEventListener('click', () => {
    search.value = '';
    filterDirectory();
    search.focus();
});
modal.addEventListener('shown.bs.modal', () => search.focus());
modal.addEventListener('hidden.bs.modal', () => {
    search.value = '';
    filterDirectory();
    feedback.textContent = '';
});

async function copyText(text) {
    if (navigator.clipboard?.writeText) return navigator.clipboard.writeText(text);

    // Local HTTP origins may lack the Clipboard API. Keep focus inside the modal.
    const field = document.createElement('textarea');
    const previous = document.activeElement;
    field.className = 'visually-hidden';
    field.value = text;
    modal.append(field);
    try {
        field.select();
        if (!document.execCommand('copy')) throw new Error('Copy unavailable');
    } finally {
        field.remove();
        previous?.focus({preventScroll:true});
    }
}

modal.addEventListener('click', async event => {
    const button = event.target.closest('.qi-copy');
    if (!button) return;
    try {
        await copyText(button.dataset.copy);
        feedback.textContent = button.dataset.kind === 'address' ? 'Address copied.'
            : button.dataset.kind === 'all' ? 'Community information copied.' : 'Contact copied.';
    } catch {
        feedback.textContent = 'Copy failed. Select text to copy.';
    }
    clearTimeout(confirmationTimer);
    confirmationTimer = setTimeout(() => { feedback.textContent = ''; }, 2200);
});
