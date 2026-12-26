(() => {
	"use strict";

	const labels = {
		utama: "Sasaran dan Indikator Kinerja",
		indikator_tambahan: "Indikator Kinerja Tambahan",
		ikk: "Indikator Kinerja Kunci",
		geografi: "Aspek Geografi",
		demografi: "Aspek Demografi",
		geografi_demografi: "Aspek Geografi dan Demografi",
		lainnya: "Indikator Lainnya",
	};
	const indicatorTypeLabels = {
		utama: "IKU",
		kunci: "IKK",
		tambahan: "Tambahan",
		geografi: "Geografi",
		demografi: "Demografi",
		geografi_demografi: "Geografi/Demografi",
		lainnya: "Lainnya",
	};
	const sectionByIndicatorType = {
		utama: "utama",
		kunci: "ikk",
		tambahan: "indikator_tambahan",
		geografi: "geografi",
		demografi: "demografi",
		geografi_demografi: "geografi_demografi",
		lainnya: "lainnya",
	};

	const esc = value => $("<span>").text(String(value ?? "")).html();
	const renderCellValue = value => esc(value === null || value === undefined || value === "" ? "-" : value);
	const emptyRow = columns => `<tr>${'<td class="center aligned">-</td>'.repeat(columns)}</tr>`;
	const money = value => new Intl.NumberFormat("id-ID", { maximumFractionDigits: 0 }).format(Number(value || 0));

	class PerjanjianKinerjaWorkspace {
		constructor(root) {
			this.root = root;
			this.id = Number(root.dataset.documentId);
			this.canEdit = root.dataset.canEdit === "1";
			this.csrf = root.dataset.csrf || "";
			this.data = JSON.parse(root.querySelector("[data-pk-workspace-data]")?.textContent || "{}");
			this.modal = $(root).find("[data-pk-detail-modal]");
		}

		init() {
			this.initCalendars();
			this.render();
			this.bind();
		}

		initCalendars() {
			const pad = value => String(value).padStart(2, "0");
			$(this.root).find(".pk-calendar").each((_, element) => {
				const calendar = $(element);
				calendar.calendar({
					type: "date",
					firstDayOfWeek: 1,
					formatter: { date: date => date ? `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}` : "" },
				});
				const value = calendar.find("input").val();
				const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(String(value || ""));
				if (match) calendar.calendar("set date", new Date(Number(match[1]), Number(match[2]) - 1, Number(match[3])), false, false);
			});
		}

		render() {
			this.renderStructures();
			this.renderSecondParty();
			this.renderSummary();
			this.renderSections();
			this.renderBudget();
			this.populateDetailOptions();
			this.renderBasisWarning();
			this.renderReadiness();
			if (!this.canEdit) $(this.root).find("[data-pk-header-form] input, [data-pk-header-form] select, [data-pk-header-form] textarea").prop("disabled", true);
			$(this.root).find(".ui.dropdown").dropdown();
		}

		renderStructures() {
			const select = $(this.root).find("[data-pk-structures]");
			const selected = String(this.data.agreement.pihak_pertama_struktur_id || "");
			select.html(`<option value="">Pilih pihak pertama</option>${(this.data.structures || []).map(row =>
				`<option value="${Number(row.id)}" ${String(row.id) === selected ? "selected" : ""}>${esc(row.nama_jabatan)} — ${esc(row.nama_pegawai)}</option>`
			).join("")}`);
			select.dropdown("refresh").dropdown("set selected", selected);
		}

		renderSecondParty() {
			const select = $(this.root).find("[data-pk-second-party]");
			const selected = String(this.data.agreement.pihak_kedua_ref || "");
			const structures = (this.data.secondStructures || this.data.structures || []).map(row =>
				`<option value="struktur:${Number(row.id)}">${esc(row.nama_jabatan)} — ${esc(row.nama_pegawai)}</option>`
			).join("");
			const officials = (this.data.regionalOfficials || []).map(row =>
				`<option value="${row.id ? `wilayah:${Number(row.id)}` : `wilayah-role:${esc(row.jenis_pimpinan)}`}">${esc(row.jabatan)} — ${esc(row.nama_pegawai || "data belum diisi")}${row.is_inherited ? ` (data ${esc(row.tahun_sumber)})` : ""}</option>`
			).join("");
			select.html(`<option value="">Tidak dipilih</option>${structures ? `<optgroup label="Struktur jabatan">${structures}</optgroup>` : ""}${officials ? `<optgroup label="Pimpinan wilayah">${officials}</optgroup>` : ""}`);
			select.dropdown("refresh").dropdown("set selected", selected);
		}

		autoSelectSupervisor() {
			const id = Number($(this.root).find("[data-pk-structures]").val());
			const first = (this.data.structures || []).find(row => Number(row.id) === id);
			let secondRef = "";
			if (first?.parent_id) {
				const parentExists = (this.data.secondStructures || this.data.structures || []).some(row => Number(row.id) === Number(first.parent_id));
				if (parentExists) secondRef = `struktur:${Number(first.parent_id)}`;
			}
			if (!secondRef && first && /kepala|direktur/i.test(first.nama_jabatan || "")) {
				const head = (this.data.regionalOfficials || []).find(row => row.jenis_pimpinan === "kepala");
				if (head) secondRef = `wilayah:${Number(head.id)}`;
			}
			if (secondRef) $(this.root).find("[data-pk-second-party]").dropdown("set selected", secondRef);
		}

		renderSummary() {
			const budget = this.data.budget || { rows: [], total: 0 };
			const rows = this.data.details || [];
			const cards = [
				["Basis Anggaran", String(this.data.agreement.jenis_anggaran || "dpa").toUpperCase()],
				["Baris Kinerja", rows.length],
				[budget.is_draft ? "Total Pagu DPA Draf" : "Total Pagu", `Rp ${money(budget.total)}`],
			];
			$(this.root).find("[data-pk-summary]").html(cards.map(([label, value]) =>
				`<div class="card"><div class="content"><div class="ui tiny grey text">${esc(label)}</div><div class="ui header">${esc(value)}</div></div></div>`
			).join(""));
		}

		renderSections() {
			const groups = this.data.details || [];
			const displayPrograms = row => {
				const programs = row.program_pendukung || [];
				if (programs.length < 2) return renderCellValue(row.program_kegiatan);
				return `<details><summary>${programs.length} program · ${Number(row.jumlah_kegiatan_pendukung)} kegiatan</summary>
					<ul>${programs.map(program => `<li>${esc(program)}</li>`).join("")}</ul></details>`;
			};
			const displayBudget = row => {
				const unassigned = Number(row.anggaran) === 0
					&& ["renja", "rka", "dpa", "dppa"].includes(row.sumber_anggaran)
					&& !String(row.kd_sub_keg ?? "").trim()
					&& !String(row.program_kegiatan ?? "").trim();
				return row.anggaran == null || row.anggaran === "" || unassigned ? "-" : `Rp ${money(row.anggaran)}`;
			};
			const displaySubactivities = row => {
				const items = row.rincian_pagu || [];
				if (!items.length) return renderCellValue(row.nama_sub_kegiatan || row.kd_sub_keg);
				const label = row.kd_sub_keg ? renderCellValue(row.nama_sub_kegiatan) : `${items.length} subkegiatan`;
				const detail = items.map(sub => `<li>
					<strong>${esc(sub.kd_sub_keg)}</strong> ${sub.uraian !== sub.kd_sub_keg ? esc(sub.uraian) : ""}
					<br><small>${esc(sub.kode_program)} ${esc(sub.nama_program || "")}<br>
					${esc(sub.kode_kegiatan)} ${esc(sub.nama_kegiatan || "")} · Rp ${money(sub.anggaran)}</small></li>`).join("");
				return `<details><summary>${label}</summary><ul>${detail}</ul></details>`;
			};
			const root = $(this.root).find("[data-pk-sections]");
			const note = groups.some(row => row.rincian_pagu?.length)
				? '<p>Pagu dukungan adalah referensi bersama. Total DPA menghitung setiap subkegiatan satu kali.</p>' : "";
			root.html(note + Object.entries(labels).map(([key, label]) => {
				const rows = groups.filter(row => row.bagian === key);
				return `<section class="pk-section" data-section="${key}">
					<div class="pk-section-heading"><h3 class="ui header pk-category-title">${esc(label)} <span class="ui mini label">${rows.length}</span></h3>
					${this.canEdit ? `<button class="ui mini basic teal button" type="button" data-pk-add-section="${key}"><i class="plus icon"></i>Tambah Baris</button>` : ""}</div>
					<div class="pk-section-table"><table class="ui celled striped compact table"><thead><tr>
						<th>No.</th><th>Sasaran / Aspek</th><th>Indikator Kinerja</th><th>Target</th><th>Satuan</th><th>Program / Kegiatan</th><th>Sub Kegiatan</th><th>Pagu Dukungan</th>${this.canEdit ? "<th>Aksi</th>" : ""}
					</tr></thead><tbody>${rows.length ? rows.map(row => `<tr>
						<td>${renderCellValue(row.nomor_urut)}</td><td>${renderCellValue(row.sasaran_kinerja)}</td><td>${renderCellValue(row.indikator_kinerja)}</td>
						<td>${renderCellValue(row.target)}</td><td>${renderCellValue(row.satuan)}</td><td>${displayPrograms(row)}</td>
						<td>${displaySubactivities(row)}</td><td>${displayBudget(row)}</td>
						${this.canEdit ? `<td class="actions"><div class="ui mini basic buttons">
							<button class="ui blue button" type="button" data-pk-edit="${Number(row.id)}" title="Edit"><i class="edit icon"></i></button>
							<button class="ui red button" type="button" data-pk-delete="${Number(row.id)}" title="Hapus"><i class="trash icon"></i></button>
						</div></td>` : ""}
					</tr>`).join("") : emptyRow(this.canEdit ? 9 : 8)}</tbody></table></div>
				</section>`;
			}).join(""));
		}

		renderBudget() {
			const budget = this.data.budget || { rows: [], total: 0 };
			const body = budget.rows?.length ? budget.rows.map((row, index) =>
				`<tr><td>${index + 1}</td><td>${renderCellValue(row.kode_program)}</td><td>${renderCellValue(row.program_kegiatan)}</td><td class="right aligned">${row.anggaran == null || row.anggaran === "" ? "-" : `Rp ${money(row.anggaran)}`}</td></tr>`
			).join("") : emptyRow(4);
			$(this.root).find("[data-pk-budget]").html(`<div class="pk-section-table"><table class="ui celled striped table"><thead><tr><th>No.</th><th>Kode Program</th><th>Program</th><th class="right aligned">Pagu</th></tr></thead><tbody>${body}${budget.rows?.length ? `<tr class="pk-budget-total"><td colspan="3" class="right aligned">TOTAL PAGU</td><td class="right aligned">Rp ${money(budget.total)}</td></tr>` : ""}</tbody></table></div>`);
			const approval = budget.approval;
			if (budget.is_draft) $(this.root).find("[data-pk-budget]").prepend('<div class="ui tiny warning message">Pagu berikut berasal dari rincian draf dan dihitung satu kali per subkegiatan.</div>');
			else if (approval) $(this.root).find("[data-pk-budget]").prepend(`<div class="ui tiny positive message">Dokumen disahkan: ${esc(approval.nomor)} · ${esc(approval.tanggal)}</div>`);
			else $(this.root).find("[data-pk-budget]").prepend('<div class="ui tiny warning message">Pagu menggunakan rincian yang disetujui dan dikunci; nomor pengesahan belum tersedia.</div>');
		}

		renderBasisWarning() {
			const count = Number(this.data.misalignedRows || 0);
			const warning = $(this.root).find("[data-pk-basis-warning]");
			warning.html(count ? `<div class="ui warning message">Basis anggaran dokumen telah berubah. ${count} baris masih memakai sumber DPA/DPPA yang berbeda; edit baris tersebut sebelum ekspor PDF.</div>` : "");
		}

		renderReadiness() {
			const readiness = this.data.readiness || {};
			const warnings = readiness.warnings || [];
			const counts = [
				`IKU ${Number(readiness.ikuCount || 0)} (${Number(readiness.finalizedIkuCount || 0)} ditetapkan/reviu)`,
				`DPA ${Number(readiness.dpa?.rows || 0)} rincian`,
				`DPPA ${Number(readiness.dppa?.rows || 0)} rincian`,
				`Pihak pertama ${readiness.firstSignatoryAvailable ? "tersedia" : "belum tersedia"}`,
				`Pihak kedua ${readiness.secondSignatoryAvailable ? "tersedia" : "belum tersedia"}`,
			].join(" · ");
			const list = warnings.length ? `<ul class="list">${warnings.map(item => `<li>${esc(item)}</li>`).join("")}</ul>` : "";
			const style = warnings.length ? "warning" : "positive";
			$(this.root).find("[data-pk-readiness]").html(`<div class="ui ${style} message"><div class="header">Kesiapan data tahun ${esc(readiness.year || this.data.year)}</div><p>${esc(counts)}</p>${list}</div>`);
		}

		populateDetailOptions() {
			const form = this.modal.find("[data-pk-detail-form]");
			form.find('[name="bagian"]').html(Object.entries(labels).map(([value, label]) => `<option value="${value}">${esc(label)}</option>`).join(""));
			form.find('[name="iku_id"]').html(`<option value="">Pilih indikator kinerja (opsional)</option>${(this.data.ikus || []).map(row =>
				`<option value="${Number(row.id)}" data-kind="${esc(row.jenis_indikator || "utama")}" data-title="${esc(row.nama_indikator)}" data-unit="${esc(row.satuan)}" data-target="${esc(row.target_tahun_ini)}">${esc(indicatorTypeLabels[row.jenis_indikator] || "Lainnya")} · ${esc(row.kode_iku)} — ${esc(row.nama_indikator)} · target ${esc(row.target_tahun_ini ?? "—")}</option>`
			).join("")}`);
			form.find('[name="pohon_kinerja_id"]').html(`<option value="">Pilih Pohon Kinerja (opsional)</option>${(this.data.nodes || []).map(row =>
				`<option value="${Number(row.id)}" data-title="${esc(row.uraian_kinerja)}" data-indicator="${esc(row.indikator)}" data-unit="${esc(row.satuan)}" data-target="${esc(row.target)}" data-iku="${Number(row.iku_id || 0)}">${esc(row.kode_kinerja)} — ${esc(row.uraian_kinerja)}</option>`
			).join("")}`);
			form.find('[name="kd_sub_keg"]').html(`<option value="">Pilih sub kegiatan (opsional)</option>${(this.data.subactivities || []).map(row =>
				`<option value="${esc(row.kd_sub_keg)}">${esc(row.kd_sub_keg)} — ${esc(row.uraian)}</option>`
			).join("")}`);
			form.find("select").each(function() {
				const select = $(this);
				const selected = select.val();
				select.closest(".ui.dropdown").dropdown("refresh").dropdown("set selected", selected);
			});
		}

		bind() {
			$(this.root).off(".pkWorkspace")
				.on("click.pkWorkspace", "[data-pk-export]", () => {
					const path = `/sakip/perjanjian_kinerja_pdf?id=${encodeURIComponent(this.id)}`;
					window.open(window.appUrl ? window.appUrl(path) : path, "_blank", "noopener");
				})
				.on("submit.pkWorkspace", "[data-pk-header-form]", event => {
					event.preventDefault();
					if (!this.canEdit) return;
					this.submit("save_header", this.formValues(event.currentTarget));
				})
				.on("change.pkWorkspace", "[data-pk-structures]", () => this.autoSelectSupervisor())
				.on("click.pkWorkspace", "[data-pk-add], [data-pk-add-section]", event => {
					const section = event.currentTarget.dataset.pkAddSection || "utama";
					this.openDetail(null, section);
				})
				.on("click.pkWorkspace", "[data-pk-edit]", event => {
					const row = (this.data.details || []).find(item => Number(item.id) === Number(event.currentTarget.dataset.pkEdit));
					if (row) this.openDetail(row, row.bagian);
				})
				.on("click.pkWorkspace", "[data-pk-delete]", event => this.deleteDetail(Number(event.currentTarget.dataset.pkDelete)));
		}

		bindModalEvents() {
			this.modal.off(".pkWorkspace")
				.on("click.pkWorkspace", "[data-pk-modal-close]", () => this.modal.modal("hide"))
				.on("click.pkWorkspace", "[data-pk-detail-save]", () => {
					if (!this.canEdit) return;
					const form = this.modal.find("[data-pk-detail-form]")[0];
					const values = this.formValues(form);
					const id = Number(values.id || 0);
					delete values.id;
					this.submit(id ? "edit_detail" : "add_detail", values, id || null, true);
				})
				.on("change.pkWorkspace", '[data-pk-detail-form] [name="iku_id"], [data-pk-detail-form] [name="pohon_kinerja_id"]', event => this.autofill(event.target))
				.on("change.pkWorkspace", '[data-pk-detail-form] [name="sumber_anggaran"]', event => {
					const selected = $(event.currentTarget).val();
					const basis = String(this.data.agreement.jenis_anggaran || "dpa");
					if (["dpa", "dppa"].includes(selected) && selected !== basis) {
						$(event.currentTarget).dropdown("set selected", basis);
						this.message(this.modal.find("[data-pk-detail-message]"), `Sumber anggaran baris harus mengikuti basis ${basis.toUpperCase()} dokumen.`, "warning");
					}
				});
		}

		autofill(select) {
			const selected = select.options[select.selectedIndex];
			if (!selected?.value) return;
			const form = this.modal.find("[data-pk-detail-form]");
			const isNode = select.name === "pohon_kinerja_id";
			const title = selected.dataset.title || "";
			if (isNode) {
				form.find('[name="sasaran_kinerja"]').val(title);
				form.find('[name="indikator_kinerja"]').val(selected.dataset.indicator || title);
				form.find('[name="satuan"]').val(selected.dataset.unit || "");
				form.find('[name="target"]').val(selected.dataset.target || "");
			} else {
				form.find('[name="sasaran_kinerja"]').val(title);
				form.find('[name="indikator_kinerja"]').val(title);
				form.find('[name="satuan"]').val(selected.dataset.unit || "");
				form.find('[name="target"]').val(selected.dataset.target || "");
				const section = sectionByIndicatorType[selected.dataset.kind];
				if (section) form.find('[name="bagian"]').dropdown("set selected", section);
			}
		}

		openDetail(row, section = "utama") {
			if (!this.canEdit) return;
			const form = this.modal.find("[data-pk-detail-form]");
			form[0].reset();
			form.find('[name="id"]').val(row?.id || "");
			for (const [key, value] of Object.entries(row || {})) {
				if (form.find(`[name="${key}"]`).length) form.find(`[name="${key}"]`).val(value ?? "");
			}
			form.find('[name="bagian"]').val(row?.bagian || section);
			const basis = String(this.data.agreement.jenis_anggaran || "dpa");
			const source = ["dpa", "dppa"].includes(row?.sumber_anggaran) && row.sumber_anggaran !== basis
				? basis
				: (row?.sumber_anggaran || basis);
			form.find('[name="sumber_anggaran"]').val(source);
			this.modal.find("[data-pk-modal-title]").text(row ? "Edit Baris Indikator PK" : "Tambah Baris Indikator PK");
			this.message(this.modal.find("[data-pk-detail-message]"), "", "");
			this.modal.modal({ autofocus: false, closable: false, allowMultiple: true }).modal("show").modal("refresh");
			form.find("select").each(function() {
				const select = $(this);
				const dropdown = select.closest(".ui.dropdown");
				const selected = select.val();
				dropdown.dropdown("refresh");
				if (selected) dropdown.dropdown("set selected", selected);
			});
			this.bindModalEvents();
		}

		formValues(form) {
			return Object.fromEntries(new FormData(form).entries());
		}

		async submit(operation, payload, detailId = null, closeModal = false) {
			const values = new FormData();
			values.append("_csrf", this.csrf);
			values.append("document_id", String(this.id));
			values.append("operation", operation);
			values.append("payload", JSON.stringify(payload));
			if (detailId) values.append("detail_id", String(detailId));
			const button = closeModal ? this.modal.find("[data-pk-detail-save]") : $(this.root).find('[data-pk-header-form] button[type="submit"]');
			button.addClass("loading").prop("disabled", true);
			try {
				const response = await fetch(window.appUrl ? window.appUrl("/sakip/perjanjian-kinerja/mutate") : "/sakip/perjanjian-kinerja/mutate", { method: "POST", body: values, credentials: "same-origin" });
				const result = await response.json();
				if (!response.ok || !result.success) throw new Error(result.message || "Data gagal disimpan.");
				this.message(closeModal ? this.modal.find("[data-pk-detail-message]") : $(this.root).find("[data-pk-message]"), result.message || "Data berhasil disimpan.", "positive");
				if (closeModal) this.modal.modal("hide");
				await this.reload();
			} catch (error) {
				this.message(closeModal ? this.modal.find("[data-pk-detail-message]") : $(this.root).find("[data-pk-message]"), error.message || "Data gagal disimpan.", "negative");
			} finally {
				button.removeClass("loading").prop("disabled", false);
			}
		}

		async deleteDetail(id) {
			if (!this.canEdit || !id) return;
			const confirmed = await DialogEngine.ask("Hapus baris indikator ini?", {
				title: "Hapus Indikator PK", approveText: "Hapus", icon: "trash alternate outline",
			});
			if (!confirmed) return;
			const values = new FormData();
			values.append("_csrf", this.csrf);
			values.append("document_id", String(this.id));
			values.append("operation", "delete_detail");
			values.append("detail_id", String(id));
			try {
				const response = await fetch(window.appUrl ? window.appUrl("/sakip/perjanjian-kinerja/mutate") : "/sakip/perjanjian-kinerja/mutate", { method: "POST", body: values, credentials: "same-origin" });
				const result = await response.json();
				if (!response.ok || !result.success) throw new Error(result.message || "Baris tidak dapat dihapus.");
				await this.reload();
			} catch (error) {
				Toast.show({ success: false, message: error.message || "Baris tidak dapat dihapus." });
			}
		}

		async reload() {
			const path = `/sakip/perjanjian-kinerja/data?id=${encodeURIComponent(this.id)}`;
			const response = await fetch(window.appUrl ? window.appUrl(path) : path, { credentials: "same-origin" });
			const result = await response.json();
			if (!response.ok || !result.success) throw new Error(result.message || "Data Perjanjian Kinerja gagal dimuat.");
			this.data = result.data;
			this.render();
		}

		message(target, text, kind) {
			const box = $(target);
			box.removeClass("positive negative warning").toggle(Boolean(text)).addClass(kind || "");
			if (text) box.text(text);
		}
	}

	const mount = () => {
		const root = document.querySelector("[data-pk-workspace]");
		if (root && !root.dataset.ready) {
			root.dataset.ready = "1";
			new PerjanjianKinerjaWorkspace(root).init();
		}
	};
	if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", mount, { once: true });
	else mount();
})();
