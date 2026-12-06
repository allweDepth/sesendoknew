window.initOpdUsers = function (pageElement) {
    if (!pageElement.isConnected) return;
    const page = $(pageElement);
    const editor = page.next('#opdUserSidebar');
    if (!editor.length) return;
    const config = JSON.parse(page.find('#opdUsersConfig').text());
    const sidebar = editor.prependTo('#mainContext');
    const form = sidebar.find('#opdUserForm');
    const save = sidebar.find('#saveOpdUser');
    const field = name => form.find('[name="' + name + '"]');
    const employeePicker = form.find('.employee-picker');
    const rolePicker = sidebar.find('#opdRole');
    const status = sidebar.find('#opdAssignmentStatus');
    const officialAssignments = sidebar.find('#opdOfficialAssignments');
    const assignmentRows = sidebar.find('#opdAssignmentRows');
    const addAssignment = sidebar.find('#newOpdAssignment');
    const retry = sidebar.find('#retryOpdAssignments');
    const editorError = sidebar.find('#opdUserError');
    const esc = value => String(value ?? '').replace(/[&<>"']/g, ch => ({
        '&':'&amp;', '<':'&lt;', '>':'&gt;', '"':'&quot;', "'":'&#39;'
    })[ch]);
    const actionLabels = {
        view:'Lihat', add:'Tambah', edit:'Ubah', delete:'Hapus', disable:'Nonaktifkan',
        add_by_type:'Tambah sesuai jenis naskah', edit_workflow:'Ubah status naskah',
        settings_scope:'Ubah sesuai bagian dan lingkup', own_content:'Ubah atau hapus kiriman sendiri',
        own_delete:'Hapus pesan sendiri'
    };
    const pad = n => String(n).padStart(2, '0');
    const calendar = {
        type: 'date', firstDayOfWeek: 1,
        formatter: {date: d => d ? `${d.getFullYear()}-${pad(d.getMonth()+1)}-${pad(d.getDate())}` : ''}
    };
    let employees = new Map();
    let accounts = new Map();
    let employeeRequest;
    let lookupRequest;
    let lookupVersion = 0;
    let assignmentData;
    let openingButton;
    let officialsTable;
    let saving = false;
    let initializing = false;
    let loadingEmployees = true;

    const pickerMenu = (picker, items) => {
        picker.find('.menu').html(items.map(({value, name, detail}) =>
            `<div class="item" data-value="${esc(value)}" data-text="${esc(detail ? name + ' · ' + detail : name)}">${esc(name)}${detail ? `<div class="description">${esc(detail)}</div>` : ''}</div>`
        ).join(''));
        picker.dropdown('refresh');
    };

    function renderMenuAccess(container, role) {
        const matrix = config.menuAccess[role];
        if (!matrix) {
            container.html('<div class="ui message">Pilih role pada tab Akun.</div>');
            return;
        }
        const body = Object.entries(matrix).map(([group, menus]) => {
            const items = Object.entries(menus).map(([menu, actions]) => {
                const labels = actions.map(action => `<span class="ui tiny ${action === 'view' ? 'blue' : 'green'} basic label">${actionLabels[action]}</span>`).join('');
                return `<tr><td>${esc(menu)}</td><td>${labels || '<span class="ui tiny basic label">Menu tersembunyi</span>'}</td></tr>`;
            }).join('');
            return `<tr class="active"><th colspan="2" scope="colgroup">${esc(group)}</th></tr>${items}`;
        }).join('');
        container.html(`<p>Lingkup role <strong>${esc(config.roles[role].scope)}</strong></p>
            <table class="ui compact unstackable celled table opd-access-table">
                <thead><tr><th scope="col">Menu</th><th scope="col">Izin menurut role</th></tr></thead>
                <tbody>${body}</tbody>
            </table>`);
    }

    sidebar.sidebar({
        context: $('#mainContext'), transition: 'overlay', mobileTransition: 'overlay',
        dimPage: true, closable: false,
        onShow() { sidebar.prop('inert', false); },
        onVisible() { sidebar.find('.close-opd-editor').first().trigger('focus'); },
        onHide() {
            sidebar.prop('inert', true);
            if (openingButton?.isConnected) openingButton.focus();
        }
    });

    const pageObserver = new MutationObserver(() => {
        if (page[0].isConnected) return;
        pageObserver.disconnect();
        employeeRequest?.abort();
        lookupRequest?.abort();
        closeOfficialsTab();
        if (sidebar.sidebar('is visible')) {
            sidebar.sidebar('hide', () => sidebar.sidebar('destroy').remove());
        } else {
            sidebar.sidebar('destroy').remove();
        }
    });
    pageObserver.observe(document.getElementById('main-content'), {childList:true});

    sidebar.find('.opd-editor-tabs .item').tab({context: sidebar});
    const pageTabs = page.find('.opd-menu .item').tab({context: page, onVisible: activatePageTab});
    page.add(sidebar).on('keydown', 'a.item[data-tab]', function (event) {
        if (event.key !== 'Enter' && event.key !== ' ') return;
        event.preventDefault();
        $(this).trigger('click');
    });
    const previewRole = page.find('#opdPreviewRole');
    const previewValue = previewRole.find('input[type="hidden"]');
    previewRole.dropdown();
    previewValue.on('change', function () {
        renderMenuAccess(page.find('#opdMenuAccess'), this.value);
    }).trigger('change');
    sidebar.find('.ui.checkbox').checkbox();
    rolePicker.dropdown();
    const employeePickers = page.find('.employee-picker').add(employeePicker);
    employeePickers.dropdown({fullTextSearch: 'exact', match: 'both', preserveHTML: false, forceSelection: false});
    page.find('.user-calendar').calendar(calendar);

    function closeOfficialsTab() {
        if (!officialsTable) return;
        if (TableManager.instances[officialsTable.tbl] === officialsTable) officialsTable.destroy();
        if (window.tableManager === officialsTable) window.tableManager = null;
        officialsTable = null;
    }

    function activatePageTab(tab) {
        page.find('#newOpdUser').prop('hidden', tab !== 'opd-users');
        const url = new URL(window.location.href);
        if (tab === 'opd-officials') {
            url.searchParams.set('tab', 'pejabat');
            if (!officialsTable && page.find('#opdOfficialsRows').length) {
                const state = new AppState();
                state.setTable('pejabat_tahunan_kelola');
                window.app.state.req = null;
                officialsTable = TableManager.get({
                    state, tbody: '#opdOfficialsRows', pagination: '#opdOfficialsPages',
                    showActions: config.canManageOfficials
                });
                window.tableManager = officialsTable;
            }
        } else {
            if (url.searchParams.get('tab') === 'pejabat') url.searchParams.delete('tab');
            closeOfficialsTab();
        }
        if (url.href !== window.location.href) window.history.replaceState(window.history.state, '', url);
    }

    function loadEmployees() {
        loadingEmployees = true;
        page.find('#opdEmployeeLoadError').prop('hidden', true);
        page.find('#newOpdUser').prop('disabled', true).addClass('loading');
        employeePickers.addClass('disabled');
        updateSave();
        employeeRequest = window.Ajax.request({
            url: '/user_opd/employees', method: 'GET', silent: true,
            success: response => {
                employees = new Map(response.data.map(row => [String(row.id), row]));
                const items = response.data.map(row => ({
                    value: row.id, name: row.nama, detail: [row.nip, config.regional ? row.kd_opd : ''].filter(Boolean).join(' · ')
                }));
                employeePickers.each(function () { pickerMenu($(this), items); }).removeClass('disabled');
            },
            error: error => {
                page.find('#opdEmployeeLoadError').html(`${esc(error.message)} <button type="button" class="ui mini button retry-opd-employees">Muat ulang ASN</button>`).prop('hidden', false);
                if (sidebar.sidebar('is visible')) {
                    editorError.text(error.message).prop('hidden', false);
                }
            },
            complete: () => {
                loadingEmployees = false;
                page.find('#newOpdUser').prop('disabled', false).removeClass('loading');
                updateSave();
            }
        });
    }

    function load() {
        const rows = page.find('#opdUserRows');
        rows.attr('aria-busy', 'true').html(
            '<tr><td colspan="6"><div class="ui active inline loader"></div> Memuat daftar user OPD…</td></tr>'
        );
        window.Ajax.request({
            url: '/user_opd/list', method: 'GET', silent: true,
            success: response => {
                accounts = new Map(response.data.map(row => [String(row.id), row]));
                rows.html(response.data.map(row => `<tr>
                    <td><strong>${esc(row.nama)}</strong><br><small>${esc(row.email)}</small></td>
                    <td>${esc(row.username)}</td><td><span class="ui blue basic label">${esc(config.roles[row.type_user]?.label || row.type_user)}</span><br><small>${esc(row.kd_opd || '—')}</small></td>
                    <td>${esc(row.nip || '—')}<br>${esc(row.kontak_person)}</td>
                    <td><span class="ui ${Number(row.disable) ? 'red basic' : 'green basic'} label">${Number(row.disable) ? 'Nonaktif' : 'Aktif'}</span></td>
                    <td><button class="ui mini button editOpdUser" type="button" data-id="${esc(row.id)}">Edit</button>
                    <button class="ui mini red basic button deleteOpdUser" type="button" data-id="${esc(row.id)}">Nonaktifkan &amp; cabut</button></td>
                </tr>`).join('') || '<tr><td colspan="6">Belum ada user.</td></tr>');
            },
            error: error => rows.html(`<tr><td colspan="6">${esc(error.message)} <button class="ui mini button retry-opd-users" type="button">Muat ulang</button></td></tr>`),
            complete: () => rows.removeAttr('aria-busy')
        });
    }

    function updateSave() {
        const waiting = config.canAssign && Boolean(config.assignmentRoles[field('type_user').val()]) &&
            Boolean(field('pegawai_id').val()) && !assignmentData;
        save.prop('disabled', saving || loadingEmployees || waiting).toggleClass('loading', saving);
    }

    function addRow(row = {}) {
        const writable = config.canAssign;
        const role = field('type_user').val();
        const allowInput = writable && role !== 'viewer';
        const allowDelete = writable && role === 'pptk';
        const start = row.berlaku_mulai || `${config.year}-01-01`;
        const end = row.berlaku_sampai || `${config.year}-12-31`;
        const segment = $(`<div class="ui secondary segment opd-assignment-row" data-id="${esc(row.id || 0)}">
            <div class="required field"><label>Subkegiatan</label>
                <div class="ui fluid search selection dropdown"><input name="assignment_code" type="hidden"><i class="dropdown icon"></i>
                    <div class="default text">Cari kode atau nama subkegiatan</div><div class="menu"></div>
                </div>
            </div>
            <div class="two fields">
                ${[['Mulai', 'start', start], ['Sampai', 'end', end]].map(([label, name, value]) =>
                    `<div class="required field"><label>${label}</label><div class="ui calendar"><div class="ui input left icon">
                        <i class="calendar icon"></i><input aria-label="${label} penugasan" name="${name}" value="${esc(value)}" autocomplete="off" ${writable ? '' : 'readonly'}>
                    </div></div></div>`).join('')}
            </div>
            <div class="inline fields">
                <div class="field"><div class="ui checkbox"><input type="checkbox" name="view" ${Number(row.dapat_lihat ?? 1) ? 'checked' : ''} ${writable ? '' : 'disabled'}><label>Lihat</label></div></div>
                <div class="field"><div class="ui checkbox"><input type="checkbox" name="input" ${Number(row.dapat_input) ? 'checked' : ''} ${allowInput ? '' : 'disabled'}><label>Input</label></div></div>
                ${role === 'pptk' ? `<div class="field"><div class="ui checkbox"><input type="checkbox" name="delete_budget" ${Number(row.dapat_hapus) ? 'checked' : ''} ${allowDelete ? '' : 'disabled'}><label>Hapus rincian anggaran</label></div></div>` : ''}
            </div>
            ${writable ? '<button type="button" class="ui mini basic red button remove-opd-assignment">Cabut penugasan</button>' : ''}
        </div>`).appendTo(assignmentRows);
        const picker = segment.find('.dropdown');
        const options = assignmentData.options.map(option => ({
            value: option.code, name: [option.code, option.label].filter(Boolean).join(' · ')
        }));
        if (row.kd_sub_keg && !options.some(option => option.value === row.kd_sub_keg)) {
            options.push({value: row.kd_sub_keg, name: `${row.kd_sub_keg} · Penugasan lama`});
        }
        pickerMenu(picker, options);
        picker.dropdown({fullTextSearch: true, preserveHTML: false, forceSelection: false}).dropdown('set selected', row.kd_sub_keg || '');
        if (!writable) picker.addClass('disabled');
        if (writable) segment.find('.ui.calendar').calendar(calendar);
        segment.find('.ui.checkbox').checkbox();
        const view = segment.find('[name="view"]');
        const input = segment.find('[name="input"]');
        const removeBudget = segment.find('[name="delete_budget"]');
        if (allowInput) view.on('change', () => {
            const actions = allowDelete ? input.add(removeBudget) : input;
            if (!view.prop('checked')) actions.prop('checked', false);
            actions.prop('disabled', !view.prop('checked'));
        }).trigger('change');
    }

    function loadAssignments() {
        const version = ++lookupVersion;
        lookupRequest?.abort();
        assignmentData = null;
        assignmentRows.empty();
        officialAssignments.empty().prop('hidden', true);
        addAssignment.prop('hidden', true);
        retry.prop('hidden', true);
        updateSave();
        const role = field('type_user').val();
        const employee = field('pegawai_id').val();
        if (!role || !employee) {
            status.text('Pilih ASN dan role pada tab Akun.');
            return;
        }
        status.text('Memuat subkegiatan…');
        lookupRequest = window.Ajax.request({
            url: '/user_opd/assignments', method: 'GET', silent: true,
            data: {id: field('id').val(), pegawai_id: employee, type_user: role},
            success: response => {
                if (version !== lookupVersion) return;
                assignmentData = response.data;
                assignmentData.assignments.forEach(addRow);
                const officials = assignmentData.official_assignments || [];
                if (officials.length) {
                    const codeNames = new Map(assignmentData.options.map(option => [option.code, option.label]));
                    officialAssignments.html(`<div class="ui segment"><h4 class="ui header">Dari Pejabat Tahunan</h4>
                        <div class="ui divided relaxed list">${officials.map(row => `<div class="item"><div class="content">
                            <div class="header">${esc(row.kd_sub_keg)} ${esc(codeNames.get(row.kd_sub_keg))}</div>
                            <div class="description">${esc(row.peran)} · ${esc(row.berlaku_mulai)} s.d. ${esc(row.berlaku_sampai)}
                            ${row.nomor_sk ? ` · ${esc(row.nomor_sk)}` : ''}</div>
                            <span class="ui tiny basic label">${esc(row.status)}</span>
                            ${Number(row.matches_login_role) ? '' : '<span class="ui tiny basic label">Role login berbeda</span>'}
                        </div></div>`).join('')}</div></div>`).prop('hidden', false);
                }
                const [, opd, year] = assignmentData.scope;
                const availability = !config.assignmentRoles[role] ? ' Hak akun mengikuti lingkup role login.'
                    : !assignmentData.options.length ? ' Belum ada subkegiatan tersedia.' : '';
                status.text(`OPD ${opd} · Tahun ${year}.${config.canAssign ? availability : ' Penugasan dikelola oleh Kepala OPD atau Admin Wilayah.'}`);
                addAssignment.prop('hidden', !config.canAssign || !assignmentData.options.length);
                updateSave();
            },
            error: error => {
                if (version !== lookupVersion) return;
                status.text(error.message);
                retry.prop('hidden', false);
            }
        });
    }

    function updateEmployee() {
        const employee = employees.get(field('pegawai_id').val());
        sidebar.find('#opdEmployeeInfo').prop('hidden', !employee || config.regional)
            .text(employee ? `OPD ${employee.kd_opd || '—'}` : '');
        if (employee?.email && !field('email').val()) field('email').val(employee.email);
    }

    function openEditor(button, row) {
        openingButton = button;
        initializing = true;
        form[0].reset();
        field('id').val(row?.id || '');
        field('username').val(row?.username || '');
        field('email').val(row?.email || '');
        form.find('.ui.toggle.checkbox').checkbox(Number(row?.disable) ? 'check' : 'uncheck');
        employeePicker.dropdown('clear');
        if (employees.has(String(row?.pegawai_id))) employeePicker.dropdown('set selected', String(row.pegawai_id));
        rolePicker.dropdown('clear');
        if (row?.type_user) rolePicker.dropdown('set selected', row.type_user);
        sidebar.find('#opdUserTitle').text(row ? 'Edit User OPD' : 'Tambah User OPD');
        sidebar.find('#opdPasswordHint').text(row ? '(opsional)' : '(minimal 8 karakter)');
        field('password').prop('required', !row);
        editorError.prop('hidden', true);
        sidebar.find('.opd-editor-tabs .item').tab('change tab', 'opd-profile');
        initializing = false;
        updateEmployee();
        renderMenuAccess(sidebar.find('#opdEditorMenuAccess'), field('type_user').val());
        loadAssignments();
        if (row && !employees.has(String(row.pegawai_id))) {
            editorError.text('Akun ini belum terhubung ke ASN aktif. Pilih ASN sebelum menyimpan.').prop('hidden', false);
        }
        sidebar.sidebar('show');
    }

    page.on('click', '.retry-opd-users', load).on('click', '.retry-opd-employees', loadEmployees);
    page.on('click', '#newOpdUser, .editOpdUser', function () {
        if (saving || loadingEmployees) return;
        openEditor(this, accounts.get(String(this.dataset.id)));
        if (employeePicker.hasClass('disabled')) loadEmployees();
    });
    page.on('click', '.deleteOpdUser', async function () {
        const id = this.dataset.id;
        if (!await DialogEngine.ask('Nonaktifkan pengguna dan cabut seluruh penugasannya?', {title:'Cabut penugasan', approveText:'Nonaktifkan'}) || !this.isConnected) return;
        window.Ajax.request({url:'/user_opd/delete', method:'POST', data:{id}, success:load});
    });
    sidebar.on('click', '.close-opd-editor', () => {
        if (!saving) sidebar.sidebar('hide');
    }).on('keydown', event => {
        if (event.key === 'Escape' && !saving && !sidebar.find('.dropdown.active').length) sidebar.sidebar('hide');
        if (event.key !== 'Tab') return;
        const focusable = sidebar.find('button, input, [tabindex="0"]').filter(':visible:not(:disabled)');
        const edge = event.shiftKey ? focusable[0] : focusable[focusable.length - 1];
        if (document.activeElement === edge) {
            event.preventDefault();
            const next = event.shiftKey ? focusable.last() : focusable.first();
            next.trigger('focus');
        }
    }).on('click', '#newOpdAssignment', () => addRow())
        .on('click', '#retryOpdAssignments', loadAssignments)
        .on('click', '.remove-opd-assignment', function () { $(this).closest('.opd-assignment-row').remove(); });
    form.on('change', '[name="pegawai_id"], [name="type_user"]', function () {
        if (initializing) return;
        editorError.prop('hidden', true);
        updateEmployee();
        renderMenuAccess(sidebar.find('#opdEditorMenuAccess'), field('type_user').val());
        loadAssignments();
    });

    function fail(message, tab = 'opd-profile') {
        sidebar.find('.opd-editor-tabs .item').tab('change tab', tab);
        editorError.text(message).prop('hidden', false);
        sidebar.find('.flyout-body').scrollTop(0);
    }

    form.on('submit', event => {
        event.preventDefault();
        if (save.prop('disabled')) return;
        if (!employees.has(field('pegawai_id').val())) return fail('Pilih nama ASN aktif.');
        if (!field('type_user').val()) return fail('Pilih role pengguna.');
        if (!form[0].checkValidity()) {
            sidebar.find('.opd-editor-tabs .item').tab('change tab', 'opd-profile');
            form[0].reportValidity();
            return;
        }
        const data = Object.fromEntries(form.serializeArray().filter(input =>
            ['id','pegawai_id','username','email','password','type_user','disable'].includes(input.name)
        ).map(input => [input.name, input.value]));
        if (config.canAssign && config.assignmentRoles[field('type_user').val()] && assignmentData) {
            const rows = assignmentRows.find('.opd-assignment-row').get().map(row => ({
                id: row.dataset.id,
                code: $(row).find('[name="assignment_code"]').val(),
                start: $(row).find('[name="start"]').val(), end: $(row).find('[name="end"]').val(),
                view: $(row).find('[name="view"]').prop('checked'), input: $(row).find('[name="input"]').prop('checked'),
                delete: $(row).find('[name="delete_budget"]').prop('checked')
            }));
            if (rows.some(row => !row.code || !row.start || !row.end || row.end < row.start)) {
                return fail('Pilih subkegiatan dan isi masa berlaku tiap penugasan.', 'opd-assignments');
            }
            data.assignments = JSON.stringify(rows);
            data.assignment_scope = JSON.stringify(assignmentData.scope);
            data.assignment_revision = assignmentData.revision;
        }
        saving = true;
        editorError.prop('hidden', true);
        updateSave();
        window.Ajax.request({
            url:'/user_opd/save', method:'POST', data,
            success: () => { sidebar.sidebar('hide'); load(); },
            error: error => { editorError.text(error.message).prop('hidden', false); sidebar.find('.flyout-body').scrollTop(0); },
            complete: () => { saving = false; updateSave(); }
        });
    });

    if (config.regional) {
        const loadTapd = () => window.Ajax.request({
            url:'/anggaran/tapd', method:'GET', silent: true,
            success: response => page.find('#tapdActiveList').html((response.data || []).map(row =>
                `<div class="item"><i class="user circle icon"></i><div class="content"><strong>${esc(row.nama)}</strong><div>${esc(row.nip || '—')} · ${esc(row.jabatan)}</div></div></div>`
            ).join('') || '<div class="ui message">Belum ada TAPD aktif.</div>')
        });
        page.find('#tapdAssignmentForm').on('submit', function (event) {
            event.preventDefault();
            window.Ajax.request({
                url:'/anggaran/tapd/save', method:'POST', data:$(this).serialize(),
                success: () => { this.reset(); $(this).find('.employee-picker').dropdown('clear'); loadTapd(); }
            });
        });
        loadTapd();
    }
    loadEmployees();
    load();
    if (new URLSearchParams(window.location.search).get('tab') === 'pejabat') {
        pageTabs.tab('change tab', 'opd-officials');
    }
};
