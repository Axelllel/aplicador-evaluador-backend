/** Generación por bloques: pausa ante errores, conserva el progreso y evita envíos paralelos. */
document.querySelectorAll('[data-ai-exam-form]').forEach(form => {
    const fields = form.querySelector('[data-ai-exam-fields]');
    const submit = form.querySelector('[data-ai-exam-submit]');
    const total = form.querySelector('[data-ai-exam-total]');
    const counts = [...form.querySelectorAll('[data-ai-count]')];
    const sync = () => {
        const ai = form.querySelector('[name="modo"]:checked')?.value === 'ia';
        fields.hidden = !ai;
        fields.disabled = !ai;
        submit.textContent = ai ? 'Generar examen con IA' : 'Crear borrador y continuar';
        const sum = counts.reduce((n, input) => n + (Number(input.value) || 0), 0);
        counts[0]?.setCustomValidity(ai && (sum < 1 || sum > 200) ? 'Elige entre 1 y 200 preguntas en total.' : '');
        total.textContent = `${sum} preguntas · Ponderación total: 100 %`;
    };
    form.addEventListener('change', sync);
    form.addEventListener('input', sync);
    sync();
});

document.querySelectorAll('[data-ai-exam-progress]').forEach(panel => {
    const start = panel.querySelector('[data-ai-progress-start]');
    const pause = panel.querySelector('[data-ai-progress-pause]');
    const message = panel.querySelector('[data-ai-progress-message]');
    const counter = panel.querySelector('[data-ai-progress-count]');
    const bar = panel.querySelector('[data-ai-progress-bar]');
    const review = panel.querySelector('[data-ai-progress-review]');
    let running = false;
    let paused = false;
    let completed = ['completo', 'cancelado'].includes(panel.dataset.status);
    const run = async () => {
        if (running || completed) return;
        running = true;
        paused = false;
        start.disabled = true;
        pause.hidden = false;
        panel.setAttribute('aria-busy', 'true');
        message.setAttribute('role', 'status');
        try {
            while (!paused && !completed) {
                message.textContent = 'La IA está preparando el siguiente bloque de preguntas…';
                const response = await fetch(panel.dataset.endpoint, {
                    method: 'POST', credentials: 'same-origin',
                    headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '' },
                });
                if (response.redirected || !response.headers.get('content-type')?.includes('application/json')) {
                    throw new Error('Tu sesión pudo vencer. Actualiza la página para continuar.');
                }
                const body = await response.json();
                if (!response.ok) throw new Error(body.message || 'No se pudo continuar. El avance guardado se conserva.');
                const data = body.data;
                if (!data || !Number.isInteger(data.creadas) || !Number.isInteger(data.total) || data.creadas < Number(bar.value) || data.creadas > data.total) {
                    throw new Error('No se pudo confirmar el progreso. Actualiza la página antes de continuar.');
                }
                // Un bloque exitoso debe avanzar; evita un bucle si cambia el contrato del servidor.
                if (data.creadas === Number(bar.value) && data.estado !== 'completo') throw new Error('No hubo preguntas nuevas. Actualiza la página para revisar el progreso.');
                counter.textContent = `${data.creadas} / ${data.total}`;
                bar.max = data.total;
                bar.value = data.creadas;
                completed = data.estado === 'completo';
                review.hidden = !completed;
            }
            message.textContent = completed
                ? 'El borrador está listo y suma 100 %. Revisa las preguntas y publica cuando estés conforme.'
                : 'Generación pausada. Conservamos el avance; puedes continuar cuando quieras.';
        } catch (error) {
            message.setAttribute('role', 'alert');
            message.textContent = error.message || 'No se pudo continuar. El avance guardado se conserva.';
        } finally {
            running = false;
            start.disabled = completed;
            start.textContent = completed ? 'Generación completada' : 'Continuar generación';
            pause.hidden = true;
            panel.removeAttribute('aria-busy');
        }
    };
    start.addEventListener('click', run);
    pause.addEventListener('click', () => { paused = true; pause.hidden = true; message.textContent = 'Se pausará al guardar el bloque actual.'; });
    // Una página nueva puede iniciar; al recargar una solicitud activa se evita competir con ella.
    if (panel.dataset.status === 'pendiente') run();
});
