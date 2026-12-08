/** Valores del campo numérico antes de enviar; el servidor vuelve a validar bajo el candado del examen. */
function cents(value) {
    if (!/^\d*(?:\.\d{0,2})?$/.test(value)) return null;
    const [whole, fraction = ''] = value.split('.');
    const amount = Number(whole) * 100 + Number(fraction.padEnd(2, '0'));
    return Number.isSafeInteger(amount) && amount > 0 ? amount : null;
}

const format = new Intl.NumberFormat('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const messages = document.querySelector('[data-composition-text]');
if (messages) {
    const text = JSON.parse(messages.textContent);
    const percent = (message, amount) => message.replace(':valor', format.format(amount / 100));

    document.querySelectorAll('form[data-assigned-cents]').forEach(form => {
        const assigned = Number(form.dataset.assignedCents);
        const available = 10000 - assigned;
        const original = Number(form.dataset.originalCents ?? 0);
        const repairing = original > 0 && original > available;
        const reductionHint = original === 1 ? text.ya_minima : percent(text.solo_reduccion, original);
        const weight = form.querySelector('[data-composition-weight]');
        const total = form.querySelector('[data-composition-total]');
        const note = form.querySelector('[data-composition-note]');
        const submit = form.querySelector('[type="submit"]');

        function render(edited) {
            const empty = weight.value === '' && !weight.validity.badInput;
            const pending = cents(weight.value);
            let error = '';
            let feedback;
            if (empty) {
                feedback = repairing ? reductionHint
                    : available > 0 ? percent(text.disponible, available) : text.sin_saldo;
            } else if (pending === null) {
                error = text.formato;
                feedback = error;
            } else {
                const balance = available - pending;
                let summary = text.completa_previa;
                if (balance > 0) {
                    summary = percent(text.falta, balance);
                } else if (balance < 0) {
                    if (repairing && pending < original) {
                        summary = percent(text.reduccion_previa, -balance);
                    } else {
                        summary = repairing ? reductionHint : percent(text.exceso, -balance);
                        error = summary;
                    }
                }
                feedback = percent(error ? text.total_invalido : text.total_previo, assigned + pending) + ' ' + summary;
            }
            weight.setCustomValidity(error);
            if (edited) weight.setAttribute('aria-invalid', String(!weight.validity.valid));
            submit.disabled = pending === null || !weight.validity.valid;
            if (note) note.hidden = available <= 0 || Boolean(error);
            total.textContent = edited || error || form.hasAttribute('data-exam-composer') ? feedback : '';
        }
        weight.addEventListener('input', () => render(true));
        render(false);
    });
}

document.querySelectorAll('[data-exam-composer]').forEach(form => {
    const question = form.querySelector('[name="pregunta_id"]');
    const filter = form.querySelector('[data-composition-filter]');
    const preview = form.querySelector('[data-composition-preview]');

    function showQuestion() {
        preview.textContent = question.selectedOptions[0]?.dataset.questionPrompt || '';
        preview.hidden = !preview.textContent;
    }
    filter.addEventListener('change', () => {
        [...question.options].forEach(option => {
            const mismatch = option.value !== '' && filter.value !== '' && option.dataset.questionType !== filter.value;
            option.hidden = mismatch;
            option.disabled = mismatch;
        });
        if (question.selectedOptions[0]?.disabled) question.value = '';
        form.querySelector('[data-composition-empty]').hidden = [...question.options].some(option => option.value !== '' && !option.disabled);
        showQuestion();
    });
    question.addEventListener('change', showQuestion);
    showQuestion();
});
