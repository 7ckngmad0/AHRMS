// Incidents page: loads the table with fetch() and redraws it when a filter changes.
const filterForm = document.getElementById('filterForm');
const rowsBody = document.getElementById('incidentRows');
const resultCount = document.getElementById('resultCount');

function renderRows(incidents) {
    rowsBody.innerHTML = '';

    if (incidents.length === 0) {
        const tr = el('tr');
        const td = el('td', 'text-center text-muted py-4', 'No incidents match these filters.');
        td.colSpan = 8;
        tr.appendChild(td);
        rowsBody.appendChild(tr);
        return;
    }

    for (const inc of incidents) {
        const tr = el('tr');

        const link = el('a', 'fw-semibold', inc.incident_no);
        link.href = 'incident_view.php?id=' + encodeURIComponent(inc.incident_id);
        const first = el('td');
        first.appendChild(link);
        tr.appendChild(first);

        tr.appendChild(el('td', '', inc.incident_date));
        tr.appendChild(el('td', '', inc.offense_name));

        const sevCell = el('td');
        sevCell.appendChild(el('span', 'sev sev-' + inc.severity_level, inc.severity_level));
        tr.appendChild(sevCell);

        tr.appendChild(el('td', '', inc.location));
        tr.appendChild(el('td', 'small', inc.reporter_org));

        // Verified/closed records should always have evidence, so flag them in words.
        const needsEvidence = inc.evidence_count === 0 && (inc.status === 'VERIFIED' || inc.status === 'CLOSED');
        tr.appendChild(el('td', needsEvidence ? 'text-danger small' : 'small',
            needsEvidence ? 'None (missing)' : inc.evidence_count + ' file(s)'));

        const statusCell = el('td');
        statusCell.appendChild(statusBadge(inc.status));
        tr.appendChild(statusCell);

        rowsBody.appendChild(tr);
    }
}

async function loadIncidents() {
    const params = new URLSearchParams(new FormData(filterForm));
    try {
        const data = await getJSON('api/incidents.php?' + params.toString());
        renderRows(data.incidents);
        resultCount.textContent = data.incidents.length + ' incident(s) found' +
            (data.incidents.length >= data.limit ? ' (showing the first ' + data.limit + ')' : '');
    } catch (err) {
        rowsBody.innerHTML = '';
        const tr = el('tr');
        const td = el('td', 'text-center text-danger py-4', err.message);
        td.colSpan = 8;
        tr.appendChild(td);
        rowsBody.appendChild(tr);
    }
}

filterForm.addEventListener('input', debounce(loadIncidents, 300));
filterForm.addEventListener('change', loadIncidents);
filterForm.addEventListener('submit', function (event) {
    event.preventDefault();
    loadIncidents();
});
filterForm.addEventListener('reset', function () {
    // The reset event fires before the fields are cleared, so wait a moment.
    setTimeout(loadIncidents, 0);
});

loadIncidents();
