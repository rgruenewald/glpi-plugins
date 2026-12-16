// Recipient controls share the form's AJAX queue and rotating GLPI CSRF token.
window.ticketmailerRecipients = function ({ getAjaxCsrf, setAjaxCsrf, queueAjax, appendRecipientContext }) {
	function splitRecipientTokens(raw) {
		var valid = [];
		var invalid = [];
		raw.split(/[,;\r\n]+/).forEach((token) => {
			token = token.trim();
			if (!token) {
				return;
			}
			if (/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(token)) {
				valid.push(token);
			} else {
				invalid.push(token);
			}
		});
		return { valid: valid, invalid: invalid };
	}

	function validUserSuggestions(results) {
		if (!Array.isArray(results)) {
			return [];
		}
		return results.filter(
			(result) =>
				result &&
				typeof result.label === "string" &&
				result.label.trim() !== "" &&
				typeof result.email === "string" &&
				splitRecipientTokens(result.email).valid.length === 1 &&
				splitRecipientTokens(result.email).invalid.length === 0,
		);
	}

	function recipientForSuggestion(suggestion) {
		return {
			email: suggestion.email,
			label: suggestion.label + " <" + suggestion.email + ">",
		};
	}

	function updateMailboxState(form, matches, resetConfirmation) {
		var normalized = Array.isArray(matches)
			? matches.map((email) => String(email).toLowerCase())
			: [];
		var warning = form.querySelector(".ticketmailer-mailbox");
		var matchesElement = warning
			? warning.querySelector(".ticketmailer-mailbox-matches")
			: null;
		var override = warning
			? warning.querySelector('input[name="mailbox_override"]')
			: null;
		if (warning) {
			warning.hidden = normalized.length === 0;
		}
		if (matchesElement) {
			matchesElement.textContent = matches.join(", ");
		}
		if (override && resetConfirmation) {
			override.checked = false;
		}
		form.querySelectorAll(".ticketmailer-recipient-chip").forEach((chip) => {
			var matched = normalized.includes(chip.dataset.email.toLowerCase());
			chip.classList.toggle("ticketmailer-recipient-chip--mailbox", matched);
			chip.title = matched ? form.dataset.i18nMailboxRecipient : "";
			chip.setAttribute("aria-invalid", matched ? "true" : "false");
			var icon = chip.querySelector(".ticketmailer-recipient-warning");
			if (matched && !icon) {
				icon = document.createElement("i");
				icon.className = "ti ti-alert-triangle ticketmailer-recipient-warning";
				icon.setAttribute("aria-hidden", "true");
				chip.insertBefore(icon, chip.firstChild);
			} else if (!matched && icon) {
				icon.remove();
			}
		});
		form.querySelectorAll('button[type="submit"]').forEach((button) => {
			button.disabled =
				normalized.length > 0 && (!override || !override.checked) ||
				Boolean(form.ticketmailerUploading || form.ticketmailerUploadingImages || form.dataset.ticketmailerSending);
		});
		form.ticketmailerMailboxMatches = matches;
	}

	function initRecipientControl(control) {
		if (control.dataset.ticketmailerInitialized) {
			return;
		}
		control.dataset.ticketmailerInitialized = "true";
		var chips = control.querySelector(".ticketmailer-recipient-chips");
		var input = control.querySelector(".ticketmailer-recipient-input");
		var value = control.querySelector('input[type="hidden"]');
		var clear = control.querySelector(".ticketmailer-recipient-clear");
		var form = control.closest("form");
		if (!chips || !input || !value || !form) {
			return;
		}
		var recipients = [];
		var removeRecipientLabel = form.dataset.i18nRemoveRecipient || "Remove %s";
		var suggestions = [];
		var activeSuggestion = -1;
		var requestId = 0;
		var requestTimer = null;
		form.ticketmailerRecipientValidation =
			form.ticketmailerRecipientValidation || {
				timer: null,
				requestId: 0,
				lastMailboxMatches: (form.ticketmailerMailboxMatches || []).join(", "),
			};
		var validation = form.ticketmailerRecipientValidation;
		var suggestionList = document.createElement("ul");
        suggestionList.id = input.id + "-suggestions";
        input.setAttribute("role", "combobox");
        input.setAttribute("aria-autocomplete", "list");
        input.setAttribute("aria-controls", suggestionList.id);
        input.setAttribute("aria-expanded", "false");
		suggestionList.className = "ticketmailer-recipient-suggestions";
		suggestionList.setAttribute("role", "listbox");
		suggestionList.hidden = true;
		control.appendChild(suggestionList);

		function add(email, label) {
			var key = email.toLowerCase();
			if (
				recipients.some((recipient) => recipient.email.toLowerCase() === key)
			) {
				return;
			}
			recipients.push({
				email: email,
				label: label || email,
			});
		}

		function validateRecipients() {
			var url = form.dataset.validateUrl || "";
			if (!url) {
				return;
			}
			window.clearTimeout(validation.timer);
			var currentRequest = ++validation.requestId;
			validation.timer = window.setTimeout(() => {
				queueAjax(form, (resolve) => {
					if (currentRequest !== validation.requestId) return resolve();
					var data = new FormData();
					var token = getAjaxCsrf(form);
					appendRecipientContext(form, data);
					["recipients_to", "recipients_cc", "recipients_bcc"].forEach(
						(name) => {
							var field = form.querySelector('input[name="' + name + '"]');
							data.append(name, field ? field.value : "");
						},
					);
					data.append("_glpi_csrf_token", token);
					var xhr = new XMLHttpRequest();
					xhr.open("POST", url);
					xhr.setRequestHeader("X-Requested-With", "XMLHttpRequest");
					if (token) {
						xhr.setRequestHeader("X-Glpi-Csrf-Token", token);
					}
					xhr.onload = () => {
						if (currentRequest !== validation.requestId) {
							resolve();
							return;
						}
						try {
							var response = JSON.parse(xhr.responseText);
							setAjaxCsrf(form, response.csrf || "");
							if (xhr.status < 200 || xhr.status >= 300) {
								resolve();
								return;
							}
							var matches = Array.isArray(response.mailbox_matches)
								? response.mailbox_matches
								: [];
							var matchKey = matches.join(", ");
							var evidence = form.querySelector('input[name="mailbox_evidence"]');
							if (evidence) evidence.value = response.mailbox_evidence || "";
							updateMailboxState(
								form,
								matches,
								matchKey !== validation.lastMailboxMatches,
							);
							validation.lastMailboxMatches = matchKey;
						} catch (err) {}
						resolve();
					};
					xhr.onerror = resolve;
					xhr.send(data);
				});
			}, 200);
		}

		function render() {
			if (clear) clear.hidden = !recipients.length && !input.value;
			value.value = recipients.map((recipient) => recipient.email).join(", ");
            const missing = form.querySelector('[data-missing-recipient]');
            if (recipients.length && missing) missing.hidden = true;
			validateRecipients();
			chips.replaceChildren();
			recipients.forEach((recipient) => {
				var chip = document.createElement("span");
				chip.className = "ticketmailer-recipient-chip";
				chip.dataset.email = recipient.email;
				var mailIcon = document.createElement("i");
				mailIcon.className = "ti ti-mail";
				mailIcon.setAttribute("aria-hidden", "true");
				chip.append(mailIcon, document.createTextNode(recipient.label));
				var remove = document.createElement("button");
				remove.type = "button";
				remove.className = "ticketmailer-recipient-remove";
				remove.setAttribute(
					"aria-label",
					removeRecipientLabel.replace("%s", recipient.label),
				);
				var removeIcon = document.createElement("i");
				removeIcon.className = "ti ti-x";
				removeIcon.setAttribute("aria-hidden", "true");
				remove.appendChild(removeIcon);
				remove.addEventListener("click", () => {
					recipients = recipients.filter(
						(item) => item.email !== recipient.email,
					);
					render();
					input.focus();
				});
				chip.appendChild(remove);
				chips.appendChild(chip);
			});
			updateMailboxState(form, form.ticketmailerMailboxMatches || [], false);
		}

		function hideSuggestions() {
			suggestions = [];
			activeSuggestion = -1;
			suggestionList.replaceChildren();
			suggestionList.hidden = true;
			input.setAttribute("aria-expanded", "false");
            input.removeAttribute("aria-activedescendant");
		}

		function selectSuggestion(suggestion) {
			var recipient = recipientForSuggestion(suggestion);
			add(recipient.email, recipient.label);
			input.value = "";
			hideSuggestions();
			render();
			input.focus();
		}

		function showSuggestions(nextSuggestions) {
			suggestions = nextSuggestions;
			activeSuggestion = -1;
			suggestionList.replaceChildren();
			suggestions.forEach((suggestion, index) => {
				var item = document.createElement("li");
				var button = document.createElement("button");
				var label = document.createElement("span");
				button.type = "button";
				button.className = "ticketmailer-recipient-suggestion";
				button.id = suggestionList.id + "-" + index;
                button.setAttribute("role", "option");
				button.setAttribute("aria-selected", "false");
				label.textContent = recipientForSuggestion(suggestion).label;
				button.appendChild(label);
				button.addEventListener("mousedown", (event) => {
					event.preventDefault();
				});
				button.addEventListener("click", () => {
					selectSuggestion(suggestions[index]);
				});
				item.appendChild(button);
				suggestionList.appendChild(item);
			});
			suggestionList.hidden = suggestions.length === 0;
			input.setAttribute(
				"aria-expanded",
				suggestions.length > 0 ? "true" : "false",
			);
		}

		function setActiveSuggestion(index) {
			activeSuggestion = index;
			Array.prototype.forEach.call(
				suggestionList.querySelectorAll("button"),
				(button, buttonIndex) => {
					var active = buttonIndex === activeSuggestion;
                    if (active) input.setAttribute("aria-activedescendant", button.id);
					button.classList.toggle("is-active", active);
					button.setAttribute("aria-selected", active ? "true" : "false");
				},
			);
		}

		function requestSuggestions() {
			var url = form.dataset.userAutocompleteUrl || "";
			var query = input.value.trim();
			if (!url || query.length < 2) {
				++requestId;
				hideSuggestions();
				return;
			}
			var currentRequest = ++requestId;
			queueAjax(form, (resolve) => {
				if (currentRequest !== requestId) return resolve();
				var data = new FormData();
				var token = getAjaxCsrf(form);
				data.append("query", query);
				appendRecipientContext(form, data);
				data.append("_glpi_csrf_token", token);
				var xhr = new XMLHttpRequest();
				xhr.open("POST", url);
				xhr.setRequestHeader("X-Requested-With", "XMLHttpRequest");
				if (token) {
					xhr.setRequestHeader("X-Glpi-Csrf-Token", token);
				}
				xhr.onload = () => {
					try {
						var response = JSON.parse(xhr.responseText);
						if (response.csrf) {
							setAjaxCsrf(form, response.csrf);
						}
						if (currentRequest !== requestId) {
							resolve();
							return;
						}
						if (
							xhr.status >= 200 &&
							xhr.status < 300 &&
							Array.isArray(response.results)
						) {
							showSuggestions(validUserSuggestions(response.results));
						} else {
							hideSuggestions();
						}
					} catch (err) {
                        if (currentRequest === requestId) hideSuggestions();
					}
					resolve();
				};
				xhr.onerror = resolve;
				xhr.send(data);
			});
		}

		function commit() {
			var tokens = splitRecipientTokens(input.value);
			tokens.valid.forEach((email) => add(email));
			input.value = tokens.invalid.join(", ");
			hideSuggestions();
			render();
		}

		const initial = splitRecipientTokens(value.value);
		initial.valid.forEach((email) => add(email));
		input.value = initial.invalid.join(", ");
		render();
		if (clear) {
			clear.addEventListener("click", (event) => {
				event.stopPropagation();
				recipients = [];
				input.value = "";
				value.value = "";
				hideSuggestions();
				render();
				input.focus();
			});
		}
		control.addEventListener("click", () => {
			input.focus();
		});
		input.addEventListener("input", () => {
            if (clear) clear.hidden = !recipients.length && !input.value;
			hideSuggestions();
			++requestId;
			if (requestTimer) {
				window.clearTimeout(requestTimer);
			}
			requestTimer = window.setTimeout(requestSuggestions, 150);
		});
		input.addEventListener("keydown", (event) => {
			if (event.key === "ArrowDown" && suggestions.length) {
				event.preventDefault();
				setActiveSuggestion((activeSuggestion + 1) % suggestions.length);
			} else if (event.key === "ArrowUp" && suggestions.length) {
				event.preventDefault();
				setActiveSuggestion(
					(activeSuggestion + suggestions.length - 1) % suggestions.length,
				);
			} else if (event.key === "Escape") {
				hideSuggestions();
			} else if (event.key === "Enter" && activeSuggestion >= 0) {
				event.preventDefault();
				selectSuggestion(suggestions[activeSuggestion]);
			} else if (
				event.key === "Enter" ||
				event.key === "," ||
				event.key === ";"
			) {
				event.preventDefault();
				commit();
			}
		});
		input.addEventListener("blur", () => {
			window.setTimeout(commit, 150);
		});
		input.addEventListener("paste", () => {
			window.setTimeout(commit, 0);
		});
		form.addEventListener("submit", () => {
			commit();
			value.value = recipients
				.map((recipient) => recipient.email)
				.concat(input.value.trim() ? [input.value.trim()] : [])
				.join(", ");
		});
	}

    function mount(form) {
		var override = form.querySelector('input[name="mailbox_override"]');
		if (override) {
			override.addEventListener("change", () => {
				updateMailboxState(form, form.ticketmailerMailboxMatches, false);
			});
		}
		function initRecipients() {
			form.querySelectorAll("[data-recipient-control]").forEach(initRecipientControl);
			updateMailboxState(form, form.ticketmailerMailboxMatches, false);
		}
		// Private notes don't need recipient validation until the first switch to email.
		var delivery = form.closest?.("[data-ticketmailer-delivery]");
		var email = delivery?.querySelector('[data-delivery-mode][value="email"]');
		if (email && delivery.dataset.initialMode === "internal_note") {
			email.addEventListener("change", initRecipients, { once: true });
		} else {
			initRecipients();
		}
    }

    return { mount, updateMailboxState, recipientForSuggestion, splitRecipientTokens, validUserSuggestions };
};
