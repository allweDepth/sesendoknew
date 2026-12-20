(() => {
  'use strict';

  window.mountWorkflowSimulation = ({root, inspector, canvases, activeCanvas, markSimulationNode}) => {
    const panel = inspector.querySelector('#ak-simulation-panel');
    const properties = inspector.querySelector('#ak-properties-panel');
    const tabs = [...inspector.querySelectorAll('[data-ak-tab]')];
    const trigger = root.querySelector('[data-ak-open-simulation]');
    const form = panel.querySelector('[data-ak-sim-form]');
    const fields = form.elements;
    const run = panel.querySelector('[data-ak-sim-run]');
    const stop = panel.querySelector('[data-ak-sim-stop]');
    const feedback = panel.querySelector('[data-ak-sim-feedback]');
    const progress = panel.querySelector('[data-ak-sim-progress]');
    const resultPanel = panel.querySelector('[data-ak-sim-results]');
    const output = panel.querySelector('[data-ak-sim-output]');
    const traceButtons = panel.querySelector('[data-ak-sim-trace]');
    const traceLabel = panel.querySelector('[data-ak-sim-trace-label]');
    let traceIndex = 0;
    const picker = name => panel.querySelector('[data-ak-sim-select="' + name + '"]');
    const field = name => panel.querySelector('[data-ak-sim-field="' + name + '"]');
    const none = '__none__';
    const activityBox = panel.querySelector('[data-ak-sim-activity]');
    const activityDuration = panel.querySelector('#ak-sim-activity-duration');
    const activityPool = panel.querySelector('#ak-sim-activity-pool');
    const activityUnits = panel.querySelector('#ak-sim-activity-units');
    const routeBox = panel.querySelector('[data-ak-sim-weight]');
    const routeWeight = panel.querySelector('#ak-sim-route-weight');
    const settingsByCanvas = new Map();
    const formatter = new Intl.NumberFormat('id-ID', {maximumFractionDigits: 2});
    const format = value => formatter.format(value);
    const minutes = value => format(value) + ' mnt';
    let current = activeCanvas();
    let presets = [];
    let configuration;
    let worker;
    let latest;
    let initialized = false;

    function showMessage(text, type = '') {
      feedback.className = ('ui small ' + type + ' message').trim();
      feedback.textContent = text;
      feedback.hidden = !text;
    }

    function setOptions(name, choices, selected, onChange) {
      const control = picker(name);
      const $control = window.jQuery(control);
      $control.dropdown('destroy');
      const menu = control.querySelector('.menu');
      menu.replaceChildren();
      fields[name].value = '';
      for (const {id, label} of choices) {
        const item = document.createElement('div');
        item.className = 'item';
        item.dataset.value = id;
        item.textContent = label;
        menu.append(item);
      }
      let initializing = true;
      $control.dropdown({
        fullTextSearch: true,
        forceSelection: true,
        onChange(value) { if (!initializing && onChange) onChange(value); },
      });
      if (choices.length) $control.dropdown('set selected', selected ?? choices[0].id, true);
      initializing = false;
      field(name).hidden = choices.length === 0;
    }

    function selectedPreset() {
      return presets.find(item => item.id === fields.scenario.value) || presets[0];
    }

    function setProgress(ratio) {
      const percent = Math.max(0, Math.min(100, Math.round(ratio * 100)));
      progress.setAttribute('aria-valuenow', String(percent));
      progress.querySelector('.bar').style.width = percent + '%';
    }

    function clearResults() {
      latest = null;
      resultPanel.hidden = true;
      output.replaceChildren();
      traceButtons.hidden = true;
      traceLabel.hidden = true;
      markSimulationNode(null);
    }

    function modeChanged() {
      const one = fields.mode.value === 'one';
      fields.cases.disabled = one;
      fields.replications.disabled = one;
      clearResults();
    }

    function loadScenario() {
      const preset = selectedPreset();
      fields.cases.value = preset.cases;
      fields.replications.value = preset.replications;
      fields.seed.value = preset.seed;
      fields.interval.value = preset.interval;
      fields.horizon.value = Math.min(525600, preset.horizon ?? 0);
      const hasArrivals = Object.values(preset.elements || {}).some(item => item.arrival || item.count);
      const hasCalendars = Object.keys(preset.calendars || {}).length > 0;
      fields.importedArrivals.checked = hasArrivals;
      fields.interval.disabled = hasArrivals;
      field('importedArrivals').hidden = !hasArrivals;
      fields.calendars.checked = hasCalendars;
      fields.calendars.disabled = !hasCalendars;
      window.jQuery(panel).find('.ui.checkbox').checkbox('refresh');
      const alternatives = presets.filter(item => item.id !== preset.id);
      const previous = fields.comparison.value;
      setOptions('comparison', alternatives.length ? [{id: none, label: 'Tanpa pembanding'}, ...alternatives.map(asOption)] : [],
        alternatives.some(item => item.id === previous) ? previous : none, clearResults);
      clearResults();
      const notes = [...(preset.notes || []), ...(!hasCalendars && preset.id === 'manual' ? rootCanvas().simulationNotes || [] : [])];
      showMessage(notes.join(' '), notes.length ? 'warning' : '');
    }

    function asOption(item) { return {id: item.id, label: item.name || 'Tanpa nama'}; }

    function rootCanvas() {
      return canvases.find(item => item.key === current.key.split(':')[0] + ':0') || current;
    }

    function loadActivity(id) {
      const value = configuration.activity[id] || {};
      activityDuration.value = value.duration ?? '';
      activityPool.value = value.pool ?? '';
      activityUnits.value = value.units ?? 1;
      activityBox.hidden = id === none || id === '';
    }

    function loadWeight(id) {
      routeWeight.value = configuration.weights[id] ?? '';
      routeBox.hidden = id === none || id === '';
    }

    function loadCanvas() {
      current = activeCanvas();
      if (!settingsByCanvas.has(current.key)) settingsByCanvas.set(current.key, {activity: Object.create(null), weights: Object.create(null)});
      configuration = settingsByCanvas.get(current.key);
      const manual = {id: 'manual', name: 'Skenario manual', cases: 100, replications: 1, seed: 42, interval: 0, elements: {}, calendars: {}};
      presets = [manual, ...(rootCanvas().scenarios || [])];
      const preferred = presets.slice(1).find(scenario => Object.keys(scenario.elements || {}).length > 0) || manual;
      setOptions('mode', [{id: 'many', label: 'Banyak kasus'}, {id: 'one', label: 'Satu kasus · langkah demi langkah'}], 'many', modeChanged);
      fields.cases.disabled = false;
      fields.replications.disabled = false;
      setOptions('scenario', presets.map(asOption), preferred.id, loadScenario);
      const byId = new Map(current.nodes.map(node => [node.id, node]));
      const receivers = new Set(current.edges.filter(edge => edge.kind === 'MessageFlow').map(edge => edge.to));
      const starts = current.nodes.filter(node => node.kind === 'start' && !node.boundary && !receivers.has(node.id)).map(asOption);
      setOptions('start', starts.length ? [{id: none, label: 'Semua event mulai'}, ...starts] : [], none, clearResults);
      const activities = current.nodes.filter(node => ['task', 'user', 'service', 'subprocess'].includes(node.kind)).map(asOption);
      setOptions('activity', activities.length ? [{id: none, label: 'Pilih aktivitas'}, ...activities] : [], none, loadActivity);
      const outgoing = current.edges.filter(edge => edge.kind === 'Transition' && ['exclusive', 'inclusive'].includes(byId.get(edge.from)?.kind));
      const routes = outgoing.map(edge => ({id: edge.id, label: (byId.get(edge.from)?.name || 'Gateway') + ' → '
        + (edge.name || byId.get(edge.to)?.name || 'Alur')}));
      setOptions('route', routes.length ? [{id: none, label: 'Pilih cabang'}, ...routes] : [], none, loadWeight);
      loadScenario();
      loadActivity(none);
      loadWeight(none);
    }

    function showTab(name) {
      if (name === 'simulation' && !initialized) {
        initialized = true;
        if (!window.jQuery?.fn.dropdown) {
          showMessage('Komponen Fomantic UI belum siap. Muat ulang halaman untuk membuka simulasi.', 'negative');
          run.disabled = true;
        } else {
          window.jQuery(panel).find('.ui.checkbox').checkbox();
          window.jQuery(panel).find('[data-ak-sim-accordion]').accordion();
          loadCanvas();
        }
      }
      if (name === 'properties') markSimulationNode(null);
      inspector.scrollTop = 0;
      panel.hidden = name !== 'simulation';
      properties.hidden = name !== 'properties';
      trigger.setAttribute('aria-pressed', String(!panel.hidden));
      for (const tab of tabs) {
        const active = tab.dataset.akTab === name;
        tab.classList.toggle('active', active);
        tab.setAttribute('aria-pressed', String(active));
      }
    }

    function rememberActivity() {
      const id = fields.activity.value;
      if (!id || id === none) return;
      const changes = {};
      if (activityDuration.value !== '') changes.duration = activityDuration.valueAsNumber;
      const pool = activityPool.value.trim();
      if (pool) {
        changes.pool = pool.replace(/^Id_/i, '').toLowerCase();
        changes.units = activityUnits.valueAsNumber || 1;
      }
      if (Object.keys(changes).length) configuration.activity[id] = changes;
      else delete configuration.activity[id];
      clearResults();
    }

    function rememberWeight() {
      const id = fields.route.value;
      if (!id || id === none) return;
      if (routeWeight.value === '') delete configuration.weights[id];
      else configuration.weights[id] = routeWeight.valueAsNumber;
      clearResults();
    }

    function setRunning(active) {
      form.setAttribute('aria-busy', String(active));
      run.disabled = active;
      run.classList.toggle('loading', active);
      stop.hidden = !active;
      progress.hidden = !active;
      for (const input of form.querySelectorAll('input:not([type="hidden"])')) {
        if (active) {
          if (!input.disabled) input.dataset.akSimLocked = '1';
          input.disabled = true;
        } else if (input.dataset.akSimLocked) {
          input.disabled = false;
          delete input.dataset.akSimLocked;
        }
      }
      for (const dropdown of form.querySelectorAll('[data-ak-sim-select]')) {
        dropdown.inert = active;
        dropdown.classList.toggle('disabled', active);
      }
    }

    function stopWorker(message = '') {
      if (!worker) return;
      worker.terminate();
      worker = null;
      setRunning(false);
      showMessage(message);
    }

    function tag(name, className, text) {
      const element = document.createElement(name);
      if (className) element.className = className;
      if (text !== undefined) element.textContent = text;
      return element;
    }

    function cost(value, currency) {
      if (/^[A-Z]{3}$/.test(currency || '')) {
        try { return new Intl.NumberFormat('id-ID', {style: 'currency', currency, maximumFractionDigits: 2}).format(value); }
        catch (_) { /* Raw amount fallback for an unknown currency. */ }
      }
      return format(value);
    }

    function summary(parent, result) {
      parent.append(tag('h4', 'ui small header', result.name));
      const table = tag('table', 'ui very basic compact definition table');
      const body = tag('tbody');
      const stats = [
        ['Selesai', format(result.completed) + ' / ' + format(result.cases)],
        ['Belum selesai', format(result.cases - result.completed)],
        ['Rata-rata waktu siklus', result.completed ? minutes(result.cycle / result.completed) : '—'],
        ['Total biaya', cost(result.cost, result.currency)],
      ];
      if (result.delivered) stats.push(['Pesan diterima', format(result.delivered)]);
      if (result.interrupted) stats.push(['Interupsi', format(result.interrupted)]);
      if (result.subprocesses) stats.push(['Subproses selesai', format(result.subprocesses)]);
      for (const [name, value] of stats) {
        const row = tag('tr');
        const label = tag('th', '', name);
        label.scope = 'row';
        row.append(label, tag('td', '', value));
        body.append(row);
      }
      table.append(body);
      parent.append(table);
      if (result.notes.length) {
        const box = tag('div', 'ui tiny warning message');
        const list = tag('ul', 'list');
        for (const note of result.notes) list.append(tag('li', '', note));
        box.append(list);
        parent.append(box);
      }
    }

    function showStep(move = 0) {
      const trace = latest?.[0]?.trace || [];
      if (!trace.length) return;
      traceIndex = Math.max(0, Math.min(trace.length - 1, traceIndex + move));
      const step = trace[traceIndex];
      traceLabel.textContent = (traceIndex + 1) + '/' + trace.length + ' · ' + step.name + ' · ' + minutes(step.time);
      traceLabel.hidden = false;
      traceButtons.hidden = false;
      traceButtons.querySelector('[data-ak-sim-step="-1"]').disabled = traceIndex === 0;
      traceButtons.querySelector('[data-ak-sim-step="1"]').disabled = traceIndex === trace.length - 1;
      if (step.canvas === current.key) markSimulationNode(step.id, 'Langkah ' + (traceIndex + 1));
      else {
        markSimulationNode(null);
        traceLabel.textContent += ' · ' + (canvases.find(canvas => canvas.key === step.canvas)?.title || 'Subproses');
      }
    }

    function details(parent, result) {
      const sections = [
        ['Aktivitas', result.activities, row => [
          [format(row.visits), 'kunjungan'],
          [minutes(row.wait / row.visits), 'rata-rata tunggu'],
          [minutes(row.work / row.visits), 'rata-rata proses'],
          [cost(row.cost, result.currency), 'biaya'],
        ]],
        ['Cabang gateway', result.routes, row => [[format(row.visits), 'dilalui']]],
        ['Sumber daya', result.resources, row => [[minutes(row.work), 'waktu terpakai'], [cost(row.cost, result.currency), 'biaya']]],
      ];
      const accordion = tag('div', 'ui fluid accordion');
      for (const [label, rows, metrics] of sections) {
        if (!rows.length) continue;
        const title = tag('div', 'title');
        title.append(tag('i', 'dropdown icon'), document.createTextNode(label + ' (' + rows.length + ')'));
        const content = tag('div', 'content');
        const list = tag('div', 'ui relaxed divided list');
        for (const row of rows) {
          const item = tag('div', 'item');
          item.append(tag('div', 'header', row.name), tag('div', 'description', metrics(row).map(pair => pair.join(' ')).join(' · ')));
          list.append(item);
        }
        content.append(list);
        accordion.append(title, content);
      }
      parent.append(accordion);
      window.jQuery(accordion).accordion();
    }

    function display({result, comparison}) {
      clearResults();
      latest = [result, comparison].filter(Boolean);
      for (const entry of latest) {
        const block = tag('div', 'ui basic segment ak-sim-result');
        summary(block, entry);
        const slowest = [...entry.activities].filter(item => item.wait > 0)
          .sort((a, b) => b.wait / b.visits - a.wait / a.visits)[0];
        if (slowest) {
          const box = tag('div', 'ui tiny warning message');
          box.append(tag('div', 'header', 'Titik antrean tertinggi'), tag('p', '', slowest.name + ' · ' + minutes(slowest.wait / slowest.visits)));
          if (current.nodes.some(node => node.id === slowest.id)) {
            const locate = tag('button', 'ui mini basic button', 'Sorot di kanvas');
            locate.type = 'button';
            locate.addEventListener('click', () => markSimulationNode(slowest.id, minutes(slowest.wait / slowest.visits) + ' tunggu'));
            box.append(locate);
          }
          block.append(box);
        }
        details(block, entry);
        output.append(block);
      }
      resultPanel.hidden = false;
      traceIndex = 0;
      showStep();
    }

    function downloadCsv() {
      if (!latest) return;
      const rows = [['Skenario', 'Jenis', 'Nama', 'Kasus/kunjungan', 'Selesai', 'Waktu tunggu (menit)', 'Waktu proses/siklus (menit)', 'Biaya', 'Mata uang']];
      for (const item of latest) {
        const {name, currency} = item;
        rows.push([name, 'Ringkasan', item.name, item.cases, item.completed, '', item.completed ? item.cycle / item.completed : '', item.cost, currency]);
        for (const row of item.activities) rows.push([name, 'Aktivitas', row.name, row.visits, '', row.wait, row.work, row.cost, currency]);
        for (const row of item.routes) rows.push([name, 'Cabang', row.name, row.visits, '', '', '', '', currency]);
        for (const row of item.resources) rows.push([name, 'Sumber daya', row.name, row.visits, '', '', row.work, row.cost, currency]);
      }
      const cell = value => {
        let text = String(value ?? '');
        if (typeof value === 'string' && /^[\s\uFEFF]*[=+@-]|^[\t\r\n]/.test(text)) text = "'" + text;
        return '"' + text.replaceAll('"', '""') + '"';
      };
      const csv = '\uFEFF' + rows.map(row => row.map(cell).join(',')).join('\r\n');
      const url = URL.createObjectURL(new Blob([csv], {type: 'text/csv;charset=utf-8'}));
      const link = tag('a');
      link.href = url;
      link.download = 'hasil-simulasi-alur-kerja.csv';
      link.click();
      setTimeout(() => URL.revokeObjectURL(url), 1000);
    }

    form.addEventListener('submit', event => {
      event.preventDefault();
      if (worker) return;
      const scenario = selectedPreset();
      const comparison = presets.find(item => item.id === fields.comparison.value);
      const one = fields.mode.value === 'one';
      const options = {
        cases: one ? 1 : fields.cases.valueAsNumber, replications: one ? 1 : fields.replications.valueAsNumber,
        trace: one, interval: fields.interval.valueAsNumber,
        seed: fields.seed.valueAsNumber, duration: fields.duration.valueAsNumber, horizon: fields.horizon.valueAsNumber,
        capacity: fields.capacity.valueAsNumber, resources: fields.resources.checked, calendars: fields.calendars.checked,
        importedArrivals: fields.importedArrivals.checked, startId: fields.start.value === none ? '' : fields.start.value,
        activity: configuration.activity, weights: configuration.weights,
      };
      if (options.cases * options.replications * (comparison ? 2 : 1) > 20000) {
        showMessage('Jumlah kasus × replikasi, termasuk pembanding, maksimal 20.000.', 'negative');
        return;
      }
      clearResults();
      showMessage('Simulasi sedang berjalan.', 'info');
      setProgress(0);
      try {
        worker = new Worker(root.dataset.akWorker);
        setRunning(true);
        worker.addEventListener('message', ({data}) => {
          if (data.progress !== undefined) { setProgress(data.progress); return; }
          stopWorker();
          if (data.error) showMessage(data.error, 'negative');
          else {
            display(data);
            showMessage('Simulasi selesai.', 'positive');
          }
        });
        worker.addEventListener('error', () => {
          stopWorker();
          showMessage('Mesin simulasi browser gagal dimuat.', 'negative');
        });
        worker.postMessage({canvases, canvas: current.key, scenario, comparison, options});
      } catch (_) {
        stopWorker();
        showMessage('Browser tidak dapat menjalankan mesin simulasi.', 'negative');
      }
    });
    fields.importedArrivals.addEventListener('change', () => { fields.interval.disabled = fields.importedArrivals.checked; });
    for (const input of [activityDuration, activityPool, activityUnits]) input.addEventListener('change', rememberActivity);
    routeWeight.addEventListener('change', rememberWeight);
    panel.querySelector('[data-ak-sim-csv]').addEventListener('click', downloadCsv);
    for (const button of traceButtons.querySelectorAll('[data-ak-sim-step]')) {
      button.addEventListener('click', () => showStep(Number(button.dataset.akSimStep)));
    }
    stop.addEventListener('click', () => stopWorker('Simulasi dihentikan.'));
    for (const tab of tabs) tab.addEventListener('click', () => showTab(tab.dataset.akTab));
    trigger.addEventListener('click', () => showTab('simulation'));

    return {
      switchCanvas() {
        if (!initialized) return;
        stopWorker();
        loadCanvas();
      },
      destroy() {
        stopWorker();
        if (initialized && window.jQuery?.fn.dropdown) {
          window.jQuery(panel).find('[data-ak-sim-select]').dropdown('destroy');
        }
      },
    };
  };
})();
