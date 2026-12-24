(() => {
  'use strict';

  function mount(root) {
    const modals = new Map([...root.querySelectorAll('[data-ak-modal]')].map(modal => [modal.id, modal]));
    const opened = new Set();
    const lifetime = new AbortController();
    const jquery = element => window.jQuery(element);

    for (const modal of modals.values()) {
      modal.addEventListener('keydown', event => {
        if (event.key !== 'Escape' || !modal.classList.contains('active')) return;
        event.preventDefault();
        event.stopPropagation();
        jquery(modal).modal('hide');
      }, {signal: lifetime.signal});
    }

    root.addEventListener('click', event => {
      const opener = event.target.closest('[data-ak-open-modal]');
      const modal = opener && modals.get(opener.dataset.akOpenModal);
      if (!modal) return;
      event.preventDefault();
      event.stopPropagation();
      const $modal = jquery(modal);
      $modal.modal({
        detachable: true, allowMultiple: true, autofocus: false, closable: false,
        transition: 'fade up', duration: 180,
        onVisible() {
          modal.querySelector('input:not([type="hidden"]), .cancel')?.focus({preventScroll: true});
        },
        onHidden() {
          if (opener.isConnected) opener.focus({preventScroll: true});
        },
      }).modal('show');
      opened.add(modal);
    }, {signal: lifetime.signal});

    for (const modal of modals.values()) {
      const picker = modal.querySelector('[data-ak-import-file]');
      picker?.addEventListener('change', () => {
        const name = picker.form.elements.nama;
        if (!name.value && picker.files.length) name.value = picker.files[0].name.replace(/\.bpm$/i, '').slice(0, 180);
      }, {signal: lifetime.signal});
    }

    root.addEventListener('submit', async event => {
      const form = event.target.closest('[data-ak-delete-workflow]');
      if (!form) return;
      event.preventDefault();
      const confirmed = await DialogEngine.ask('Hapus alur kerja ini dari daftar?', {
        title: 'Hapus Alur Kerja', approveText: 'Hapus', icon: 'trash alternate outline',
      });
      if (confirmed && root.isConnected) HTMLFormElement.prototype.submit.call(form);
    }, {signal: lifetime.signal});

    const cleanup = new MutationObserver(() => {
      if (root.isConnected) return;
      cleanup.disconnect();
      lifetime.abort();
      for (const modal of opened) {
        const $modal = jquery(modal);
        const release = () => { $modal.modal('destroy'); modal.remove(); };
        if ($modal.modal('is active')) $modal.modal('hide', release);
        else release();
      }
    });
    cleanup.observe(root.parentNode, {childList: true});
    return {
      hide(id) {
        const modal = modals.get(id);
        if (modal && opened.has(modal)) jquery(modal).modal('hide');
      },
    };
  }

  window.mountWorkflowUi = mount;
  const list = document.querySelector('[data-workflow-list]');
  if (list && !list.dataset.uiReady) {
    list.dataset.uiReady = '1';
    mount(list);
  }
})();
