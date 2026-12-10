// Register page: check if the email is already taken while the user types,
// and check that both passwords match before the form is sent.
const emailInput = document.getElementById('email');
const emailStatus = document.getElementById('emailStatus');
const form = document.getElementById('registerForm');

emailInput.addEventListener('input', debounce(async function () {
    const email = emailInput.value.trim();
    emailStatus.textContent = '';
    emailStatus.className = 'form-text';
    if (!email.includes('@')) return;

    try {
        const data = await getJSON('api/check_email.php?email=' + encodeURIComponent(email));
        if (data.taken) {
            emailStatus.textContent = 'This email is already registered.';
            emailStatus.className = 'form-text text-danger';
        } else {
            emailStatus.textContent = 'Email is available.';
            emailStatus.className = 'form-text text-success';
        }
    } catch (err) {
        // If the check fails the server will still validate on submit.
    }
}, 400));

form.addEventListener('submit', function (event) {
    const password = document.getElementById('password');
    const confirm = document.getElementById('confirm_password');
    if (password.value !== confirm.value) {
        event.preventDefault();
        confirm.classList.add('is-invalid');
        confirm.focus();
    }
});
