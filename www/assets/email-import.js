'use strict';

(function() {
    const importForm = document.getElementById('email-import');

    if (!importForm) {
        return;
    }

    const fileInput = document.getElementById('import-email-file');
    const dropHint = document.getElementById('email-drop-hint');
    const dropError = document.getElementById('email-drop-error');
    let dragDepth = 0;

    function draggingFiles(event) {
        return event.dataTransfer.types.includes('Files');
    }

    document.addEventListener('dragenter', event => {
        if (draggingFiles(event)) {
            event.preventDefault();
            dragDepth++;
            dropHint.hidden = false;
        }
    });

    document.addEventListener('dragleave', () => {
        dragDepth = Math.max(0, dragDepth - 1);
        dropHint.hidden = dragDepth === 0;
    });

    document.addEventListener('dragover', event => {
        if (draggingFiles(event)) {
            event.preventDefault();
            event.dataTransfer.dropEffect = 'copy';
        }
    });

    document.addEventListener('drop', event => {
        if (!draggingFiles(event)) return;
        event.preventDefault();
        dragDepth = 0;
        dropHint.hidden = true;
        const files = event.dataTransfer.files;
        if (files.length !== 1 || !/\.eml$/i.test(files[0].name) || files[0].size > 2 * 1024 * 1024) {
            dropError.textContent = 'Přetáhněte jeden soubor .eml o velikosti nejvýše 2 MB.';
            dropError.hidden = false;
            return;
        }
        dropError.hidden = true;
        fileInput.files = files;
        importForm.requestSubmit();
    });
})();