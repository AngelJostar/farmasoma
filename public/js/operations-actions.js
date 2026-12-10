(() => {
    document.addEventListener('submit', event => {
        const form = event.target;
        if (form.hasAttribute('data-prevent-submit') || (form.dataset.confirm && !window.confirm(form.dataset.confirm))) {
            event.preventDefault();
        }
    });
    document.addEventListener('click', event => {
        const button = event.target.closest('button');
        if (!button) return;
        if (button.hasAttribute('data-operation-print')) window.print();
        if (button.hasAttribute('data-operation-close')) window.close();
        if (button.hasAttribute('data-warehouse-add') && typeof window.addWarehouse === 'function') window.addWarehouse();
        if (button.hasAttribute('data-warehouse-remove') && typeof window.removeWarehouse === 'function') window.removeWarehouse(button);
    });
    document.addEventListener('change', event => {
        if (event.target.hasAttribute('data-copy-holder') && event.target.form?.elements.holder) {
            event.target.form.elements.holder.value = event.target.value;
        }
    });
})();
