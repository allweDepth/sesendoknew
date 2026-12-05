/* Shared notification, confirmation and input dialog for the authenticated workspace. */
const DialogEngine = {
	active: false,

	show({
		title = "Konfirmasi",
		message = "Yakin?",
		approveText = "Ya",
		cancelText = "Batal",
		icon = null,
		onApprove = null,
		notice = false,
		input = null,
	} = {}) {
		const modal = $("#globalDialog");
		if (this.active || !modal.length) return Promise.resolve(input ? null : false);
		this.active = true;

		return new Promise((resolve) => {
			const approve = modal.find(".approve");
			const cancel = modal.find(".cancel");
			const form = modal.find("form");
			const field = form.find("input");
			const titleNode = modal.find("#dialogTitle").text(title);
			const error = modal.find("#dialogError");
			const focused = document.activeElement;
			let result = input ? null : false;
			let busy = false;

			if (icon) titleNode.prepend($("<i>").addClass(icon + " icon").attr("aria-hidden", "true"));
			modal.find("#dialogMessage").text(message);
			approve.find(".btn-text").text(approveText);
			approve.toggleClass("red", !notice && !input).toggleClass("primary", Boolean(notice || input));
			cancel.find(".btn-text").text(cancelText);
			cancel.prop("hidden", notice);
			form.prop("hidden", !input);
			form.find("label").text(input?.label ?? "");
			field.attr({
				type: input?.type || "text",
				min: input?.min ?? null,
				max: input?.max ?? null,
			}).val(input?.value ?? "");
			field.prop("required", Boolean(input?.required));
			error.prop("hidden", true).text("");
			approve.prop("disabled", false).removeClass("loading");
			cancel.prop("disabled", false);
			modal.attr("role", notice ? "alertdialog" : "dialog");

			form.off("submit.workspaceDialog").on("submit.workspaceDialog", (event) => {
				event.preventDefault();
				approve.trigger("click");
			});
			modal.off("keydown.workspaceDialog").on("keydown.workspaceDialog", (event) => {
				if (event.key === "Escape" && !busy) {
					event.preventDefault();
					modal.modal("hide");
				}
			});

			modal.modal({
				closable: false,
				allowMultiple: true,
				autofocus: false,
				transition: "fade up",
				duration: 180,
				onVisible() {
					(input ? field : notice ? approve : cancel).trigger("focus");
				},
				onApprove() {
					if (busy || (input && !field[0].reportValidity())) return false;
					const value = input ? field.val() : true;
					if (!onApprove) {
						result = value;
						return true;
					}
					busy = true;
					approve.addClass("loading").prop("disabled", true);
					cancel.prop("disabled", true);
					error.prop("hidden", true);
					Promise.resolve().then(() => onApprove(value)).then(() => {
						result = value;
						modal.modal("hide");
					}).catch((failure) => {
						busy = false;
						approve.removeClass("loading").prop("disabled", false);
						cancel.prop("disabled", false);
						error.text(failure?.message || "Tindakan belum berhasil. Silakan coba lagi.").prop("hidden", false);
						approve.trigger("focus");
					});
					return false;
				},
				onDeny() { return !busy; },
				onHidden: () => {
					this.active = false;
					modal.off(".workspaceDialog");
					form.off(".workspaceDialog");
					field.val("");
					if (focused?.isConnected) focused.focus({ preventScroll: true });
					resolve(result);
				},
			}).modal("show");
		});
	},

	ask(message, options = {}) {
		return this.show({ ...options, message });
	},

	notice(message, options = {}) {
		return this.show({ title: "Pemberitahuan", approveText: "Tutup", ...options, message, notice: true });
	},

	promptValue(message, input, options = {}) {
		return this.show({ approveText: "Lanjutkan", ...options, message, input });
	},
};
