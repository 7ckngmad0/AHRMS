// Offender list with live search using fetch().
const searchInput = document.getElementById('offenderSearch');
const offenderRows = document.getElementById('offenderRows');
const offenderCount = document.getElementById('offenderCount');

async function loadOffenders() {
    const q = searchInput.value.trim();
    try {
        const data = await getJSON('api/offenders.php?q=' + encodeURIComponent(q));
        offenderRows.innerHTML = '';

        if (data.offenders.length === 0) {
            const tr = el('tr');
            const td = el('td', 'text-center text-muted py-4', 'No matching profile.');
            td.colSpan = 6;
            tr.appendChild(td);
            offenderRows.appendChild(tr);
        }

        for (const o of data.offenders) {
            const tr = el('tr');
            const nameCell = el('td');
            const link = el('a', 'fw-semibold', o.last_name + ', ' + o.first_name + (o.middle_name ? ' ' + o.middle_name : ''));
            link.href = 'offender_view.php?id=' + o.offender_id;
            nameCell.appendChild(link);
            tr.appendChild(nameCell);
            tr.appendChild(el('td', '', o.alias || '-'));
            tr.appendChild(el('td', '', o.birth_date || '-'));
            tr.appendChild(el('td', '', o.sex || '-'));

            const countCell = el('td', '', o.incident_count);
            if (o.incident_count >= 2) {
                countCell.appendChild(el('span', 'badge text-bg-warning border ms-2', 'Repeat'));
            }
            tr.appendChild(countCell);
            tr.appendChild(el('td', '', o.open_disputes > 0 ? o.open_disputes : '-'));
            offenderRows.appendChild(tr);
        }
        offenderCount.textContent = data.offenders.length + ' profile(s)';
    } catch (err) {
        offenderRows.innerHTML = '';
        const tr = el('tr');
        const td = el('td', 'text-center text-danger py-4', err.message);
        td.colSpan = 6;
        tr.appendChild(td);
        offenderRows.appendChild(tr);
    }
}

searchInput.addEventListener('input', debounce(loadOffenders, 300));
loadOffenders();
