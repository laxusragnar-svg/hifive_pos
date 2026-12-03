import './bootstrap';

import Swal from 'sweetalert2';
import QRCode from 'qrcode';
import Chart from 'chart.js/auto';

const _swalFire = Swal.fire.bind(Swal);
Swal.fire = (options = {}) => {
    const wantsDialog = options.toast === false || options.showCancelButton || options.showDenyButton || options.input;
    const isComplex = !wantsDialog && options.html && (options.confirmButtonText || options.showConfirmButton === true);
    const dialog = wantsDialog || isComplex;
    const base = dialog ? {
        position: 'center',
        showConfirmButton: options.showConfirmButton ?? true,
        showClass: { popup: 'swal2-show' },
        hideClass: { popup: 'swal2-hide' },
    } : {
        toast: true,
        position: 'top-end',
        showConfirmButton: false,
        timer: options.timer ?? (options.icon === 'error' ? 3600 : 2600),
        timerProgressBar: true,
        showClass: { popup: 'swal2-show swal2-toast-pop' },
        hideClass: { popup: 'swal2-hide swal2-toast-pop-hide' },
        didOpen: (toast) => {
            toast.addEventListener('mouseenter', Swal.stopTimer);
            toast.addEventListener('mouseleave', Swal.resumeTimer);
            options.didOpen?.(toast);
        },
    };
    return _swalFire({ ...base, ...options, ...(dialog ? {} : { showConfirmButton: false }) });
};

window.Swal = Swal;
window.QRCode = QRCode;
window.Chart = Chart;
document.dispatchEvent(new Event('chartjs:ready'));

window.swalToast = Swal.mixin({
    toast: true,
    position: 'top-end',
    showConfirmButton: false,
    timer: 2600,
    timerProgressBar: true,
    showClass: { popup: 'swal2-show swal2-toast-pop' },
    hideClass: { popup: 'swal2-hide swal2-toast-pop-hide' },
    didOpen: (toast) => {
        toast.addEventListener('mouseenter', Swal.stopTimer);
        toast.addEventListener('mouseleave', Swal.resumeTimer);
    },
});

window.swalTopRight = (options = {}) => Swal.fire({
    toast: true,
    position: 'top-end',
    showConfirmButton: false,
    timer: options.icon === 'error' ? 3600 : 2600,
    timerProgressBar: true,
    showClass: { popup: 'swal2-show swal2-toast-pop' },
    hideClass: { popup: 'swal2-hide swal2-toast-pop-hide' },
    didOpen: (toast) => {
        toast.addEventListener('mouseenter', Swal.stopTimer);
        toast.addEventListener('mouseleave', Swal.resumeTimer);
    },
    ...options,
});

let liveSearchToken = 0;
let liveSearchController = null;

function runPageScripts(doc) {
    const scripts = [
        ...doc.querySelectorAll('main script'),
        ...doc.querySelectorAll('#page-scripts script'),
    ].filter((script) => !script.src && (script.textContent || '').trim() !== '');

    if (!scripts.length) return;

    const pending = [];
    const documentAdd = document.addEventListener;
    const windowAdd = window.addEventListener;

    const capture = (target, add) => function (type, listener, options) {
        if (type === 'DOMContentLoaded' && typeof listener === 'function') {
            pending.push({ target, listener });
            return;
        }

        return add.call(this, type, listener, options);
    };

    document.addEventListener = capture(document, documentAdd);
    window.addEventListener = capture(window, windowAdd);

    try {
        scripts.forEach((script) => {
            const replacement = document.createElement('script');
            replacement.textContent = '(function () {\n' + (script.textContent || '') + '\n})();';
            document.body.appendChild(replacement);
            replacement.remove();
        });
    } catch (error) {
        console.warn('Could not run page scripts', error);
    } finally {
        document.addEventListener = documentAdd;
        window.addEventListener = windowAdd;
    }

    pending.forEach(({ target, listener }) => {
        try {
            listener.call(target, new Event('DOMContentLoaded'));
        } catch (error) {
            console.warn('Page script init failed', error);
        }
    });
}

let paginationToken = 0;
let paginationController = null;
let ajaxPaginationBound = false;

function isPaginationLink(link) {
    if (!link || !link.matches('.pagination-nav a[href]')) return false;
    if (link.closest('#posPagination')) return false;
    if (link.closest('[data-no-ajax-pagination]')) return false;
    if (link.target && link.target !== '_self') return false;
    if (link.hasAttribute('download')) return false;

    const url = new URL(link.href, window.location.href);

    return url.origin === window.location.origin && (url.protocol === 'http:' || url.protocol === 'https:');
}

async function loadPageIntoMain(url, options = {}) {
    const { push = true, source = null } = options;
    const token = ++paginationToken;

    if (paginationController) paginationController.abort();

    const controller = new AbortController();
    paginationController = controller;

    const currentMain = document.querySelector('main');
    if (currentMain) currentMain.classList.add('is-loading');
    if (source) source.classList.add('is-loading');

    try {
        const response = await fetch(url.toString(), {
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'text/html' },
            signal: controller.signal,
            credentials: 'same-origin',
        });

        if (!response.ok) throw new Error('Pagination failed');
        if (token !== paginationToken) return;

        const html = await response.text();
        const doc = new DOMParser().parseFromString(html, 'text/html');
        const newMain = doc.querySelector('main');
        const oldMain = document.querySelector('main');

        if (!newMain || !oldMain) throw new Error('Missing main content');

        oldMain.replaceWith(newMain);
        runPageScripts(doc);

        if (typeof window.initOdooSearch === 'function') window.initOdooSearch();
        if (doc.title && doc.title !== document.title) document.title = doc.title;

        if (push) {
            history.pushState({}, '', url.toString());
        } else {
            history.replaceState({}, '', url.toString());
        }

        const top = newMain.getBoundingClientRect().top + window.scrollY - 90;
        if (window.scrollY > top) {
            window.scrollTo({ top: Math.max(top, 0), behavior: 'smooth' });
        }
    } catch (error) {
        if (error.name === 'AbortError' || token !== paginationToken) return;

        window.location.href = url.toString();
    } finally {
        if (token === paginationToken) {
            document.querySelector('main')?.classList.remove('is-loading');
            if (source) source.classList.remove('is-loading');
        }
    }
}

function initAjaxPagination() {
    if (ajaxPaginationBound) return;
    ajaxPaginationBound = true;

    document.addEventListener('click', (event) => {
        if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;

        const link = event.target.closest('.pagination-nav a[href]');
        if (!isPaginationLink(link)) return;

        event.preventDefault();
        loadPageIntoMain(new URL(link.href, window.location.href), { source: link });
    });

    window.addEventListener('popstate', () => {
        loadPageIntoMain(new URL(window.location.href), { push: false });
    });
}

initAjaxPagination();

function initOdooSearch() {
    const escapeHtml = (value) => String(value).replace(/[&<>"']/g, (char) => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;',
    })[char]);

    document.querySelectorAll('[data-odoo-search]').forEach((wrapper) => {
        const input = wrapper.querySelector('[data-search-input]');
        const trigger = wrapper.querySelector('[data-search-open]');
        const clear = wrapper.querySelector('[data-search-clear]');
        const chips = wrapper.querySelector('[data-search-chips]');
        const hidden = wrapper.querySelector('[data-search-value]');
        const form = wrapper.closest('form');
        const liveSearch = form?.hasAttribute('data-live-search') ?? false;
        const tagsEnabled = wrapper.dataset.searchTags === '1';
        let liveTimer = null;
        let liveSyncing = false;
        let tags = tagsEnabled
            ? String(hidden?.value ?? input.value).trim().split(/\s+/).filter(Boolean)
            : [];

        if (tagsEnabled) {
            input.value = '';
            if (hidden) hidden.value = tags.join(' ');
        }

        function submitForm() {
            if (!form || wrapper.dataset.searchSubmitOnClear !== '1') return;
            if (typeof form.requestSubmit === 'function') {
                form.requestSubmit();
            } else {
                form.submit();
            }
        }

        function scheduleLiveSearch() {
            if (!liveSearch || !form || liveSyncing) return;

            clearTimeout(liveTimer);
            liveTimer = setTimeout(async () => {
                const words = input.value.trim().split(/\s+/).filter(Boolean);

                if (tagsEnabled && hidden) {
                    hidden.value = [...tags, ...words].join(' ');
                }

                const searchId = input.id;
                const requestQuery = input.value;
                const url = new URL(form.action || window.location.href, window.location.href);
                const params = new URLSearchParams(new FormData(form));
                url.search = params.toString();

                const token = ++liveSearchToken;
                if (liveSearchController) liveSearchController.abort();
                const controller = new AbortController();
                liveSearchController = controller;

                try {
                    const response = await fetch(url.toString(), {
                        headers: { 'X-Requested-With': 'XMLHttpRequest' },
                        signal: controller.signal,
                    });

                    if (!response.ok) throw new Error('search failed');
                    if (token !== liveSearchToken) return;

                    const html = await response.text();
                    const doc = new DOMParser().parseFromString(html, 'text/html');
                    const newMain = doc.querySelector('main');
                    const oldMain = document.querySelector('main');

                    if (!newMain || !oldMain) throw new Error('missing main');

                    const currentInput = searchId ? document.getElementById(searchId) : document.querySelector('[data-search-input]');

                    // If the user kept typing while this request was in flight, drop
                    // the stale response and let the newer debounced search win.
                    if (currentInput && currentInput.value !== requestQuery) return;

                    // Keep exactly what the user typed (including trailing spaces)
                    // instead of the server-trimmed value, and restore the caret.
                    const typedValue = currentInput ? currentInput.value : requestQuery;
                    const caret = currentInput && typeof currentInput.selectionStart === 'number'
                        ? currentInput.selectionStart
                        : typedValue.length;

                    oldMain.replaceWith(newMain);

                    runPageScripts(doc);
                    if (typeof window.initOdooSearch === 'function') window.initOdooSearch();
                    if (doc.title && doc.title !== document.title) document.title = doc.title;
                    history.replaceState({}, '', url.toString());

                    const newInput = searchId ? document.getElementById(searchId) : document.querySelector('[data-search-input]');
                    if (newInput) {
                        newInput.value = typedValue;
                        newInput.focus();
                        const position = Math.min(caret, typedValue.length);
                        try {
                            newInput.setSelectionRange(position, position);
                        } catch (error) {
                            // Some input types do not support selection ranges.
                        }
                    }
                } catch (error) {
                    if (error.name === 'AbortError' || token !== liveSearchToken) return;

                    if (typeof form.requestSubmit === 'function') {
                        form.requestSubmit();
                    } else {
                        form.submit();
                    }
                }
            }, 220);
        }

        function renderChips() {
            if (!chips) return;
            chips.innerHTML = tags.map((tag, index) => `
                <span class="odoo-search-chip">
                    ${escapeHtml(tag)}
                    <button type="button" data-tag-remove="${index}" aria-label="Remove ${escapeHtml(tag)}">&times;</button>
                </span>
            `).join('');
            wrapper.classList.toggle('has-chips', tags.length > 0);
        }

        function commit() {
            if (tagsEnabled && hidden) {
                hidden.value = tags.join(' ');
            } else {
                input.value = tags.join(' ');
            }
            liveSyncing = true;
            input.dispatchEvent(new Event('input', { bubbles: true }));
            liveSyncing = false;
            renderChips();
            sync();
        }

        function sync() {
            const hasValue = input.value.trim() !== '' || tags.length > 0;
            const active = hasValue || document.activeElement === input;
            wrapper.classList.toggle('is-active', active);
            trigger.setAttribute('aria-expanded', active ? 'true' : 'false');
            clear.hidden = !hasValue;
        }

        function reset() {
            tags = [];
            input.value = '';
            if (hidden) hidden.value = '';
            liveSyncing = true;
            input.dispatchEvent(new Event('input', { bubbles: true }));
            input.dispatchEvent(new Event('change', { bubbles: true }));
            liveSyncing = false;
            renderChips();
            sync();
            input.focus();
            submitForm();
        }

        function addTags() {
            const words = input.value.trim().split(/\s+/).filter(Boolean);
            if (!words.length) return;
            tags = [...tags, ...words];
            input.value = '';
            commit();
            submitForm();
        }

        trigger.addEventListener('click', () => {
            wrapper.classList.add('is-active');
            input.focus();
        });

        clear.addEventListener('click', reset);
        input.addEventListener('focus', sync);
        input.addEventListener('input', () => {
            sync();
            scheduleLiveSearch();
        });
        input.addEventListener('blur', () => {
            if (tagsEnabled && input.value.trim() !== '') addTags();
            sync();
        });
        input.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') {
                reset();
                return;
            }

            if (!tagsEnabled) return;

            if (event.key === 'Enter' || event.key === ',') {
                event.preventDefault();
                addTags();
                return;
            }

            if (event.key === 'Backspace' && input.value === '' && tags.length) {
                event.preventDefault();
                tags.pop();
                commit();
                submitForm();
            }
        });

        if (chips) {
            chips.addEventListener('click', (event) => {
                const button = event.target.closest('[data-tag-remove]');
                if (!button) return;
                tags.splice(Number(button.dataset.tagRemove), 1);
                commit();
                submitForm();
                input.focus();
            });
        }

        renderChips();
        sync();
    });
}

window.initOdooSearch = initOdooSearch;

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initOdooSearch);
} else {
    initOdooSearch();
}
