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
                const url = new URL(form.action || window.location.href, window.location.href);
                const params = new URLSearchParams(new FormData(form));
                url.search = params.toString();

                try {
                    const response = await fetch(url.toString(), {
                        headers: { 'X-Requested-With': 'XMLHttpRequest' },
                    });

                    if (!response.ok) throw new Error('search failed');

                    const html = await response.text();
                    const doc = new DOMParser().parseFromString(html, 'text/html');
                    const newMain = doc.querySelector('main');
                    const oldMain = document.querySelector('main');

                    if (!newMain || !oldMain) throw new Error('missing main');

                    oldMain.replaceWith(newMain);

                    doc.querySelectorAll('script').forEach((script, index) => {
                        if (script.src) return;

                        try {
                            const replacement = document.createElement('script');
                            replacement.textContent = '(function () {\n' + (script.textContent || '') + '\n})();';
                            document.body.appendChild(replacement);
                        } catch (scriptError) {
                            console.warn('Live search could not execute script ' + index, scriptError, (script.textContent || '').slice(0, 160));
                        }
                    });

                    document.dispatchEvent(new Event('DOMContentLoaded'));
                    if (typeof window.initOdooSearch === 'function') window.initOdooSearch();
                    history.replaceState({}, '', url);

                    const newInput = searchId ? document.getElementById(searchId) : document.querySelector('[data-search-input]');
                    if (newInput) {
                        newInput.focus();
                        const length = newInput.value.length;
                        try {
                            newInput.setSelectionRange(length, length);
                        } catch (error) {
                            // Some input types do not support selection ranges.
                        }
                    }
                } catch (error) {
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
