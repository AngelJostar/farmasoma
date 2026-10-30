(() => {
    const dialog = document.querySelector('#login-dialog');
    const form = document.querySelector('#login-form');
    if (!dialog || !form) return;

    const submit = form.querySelector('[type="submit"]');
    const originalLabel = submit.innerHTML;
    const password = form.querySelector('[name="password"]');
    const passwordToggle = form.querySelector('.password-toggle');
    let submitting = false;

    const resetSubmit = () => {
        submitting = false;
        submit.disabled = false;
        submit.innerHTML = originalLabel;
        form.removeAttribute('aria-busy');
    };
    const open = () => {
        resetSubmit();
        if (!dialog.open) dialog.showModal();
    };

    document.querySelectorAll('[data-open-login]').forEach(button => {
        button.addEventListener('click', event => { event.preventDefault(); open(); });
    });
    document.querySelector('[data-close-login]')?.addEventListener('click', () => dialog.close());

    dialog.addEventListener('close', () => {
        password.value = '';
        password.type = 'password';
        passwordToggle?.setAttribute('aria-pressed', 'false');
        passwordToggle?.setAttribute('aria-label', 'Mostrar contraseña');
        resetSubmit();
    });
    dialog.addEventListener('click', event => {
        const box = dialog.getBoundingClientRect();
        if (event.target === dialog && (event.clientX < box.left || event.clientX > box.right || event.clientY < box.top || event.clientY > box.bottom)) dialog.close();
    });
    passwordToggle?.addEventListener('click', () => {
        const visible = password.type === 'password';
        password.type = visible ? 'text' : 'password';
        passwordToggle.setAttribute('aria-pressed', String(visible));
        passwordToggle.setAttribute('aria-label', visible ? 'Ocultar contraseña' : 'Mostrar contraseña');
    });
    form.addEventListener('submit', event => {
        if (submitting) { event.preventDefault(); return; }
        submitting = true;
        submit.disabled = true;
        submit.textContent = 'Ingresando…';
        form.setAttribute('aria-busy', 'true');
    });
    window.addEventListener('pageshow', resetSubmit);
    if (document.body.dataset.loginOpen === '1' || location.hash === '#login') open();
})();
