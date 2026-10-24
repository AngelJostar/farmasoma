(() => {
    const dialog = document.querySelector('#login-dialog');
    const open = () => { if (dialog && !dialog.open) dialog.showModal(); };
    document.querySelectorAll('[data-open-login]').forEach(button => button.addEventListener('click', event => { event.preventDefault(); open(); }));
    document.querySelector('[data-close-login]')?.addEventListener('click', () => dialog.close());
    dialog?.addEventListener('close', () => { const input=document.querySelector('#password'); input.value=''; input.type='password'; document.querySelector('.password-toggle')?.setAttribute('aria-pressed','false'); });
    dialog?.addEventListener('click', event => {
        const box = dialog.getBoundingClientRect();
        if (event.target === dialog && (event.clientX < box.left || event.clientX > box.right || event.clientY < box.top || event.clientY > box.bottom)) dialog.close();
    });
    document.querySelectorAll('.password-toggle').forEach(button => button.addEventListener('click', () => {
        const input = document.getElementById(button.getAttribute('aria-controls'));
        const visible = input.type === 'password';
        input.type = visible ? 'text' : 'password';
        button.setAttribute('aria-pressed', String(visible));
        button.setAttribute('aria-label', visible ? 'Ocultar contraseña' : 'Mostrar contraseña');
    }));
    if (document.body.dataset.loginErrors === '1') open();
    document.querySelector('#login-form')?.addEventListener('submit', event => {
        const button = event.currentTarget.querySelector('[type=submit]');
        button.disabled = true;
        button.textContent = 'Ingresando…';
    });
})();
