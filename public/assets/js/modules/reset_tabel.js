class ResetTabelModule {

	constructor(container) {

		this.container =
			container || document.querySelector('[data-module="reset_tabel"]');

	}

	init(){

		if(!this.container) return;

		this.bind();

	}

	bind(){

		this.container.querySelectorAll('[data-action]').forEach(btn=>{

			btn.onclick = (e)=>{

				e.preventDefault();

				const action = btn.dataset.action;
				const table  = btn.dataset.table;

				if(action.startsWith('backup')){
					window.location='/reset_tabel/backup?action='+action;
					return;
				}

				if(action.startsWith('restore')){
					window.location='/reset_tabel/restore?action='+action;
					return;
				}

				DialogEngine.show({
					title: "Konfirmasi reset",
					message: `Yakin menjalankan ${action} pada tabel ${table}?`,
					approveText: "Jalankan reset",
					icon: "trash",
					onApprove: () => new Promise((resolve, reject) => window.Ajax.request({
						url: "/reset_tabel/reset",
						method: "POST",
						data: { action, table },
						success: resolve,
						error: (response) => reject(new Error(response.message)),
					})),
				});

			};

		});

	}

}

window.Modules = window.Modules || {};
window.Modules.reset_tabel = ResetTabelModule;