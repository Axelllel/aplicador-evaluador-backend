for (const form of document.querySelectorAll('[data-evaluation-form]')) {
    const container = form.querySelector('[data-rubric-rows]');
    const template = container.querySelector('[data-rubric-row]').cloneNode(true);
    const add = form.querySelector('[data-add-rubric]');
    const output = form.querySelector('[data-rubric-total]');

    const update = () => {
        const rows = [...container.querySelectorAll('[data-rubric-row]')];
        let total = 0;
        rows.forEach((row, index) => {
            const [name, percentage] = row.querySelectorAll('input');
            name.name = `rubros[${index}][tipo]`;
            percentage.name = `rubros[${index}][porcentaje]`;
            total += Math.round(Number(percentage.value) * 100);
            row.querySelector('[data-remove-rubric]').disabled = rows.length === 1;
        });
        output.value = `Total: ${new Intl.NumberFormat('es-MX').format(total / 100)} %`;
        add.disabled = rows.length >= 30;
    };

    form.addEventListener('input', update);
    form.addEventListener('click', (event) => {
        if (event.target.closest('[data-add-rubric]') && !add.disabled) {
            const row = template.cloneNode(true);
            for (const input of row.querySelectorAll('input')) input.value = '';
            container.append(row);
            row.querySelector('input').focus();
        } else if (event.target.closest('[data-remove-rubric]:not(:disabled)')) {
            event.target.closest('[data-rubric-row]').remove();
            add.focus();
        }
        update();
    });
    update();
}
