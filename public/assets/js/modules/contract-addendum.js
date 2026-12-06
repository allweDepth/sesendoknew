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
		const {daftar, addendum, profil, can_edit, can_finalize} = this.data;
		const esc = this.escape;
		this.root.innerHTML = `
			<div class="ui header">Addendum <div class="sub header">${esc(profil.label)}${profil.swakelola ? " · Tipe "+esc(profil.tipe || "belum ditetapkan") : profil.konstruksi ? " · Konstruksi" : " · Non-konstruksi"}</div></div>
			${this.data.berlaku ? `<p class="ui green label">Berlaku di Anggaran dan Realisasi: ${esc(this.data.berlaku.nomor)}</p>` : ""}
			${this.data.sinkronisasi_tertunda ? '<div class="ui warning message">Addendum final terakhir belum diterapkan. Buka Alokasi Anggaran pada addendum tersebut.</div>' : ""}
			<div data-addendum-message role="status" hidden style="margin-top:1rem"></div>
			${daftar.length ? `<div class="ui form"><div class="field"><label for="addendumSelect">Riwayat addendum</label>
				<select id="addendumSelect" data-addendum-select>${daftar.map(row => `<option value="${row.id}" ${Number(row.id) === Number(addendum.id) ? "selected" : ""}>
					${row.urutan}. ${esc(row.nomor)} · ${esc(row.tanggal)} · ${esc(row.status)}</option>`).join("")}</select>
			</div></div>` : '<div class="ui message">Belum ada addendum untuk kontrak ini.</div>'}
			${can_edit && !daftar.some(row => row.status === "DRAF") ? this.createForm() : ""}
			${addendum ? this.subtabs() : this.guide()}
			${this.editable() ? `<div class="ui divider"></div><button type="button" class="ui basic red button" data-addendum-action="delete">Hapus Draf</button>
				${can_finalize ? '<button type="button" class="ui positive button" data-addendum-action="finalize">Finalkan Addendum</button>' : ''}` : ""}`;
	}

	createForm() {
		const enabled = ["SPK","SURAT_PERJANJIAN","PERJANJIAN_SWAKELOLA","SURAT_PESANAN"].includes(this.data.profil.form);
		if (!enabled) return '<div class="ui message">Bentuk dokumen ini belum mendukung pembuatan addendum.</div>';
		return `<form class="ui form segment" data-addendum-form="create">
			<div class="two fields"><div class="required field"><label>Nomor Addendum</label><input name="nomor" maxlength="150" required></div>
			<div class="required field"><label>Tanggal Addendum</label><input type="date" name="tanggal" required></div></div>
			<button class="ui primary button" type="submit">Buat Draf</button></form>`;
	}

	subtabs() {
		const tabs = {
			summary:["Ringkasan", () => this.summary()],
			proposal:["RAB Addendum", () => this.rab("proposal")],
			negotiation:["RAB Negosiasi Addendum", () => this.rab("negotiation")],
			allocation:["Alokasi Anggaran", () => this.allocation()],
			documents:["Dokumen yang Diubah", () => this.documents()],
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
			["jaminan","Jaminan perlu disesuaikan"],["kahar","Keadaan kahar"],["kesempatan","Pemberian kesempatan dengan denda"],
			["apbn","Kontrak APBN yang terdaftar di KPPN"],
		];
		if (profile.form === "SURAT_PERJANJIAN") flags.push(["syarat","SSKK atau SSUK ikut berubah"]);
		if (profile.swakelola) flags.push(["pelaksanaan","Rencana kerja, SK tim, atau lampiran pelaksana berubah"]);
		else flags.push(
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
			</fieldset></form>
			<button type="button" class="ui basic button" data-addendum-action="print"><i class="print icon"></i>Cetak Naskah Addendum</button>
			<button type="button" class="ui basic button" data-addendum-action="print-negotiation"><i class="print icon"></i>Cetak BA Negosiasi dan RAB</button></div>`;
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
		return `<div class="table-wrapper"><table class="ui compact celled table">
			<thead><tr><th>Kelengkapan</th><th>Status</th><th>File</th></tr></thead><tbody>
			${Object.entries(checklist).map(([key,[label,required]]) => {
				const matches = files.filter(file => file.kategori === key);
				return `<tr><td>${esc(label)}</td><td>${matches.length ? '<span class="ui green label">Tersedia</span>' : required ?
					'<span class="ui orange label">Wajib untuk finalisasi</span>' : '<span class="ui label">Jika terkait</span>'}</td><td>
					${matches.map(file => this.fileItem(file,addendum.id,edit)).join("") || "—"}</td></tr>`;
			}).join("")}
			${files.filter(file => !checklist[file.kategori]).map(file => `<tr><td colspan="2">Berkas dari konfigurasi sebelumnya</td>
				<td>${this.fileItem(file,addendum.id,edit)}</td></tr>`).join("")}
			</tbody></table></div>
			${edit || receiptOnly ? this.fileForm(receiptOnly) : ""}`;
	}

	fileItem(file, id, edit) {
		return `<div class="ui basic segment"><a href="${this.escape(this.url("/kontrak/addendum/file",{id,file_id:file.id}))}">${this.escape(file.judul)}</a>
			<small> · ${this.escape(file.nama_file)}</small>${edit ? ` <div class="ui mini buttons">
			<button type="button" class="ui basic button" data-addendum-action="file-edit" data-file-id="${file.id}">Edit</button>
			<button type="button" class="ui basic red button" data-addendum-action="file-delete" data-file-id="${file.id}">Hapus</button></div>` : ""}</div>`;
	}

	fileForm(receiptOnly = false) {
		const choices = receiptOnly ? {kppn:this.data.checklist.kppn} : this.data.checklist;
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
			<h4 class="ui header">Perbandingan Konstruksi dan Non-Konstruksi</h4>
			<div class="table-wrapper"><table class="ui compact celled table">
				<thead><tr><th>Aspek</th><th>Pekerjaan Konstruksi</th><th>Barang, Jasa Lainnya, dan Konsultansi</th></tr></thead>
				<tbody>${rows.map(([aspect,construction,other]) =>
					`<tr><th scope="row">${aspect}</th><td>${construction}</td><td>${other}</td></tr>`).join("")}</tbody>
			</table></div>
			<h4 class="ui header">Alur Addendum</h4>
			<ol class="ui list">
				<li>Catat usulan atau perintah tertulis dan alasan perubahan.</li>
				<li>Periksa kondisi pekerjaan, kewajaran volume, harga, dan bukti pendukung. Catat hasil kajian teknis.</li>
				<li>Susun RAB usulan. Negosiasikan perubahan teknis dan harga jika relevan. Gunakan HPS atau data harga yang wajar untuk item baru. Periksa kebutuhan negosiasi harga satuan jika kuantitas item berubah lebih dari 10% dari kuantitas awal.</li>
				<li>Arsipkan berita acara evaluasi dan berita acara negosiasi menurut jenis perubahan.</li>
				<li>Susun dan tandatangani naskah yang merujuk dokumen induk. Unggah naskah dan lampiran sebelum finalisasi. Pertahankan jenis kontrak, cara pembayaran, besaran denda, dan ketentuan uang muka yang memengaruhi kompetisi.</li>
				<li>Perbarui SPSE atau INAPROC apabila digunakan. Untuk kontrak APBN yang terdaftar, PPK menyampaikan perubahan ke KPPN paling lama lima hari kerja setelah penandatanganan.</li>
			</ol>
			<div class="ui info message">Periksa ketentuan peralihan dan dokumen pemilihan untuk kontrak yang proses pengadaannya dimulai sebelum 22 September 2026. Kenaikan kumulatif dibandingkan dengan nilai kontrak awal. Jika kenaikan melampaui 10% pada kontrak penyedia, lampirkan dasar keadaan darurat, persetujuan PA, dan bukti koordinasi APIP. Pemberian kesempatan penyelesaian mengikuti mekanisme denda dan jaminan yang berlaku.</div>
			<p><a href="https://jdih.lkpp.go.id/regulation/peraturan-presiden/peraturan-presiden-nomor-46-tahun-2025" target="_blank" rel="noopener">Perpres 46/2025</a> ·
			<a href="https://jdih.lkpp.go.id/regulation/peraturan-lkpp/peraturan-lkpp-nomor-3-tahun-2026" target="_blank" rel="noopener">Peraturan LKPP 3/2026</a> ·
			<a href="https://jdih.lkpp.go.id/regulation/peraturan-lkpp/peraturan-lkpp-nomor-3-tahun-2021" target="_blank" rel="noopener">Pedoman Swakelola</a> ·
			<a href="https://binamarga.pu.go.id/index.php/nspk/detail/sopupmdjbm-103-rev01-tentang-perubahan-kontrak" target="_blank" rel="noopener">SOP Bina Marga (konstruksi APBN)</a> ·
			<a href="https://jdih.kemenkeu.go.id/dok/pmk-62-tahun-2023/overview" target="_blank" rel="noopener">Ketentuan pembayaran APBN</a></p>`;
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
				if (await DialogEngine.ask("Hapus draf dan berkas pelengkapnya?")) this.save(action);
				break;
			case "finalize":
				if (await DialogEngine.ask("Finalkan addendum ini dan terapkan nilai serta RAB ke Anggaran dan Realisasi?")) this.save(action);
				break;
			case "print": this.print(false); break;
			case "print-negotiation": this.print(true); break;
		}
	}

	print(negotiation) {
		const row = this.data.addendum;
		const data = row.perubahan;
		if (negotiation && !row.rab_negosiasi) {
			this.message("Simpan hasil negosiasi untuk mencetak berita acara.");
			return;
		}
		if (!negotiation && !data.sesudah) {
			this.message("Simpan isi perubahan dokumen untuk mencetak naskah.");
			return;
		}
		const esc = this.escape;
		const title = negotiation ? "Berita Acara Hasil Negosiasi Addendum" : "Naskah Addendum " + row.profil.label;
		const signedBy = row.profil.swakelola && row.profil.tipe === "I" ? "Tim Pelaksana" : "Pihak Kedua";
		const descriptions = [
			["Nomor dan tanggal addendum",row.nomor+" · "+row.tanggal],
			["Rujukan dokumen induk",row.profil.nomor+" · "+row.profil.tanggal],
			["Paket",row.profil.paket],
			["Dasar dan hasil pemeriksaan",data.alasan],
			["Verifikator teknis",data.verifikator],
			["Klausul atau lampiran yang diubah",data.pasal],
			["Isi semula",data.sebelum],
			["Isi hasil perubahan",data.sesudah],
			["Tanggal selesai revisi",data.tanggal_selesai],
			["Nilai sebelum dan sesudah",this.currency.format(row.nilai_sebelum)+" → "+this.currency.format(this.data.nilai_setelah)],
		];
		const popup = window.open("", "_blank");
		if (!popup) {
			this.message("Izinkan jendela cetak untuk membuka naskah addendum.");
			return;
		}
		popup.opener = null;
		popup.document.write(`<!doctype html><html lang="id"><head><meta charset="utf-8"><title>${esc(title)}</title>
			<style>body{font:11pt system-ui;margin:14mm;color:#111}h1{text-align:center;font-size:16pt}table{border-collapse:collapse;width:100%;margin:1em 0}th,td{text-align:left;vertical-align:top;padding:6px;border:1px solid #777;white-space:pre-wrap}header{text-align:center}footer{display:flex;justify-content:space-around;text-align:center;margin-top:3em;break-inside:avoid}thead{display:table-header-group}@media print{button{display:none}}</style>
			</head><body><header>${row.status === "DRAF" ? "<strong>DRAF</strong>" : ""}<h1>${esc(title)}</h1></header>
			<table>${descriptions.filter(([,value]) => value).map(([label,value]) => `<tr><th>${label}</th><td>${esc(value)}</td></tr>`).join("")}</table>
			${negotiation ? this.rabTable(row.rab_negosiasi) : "<p>Ketentuan lain dalam dokumen induk tetap berlaku sepanjang tidak diubah dalam addendum ini.</p>"}
			<footer><div>Pejabat Penandatangan Kontrak<br><br><br><br>${esc(row.profil.ppk || "________________")}</div>
			<div>${signedBy}<br><br><br><br>${esc(row.profil.pihak_kedua || "________________")}</div></footer></body></html>`);
		popup.document.close();
		popup.focus();
		popup.print();
	}
}
