// Only the new-ticket composer uploads embedded images through this handler.
window.superpowersProactiveImages = function (form, queueAjax, setAjaxCsrf, updateMailboxState) {
    var pendingImages = 0;
    var updateSendButtons = function () {
        form.superpowersUploadingImages = pendingImages > 0;
        updateMailboxState(form, form.superpowersMailboxMatches || [], false);
    };
    // Enter-key and programmatic submissions obey the same upload barrier.
    form.addEventListener("submit", function (event) {
        var editor = window.tinymce && window.tinymce.get(form.dataset.editorId);
        var hasLocalImages = editor && editor.getBody().querySelector('img[src^="blob:"], img[src^="data:"]');
        if (pendingImages > 0 || hasLocalImages) {
            event.preventDefault();
            event.stopImmediatePropagation();
            if (hasLocalImages) editor.uploadImages().catch(function () {
                window.alert(form.dataset.i18nUploadFailed);
            });
        }
    }, true);
    var bind = function () {
        var editor = window.tinymce && window.tinymce.get(form.dataset.editorId);
        if (!editor) return false;
        if (editor.superpowersProactiveImages) return true;
        editor.superpowersProactiveImages = true;
        editor.options.set("automatic_uploads", true);
        editor.options.set("images_upload_handler", function (blobInfo) {
            pendingImages++;
            updateSendButtons();
            return queueAjax(form, function (resolve, reject) {
                var data = new FormData();
                data.append("compose_token", form.querySelector('[name="compose_token"]').value);
                data.append("_glpi_csrf_token", form.dataset.ajaxCsrf);
                data.append("image", blobInfo.blob(), blobInfo.filename());
                fetch(form.dataset.imageUrl, {method: "POST", body: data})
                    .then(function (response) {
                        if (!response.ok) throw new Error(form.dataset.i18nUploadFailed);
                        return response.json();
                    }).then(function (image) {
                        setAjaxCsrf(form, image.csrf);
                        var index = form.querySelectorAll('input').length;
                        var marker = document.createElement("input");
                        marker.type = "hidden";
                        marker.setAttribute("data-superpowers-inline-image", "true");
                        marker.name = "inline_images[" + index + "][id]";
                        marker.value = image.id;
                        form.appendChild(marker);
                        ["stored", "path", "cid", "mime"].forEach(function (key) {
                            var field = document.createElement("input");
                            field.type = "hidden";
                            field.name = "inline_images[" + index + "][" + key + "]";
                            field.value = image[key] || "";
                            form.appendChild(field);
                        });
                        resolve("cid:" + image.cid);
                    }).catch(reject).finally(function () {
                        pendingImages--;
                        updateSendButtons();
                    });
            });
        });
        return true;
    };
    if (!bind()) {
        var observer = new MutationObserver(function () { if (bind()) observer.disconnect(); });
        observer.observe(form, {childList: true, subtree: true});
    }
};
