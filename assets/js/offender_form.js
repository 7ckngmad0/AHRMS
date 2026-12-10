// Offender form: warn about possible duplicates as soon as first name,
// last name and birth date are filled in. The server checks again on save.
const offenderForm = document.getElementById('offenderForm');
const duplicateBox = document.getElementById('duplicateBox');

async function checkDuplicate() {
    const first = offenderForm.first_name.value.trim();
    const last = offenderForm.last_name.value.trim();
    const birth = offenderForm.birth_date.value;
    if (!first || !last || !birth) return;

    const params = new URLSearchParams({
        first_name: first, last_name: last, birth_date: birth, exclude: offenderForm.dataset.exclude
    });
    try {
        const data = await getJSON('api/check_duplicate.php?' + params.toString());
        // Keep the server-side warning (with its checkbox) if it is there.
        if (duplicateBox.querySelector('#confirm_new')) return;
        duplicateBox.innerHTML = '';
        if (data.matches.length === 0) return;

        const alert = el('div', 'alert alert-warning');
        alert.appendChild(el('strong', '', 'Possible duplicate: a profile with the same name and birth date already exists.'));
        const list = el('ul', 'mb-0');
        for (const m of data.matches) {
            const li = el('li');
            const link = el('a', '', m.first_name + ' ' + m.last_name);
            link.href = 'offender_view.php?id=' + m.offender_id;
            li.appendChild(link);
            li.appendChild(document.createTextNode(', born ' + m.birth_date + ', ' + m.linked_incidents + ' linked incident(s)'));
            list.appendChild(li);
        }
        alert.appendChild(list);
        duplicateBox.appendChild(alert);
    } catch (err) {
        // Not critical. The server runs the same check when saving.
    }
}

offenderForm.querySelectorAll('.js-dup').forEach(function (input) {
    input.addEventListener('change', checkDuplicate);
});
