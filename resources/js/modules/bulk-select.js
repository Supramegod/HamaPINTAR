/**
 * Pilih banyak baris sekaligus (tabel /deteksi dan halaman sampah).
 * Checkbox baris berada di luar form dan terhubung lewat atribut form="…".
 * Tombol [data-bulk-submit] boleh lebih dari satu; teks konfirmasinya diambil dari
 * data-confirm-template (":count" diganti jumlah terpilih) dan dibaca initConfirmations.
 */
export function initBulkSelect() {
    const form = document.querySelector('form[data-bulk-form]');
    if (!form) return;

    const items = () => [...document.querySelectorAll(`[data-bulk-item][form="${form.id}"]`)];
    const selectAll = document.querySelector('[data-bulk-all]');
    const submits = [...form.querySelectorAll('[data-bulk-submit]')];
    const counter = form.querySelector('[data-bulk-count]');

    const refresh = () => {
        const all = items();
        const checked = all.filter((item) => item.checked).length;

        if (counter) counter.textContent = checked;
        submits.forEach((button) => {
            button.disabled = checked === 0;
            const template = button.dataset.confirmTemplate;
            if (template) button.dataset.confirm = template.replace(':count', checked);
        });
        if (selectAll) {
            selectAll.checked = all.length > 0 && checked === all.length;
            selectAll.indeterminate = checked > 0 && checked < all.length;
        }
    };

    selectAll?.addEventListener('change', () => {
        items().forEach((item) => (item.checked = selectAll.checked));
        refresh();
    });
    items().forEach((item) => item.addEventListener('change', refresh));

    refresh();
}
