// Shared JavaScript helpers used by several pages.

// CSRF token printed by PHP in the <meta> tag of every page.
function getCsrfToken() {
    const meta = document.querySelector('meta[name="csrf-token"]');
    return meta ? meta.content : '';
}

// GET request that returns parsed JSON.
async function getJSON(url) {
    const response = await fetch(url, { headers: { 'Accept': 'application/json' } });
    const data = await response.json();
    if (!response.ok || data.ok === false) {
        throw new Error(data.error || 'Request failed.');
    }
    return data;
}

// POST request. `fields` is a plain object, sent as form data.
async function postForm(url, fields) {
    const body = new FormData();
    for (const key in fields) {
        body.append(key, fields[key]);
    }
    const response = await fetch(url, {
        method: 'POST',
        headers: { 'X-CSRF-Token': getCsrfToken(), 'Accept': 'application/json' },
        body: body
    });
    const data = await response.json();
    if (!response.ok || data.ok === false) {
        throw new Error(data.error || 'Request failed.');
    }
    return data;
}

// Create an element with optional class and text. Using textContent (not
// innerHTML) means data from the database is never treated as HTML.
function el(tag, className, text) {
    const node = document.createElement(tag);
    if (className) node.className = className;
    if (text !== undefined && text !== null) node.textContent = text;
    return node;
}

// Same colours as status_badge() in includes/functions.php
const STATUS_COLORS = {
    REPORTED: 'secondary', UNDER_INVESTIGATION: 'warning', VERIFIED: 'success',
    DISMISSED: 'light', CLOSED: 'dark'
};

function statusLabel(status) {
    return status.toLowerCase().replace(/_/g, ' ').replace(/\b\w/g, c => c.toUpperCase());
}

function statusBadge(status) {
    return el('span', 'badge border text-bg-' + (STATUS_COLORS[status] || 'secondary'), statusLabel(status));
}

// Show a Bootstrap alert at the top of a container.
function showMessage(container, type, text) {
    const alert = el('div', 'alert alert-' + type + ' alert-dismissible fade show', text);
    alert.setAttribute('role', 'alert');
    const close = el('button', 'btn-close');
    close.type = 'button';
    close.setAttribute('data-bs-dismiss', 'alert');
    close.setAttribute('aria-label', 'Close');
    alert.appendChild(close);
    container.prepend(alert);
}

// Wait until the user stops typing before running `fn`.
function debounce(fn, delay) {
    let timer;
    return function (...args) {
        clearTimeout(timer);
        timer = setTimeout(() => fn.apply(this, args), delay);
    };
}

// Forms with data-confirm="..." ask before submitting (used for deletes).
document.addEventListener('submit', function (event) {
    const message = event.target.getAttribute('data-confirm');
    if (message && !window.confirm(message)) {
        event.preventDefault();
    }
});
