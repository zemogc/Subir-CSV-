// Comprobación en el navegador del tamaño del CSV antes de enviarlo. Un archivo que supera
// post_max_size del servidor llega sin cuerpo; así el usuario ve el mensaje sin esperar a
// subirlo entero. El servidor valida igualmente (FileUploadController y bootstrap/app.php).

export function isTooLarge(file, maxBytes) {
    return Boolean(file) && Number.isFinite(maxBytes) && maxBytes > 0 && file.size > maxBytes;
}

export function initUploadSizeCheck(root = document) {
    root.querySelectorAll('form[data-max-file-bytes]').forEach((form) => {
        const input = form.querySelector('input[type="file"]');
        const error = form.querySelector('#csv_file_size_error');
        const maxBytes = Number(form.dataset.maxFileBytes);
        const message = form.dataset.fileTooLarge;

        if (!input || !error) {
            return;
        }

        const check = () => {
            const tooLarge = isTooLarge(input.files && input.files[0], maxBytes);
            error.textContent = tooLarge ? message : '';
            error.hidden = !tooLarge;

            return !tooLarge;
        };

        input.addEventListener('change', check);
        form.addEventListener('submit', (event) => {
            if (!check()) {
                event.preventDefault();
            }
        });
    });
}
