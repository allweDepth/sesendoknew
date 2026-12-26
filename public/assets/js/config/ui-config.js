/**
 * ======================================================
 * 🔥 UI CONFIG – ENTERPRISE FLAT STRUCTURE
 * ======================================================
 * RULES:
 * 1. Semua module FLAT (tidak nested)
 * 2. Setiap module punya:
 *      - layout (opsional)
 *      - validation (opsional)
 *      - permissions (opsional)
 *      - form.elements (WAJIB)
 * 3. Menu hierarchy TIDAK disimpan di sini
 * ======================================================
 */

const UIConfig = {};

/* ======================================================
   1️⃣ PENGATURAN
====================================================== */

UIConfig.pengaturan = {
	layout: { columns: 2 },
	validation: {
		tahun: { required: true },
		tahun_renstra: { required: true },
	},
	form: {
		elements: [
			// ================= IDENTITAS =================
			{
				tag: "input",
				prop: { label: "Tahun Anggaran", name: "tahun", type: "number" },
			},
			{
				tag: "input",
				prop: { label: "Tahun Renstra", name: "tahun_renstra", type: "number" },
			},

			// ================= RANGE PERIODE =================
			{
				tag: "rangeCalendar",
				prop: {
					label: "Renja",
					nameStart: "awal_renja",
					nameEnd: "akhir_renja",
					calendarType: "datetime",
				},
			},
			{
				tag: "rangeCalendar",
				prop: {
					label: "DPA",
					nameStart: "awal_dpa",
					nameEnd: "akhir_dpa",
				},
			},
			{
				tag: "rangeCalendar",
				prop: {
					label: "RKPD",
					nameStart: "awal_rkpd",
					nameEnd: "akhir_rkpd",
				},
			},

			// ================= CONTROL =================
			{ tag: "toggle", prop: { label: "Disable", name: "disable" } },
			{ tag: "toggle", prop: { label: "Kunci Global", name: "kunci" } },
			{ tag: "toggle", prop: { label: "Setujui Global", name: "setujui" } },
			{ tag: "textarea", prop: { label: "Keterangan", name: "keterangan" } },
		],
	},
};

/* ======================================================
   2️⃣ PERIODE RPJMD
====================================================== */

UIConfig.periode_rpjmd = {
	layout: { columns: 1 },

	validation: {
		periode_mulai: { required: true },
		periode_selesai: { required: true },
	},

	form: {
		elements: [
			{
				tag: "rangeCalendar",
				prop: {
					label: "Periode RPJMD",
					nameStart: "periode_mulai",
					nameEnd: "periode_selesai",
					calendarType: "year",
				},
			},

			{
				tag: "fieldTextarea",
				prop: { label: "Keterangan", name: "keterangan", atribut: `rows="2"` },
			},
			{ tag: "fieldCheckbox", prop: { label: "Aktif", name: "status_aktif" } },
		],
	},
};
/* ======================================================
   3️⃣ RENSTRA MODULES
====================================================== */

UIConfig.renstra_neo = {
	validation: {
		periode_id: { required: true },
		visi: { required: true },
	},
	layout: { columns: 1 },
	form: {
		elements: [
			{
				tag: "fieldDropdown",
				prop: {
					label: "Periode RPJMD",
					name: "periode_id",
					source: "periode_rpjmd",
				},
			},
			{
				tag: "fieldTextarea",
				prop: { label: "Visi", name: "visi", atribut: `rows="3"` },
			},
			{ tag: "fieldCheckbox", prop: { label: "Status", name: "status" } },
			{ tag: "fieldCheckbox", prop: { label: "Kunci", name: "kunci" } },
			{ tag: "fieldCheckbox", prop: { label: "Setujui", name: "setujui" } },
			{
				tag: "fieldTextarea",
				prop: { label: "Keterangan", name: "keterangan", atribut: `rows="2"` },
			},
		],
	},
};

UIConfig.misi_renstra_neo = {
	validation: {
		renstra_id: { required: true },
		nama_misi: { required: true },
	},
	form: {
		elements: [
			{
				tag: "fieldDropdown",
				prop: {
					label: "Pilih Visi",
					name: "renstra_id",
					source: "renstra_neo",
				},
			},
			{
				tag: "fieldTextarea",
				prop: { label: "Nama Misi", name: "nama_misi", atribut: `rows="2"` },
			},
			{
				tag: "fieldTextarea",
				prop: { label: "Keterangan", name: "keterangan", atribut: `rows="2"` },
			},
		],
	},
};

UIConfig.tujuan_renstra_neo = {
	validation: {
		misi_id: { required: true },
		nama_tujuan: { required: true },
	},
	form: {
		elements: [
			{
				tag: "fieldDropdown",
				prop: { label: "Misi", name: "misi_id", source: "misi_renstra_neo" },
			},
			{
				tag: "fieldTextarea",
				prop: {
					label: "Nama Tujuan",
					name: "nama_tujuan",
					atribut: `rows="2"`,
				},
			},
			{
				tag: "fieldTextarea",
				prop: { label: "Keterangan", name: "keterangan", atribut: `rows="2"` },
			},
		],
	},
};

UIConfig.sasaran_renstra_neo = {
	validation: {
		tujuan_id: { required: true },
		nama_sasaran: { required: true },
	},
	form: {
		elements: [
			{
				tag: "fieldDropdown",
				prop: {
					label: "Tujuan",
					name: "tujuan_id",
					source: "tujuan_renstra_neo",
				},
			},
			{
				tag: "fieldTextarea",
				prop: {
					label: "Nama Sasaran",
					name: "nama_sasaran",
					atribut: `rows="2"`,
				},
			},
			{
				tag: "fieldTextarea",
				prop: { label: "Keterangan", name: "keterangan", atribut: `rows="2"` },
			},
		],
	},
};

UIConfig.indikator_sasaran_renstra_neo = {
	validation: {
		sasaran_id: { required: true },
		nama_indikator: { required: true },
		target_akhir: { required: true },
	},
	layout: { columns: 2 },
	form: {
		elements: [
			{
				tag: "fieldDropdown",
				prop: {
					label: "Sasaran",
					name: "sasaran_id",
					source: "sasaran_renstra_neo",
					search: true,
				},
			},
			{
				tag: "field",
				prop: { label: "Nama Indikator", name: "nama_indikator" },
			},
			{ tag: "field", prop: { label: "Satuan", name: "satuan" } },
			{ tag: "field", prop: { label: "Baseline", name: "baseline" } },
			{ tag: "field", prop: { label: "Target T1", name: "target_t1" } },
			{ tag: "field", prop: { label: "Target T2", name: "target_t2" } },
			{ tag: "field", prop: { label: "Target T3", name: "target_t3" } },
			{ tag: "field", prop: { label: "Target T4", name: "target_t4" } },
			{ tag: "field", prop: { label: "Target T5", name: "target_t5" } },
			{ tag: "field", prop: { label: "Target Akhir", name: "target_akhir" } },
			{
				tag: "fieldTextarea",
				prop: { label: "Keterangan", name: "keterangan", atribut: `rows="2"` },
			},
		],
	},
};

UIConfig.program_renstra_neo = {
	validation: {
		sasaran_id: { required: true },
		kode_program: { required: true },
	},
	form: {
		elements: [
			{
				tag: "fieldDropdown",
				prop: {
					label: "Sasaran",
					name: "sasaran_id",
					source: "sasaran_renstra_neo",
					search: true,
				},
			},
			{
				tag: "fieldDropdown",
				prop: {
					label: "Program",
					name: "kode_program",
					source: "rekening_kegiatan",
					search: true,
				},
			},
			{
				tag: "fieldTextarea",
				prop: { label: "Keterangan", name: "keterangan", atribut: `rows="2"` },
			},
		],
	},
};

UIConfig.indikator_program_renstra_neo = {
	validation: {
		program_id: { required: true },
		nama_indikator: { required: true },
		target_akhir: { required: true },
	},
	layout: { columns: 2 },
	form: {
		elements: [
			{
				tag: "fieldDropdown",
				prop: {
					label: "Program",
					name: "program_id",
					source: "program_renstra_neo",
					search: true,
				},
			},
			{
				tag: "field",
				prop: { label: "Nama Indikator", name: "nama_indikator" },
			},
			{ tag: "field", prop: { label: "Satuan", name: "satuan" } },
			{ tag: "field", prop: { label: "Baseline", name: "baseline" } },
			{ tag: "field", prop: { label: "Target T1", name: "target_t1" } },
			{ tag: "field", prop: { label: "Target T2", name: "target_t2" } },
			{ tag: "field", prop: { label: "Target T3", name: "target_t3" } },
			{ tag: "field", prop: { label: "Target T4", name: "target_t4" } },
			{ tag: "field", prop: { label: "Target T5", name: "target_t5" } },
			{ tag: "field", prop: { label: "Target Akhir", name: "target_akhir" } },
			{
				tag: "fieldTextarea",
				prop: { label: "Keterangan", name: "keterangan", atribut: `rows="2"` },
			},
		],
	},
};

UIConfig.kegiatan_renstra_neo = {
	validation: {
		program_id: { required: true },
		kode_kegiatan: { required: true },
		uraian: { required: true },
	},
	form: {
		elements: [
			{
				tag: "fieldDropdown",
				prop: {
					label: "Program",
					name: "program_id",
					source: "program_renstra_neo",
					search: true,
				},
			},
			{ tag: "field", prop: { label: "Kode Kegiatan", name: "kode_kegiatan" } },
			{
				tag: "fieldTextarea",
				prop: {
					label: "Nama Kegiatan",
					name: "uraian",
					atribut: `rows="2"`,
				},
			},
			{
				tag: "fieldTextarea",
				prop: { label: "Keterangan", name: "keterangan", atribut: `rows="2"` },
			},
		],
	},
};

UIConfig.sub_kegiatan_renstra_neo = {
	validation: {
		kegiatan_renstra_id: { required: true },
		master_sub_kegiatan_id: { required: true },
	},
	layout: { columns: 2 },
	form: {
		elements: [
			{
				tag: "fieldDropdown",
				prop: {
					label: "Kegiatan",
					name: "kegiatan_renstra_id",
					source: "kegiatan_renstra_neo",
					search: true,
					width: 16,
				},
			},
			{
				tag: "fieldDropdown",
				prop: {
					label: "Master Sub Kegiatan",
					name: "master_sub_kegiatan_id",
					source: "referensi_sub_kegiatan_renstra",
					parent: "kegiatan_renstra_id",
					search: true,
					width: 16,
				},
			},
			{ tag: "field", prop: { label: "Lokasi", name: "lokasi", width: 16 } },
			{
				tag: "field",
				prop: { label: "Kelompok Sasaran", name: "kelompok_sasaran", width: 16 },
			},
			{ tag: "fieldTextarea", prop: { label: "Indikator Keluaran", name: "indikator_keluaran", atribut: `rows="2"`, width: 16 } },
			{ tag: "field", prop: { label: "Satuan", name: "satuan", width: 16 } },
			{ tag: "field", prop: { label: "Baseline", name: "baseline", width: 16 } },
			{ tag: "field", prop: { label: "Target T1", name: "target_t1" } },
			{
				tag: "field",
				prop: { label: "Anggaran T1", name: "anggaran_t1", format: "currency" },
			},
			{ tag: "field", prop: { label: "Target T2", name: "target_t2" } },
			{
				tag: "field",
				prop: { label: "Anggaran T2", name: "anggaran_t2", format: "currency" },
			},
			{ tag: "field", prop: { label: "Target T3", name: "target_t3" } },
			{
				tag: "field",
				prop: { label: "Anggaran T3", name: "anggaran_t3", format: "currency" },
			},
			{ tag: "field", prop: { label: "Target T4", name: "target_t4" } },
			{
				tag: "field",
				prop: { label: "Anggaran T4", name: "anggaran_t4", format: "currency" },
			},
			{ tag: "field", prop: { label: "Target T5", name: "target_t5" } },
			{
				tag: "field",
				prop: { label: "Anggaran T5", name: "anggaran_t5", format: "currency" },
			},
			{ tag: "field", prop: { label: "Target Akhir", name: "target_akhir", width: 16 } },
			{
				tag: "fieldTextarea",
				prop: {
					label: "Keterangan",
					name: "keterangan",
					atribut: `rows="2"`,
					width: 16,
				},
			},
		],
	},
};
/* ======================================================
   4️⃣ REFERENSI MODULES (SEMUA FLAT)
====================================================== */
/* ======================================================
   REFERENSI – URUSAN
====================================================== */

UIConfig.urusan = {
	validation: {
		kode: { required: true },
		kode_aset: { required: true },
		uraian: { required: true },
	},
	form: {
		elements: [
			{ tag: "field", prop: { label: "Kode", name: "kode" } },
			{ tag: "field", prop: { label: "Uraian", name: "uraian" } },
		],
	},
};

/* ======================================================
   REFERENSI – BIDANG
====================================================== */

UIConfig.bidang = {
	validation: {
		parent_kode: { required: true },
		kode: { required: true },
		uraian: { required: true },
	},
	form: {
		elements: [
			{
				tag: "fieldDropdown",
				prop: {
					label: "Urusan",
					name: "parent_kode",
					source: "rekening_kegiatan",
					filter: { level: "urusan" },
					search: true,
				},
			},
			{ tag: "field", prop: { label: "Kode", name: "kode" } },
			{ tag: "field", prop: { label: "Uraian", name: "uraian" } },
		],
	},
};

/* ======================================================
   REFERENSI – PROGRAM
====================================================== */

UIConfig.program = {
	validation: {
		parent_kode: { required: true },
		kode: { required: true },
		uraian: { required: true },
	},
	form: {
		elements: [
			{
				tag: "fieldDropdown",
				prop: {
					label: "Bidang",
					name: "parent_kode",
					source: "rekening_kegiatan",
					filter: { level: "bidang" },
					search: true,
				},
			},
			{ tag: "field", prop: { label: "Kode", name: "kode" } },
			{ tag: "field", prop: { label: "Uraian", name: "uraian" } },
		],
	},
};

/* ======================================================
   REFERENSI – KEGIATAN
====================================================== */

UIConfig.kegiatan = {
	validation: {
		parent_kode: { required: true },
		kode: { required: true },
		uraian: { required: true },
	},
	form: {
		elements: [
			{
				tag: "fieldDropdown",
				prop: {
					label: "Program",
					name: "parent_kode",
					source: "rekening_kegiatan",
					filter: { level: "program" },
					search: true,
				},
			},
			{ tag: "field", prop: { label: "Kode", name: "kode" } },
			{ tag: "field", prop: { label: "Uraian", name: "uraian" } },
		],
	},
};

/* ======================================================
   REFERENSI – SUB KEGIATAN
====================================================== */

UIConfig.sub_kegiatan = {
	validation: {
		parent_kode: { required: true },
		kode: { required: true },
		uraian: { required: true },
		satuan: { required: true },
	},
	form: {
		elements: [
			{
				tag: "fieldDropdown",
				prop: {
					label: "Kegiatan",
					name: "parent_kode",
					source: "rekening_kegiatan",
					filter: {
						level: "kegiatan",
					},
					search: true,
				},
			},

			{ tag: "field", prop: { label: "Kode", name: "kode" } },
			{ tag: "field", prop: { label: "Uraian", name: "uraian" } },

			{
				tag: "fieldDropdown",
				prop: {
					label: "Satuan",
					name: "satuan",
					source: "satuan_teks",
					search: true,
				},
			},

			{
				tag: "fieldTextarea",
				prop: { label: "Kinerja", name: "kinerja", atribut: `rows="2"` },
			},

			{
				tag: "fieldTextarea",
				prop: { label: "Indikator", name: "indikator", atribut: `rows="2"` },
			},
		],
	},
};

/* ======================================================
   SUB KEGIATAN ANGGARAN
   (RENJA / RKA / DPA)
====================================================== */

UIConfig.sub_kegiatan_anggaran = {
	validation: {
		kd_sub_keg: { required: true },
		output: { required: true },
		satuan_output: { required: true },
		batas_anggaran: { required: true },
	},
	title: "Sub Kegiatan",
	table: "sub_kegiatan",

	form: {
		elements: [
			{
				tag: "fieldDropdown",
				prop: {
					label: "Sub Kegiatan",
					name: "kd_sub_keg",
					source: "rekening_kegiatan",
					search: true,
				},
			},
			{
				tag: "fieldTextarea",
				prop: { label: "Output Sub Kegiatan", name: "output", atribut: `rows="2"` },
			},
			{
				tag: "fieldDropdown",
				prop: { label: "Satuan Output", name: "satuan_output", source: "satuan_teks", search: true },
			},
			{
				tag: "field",
				prop: { label: "Batas/Pagu Anggaran", name: "batas_anggaran", type: "number", atribut: `min="0" step="0.01"` },
			},
		],
	},
};

UIConfig.akun = {
	validation: {
		kode: { required: true },
		uraian: { required: true },
	},
	form: {
		elements: [
            {tag:"fieldDropdown",prop:{label:"Peraturan",name:"peraturan",source:"peraturan",search:true}},
			{ tag: "field", prop: { label: "Kode", name: "kode" } },
			{ tag: "field", prop: { label: "Uraian", name: "uraian" } },
			{ tag: "fieldTextarea", prop: { label: "Keterangan", name: "keterangan", atribut: `rows="3"` } },
		],
	},
};

/* ======================================================
   SATUAN (ADD / EDIT)
====================================================== */

UIConfig.satuan = {
	layout: { columns: 1 },
	validation: {
		value: { required: true },
		uraian: { required: true },
	},
	form: {
		elements: [
			{ tag: "field", prop: { label: "Value", name: "value" } },

			{ tag: "field", prop: { label: "Uraian", name: "uraian" } },

			{
				tag: "fieldTextarea",
				prop: {
					label: "Keterangan",
					name: "keterangan",
					atribut: `rows="2"`,
				},
			},
		],
	},
};

UIConfig.organisasi = {
	form: {
		elements: [
			{ tag: "field", prop: { label: "Kode", name: "kode" } },
			{ tag: "field", prop: { label: "Uraian", name: "uraian" } },
			{ tag: "field", prop: { label: "Alamat", name: "alamat" } },
			{ tag: "field", prop: { label: "Keterangan", name: "keterangan" } },
		],
	},
};

UIConfig.wilayah = {
	form: {
		elements: [
			{ tag: "field", prop: { label: "Kode", name: "kode" } },
			{ tag: "field", prop: { label: "Uraian", name: "uraian" } },
			{ tag: "field", prop: { label: "Status", name: "status" } },
		],
	},
};

UIConfig.peraturan = {
 validation:{kode:{required:true},nomor:{required:true},judul:{required:true},type_dok:{required:true},bentuk:{required:true},bentuk_singkat:{required:true},t4_penetapan:{required:true},tgl_penetapan:{required:true},tgl_pengundangan:{required:true},keterangan:{required:true}},
 form:{elements:[
  {tag:"field",prop:{label:"Kode Dokumen",name:"kode"}},
  {tag:"field",prop:{label:"Jenis Dokumen",name:"type_dok"}},
  {tag:"field",prop:{label:"Nomor",name:"nomor"}},
  {tag:"fieldTextarea",prop:{label:"Judul",name:"judul"}},
  {tag:"field",prop:{label:"Judul Singkat",name:"judul_singkat"}},
  {tag:"field",prop:{label:"Bentuk Peraturan",name:"bentuk"}},
  {tag:"field",prop:{label:"Singkatan Bentuk",name:"bentuk_singkat"}},
  {tag:"field",prop:{label:"Tempat Penetapan",name:"t4_penetapan"}},
  {tag:"fieldCalendar",prop:{label:"Tanggal Penetapan",name:"tgl_penetapan",calendarType:"date"}},
  {tag:"fieldCalendar",prop:{label:"Tanggal Pengundangan",name:"tgl_pengundangan",calendarType:"date"}},
  {tag:"field",prop:{label:"Status",name:"status"}},
  {tag:"fieldTextarea",prop:{label:"Keterangan",name:"keterangan",atribut:'maxlength="255"'}}
 ]}
};
// ======================================================
// 🔥 TATA NASKAH VALIDATION
// ======================================================
UIConfig.trx_naskah_dinas = {
	validation: {
		nomor: { required: true },
		tanggal_surat: { required: true },
		perihal: { required: true },
		penandatangan: { required: true },
		jbt_pemberi_tgs: { required: true },
		pangkat_pemberi_tgs: { required: true },
		asn: { required: true },
	},
	form: {
		elements: [
			{ tag: "field", prop: { label: "Nomor", name: "nomor" } },
			{ tag: "field", prop: { label: "Perihal", name: "perihal" } },
			{ tag: "field", prop: { label: "Status", name: "workflow_status" } },
			{ tag: "field", prop: { label: "OPD", name: "kd_opd" } },
			{ tag: "fieldCalendar", prop: { label: "Tanggal Dibuat", name: "tgl_insert", calendarType: "datetime" } },
		],
	},
};
UIConfig.rekanan = {
	validation: {
		nama_perusahaan: { required: true },
		npwp: { required: true },
		alamat: { required: true },
		direktur: { required: true },
	},

	form: {
		elements: [
			// DATA PERUSAHAAN
			{ tag: "divider", prop: { label: "Data Perusahaan" } },

			{
				tag: "field",
				prop: { label: "Nama Perusahaan", name: "nama_perusahaan", width: 16 },
			},

			{ tag: "field", prop: { label: "NPWP", name: "npwp" } },
			{ tag: "field", prop: { label: "Email", name: "email" } },

			{
				tag: "fieldTextarea",
				prop: {
					label: "Alamat Perusahaan",
					name: "alamat",
					atribut: `rows="2"`,
				},
			},

			// DATA REKENING
			{ tag: "divider", prop: { label: "Data Rekening" } },

			{ tag: "field", prop: { label: "Nomor Rekening", name: "no_rekening" } },
			{ tag: "field", prop: { label: "Bank", name: "bank_rekening" } },

			{
				tag: "field",
				prop: {
					label: "Atas Nama Rekening",
					name: "atas_nama_rekening",
					width: 16,
				},
			},

			// DATA DIREKTUR
			{ tag: "divider", prop: { label: "Data Direktur" } },

			{ tag: "field", prop: { label: "Nama Direktur", name: "direktur" } },
			{ tag: "field", prop: { label: "Jabatan", name: "jabatan" } },
			{ tag: "field", prop: { label: "No KTP", name: "no_ktp" } },

			{
				tag: "fieldTextarea",
				prop: {
					label: "Alamat Direktur",
					name: "alamat_dir",
					atribut: `rows="2"`,
				},
			},

			// AKTA PENDIRIAN
			{ tag: "divider", prop: { label: "Akta Pendirian" } },

			{
				tag: "field",
				prop: { label: "No Akta Pendirian", name: "no_akta_pendirian" },
			},

			{
				tag: "field",
				prop: { label: "Notaris", name: "nama_notaris_pendirian" },
			},

			{
				tag: "field",
				prop: {
					label: "Alamat Notaris",
					name: "lokasi_notaris_pendirian",
					width: 16,
				},
			},

			{
				tag: "fieldCalendar",
				prop: {
					label: "Tanggal Akta Pendirian",
					name: "tgl_akta_pendirian",
					calendarType: "date",
				},
			},

			{ tag: "fieldFile", prop: { label: "Upload Dokumen", name: "file" } },

			{
				tag: "fieldTextarea",
				prop: { label: "Keterangan", name: "keterangan", atribut: `rows="2"` },
			},

			{ tag: "fieldCheckbox", prop: { label: "Non Aktif", name: "disable" } },
		],
	},
};
UIConfig.rekanan_akta = {
	layout: { columns: 2 },

	validation: {
		no_akta: { required: true },
		tgl_akta: { required: true },
	},

	form: {
		elements: [
			{
				tag: "hidden",
				prop: { name: "rekanan_id" },
			},

			{
				tag: "fieldDropdown",
				prop: {
					label: "Jenis Akta",
					name: "jenis_akta",
					options: [
						{ value: "pendirian", text: "Pendirian" },
						{ value: "perubahan", text: "Perubahan" },
					],
				},
			},

			{
				tag: "field",
				prop: { label: "Nomor Akta", name: "no_akta" },
			},

			{
				tag: "fieldCalendar",
				prop: {
					label: "Tanggal Akta",
					name: "tgl_akta",
					calendarType: "date",
				},
			},

			{
				tag: "field",
				prop: { label: "Nama Notaris", name: "nama_notaris" },
			},

			{
				tag: "field",
				prop: { label: "Lokasi Notaris", name: "lokasi_notaris" },
			},
		],
	},
};
UIConfig.sumber_dana = {
	form: {
		elements: [
			{ tag: "field", prop: { label: "Kode", name: "kode" } },
			{ tag: "field", prop: { label: "Uraian", name: "uraian" } },
			{ tag: "field", prop: { label: "Keterangan", name: "keterangan" } },
		],
	},
};

UIConfig.mapping = {
	layout: { columns: 1 },
	validation: {
		master_biaya_id: { required: true },
		kd_akun: { required: true },
	},

	form: {
		elements: [
			/* =====================================
TIPE STANDAR BIAYA
===================================== */

			{
				tag: "field",
				prop: {
					label: "Tipe Standar Biaya",
					name: "tipe",
					readonly: true,
				},
			},

			/* =====================================
SEARCH MASTER BIAYA
===================================== */

			{
				tag: "search",
				prop: {
					label: "Cari Standar Biaya",
					name: "master_biaya_id",
					source: "master_biaya",
					labelField: "uraian_label",
				},
			},

			/* =====================================
LABEL HASIL SEARCH
===================================== */

			{
				tag: "field",
				prop: {
					label: "Uraian",
					name: "uraian_label",
					readonly: true,
				},
			},

			/* =====================================
AKUN BELANJA
===================================== */

			{
				tag: "lookupDropdown",
				prop: {
					label: "Akun Belanja",
					name: "kd_akun",
					source: "akun_neo",
				},
			},

		],
	},
};

UIConfig.aset = {
	form: {
		elements: [
            {tag:"fieldDropdown",prop:{label:"Peraturan",name:"peraturan",source:"peraturan",search:true}},
			{ tag: "field", prop: { label: "Kode", name: "kode" } },
			{ tag: "field", prop: { label: "Uraian", name: "uraian" } },
		],
	},
};
/* ======================================================
   STANDAR HARGA
====================================================== */

UIConfig.sbu = {
	layout: { columns: 1 },
	validation: {
		kode: { required: true },
		uraian: { required: true },
		satuan_id: { required: true },
		harga: { required: true },
	},
	form: {
		elements: [
			{ tag: "field", prop: { label: "Kode", name: "kode" } },
			{
				tag: "fieldDropdown",
				prop: {
					label: "Kode Aset / Barang (kode dan uraian)",
					name: "kode_aset",
					source: "aset",
					search: true,
				},
			},
			{ tag: "field", prop: { label: "Kelompok Barang", name: "kelompok_barang" } },
			{ tag: "field", prop: { label: "Uraian", name: "uraian" } },
			{ tag: "field", prop: { label: "Spesifikasi", name: "spesifikasi" } },
			{
				tag: "fieldDropdown",
				prop: { label: "Satuan", name: "satuan_id", source: "satuan", table: false },
			},
			{ tag: "field", prop: { label: "Satuan", name: "satuan", readonly: true } },
			{
				tag: "field",
				prop: {
					label: "Harga Satuan",
					name: "harga",
					format: "currency",
				},
			},
			{ tag: "field", prop: { label: "TKDN (%)", name: "tkdn", type: "number" } },
			{ tag: "fieldTextarea", prop: { label: "Keterangan", name: "keterangan" } },
		],
	},
};

UIConfig.ssh = {
	layout: { columns: 1 },
	validation: { ...UIConfig.sbu.validation },
	form: { elements: [...UIConfig.sbu.form.elements] },
};

UIConfig.asb = {
	layout: { columns: 1 },
	validation: { ...UIConfig.sbu.validation },
	form: { elements: [...UIConfig.sbu.form.elements] },
};

UIConfig.hspk = {
	layout: { columns: 1 },
	validation: { ...UIConfig.sbu.validation },
	form: { elements: [...UIConfig.sbu.form.elements] },
};
UIConfig.asn = {
	table: { maxColumns: 7, columnOrder: ['nama', 'jabatan', 'golongan', 'ruang', 'nip', 'gelar', 'gelar_depan'] },
	layout: { columns: 1 },
	validation: { nama: { required: true }, nip: { required: true },golongan:{required:true},ruang:{required:true} },
	form: {
		elements: [
            {tag:"fieldDropdown",prop:{label:"Golongan",name:"golongan", tablePriority: 10, tableWidth: "compact",options:[{value:"1",text:"I"},{value:"2",text:"II"},{value:"3",text:"III"},{value:"4",text:"IV"}]}},
            {tag:"fieldDropdown",prop:{label:"Ruang",name:"ruang", tablePriority: 10, tableWidth: "compact",options:["a","b","c","d","e"].map(x=>({value:x,text:x}))}},
			{ tag: "field", prop: { label: "Nama Lengkap", name: "nama", tablePriority: 10 } },
			{ tag: "fieldAction", prop: { label: "NIP", name: "nip", tablePriority: 10 } },
			{ tag: "field", prop: { label: "Gelar", name: "gelar", tablePriority: 10 } },
			{ tag: "field", prop: { label: "Gelar Depan", name: "gelar_depan", tablePriority: 10 } },

			{
				tag: "fieldDropdown",
				prop: {
					label: "Kelompok Jabatan",
					name: "kelompok",
					options: [
						{ value: "1", text: "Kepala OPD" },
						{ value: "2", text: "Sekretaris" },
						{ value: "3", text: "Kepala Bidang" },
						{ value: "4", text: "ASN" },
						{ value: "5", text: "non ASN" },
					],
				},
			},

			{ tag: "field", prop: { label: "Jabatan", name: "jabatan", tablePriority: 10 } },
			{ tag: "field", prop: { label: "Tempat Lahir", name: "t4_lahir" } },
			{
				tag: "fieldCalendar",
				prop: {
					label: "Tanggal Lahir",
					name: "tgl_lahir",
					calendarType: "date",
				},
			},

			{ tag: "field", prop: { label: "No KTP", name: "no_ktp" } },
			{ tag: "field", prop: { label: "NPWP", name: "npwp" } },
			{ tag: "field", prop: { label: "Alamat", name: "alamat" } },
			{ tag: "field", prop: { label: "Kontak Person", name: "kontak_person" } },
			{ tag: "field", prop: { label: "Email", name: "email" } },

			{
				tag: "fieldTextarea",
				prop: { label: "Keterangan", name: "keterangan", atribut: `rows="2"` },
			},
			{ tag: "fieldCheckbox", prop: { label: "Non Aktif", name: "disable" } },
		],
	},
};

UIConfig.pppk = {
	layout: { columns: 1 }, validation: { nama: { required: true }, nip: { required: true } },
	form: { elements: [
		{ tag: "field", prop: { label: "Nama Lengkap", name: "nama" } },
		{ tag: "fieldAction", prop: { label: "Nomor Induk PPPK", name: "nip" } },
		{ tag: "field", prop: { label: "Tempat Lahir", name: "t4_lahir", required:true } },
		{ tag: "fieldCalendar", prop: { label: "Tanggal Lahir", name: "tgl_lahir", calendarType:"date", required:true } },
		{ tag: "field", prop: { label: "Golongan", name: "golongan", required:true } },
		{ tag: "field", prop: { label: "Ruang", name: "ruang", required:true, atribut:'maxlength="10"' } },
		{ tag: "field", prop: { label: "Jabatan", name: "jabatan" } },
		{ tag: "field", prop: { label: "Unit Kerja", name: "unit_kerja" } },
		{ tag: "field", prop: { label: "Status Kepegawaian", name: "status_kepeg" } },
		{ tag: "fieldHidden", prop: { name: "jenis_kepeg", default: "PPPK" } },
		{ tag: "fieldTextarea", prop: { label: "Keterangan", name: "keterangan" } }
	] }
};

const pegawaiDropdown = { source: "asn", valueField: "id", textField: "nama", search: true };
UIConfig.riwayat_jabatan = {
 table:{title:"Riwayat Jabatan ASN",maxColumns:7,columnOrder:["pegawai_id","jabatan","unit_kerja","tmt","tanggal_selesai","nomor_sk","tanggal_sk"]},
 layout:{columns:1},validation:{pegawai_id:{required:true},jabatan:{required:true},tmt:{required:true}},form:{elements:[
 {tag:"fieldDropdown",prop:{label:"Nama ASN",name:"pegawai_id",...pegawaiDropdown,tablePriority:10}},
 {tag:"field",prop:{label:"Nomor SK",name:"nomor_sk",tablePriority:10}},
 {tag:"fieldCalendar",prop:{label:"Tanggal SK",name:"tanggal_sk",calendarType:"date",tablePriority:10}},
 {tag:"field",prop:{label:"Jabatan",name:"jabatan",tablePriority:10}},
 {tag:"fieldDropdown",prop:{label:"Kelompok Jabatan",name:"kelompok",table:false,options:[{value:"1",text:"Kepala OPD"},{value:"2",text:"Sekretaris"},{value:"3",text:"Kepala Bidang"},{value:"4",text:"ASN"},{value:"5",text:"Non ASN"}]}},
 {tag:"field",prop:{label:"Unit Kerja",name:"unit_kerja",tablePriority:10,roles:["super_admin","admin_wilayah","tapd"]}},
 {tag:"fieldCalendar",prop:{label:"TMT / Mulai Berlaku",tableLabel:"TMT",name:"tmt",calendarType:"date",tablePriority:10}},
 {tag:"fieldCalendar",prop:{label:"Tanggal Selesai",name:"tanggal_selesai",calendarType:"date",tablePriority:10}},
 {tag:"fieldTextarea",prop:{label:"Keterangan",name:"keterangan",table:false}},
 {tag:"fieldCheckbox",prop:{label:"Nonaktifkan Riwayat",name:"disable",table:false}}
 ]}};
UIConfig.riwayat_pangkat = {
 table:{title:"Riwayat Pangkat ASN",maxColumns:7,columnOrder:["pegawai_id","golongan","ruang","tmt","nomor_sk","tanggal_sk","masa_kerja_tahun"]},
 layout:{columns:1},validation:{pegawai_id:{required:true},golongan:{required:true},ruang:{required:true},tmt:{required:true}},form:{elements:[
 {tag:"fieldDropdown",prop:{label:"Nama ASN",name:"pegawai_id",...pegawaiDropdown,tablePriority:10}},
 {tag:"field",prop:{label:"Nomor SK",name:"nomor_sk",tablePriority:10}},
 {tag:"fieldCalendar",prop:{label:"Tanggal SK",name:"tanggal_sk",calendarType:"date",tablePriority:10}},
 {tag:"fieldDropdown",prop:{label:"Golongan",name:"golongan",tablePriority:10,options:["I","II","III","IV"].map((v,i)=>({value:String(i+1),text:v}))}},
 {tag:"fieldDropdown",prop:{label:"Ruang",name:"ruang",tablePriority:10,options:["a","b","c","d","e"].map(v=>({value:v,text:v}))}},
 {tag:"fieldCalendar",prop:{label:"TMT / Mulai Berlaku",tableLabel:"TMT",name:"tmt",calendarType:"date",tablePriority:10}},
 {tag:"field",prop:{label:"Masa Kerja (tahun)",name:"masa_kerja_tahun",type:"number",tablePriority:10}},
 {tag:"fieldTextarea",prop:{label:"Keterangan",name:"keterangan",table:false}},
 {tag:"fieldCheckbox",prop:{label:"Nonaktifkan Riwayat",name:"disable",table:false}}
 ]}};
UIConfig.cuti = { layout: { columns: 1 }, validation: { pegawai_id:{required:true},jenis_cuti:{required:true},tanggal_mulai:{required:true},tanggal_selesai:{required:true} }, form:{elements:[
	{tag:"fieldDropdown",prop:{label:"Pegawai",name:"pegawai_id",...pegawaiDropdown}}, {tag:"field",prop:{label:"Nomor Surat",name:"nomor_surat"}},
	{tag:"fieldDropdown",prop:{label:"Jenis Cuti",name:"jenis_cuti",options:[{value:"tahunan",text:"Cuti Tahunan"},{value:"sakit",text:"Cuti Sakit"},{value:"melahirkan",text:"Cuti Melahirkan"},{value:"alasan_penting",text:"Alasan Penting"}]}},
	{tag:"fieldCalendar",prop:{label:"Tanggal Mulai",name:"tanggal_mulai",calendarType:"date"}}, {tag:"fieldCalendar",prop:{label:"Tanggal Selesai",name:"tanggal_selesai",calendarType:"date"}},
	{tag:"field",prop:{label:"Jumlah Hari",name:"jumlah_hari",type:"number"}}, {tag:"fieldDropdown",prop:{label:"Status",name:"status",options:[{value:"diajukan",text:"Diajukan"},{value:"disetujui",text:"Disetujui"},{value:"ditolak",text:"Ditolak"},{value:"selesai",text:"Selesai"}]}},
	{tag:"fieldTextarea",prop:{label:"Keterangan",name:"keterangan"}}
]}};
UIConfig.sk_pegawai = { layout: { columns: 1 }, validation: { pegawai_id:{required:true},nomor_sk:{required:true},jenis_sk:{required:true} }, form:{elements:[
	{tag:"fieldDropdown",prop:{label:"Pegawai",name:"pegawai_id",...pegawaiDropdown}}, {tag:"field",prop:{label:"Nomor SK",name:"nomor_sk"}},
	{tag:"fieldCalendar",prop:{label:"Tanggal SK",name:"tanggal_sk",calendarType:"date"}}, {tag:"field",prop:{label:"Jenis SK",name:"jenis_sk"}},
	{tag:"fieldTextarea",prop:{label:"Tentang",name:"tentang"}}, {tag:"fieldFile",prop:{label:"Dokumen SK (PDF)",name:"file",accept:".pdf"}},
	{tag:"fieldTextarea",prop:{label:"Keterangan",name:"keterangan"}}
]}};
UIConfig.pejabat_tahunan = {layout:{columns:1},validation:{jenis_pejabat:{required:true},pegawai_id:{required:true},nomor_sk:{required:true},berlaku_mulai:{required:true},berlaku_sampai:{required:true}},form:{elements:[
	{tag:"fieldDropdown",prop:{label:"Jenis Pejabat",name:"jenis_pejabat",options:[{value:"PA_KPA",text:"Pengguna Anggaran / KPA"},{value:"PPK",text:"Pejabat Pembuat Komitmen (per Sub Kegiatan)"},{value:"PPTK",text:"PPTK (per Sub Kegiatan)"},{value:"PPK_SKPD",text:"Pejabat Penatausahaan Keuangan"},{value:"BENDAHARA",text:"Bendahara"},{value:"PEJABAT_PENGADAAN",text:"Pejabat Pengadaan"},{value:"PEJABAT_LAINNYA",text:"Pejabat Lainnya"}]}},
	{tag:"fieldDropdown",prop:{label:"Nama Pegawai",name:"pegawai_id",...pegawaiDropdown}},
	{tag:"field",prop:{label:"Nama Pejabat (otomatis dari pegawai)",tableLabel:"Nama Pejabat",tablePriority:10,name:"nama_pegawai",readonly:true}},
	{tag:"field",prop:{label:"NIP (otomatis dari pegawai)",tableLabel:"NIP",tablePriority:9,name:"nip",readonly:true}},
	{tag:"field",prop:{label:"Nomor SK",name:"nomor_sk"}},{tag:"fieldCalendar",prop:{label:"Tanggal SK",name:"tanggal_sk",calendarType:"date"}},
	{tag:"fieldCalendar",prop:{label:"Berlaku Mulai",name:"berlaku_mulai",calendarType:"date"}},{tag:"fieldCalendar",prop:{label:"Berlaku Sampai",name:"berlaku_sampai",calendarType:"date"}},
	{tag:"fieldDropdown",prop:{label:"Sub Kegiatan (wajib untuk PPK/PPTK)",name:"kd_sub_keg",source:"rekening_kegiatan",filter:{level:"sub_kegiatan"},search:true}},
	{tag:"fieldTextarea",prop:{label:"Keterangan",name:"keterangan"}}
]}};

UIConfig.pejabat_tahunan_kelola = UIConfig.pejabat_tahunan;

UIConfig.global_print = {
	layout: { columns: 2 },
	form: {
		elements: [
			{ tag: "fieldHidden", prop: { name: "id_row" } },

			{
				tag: "fieldDropdown",
				prop: {
					label: "Ukuran Kertas",
					name: "ukuran_kertas",
					options: [
						{ value: "A4", text: "A4" },
						{ value: "F4", text: "F4" },
						{ value: "Legal", text: "Legal" },
					],
				},
			},

			{
				tag: "field",
				prop: { label: "Ukuran Huruf (%)", name: "ukuran_huruf" },
			},
			{
				tag: "fieldCheckbox",
				prop: { label: "Aktifkan Header", name: "header" },
			},
			{
				tag: "fieldCheckbox",
				prop: { label: "Aktifkan Footer", name: "footer" },
			},
		],
	},
};
UIConfig.rpjmd_kabupaten={layout:{columns:1},validation:{nama_dokumen:{required:true},berlaku_mulai:{required:true}},form:{elements:[
	{tag:"field",prop:{label:"Nama Dokumen RPJMD",name:"nama_dokumen"}},{tag:"field",prop:{label:"Nomor Perda",name:"nomor_perda"}},
	{tag:"fieldCalendar",prop:{label:"Tanggal Perda",name:"tanggal_perda",calendarType:"date"}},{tag:"fieldCalendar",prop:{label:"Berlaku Mulai",name:"berlaku_mulai",calendarType:"date"}},{tag:"fieldCalendar",prop:{label:"Berlaku Sampai (default 5 tahun)",name:"berlaku_sampai",calendarType:"date"}},
	{tag:"fieldTextarea",prop:{label:"Visi",name:"visi"}},{tag:"fieldTextarea",prop:{label:"Misi",name:"misi"}},{tag:"fieldTextarea",prop:{label:"Sasaran",name:"sasaran"}},{tag:"fieldTextarea",prop:{label:"Indikator",name:"indikator"}},
	{tag:"fieldDropdown",prop:{label:"Status",name:"status",options:[{value:"draft",text:"Draft"},{value:"berlaku",text:"Berlaku"},{value:"berakhir",text:"Berakhir"}]}},{tag:"fieldTextarea",prop:{label:"Keterangan",name:"keterangan"}}
]}};
UIConfig.usulan_pembangunan={layout:{columns:1},validation:{jenis_usulan:{required:true},pengusul:{required:true},uraian:{required:true}},form:{elements:[
	{tag:"fieldDropdown",prop:{label:"Sumber Usulan",name:"jenis_usulan",options:[{value:"musrenbang",text:"Musrenbang"},{value:"pokir_dprd",text:"Pokok Pikiran DPRD"},{value:"masyarakat",text:"Usulan Masyarakat"}]}},{tag:"field",prop:{label:"Pengusul",name:"pengusul"}},{tag:"field",prop:{label:"NIK/Nomor Identitas",name:"nik_no_identitas"}},
	{tag:"fieldTextarea",prop:{label:"Alamat",name:"alamat"}},{tag:"field",prop:{label:"Desa/Kelurahan",name:"desa_kelurahan"}},{tag:"field",prop:{label:"Kecamatan",name:"kecamatan"}},{tag:"fieldTextarea",prop:{label:"Uraian Usulan",name:"uraian"}},{tag:"field",prop:{label:"Volume",name:"volume",type:"number"}},{tag:"field",prop:{label:"Satuan",name:"satuan"}},{tag:"fieldTextarea",prop:{label:"Lokasi",name:"lokasi"}},{tag:"field",prop:{label:"Perkiraan Anggaran",name:"perkiraan_anggaran",type:"number"}},{tag:"field",prop:{label:"Prioritas",name:"prioritas",type:"number"}},
	{tag:"fieldDropdown",prop:{label:"Status",name:"status",options:[{value:"diusulkan",text:"Diusulkan"},{value:"diverifikasi",text:"Diverifikasi"},{value:"diterima",text:"Diterima"},{value:"ditolak",text:"Ditolak"},{value:"diakomodasi",text:"Diakomodasi"}]}},{tag:"fieldTextarea",prop:{label:"Catatan Verifikasi",name:"catatan_verifikasi"}}
]}};
UIConfig.evaluasi_renja={layout:{columns:1},validation:{triwulan:{required:true},kd_sub_keg:{required:true},indikator:{required:true}},form:{elements:[
	{tag:"fieldDropdown",prop:{label:"Triwulan",name:"triwulan",options:[{value:"1",text:"Triwulan I"},{value:"2",text:"Triwulan II"},{value:"3",text:"Triwulan III"},{value:"4",text:"Triwulan IV"}]}},{tag:"fieldDropdown",prop:{label:"Target Renja yang Dievaluasi",name:"renja_kinerja_id",source:"renja_kinerja_dropdown",search:true}},{tag:"fieldDropdown",prop:{label:"Sub Kegiatan",name:"kd_sub_keg",source:"sub_kegiatan_penugasan",search:true}},{tag:"fieldTextarea",prop:{label:"Indikator Kinerja",name:"indikator"}},{tag:"field",prop:{label:"Satuan",name:"satuan"}},
	{tag:"field",prop:{label:"Target Tahunan",name:"target_tahunan",type:"number"}},{tag:"field",prop:{label:"Target Triwulan",name:"target_triwulan",type:"number"}},{tag:"field",prop:{label:"Realisasi Triwulan",name:"realisasi_triwulan",type:"number"}},{tag:"field",prop:{label:"Realisasi Kumulatif",name:"realisasi_kumulatif",type:"number"}},{tag:"field",prop:{label:"Pagu Anggaran",name:"pagu_anggaran",type:"number"}},{tag:"field",prop:{label:"Realisasi Anggaran Triwulan",name:"realisasi_anggaran_triwulan",type:"number"}},{tag:"field",prop:{label:"Realisasi Anggaran Kumulatif",name:"realisasi_anggaran_kumulatif",type:"number"}},
	{tag:"fieldTextarea",prop:{label:"Faktor Pendorong",name:"faktor_pendorong"}},{tag:"fieldTextarea",prop:{label:"Faktor Penghambat",name:"faktor_penghambat"}},{tag:"fieldTextarea",prop:{label:"Tindak Lanjut",name:"tindak_lanjut"}},{tag:"fieldDropdown",prop:{label:"Status",name:"status",options:[{value:"draft",text:"Draft"},{value:"dikirim",text:"Dikirim ke Bappeda"},{value:"diverifikasi",text:"Diverifikasi"},{value:"perbaikan",text:"Perlu Perbaikan"}]}}
]}};
UIConfig.__importFactory = function (tbl, templateFile) {
	const templateHtml = `<a href="/template_import?tabel=${encodeURIComponent(tbl)}" target="_blank">Download Template ${tbl}</a>`;

	return {
		layout: { columns: 1 },
		form: {
			elements: [
				{
					tag: "alert",
					prop: {
						variant: "info",
						icon: "info circle",
						title: "Petunjuk Import Data",
						message: `
                            Gunakan template resmi berikut:<br>
                            ${templateHtml}<br><br>
                            Pastikan:
                            <ul>
                                <li>Tidak mengubah nama kolom</li>
                                <li>Tidak ada merge cell</li>
                                <li>Format file adalah .xlsx</li>
                            </ul>
                        `,
						dismissible: true,
						elevated: true,
					},
				},

				{
					tag: "fieldFile",
					prop: {
						label: "File Excel (.xlsx)",
						name: "file",
						accept: ".xlsx",
					},
				},

				{
					tag: "fieldDropdown",
					prop: {
						label: "Nomor baris header",
						name: "jml_header",
						default: "1",
						options: Array.from({ length: 8 }, (_, i) => ({
							value: String(i + 1),
							text: String(i + 1),
						})),
					},
				},
			],
		},
	};
};
UIConfig.dokumen = {
	validation: {
		uraian: { required: true },
	},
	form: {
		elements: [
			{ tag: "textarea", prop: { name: "uraian", label: "Uraian" } },

			{ tag: "input", prop: { name: "file", type: "file", label: "File" } },

			{ tag: "toggle", prop: { name: "disable", label: "Disable" } },

			{ tag: "textarea", prop: { name: "keterangan", label: "Keterangan" } },
		],
	},
};
UIConfig.satuan.import = UIConfig.__importFactory("satuan", "9. Satuan 1 Header.xlsx");
UIConfig.rekanan.import = UIConfig.__importFactory("rekanan", "10. rekanan.xlsx");
UIConfig.rekening_kegiatan = {
 validation:{kode:{required:true},uraian:{required:true},level:{required:true}},
 form:{elements:[
  {tag:"fieldDropdown",prop:{label:"Tingkat Nomenklatur",name:"level",options:[{value:"urusan",text:"Urusan"},{value:"bidang",text:"Bidang"},{value:"program",text:"Program"},{value:"kegiatan",text:"Kegiatan"},{value:"sub_kegiatan",text:"Sub Kegiatan"}]}},
  {tag:"field",prop:{label:"Kode",name:"kode"}},
  {tag:"field",prop:{label:"Kode Induk (kosong untuk Urusan)",name:"parent_kode"}},
  {tag:"fieldTextarea",prop:{label:"Uraian",name:"uraian"}},
  {tag:"fieldHidden",prop:{name:"status",default:1}},
  {tag:"fieldTextarea",prop:{label:"Keterangan",name:"keterangan"}}
 ]}
};
UIConfig.rekening_kegiatan.import = UIConfig.__importFactory("rekening_kegiatan", "11. Referensi Hierarki.xlsx");
UIConfig.sbu.import = UIConfig.__importFactory("sbu", null);
UIConfig.ssh.import = UIConfig.__importFactory("ssh", null);
UIConfig.hspk.import = UIConfig.__importFactory("hspk", null);
UIConfig.asb.import = UIConfig.__importFactory("asb", null);
UIConfig.aset.import = UIConfig.__importFactory("aset", null); //DEFAULT GLOBAL TANPA TEMPLATE

const phase3Flags = [
	{ tag: "fieldCheckbox", prop: { label: "Kunci", name: "kunci" } },
	{ tag: "fieldCheckbox", prop: { label: "Setujui", name: "setujui" } },
	{ tag: "fieldTextarea", prop: { label: "Keterangan", name: "keterangan", atribut: `rows="2"` } },
];
UIConfig.rkpd = {
	validation: { kd_sub_keg: { required: true }, target: { required: true }, pagu: { required: true } },
	form: { elements: [
		{ tag: "fieldDropdown", prop: { label: "Sub Kegiatan", name: "kd_sub_keg", source: "sub_kegiatan_penugasan" } },
		{ tag: "fieldTextarea", prop: { label: "Indikator", name: "indikator", atribut: `rows="2"` } },
		{ tag: "input", prop: { label: "Target", name: "target", type: "number" } },
		{ tag: "input", prop: { label: "Pagu", name: "pagu", type: "number" } },
		{ tag: "fieldDropdown", prop: { label: "Sumber Dana", name: "sumber_dana_id", source: "sumber_dana" } },
		{ tag: "input", prop: { label: "Lokasi", name: "lokasi" } },
		{ tag: "input", prop: { label: "Kelompok Sasaran", name: "kelompok_sasaran" } },
		...phase3Flags,
	] }
};
UIConfig.rkpd_p = UIConfig.rkpd;
const phase3BudgetForm = { layout:{columns:1}, validation:{kd_sub_keg:{required:true},uraian:{required:true},jumlah:{required:true,number:true}}, form: { elements: [
	{ tag: "input", prop: { label: "Kode Sub Kegiatan", name: "kd_sub_keg" } },
	{ tag: "fieldDropdown", prop: { label: "Rekening / Akun", name: "kd_akun", source: "akun", search: true } },
	{ tag: "fieldDropdown", prop: { label: "Objek Belanja", name: "objek_belanja", options:[{value:"belanja_operasi",text:"Belanja Operasi"},{value:"belanja_modal",text:"Belanja Modal"},{value:"belanja_tidak_terduga",text:"Belanja Tidak Terduga"}] } },
	{ tag: "fieldDropdown", prop: { label: "Pengelompokan Belanja / Paket Pekerjaan", name: "jenis_kelompok", options:[{value:"pemaketan",text:"Pemaketan Kerja"},{value:"non_paket",text:"Non Paket"}] } },
	{ tag: "input", prop: { label: "Uraian Paket Pekerjaan", name: "kelompok" } },
	{ tag: "fieldTextarea", prop: { label: "Uraian Pengelompokan Belanja / Paket Pekerjaan", name: "uraian", atribut: `rows="2"` } },
	{ tag: "fieldDropdown", prop: { label: "Jenis Standar Harga", name: "jenis_standar_harga", options:[{value:"SSH",text:"SSH"},{value:"HSPK",text:"HSPK"},{value:"ASB",text:"ASB"},{value:"SBU",text:"SBU"}] } },
	{ tag: "fieldDropdown", prop: { label: "Komponen Standar Harga", name: "id_standar_harga", source:"ssh", search:true } },
	{ tag: "input", prop: { label: "Komponen", name: "komponen", atribut:"readonly" } },
	{ tag: "fieldTextarea", prop: { label: "Spesifikasi Komponen", name: "spesifikasi", atribut:`rows="2"` } },
	{ tag: "input", prop: { label: "TKDN (%)", name: "tkdn", type:"number" } },
	{ tag: "fieldDropdown", prop: { label: "Satuan", name: "sat_5", source:"satuan_teks", search:true } },
	{ tag: "input", prop: { label: "Harga Satuan", name: "harga_satuan", type: "number" } },
	{ tag: "fieldDropdown", prop: { label: "Keterangan Belanja", name: "keterangan", options:[{value:"Biaya Utama",text:"Biaya Utama"},{value:"Biaya Penunjang Kegiatan",text:"Biaya Penunjang Kegiatan"}] } },
	{ tag: "fieldCheckbox", prop: { label: "Tambahkan Pajak", name: "pajak" } },
	{ tag: "input", prop: { label: "Koefisien 1", name: "vol_1", type:"number" } },
	{ tag: "fieldDropdown", prop: { label: "Satuan Koefisien 1", name: "sat_1", source:"satuan_teks", search:true } },
	{ tag: "input", prop: { label: "Koefisien 2", name: "vol_2", type:"number" } },
	{ tag: "fieldDropdown", prop: { label: "Satuan Koefisien 2", name: "sat_2", source:"satuan_teks", search:true } },
	{ tag: "input", prop: { label: "Koefisien 3", name: "vol_3", type:"number" } },
	{ tag: "fieldDropdown", prop: { label: "Satuan Koefisien 3", name: "sat_3", source:"satuan_teks", search:true } },
	{ tag: "input", prop: { label: "Koefisien 4", name: "vol_4", type:"number" } },
	{ tag: "fieldDropdown", prop: { label: "Satuan Koefisien 4", name: "sat_4", source:"satuan_teks", search:true } },
	{ tag: "input", prop: { label: "Volume Total", name: "volume", type: "number" } },
	{ tag: "input", prop: { label: "Koefisien (Keterangan Jumlah)", name: "koefisien_keterangan", atribut:"readonly" } },
	{ tag: "input", prop: { label: "Total Belanja", name: "jumlah", type: "number" } },
	{ tag: "fieldDropdown", prop: { label: "Sumber Dana", name: "sumber_dana_id", source: "sumber_dana" } },
	{ tag: "input", prop: { label: "Nama Sumber Dana (sesuai dokumen)", name: "sumber_dana_teks" } },
	...phase3Flags.filter(element => element.prop.name !== "keterangan"),
] } };
["renja", "rka", "dpa", "renja_p", "rka_p", "dppa"].forEach((key) => { UIConfig[key] = phase3BudgetForm; });
/*
|--------------------------------------------------------------------------
| SUB KEGIATAN - ADD
|--------------------------------------------------------------------------
| Digunakan oleh:
| RENJA
| RENJA PERUBAHAN
| RKA
| RKA PERUBAHAN
| DPA
| DPPA
|--------------------------------------------------------------------------
*/

/*
|--------------------------------------------------------------------------
| SUB KEGIATAN
|--------------------------------------------------------------------------
| Digunakan untuk:
| add
| edit
|
| Dipanggil oleh:
| data-ui="open-form"
| data-action="add"
| data-action="edit"
|--------------------------------------------------------------------------
*/

/*
|--------------------------------------------------------------------------
| ANGGARAN - RINCIAN BELANJA
|--------------------------------------------------------------------------
| Digunakan oleh:
| renja_neo
| renja_perubahan_neo
| rka_neo
| rka_perubahan_neo
| dpa_neo
| dppa_neo
|--------------------------------------------------------------------------
*/

UIConfig.anggaran = {
	title: "Rincian Belanja",

	fields: [
		/*
        |--------------------------------------------------------------------------
        | JENIS STANDAR HARGA
        |--------------------------------------------------------------------------
        */

		{
			name: "jenis_standar_harga",
			label: "Jenis Standar Harga",
			type: "dropdown",
			options: [
				{ value: "ssh", text: "SSH" },
				{ value: "sbu", text: "SBU" },
				{ value: "hspk", text: "HSPK" },
				{ value: "asb", text: "ASB" },
			],
		},

		/*
        |--------------------------------------------------------------------------
        | STANDAR HARGA
        |--------------------------------------------------------------------------
        */

		{
			name: "id_standar_harga",
			label: "Standar Harga",
			type: "dropdown_search",
			source: "standar_harga",
			value: "id",
			text: "komponen",
		},

		/*
        |--------------------------------------------------------------------------
        | KOMPONEN
        |--------------------------------------------------------------------------
        */

		{
			name: "komponen",
			label: "Komponen",
			type: "text",
		},

		/*
        |--------------------------------------------------------------------------
        | SPESIFIKASI
        |--------------------------------------------------------------------------
        */

		{
			name: "spesifikasi",
			label: "Spesifikasi",
			type: "text",
		},

		/*
        |--------------------------------------------------------------------------
        | TKDN
        |--------------------------------------------------------------------------
        */

		{
			name: "tkdn",
			label: "TKDN",
			type: "number",
		},

		/*
        |--------------------------------------------------------------------------
        | PAJAK
        |--------------------------------------------------------------------------
        */

		{
			name: "pajak",
			label: "Pajak",
			type: "number",
		},

		/*
        |--------------------------------------------------------------------------
        | HARGA SATUAN
        |--------------------------------------------------------------------------
        */

		{
			name: "harga_satuan",
			label: "Harga Satuan",
			type: "number",
		},

		/*
        |--------------------------------------------------------------------------
        | VOLUME
        |--------------------------------------------------------------------------
        */

		{
			name: "volume",
			label: "Volume",
			type: "number",
		},

		/*
        |--------------------------------------------------------------------------
        | SATUAN
        |--------------------------------------------------------------------------
        */

		{
			name: "sat_1",
			label: "Satuan",
			type: "text",
		},

		/*
        |--------------------------------------------------------------------------
        | JUMLAH
        |--------------------------------------------------------------------------
        */

		{
			name: "jumlah",
			label: "Jumlah",
			type: "number",
			readonly: true,
		},
	],
};
// ======================================================
// 🔥 GENERIC AKUN MAP CONFIG FACTORY
// ======================================================

UIConfig.__akunMapFactory = function (entityName) {
	return {
		layout: { columns: 1 },

		form: {
			elements: [
				{
					tag: "fieldDropdown",
					prop: {
						label: entityName.toUpperCase(),
						name: entityName + "_id",
					},
				},

				{
					tag: "field",
					prop: {
						label: "Kode Akun",
						name: "kd_akun",
					},
				},

				{
					tag: "field",
					prop: {
						label: "Wilayah",
						name: "kd_wilayah",
					},
				},

				{
					tag: "field",
					prop: {
						label: "Peraturan",
						name: "peraturan_id",
					},
				},
			],
		},
	};
};
UIConfig.kontrak = {
	table: {
		maxColumns: 8,
		columnOrder: ["uraian_kontrak", "nilai_hps", "nilai_kontrak", "total_anggaran", "nomor_kontrak", "tanggal_kontrak", "waktu_pelaksanaan", "status_kontrak"]
	},
	validation: { cara_pengadaan:{required:true},jenis_pengadaan:{required:true},nomor_kontrak:{required:true},rekanan_id:{required:true} },
	form: {
		elements: [
			{ tag:"fieldDropdown", prop:{label:"Cara Pengadaan",name:"cara_pengadaan",options:[{value:"PENYEDIA",text:"Melalui Penyedia"},{value:"SWAKELOLA",text:"Swakelola"}]} },
			{ tag:"fieldDropdown", prop:{label:"Jenis Pengadaan",name:"jenis_pengadaan",options:["BARANG","PEKERJAAN_KONSTRUKSI","JASA_LAINNYA","KONSULTANSI","KONSULTANSI_KONSTRUKSI","KONSULTANSI_NON_KONSTRUKSI"].map(x=>({value:x,text:x.replaceAll("_"," ")}))} },
			{ tag:"fieldDropdown", prop:{label:"Tipe Swakelola (wajib untuk swakelola)",name:"tipe_swakelola",classField:"contract-swakelola-field",options:["I","II","III","IV"].map(x=>({value:x,text:"Tipe "+x}))} },
			{ tag:"input", prop:{label:"Metode Pemilihan / E-purchasing",name:"metode_pemilihan"} },
			{ tag:"input", prop:{label:"Nomor RUP",name:"nomor_rup"} },
			{ tag:"input", prop:{label:"Nilai HPS",tableLabel:"Nilai HPS",tableWidth:"money",tablePriority:20,name:"nilai_hps",type:"number"} },
			{ tag:"input", prop:{label:"Bentuk Kontrak (ditentukan otomatis)",name:"bentuk_kontrak",atribut:"readonly"} },
			{ tag:"fieldDropdown", prop:{label:"Jenis Kontrak",name:"jenis_kontrak",options:[]} },
			{ tag:"fieldTextarea", prop:{label:"Nama/Ruang Lingkup Pekerjaan",tableLabel:"Nama/Ruang Lingkup Pekerjaan",tableWidth:"wide",tablePriority:30,name:"uraian_kontrak",atribut:`rows="2"`} },
			{ tag:"input", prop:{label:"Total Pagu Terpilih (otomatis dari rincian)",tableLabel:"Total Pagu",tableWidth:"money",tablePriority:18,name:"total_anggaran",type:"number",atribut:"readonly"} },
			{ tag:"input", prop:{label:"Nilai Kontrak (dapat dibulatkan manual)",tableLabel:"Nilai Kontrak",tableWidth:"money",tablePriority:19,name:"nilai_kontrak",type:"number",atribut:"min=0 step=0.01"} },
			{ tag:"input", prop:{label:"Nomor Kontrak / SPK",name:"nomor_kontrak"} },
			{ tag:"fieldCalendar", prop:{label:"Tanggal Kontrak",name:"tanggal_kontrak",tablePriority:17,calendarType:"date"} },
			{ tag:"input", prop:{label:"Nomor SPMK",name:"nomor_spmk",table:false} },
			{ tag:"fieldCalendar", prop:{label:"Tanggal SPMK",name:"tanggal_spmk",calendarType:"date"} },
			{ tag:"fieldCalendar", prop:{label:"Tanggal Mulai",name:"tanggal_mulai",calendarType:"date"} },
			{ tag:"fieldCalendar", prop:{label:"Tanggal Selesai",name:"tanggal_selesai",calendarType:"date"} },
			{ tag:"input", prop:{label:"Waktu Pelaksanaan (hari)",tableLabel:"Waktu Pelaksanaan (hari)",tableLabelLines:["Waktu","Pelaksanaan (hari)"],tableWidth:"duration",tablePriority:16,name:"waktu_pelaksanaan",type:"number"} },
			{ tag:"input", prop:{name:"proses_pengadaan",type:"hidden"} },
			{ tag:"fieldDropdown", prop:{label:"PPK aktif",name:"ppk_id",source:"pejabat_ppk",search:true} },
			{ tag:"fieldDropdown", prop:{label:"PPTK aktif (jika ada)",name:"pptk_id",source:"pejabat_pptk",search:true} },
			{ tag:"fieldDropdown", prop:{label:"Pejabat Pengadaan",name:"pejabat_pengadaan_id",source:"pejabat_pengadaan",search:true} },
			{ tag:"fieldDropdown", prop:{label:"Perusahaan / Instansi / Organisasi Pelaksana",name:"rekanan_id",source:"rekanan",search:true} },
			{ tag:"input", prop:{label:"Status Kontrak",name:"status_kontrak"} },
			{ tag:"fieldCheckbox", prop:{label:"Setujui",name:"setujui"} },
			{ tag:"fieldTextarea", prop:{label:"Keterangan",name:"keterangan",atribut:`rows="2"`} },
		],
	},
};
UIConfig.kontrak_dpa = UIConfig.kontrak;
UIConfig.kontrak_dppa = UIConfig.kontrak;
UIConfig.realisasi = { validation:{kontrak_id:{required:true},tanggal:{required:true},jumlah:{required:true,number:true},progress_fisik:{required:true,number:true}}, form:{elements:[
	{tag:"fieldDropdown",prop:{label:"Kontrak",name:"kontrak_id",source:"kontrak",search:true}},
	{tag:"fieldDropdown",prop:{label:"Uraian RAB",name:"rab_id",source:"rab_kontrak",search:true}},
	{tag:"input",prop:{label:"ID Paket",name:"id_paket",type:"number"}},
	{tag:"input",prop:{label:"ID Uraian Paket",name:"id_uraian_paket",type:"number"}},
	{tag:"input",prop:{label:"ID Dokumen Anggaran",name:"id_dok_anggaran",type:"number"}},
	{tag:"input",prop:{label:"Tahap DPA/DPPA",name:"dok"}},
	{tag:"input",prop:{label:"Kode Sub Kegiatan",name:"kd_sub_keg"}},
	{tag:"input",prop:{label:"Kode Akun",name:"kd_akun"}},
	{tag:"input",prop:{label:"Periode/Bulan",name:"periode",type:"number"}},
	{tag:"fieldCalendar",prop:{label:"Tanggal Realisasi",name:"tanggal",calendarType:"date"}},
	{tag:"input",prop:{label:"Volume",name:"vol",type:"number"}},
	{tag:"input",prop:{label:"Realisasi Keuangan",name:"jumlah",type:"number"}},
	{tag:"input",prop:{label:"Progress Fisik (%)",name:"progress_fisik",type:"number"}},
	{tag:"input",prop:{label:"Progress Keuangan (%)",name:"progress_keuangan",type:"number"}},
	{tag:"fieldTextarea",prop:{label:"Uraian Progress",name:"uraian_progress",atribut:`rows="2"`}},
	{tag:"input",prop:{label:"Path Dokumen Bukti",name:"file"}},
	{tag:"input",prop:{label:"Nomor Bukti",name:"nomor_bukti"}},
	{tag:"fieldTextarea",prop:{label:"Keterangan Paket",name:"ket_paket",atribut:`rows="2"`}},
	{tag:"fieldTextarea",prop:{label:"Uraian Realisasi",name:"ket_uraian_paket",atribut:`rows="2"`}},
	{tag:"fieldTextarea",prop:{label:"Keterangan",name:"keterangan",atribut:`rows="2"`}},
]}};
UIConfig.halaman_berita = {
	form: {
		elements: [
			{
				tag: "field",
				prop: {
					label: "Judul",
					name: "judul",
				},
			},

			{
				tag: "field",
				prop: {
					label: "Slug",
					name: "slug",
				},
			},
			{tag:"fieldDropdown",prop:{label:"Tag halaman publik",name:"jenis_halaman",format:"optionLabel",options:[{value:"berita",text:"Berita"},{value:"data_teknis",text:"Data Teknis"},{value:"organisasi",text:"Struktur Organisasi"},{value:"pelayanan",text:"Pelayanan"},{value:"home",text:"Beranda"}]}},
			{tag:"fieldDropdown",prop:{label:"Status Publikasi",name:"aktif",format:"status",options:[{value:1,text:"Aktif - tampil ke publik"},{value:0,text:"Nonaktif - disembunyikan"}]}},

			{
				tag: "fieldTextarea",
				prop: {
					label: "Konten",
					name: "konten",
					format: "excerpt",
					atribut: `rows="5"`,
				},
			},

			{
				tag: "field",
				prop: {
					label: "Gambar (URL)",
					name: "gambar",
				},
			},

			{
				tag: "fieldTextarea",
				prop: {
					label: "Tag topik",
					name: "keterangan",
					atribut: `rows="3"`,
				},
			},
		],
	},
};
UIConfig.absensi={validation:{pegawai_id:{required:true},tanggal:{required:true},status:{required:true}},form:{elements:[
	{tag:"fieldDropdown",prop:{label:"Pegawai",name:"pegawai_id",source:"asn",search:true}},
	{tag:"fieldCalendar",prop:{label:"Tanggal",name:"tanggal",calendarType:"date"}},
	{tag:"fieldCalendar",prop:{label:"Jam Masuk",name:"jam_masuk",calendarType:"time"}},{tag:"fieldCalendar",prop:{label:"Jam Pulang",name:"jam_pulang",calendarType:"time"}},
	{tag:"fieldDropdown",prop:{label:"Status",name:"status",options:["HADIR","DINAS_LUAR","IZIN","SAKIT","CUTI","ALPA","WFH"].map(x=>({value:x,text:x.replace('_',' ')}))}},
	{tag:"fieldTextarea",prop:{label:"Keterangan",name:"keterangan",atribut:'rows="3"'}}
]}};
UIConfig.penugasan_subkegiatan={form:{elements:[
	{tag:"fieldDropdown",prop:{label:"Pegawai/User",name:"user_id",source:"user_opd_dropdown",search:true}},{tag:"fieldDropdown",prop:{label:"Sub Kegiatan",name:"kd_sub_keg",source:"sub_kegiatan_penugasan",search:true}},
	{tag:"fieldDropdown",prop:{label:"Peran",name:"peran",options:["KEPALA_OPD","PA_KPA","PPK","PPTK","PPK_SKPD","BENDAHARA","PEJABAT_PENGADAAN","POKJA_ULP","STAF","VIEWER"].map(x=>({value:x,text:x.replaceAll('_',' ')}))}},
	{tag:"fieldCheckbox",prop:{label:"Dapat melihat",name:"dapat_lihat"}},{tag:"fieldCheckbox",prop:{label:"Dapat input",name:"dapat_input"}},{tag:"fieldCheckbox",prop:{label:"Dapat menyetujui",name:"dapat_setujui"}},{tag:"fieldCheckbox",prop:{label:"Dapat menghapus",name:"dapat_hapus"}},
	{tag:"fieldCalendar",prop:{label:"Berlaku Mulai",name:"berlaku_mulai",calendarType:"date"}},{tag:"fieldCalendar",prop:{label:"Berlaku Sampai",name:"berlaku_sampai",calendarType:"date"}}
]}};
UIConfig.kop_surat={form:{elements:[{tag:"input",prop:{label:"Nama Pemerintah",name:"nama_pemerintah"}},{tag:"input",prop:{label:"Nama OPD",name:"nama_opd"}},{tag:"fieldTextarea",prop:{label:"Alamat",name:"alamat",atribut:'rows="2"'}},{tag:"input",prop:{label:"Telepon",name:"telepon"}},{tag:"input",prop:{label:"Email",name:"email"}},{tag:"input",prop:{label:"Website",name:"website"}},{tag:"input",prop:{label:"Path Logo Kiri",name:"logo_kiri"}},{tag:"input",prop:{label:"Path/Gambar Kop Penuh",name:"gambar_kop"}},{tag:"fieldCheckbox",prop:{label:"Gunakan gambar kop penuh",name:"gunakan_gambar_kop"}},{tag:"fieldCheckbox",prop:{label:"Aktif",name:"aktif"}}]}};
const sakipInput=(label,name,type="text")=>({tag:"input",prop:{label,name,type}}),sakipText=(label,name)=>({tag:"fieldTextarea",prop:{label,name,atribut:'rows="3"'}}),sakipSelect=(label,name,options,format)=>({tag:"fieldDropdown",prop:{label,name,format,options:options.map(x=>({value:x,text:x.replaceAll("_"," ").toUpperCase()}))}}),sakipLookup=(label,name,source,placeholder)=>({tag:"fieldDropdown",prop:{label,name,source,search:true,placeholder}});
const indicatorKindOptions=["utama","kunci","tambahan","geografi","demografi","geografi_demografi","lainnya"];
UIConfig.iku_opd={table:{columnOrder:["jenis_indikator","kode_iku","nama_indikator","satuan","target_akhir","frekuensi_pengukuran","status"],maxColumns:7},form:{elements:[sakipLookup("Renstra Aktif","renstra_id","renstra_dropdown"),{tag:"fieldDropdown",prop:{label:"Jenis Indikator Kinerja",name:"jenis_indikator",tableLabel:"Jenis Indikator",tablePriority:10,tableWidth:"wide",format:"optionLabel",options:indicatorKindOptions.map(x=>({value:x,text:x==="utama"?"IKU - Indikator Kinerja Utama":x==="kunci"?"IKK - Indikator Kinerja Kunci":x==="tambahan"?"Indikator Kinerja Tambahan":x==="geografi_demografi"?"Aspek Geografi dan Demografi":x==="geografi"?"Aspek Geografi":x==="demografi"?"Aspek Demografi":"Indikator Lainnya"}))}},sakipLookup("Sasaran Strategis","sasaran_renstra_id","sasaran_renstra_dropdown"),sakipLookup("Program Renstra","program_renstra_id","program_renstra_dropdown"),sakipInput("Kode Indikator","kode_iku"),sakipText("Nama Indikator","nama_indikator"),sakipText("Definisi Operasional","definisi_operasional"),sakipText("Formula Perhitungan","formula_perhitungan"),sakipInput("Satuan","satuan"),sakipSelect("Polaritas","polaritas",["maksimal","minimal","stabil"]),sakipInput("Sumber Data","sumber_data"),sakipSelect("Frekuensi","frekuensi_pengukuran",["bulanan","triwulanan","semesteran","tahunan"]),sakipLookup("Penanggung Jawab Struktur Aktif (otomatis bila kosong)","penanggung_jawab_struktur_id","struktur_jabatan_aktif_dropdown"),... ["baseline","target_t1","target_t2","target_t3","target_t4","target_t5","target_akhir"].map(x=>sakipInput(x.replaceAll("_"," ").toUpperCase(),x,"number")),sakipSelect("Status","status",["draft","ditetapkan","direviu"]),sakipInput("Nomor Penetapan","nomor_penetapan"),{tag:"fieldCalendar",prop:{label:"Tanggal Penetapan",name:"tanggal_penetapan",calendarType:"date"}},sakipText("Keterangan","keterangan")]}};
UIConfig.pohon_kinerja={form:{elements:[sakipLookup("Induk Kinerja","parent_id","pohon_kinerja_dropdown","Kinerja akar (tanpa induk)"),sakipLookup("Renstra","renstra_id","renstra_dropdown"),sakipInput("Kode Kinerja","kode_kinerja"),sakipText("Uraian Kinerja","uraian_kinerja"),sakipSelect("Jenjang","jenjang",["strategis","taktis","operasional"]),sakipSelect("Jenis Kinerja","jenis_kinerja",["outcome","intermediate_outcome","output"]),sakipLookup("Sumber Dokumen Renstra","sumber_kinerja_key","sakip_sumber_dropdown"),sakipLookup("IKU Terkait","iku_id","iku_utama_dropdown"),sakipText("Indikator","indikator"),sakipInput("Satuan","satuan"),sakipInput("Target","target","number"),sakipLookup("Penanggung Jawab Struktur Aktif (otomatis bila kosong)","penanggung_jawab_struktur_id","struktur_jabatan_aktif_dropdown"),sakipText("Hubungan Sebab Akibat","hubungan_sebab_akibat"),sakipSelect("Status","status",["draft","ditetapkan","direviu"]),sakipText("Keterangan","keterangan")]}};
UIConfig.perjanjian_kinerja={form:{elements:[sakipInput("Nomor Dokumen","nomor_dokumen"),{tag:"fieldCalendar",prop:{label:"Tanggal Dokumen",name:"tanggal_dokumen",calendarType:"date"}},sakipSelect("Jenis PK","jenis",["awal","perubahan"]),sakipSelect("Basis Anggaran","jenis_anggaran",["dpa","dppa"],"optionLabel"),sakipLookup("Pihak Pertama / Pejabat Penandatangan","pihak_pertama_struktur_id","struktur_jabatan_aktif_dropdown"),sakipLookup("Pihak Kedua / Atasan Langsung","pihak_kedua_struktur_id","struktur_jabatan_aktif_dropdown"),sakipInput("Dasar Dokumen","dasar_dokumen"),sakipSelect("Status","status",["draft","diajukan","ditetapkan","direviu"]),{tag:"fieldCalendar",prop:{label:"Tanggal Penetapan",name:"tanggal_penetapan",calendarType:"date"}},sakipText("Keterangan","keterangan")]}};
UIConfig.perjanjian_kinerja_detail={form:{elements:[sakipLookup("Perjanjian Kinerja","perjanjian_kinerja_id","pk_dropdown"),sakipInput("Nomor Urut","nomor_urut","number"),sakipSelect("Bagian Lembar PK","bagian",["utama","indikator_tambahan","ikk","geografi","demografi","geografi_demografi","lainnya"]),sakipLookup("Pohon Kinerja","pohon_kinerja_id","pohon_kinerja_dropdown"),sakipLookup("Indikator Kinerja","iku_id","iku_dropdown"),sakipText("Sasaran / Aspek","sasaran_kinerja"),sakipText("Indikator Kinerja","indikator_kinerja"),sakipInput("Satuan","satuan"),sakipInput("Target","target","number"),sakipText("Program/Kegiatan","program_kegiatan"),sakipLookup("Sub Kegiatan","kd_sub_keg","sub_kegiatan_penugasan"),sakipInput("Anggaran","anggaran","number"),sakipSelect("Sumber Anggaran","sumber_anggaran",["renja","rka","dpa","dppa","manual"],"optionLabel"),sakipText("Keterangan","keterangan")]}};
UIConfig.pengukuran_kinerja={form:{elements:[sakipLookup("Indikator PK","perjanjian_kinerja_detail_id","pk_detail_dropdown"),sakipSelect("Periode","periode",["bulanan","triwulanan","semesteran","tahunan"]),sakipInput("Nomor Periode","nomor_periode","number"),sakipInput("Target Periode","target_periode","number"),sakipInput("Realisasi Periode","realisasi_periode","number"),sakipInput("Realisasi Kumulatif","realisasi_kumulatif","number"),sakipInput("Capaian (%)","capaian_persen","number"),sakipInput("Bukti Dukung/URL","bukti_dukung"),sakipText("Analisis Capaian","analisis_capaian"),sakipText("Kendala","kendala"),sakipText("Tindak Lanjut","tindak_lanjut"),sakipSelect("Status","status",["draft","dikirim","diverifikasi","perbaikan"])]}};
UIConfig.evaluasi_renstra={form:{elements:[sakipLookup("Renstra","renstra_id","renstra_dropdown"),sakipInput("Tahun Evaluasi","tahun_evaluasi","number"),sakipSelect("Jenis Evaluasi","jenis_evaluasi",["tahunan","tengah_periode","akhir_periode","reviu"]),sakipLookup("IKU","iku_id","iku_dropdown"),sakipText("Indikator","indikator"),sakipInput("Satuan","satuan"),sakipInput("Target Tahunan","target_tahunan","number"),sakipInput("Target Kumulatif","target_kumulatif","number"),sakipInput("Realisasi Tahunan","realisasi_tahunan","number"),sakipInput("Realisasi Kumulatif","realisasi_kumulatif","number"),sakipInput("Capaian (%)","capaian_persen","number"),sakipInput("Pagu Anggaran","pagu_anggaran","number"),sakipInput("Realisasi Anggaran","realisasi_anggaran","number"),sakipText("Faktor Pendorong","faktor_pendorong"),sakipText("Faktor Penghambat","faktor_penghambat"),sakipText("Tindak Lanjut","tindak_lanjut"),sakipText("Rekomendasi Reviu","rekomendasi_reviu"),sakipSelect("Status","status",["draft","dikirim","diverifikasi","perbaikan","final"])]}};
UIConfig.renja_kinerja={form:{elements:[sakipLookup("Sumber Sub Kegiatan Renstra","sub_kegiatan_renstra_id","sub_kegiatan_renstra_dropdown"),sakipLookup("Sub Kegiatan Referensi","kd_sub_keg","sub_kegiatan_penugasan"),sakipLookup("Pohon Kinerja","pohon_kinerja_id","pohon_kinerja_dropdown"),sakipText("Indikator Keluaran","indikator_keluaran"),sakipInput("Satuan","satuan"),sakipInput("Target","target","number"),sakipInput("Lokasi","lokasi"),sakipInput("Kelompok Sasaran","kelompok_sasaran"),sakipInput("Pagu Indikatif","pagu_indikatif","number"),sakipInput("Prakiraan Maju Target","prakiraan_maju_target","number"),sakipInput("Prakiraan Maju Pagu","prakiraan_maju_pagu","number"),sakipInput("Sumber Dana","sumber_dana"),sakipText("Catatan Penting","catatan_penting"),sakipSelect("Status","status",["draft","diajukan","disetujui"])]}};
const performanceStatus = {
 draft:"Draf", aktif:"Aktif", nonaktif:"Nonaktif", dikirim:"Dikirim", diverifikasi:"Diverifikasi",
 perbaikan:"Perlu perbaikan", final:"Final", diajukan:"Diajukan", disetujui:"Disetujui",
 ditetapkan:"Ditetapkan", direviu:"Direviu"
};
const performanceQuantity = {format:"quantity",width:"money"};
const statusColumn = {values:performanceStatus,width:"compact"};
function readablePerformanceTable(table, keys, presentation = {}) {
 UIConfig[table].table = {
  ...UIConfig[table].table, friendly:true, onlyColumns:true, maxColumns:keys.length, columnOrder:keys,
  presentation:{status:statusColumn,...presentation}
 };
}
const relatedColumn = (displayKey, detailKeys = [], label) => ({
 displayKey, detailKeys, format:"text", sortKey:displayKey, width:"wide", ...(label ? {label} : {})
});
const subactivityColumn = relatedColumn("nama_sub_kegiatan",["kd_sub_keg"],"Subkegiatan");
const targetTimeline = {label:"Target per Tahun",format:"targetYears",width:"compact"};
readablePerformanceTable("pengukuran_kinerja",
 ["perjanjian_kinerja_detail_id","nomor_periode","target_periode","realisasi_periode","realisasi_kumulatif","capaian_persen","status"],{
 perjanjian_kinerja_detail_id:relatedColumn("nama_indikator_pk",["kode_indikator","nomor_pk"],"Indikator PK"),
 nomor_periode:{label:"Periode",format:"period",width:"date"},
 target_periode:performanceQuantity, realisasi_periode:performanceQuantity, realisasi_kumulatif:performanceQuantity,
 capaian_persen:{...performanceQuantity,label:"Capaian",unit:"percent"}
});
readablePerformanceTable("evaluasi_renja",
 ["kd_sub_keg","indikator","triwulan","target_tahunan","realisasi_kumulatif","pagu_anggaran","status"],{
 kd_sub_keg:subactivityColumn,
 indikator:{label:"Indikator yang Dievaluasi",width:"wide",detailKeys:["nama_target_renja"]},
 triwulan:{label:"Periode Evaluasi",format:"period",width:"date"},
 target_tahunan:performanceQuantity,realisasi_kumulatif:performanceQuantity
});
readablePerformanceTable("evaluasi_renstra",
 ["indikator","tahun_evaluasi","jenis_evaluasi","target_kumulatif","realisasi_kumulatif","capaian_persen","pagu_anggaran","status"],{
 indikator:{width:"wide"}, jenis_evaluasi:{values:{tahunan:"Tahunan",tengah_periode:"Tengah periode",akhir_periode:"Akhir periode",reviu:"Reviu"}},
 target_kumulatif:performanceQuantity,realisasi_kumulatif:performanceQuantity,
 capaian_persen:{...performanceQuantity,label:"Capaian",unit:"percent"}
});
readablePerformanceTable("renja_kinerja",
 ["kd_sub_keg","indikator_keluaran","target","lokasi","pagu_indikatif","status"],{
 kd_sub_keg:subactivityColumn, indikator_keluaran:{width:"wide"},target:performanceQuantity
});
readablePerformanceTable("perjanjian_kinerja_detail",
 ["perjanjian_kinerja_id","indikator_kinerja","bagian","target","program_kegiatan","kd_sub_keg","anggaran"],{
 perjanjian_kinerja_id:{...relatedColumn("nomor_pk",[],"Nomor PK"),width:"date"},
 indikator_kinerja:{width:"wide"}, target:performanceQuantity,kd_sub_keg:subactivityColumn,
 bagian:{values:{utama:"Utama",indikator_tambahan:"Tambahan",ikk:"IKK",geografi:"Geografi",demografi:"Demografi",geografi_demografi:"Geografi dan demografi",lainnya:"Lainnya"}}
});
readablePerformanceTable("iku_opd",["jenis_indikator","kode_iku","nama_indikator","target_akhir","frekuensi_pengukuran","status"],{
 target_akhir:performanceQuantity,
 frekuensi_pengukuran:{values:{bulanan:"Bulanan",triwulanan:"Triwulanan",semesteran:"Semesteran",tahunan:"Tahunan"}}
});
readablePerformanceTable("renstra_neo",["periode_id","visi","status","kunci","setujui","keterangan"],{
 periode_id:{...relatedColumn("nama_periode"),width:"date"}, visi:{width:"wide"},
 kunci:{label:"Penguncian",values:{0:"Terbuka",1:"Dikunci"}},
 setujui:{label:"Persetujuan",values:{0:"Belum disetujui",1:"Disetujui"}}
});
const renstraParent = relatedColumn("nama_induk",["kode_induk"]);
readablePerformanceTable("misi_renstra_neo",["nama_misi","renstra_id","keterangan"],{
 nama_misi:{width:"wide"},renstra_id:{...renstraParent,label:"Visi Terkait"}
});
const indexNumber = {minimumFractionDigits:2,showUnit:false};
readablePerformanceTable("tujuan_renstra_neo",["nama_tujuan","misi_id","indikator_tujuan","satuan","baseline","target_transisi","target_t1","keterangan"],{
 nama_tujuan:{width:"wide",detailKeys:["nama_periode"]},
 misi_id:{...renstraParent,label:"Misi Terkait"},
 indikator_tujuan:{label:"Indikator Tujuan",width:"wide"},satuan:{label:"Satuan",width:"compact"},
 baseline:{...performanceQuantity,...indexNumber,label:"Nilai Awal 2024"},
 target_transisi:{...performanceQuantity,...indexNumber,label:"Target Transisi 2025"},
 target_t1:{...targetTimeline,...indexNumber}
});
UIConfig.tujuan_renstra_neo.table.computedColumns = ["indikator_tujuan","satuan","baseline","target_transisi","target_t1"];
readablePerformanceTable("sasaran_renstra_neo",["nama_sasaran","tujuan_id","keterangan"],{
 nama_sasaran:{width:"wide"},tujuan_id:{...renstraParent,label:"Tujuan Terkait"}
});
readablePerformanceTable("program_renstra_neo",["kode_program","uraian","sasaran_id","keterangan"],{
 uraian:{label:"Program",width:"wide"},sasaran_id:{...renstraParent,label:"Sasaran Terkait"}
});
readablePerformanceTable("kegiatan_renstra_neo",["kode_kegiatan","uraian","program_id","keterangan"],{
 uraian:{label:"Kegiatan",width:"wide"},program_id:{...renstraParent,label:"Program Induk"}
});
readablePerformanceTable("indikator_sasaran_renstra_neo",["sasaran_id","nama_indikator","satuan","baseline","target_t1","target_akhir"],{
 sasaran_id:renstraParent,nama_indikator:{width:"wide",detailKeys:["keterangan"]},satuan:{width:"compact"},
 baseline:{...performanceQuantity,label:"Nilai Awal"},target_t1:targetTimeline,target_akhir:performanceQuantity
});
readablePerformanceTable("indikator_program_renstra_neo",["nama_indikator","program_id","baseline","target_t1","target_akhir"],{
 nama_indikator:{width:"wide"},program_id:renstraParent,baseline:{...performanceQuantity,label:"Nilai Awal"},
 target_t1:targetTimeline,target_akhir:performanceQuantity
});
readablePerformanceTable("sub_kegiatan_renstra_neo",
 ["master_sub_kegiatan_id","kegiatan_renstra_id","indikator_keluaran","lokasi","target_t1","target_akhir"],{
 master_sub_kegiatan_id:relatedColumn("nama_sub_kegiatan",["kode_sub_kegiatan","catatan_padanan"],"Subkegiatan"),
 kegiatan_renstra_id:renstraParent,indikator_keluaran:{width:"wide"},target_t1:targetTimeline,target_akhir:performanceQuantity
});

[
	"urusan","bidang","program","kegiatan","sub_kegiatan","satuan","rekening_kegiatan","sbu","ssh","hspk","asb","rkpd","renja","rka","dpa","rkpd_p","renja_p","rka_p","dppa","kontrak","realisasi","asn","pppk","riwayat_jabatan","riwayat_pangkat","cuti","sk_pegawai","pejabat_tahunan","absensi"
].forEach(tbl=>{if(UIConfig[tbl])UIConfig[tbl].import=UIConfig.__importFactory(tbl,null);});

const renstraTemplateUrl = window.appUrl?.("/renstra/template") ?? "/renstra/template";
const indicatorTemplateLabels = {
 utama:"IKU",kunci:"IKK",tambahan:"Indikator Tambahan",geografi:"Geografi",
 demografi:"Demografi",geografi_demografi:"Geografi dan Demografi",lainnya:"Indikator Lainnya"
};
const indicatorTemplateLinks = '<a class="ui fluid basic blue button" href="' + renstraTemplateUrl
 + '?jenis=semua"><i class="file excel outline icon"></i>Template Semua Indikator Kinerja</a>'
 + '<div class="ui relaxed divided list">' + Object.entries(indicatorTemplateLabels).map(([kind,label]) =>
  `<div class="item"><a href="${renstraTemplateUrl}?jenis=${kind}">${label}</a></div>`
 ).join("") + '</div>';
for (const table of ["renstra_neo","misi_renstra_neo","tujuan_renstra_neo","sasaran_renstra_neo","indikator_sasaran_renstra_neo","program_renstra_neo","indikator_program_renstra_neo","kegiatan_renstra_neo","sub_kegiatan_renstra_neo","iku_opd"]) {
 const config = UIConfig.__importFactory(table,null);
 const fullTemplateLink = `<a class="ui fluid basic blue button" href="${renstraTemplateUrl}"><i class="file excel outline icon"></i>Template Lengkap Renstra</a>`;
 config.form.elements[0].prop.title = "Unduh Template Excel";
 config.form.elements[0].prop.message = (table === "iku_opd" ? "" : fullTemplateLink + "<br>") + indicatorTemplateLinks
  + "<p>Isi lembar yang sesuai, lalu unggah file .xlsx. Pertahankan nama lembar, kolom dan referensi data yang sudah ada.</p>"
  + "<p>Impor indikator memerlukan Renstra aktif yang lengkap. Aplikasi mencocokkan relasi Renstra dengan indikator, sasaran dan program.</p>";
 UIConfig[table].import = config;
}

UIConfig.sbu_akun_map = UIConfig.__akunMapFactory("sbu");
UIConfig.ssh_akun_map = UIConfig.__akunMapFactory("ssh");
UIConfig.asb_akun_map = UIConfig.__akunMapFactory("asb");
UIConfig.hspk_akun_map = UIConfig.__akunMapFactory("hspk");

///EKSEKUSI
window.UIConfig = UIConfig;
