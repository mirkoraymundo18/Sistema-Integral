document.querySelectorAll('[data-payment-evidence]').forEach(evidence => {
    const input = evidence.querySelector('[data-evidence-input]');
    const dropzone = evidence.querySelector('[data-evidence-dropzone]');
    const preview = evidence.querySelector('[data-evidence-preview]');
    const thumbnail = evidence.querySelector('[data-evidence-image]');
    const pdf = evidence.querySelector('[data-evidence-pdf]');
    const error = evidence.querySelector('[data-evidence-error]');
    const status = evidence.querySelector('[data-evidence-status]');
    const open = evidence.querySelector('[data-evidence-open]');
    const viewer = evidence.querySelector('[data-evidence-viewer]');
    const viewerImage = evidence.querySelector('[data-evidence-viewer-image]');
    let previewUrl;

    function clearPreview() {
        if (viewer.open) viewer.close();
        if (previewUrl) URL.revokeObjectURL(previewUrl);
        previewUrl = undefined;
        thumbnail.removeAttribute('src');
        viewerImage.removeAttribute('src');
        open.removeAttribute('href');
        preview.hidden = true;
        dropzone.hidden = false;
        evidence.classList.remove('has-error', 'is-dragging');
    }

    function notify() {
        input.dispatchEvent(new Event('input', {bubbles: true}));
    }

    function showFile() {
        clearPreview();
        input.setCustomValidity('');
        error.textContent = '';
        const file = input.files[0];
        if (!file) {
            status.textContent = 'Sin archivo adjunto.';
            notify();
            return;
        }
        let message = '';
        if (!/\.(jpe?g|png|pdf)$/i.test(file.name) || (file.type && !['image/jpeg', 'image/png', 'application/pdf'].includes(file.type))) {
            message = 'Este formato no es compatible. Elige una imagen JPG, PNG o un PDF.';
        } else if (file.size === 0) {
            message = 'El archivo está vacío. Elige otro comprobante.';
        } else if (file.size > 2 * 1024 * 1024) {
            message = 'El archivo supera los 2 MB. Usa una imagen más pequeña o un PDF de menor tamaño.';
        }
        if (message) {
            input.value = '';
            input.setCustomValidity(message);
            error.textContent = message;
            status.textContent = '';
            evidence.classList.add('has-error');
            notify();
            return;
        }
        const isPdf = /\.pdf$/i.test(file.name);
        previewUrl = URL.createObjectURL(file);
        thumbnail.hidden = isPdf;
        pdf.hidden = !isPdf;
        if (!isPdf) {
            thumbnail.src = previewUrl;
            viewerImage.src = previewUrl;
        }
        evidence.querySelector('[data-evidence-viewer-name]').textContent = file.name;
        open.href = previewUrl;
        open.textContent = isPdf ? 'Abrir PDF ↗' : 'Ampliar imagen ↗';
        evidence.querySelector('[data-evidence-name]').textContent = file.name;
        evidence.querySelector('[data-evidence-size]').textContent = (isPdf ? 'Documento PDF' : 'Imagen') + ' · ' + (file.size < 1024 * 1024 ? Math.max(1, Math.round(file.size / 1024)) + ' KB' : (file.size / (1024 * 1024)).toFixed(1) + ' MB');
        dropzone.hidden = true;
        preview.hidden = false;
        status.textContent = file.name + ' listo para adjuntar.';
        notify();
    }

    input.addEventListener('change', showFile);
    thumbnail.addEventListener('error', () => {
        if (!previewUrl) return;
        input.value = '';
        clearPreview();
        const message = 'No se pudo leer esta imagen. Prueba con otra foto o adjunta un PDF.';
        input.setCustomValidity(message);
        error.textContent = message;
        evidence.classList.add('has-error');
        notify();
    });
    open.addEventListener('click', event => {
        if (input.files[0] && !/\.pdf$/i.test(input.files[0].name) && typeof viewer.showModal === 'function') {
            event.preventDefault();
            viewer.showModal();
        }
    });
    evidence.querySelector('[data-evidence-viewer-close]').addEventListener('click', () => viewer.close());
    viewer.addEventListener('click', event => {
        if (event.target === viewer) {
            const box = viewer.getBoundingClientRect();
            if (event.clientX < box.left || event.clientX > box.right || event.clientY < box.top || event.clientY > box.bottom) viewer.close();
        }
    });
    input.addEventListener('invalid', () => {
        error.textContent = input.validationMessage;
        evidence.classList.add('has-error');
    });
    evidence.querySelector('[data-evidence-replace]').addEventListener('click', () => input.click());
    evidence.querySelector('[data-evidence-remove]').addEventListener('click', () => {
        input.value = '';
        showFile();
        input.focus();
    });
    ['dragenter', 'dragover'].forEach(eventName => dropzone.addEventListener(eventName, event => {
        event.preventDefault();
        event.dataTransfer.dropEffect = 'copy';
        evidence.classList.add('is-dragging');
    }));
    dropzone.addEventListener('dragleave', event => {
        if (!dropzone.contains(event.relatedTarget)) evidence.classList.remove('is-dragging');
    });
    dropzone.addEventListener('drop', event => {
        event.preventDefault();
        evidence.classList.remove('is-dragging');
        if (event.dataTransfer.files.length !== 1) {
            input.value = '';
            clearPreview();
            const message = 'Adjunta un solo comprobante por pago.';
            input.setCustomValidity(message);
            error.textContent = message;
            evidence.classList.add('has-error');
            notify();
            return;
        }
        input.files = event.dataTransfer.files;
        input.dispatchEvent(new Event('change', {bubbles: true}));
    });
    window.addEventListener('pageshow', () => {
        if (input.files.length) showFile();
    });
});
