/*
 * public/js/composer.js — GLPI compose form lifecycle and editor integration.
 * TinyMCE comes from GLPI's Html::initEditorSystem.
 *
 * AJAX uploads use a standalone CSRF token (data-ajax-csrf).
 */
(() => {
	function getAjaxCsrf(form) {
		return form.dataset.ajaxCsrf || "";
	}

	function setAjaxCsrf(form, token) {
		if (token) {
			form.dataset.ajaxCsrf = token;
		}
	}

	function queueAjax(form, send) {
		var pending = form.ticketmailerAjaxPending || Promise.resolve();
		var next = pending.catch(() => {}).then(() => new Promise(send));
		form.ticketmailerAjaxPending = next;
		return next;
	}

	function appendRecipientContext(form, data) {
		for (const name of ["tickets_id", "compose_token", "sender_entity"]) {
			const field = form.querySelector('[name="' + name + '"]');
			if (field) data.append(name, field.value);
		}
	}

    const recipients = window.ticketmailerRecipients({ getAjaxCsrf, setAjaxCsrf, queueAjax, appendRecipientContext });
    const { updateMailboxState } = recipients;

	function normalizeClipboardHtml(content) {
		var container = document.createElement("div");
		container.innerHTML = content;
		var nodes = Array.from(container.childNodes);
		var blockTags = /^(ADDRESS|ARTICLE|ASIDE|BLOCKQUOTE|DETAILS|DIALOG|DIV|DL|FIELDSET|FIGURE|FIGCAPTION|FOOTER|FORM|H[1-6]|HEADER|HR|LI|MAIN|NAV|OL|P|PRE|SECTION|TABLE|UL)$/i;
		for (var index = 1; index < nodes.length - 1; index += 1) {
			var node = nodes[index];
			if (node.nodeType !== Node.TEXT_NODE || !/^\s*$/.test(node.nodeValue)) {
				continue;
			}
			var previous = nodes[index - 1];
			var next = nodes[index + 1];
			if (
				previous.nodeType === Node.ELEMENT_NODE &&
				next.nodeType === Node.ELEMENT_NODE &&
				blockTags.test(previous.tagName) &&
				blockTags.test(next.tagName)
			) {
				node.remove();
			}
		}
		return container.innerHTML;
	}

	function copyKnowledgeArticleContent(content) {
		try {
			if (typeof ClipboardItem !== "function" || !navigator.clipboard?.write) {
				return Promise.reject(new Error("Clipboard API unavailable"));
			}
			var html = normalizeClipboardHtml(content);
			var container = document.createElement("div");
			container.style.cssText = "position:fixed;left:-10000px;white-space:pre-wrap";
			var parsed = new DOMParser().parseFromString(html, "text/html");
			container.append(...parsed.body.childNodes);
			document.body.appendChild(container);
			var plainText = container.innerText;
			container.remove();
			var item = new ClipboardItem({
				"text/html": new Blob([html], { type: "text/html" }),
				"text/plain": new Blob([plainText], {
					type: "text/plain",
				}),
			});
			return navigator.clipboard.write([item]);
		} catch (error) {
			return Promise.reject(error);
		}
	}

	function replaceKnowledgeActionIcons(knowledgeModal) {
		knowledgeModal
			.querySelectorAll(".use-knowbaseitem .ti-check")
			.forEach((icon) => {
				icon.classList.replace("ti-check", "ti-copy");
			});
	}

	function bindKnowledgeActionIcons(knowledgeModal) {
		replaceKnowledgeActionIcons(knowledgeModal);
		if (knowledgeModal.dataset.ticketmailerCopyIconsBound) {
			return;
		}
		knowledgeModal.dataset.ticketmailerCopyIconsBound = "true";
		knowledgeModal.addEventListener("click", (event) => {
			var viewButton = event.target.closest(".view-knowbaseitem");
			if (!viewButton) {
				return;
			}
			window.setTimeout(() => {
				replaceKnowledgeActionIcons(knowledgeModal);
			}, 0);
		});
	}

	function selectKnowledgeArticle(knowledgeModal, itemId) {
		var requestId = (knowledgeModal.ticketmailerKnowledgeRequestId || 0) + 1;
		knowledgeModal.ticketmailerKnowledgeRequestId = requestId;
		return window
			.fetch(CFG_GLPI.root_doc + "/Knowbase/KnowbaseItem/" + itemId + "/Content", {
				headers: { "X-Requested-With": "XMLHttpRequest" },
			})
			.then((response) => {
				if (!response.ok) {
					throw new Error("Unable to load knowledge article");
				}
				return response.text();
			})
			.then((content) => {
				if (knowledgeModal.ticketmailerKnowledgeRequestId !== requestId) {
					return false;
				}
				var copyOperation;
				if (knowledgeModal.ticketmailerKnowledgeCopyQueue) {
					copyOperation = knowledgeModal.ticketmailerKnowledgeCopyQueue.then(() => {
						if (knowledgeModal.ticketmailerKnowledgeRequestId !== requestId) {
							return false;
						}
						return copyKnowledgeArticleContent(content);
					});
				} else {
					copyOperation = copyKnowledgeArticleContent(content);
				}
				if (typeof copyOperation.finally === "function") {
					knowledgeModal.ticketmailerKnowledgeCopyQueue = copyOperation.catch(() => {});
				}
				return copyOperation.then((copied) => {
					if (copied === false || knowledgeModal.ticketmailerKnowledgeRequestId !== requestId) {
						return false;
					}
					bootstrap.Modal.getOrCreateInstance(knowledgeModal).hide();
					return true;
				});
			})
			.catch((error) => {
				if (knowledgeModal.ticketmailerKnowledgeRequestId !== requestId) {
					return false;
				}
				throw error;
			});
	}

	function preserveModalWhileOpeningKnowledge() {
		if (typeof window.glpi_close_all_dialogs !== "function") {
			return () => {};
		}
		var closeAllDialogs = window.glpi_close_all_dialogs;
		var guardedCloseAllDialogs = () => {};
		window.glpi_close_all_dialogs = guardedCloseAllDialogs;
		return () => {
			if (window.glpi_close_all_dialogs === guardedCloseAllDialogs) {
				window.glpi_close_all_dialogs = closeAllDialogs;
			}
		};
	}
	function bindKnowledgeModal(
		knowledgeModal,
		parentModal,
		copyFailedMessage,
		copySucceededMessage,
	) {
		bindKnowledgeActionIcons(knowledgeModal);
		knowledgeModal.ticketmailerCopyFailedMessage =
			copyFailedMessage || knowledgeModal.ticketmailerCopyFailedMessage;
		knowledgeModal.ticketmailerCopySucceededMessage =
			copySucceededMessage ||
			knowledgeModal.ticketmailerCopySucceededMessage ||
			"Text copied";
		knowledgeModal.ticketmailerParentModal = parentModal;
		knowledgeModal.ticketmailerKnowledgeRequestId =
			(knowledgeModal.ticketmailerKnowledgeRequestId || 0) + 1;
		if (knowledgeModal.dataset.ticketmailerBound) {
			return;
		}
		knowledgeModal.dataset.ticketmailerBound = "true";
		knowledgeModal.addEventListener(
			"click",
			(event) => {
				var useButton = event.target.closest(".use-knowbaseitem");
				if (!useButton) {
					return;
				}
				var item = useButton.closest(".list-group-item");
				var itemId =
					useButton.dataset.knowbaseitemId ||
					(item ? item.dataset.knowbaseitemId : "");
				event.preventDefault();
				event.stopImmediatePropagation();
				if (itemId) {
					selectKnowledgeArticle(knowledgeModal, itemId)
						.then((copied) => {
							if (copied && knowledgeModal.ticketmailerCopySucceededMessage) {
								showCopySuccess(knowledgeModal.ticketmailerCopySucceededMessage);
							}
						})
						.catch(() => {
							window.alert(knowledgeModal.ticketmailerCopyFailedMessage);
						});
				} else {
					bootstrap.Modal.getOrCreateInstance(knowledgeModal).hide();
				}
			},
			true,
		);
		knowledgeModal.addEventListener(
			"hidden.bs.modal",
			() => {
				window.setTimeout(() => {
					if (knowledgeModal.ticketmailerParentModal?.matches(".modal.show")) {
						document.body.classList.add("modal-open");
					}
				}, 100);
			},
			true,
		);
	}
	function bindEmailKnowledge(form) {
		var button = form.querySelector("[data-ticketmailer-email-knowledge]");
		if (!button || button.dataset.ticketmailerBound) {
			return;
		}
		button.dataset.ticketmailerBound = "true";
		button.addEventListener("click", () => {
			if (button.dataset.ticketmailerOpening) {
				return;
			}
			button.dataset.ticketmailerOpening = "true";
			var parentModal = form.closest(".modal");
			var restoreDialogClosing = parentModal
				? preserveModalWhileOpeningKnowledge(parentModal)
				: () => {};
			window.glpi_ajax_dialog({
				id: "modal_search_knowbaseitem",
				modalclass: "modal-xl",
				title: button.textContent.trim(),
				url:
					CFG_GLPI.root_doc +
					"/Knowbase/KnowbaseItem/Search/Ticket/" +
					form.querySelector('[name="tickets_id"]').value,
			});
			var attempts = 0;
			var bindModal = () => {
				var knowledgeModal = document.getElementById(
					"modal_search_knowbaseitem",
				);
				if (!knowledgeModal && attempts++ < 24) {
					window.setTimeout(bindModal, 100);
					return;
				}
				delete button.dataset.ticketmailerOpening;
				restoreDialogClosing();
				if (knowledgeModal) {
					var delivery = form.closest("[data-ticketmailer-delivery]");
					bindKnowledgeModal(
						knowledgeModal,
						parentModal,
						delivery?.dataset.knowledgeCopyFailed,
						delivery?.dataset.knowledgeCopySucceeded,
					);
				}
			};
			bindModal();
		});
	}
	if (typeof module !== "undefined") {
		module.exports = {
			bindEmailKnowledge: bindEmailKnowledge,
			bindKnowledgeModal: bindKnowledgeModal,
			bindKnowledgeActionIcons: bindKnowledgeActionIcons,
			copyKnowledgeArticleContent: copyKnowledgeArticleContent,
			preserveModalWhileOpeningKnowledge: preserveModalWhileOpeningKnowledge,
			recipientForSuggestion: recipients.recipientForSuggestion,
			selectKnowledgeArticle: selectKnowledgeArticle,
			splitRecipientTokens: recipients.splitRecipientTokens,
			validUserSuggestions: recipients.validUserSuggestions,
		};
	}

	function lockPageWhileSending(overlay) {
		Array.prototype.forEach.call(document.body.children, (child) => {
			if (child !== overlay) {
				child.inert = true;
				child.setAttribute("aria-hidden", "true");
			}
		});
		document.body.setAttribute("aria-busy", "true");
		["pointerdown", "click", "keydown", "submit"].forEach((type) => {
			document.addEventListener(
				type,
				(event) => {
					event.preventDefault();
					event.stopImmediatePropagation();
				},
				true,
			);
		});
	}

	function showSendingOverlay() {
		var overlay = document.createElement("div");
		overlay.id = "ticketmailer-sending-overlay";
		overlay.setAttribute("role", "status");
		overlay.setAttribute("aria-live", "polite");
		overlay.style.cssText =
			"position:fixed;inset:0;z-index:2147483600;" +
			"display:flex;align-items:center;justify-content:center;" +
			"background:rgba(0,0,0,0.35);cursor:progress;" +
			"pointer-events:auto;";
		var overlaySpinner = document.createElement("span");
		overlaySpinner.className = "spinner-border";
		overlaySpinner.style.cssText = "width:3rem;height:3rem;border-width:0.35em";
		overlaySpinner.setAttribute("aria-hidden", "true");
		overlay.appendChild(overlaySpinner);
		document.body.appendChild(overlay);
		lockPageWhileSending(overlay);
	}

	function ensureTinyMce(form) {
		var editorId = form.dataset.editorId || "";
		if (!editorId || !window.tinymce || typeof tinymce.get !== "function") {
			return;
		}
		var editor = tinymce.get(editorId);
		var element =
			editor && typeof editor.getElement === "function"
				? editor.getElement()
				: null;
		if (!editor || !element || element.isConnected !== false) {
			return;
		}
		editor.remove();
		var configs = window.tinymce_editor_configs || {};
		if (configs[editorId] && typeof tinymce.init === "function") {
			tinymce.init(configs[editorId]);
		}
	}
	function initTinyMceSave(form) {
		form.addEventListener("submit", (event) => {
			if (form.ticketmailerUploading || form.dataset.ticketmailerSending) {
				event.preventDefault();
				return;
			}
			if (window.tinymce && typeof tinymce.triggerSave === "function") {
				tinymce.triggerSave();
			}
			form.dataset.ticketmailerSending = "true";
			showSendingOverlay();
			form.querySelectorAll('button[type="submit"]').forEach((button) => {
				button.disabled = true;
				button.setAttribute("aria-busy", "true");
				var buttonSpinner = document.createElement("span");
				buttonSpinner.className = "spinner-border spinner-border-sm me-2";
				buttonSpinner.setAttribute("aria-hidden", "true");
				button.prepend(buttonSpinner);
			});
			form
				.querySelectorAll(
					'.ticketmailer-actions button:not([type="submit"]), .ticketmailer-actions a',
				)
				.forEach((cancel) => {
					if (cancel.tagName === "BUTTON") {
						cancel.disabled = true;
					} else {
						// biome-ignore format: Canonical verifier requires single quotes here.
						cancel.classList.add('disabled');
						cancel.setAttribute("aria-disabled", "true");
						cancel.addEventListener("click", (cancelEvent) => {
							cancelEvent.preventDefault();
						});
					}
				});
		});
	}

	function showCopySuccess(message) {
		var toast =
			typeof glpi_toast_success === "function"
				? glpi_toast_success
				: window.glpi_toast_success;
		if (typeof toast === "function") {
			toast(message, undefined, { delay: 3000 });
		}
	}

	function applyTemplate(form, templateId, type) {
		if (!form) {
			return;
		}
		var solution = type === "solution";
		var url = solution
			? form.dataset.solutionTemplateUrl
			: form.dataset.followupTemplateUrl;
		var requestId = (form.ticketmailerTemplateRequestId || 0) + 1;
		form.ticketmailerTemplateRequestId = requestId;
		var ticket = form.querySelector('input[name="tickets_id"]');
		if (!url || !ticket || !Number(templateId)) {
			return;
		}
		var xhr;
		try {
			xhr = new XMLHttpRequest();
			var data = new FormData();
			data.append(
				solution ? "solutiontemplates_id" : "itilfollowuptemplates_id",
				templateId,
			);
			data.append("items_id", ticket.value);
			data.append("itemtype", "Ticket");
			xhr.open("POST", url);
			xhr.setRequestHeader("X-Requested-With", "XMLHttpRequest");
			var token = getAjaxCsrf(form);
			if (token) {
				xhr.setRequestHeader("X-Glpi-Csrf-Token", token);
			}
		} catch (error) {
			if (form.dataset.templateCopyFailed) {
				window.alert(form.dataset.templateCopyFailed);
			}
			return;
		}
		xhr.onload = () => {
			if (requestId !== form.ticketmailerTemplateRequestId) {
				return;
			}
			if (xhr.status < 200 || xhr.status >= 300) {
				if (form.dataset.templateCopyFailed) {
					window.alert(form.dataset.templateCopyFailed);
				}
				return;
			}
			try {
				var result = JSON.parse(xhr.responseText);
				var copyOperation;
				if (form.ticketmailerTemplateCopyQueue) {
					copyOperation = form.ticketmailerTemplateCopyQueue.then(() => {
						if (requestId !== form.ticketmailerTemplateRequestId) {
							return false;
						}
						return copyKnowledgeArticleContent(result.content || "");
					});
				} else {
					copyOperation = copyKnowledgeArticleContent(result.content || "");
				}
				if (typeof copyOperation.finally === "function") {
					form.ticketmailerTemplateCopyQueue = copyOperation.catch(() => {});
				}
				copyOperation
					.then(() => {
						if (requestId === form.ticketmailerTemplateRequestId && form.dataset.templateCopySucceeded) {
							showCopySuccess(form.dataset.templateCopySucceeded);
						}
					})
					.catch(() => {
						if (
							requestId === form.ticketmailerTemplateRequestId &&
							form.dataset.templateCopyFailed
						) {
							window.alert(form.dataset.templateCopyFailed);
						}
					});
			} catch (e) {
				if (form.dataset.templateCopyFailed) {
					window.alert(form.dataset.templateCopyFailed);
				}
			}
		};
		xhr.onerror = xhr.ontimeout = () => {
			if (
				requestId === form.ticketmailerTemplateRequestId &&
				form.dataset.templateCopyFailed
			) {
				window.alert(form.dataset.templateCopyFailed);
			}
		};
		try {
			xhr.send(data);
		} catch (error) {
			if (form.dataset.templateCopyFailed) {
				window.alert(form.dataset.templateCopyFailed);
			}
		}
	}

	function initTicketDetails(form) {
		const details = form.querySelector('[data-ticket-details]');
		if (!details) return;
		const fields = details.querySelector('[data-ticket-fields]');
		const error = details.querySelector('[role=alert]');
		const sender = form.elements.sender_entity;
		let busy = false;
		let blocked = details.dataset.blocked === '1';
		form.addEventListener('submit', event => {
			if (busy || blocked || !error.hidden) {
				event.preventDefault();
				event.stopImmediatePropagation();
				details.open = true;
				details.querySelector('summary').focus();
			}
		}, true);
		form.addEventListener('change', event => {
			const field = event.target;
			if (fields.contains(field)) field.dataset.edited = '1';
			const affectsPriority = ['details[urgency]', 'details[impact]'].includes(field.name)
				&& form.elements.namedItem('details[priority]')?.disabled;
			if (field !== sender && !affectsPriority && !['details[type]', 'details[itilcategories_id]'].includes(field.name)) return;
			const data = new FormData();
			appendRecipientContext(form, data);
			for (const select of fields.querySelectorAll('select')) {
				if (!select.disabled && select.hasAttribute('data-edited')) data.set(select.name, select.value);
			}
			busy = true;
			fields.inert = true;
			sender.disabled = true;
			queueAjax(form, (resolve, reject) => {
				data.set('_glpi_csrf_token', getAjaxCsrf(form));
				fetch(details.dataset.ticketDetails, {method: 'POST', body: data, headers: {
					'X-Requested-With': 'XMLHttpRequest', 'X-Glpi-Csrf-Token': getAjaxCsrf(form),
				}})
					.then(response => response.json()).then(resolve, reject);
			}).then(result => {
				if (!result.html) throw new Error('Missing ticket fields');
				setAjaxCsrf(form, result.csrf);
				fields.innerHTML = result.html;
				error.hidden = true;
				blocked = result.blocked;
				if (result.open) details.open = true;
			}).catch(() => {
				error.hidden = false;
				details.open = true;
			}).finally(() => {
				busy = false;
				fields.inert = false;
				sender.disabled = false;
				form.elements.namedItem(field.name)?.focus();
			});
		});
	}

	function initForm(form) {
		if (form.dataset.ticketmailerInitialized) {
			return;
		}
		form.dataset.ticketmailerInitialized = "true";
		initTicketDetails(form);
		if (form.dataset.proactive) window.ticketmailerProactiveImages(form, queueAjax, setAjaxCsrf, updateMailboxState);
		try {
			form.ticketmailerMailboxMatches = JSON.parse(
				form.dataset.mailboxMatches || "[]",
			);
		} catch (error) {
			form.ticketmailerMailboxMatches = [];
		}
		["set_waiting", "set_solved"].forEach((name) => {
			var status = form.querySelector('input[name="' + name + '"]');
			if (status) {
				status.addEventListener("change", () => {
					if (status.checked) {
						var other = form.querySelector(
							'input[name="' +
								(name === "set_waiting" ? "set_solved" : "set_waiting") +
								'"]',
						);
						if (other) {
							other.checked = false;
						}
					}
				});
			}
		});
		var newConversation = form.querySelector(
			"[data-ticketmailer-new-conversation]",
		);
		var subjectMarker = form.querySelector(
			"[data-ticketmailer-subject-marker]",
		);
		if (newConversation && subjectMarker) {
			var updateSubjectMarker = () => {
				subjectMarker.hidden = newConversation.checked;
                const warning = form.querySelector('[data-routing-warning]');
                if (warning) warning.hidden = !newConversation.checked;
			};
			newConversation.addEventListener("change", updateSubjectMarker);
			updateSubjectMarker();
		}
		recipients.mount(form);
		window.ticketmailerAttachments(form, getAjaxCsrf, setAjaxCsrf, updateMailboxState);
		bindEmailKnowledge(form);
		ensureTinyMce(form);
		initTinyMceSave(form);
	}

	function initForms(root = document) {
		root.querySelectorAll(".ticketmailer-compose").forEach(initForm);
		root.querySelectorAll("[data-ticketmailer-delivery]").forEach(initDelivery);
	}

	function initDelivery(delivery) {
				if (delivery.dataset.ticketmailerInitialized) {
					return;
				}
				delivery.dataset.ticketmailerInitialized = "true";
				// Apply UI switches only to the private form mounted in our modal.
                [['showAnswerTemplates', 'itilfollowuptemplates_id'], ['showFollowupSource', 'requesttypes_id']].forEach(([setting, name]) => {
                    if (delivery.dataset[setting] === "0") {
                        delivery.querySelector('[data-ticketmailer-panel="internal_note"] [name="' + name + '"]')
                            ?.closest('.form-field')?.remove();
                    }
                });
                var inputs = delivery.querySelectorAll("[data-delivery-mode]");
                if (delivery.dataset.initialMode) {
                    inputs.forEach((input) => {
                        input.checked = input.value === delivery.dataset.initialMode;
                    });
                }
				function selectMode() {
					var selected = delivery.querySelector("[data-delivery-mode]:checked");
					var selectedMode = selected ? selected.value : "email";
					inputs.forEach((input) => {
						var panel = delivery.querySelector(
							'[data-ticketmailer-panel="' + input.value + '"]',
						);
						if (panel) {
							panel.hidden = selectedMode !== input.value;
							panel.setAttribute(
								"aria-hidden",
								panel.hidden ? "true" : "false",
							);
						}
					});
					var modal =
						typeof delivery.closest === "function"
							? delivery.closest(".modal")
							: null;
					var title = modal ? modal.querySelector(".modal-title") : null;
					if (title) {
						title.textContent =
							selectedMode === "internal_note"
								? delivery.dataset.noteTitle
								: delivery.dataset.emailTitle;
					}
					var notePanel = delivery.querySelector(
						'[data-ticketmailer-panel="internal_note"]',
					);
					if (notePanel && !notePanel.ticketmailerPrepared &&
						typeof notePanel.querySelectorAll === "function") {
						notePanel.ticketmailerPrepared = true;
						notePanel
							.querySelectorAll('[id^="pending-reasons-setup-"]')
							.forEach((setup) => {
								setup.classList.remove("show");
								setup.setAttribute("aria-expanded", "false");
							});
						var nativeLayout = notePanel.querySelector("form > .row.mx-n3");
						if (nativeLayout && !nativeLayout.dataset.ticketmailerLayout) {
							nativeLayout.dataset.ticketmailerLayout = "true";
							var editorColumn = nativeLayout.children[0];
							var optionsColumn = nativeLayout.children[1];
							if (editorColumn && optionsColumn) {
								nativeLayout.classList.add("ticketmailer-note-layout");
								editorColumn.classList.add("ticketmailer-note-editor");
								optionsColumn.classList.add("ticketmailer-note-options");
								nativeLayout.prepend(optionsColumn);
								var optionsRow = optionsColumn.querySelector(":scope > .row");
								var solutionField = notePanel.querySelector(".ticketmailer-note-solution-template");
								if (optionsRow && solutionField) {
									optionsRow.append(solutionField);
								}
								var templateField = optionsRow
									?.querySelector('[name="itilfollowuptemplates_id"]')
									?.closest(".form-field");
								var sourceField = optionsRow
									?.querySelector('[name="requesttypes_id"]')
									?.closest(".form-field");
								var knowledgeField = optionsRow
									?.querySelector('button[name^="search_knowbaseitem_"]')
									?.closest(".form-field");
								var privateField = optionsRow
									?.querySelector('[name="is_private"]')
									?.closest(".form-field");
								var saveKnowledgeField = optionsRow
									?.querySelector('[name="_fup_to_kb"]')
									?.closest(".form-field");
								[templateField, sourceField].forEach((field) => {
									if (field) {
										field.classList.add("ticketmailer-note-meta");
									}
								});
								if (templateField) {
									var templateLabel =
										templateField.querySelector(":scope > label");
									var templateText =
										delivery.dataset.answerTemplatesLabel ||
										templateLabel?.querySelector("i")?.title ||
										(templateLabel ? templateLabel.textContent.trim() : "");
									var templateSelect = templateField.querySelector("select");
									var emptyTemplate = templateSelect
										? templateSelect.querySelector(
												'option[value="0"], option[value=""]',
											)
										: null;
									if (emptyTemplate && templateText) {
										emptyTemplate.textContent = templateText;
										if (!Number(templateSelect.value)) {
											var showTemplateLabel = () => {
												var currentEmptyTemplate = templateSelect.querySelector(
													'option[value="0"], option[value=""]',
												);
												var renderedTemplate = templateField.querySelector(
													".select2-selection__rendered",
												);
												if (
													currentEmptyTemplate && currentEmptyTemplate.textContent !== templateText
												) {
													currentEmptyTemplate.textContent = templateText;
												}
												if (renderedTemplate && renderedTemplate.textContent !== templateText) {
													renderedTemplate.textContent = templateText;
													renderedTemplate.title = templateText;
												}
											};
											new MutationObserver(showTemplateLabel).observe(
												templateField,
												{
													childList: true,
													subtree: true,
												},
											);
											showTemplateLabel();
										}
									}
								}
								if (knowledgeField) {
									knowledgeField.classList.add("ticketmailer-note-knowledge");
								}
								if (privateField) {
									privateField.classList.add("ticketmailer-note-private");
								}
								if (saveKnowledgeField) {
									saveKnowledgeField.remove();
									saveKnowledgeField = null;
								}
							}
						}
						var footer = notePanel.querySelector(".card-footer");
						var add = footer
							? footer.querySelector('button[name="add"]')
							: null;
						var pendingControl = footer
							? footer.querySelector('[id^="pending-reasons-control-"]')
							: null;
						if (
							footer &&
							add &&
							!footer.querySelector(".ticketmailer-note-cancel")
						) {
							var cancel = document.createElement("button");
							cancel.type = "button";
							cancel.className = "btn btn-secondary ticketmailer-note-cancel";
							cancel.textContent = delivery.dataset.cancelLabel;
							cancel.addEventListener("click", () => {
								var modal = delivery.closest(".modal");
								if (modal && typeof bootstrap !== "undefined") {
									bootstrap.Modal.getOrCreateInstance(modal).hide();
								} else if (delivery.dataset.closeTarget) {
									var inlineCancel = delivery.querySelector(
										'[data-bs-toggle="collapse"][data-bs-target="' +
											delivery.dataset.closeTarget +
											'"]',
									);
									if (inlineCancel) {
										inlineCancel.click();
									} else if (typeof bootstrap !== "undefined") {
										var collapse = document.querySelector(
											delivery.dataset.closeTarget,
										);
										if (collapse) {
											bootstrap.Collapse.getOrCreateInstance(collapse).hide();
										}
									}
								}
							});
							footer.classList.add("ticketmailer-note-actions");
							footer.prepend(cancel);
							if (pendingControl && delivery.dataset.canSetWaiting !== "1") {
								pendingControl.remove();
								pendingControl = null;
							}
							var pendingLabel = null;
							if (pendingControl) {
								pendingLabel =
									pendingControl.querySelector("label.form-switch");
								var pendingIcon = pendingLabel
									? pendingLabel.querySelector(":scope > i")
									: null;
								if (pendingLabel) {
									pendingLabel.classList.add(
										"form-check",
										"form-switch",
										"mb-0",
										"ticketmailer-status-toggle",
									);
									pendingLabel.title = delivery.dataset.waitingLabel;
									if (!pendingIcon) {
										pendingIcon = document.createElement("i");
									}
									pendingLabel.prepend(pendingIcon);
								}
								if (pendingIcon) {
									pendingIcon.className = "ti ti-player-pause";
									pendingIcon.setAttribute("aria-hidden", "true");
								}
								cancel.after(pendingControl);
							}
							if (delivery.dataset.canSetSolved === "1") {
								var solvedLabel = document.createElement("label");
								solvedLabel.className =
									"form-check form-switch mb-0 ticketmailer-note-solved ticketmailer-status-toggle";
								solvedLabel.title = delivery.dataset.solvedLabel;
								var solvedIcon = document.createElement("i");
								solvedIcon.className = "ti ti-circle-check";
								solvedIcon.setAttribute("aria-hidden", "true");
								var solvedInput = document.createElement("input");
								solvedInput.type = "checkbox";
								solvedInput.className = "form-check-input m-0";
								solvedInput.name = "_ticketmailer_set_solved";
								solvedInput.value = "1";
								var solvedText = document.createElement("span");
								solvedText.className = "visually-hidden";
								solvedLabel.append(solvedIcon, solvedInput, solvedText);
								solvedLabel.querySelector(".visually-hidden").textContent =
									delivery.dataset.solvedLabel;
								solvedLabel
									.querySelector("input")
									.addEventListener("change", function () {
										if (this.checked && pendingLabel) {
											var pending = pendingLabel.querySelector(
												'input[name="pending"][type="checkbox"]',
											);
											if (pending && pending.checked) {
												pending.checked = false;
												pending.dispatchEvent(
													new Event("change", { bubbles: true }),
												);
											}
										}
									});
								if (pendingLabel) {
									pendingLabel
										.querySelector('input[name="pending"][type="checkbox"]')
										?.addEventListener("change", function () {
											if (this.checked) {
												solvedLabel.querySelector("input").checked = false;
											}
										});
								}
								if (pendingControl) {
									pendingControl.after(solvedLabel);
								} else {
									cancel.after(solvedLabel);
								}
							}
							footer.append(add);
							footer
								.querySelectorAll(":scope > .input-group")
								.forEach((group) => {
									if (!group.children.length && !group.textContent.trim()) {
										group.remove();
									}
								});
						}
						[
							[
								typeof templateField !== "undefined" ? templateField : null,
								"ticketmailer-note-field-label",
							],
							[
								typeof sourceField !== "undefined" ? sourceField : null,
								"ticketmailer-note-field-label",
							],
							[
								typeof privateField !== "undefined" ? privateField : null,
								"ticketmailer-note-toggle-label",
							],
							[
								typeof saveKnowledgeField !== "undefined"
									? saveKnowledgeField
									: null,
								"ticketmailer-note-toggle-label",
							],
						].forEach((entry) => {
							var field = entry[0];
							var icon = field ? field.querySelector("label > i") : null;
							var label = field ? field.querySelector("label") : null;
							if (icon && label) {
								label.classList.add("ticketmailer-status-toggle");
							}
							if (icon && label && !label.querySelector("." + entry[1])) {
								var text = document.createElement("span");
								text.className = entry[1];
								text.textContent =
									icon.title ||
									icon.getAttribute("aria-label") ||
									icon.dataset.bsOriginalTitle ||
									"";
								label.append(text);
							}
						});
						if (
							footer &&
							typeof saveKnowledgeField !== "undefined" &&
							saveKnowledgeField
						) {
							footer.insertBefore(saveKnowledgeField, pendingControl || add);
						}
						var nativeUpload = notePanel.querySelector(
							'input[name="_uploader_filename[]"]',
						);
						if (nativeUpload) {
							var uploadContainer =
								nativeUpload.closest(".fileupload") ||
								nativeUpload.parentElement;
							uploadContainer?.classList.add(
								"ticketmailer-note-upload",
								"ticketmailer-attach",
							);
							if (
								uploadContainer &&
								!uploadContainer.querySelector(".ticketmailer-choose-files")
							) {
								nativeUpload.hidden = true;
								var chooseFiles = document.createElement("button");
								chooseFiles.type = "button";
								chooseFiles.className =
									"btn btn-secondary ticketmailer-choose-files";
								chooseFiles.textContent = delivery.dataset.chooseFilesLabel;
								chooseFiles.addEventListener("click", () => {
									nativeUpload.click();
								});
								uploadContainer.prepend(chooseFiles);
								var dropHelp = document.createElement("p");
								dropHelp.className = "ticketmailer-help";
								dropHelp.textContent = delivery.dataset.dropFilesLabel;
								uploadContainer.append(dropHelp);
							}
						}
						var template = notePanel.querySelector(
							'[name="itilfollowuptemplates_id"]',
						);
						template
							?.closest(".form-field")
							?.classList.add(
								"ticketmailer-note-meta",
								"ticketmailer-note-template",
							);
						notePanel
							.querySelector('[name="requesttypes_id"]')
							?.closest(".form-field")
							?.classList.add(
								"ticketmailer-note-meta",
								"ticketmailer-note-source",
							);
						notePanel
							.querySelector('[name="is_private"]')
							?.closest(".form-field")
							?.classList.add("ticketmailer-note-private");
						notePanel
							.querySelector('[name="_fup_to_kb"]')
							?.closest(".form-field")
							?.classList.add("ticketmailer-note-save-knowledge");
						var knowledge = notePanel.querySelector(
							'button[name^="search_knowbaseitem_"]',
						);
						if (knowledge) {
							knowledge
								.closest(".form-field")
								?.classList.add("ticketmailer-note-knowledge");
							knowledge.classList.add("ticketmailer-knowledge-search");
							if (!knowledge.dataset.ticketmailerLabelled) {
								knowledge.dataset.ticketmailerLabelled = "true";
								knowledge.querySelector("i")?.classList.add("me-1");
								knowledge.insertAdjacentText(
									"beforeend",
									delivery.dataset.knowledgeLabel,
								);
							}
							if (!knowledge.dataset.ticketmailerBound) {
								knowledge.dataset.ticketmailerBound = "true";
								knowledge.addEventListener(
									"click",
									() => {
										if (knowledge.dataset.ticketmailerOpening) {
											return;
										}
										knowledge.dataset.ticketmailerOpening = "true";
										var parentModal = delivery.closest(".modal");
										if (!parentModal && !delivery.closest(".ticketmailer-dock")) {
											delete knowledge.dataset.ticketmailerOpening;
											return;
										}
										var restoreDialogClosing = parentModal
											? preserveModalWhileOpeningKnowledge(parentModal)
											: () => {};
										var modalBindAttempts = 0;
										var bindCurrentKnowledgeModal = () => {
											if (parentModal) document.body.classList.add("modal-open");
											var knowledgeModal = document.getElementById(
												"modal_search_knowbaseitem",
											);
											if (!knowledgeModal) {
												modalBindAttempts += 1;
												if (modalBindAttempts < 25) {
													window.setTimeout(bindCurrentKnowledgeModal, 100);
												} else {
													delete knowledge.dataset.ticketmailerOpening;
													restoreDialogClosing();
												}
												return;
											}
											delete knowledge.dataset.ticketmailerOpening;
											restoreDialogClosing();
											bindKnowledgeModal(
												knowledgeModal,
												parentModal,
												delivery.dataset.knowledgeCopyFailed,
												delivery.dataset.knowledgeCopySucceeded,
											);
										};
										bindCurrentKnowledgeModal();
									},
									true,
								);
							}
						}
					}
				}
				inputs.forEach((input) => {
					input.addEventListener("change", selectMode);
				});
				selectMode();
	}
	$(document).on(
		"change",
		'.ticketmailer-compose [name="itilfollowuptemplates_id"], ' +
			'.ticketmailer-compose [name="solutiontemplates_id"], ' +
			'.ticketmailer-note-solution-template [name="solutiontemplates_id"]',
		function () {
			// Both modes copy template text using the same ticket-scoped endpoint.
			var form = this.form;
			if (typeof this.closest === "function" && this.closest(".ticketmailer-note-solution-template")) {
				form = this.closest("[data-ticketmailer-delivery]").querySelector(".ticketmailer-compose");
			}
			applyTemplate(
				form,
				this.value,
				this.name === "solutiontemplates_id" ? "solution" : "answer",
			);
		},
	);
	document.addEventListener("DOMContentLoaded", () => initForms());
	document.addEventListener("ticketmailer:compose-mounted", event => initForms(event.target));
	// GLPI can replace the ticket tab without emitting our mount event.
	$(document).ajaxComplete((event, xhr, settings) => {
		if (settings?.dataType === "json" || settings?.dataType === "script") return;
		initForms();
	});
})();
