// Incident page: status changes, animals, linking people. All requests use fetch().
const messages = document.getElementById('messages');

// --- Status buttons ---------------------------------------------------------
document.querySelectorAll('.js-status').forEach(function (button) {
    button.addEventListener('click', async function () {
        const label = button.textContent.trim();
        if (!confirm(label + '?')) return;

        button.disabled = true;
        try {
            await postForm('api/incident_status.php', {
                id: button.dataset.id,
                status: button.dataset.status
            });
            window.location.reload();
        } catch (err) {
            // For example the database trigger blocks VERIFIED when there is no evidence.
            showMessage(messages, 'danger', err.message);
            button.disabled = false;
            window.scrollTo(0, 0);
        }
    });
});

// --- Animals ----------------------------------------------------------------
const animalForm = document.getElementById('animalForm');
const animalRows = document.getElementById('animalRows');
const animalCount = document.getElementById('animalCount');

function addAnimalRow(animal) {
    const empty = animalRows.querySelector('.js-empty');
    if (empty) empty.remove();

    const tr = el('tr');
    tr.appendChild(el('td', '', animal.species));
    tr.appendChild(el('td', '', animal.name || '-'));
    tr.appendChild(el('td', '', animal.condition_outcome || '-'));
    const actions = el('td', 'text-end');
    const remove = el('button', 'btn btn-sm btn-outline-danger js-remove-animal', 'Remove');
    remove.type = 'button';
    remove.dataset.animalId = animal.incident_animal_id;
    actions.appendChild(remove);
    tr.appendChild(actions);
    animalRows.appendChild(tr);
    animalCount.textContent = animalRows.querySelectorAll('.js-remove-animal').length;
}

if (animalForm) {
    animalForm.addEventListener('submit', async function (event) {
        event.preventDefault();
        const species = animalForm.species;
        if (species.value.trim() === '') {
            species.classList.add('is-invalid');
            species.focus();
            return;
        }
        species.classList.remove('is-invalid');

        try {
            const data = await postForm('api/incident_animal.php', {
                action: 'add',
                incident_id: animalForm.dataset.incidentId,
                species: species.value,
                name: animalForm.name.value,
                condition_outcome: animalForm.condition_outcome.value
            });
            addAnimalRow(data.animal);
            animalForm.reset();
            species.focus();
        } catch (err) {
            showMessage(messages, 'danger', err.message);
        }
    });
}

// Remove buttons are matched with event delegation so new rows work too.
if (animalRows) {
    animalRows.addEventListener('click', async function (event) {
        const button = event.target.closest('.js-remove-animal');
        if (!button || !confirm('Remove this animal from the incident?')) return;
        try {
            await postForm('api/incident_animal.php', { action: 'delete', id: button.dataset.animalId });
            button.closest('tr').remove();
            animalCount.textContent = animalRows.querySelectorAll('.js-remove-animal').length;
        } catch (err) {
            showMessage(messages, 'danger', err.message);
        }
    });
}

// --- People involved --------------------------------------------------------
document.querySelectorAll('.js-outcome-form').forEach(function (form) {
    form.addEventListener('submit', async function (event) {
        event.preventDefault();
        const button = form.querySelector('button');
        try {
            await postForm('api/incident_offender.php', {
                action: 'update',
                id: form.dataset.linkId,
                outcome: form.outcome.value
            });
            button.textContent = 'Saved';
            setTimeout(() => { button.textContent = 'Save'; }, 1500);
        } catch (err) {
            showMessage(messages, 'danger', err.message);
        }
    });
});

document.querySelectorAll('.js-unlink').forEach(function (button) {
    button.addEventListener('click', async function () {
        if (!confirm('Remove ' + button.dataset.name + ' from this incident?')) return;
        try {
            await postForm('api/incident_offender.php', { action: 'delete', id: button.dataset.linkId });
            window.location.reload();
        } catch (err) {
            showMessage(messages, 'danger', err.message);
        }
    });
});

const personSearch = document.getElementById('personSearch');
const personResults = document.getElementById('personResults');

if (personSearch) {
    personSearch.addEventListener('input', debounce(async function () {
        const q = personSearch.value.trim();
        personResults.innerHTML = '';
        if (q.length < 2) return;

        try {
            const data = await getJSON('api/offenders.php?q=' + encodeURIComponent(q));
            if (data.offenders.length === 0) {
                personResults.appendChild(el('li', 'list-group-item text-muted small',
                    'No profile found. Use "Create a new profile instead".'));
                return;
            }
            for (const o of data.offenders.slice(0, 8)) {
                const li = el('li', 'list-group-item d-flex justify-content-between align-items-center gap-2');
                let text = o.first_name + ' ' + o.last_name;
                if (o.alias) text += ' "' + o.alias + '"';
                const info = el('div', '', text);
                info.appendChild(el('div', 'small text-muted',
                    'Born ' + (o.birth_date || 'unknown') + ' - ' + o.incident_count + ' linked incident(s)'));
                li.appendChild(info);

                const linkButton = el('button', 'btn btn-sm btn-primary', 'Link');
                linkButton.type = 'button';
                linkButton.addEventListener('click', async function () {
                    try {
                        await postForm('api/incident_offender.php', {
                            action: 'add',
                            incident_id: personResults.dataset.incidentId,
                            offender_id: o.offender_id,
                            role: document.getElementById('personRole').value
                        });
                        window.location.reload();
                    } catch (err) {
                        showMessage(messages, 'danger', err.message);
                    }
                });
                li.appendChild(linkButton);
                personResults.appendChild(li);
            }
        } catch (err) {
            personResults.appendChild(el('li', 'list-group-item text-danger small', err.message));
        }
    }, 300));
}
