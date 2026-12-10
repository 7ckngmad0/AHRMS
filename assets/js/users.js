// User accounts page: change role or active status with fetch().
const messages = document.getElementById('messages');

async function updateUser(userId, field, value) {
    return postForm('api/user_update.php', { id: userId, field: field, value: value });
}

document.querySelectorAll('.js-active').forEach(function (checkbox) {
    checkbox.addEventListener('change', async function () {
        const label = checkbox.nextElementSibling;
        try {
            await updateUser(checkbox.dataset.userId, 'is_active', checkbox.checked ? 1 : 0);
            label.textContent = checkbox.checked ? 'Active' : 'Inactive';
        } catch (err) {
            checkbox.checked = !checkbox.checked; // undo
            showMessage(messages, 'danger', err.message);
        }
    });
});

document.querySelectorAll('.js-role').forEach(function (select) {
    let previous = select.value;
    select.addEventListener('change', async function () {
        try {
            await updateUser(select.dataset.userId, 'role', select.value);
            previous = select.value;
            showMessage(messages, 'success', 'Role updated.');
        } catch (err) {
            select.value = previous; // undo
            showMessage(messages, 'danger', err.message);
        }
    });
});
