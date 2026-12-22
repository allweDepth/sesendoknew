class ContractAddendumPanel {
	constructor(root, contractId, onApplied) {
		this.root = root;
		this.contractId = contractId;
		this.onApplied = onApplied;
		this.tab = "summary";
		this.escape = value => String(value ?? "").replace(/[&<>"']/g, character =>
			({"&":"&amp;","<":"&lt;",">":"&gt;",'"':"&quot;","'":"&#39;"})[character]);
		this.currency = new Intl.NumberFormat("id-ID", {style:"currency", currency:"IDR",maximumFractionDigits:2});
		root.addEventListener("click", event => this.click(event));
		root.addEventListener("submit", event => this.submit(event));
		root.addEventListener("change", event => {
			if (event.target.matches("[data-addendum-select]")) this.load(Number(event.target.value));
		});
	}

	url(path, parameters = {}) {
		return window.appUrl(path + "?" + new URLSearchParams({contract_id:this.contractId, ...parameters}));
	}

	async request(url, options = {}) {
		const response = await fetch(url, {credentials:"same-origin", ...options, headers:{
			"X-Requested-With":"XMLHttpRequest", "X-CSRF-TOKEN": window.CSRF_TOKEN || "", ...options.headers
		}});
		const result = await response.json();
		if (!response.ok || !result.success) throw new Error(result.message || "Data addendum tidak dapat diproses.");
		return result.data;
	}

	async load(id = 0) {
		if (this.busy) return;
		this.busy = true;
		this.root.innerHTML = '<div class="ui active centered inline loader" aria-label="Memuat addendum"></div>';
		try {
			this.data = await this.request(this.url("/kontrak/addendum",{id}));
			this.loaded = true;
			this.render();
		} catch (error) {
			this.root.innerHTML = `<div class="ui negative message" role="alert">${this.escape(error.message)}</div>
				<button type="button" class="ui basic button" data-addendum-action="reload">Muat ulang</button>`;
		} finally {
			this.busy = false;
		}
	}

	async save(action, values = {}) {
		if (this.busy) return;
		this.busy = true;
		const row = this.data.addendum;
		const shared = {contract_id:this.contractId,action,id:row?.id || 0,versi:row?.versi || 0};
		const isFile = values instanceof FormData;
		if (isFile) Object.entries(shared).forEach(([key,value]) => values.set(key,String(value)));
		const buttons = [...this.root.querySelectorAll("button:not(:disabled), select:not(:disabled)")];
		buttons.forEach(button => button.disabled = true);
		this.message("");
		try {
			this.data = await this.request(window.appUrl("/kontrak/addendum/mutate"), {
				method:"POST", body:isFile ? values : JSON.stringify({...shared,...values}),
				headers:isFile ? {} : {"Content-Type":"application/json"},
			});
			this.render();
			if (action === "finalize" || action === "apply-legacy") {
				this.message("Addendum berlaku di Anggaran dan Realisasi.", "positive");
				this.onApplied?.();
			} else {
				this.message("Data addendum tersimpan.", "positive");
			}
		} catch (error) {
			this.message(error.message);
		} finally {
			this.busy = false;
			buttons.forEach(button => button.disabled = false);
		}
	}

	message(message, type = "negative") {
		const target = this.root.querySelector("[data-addendum-message]");
		target.style.display = message ? "" : "none";
		target.hidden = !message;
		target.className = `ui ${type} message`;
		target.textContent = message;
	}

	editable() {
		return this.data.can_edit && this.data.addendum?.status === "DRAF";
	}

	render() {
		const {daftar, addendum, profil, can_edit, can_finalize, contoh = []} = this.data;
		const esc = this.escape;
		this.root.innerHTML = `
			<div class="ui header">Addendum <div class="sub header">${esc(profil.label)}${profil.swakelola ? " · Tipe "+esc(profil.tipe || "belum ditetapkan") : profil.konstruksi ? " · Konstruksi" : " · Non-konstruksi"}</div></div>
			${this.data.berlaku ? `<p class="ui green label">Berlaku di Anggaran dan Realisasi: ${esc(this.data.berlaku.nomor)}</p>` : ""}
			${this.data.sinkronisasi_tertunda ? '<div class="ui warning message">Addendum final terakhir belum diterapkan. Buka Alokasi Anggaran pada addendum tersebut.</div>' : ""}
			<div data-addendum-message role="status" hidden style="margin-top:1rem"></div>
			${contoh.length ? `<div class="ui info message"><div class="header">Contoh Dokumen SOP Paket Ini</div>
				<div class="ui relaxed list">${contoh.map(file =>
					`<div class="item"><a href="${esc(window.appUrl("/kontrak/document/download?id="+Number(file.id)))}">${esc(file.judul)}</a></div>`).join("")}</div></div>` : ""}
			${daftar.length ? `<div class="ui form"><div class="field"><label for="addendumSelect">Riwayat addendum</label>
				<select id="addendumSelect" data-addendum-select>${daftar.map(row => `<option value="${row.id}" ${Number(row.id) === Number(addendum.id) ? "selected" : ""}>
					${row.urutan}. ${esc(row.nomor)} · ${esc(row.tanggal)} · ${row.status === "DRAF" ? "Dalam Penyusunan" : esc(row.status)}</option>`).join("")}</select>
			</div></div>` : '<div class="ui message">Belum ada addendum untuk kontrak ini.</div>'}
			${can_edit && !daftar.some(row => row.status === "DRAF") ? this.createForm() : ""}
			${addendum ? this.subtabs() : this.guide()}
			${this.editable() ? `<div class="ui divider"></div><button type="button" class="ui basic red button" data-addendum-action="delete">Hapus Adendum</button>
				${can_finalize ? '<button type="button" class="ui positive button" data-addendum-action="finalize">Finalkan Addendum</button>' : ''}` : ""}`;
	}

	createForm() {
		const enabled = ["SPK","SURAT_PERJANJIAN","PERJANJIAN_SWAKELOLA","SURAT_PESANAN"].includes(this.data.profil.form);
		if (!enabled) return '<div class="ui message">Bentuk dokumen ini belum mendukung pembuatan addendum.</div>';
		return `<form class="ui form segment" data-addendum-form="create">
			${this.data.profil.swakelola ? "" : `<div class="field"><label>Keperluan</label>
				<select name="mode"><option value="perubahan">Perubahan Kontrak / CCO</option>
				<option value="kesempatan">Pemberian Kesempatan</option></select></div>`}
			<div class="two fields"><div class="required field"><label>Nomor Addendum</label><input name="nomor" maxlength="150" required></div>
			<div class="required field"><label>Tanggal Addendum</label><input type="date" name="tanggal" required></div></div>
			<button class="ui primary button" type="submit">Mulai Penyusunan</button></form>`;
	}

	subtabs() {
		const tabs = {
			summary:["Ringkasan", () => this.summary()],
			proposal:["RAB Addendum", () => this.rab("proposal")],
			negotiation:["RAB Negosiasi Addendum", () => this.rab("negotiation")],
			allocation:["Alokasi Anggaran", () => this.allocation()],
			documents:["Dokumen yang Diubah", () => this.documents()],
			print:["Dokumen dan Cetak", () => this.printDocuments()],
			files:["Berkas Pelengkap", () => this.files()],
			guide:["SOP & Perbandingan", () => this.guide()],
		};
		return `<div class="ui stackable secondary pointing menu" aria-label="Bagian addendum">${Object.entries(tabs).map(
			([key,[label]]) => `<button type="button" class="${key === this.tab ? "active " : ""}item" data-addendum-tab="${key}">${label}</button>`
		).join("")}</div><div data-addendum-body>${tabs[this.tab][1]()}</div>`;
	}

	summary() {
		const row = this.data.addendum;
		const change = row.perubahan;
		const esc = this.escape;
		return `<div class="ui three stackable cards">
			${[["Kontrak awal",row.nilai_awal],["Sebelum addendum ini",row.nilai_sebelum],
				["Nilai setelah addendum",this.data.nilai_setelah]].map(([label,value]) =>
				`<div class="card"><div class="content"><div class="meta">${label}</div><strong>${this.currency.format(value)}</strong></div></div>`).join("")}
			</div>
			<form class="ui form segment" data-addendum-form="save"><fieldset class="ui basic fitted segment" ${this.editable() ? "" : "disabled"}>
			<div class="two fields"><div class="required field"><label>Nomor Addendum</label><input name="nomor" value="${esc(row.nomor)}" maxlength="150" required></div>
			<div class="required field"><label>Tanggal Addendum</label><input type="date" name="tanggal" value="${esc(row.tanggal)}" required></div></div>
			<div class="grouped fields"><label>Jenis perubahan</label>${Object.entries(this.data.jenis).map(([key,label]) =>
				this.checkbox("jenis", label, change.jenis?.includes(key), key)).join("")}</div>
			${this.area("alasan","Alasan dan hasil pemeriksaan",change.alasan)}
			${this.area("verifikator","Tim atau pejabat verifikator teknis",change.verifikator)}
			${this.area("alasan_item_baru","Rujukan HPS atau kewajaran harga untuk item baru",change.alasan_item_baru)}
			<div class="field"><label>Akhir jadwal revisi bila berubah</label><input type="date" name="tanggal_selesai" value="${esc(change.tanggal_selesai)}"></div>
			<div class="grouped fields"><label>Kondisi yang berlaku</label>
			${this.flags().map(([name,label]) => this.checkbox(name,label,change[name])).join("")}</div>
			${this.area("dasar_khusus","Alasan dan nomor penetapan keadaan khusus",change.dasar_khusus)}
			${this.editable() ? '<button type="submit" class="ui primary button">Simpan Ringkasan</button>' : ""}
			</fieldset></form>`;
	}

	allocation() {
		const {addendum, alokasi = [], nilai_setelah, can_finalize, sinkronisasi_tertunda} = this.data;
		const pending = Number(sinkronisasi_tertunda) === Number(addendum.id) && can_finalize;
		const editable = this.editable() || pending;
		const saved = addendum.perubahan.alokasi_anggaran || {};
		const archived = addendum.status === "FINAL" && !pending;
		const fmt = value => this.currency.format(value);
		if (!alokasi.length) return `<div class="ui warning message">Untuk kontrak lama, alokasi mengikuti uraian DPA/DPPA induk yang sah.</div>
			${pending ? '<form data-addendum-form="apply-legacy"><button class="ui primary button">Terapkan ke Anggaran dan Realisasi</button></form>' : ""}`;
		const action = pending ? "apply-legacy" : "allocation";
		const multiple = alokasi.length > 1;
		const fields = alokasi.map(item => {
			const revised = multiple ? saved[item.id] ?? (archived ? null : item.nilai_kontrak) : nilai_setelah;
			return `<tr><td>${this.escape(item.tahap.toUpperCase())} · ${this.escape(item.kd_akun)}</td>
				<td>${this.escape(item.uraian)}</td><td>${fmt(item.pagu)}</td>
				<td>${editable && multiple
					? `<input aria-label="Alokasi ${this.escape(item.uraian)}" name="${item.id}" type="number" step="0.01" min="0.01" required value="${Number(revised)}">`
					: revised == null ? "—" : fmt(revised)}</td></tr>`;
		}).join("");
		return `<p>Nilai setelah addendum <strong>${fmt(nilai_setelah)}</strong></p>
			<p>${multiple ? "Jika nilai berubah, jumlah alokasi per uraian harus sama dengan nilai setelah addendum."
				: "Satu uraian anggaran menerima nilai setelah addendum secara otomatis."}</p>
			<form class="ui form" data-addendum-form="${action}"><div class="table-wrapper"><table class="ui compact celled table">
			<thead><tr><th>Rekening</th><th>Uraian</th><th>Pagu</th><th>Alokasi setelah addendum</th></tr></thead>
			<tbody>${fields}</tbody></table></div>
			${pending ? '<button class="ui primary button">Terapkan ke Anggaran dan Realisasi</button>'
				: editable && multiple ? '<button class="ui primary button">Simpan Alokasi</button>' : ""}
			</form>`;
	}

	flags() {
		const profile = this.data.profil;
		const flags = [
			["jaminan","Jaminan perlu disesuaikan"],["kahar","Keadaan kahar"],
			["apbn","Kontrak APBN yang terdaftar di KPPN"],
			["rapat","Ada rapat persiapan penandatanganan adendum"],
			["spmk","SPMK ikut berubah"],
		];
		if (profile.konstruksi && !profile.swakelola) flags.push(
			["persetujuan","Perubahan memerlukan persetujuan pejabat berwenang"],
			["scm","Paket ditangani melalui Surat Peringatan dan Rapat Pembuktian (SCM)"],
		);
		if (profile.form === "SURAT_PERJANJIAN") flags.push(["syarat","SSKK atau SSUK ikut berubah"]);
		if (profile.swakelola) flags.push(["pelaksanaan","Rencana kerja, SK tim, atau lampiran pelaksana berubah"]);
		else flags.push(
			["kesempatan","Pemberian kesempatan dengan denda"],
			["kompetisi","Jenis kontrak, cara pembayaran, besaran denda, dan ketentuan uang muka yang memengaruhi kompetisi tetap berlaku"],
			["darurat","Keadaan darurat dengan persetujuan PA untuk kenaikan di atas 10%"],
			["escrow","Perubahan rekening penampungan terkait fasilitas kredit bank"],
			["eskalasi","Penyesuaian harga sesuai klausul kontrak tahun jamak"],
		);
		return flags;
	}

	checkbox(name, label, checked, value = "1") {
		return `<div class="field"><div class="ui checkbox"><input type="checkbox" id="addendum-${name}-${value}" name="${name}" value="${value}" ${checked ? "checked" : ""}><label for="addendum-${name}-${value}">${label}</label></div></div>`;
	}

	area(name, label, value) {
		return `<div class="field"><label>${label}</label><textarea name="${name}" maxlength="6000" rows="2">${this.escape(value)}</textarea></div>`;
	}

	documents() {
		const row = this.data.addendum;
		const change = row.perubahan;
		return `<div class="ui segment"><strong>${this.escape(row.profil.label)}</strong>
			<p>${this.escape(row.profil.nomor)} · ${this.escape(row.profil.tanggal)}</p>
			<form class="ui form" data-addendum-form="save"><fieldset class="ui basic fitted segment" ${this.editable() ? "" : "disabled"}>
			${this.area("pasal","Dokumen, bab, pasal, atau lampiran yang diubah",change.pasal)}
			${this.area("sebelum","Isi sebelum perubahan",change.sebelum)}
			${this.area("sesudah","Isi setelah perubahan",change.sesudah)}
			${this.editable() ? '<button type="submit" class="ui primary button">Simpan Perubahan Dokumen</button>' : ""}
			</fieldset></form></div>`;
	}

	printDocuments() {
		const {addendum, dokumen, kolom_dokumen, rujukan_dokumen, sumber_dokumen = {}, tingkat_scm,
			kolom_justek = [], aturan_kesempatan, jadwal_kesempatan, formulir_ks = {}} = this.data;
		const esc = this.escape;
		const data = addendum.perubahan.data_dokumen || {};
		const opportunity = Boolean(addendum.perubahan.kesempatan);
		const sop = Object.keys(formulir_ks).length > 0;
		const fields = sop ? ["progres"] : ["progres","sisa","usulan_jangka","analisis","rencana","denda","jaminan_pelaksanaan","tanggal_akhir_jaminan"];
		if (!sop && jadwal_kesempatan.lintas_tahun) fields.push("dana_lintas_tahun");
		const schedule = jadwal_kesempatan.hari > 0
			? `<p>Kesempatan ke-${esc(jadwal_kesempatan.tahap)} · ${esc(jadwal_kesempatan.hari)} hari kalender · ${esc(jadwal_kesempatan.mulai)} s.d. ${esc(addendum.perubahan.tanggal_selesai)}</p>`
			: "<p>Isi akhir jadwal revisi di Ringkasan untuk menghitung masa pemberian kesempatan.</p>";
		return `<div class="ui segment">
			<p>Susun dokumen menurut urutan di bawah. Unggah berkas yang telah diperiksa dan ditandatangani pada tab Berkas Pelengkap.</p>
			<a class="ui basic button" href="${esc(window.appUrl("/kontrak/pdf?id="+this.contractId))}">Unduh ${esc(addendum.profil.label)} Induk</a>
			${this.data.sop_pk03_tersedia ? this.ksSettings(sop) : ""}
			${Object.keys(dokumen).length ? `<table class="ui basic unstackable table"><tbody>${Object.entries(dokumen).map(([kind,label]) => `<tr><td>${esc(label)}
				${sumber_dokumen[kind] ? `<div><small><a target="_blank" rel="noopener"
					href="${esc(sumber_dokumen[kind][1])}">${esc(sumber_dokumen[kind][0])}</a></small></div>` : ""}</td>
				<td class="right aligned"><a class="ui small basic button" target="_blank" rel="noopener"
				href="${esc(this.url("/kontrak/addendum/pdf",{id:addendum.id,kind}))}">Pratinjau PDF</a>
				${this.editable() ? `<a class="ui small basic button" target="_blank" rel="noopener"
				href="${esc(this.url("/kontrak/addendum/pdf",{id:addendum.id,kind,format:"cetak"}))}">Cetak untuk Tanda Tangan</a>` : ""}
				</td></tr>`).join("")}</tbody></table>` : ""}
			<form class="ui form" data-addendum-form="document-data">
				<fieldset class="ui basic fitted segment" ${this.editable() ? "" : "disabled"}>
				<h4 class="ui header">Edit Data dan Isi Dokumen</h4>
				${tingkat_scm ? `<div class="field"><label for="adendum-tingkat-scm">Tingkat SCM yang telah dijalani</label>
					<select id="adendum-tingkat-scm" name="tingkat_scm">${["I","II","III"].map((level,i) =>
						`<option value="${i+1}" ${tingkat_scm === i+1 ? "selected" : ""}>${level}</option>`).join("")}</select></div>
					${[1,2,3].slice(0,tingkat_scm).map(i => `<details class="ui segment"><summary>Data Rapat Pembuktian Tingkat ${["I","II","III"][i-1]}</summary>
						${["tempat_scm","pimpinan_scm","peserta_scm","tanggal_progres_scm","awal_uji","masa_uji",
							"progres_rencana","progres_realisasi","penyebab_scm","item_terlambat_scm","peralatan_scm","dana_scm",
							"material_scm","tenaga_scm","metode_scm","target_uji","percepatan_scm","hasil_uji","monitoring_scm",
							"kendala_uji_scm","tindak_lanjut_scm"]
							.map(key => this.documentField(key+"_"+i,kolom_dokumen,data)).join("")}</details>`).join("")}` : ""}
				${dokumen.progres || dokumen.pemeriksaan || dokumen.reviu_swakelola ? this.documentField("pemeriksa",kolom_dokumen,data) : ""}
				${Object.entries(dokumen).map(([kind,label]) => {
					const suffix = rujukan_dokumen[kind];
					return `<details class="ui segment"><summary>${esc(label)}</summary>
						${suffix ? `<div class="two fields">${this.documentField("nomor_"+suffix, kolom_dokumen, data)}
						${this.documentField("tanggal_"+suffix, kolom_dokumen, data)}</div>` : ""}
						${kind === "justek" ? kolom_justek.map(key => this.documentField(key,kolom_dokumen,data)).join("") : ""}
						${this.area("catatan_"+kind,"Isi tambahan atau uraian pendukung",data["catatan_"+kind])}
						</details>`;
				}).join("")}
				${opportunity ? `<h4 class="ui dividing header">Data Pemberian Kesempatan</h4>${schedule}
				<div class="field"><label>Ketentuan yang berlaku</label><select name="aturan">
					<option value="">Pilih ketentuan</option>${Object.entries(aturan_kesempatan).map(([value,label]) =>
						`<option value="${esc(value)}" ${data.aturan === value ? "selected" : ""}>${esc(label)}</option>`).join("")}
				</select></div>
				<p>Catat klausul dan rujukan yang berlaku di Ringkasan, termasuk dasar ketentuan transisi atau khusus jika digunakan.</p>
				${fields.map(key => this.documentField(key, kolom_dokumen, data)).join("")}` : ""}
				${this.editable() ? '<button class="ui primary button">Simpan Data Dokumen</button>' : ""}
				</fieldset></form>
			${sop ? this.ksWorkflow() + this.ksForms(formulir_ks) : ""}
		</div>`;
	}

	ksSettings(active) {
		if (!this.editable()) return active ? '<p><strong>SOP/DPUPR-PAS/PK-03</strong> · Pemberian Kesempatan Pertama</p>' : "";
		return `<form class="ui form segment" data-addendum-form="ks-settings">
			<div class="field"><label for="ks-setting">Format dokumen pemberian kesempatan pertama</label>
				<select id="ks-setting" name="sop_pk03">
					<option value="0" ${active ? "" : "selected"}>Dokumen umum</option>
					<option value="1" ${active ? "selected" : ""}>SOP/DPUPR-PAS/PK-03 · DPUPR Kabupaten Pasangkayu</option>
				</select></div>
			<button class="ui basic button" type="submit">Simpan Format</button>
		</form>`;
	}

	ksWorkflow() {
		const rows = this.data.alur_ks || [];
		if (!rows.length) return "";
		const esc = this.escape;
		return `<details class="ui segment">
			<summary><strong>SOP/DPUPR-PAS/PK-03 · Tahapan, Kelengkapan, dan Keluaran</strong></summary>
			<p>Target waktu internal mengikuti matriks SOP. Tenggat kontrak dan ketentuan peraturan tetap berlaku.</p>
			<p>Untuk paket yang menjalani SCM, pilih penanganan SCM di Ringkasan agar surat peringatan, berita acara, dan lampiran SCM tampil di Dokumen dan Cetak.</p>
			<div class="table-wrapper"><table class="ui compact celled table">
				<thead><tr>${["Kode","Pelaksana","Aktivitas","Kelengkapan","Keluaran","Waktu","Lanjutan"].map(heading =>
					`<th scope="col">${heading}</th>`).join("")}</tr></thead>
				<tbody>${rows.map(([code,...cells]) => `<tr><th scope="row">${esc(code)}</th>
					${cells.map(cell => `<td>${esc(cell)}</td>`).join("")}</tr>`).join("")}</tbody>
			</table></div>
		</details>`;
	}

	ksForms(forms) {
		const phases = ["Pemeriksaan awal","Penilaian kelayakan","Pembahasan dan adendum",
			"Keputusan tidak memberi kesempatan","Pemantauan dan penutupan"];
		return phases.map(phase => `<h4 class="ui dividing header">${phase}</h4>
			${Object.entries(forms).filter(([,form]) => form.phase === phase)
				.map(([kind,form]) => this.ksForm(kind,form)).join("")}`).join("");
	}

	ksForm(kind, form) {
		const esc = this.escape;
		const row = this.data.addendum;
		const saved = row.perubahan.data_dokumen?.ks?.[form.storage] || {};
		const choices = kind === "ks11a" || kind === "ks11b";
		const selected = this.data.varian_ks === kind;
		const edit = (this.editable() || (form.follow_up && this.data.ks_edit_akhir)) && (!choices || selected);
		const output = format => esc(this.url("/kontrak/addendum/pdf",{id:row.id,kind,format}));
		return `<details class="ui segment" ${this.ksOpen === kind ? "open" : ""}>
			<summary><strong>${esc(form.code)} · ${esc(form.title)}</strong></summary>
			<p><small>SOP/DPUPR-PAS/PK-03 · Halaman ${esc(form.pages)}</small></p>
			<div class="ui small buttons">
				<a class="ui basic button" href="${output("pdf")}" target="_blank" rel="noopener">Pratinjau PDF</a>
				<a class="ui basic button" href="${output("word")}">Unduh Word</a>
				${edit ? `<a class="ui basic button" href="${output("cetak")}" target="_blank" rel="noopener">Cetak untuk Tanda Tangan</a>` : ""}
			</div>
			${choices && !selected ? "<p>Pilih dasar denda yang sesuai dengan SSKK pada KS-08 untuk mengisi naskah adendum ini.</p>" : `
				<form class="ui form" data-addendum-form="ks-data" data-ks-kind="${esc(kind)}">
					<fieldset class="ui basic fitted segment" ${edit ? "" : "disabled"}>
						${Object.entries(form.fields).map(([key,[label,type,options]]) => {
							if (type !== "select") return this.documentField(key,form.fields,saved.values || {},kind);
							return `<div class="field"><label for="ks-${kind}-${key}">${esc(label)}</label>
								<select name="${key}" id="ks-${kind}-${key}"><option value="">Pilih</option>
								${Object.entries(options).map(([value,text]) => `<option value="${esc(value)}"
									${saved.values?.[key] === value ? "selected" : ""}>${esc(text)}</option>`).join("")}
								</select></div>`;
						}).join("")}
						${Object.entries(form.tables).map(([key,spec]) => this.ksTable(key,spec,saved.tables?.[key],edit)).join("")}
						${edit ? '<button type="submit" class="ui primary button">Simpan Formulir</button>' : ""}
					</fieldset>
				</form>`}
		</details>`;
	}

	ksTable(key, [headers,fixed,type], saved, edit) {
		const esc = this.escape;
		const prefix = type === "checklist" ? 2 : type === "matrix" ? 1 : 0;
		const labels = headers.slice(prefix);
		const rows = fixed.length ? fixed : Array(Math.max(1,saved?.length || 0)).fill("");
		return `<div class="table-wrapper ui basic segment" data-ks-table="${esc(key)}">
			${type === "partial" ? "<p>Rincian bagian kontrak untuk denda parsial (KS-11A)</p>" : ""}
			<table class="ui compact celled table">
				<thead><tr>${headers.map(label => `<th scope="col">${esc(label)}</th>`).join("")}
					${edit && !fixed.length ? '<th scope="col">Tindakan</th>' : ""}</tr></thead>
				<tbody>${rows.map((label,i) => this.ksRow(labels,saved?.[i],label,prefix,i,edit)).join("")}</tbody>
			</table>
			${edit && !fixed.length ? `<template>${this.ksRow(labels,[],"",0,0,true)}</template>
				<button class="ui basic button" type="button" data-addendum-action="ks-row-add">Tambah Baris</button>` : ""}
		</div>`;
	}

	ksRow(labels, cells = [], label, prefix, index, edit) {
		const esc = this.escape;
		return `<tr>${prefix === 2 ? `<td>${index+1}</td>` : ""}
			${prefix ? `<th scope="row">${esc(label)}</th>` : ""}
			${labels.map((column,i) => `<td>${column === "Status" ? `<select data-ks-cell aria-label="${esc(column)}">
				<option value=""></option>${["S","TS","NA"].map(status => `<option ${cells[i] === status ? "selected" : ""}>${status}</option>`).join("")}
			</select>` : `<textarea data-ks-cell rows="2" maxlength="500" aria-label="${esc(column)}">${esc(cells[i])}</textarea>`}</td>`).join("")}
			${edit && !prefix ? '<td><button type="button" class="ui small basic button" data-addendum-action="ks-row-delete">Hapus</button></td>' : ""}
		</tr>`;
	}

	documentField(key, schema, data, scope = "") {
		const [label,type] = schema[key];
		if (type === "textarea") return this.area(key,label,data[key]);
		const attributes = type === "percent" || type === "percent_complete"
			? `type="number" min="0" max="${type === "percent" ? 99.99 : 100}" step="0.01"`
			: type === "date" ? 'type="date"' : 'maxlength="150"';
		const id = scope ? `ks-${scope}-${key}` : `adendum-${key}`;
		return `<div class="field"><label for="${id}">${this.escape(label)}</label>
			<input id="${id}" name="${key}" ${attributes} value="${this.escape(data[key])}"></div>`;
	}

	rab(kind) {
		const row = this.data.addendum;
		const proposal = kind === "proposal";
		const affected = row.perubahan.jenis?.some(key => ["volume","jenis","teknis","nilai"].includes(key));
		const edit = this.editable() && affected;
		const after = proposal ? row.rab_usulan : row.rab_negosiasi || row.rab_usulan;
		const negotiated = Boolean(row.rab_negosiasi);
		return `
			<div class="ui info message">${proposal
				? "Negosiasi awal berasal dari RAB pembentukan kontrak. RAB sebelum addendum berasal dari kontrak awal atau hasil addendum final terakhir."
				: negotiated ? "Hasil negosiasi addendum sudah tersimpan." : "RAB usulan tersedia sebagai titik awal. Simpan hasil kesepakatan untuk mencatat negosiasi addendum."}
				${affected ? "" : "Pilih perubahan teknis atau biaya di Ringkasan untuk mengedit RAB."}</div>
			<details><summary>Lihat RAB Negosiasi Awal</summary>${this.rabTable(row.rab_awal)}</details>
			<details><summary>Lihat ${proposal ? "RAB Sebelum Addendum" : "RAB Usulan Addendum"}</summary>
				${this.rabTable(proposal ? row.rab_sebelum : row.rab_usulan)}</details>
			<h4 class="ui header">${proposal ? "Usulan RAB Addendum" : "RAB Hasil Negosiasi Addendum"}</h4>
			<p>Nilai setelah addendum menambahkan selisih RAB hasil negosiasi ke nilai kontrak yang berlaku. Pembulatan nilai yang tercatat sebelumnya ikut diperhitungkan.</p>
			${this.comparison(row.rab_sebelum, row.rab_usulan, row.rab_negosiasi)}
			<form class="ui form segment" data-addendum-form="${kind}">
				${this.rabTable(affected ? after : [],edit)}
				${edit ? `<button type="button" class="ui basic button" data-addendum-action="row-add">Tambah Item</button>
					<button type="submit" class="ui primary button">Simpan ${proposal ? "Usulan RAB" : "Hasil Negosiasi"}</button>` : ""}
				${edit && proposal && negotiated ? '<div class="ui warning message">Menyimpan revisi usulan akan mengosongkan hasil negosiasi sebelumnya.</div>' : ""}
			</form>`;
	}

	comparison(before, proposed, negotiated) {
		const totals = list => list?.reduce((total,item) => total + Number(item.jumlah), 0);
		const base = totals(before);
		const usulan = totals(proposed);
		const akhir = totals(negotiated);
		const fmt = amount => amount == null ? "—" : this.currency.format(amount);
		const amounts = [
			["Sebelum termasuk pajak",base],["Usulan termasuk pajak",usulan],["Selisih usulan",usulan-base],
			["Hasil negosiasi",akhir],["Selisih hasil negosiasi",akhir == null ? null : akhir-base],
		];
		const groups = new Map();
		[before,proposed,negotiated || []].forEach((list,index) => {
			for (const item of list) {
				const key = JSON.stringify([item.nomor,item.uraian,item.satuan]);
				if (!groups.has(key)) groups.set(key,{item,values:[0,0,0]});
				groups.get(key).values[index] += Number(item.jumlah);
			}
		});
		return `<div class="table-wrapper"><table class="ui compact celled table">
			<thead><tr>${amounts.map(([label]) => `<th>${label}</th>`).join("")}</tr></thead>
			<tbody><tr>${amounts.map(([,value]) => `<td>${fmt(value)}</td>`).join("")}</tr></tbody>
			</table></div><details><summary>Lihat perbandingan per item dengan RAB sebelum addendum</summary><div class="table-wrapper">
			<table class="ui compact celled table"><thead><tr><th>Item</th><th>Sebelum</th><th>Usulan</th><th>Selisih usulan</th><th>Negosiasi</th><th>Selisih akhir</th></tr></thead><tbody>
			${[...groups.values()].map(({item,values:[base,proposal,final]}) => `<tr>
				<td>${this.escape(item.nomor)}. ${this.escape(item.uraian)}</td><td>${fmt(base)}</td><td>${fmt(proposal)}</td>
				<td>${fmt(proposal-base)}</td><td>${fmt(negotiated ? final : null)}</td><td>${fmt(negotiated ? final-base : null)}</td></tr>`).join("")}
			</tbody></table></div></details>`;
	}

	rabTable(items, edit = false) {
		return `<div class="table-wrapper"><table class="ui compact celled table">
			<thead><tr><th>Nomor</th><th>Uraian</th><th>Satuan</th><th>Volume</th><th>Harga Satuan</th><th>Pajak %</th><th>Jumlah</th>${edit ? "<th>Aksi</th>" : ""}</tr></thead>
			<tbody>${items.map(item => this.rabRow(item,edit)).join("") || (edit ? "" : '<tr><td colspan="7">Belum ada rincian RAB.</td></tr>')}</tbody>
			</table></div>`;
	}

	rabRow(item, edit) {
		const columns = [["nomor","Nomor",255],["uraian","Uraian",400],["satuan","Satuan",50],
			["volume","Volume"],["harga","Harga Satuan"],["pajak","Pajak %"]];
		const esc = this.escape;
		return `<tr>${columns.map(([key,label,max]) => `<td>${edit
			? `<input aria-label="${label}" data-rab-addendum="${key}" ${max ? `maxlength="${max}"` : 'type="number" min="0" step="any"'} required value="${esc(item[key])}">`
			: esc(item[key])}</td>`).join("")}
			<td>${item.jumlah == null ? "—" : this.currency.format(item.jumlah)}</td>${edit ? `<td>
			<button type="button" class="ui icon basic red button" aria-label="Hapus item" data-addendum-action="row-delete"><i class="trash icon"></i></button></td>` : ""}</tr>`;
	}

	files() {
		const {checklist,files,addendum} = this.data;
		const esc = this.escape;
		const edit = this.editable();
		const receiptOnly = !edit && this.data.can_edit && addendum.status === "FINAL" && Boolean(checklist.kppn);
		const followUp = key => this.data.ks_edit_akhir && this.data.formulir_ks?.[key]?.follow_up;
		const available = Object.fromEntries(Object.entries(checklist).filter(([key]) => edit || (receiptOnly && key === "kppn") || followUp(key)));
		return `<div class="table-wrapper"><table class="ui compact celled table">
			<thead><tr><th>Kelengkapan</th><th>Status</th><th>File</th></tr></thead><tbody>
			${Object.entries(checklist).map(([key,[label,required]]) => {
				const matches = files.filter(file => file.kategori === key);
				return `<tr><td>${esc(label)}</td><td>${matches.length ? '<span class="ui green label">Tersedia</span>' : required ?
					'<span class="ui orange label">Wajib untuk finalisasi</span>' : '<span class="ui label">Jika terkait</span>'}</td><td>
					${matches.map(file => this.fileItem(file,addendum.id,edit || followUp(key))).join("") || "—"}</td></tr>`;
			}).join("")}
			${files.filter(file => !checklist[file.kategori]).map(file => `<tr><td colspan="2">Berkas dari konfigurasi sebelumnya</td>
				<td>${this.fileItem(file,addendum.id,edit)}</td></tr>`).join("")}
			</tbody></table></div>
			${Object.keys(available).length ? this.fileForm(available,receiptOnly) : ""}`;
	}

	fileItem(file, id, edit) {
		return `<div class="ui basic segment"><a href="${this.escape(this.url("/kontrak/addendum/file",{id,file_id:file.id}))}">${this.escape(file.judul)}</a>
			<small> · ${this.escape(file.nama_file)}</small>${edit ? ` <div class="ui mini buttons">
			<button type="button" class="ui basic button" data-addendum-action="file-edit" data-file-id="${file.id}">Edit</button>
			<button type="button" class="ui basic red button" data-addendum-action="file-delete" data-file-id="${file.id}">Hapus</button></div>` : ""}</div>`;
	}

	fileForm(choices, receiptOnly = false) {
		return `<form class="ui form segment" data-addendum-form="file-save">
			<h4 class="ui header" data-addendum-file-title>${receiptOnly ? "Arsipkan Bukti Pelaporan KPPN" : "Tambah Berkas Pelengkap"}</h4>
			<input type="hidden" name="file_id" value="">
			<div class="two fields"><div class="required field"><label>Kategori</label><select name="kategori" required>
				${Object.entries(choices).map(([key,[label]]) => `<option value="${key}">${this.escape(label)}</option>`).join("")}
			</select></div><div class="required field"><label>Judul</label><input name="judul" maxlength="180" required></div></div>
			<div class="field"><label>File PDF, JPG, PNG, DOCX atau XLSX (maks. 2 MB)</label><input name="file" type="file" accept=".pdf,.jpg,.jpeg,.png,.docx,.xlsx"></div>
			<button type="submit" class="ui primary button">Simpan Berkas</button>
			${receiptOnly ? "" : '<button type="reset" class="ui basic button" data-addendum-action="file-reset">Batal Edit</button>'}</form>`;
	}

	guide() {
		const rows = [
			["Pemicu umum","MC-0, perbedaan kondisi tanah atau lapangan, usulan perubahan pekerjaan (CCO), atau dampak cuaca yang terbukti.",
				"Perubahan spesifikasi atau KAK, jadwal pengiriman, atau pergantian tenaga ahli."],
			["Verifikator teknis","Direksi Lapangan, Konsultan Pengawas/MK, atau Tim Peneliti sesuai penugasan.",
				"Tim Teknis, Tim Pendukung PPK, atau Tim Peneliti sesuai penugasan."],
			["Personel dan peralatan","Personel manajerial atau peralatan utama pengganti yang memenuhi persyaratan kesetaraan.",
				"Tenaga ahli/pendukung pengganti dengan kualifikasi setara atau barang pengganti dengan spesifikasi yang memenuhi kontrak."],
			["Jenis kontrak","Harga satuan atau gabungan lumsum dan harga satuan. Evaluasi tambah-kurang sesuai komponen dan klausul.",
				"Lumsum atau harga satuan. Untuk lumsum, evaluasi perubahan lingkup/KAK yang disepakati dan ketentuan kontrak."],
		];
		return `
			${this.ksWorkflow()}
			<h4 class="ui header">Perbandingan Konstruksi dan Non-Konstruksi</h4>
			<div class="table-wrapper"><table class="ui compact celled table">
				<thead><tr><th>Aspek</th><th>Pekerjaan Konstruksi</th><th>Barang, Jasa Lainnya, dan Konsultansi</th></tr></thead>
				<tbody>${rows.map(([aspect,construction,other]) =>
					`<tr><th scope="row">${aspect}</th><td>${construction}</td><td>${other}</td></tr>`).join("")}</tbody>
			</table></div>
			<h4 class="ui header">Alur Addendum</h4>
			<ol class="ui list">
				<li>Catat surat usulan. Siapkan penugasan evaluasi kepada pengawas bila alur perubahan konstruksi mensyaratkannya.</li>
				<li>Periksa kondisi pekerjaan, kuantitas, harga, dan bukti pendukung. Catat hasil pengukuran bersama, justifikasi teknis, dan laporan evaluasi pengawas.</li>
				<li>PPK menelaah kewenangan berdasarkan perubahan target, desain, mata pembayaran, waktu, dan nilai. Lampirkan hasil pembahasan dan keputusan pejabat berwenang jika usulan memerlukan persetujuan.</li>
				<li>Susun RAB tambah-kurang. PPK menerbitkan perintah perubahan tertulis (CCO) sesuai kewenangan. Bahas perubahan teknis dan harga jika relevan, lalu arsipkan berita acara dan RAB yang disepakati.</li>
				<li>Susun dan tandatangani naskah yang merujuk dokumen induk. Unggah naskah dan lampiran sebelum finalisasi. Pertahankan jenis kontrak, cara pembayaran, besaran denda, dan ketentuan uang muka yang memengaruhi kompetisi.</li>
				<li>Perbarui SPSE atau INAPROC apabila digunakan. Untuk kontrak APBN yang terdaftar, ikuti ketentuan pelaporan KPPN yang berlaku.</li>
			</ol>
			<h4 class="ui header">Alur Pemberian Kesempatan</h4>
			<ol class="ui list">
				<li>Periksa progres fisik, sisa pekerjaan, dan penyebab keterlambatan. Arsipkan permohonan atau kesanggupan penyedia dan riwayat SCM jika berlaku.</li>
				<li>PPK menyusun justifikasi teknis berdasarkan kemampuan penyedia, kebutuhan waktu, dan ketersediaan anggaran bila lintas tahun. Bila penyedia dinilai tidak mampu, PPK menindaklanjuti sesuai klausul kontrak.</li>
				<li>Catat keputusan pemberian kesempatan. Tuangkan jangka waktu, denda, serta perpanjangan jaminan yang dipersyaratkan ke adendum. Arsipkan berita acara progres dan jadwal penyelesaian yang disetujui.</li>
				<li>Untuk konstruksi yang tunduk pada Lampiran II Peraturan LKPP 3/2026, buat adendum sebelum masa pelaksanaan berakhir. Kesempatan pertama paling lama 50 hari kalender. Kesempatan kedua dapat diberikan berdasarkan penilaian ulang dan kebutuhan waktu.</li>
			</ol>
			<div class="ui info message">Periksa Pasal 10 Peraturan LKPP 3/2026 untuk pemilihan yang sudah berjalan dan kontrak yang ditandatangani sebelum 22 September 2026. Untuk paket APBD, gunakan SOP Bina Marga sebagai referensi proses dan ikuti klausul kontrak serta aturan penganggaran daerah. Untuk paket APBN yang melampaui tahun anggaran, periksa ketentuan khusus sesuai tahun dan jenis pekerjaan.</div>
			<ul class="ui list">
				<li>Dasar perubahan dan pemberian kesempatan. <a href="https://jdih.lkpp.go.id/regulation/konsolidasi/konsolidasi-nomor-46-tahun-2025" target="_blank" rel="noopener">Pasal 54 dan 56 Perpres 16/2018 sebagaimana diubah terakhir dengan Perpres 46/2025</a></li>
				<li>Pedoman pengadaan melalui penyedia dan ketentuan peralihan. <a href="https://jdih.lkpp.go.id/regulation/peraturan-lkpp/peraturan-lkpp-nomor-3-tahun-2026" target="_blank" rel="noopener">Peraturan LKPP 3/2026</a></li>
				<li>Rujukan prosedur perubahan kontrak konstruksi APBN. <a href="https://binamarga.pu.go.id/index.php/nspk/detail/sopupmdjbm-103-rev01-tentang-perubahan-kontrak" target="_blank" rel="noopener">SOP/UPM/DJBM-103 Rev.01</a></li>
				<li>Rujukan penanganan kontrak kritis dan SCM. <a href="https://binamarga.pu.go.id/index.php/nspk/detail/sopupmdjbm-110-rev02-tentang-standar-operasional-prosedur-kontrak-kritis-" target="_blank" rel="noopener">SOP/UPM/DJBM-110 Rev.02</a></li>
				<li>Lampiran FRM-01 sampai FRM-16 untuk surat peringatan awal, rapat, evaluasi uji coba, dan tindak lanjut. <a href="https://binamarga.pu.go.id/index.php/peraturan/dokumen/sopupmdjbm-110-rev02-tentang-standar-operasional-prosedur-kontrak-kritis-" target="_blank" rel="noopener">Unduh SOP/UPM/DJBM-110 Rev.02</a></li>
				<li>Rujukan rencana kerja, pelaksanaan, dan reviu Tim Pengawas. <a href="https://jdih.lkpp.go.id/regulation/peraturanlkpp/peraturan-lkpp-nomor-3-tahun-2021" target="_blank" rel="noopener">Peraturan LKPP 3/2021 tentang Pedoman Swakelola</a></li>
				<li>Penganggaran hasil pekerjaan akibat pemberian kesempatan oleh Pemkab Pasangkayu. <a href="https://www.jdih.pasangkayukab.go.id/common/dokumen/perdanomor4tahun2023tentangpengelolaankeuangandaerah.pdf#page=16" target="_blank" rel="noopener">Pasal 14 Perda Kabupaten Pasangkayu 4/2023</a></li>
				<li>Mekanisme penyelesaian akhir tahun anggaran pemerintah pusat. <a href="https://jdih.kemenkeu.go.id/dok/pmk-87-tahun-2026" target="_blank" rel="noopener">PMK 87/2026</a></li>
			</ul>`;
	}

	submit(event) {
		const form = event.target.closest("[data-addendum-form]");
		if (!form) return;
		event.preventDefault();
		const action = form.dataset.addendumForm;
		const fields = new FormData(form);
		if (action === "file-save") {
			this.save(action,fields);
			return;
		}
		if (action === "proposal" || action === "negotiation") {
			const rows = [...form.querySelectorAll("tbody tr")].map(row => Object.fromEntries(
				[...row.querySelectorAll("[data-rab-addendum]")].map(input => [input.dataset.rabAddendum,input.value])));
			this.save(action,{rows});
			return;
		}
		const values = Object.fromEntries(fields);
		if (action === "allocation" || action === "apply-legacy") {
			this.save(action,{alokasi:values});
			return;
		}
		if (action === "document-data" || action === "ks-settings") {
			this.save(action,values);
			return;
		}
		if (action === "ks-data") {
			const kind = form.dataset.ksKind;
			const tables = Object.fromEntries([...form.querySelectorAll("[data-ks-table]")].map(table => [
				table.dataset.ksTable,
				[...table.querySelectorAll("tbody tr")].map(row => [...row.querySelectorAll("[data-ks-cell]")].map(input => input.value)),
			]));
			this.ksOpen = kind;
			this.save(action,{kind,values,tables});
			return;
		}
		if (action === "save") {
			const row = this.data.addendum;
			const existing = row.perubahan;
			const summary = fields.has("nomor");
			Object.assign(values,{
				nomor:values.nomor ?? row.nomor,tanggal:values.tanggal ?? row.tanggal,
				jenis:summary ? fields.getAll("jenis") : existing.jenis || [],
			});
			this.flags().forEach(([key]) => values[key] = summary ? fields.has(key) : Boolean(existing[key]));
			this.save(action,{...existing,...values});
			return;
		}
		this.tab = "summary";
		this.save(action,values);
	}

	async click(event) {
		const tab = event.target.closest("[data-addendum-tab]");
		if (tab) {
			this.tab = tab.dataset.addendumTab;
			const temp = document.createElement("div");
			temp.innerHTML = this.subtabs();
			this.root.querySelector("[data-addendum-body]").replaceWith(temp.lastElementChild);
			this.root.querySelectorAll("[data-addendum-tab]").forEach(button =>
				button.classList.toggle("active",button === tab));
			return;
		}
		const button = event.target.closest("[data-addendum-action]");
		if (!button || this.busy) return;
		const action = button.dataset.addendumAction;
		const fileId = Number(button.dataset.fileId);
		switch (action) {
			case "reload": this.load(Number(this.data?.addendum?.id || 0)); break;
			case "row-add":
				button.form.querySelector("tbody").insertAdjacentHTML("beforeend",this.rabRow({pajak:0},true));
				button.form.querySelector("tbody tr:last-child input").focus();
				break;
			case "row-delete": button.closest("tr").remove(); break;
			case "ks-row-add": {
				const table = button.closest("[data-ks-table]");
				const body = table.querySelector("tbody");
				if (body.rows.length < 100) {
					body.append(table.querySelector("template").content.cloneNode(true));
					body.lastElementChild.querySelector("[data-ks-cell]").focus();
				}
				break;
			}
			case "ks-row-delete": button.closest("tr").remove(); break;
			case "file-edit": {
				const file = this.data.files.find(file => Number(file.id) === fileId);
				const form = this.root.querySelector('[data-addendum-form="file-save"]');
				form.reset();
				form.elements.file_id.value = file.id;
				form.elements.kategori.value = file.kategori;
				form.elements.judul.value = file.judul;
				form.querySelector("[data-addendum-file-title]").textContent = "Edit Berkas Pelengkap";
				form.elements.judul.focus();
				break;
			}
			case "file-reset":
				button.form.querySelector("[data-addendum-file-title]").textContent = "Tambah Berkas Pelengkap";
				break;
			case "file-delete":
				if (await DialogEngine.ask("Hapus berkas pelengkap ini?")) this.save(action,{file_id:fileId});
				break;
			case "delete":
				if (await DialogEngine.ask("Hapus adendum dan berkas pelengkapnya?")) this.save(action);
				break;
			case "finalize":
				if (await DialogEngine.ask("Finalkan addendum ini dan terapkan nilai serta RAB ke Anggaran dan Realisasi?")) this.save(action);
				break;
		}
	}
}
