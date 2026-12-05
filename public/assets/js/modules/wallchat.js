/** Wall posts and comments. */
class WallchatModule {
	init() {
		this.form = document.querySelector("#formPost");
		if (!this.form || window.activeWallchat?.form === this.form) return;
		window.activeWallchat?.destroy();
		window.activeWallchat = this;
		this.createModal = $("#wallPostModal").modal({
			onHidden: () => this.form.querySelector("#wallPreviewVideo").pause(),
		});
		this.editForm = document.querySelector("#editPostForm");
		this.editModal = $("#editPostModal").modal({ onHide: () => this.clearEditPreview() });
		this.themeDropdown = $(this.form.elements.theme).dropdown({ onChange: (value) => this.previewTheme(value, this.createModal[0]) });
		this.editTheme = $("#editPostForm [name=theme]").dropdown({ onChange: (value) => this.previewTheme(value, this.editModal[0]) });
		this.bindEvents();
	}

	bindEvents() {
		$(document).off(".wallComposer")
			.on("click.wallComposer", "#openComposer", () => this.createModal.modal("show"))
			.on("click.wallComposer", "#chooseWallFile", () => this.form.elements.file.click())
			.on("click.wallComposer", "#removeWallFile", () => {
				this.form.elements.file.value = "";
				this.previewFile();
			})
			.on("change.wallComposer", "#wallPostFile", () => this.previewFile())
			.on("submit.wallComposer", "#formPost", (event) => this.publish(event));

		$(document)
			.on("click.wallComposer", ".btnEditFeed", (event) => this.openEdit(event.currentTarget))
			.on("click.wallComposer", "#chooseWallEditFile", () => this.editForm.elements.file.click())
			.on("change.wallComposer", "#wallEditFile", () => {
				if (this.editForm.elements.file.files.length) this.editForm.elements.remove_attachment.value = "0";
				this.renderEditAttachment();
			})
			.on("click.wallComposer", "#removeWallEditFile", () => {
				this.editForm.elements.file.value = "";
				this.editForm.elements.remove_attachment.value = "1";
				this.renderEditAttachment();
			})
			.on("click.wallComposer", "#resetWallEditFile", () => {
				this.editForm.elements.file.value = "";
				this.editForm.elements.remove_attachment.value = "0";
				this.renderEditAttachment();
			})
			.on("submit.wallComposer", "#editPostForm", (event) => this.saveEdit(event));
		// komentar feed
		$(document).on("submit.wallComposer", ".formComment", (e) => {
			e.preventDefault();

			const form = $(e.currentTarget);

			const feedId = form.data("id");

			const content = form.find('input[name="content"]').val();

			window.Ajax.request({
				url: "/wallchat/comment",
				method: "POST",
				data: {
					feed_id: feedId,
					content: content,
				},

				success: () => {
					form.find("input").val("");
					this.reloadFeed();
				},
			});
		});
		// delete feed
		$(document).on("click.wallComposer", ".btnDeleteFeed", async (e) => {
			const button = e.currentTarget;
			const id = $(button).data("id");
			const kind = button.dataset.kind === "comment" ? "komentar" : "posting";
			if (!await DialogEngine.ask(`Hapus ${kind} ini?`, { title: `Hapus ${kind}`, approveText: "Hapus" })
				|| !button.isConnected) return;

			window.Ajax.request({
				url: "/wallchat/delete",
				method: "POST",
				data: {
					id: id,
				},

				success: () => {
					this.reloadFeed();
				},
			});
		});
	}
	openEdit(button) {
		const form = this.editForm;
		form.reset();
		const comment = button.dataset.kind === "comment";
		form.elements.id.value = button.dataset.id;
		form.elements.content.value = button.dataset.content;
		form.elements.content.maxLength = comment ? 1000 : 5000;
		document.querySelector("#wallEditTitle").textContent = comment ? "Edit komentar" : "Edit posting";
		form.querySelector("label[for=wallEditText]").textContent = comment ? "Isi komentar" : "Isi posting";
		document.querySelector("#wallEditThemeField").hidden = comment;
		this.editTheme.dropdown("set selected", button.dataset.theme || "default");
		const article = button.closest(".social-post");
		this.editExistingMedia = comment ? null : article.querySelector(".post-media img, .post-media video, .post-media .download-wall-file");
		this.editHasAttachment = !comment && (button.dataset.hasAttachment === "1" || Boolean(this.editExistingMedia));
		form.querySelector("#wallEditAttachment").hidden = comment;
		form.elements.file.disabled = comment;
		document.querySelector("#wallEditFeedback").hidden = true;
		this.renderEditAttachment();
		this.editModal.modal("show");
	}

	clearEditPreview() {
		const preview = this.editForm.querySelector("#wallEditPreview");
		preview.querySelector("video")?.pause();
		preview.replaceChildren();
		if (this.editPreviewUrl) URL.revokeObjectURL(this.editPreviewUrl);
		this.editPreviewUrl = null;
	}

	renderEditAttachment() {
		this.clearEditPreview();
		const form = this.editForm;
		const preview = form.querySelector("#wallEditPreview");
		let file = form.elements.file.files[0];
		const removed = form.elements.remove_attachment.value === "1";
		const tooLarge = file?.size > 3 * 1024 * 1024;
		if (tooLarge) {
			form.elements.file.value = "";
			file = undefined;
		}
		form.querySelector("#wallEditFileStatus").textContent = tooLarge ? "Lampiran maksimal 3 MB."
			: file ? file.name : removed ? "Lampiran akan dihapus setelah disimpan."
			: this.editHasAttachment && !this.editExistingMedia ? "File lampiran lama tidak tersedia." : "Maks. 3 MB";
		form.querySelector("#chooseWallEditFile span").textContent = this.editHasAttachment && !removed ? "Ganti file" : "Pilih lampiran";
		form.querySelector("#removeWallEditFile").hidden = !this.editHasAttachment || removed || Boolean(file);
		form.querySelector("#resetWallEditFile").hidden = !removed && !file;

		let media = null;
		if (file && file.type.startsWith("image/")) {
			media = document.createElement("img");
			media.alt = "Pratinjau gambar baru";
		} else if (file && file.type.startsWith("video/")) {
			media = document.createElement("video");
			media.controls = media.playsInline = true;
		} else if (!file && this.editExistingMedia) {
			media = this.editExistingMedia.cloneNode(true);
			if (media instanceof HTMLImageElement) media.loading = "eager";
		}
		preview.hidden = !media;
		preview.classList.toggle("is-pending-removal", removed);
		if (media) {
			if (file) {
				this.editPreviewUrl = URL.createObjectURL(file);
				media.src = this.editPreviewUrl;
			}
			preview.append(media);
		}
		this.editModal.modal("refresh");
	}

	saveEdit(event) {
		event.preventDefault();
		const form = event.currentTarget;
		const button = document.querySelector("#savePostEdit");
		const notice = document.querySelector("#wallEditFeedback");
		if (button.disabled) return;
		button.disabled = true;
		button.classList.add("loading");
		notice.hidden = true;
		window.Ajax.request({
			url: "/wallchat/update", method: "POST", data: new FormData(form),
			processData: false, contentType: false, silent: true,
			success: () => {
				this.editModal.modal("hide");
				this.reloadFeed();
			},
			error: (response) => {
				notice.textContent = response.message;
				notice.hidden = false;
			},
			complete: () => {
				button.disabled = false;
				button.classList.remove("loading");
			},
		});
	}

	previewTheme(theme, modal) {
		const themes = ["ocean", "sunset", "forest", "midnight"];
		for (const name of themes) modal.classList.toggle("theme-" + name, name === theme);
	}

	previewFile() {
		this.releasePreview();
		const field = this.form.elements.file;
		const file = field.files[0];
		const tooLarge = file && file.size > 3 * 1024 * 1024;
		this.feedback(tooLarge ? "Lampiran maksimal 3 MB." : "");
		const preview = this.form.querySelector("#wallFilePreview");
		preview.hidden = !file || tooLarge;
		if (tooLarge) field.value = "";
		if (preview.hidden) return;
		preview.querySelector("#wallFileName").textContent = file.name;
		const target = file.type.startsWith("image/") ? "#wallPreviewImage"
			: file.type.startsWith("video/") ? "#wallPreviewVideo" : null;
		if (!target) return;
		const media = preview.querySelector(target);
		this.previewUrl = URL.createObjectURL(file);
		media.src = this.previewUrl;
		media.hidden = false;
	}

	releasePreview() {
		for (const media of this.form.querySelectorAll("#wallPreviewImage, #wallPreviewVideo")) {
			if (media instanceof HTMLVideoElement) media.pause();
			media.removeAttribute("src");
			media.hidden = true;
		}
		if (this.previewUrl) URL.revokeObjectURL(this.previewUrl);
		this.previewUrl = null;
	}

	feedback(message) {
		const notice = this.form.querySelector("#wallPostFeedback");
		notice.textContent = message;
		notice.hidden = !message;
	}

	publish(event) {
		event.preventDefault();
		const button = document.querySelector("#publishWallPost");
		if (button.disabled) return;
		if (!this.form.elements.content.value.trim() && !this.form.elements.file.files.length) {
			this.feedback("Tulis isi posting atau pilih lampiran.");
			return;
		}
		button.disabled = true;
		button.classList.add("loading");
		this.feedback("");
		window.Ajax.request({
			url: "/wallchat/store", method: "POST", data: new FormData(this.form),
			processData: false, contentType: false, silent: true,
			success: (response) => {
				if (!this.form.isConnected) return;
				this.form.reset();
				this.themeDropdown.dropdown("set selected", "ocean");
				this.previewFile();
				this.createModal.modal("hide");
				window.Toast?.success?.(response.message);
				this.reloadFeed();
			},
			error: (response) => this.feedback(response.message),
			complete: () => {
				button.disabled = false;
				button.classList.remove("loading");
			},
		});
	}

	reloadFeed() {
		const feed = document.querySelector("#feedContainer");
		if (!feed || !this.form.isConnected) return;
		fetch("/wallchat/feed", { headers: { "X-Requested-With": "XMLHttpRequest" } })
			.then((response) => response.ok ? response.text() : Promise.reject())
			.then((html) => { if (feed.isConnected) $(feed).html(html); })
			.catch(() => { if (feed.isConnected) window.Toast?.error?.("Wall gagal dimuat. Silakan muat ulang halaman."); });
	}

	destroy() {
		$(document).off(".wallComposer");
		this.releasePreview();
		this.clearEditPreview();
		for (const modal of [this.createModal, this.editModal]) modal.modal("hide").modal("destroy").remove();
		if (window.activeWallchat === this) window.activeWallchat = null;
	}
}
