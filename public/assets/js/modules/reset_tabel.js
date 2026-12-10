class ResetTabelModule {
	constructor(container) {
		this.container = container || document.querySelector('[data-module="reset_tabel"]');
	}

	init() {
		this.container?.querySelectorAll('[data-action="reset"]').forEach(button => {
			button.onclick = () => {
				const table = button.dataset.table;
				DialogEngine.show({
					title: "Konfirmasi reset",
					message: `Kosongkan seluruh data di tabel ${table}?`,
					approveText: "Kosongkan tabel",
					icon: "trash",
					onApprove: () => new Promise((resolve, reject) => window.Ajax.request({
						url: "/reset_tabel/reset",
						method: "POST",
						data: { table },
						success: response => {
							button.closest('tr').querySelector('[data-reset-count]').textContent = '0';
							resolve(response);
						},
						error: response => reject(new Error(response?.message || "Reset tabel gagal.")),
					})),
				});
			};
		});
	}
}

window.Modules = window.Modules || {};
window.Modules.reset_tabel = ResetTabelModule;
