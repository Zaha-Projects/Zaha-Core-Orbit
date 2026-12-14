/*
 * Shared organization picker (bazaar planning and execution):
 * <div class="organization-picker" data-search-url data-create-url>
 *   <input type="hidden" data-organization-id> <input class="organization-search">
 *   <button class="organization-add"> <div class="organization-results"> <div class="organization-details">
 * Fires a bubbling "change" event on the hidden input after a selection.
 */
(function () {
    let searchTimer;
    const select = (picker, item, details) => {
        const input = picker.querySelector('[data-organization-id]');
        input.value = item.id;
        picker.querySelector('.organization-search').value = item.name;
        picker.querySelector('.organization-details').textContent = details || 'لا توجد تفاصيل محفوظة';
        picker.querySelector('.organization-results').innerHTML = '';
        input.dispatchEvent(new Event('change', {bubbles: true}));
    };
    const escape = value => String(value ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));

    document.addEventListener('input', event => {
        if (!event.target.matches('.organization-picker .organization-search')) return;
        const picker = event.target.closest('.organization-picker');
        clearTimeout(searchTimer);
        searchTimer = setTimeout(async () => {
            const response = await fetch(`${picker.dataset.searchUrl}?q=${encodeURIComponent(event.target.value)}`, {headers: {Accept: 'application/json'}, credentials: 'same-origin'});
            const body = await response.json();
            picker.querySelector('.organization-results').innerHTML = (body.data || []).map(item => `<button type="button" class="list-group-item list-group-item-action organization-result" data-item='${JSON.stringify(item).replaceAll("'", '&#39;')}'>${escape(item.name)}<small class="d-block">${escape(item.contact_name)} ${escape(item.contact_phone)}</small></button>`).join('');
        }, 250);
    });

    document.addEventListener('click', async event => {
        const result = event.target.closest('.organization-picker .organization-result');
        if (result) {
            const item = JSON.parse(result.dataset.item);
            select(result.closest('.organization-picker'), item, [item.contact_name, item.contact_phone, item.location_name, item.address].filter(Boolean).join(' · '));
            return;
        }
        const add = event.target.closest('.organization-picker .organization-add');
        if (!add) return;
        const picker = add.closest('.organization-picker');
        const name = window.prompt('اسم المؤسسة / الجمعية');
        if (!name) return;
        const contactPhone = window.prompt('رقم التواصل (مطلوب)');
        if (!contactPhone) return;
        const response = await fetch(picker.dataset.createUrl, {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || ''}, body: JSON.stringify({name, contact_phone: contactPhone})});
        const body = await response.json();
        if (!response.ok) { window.alert(body.message || 'تعذر إضافة الجهة.'); return; }
        select(picker, body.data, [body.data.contact_name, body.data.contact_phone].filter(Boolean).join(' · '));
    });
})();
