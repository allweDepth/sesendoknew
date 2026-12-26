class ReferensiModule extends BaseCrudModule {
	constructor() {
		super({
			moduleName: "referensi",
			menuItems: [], // tidak dipakai
			useMenu: false, // 🔥 wajib false
		});
	}
	init(){
		super.init();
		this.bindSakipExports();
		this.bindPerjanjianWorkspace();
		this.bindQualificationExports();
		$(document).off("change.rpjmdDefault",'[name="berlaku_mulai"]').on("change.rpjmdDefault",'[name="berlaku_mulai"]',function(){
			const end=$(this).closest("form").find('[name="berlaku_sampai"]');
			if(!this.value||end.val())return;
			const date=new Date(this.value);if(Number.isNaN(date.getTime()))return;
			date.setFullYear(date.getFullYear()+5);date.setDate(date.getDate()-1);
			end.val(date.toISOString().slice(0,10)).trigger("change");
		});
	}
	bindQualificationExports(){
		$(document).off('click.rekananQualification','[data-rekanan-kualifikasi]').on('click.rekananQualification','[data-rekanan-kualifikasi]',e=>{e.preventDefault();this.openQualificationModal(Number($(e.currentTarget).attr('data-rekanan-kualifikasi')));});
	}
	async openQualificationModal(id){
		const esc=v=>$('<span>').text(String(v??'')).html().replace(/"/g,'&quot;').replace(/'/g,'&#39;');
		if(!$('#rekananQualificationModal').length)$('body').append(`<div class="ui large modal" id="rekananQualificationModal" aria-label="Ekspor Isian Kualifikasi"><div class="header"><button type="button" class="ui right floated mini basic icon button" data-qualification-close aria-label="Tutup"><i class="times icon"></i></button>Ekspor Isian Kualifikasi</div><div class="scrolling content"><div class="ui form"><div class="ui active centered inline loader"></div></div></div><div class="actions"><button type="button" class="ui basic teal left floated button" data-qualification-edit><i class="edit icon"></i>Lengkapi Data Kualifikasi</button><button type="button" class="ui button" data-qualification-close>Tutup</button><button type="button" class="ui primary button" data-qualification-download="excel"><i class="file excel icon"></i>Unduh Excel</button><button type="button" class="ui primary button" data-qualification-download="pdf"><i class="file pdf icon"></i>Unduh PDF</button></div></div>`);
		const modal=$('#rekananQualificationModal');this.qualificationRequest=(this.qualificationRequest||0)+1;const request=this.qualificationRequest;
		modal.find('.content .ui.form').html('<div class="ui active centered inline loader"></div>');modal.find('[data-qualification-download]').prop('disabled',true);
		modal.off('.qualification').on('click.qualification','[data-qualification-close]',()=>modal.modal('hide')).on('click.qualification','[data-qualification-edit]',()=>this.openQualificationEditor(id));
		modal.modal({detachable:true,autofocus:false,closable:false}).modal('show');
		try{
			const path=`/referensi/kualifikasi/options?id=${id}`;const r=await $.getJSON(window.appUrl?window.appUrl(path):path);if(request!==this.qualificationRequest)return;if(!r.success)throw new Error(r.message||'Data rekanan tidak dapat dimuat.');
			const data=r.data;this.qualificationData=data;
			modal.find('.content .ui.form').html(`<div class="ui small header">${esc(data.nama_perusahaan)}</div><div class="field"><label>Format isian kualifikasi</label><div class="ui three stackable cards">${[['konstruksi','Pekerjaan Konstruksi','building'],['barang_jasa','Barang / Jasa Lainnya','boxes'],['konsultansi','Jasa Konsultansi','user graduate']].map(([value,label,icon])=>`<div class="card"><div class="content"><div class="ui radio checkbox"><input type="radio" name="qualification_jenis" value="${value}" ${value==='konstruksi'?'checked':''}><label><i class="${icon} icon"></i>${label}</label></div></div></div>`).join('')}</div></div><div class="two fields"><div class="field"><label>Metode pemilihan</label><select class="ui fluid dropdown" name="metode"><option value="langsung">Pengadaan Langsung</option><option value="tender">Tender / Seleksi</option><option value="mini">Mini Kompetisi</option></select></div><div class="field" data-qualification-subtype><label>Jenis pekerjaan</label><select class="ui fluid dropdown" name="subjenis"></select></div></div><div class="field" data-qualification-mode><label>Tahapan kualifikasi</label><select class="ui fluid dropdown" name="kualifikasi"><option value="pasca">Pascakualifikasi</option><option value="pra">Prakualifikasi</option></select></div><div class="field"><label>Paket terkait (opsional)</label><select class="ui search fluid dropdown" name="kontrak_id"><option value="0">Tanpa paket / isi nama paket sendiri</option>${data.paket.map(p=>`<option value="${Number(p.id)}">${esc(p.uraian_kontrak)} — RUP ${esc(p.nomor_rup||'-')}</option>`).join('')}</select></div><div class="field" data-qualification-package><label>Nama paket (opsional)</label><input name="paket_nama" maxlength="400" placeholder="Nama paket pekerjaan"></div><h4 class="ui dividing header">Penandatangan</h4><div class="two fields"><div class="field"><label>Nama penandatangan</label><input name="penandatangan_nama" maxlength="500" value="${esc(data.penandatangan.nama)}" placeholder="Nama direktur / wakil yang berwenang"></div><div class="field"><label>Jabatan penandatangan</label><input name="penandatangan_jabatan" maxlength="500" value="${esc(data.penandatangan.jabatan)}"></div></div><div class="two fields"><div class="field"><label>Nomor identitas penandatangan</label><input name="penandatangan_identitas" maxlength="500" value="${esc(data.penandatangan.identitas)}"></div><div class="field"><label>Dasar kewenangan / surat kuasa</label><input name="dasar_kewenangan" maxlength="500" value="${esc(data.penandatangan.dasar)}" placeholder="Nomor dan tanggal akta atau surat kuasa"></div></div><div class="two fields"><div class="field"><label>Tempat penandatanganan</label><input name="tempat" maxlength="150" placeholder="Contoh: Pasangkayu"></div><div class="field"><label>Tanggal penandatanganan (opsional)</label><div class="ui calendar" id="qualificationCalendar"><div class="ui input left icon"><i class="calendar icon"></i><input name="tanggal" placeholder="YYYY-MM-DD" autocomplete="off"></div></div></div></div><div class="ui info message">PDF berisi pakta integritas, pernyataan peserta, dan tabel isian sesuai pilihan. Identitas rekanan terisi dari data tersimpan; isian yang belum tersedia disediakan untuk dilengkapi. Lengkapi hanya persyaratan yang berlaku pada paket.</div><div class="ui negative message" data-qualification-error style="display:none"></div>`);
			modal.find('.ui.dropdown').dropdown();modal.find('.ui.checkbox').checkbox();modal.find('#qualificationCalendar').calendar({type:'date',formatter:{date:d=>d?`${d.getFullYear()}-${String(d.getMonth()+1).padStart(2,'0')}-${String(d.getDate()).padStart(2,'0')}`:''}});
			const sync=()=>{const kind=modal.find('[name=qualification_jenis]:checked').val(),sub=modal.find('[name=subjenis]'),old=sub.val();modal.find('[data-qualification-subtype]').toggle(kind!=='konstruksi');const opts=kind==='barang_jasa'?[['barang','Barang'],['jasa_lainnya','Jasa Lainnya']]:[['konstruksi','Konsultansi Konstruksi'],['nonkonstruksi','Konsultansi Nonkonstruksi']];sub.html(opts.map(([v,t])=>`<option value="${v}">${t}</option>`).join(''));if(opts.some(([v])=>v===old))sub.val(old);sub.dropdown('refresh').dropdown('set selected',sub.val());modal.find('[data-qualification-mode]').toggle(modal.find('[name=metode]').val()==='tender');modal.modal('refresh');};
			modal.on('change.qualification','[name=qualification_jenis],[name=metode]',sync);
			modal.on('change.qualification','[name=kontrak_id]',()=>{const p=data.paket.find(x=>Number(x.id)===Number(modal.find('[name=kontrak_id]').val()));modal.find('[data-qualification-package]').toggle(!p);if(!p)return;const kind=p.jenis_pengadaan==='PEKERJAAN_KONSTRUKSI'?'konstruksi':p.jenis_pengadaan.includes('KONSULTANSI')?'konsultansi':'barang_jasa';modal.find(`[name=qualification_jenis][value=${kind}]`).closest('.checkbox').checkbox('check');const method=/katalog|e[ -]?purchas|mini/i.test(p.metode_pemilihan)?'mini':/tender|seleksi|lelang/i.test(p.metode_pemilihan)?'tender':'langsung';modal.find('[name=metode]').dropdown('set selected',method);sync();modal.find('[name=subjenis]').dropdown('set selected',kind==='barang_jasa'?(p.jenis_pengadaan==='BARANG'?'barang':'jasa_lainnya'):(p.jenis_pengadaan==='KONSULTANSI_NON_KONSTRUKSI'?'nonkonstruksi':'konstruksi'));modal.find('[name=kualifikasi]').dropdown('set selected',kind==='konsultansi'?'pra':'pasca');});
			modal.on('click.qualification','[data-qualification-download]',async(e)=>{const format=$(e.currentTarget).attr('data-qualification-download')==='excel'?'excel':'pdf';const button=modal.find('[data-qualification-download]'),error=modal.find('[data-qualification-error]');error.hide();button.addClass('loading').prop('disabled',true);try{const values={id,jenis:modal.find('[name=qualification_jenis]:checked').val()};for(const key of ['metode','subjenis','kualifikasi','kontrak_id','paket_nama','tempat','tanggal','penandatangan_nama','penandatangan_jabatan','penandatangan_identitas','dasar_kewenangan'])values[key]=modal.find(`[name=${key}]`).val()||'';const endpoint='/referensi/kualifikasi/'+format+'?'+new URLSearchParams(values);const response=await fetch(window.appUrl?window.appUrl(endpoint):endpoint,{credentials:'same-origin'});if(!response.ok){const payload=await response.json();throw new Error(payload.message||'Dokumen gagal dibuat.');}const blob=await response.blob();if(!(format==='pdf'?blob.type.includes('pdf'):blob.type.includes('spreadsheetml')))throw new Error('Sesi berakhir atau respons dokumen tidak valid. Muat ulang halaman.');const url=URL.createObjectURL(blob),a=document.createElement('a');a.href=url;a.download=`Isian Kualifikasi - ${data.nama_perusahaan.replace(/[\\/:*?"<>|]/g,' ')}.${format==='excel'?'xlsx':'pdf'}`;document.body.appendChild(a);a.click();a.remove();setTimeout(()=>URL.revokeObjectURL(url),60000);}catch(e){error.text(e.message).show();}finally{button.removeClass('loading').prop('disabled',false);}});
			sync();modal.find('[data-qualification-download]').prop('disabled',false);
		}catch(e){if(request!==this.qualificationRequest)return;modal.find('.content .ui.form').empty().append($('<div class="ui negative message">').text(e.responseJSON?.message||e.message||'Tidak dapat memuat rekanan.'));}
	}
	async openQualificationEditor(id){
		const esc=v=>$('<span>').text(String(v??'')).html().replace(/"/g,'&quot;').replace(/'/g,'&#39;');
		if(!$('#rekananQualificationEditor').length)$('body').append(`<div class="ui large modal" id="rekananQualificationEditor" aria-label="Data Kualifikasi Rekanan"><div class="header"><button type="button" class="ui right floated mini basic icon button" data-qe-close aria-label="Tutup"><i class="times icon"></i></button>Data Kualifikasi Rekanan</div><div class="scrolling content"><div data-qe-body></div></div><div class="actions"><button type="button" class="ui button" data-qe-close>Tutup</button><button type="button" class="ui primary button" data-qe-save><i class="save icon"></i>Simpan</button></div></div>`);
		const modal=$('#rekananQualificationEditor');modal.find('[data-qe-body]').html('<div class="ui active centered inline loader"></div>');modal.find('[data-qe-save]').prop('disabled',true);modal.off('.qualificationEditor');modal.on('click.qualificationEditor','[data-qe-close]',()=>modal.modal('hide'));modal.modal({detachable:true,autofocus:false,closable:false,allowMultiple:false}).modal('show');
		try{
			const path=`/referensi/kualifikasi/data?id=${id}`,r=await $.getJSON(window.appUrl?window.appUrl(path):path);if(!r.success)throw new Error(r.message);const meta=r.data;let draft=meta.data,active='pekerjaan_berjalan',editing=null,workingRow={},profileEditing=false,removeIndex=null;
			const ensure=()=>{draft.profil=draft.profil||{};draft.rincian=draft.rincian||{};for(const key of Object.keys(meta.sections))draft.rincian[key]=draft.rincian[key]||[];};ensure();
			const order=['pekerjaan_berjalan','personel','peralatan','pengalaman',...Object.keys(meta.sections).filter(k=>!['pekerjaan_berjalan','personel','peralatan','pengalaman'].includes(k))];
			modal.find('[data-qe-body]').html(`<div class="ui form"><h4 class="ui header">${esc(meta.nama_perusahaan)}</h4><div class="field"><label>Daftar data</label><select class="ui search fluid dropdown" data-qe-section>${order.map(k=>`<option value="${k}">${esc(meta.sections[k].label)}</option>`).join('')}<option value="profil">Data Pelengkap / Pajak / Kapasitas</option></select></div><div data-qe-fields></div><div class="ui negative message" data-qe-error style="display:none"></div><div class="ui positive message" data-qe-success style="display:none"></div></div>`);
			const fields=modal.find('[data-qe-fields]');
			const input=(key,def,value)=>{const numeric=['number','money','percent'].includes(def.type);return `<input data-qe-column="${key}" type="${numeric?'number':'text'}" ${numeric?'min="0" step="0.0001"':''} ${def.type==='percent'?'max="100"':''} maxlength="1000" value="${esc(value??'')}" aria-label="${esc(def.label)}" ${def.type==='date'?'placeholder="YYYY-MM-DD"':''}>`;};
			const formFields=(schema,row)=>{const items=Object.entries(schema);let html='';for(let i=0;i<items.length;i+=2)html+=`<div class="two fields">${items.slice(i,i+2).map(([key,def])=>`<div class="field"><label>${esc(def.label)}</label>${input(key,def,row[key])}</div>`).join('')}</div>`;return html;};
			const readForm=()=>{const row={};fields.find('[data-qe-column]').each((_,el)=>row[$(el).attr('data-qe-column')]=el.value);return row;};
			const render=()=>{
				if(active==='profil'){
					fields.html(profileEditing?`<div class="ui segment"><h4 class="ui header">Ubah Data Pelengkap</h4>${formFields(meta.profil_fields,draft.profil)}<button type="button" class="ui primary button" data-qe-profile-save>Simpan Perubahan</button><button type="button" class="ui button" data-qe-cancel>Batal</button></div>`:`<button type="button" class="ui basic primary button" data-qe-profile-edit><i class="edit icon"></i>Edit Data Pelengkap</button><table class="ui celled table"><thead><tr><th>Data</th><th>Nilai</th></tr></thead><tbody>${Object.entries(meta.profil_fields).map(([key,def])=>`<tr><td>${esc(def.label)}</td><td>${esc(draft.profil[key]||'—')}</td></tr>`).join('')}</tbody></table>`);
				}else{
					const section=meta.sections[active],entries=Object.entries(section.fields),rows=draft.rincian[active];
					let editForm=editing===null?'':`<div class="ui segment"><h4 class="ui header">${editing===-1?'Tambah':'Edit'} ${esc(section.label)}</h4>${formFields(section.fields,workingRow)}<button type="button" class="ui primary button" data-qe-row-save><i class="save icon"></i>Simpan Baris</button><button type="button" class="ui button" data-qe-cancel>Batal</button></div>`;
					fields.html(`${editForm}<div class="ui clearing basic segment" style="padding:0"><button type="button" class="ui green button" data-qe-add ${rows.length>=100?'disabled':''}><i class="plus icon"></i>Tambah</button><span class="ui grey text">${rows.length} baris</span></div><div style="overflow-x:auto"><table class="ui compact celled striped table" style="min-width:${Math.max(650,entries.length*125)}px"><thead><tr><th>No.</th>${entries.map(([,def])=>`<th>${esc(def.label)}</th>`).join('')}<th>Aksi</th></tr></thead><tbody>${rows.length?rows.map((row,i)=>`<tr><td>${i+1}</td>${entries.map(([key])=>`<td>${esc(row[key]||'—')}</td>`).join('')}<td style="white-space:nowrap">${removeIndex===i?`<span>Hapus baris ini?</span><button type="button" class="ui mini red button" data-qe-confirm-remove="${i}">Hapus</button><button type="button" class="ui mini button" data-qe-cancel-remove>Batal</button>`:`<div class="ui mini basic buttons"><button type="button" class="ui blue button" data-qe-edit="${i}"><i class="edit icon"></i>Edit</button><button type="button" class="ui red button" data-qe-remove="${i}"><i class="trash icon"></i>Hapus</button></div>`}</td></tr>`).join(''):`<tr><td colspan="${entries.length+2}" class="center aligned">Belum ada data. Klik Tambah untuk membuat baris.</td></tr>`}</tbody></table></div>`);
				}
				fields.find('[placeholder="YYYY-MM-DD"]').each((_,el)=>{$(el).wrap('<div class="ui calendar"><div class="ui input"></div></div>');$(el).closest('.ui.calendar').calendar({type:'date',formatter:{date:d=>d?`${d.getFullYear()}-${String(d.getMonth()+1).padStart(2,'0')}-${String(d.getDate()).padStart(2,'0')}`:''}});});modal.modal('refresh');
			};
			const save=async(next)=>{const button=modal.find('[data-qe-save]'),error=modal.find('[data-qe-error]');error.hide();modal.find('[data-qe-success]').hide();button.addClass('loading');modal.find('button').prop('disabled',true);try{const path='/referensi/kualifikasi/save';const raw=await new AjaxEngine().request({url:window.appUrl?window.appUrl(path):path,method:'POST',data:{id,data:JSON.stringify({versi:draft.versi,profil:next.profil,rincian:next.rincian})},silent:true});const response=typeof raw==='string'?JSON.parse(raw):raw;if(!response.success)throw new Error(response.message||'Data gagal disimpan.');draft=response.data.data;ensure();editing=null;profileEditing=false;removeIndex=null;render();modal.find('[data-qe-success]').text('Data tersimpan dan siap digunakan pada PDF maupun Excel.').show();}catch(e){error.text(e.responseJSON?.message||e.message||'Data tidak dapat disimpan.').show();}finally{button.removeClass('loading');modal.find('button').prop('disabled',false);}};
			modal.find('[data-qe-section]').dropdown();render();modal.find('[data-qe-save]').prop('disabled',false);
			modal.on('change.qualificationEditor','[data-qe-section]',e=>{active=e.target.value;editing=null;profileEditing=false;removeIndex=null;modal.find('[data-qe-error],[data-qe-success]').hide();render();});
			modal.on('click.qualificationEditor','[data-qe-add]',()=>{editing=-1;workingRow={};removeIndex=null;render();});
			modal.on('click.qualificationEditor','[data-qe-edit]',e=>{editing=Number($(e.currentTarget).attr('data-qe-edit'));workingRow={...draft.rincian[active][editing]};removeIndex=null;render();});
			modal.on('click.qualificationEditor','[data-qe-remove]',e=>{removeIndex=Number($(e.currentTarget).attr('data-qe-remove'));render();});
			modal.on('click.qualificationEditor','[data-qe-cancel-remove]',()=>{removeIndex=null;render();});
			modal.on('click.qualificationEditor','[data-qe-confirm-remove]',e=>{const next=JSON.parse(JSON.stringify(draft));next.rincian[active].splice(Number($(e.currentTarget).attr('data-qe-confirm-remove')),1);save(next);});
			modal.on('click.qualificationEditor','[data-qe-profile-edit]',()=>{profileEditing=true;render();});
			modal.on('click.qualificationEditor','[data-qe-cancel]',()=>{editing=null;profileEditing=false;render();});
			const saveCurrent=()=>{const next=JSON.parse(JSON.stringify(draft));if(profileEditing)Object.assign(next.profil,readForm());else if(editing!==null){const row=readForm();if(editing===-1)next.rincian[active].push(row);else next.rincian[active][editing]=row;}save(next);};
			modal.on('click.qualificationEditor','[data-qe-row-save],[data-qe-profile-save],[data-qe-save]',saveCurrent);
		}catch(e){modal.find('[data-qe-body]').empty().append($('<div class="ui negative message">').text(e.responseJSON?.message||e.message||'Data tidak dapat dimuat.'));}
	}
	bindSakipExports(){
		$(document).off("click.sakipExport","#crud-table-container [data-sakip-export]").on("click.sakipExport","#crud-table-container [data-sakip-export]",e=>{e.preventDefault();const kind=$(e.currentTarget).data("sakip-export");const tbl=this.state.tbl;const path=kind==="tree"?"/sakip/pohon_kinerja_pdf":`/sakip/export_pdf?tbl=${encodeURIComponent(tbl)}`;window.location.href=window.appUrl?window.appUrl(path):path;});
	}
	bindPerjanjianWorkspace(){
		if(this.state?.tbl==="perjanjian_kinerja")this.loadAgreementReadiness();
		const selector='#crud-table-container table[data-managed-table="perjanjian_kinerja"] tbody tr[data-id]';
		if(!document.getElementById('sakipPkRowStyle'))$('head').append('<style id="sakipPkRowStyle">#crud-table-container table[data-managed-table="perjanjian_kinerja"] tbody tr[data-id]{cursor:pointer}#crud-table-container table[data-managed-table="perjanjian_kinerja"] tbody tr[data-id]:hover{background:#f1f8fd!important}</style>');
		$(document).off("click.sakipPkRow",selector).on("click.sakipPkRow",selector,e=>{
			if(e.target.closest('button,a,input,select,[data-action]'))return;
			const id=Number($(e.currentTarget).attr('data-id'));if(!id)return;
			const path=`/sakip/perjanjian-kinerja?id=${encodeURIComponent(id)}`;
			window.location.href=window.appUrl?window.appUrl(path):path;
		});
	}
	async loadAgreementReadiness(){
		const container=$("#crud-table-container");
		if(!container.length)return;
		let banner=container.find("[data-pk-list-readiness]");
		if(!banner.length){banner=$('<div class="pk-list-readiness" data-pk-list-readiness></div>');container.prepend(banner);}
		try{
			const path="/sakip/perjanjian-kinerja/readiness";
			const response=await fetch(window.appUrl?window.appUrl(path):path,{credentials:"same-origin"});
			const result=await response.json();
			if(!response.ok||!result.success)throw new Error(result.message||"Kesiapan data PK tidak dapat dimuat.");
			const data=result.data||{},warnings=data.warnings||[];
			const esc=value=>$("<span>").text(String(value??"")).html();
			const counts=`IKU ${Number(data.ikuCount||0)} (${Number(data.finalizedIkuCount||0)} ditetapkan/reviu) · DPA ${Number(data.dpa?.rows||0)} rincian · DPPA ${Number(data.dppa?.rows||0)} rincian`;
			const list=warnings.length?`<ul class="list">${warnings.map(item=>`<li>${esc(item)}</li>`).join("")}</ul>`:"";
			banner.html(`<div class="ui ${warnings.length?"warning":"positive"} message"><div class="header">Kesiapan Perjanjian Kinerja ${esc(data.year||"")}</div><p>${esc(counts)}</p>${list}</div>`);
		}catch(error){
			banner.html($("<div class=\"ui negative message\">").text(error.message||"Kesiapan data PK tidak dapat dimuat."));
		}
	}
	buildActionButtons(tbl){const base=super.buildActionButtons(tbl);const reportTypes=["iku_opd","perjanjian_kinerja_detail","pengukuran_kinerja","evaluasi_renja","evaluasi_renstra"];if(tbl==="pohon_kinerja")return `${base}<div class="ui right floated basic icon buttons" style="margin-top:10px;margin-right:8px"><button class="ui button" data-sakip-export="tree" title="PDF pohon kinerja bertingkat"><i class="sitemap icon"></i><i class="file pdf outline icon"></i></button></div>`;if(reportTypes.includes(tbl))return `${base}<div class="ui right floated basic icon buttons" style="margin-top:10px;margin-right:8px"><button class="ui button" data-sakip-export="report" title="PDF laporan dengan uraian lengkap"><i class="file pdf outline icon"></i></button></div>`;return base;}
	renderLayout() {
		super.renderLayout();
		const help = {
			iku_opd: "Jenis, satuan, dan target akhir setiap indikator berasal dari Renstra OPD.",
			renja_kinerja: "Target dan pagu indikatif ditampilkan per subkegiatan pada tahun anggaran aktif.",
			perjanjian_kinerja_detail: "Gunakan nomor PK untuk mengenali dokumen asal indikator. Pagu ditampilkan sesuai sumber anggarannya.",
			pengukuran_kinerja: "Target dan realisasi periode berlaku untuk periode pada baris tersebut. Realisasi kumulatif menunjukkan capaian sampai akhir periode itu.",
			evaluasi_renja: "Target tahunan menunjukkan sasaran setahun. Realisasi kumulatif menunjukkan hasil sampai triwulan yang ditampilkan.",
			evaluasi_renstra: "Bandingkan target dan realisasi kumulatif pada tahun evaluasi yang sama."
		}[this.state.tbl];
		if (help) {
			const box = $(this.container).find(".ui.container").first();
			box.prepend($('<p class="ui info message table-reading-note"></p>').text(help));
			return;
		}
		this.decorateDashboard("Referensi Daerah","Pusat data kode, organisasi, wilayah, rekening, dan klasifikasi yang dipakai lintas modul.","database","Data Terintegrasi");
	}
	decorateDashboard(title,subtitle,icon,label){const box=$(this.container).find('.ui.container');box.find('h2').remove();box.prepend(`<section class="module-insight-hero"><div><small>${label}</small><h2><i class="${icon} icon"></i>${title}</h2><p>${subtitle}</p></div><div class="ui three tiny statistics"><div class="statistic"><div class="value">1</div><div class="label">Sumber data</div></div><div class="statistic"><div class="value"><i class="search icon"></i></div><div class="label">Pencarian</div></div><div class="statistic"><div class="value"><i class="shield icon"></i></div><div class="label">Scope OPD</div></div></div></section><div class="ui info message"><i class="info circle icon"></i>Gunakan pencarian global dan pilihan jumlah baris di taskbar. Perubahan kode referensi dapat berdampak pada dokumen turunan.</div>`);this.injectDashboardCss();}
	injectDashboardCss(){if($('#moduleInsightCss').length)return;$('head').append('<style id="moduleInsightCss">.module-insight-hero{display:flex;justify-content:space-between;align-items:center;padding:22px;margin-bottom:14px;border-radius:16px;color:#fff;background:linear-gradient(135deg,#17324d,#2185d0);box-shadow:0 12px 30px rgba(23,50,77,.16)}.module-insight-hero h2{margin:4px 0}.module-insight-hero .statistics .value,.module-insight-hero .statistics .label{color:#fff!important}@media(max-width:760px){.module-insight-hero{display:block}.module-insight-hero .statistics{margin-top:15px!important}}</style>');}
}
