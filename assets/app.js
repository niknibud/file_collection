/* Подтверждение мутирующих действий и загрузка файлов с прогрессом.
   CSP: script-src без unsafe-inline, поэтому все обработчики — здесь. */
document.addEventListener('submit', function (event) {
    var form = event.target;

    // Подтверждение удаления и других опасных действий
    var message = form.getAttribute('data-confirm');
    if (message && !window.confirm(message)) {
        event.preventDefault();
        return;
    }

    // Загрузка с прогресс-баром через XMLHttpRequest (если поддерживается)
    if (!form.hasAttribute('data-upload') || typeof FormData === 'undefined') {
        return;
    }
    var input = form.querySelector('input[type=file]');
    if (!input || input.files.length === 0) {
        return;
    }

    event.preventDefault();

    var bar = document.getElementById('uploadProgress');
    var inner = bar ? bar.querySelector('.progress-bar') : null;
    if (bar) {
        bar.classList.remove('d-none');
    }

    var xhr = new XMLHttpRequest();
    xhr.open('POST', form.action, true);
    xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
    xhr.setRequestHeader('Accept', 'application/json');

    xhr.upload.addEventListener('progress', function (e) {
        if (!inner || !e.lengthComputable) {
            return;
        }
        var percent = Math.round((e.loaded / e.total) * 100);
        inner.style.width = percent + '%';
        inner.textContent = percent + '%';
    });

    xhr.addEventListener('load', function () {
        var data = null;
        try {
            data = JSON.parse(xhr.responseText);
        } catch (e) {
            data = null;
        }
        if (data && data.errors && data.errors.length > 0) {
            window.alert(data.errors.join('\n'));
        }
        if (xhr.status === 200 && data !== null) {
            window.location.reload();
            return;
        }
        if (bar) {
            bar.classList.add('d-none');
        }
        window.alert('Не удалось загрузить файлы (код ' + xhr.status + ').');
    });

    xhr.addEventListener('error', function () {
        if (bar) {
            bar.classList.add('d-none');
        }
        window.alert('Ошибка сети при загрузке файлов.');
    });

    xhr.send(new FormData(form));
});
