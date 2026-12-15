// Per-form upload queue. The composer owns the shared CSRF token and send guard.
window.ticketmailerAttachments = function (form, getAjaxCsrf, setAjaxCsrf, updateMailboxState) {
	"use strict";
	var input = form.querySelector(".ticketmailer-file");
	var list = form.querySelector("[data-uploads]");
	var drop = form.querySelector("[data-attachment-drop]");
	var choose = form.querySelector(".ticketmailer-choose-files");
	if (!input || !list) {
		return;
	}
	var uploadUrl = form.dataset.uploadUrl || "";
	if (!uploadUrl) {
		return;
	}

	var queue = [];
	var nextIndex = list.children.length;
	function allowRemoval(item) {
		const remove = document.createElement('button');
		remove.type = 'button';
		remove.className = 'btn btn-link text-danger';
		remove.textContent = form.dataset.removeAttachment;
		remove.addEventListener('click', () => {
			item.remove();
			refreshUploads();
		});
		item.append(remove);
	}
	Array.from(list.children).forEach(allowRemoval);
	var busy = false;
	var bytesLabel = form.dataset.i18nBytes || "bytes";
	var uploadFailedLabel = form.dataset.i18nUploadFailed || "Upload failed.";

	function refreshUploads() {
		form.ticketmailerUploading = busy || queue.length > 0 || Boolean(list.querySelector('.ticketmailer-upload-error'));
		updateMailboxState(form, form.ticketmailerMailboxMatches || [], false);
	}

	function showError(message) {
		var li = document.createElement("li");
		li.className = "ticketmailer-upload-error";
		li.textContent = message;
		allowRemoval(li);
		list.appendChild(li);
	}

	function enqueue(files) {
		for (var i = 0; i < files.length; i++) {
			queue.push(files[i]);
		}
		pump();
	}

	function pump() {
		refreshUploads();
		if (busy || queue.length === 0) {
			return;
		}
		busy = true;
		var file = queue.shift();
		var ticketId = form.querySelector('input[name="tickets_id"]').value;
		var fd = new FormData();
		var token = getAjaxCsrf(form);
		fd.append("tickets_id", ticketId);
            var composeToken = form.querySelector('[name="compose_token"]');
            if (composeToken) fd.append("compose_token", composeToken.value);
		fd.append("_glpi_csrf_token", token);
		fd.append("file", file);
		var xhr = new XMLHttpRequest();
		xhr.open("POST", uploadUrl);
		xhr.setRequestHeader("X-Requested-With", "XMLHttpRequest");
		if (token) {
			xhr.setRequestHeader("X-Glpi-Csrf-Token", token);
		}
		xhr.onload = () => {
			try {
				var data = JSON.parse(xhr.responseText);
				if (data.csrf) {
					setAjaxCsrf(form, data.csrf);
				}
				if (
					xhr.status >= 200 &&
					xhr.status < 300 &&
					(data.path || data.stored)
				) {
					var idx = nextIndex++;
					var li = document.createElement("li");
					li.textContent =
						data.filename + " (" + data.size + " " + bytesLabel + ")";
					function hidden(name, hiddenValue) {
						var el = document.createElement("input");
						el.type = "hidden";
						el.name = "attachments[" + idx + "][" + name + "]";
						el.value = hiddenValue;
						li.appendChild(el);
					}
					hidden("id", data.id || "");
					hidden("stored", data.stored || data.path || "");
					hidden("path", data.stored || data.path || "");
					hidden("filename", data.filename || "");
					hidden("mime", data.mime || "");
					allowRemoval(li);
					list.appendChild(li);
				} else {
					showError(data.error || uploadFailedLabel);
				}
			} catch (err) {
				showError(uploadFailedLabel);
			}
			busy = false;
			pump();
		};
		xhr.onerror = () => {
			showError(uploadFailedLabel);
			busy = false;
			pump();
		};
		xhr.send(fd);
	}

	input.addEventListener("change", () => {
		enqueue(input.files);
		input.value = "";
	});
	if (choose) {
		choose.addEventListener("click", () => {
			input.click();
		});
	}
	if (drop) {
		["dragenter", "dragover"].forEach((type) => {
			drop.addEventListener(type, (event) => {
				event.preventDefault();
				drop.classList.add("is-dragover");
			});
		});
		["dragleave", "drop"].forEach((type) => {
			drop.addEventListener(type, (event) => {
				event.preventDefault();
				drop.classList.remove("is-dragover");
			});
		});
		drop.addEventListener("drop", (event) => {
			enqueue(event.dataTransfer.files);
		});
	}
};
