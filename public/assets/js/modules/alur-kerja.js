(() => {
  const root = document.querySelector('[data-workflow-editor]');
  const inspectorSlot = document.querySelector('#mainContext > .sidebarkanan [data-workflow-inspector-slot]');
  if (!root || !inspectorSlot || root.dataset.ready) return;
  root.dataset.ready = '1';
  const get = selector => root.querySelector(selector);
  const svg = get('[data-ak-svg]');
  const viewport = svg.parentElement;
  const select = get('[data-ak-canvas]');
  const ui = window.mountWorkflowUi(root);
  const inspector = get('[data-ak-inspector]').content.firstElementChild.cloneNode(true);
  inspectorSlot.replaceChildren(inspector);
  inspectorSlot.hidden = false;
  const properties = inspector.querySelector('[data-ak-properties]');
  const form = get('#ak-save');
  const hint = get('[data-ak-hint]');
  const status = get('[data-ak-status]');
  const canvases = JSON.parse(get('[data-ak-data]').textContent);
  const ns = 'http://www.w3.org/2000/svg';
  const labels = {
    start: 'Mulai', end: 'Selesai', task: 'Aktivitas', user: 'Tugas Pengguna', service: 'Tugas Layanan',
    event: 'Event Antara', exclusive: 'Gateway Eksklusif', parallel: 'Gateway Paralel', inclusive: 'Gateway Inklusif',
    pool: 'Pool', lane: 'Lajur', group: 'Grup', annotation: 'Anotasi', artifact: 'Artefak',
    subprocess: 'Subproses', Transition: 'Alur Urutan', MessageFlow: 'Alur Pesan', Association: 'Asosiasi',
  };
  const shapes = ['start', 'end', 'event', 'task', 'user', 'service', 'exclusive', 'parallel', 'inclusive'];
  const links = {connect: 'Transition', message: 'MessageFlow', association: 'Association'};
  const colors = {start: '#c8f0e7', end: '#fbd9df', event: '#e4f3ff', exclusive: '#fff0cc', parallel: '#fff0cc', inclusive: '#fff0cc'};
  const changes = {};
  const selected = new Set();
  let canvas = canvases.find(item => item.key === root.dataset.canvas) || canvases[0];
  let tool = 'select';
  let source = null;
  let simulationMark = null;
  let drag = null;
  let manualScale = 1;
  let drawingBounds;
  let renderedScale = 1;
  let snap = true;
  let gridVisible = false;
  let overlay;
  let previewFrame = 0;
  let pointer;
  let dirty = false;
  let sending = false;
  let clipboard;
  const clipboardKey = form ? 'alur-kerja-elements:' + form.elements._csrf.value : '';
  const paletteButtons = [...root.querySelectorAll('[data-ak-tool]')];
  select.value = canvas.key;
  const simulation = window.mountWorkflowSimulation?.({root, inspector, canvases, activeCanvas: () => canvas, markSimulationNode});

  function element(tag, attrs = {}, parent = svg) {
    const item = document.createElementNS(ns, tag);
    for (const [name, value] of Object.entries(attrs)) item.setAttribute(name, value);
    parent.append(item);
    return item;
  }

  function label(parent, value, x, y, length = 22, lines = 3) {
    if (!value) return;
    const chunks = [];
    for (const word of value.trim().split(/\s+/)) {
      if (chunks.length && (chunks.at(-1) + ' ' + word).length <= length) {
        chunks[chunks.length - 1] += ' ' + word;
      } else {
        const characters = [...word];
        for (let offset = 0; offset < characters.length; offset += length)
          chunks.push(characters.slice(offset, offset + length).join(''));
      }
    }
    const shown = chunks.slice(0, lines);
    if (chunks.length > lines) shown[lines - 1] += '…';
    const text = element('text', {x, y: y - 7 * (shown.length - 1), 'text-anchor': 'middle', 'dominant-baseline': 'middle'}, parent);
    shown.forEach((line, index) => {
      element('tspan', {x, dy: index ? 14 : 0}, text).textContent = line;
    });
  }

  function connector(from, to) {
    const [x, y, w, h] = from.box;
    const [tx, ty, tw, th] = to.box;
    const ax = x + w / 2, ay = y + h / 2, bx = tx + tw / 2, by = ty + th / 2;
    if (Math.abs(bx - ax) >= Math.abs(by - ay)) {
      const first = bx >= ax ? x + w : x;
      const last = bx >= ax ? tx : tx + tw;
      const mid = (first + last) / 2;
      return [[first, ay], [mid, ay], [mid, by], [last, by]];
    }
    const first = by >= ay ? y + h : y;
    const last = by >= ay ? ty : ty + th;
    const mid = (first + last) / 2;
    return [[ax, first], [ax, mid], [bx, mid], [bx, last]];
  }

  function group(item, interactive = true) {
    const attrs = interactive ? {'data-ak-node': item.id, role: 'button', tabindex: '0',
      'aria-label': item.name || labels[item.kind] || 'Elemen',
      'aria-pressed': String(selected.has(item.id))} : {};
    const result = element('g', attrs);
    if (interactive) element('title', {}, result).textContent = item.name || labels[item.kind] || 'Elemen';
    return result;
  }

  function render() {
    const nodes = new Map([...canvas.bands, ...canvas.nodes].map(item => [item.id, item]));
    svg.replaceChildren();
    const defs = element('defs');
    const grid = element('pattern', {id: 'ak-grid', width: 12, height: 12, patternUnits: 'userSpaceOnUse'}, defs);
    element('path', {d: 'M 12 0 H 0 V 12', fill: 'none', stroke: '#e9eff6'}, grid);
    const arrow = element('marker', {id: 'ak-arrow', markerWidth: 9, markerHeight: 8, refX: 8, refY: 4, orient: 'auto'}, defs);
    element('path', {d: 'M 0 0 L 8 4 L 0 8 Z', fill: '#395778'}, arrow);

    const visible = [...canvas.nodes, ...canvas.bands.filter(band => band.visible)];
    let left = Infinity, top = Infinity, right = -Infinity, bottom = -Infinity;
    for (const {box: [x, y, w, h]} of visible) {
      left = Math.min(left, x - 30);
      top = Math.min(top, y - 25);
      right = Math.max(right, x + w + 40);
      bottom = Math.max(bottom, y + h + 45);
    }
    for (const edge of canvas.edges) {
      for (const [x, y] of edge.points) {
        left = Math.min(left, x - 20);
        top = Math.min(top, y - 20);
        right = Math.max(right, x + 20);
        bottom = Math.max(bottom, y + 20);
      }
    }
    if (!Number.isFinite(left)) [left, top, right, bottom] = [0, 0, 740, 420];
    const width = right - left, height = bottom - top;
    drawingBounds = [left, top, width, height];

    const fitting = manualScale === null;
    viewport.classList.toggle('ak-fitted', fitting);
    const viewportWidth = viewport.clientWidth;
    const viewportHeight = viewport.clientHeight;
    const fitScale = Math.min(viewportWidth / width, viewportHeight / height, 1);
    const scale = renderedScale = manualScale ?? (fitScale || 1);
    const pixelWidth = Math.max(viewportWidth, Math.ceil(width * scale));
    const pixelHeight = Math.max(viewportHeight, Math.ceil(height * scale));
    const viewWidth = pixelWidth / scale, viewHeight = pixelHeight / scale;
    const viewLeft = fitting ? left - (viewWidth - width) / 2 : left;
    const viewTop = fitting ? top - (viewHeight - height) / 2 : top;

    get('[data-ak-scale]').textContent = Math.round(scale * 100) + '%';
    svg.setAttribute('viewBox', [viewLeft, viewTop, viewWidth, viewHeight].join(' '));
    svg.setAttribute('preserveAspectRatio', 'xMinYMin meet');
    svg.style.width = pixelWidth + 'px';
    svg.style.height = pixelHeight + 'px';
    element('rect', {x: viewLeft, y: viewTop, width: viewWidth, height: viewHeight,
      fill: gridVisible ? 'url(#ak-grid)' : '#ffffff', 'pointer-events': 'none'});

    for (const band of canvas.bands.filter(item => item.visible)) {
      const [x, y, w, h] = band.box;
      const g = group(band);
      element('rect', {x, y, width: w, height: h, fill: band.fill || (band.kind === 'pool' ? '#f4f9ff' : '#ffffff'),
        stroke: selected.has(band.id) ? '#0075cf' : band.stroke || '#9db4cd', 'stroke-width': selected.has(band.id) ? 2.5 : 1}, g);
      element('rect', {x, y, width: Math.min(w, 48), height: h, fill: band.kind === 'pool' ? '#dae8f4' : '#edf4fb',
        stroke: '#9db4cd'}, g);
      const text = element('g', {class: 'ak-band-label', transform: 'translate(' + (x + 24) + ' ' + (y + h / 2) + ') rotate(-90)'}, g);
      label(text, band.name, 0, 0, Math.max(6, Math.floor(h / 7)), 2);
    }

    for (const item of canvas.nodes.filter(node => node.kind === 'group')) drawNode(item);
    for (const edge of canvas.edges) {
      const from = nodes.get(edge.from), to = nodes.get(edge.to);
      const points = edge.points.length > 1 ? edge.points : from && to ? connector(from, to) : [];
      if (points.length < 2) continue;
      const g = group(edge);
      const coords = points.map(point => point.join(',')).join(' ');
      element('polyline', {points: coords, fill: 'none', stroke: 'transparent', 'stroke-width': 16}, g);
      const style = {points: coords, fill: 'none', stroke: selected.has(edge.id) ? '#0075cf' : edge.stroke || '#395778',
        'stroke-width': selected.has(edge.id) ? 3 : 1.6};
      if (edge.kind !== 'Association') style['marker-end'] = 'url(#ak-arrow)';
      if (edge.kind !== 'Transition') style['stroke-dasharray'] = edge.kind === 'Association' ? '2 5' : '7 4';
      element('polyline', style, g);
      const [x, y] = points[Math.floor(points.length / 2)];
      label(g, edge.name, x + 8, y - 12, 24, 2);
    }
    for (const node of canvas.nodes.filter(item => item.kind !== 'group')) drawNode(node);
    const marked = simulationMark && nodes.get(simulationMark.id);
    if (marked) {
      const [x, y, w, h] = marked.box;
      const pad = 4 / renderedScale;
      const badge = element('g', {'pointer-events': 'none', 'data-ak-sim-annotation': '1'});
      element('rect', {x: x - pad, y: y - pad, width: w + pad * 2, height: h + pad * 2, rx: 8,
        fill: 'none', stroke: '#d97706', 'stroke-width': 3, 'vector-effect': 'non-scaling-stroke'}, badge);
      const width = Math.max(48, simulationMark.text.length * 7) / renderedScale;
      const height = 20 / renderedScale;
      element('rect', {x: x + w / 2 - width / 2, y: y - height - pad, width, height, rx: height / 3, fill: '#fff2ce'}, badge);
      const text = element('text', {x: x + w / 2, y: y - pad - height / 2, 'dominant-baseline': 'middle',
        'text-anchor': 'middle', style: 'font-size:' + (12 / renderedScale) + 'px;fill:#71370b'}, badge);
      text.textContent = simulationMark.text;
    }
    if (!visible.length) label(svg, form ? 'Pilih elemen BPMN untuk mulai membuat diagram.' : 'Diagram kosong', left + width / 2, top + height / 2, 65, 2);
    overlay = element('g', {'pointer-events': 'none', 'aria-hidden': 'true', 'data-ak-overlay': '1'});
    get('[data-ak-count]').textContent = canvas.nodes.length + ' elemen · ' + canvas.edges.length + ' konektor';
  }

  function drawNode(item) {
    const [x, y, w, h] = item.box;
    const cx = x + w / 2, cy = y + h / 2;
    const g = group(item);
    const stroke = {fill: item.fill || colors[item.kind] || '#fff', stroke: selected.has(item.id) ? '#0075cf' : item.stroke || '#426387',
      'stroke-width': selected.has(item.id) ? 3 : item.kind === 'end' ? 2.8 : 1.65};
    if (['start', 'end', 'event'].includes(item.kind)) {
      element('ellipse', {cx, cy, rx: w / 2, ry: h / 2, ...stroke}, g);
      if (item.kind === 'event') element('ellipse', {cx, cy, rx: w * .39, ry: h * .39, fill: 'none', stroke: stroke.stroke}, g);
      label(g, item.name, cx, y + h + 16);
    } else if (['exclusive', 'parallel', 'inclusive'].includes(item.kind)) {
      element('polygon', {points: [[cx, y], [x + w, cy], [cx, y + h], [x, cy]].map(p => p.join(',')).join(' '), ...stroke}, g);
      label(g, item.kind === 'parallel' ? '+' : item.kind === 'inclusive' ? '○' : '×', cx, cy);
      label(g, item.name, cx, y + h + 15);
    } else {
      if (item.kind === 'group') Object.assign(stroke, {fill: 'none', 'stroke-dasharray': '5 4'});
      element('rect', {x, y, width: w, height: h, rx: item.kind === 'annotation' ? 0 : 7, ...stroke}, g);
      const badge = {user: '♙', service: '⚙', subprocess: '⊞'}[item.kind];
      if (badge) label(g, badge, x + 12, y + 12);
      label(g, item.name, cx, item.kind === 'group' ? y + 12 : cy, Math.max(5, Math.floor((w - 16) / 7)), 3);
    }
  }

  function markSimulationNode(id, text) {
    const node = canvas.nodes.find(item => item.id === id);
    simulationMark = node ? {id, text} : null;
    render();
    if (!node) return;
    const [x, y, w, h] = node.box;
    const view = svg.viewBox.baseVal;
    viewport.scrollTo((x + w / 2 - view.x) * renderedScale - viewport.clientWidth / 2,
      (y + h / 2 - view.y) * renderedScale - viewport.clientHeight / 2);
  }

  function current() {
    if (selected.size !== 1) return null;
    const [id] = selected;
    return [...canvas.nodes, ...canvas.edges, ...canvas.bands].find(item => item.id === id);
  }

  function showProperties() {
    const item = current();
    properties.hidden = !item;
    inspector.querySelector('[data-ak-no-selection]').hidden = !!item;
    if (!item) return;
    inspector.querySelector('[data-ak-kind]').textContent = labels[item.kind] || 'Elemen';
    properties.elements.name.value = item.name || '';
    properties.elements.docs.value = item.docs || '';
    properties.elements.condition.value = item.condition || '';
    for (const field of ['docs', 'condition', 'box', 'fill', 'stroke']) {
      const container = inspector.querySelector('[data-ak-field="' + field + '"]');
      if (!container) continue;
      const available = ({
        docs: Object.hasOwn(item, 'docs'), condition: item.kind === 'Transition', box: canvas.nodes.includes(item),
        fill: !!item.box && item.kind !== 'group', stroke: true,
      })[field];
      container.hidden = !available;
      container.querySelectorAll('input,textarea').forEach(input => { input.disabled = !available; });
    }
    if (form) {
      properties.elements.fill.value = item.fill || colors[item.kind] || '#ffffff';
      properties.elements.stroke.value = item.stroke || '#426387';
      if (item.box) {
        [properties.elements.x.value, properties.elements.y.value, properties.elements.width.value, properties.elements.height.value] = item.box;
      }
    }
    const deletion = inspector.querySelector('[data-ak-delete]');
    if (deletion) deletion.hidden = canvas.bands.includes(item);
  }

  function notice(message, error = false) {
    status.textContent = message;
    status.hidden = false;
    status.classList.toggle('negative', error);
    status.classList.toggle('positive', !error);
  }

  function setTool(next) {
    tool = next;
    source = null;
    overlay?.replaceChildren();
    for (const button of paletteButtons) button.setAttribute('aria-pressed', String(button.dataset.akTool === next));
    svg.classList.toggle('ak-place', next !== 'select');
    hint.textContent = links[next] ? 'Pilih aktivitas sumber, lalu tujuan.'
      : next === 'select' ? (form ? 'Geser elemen untuk memindahkan. Shift + klik untuk memilih beberapa elemen.' : 'Pilih elemen untuk melihat propertinya.')
      : 'Klik pada kanvas untuk menempatkan ' + labels[next].toLowerCase() + '.';
  }

  function record(operation) {
    const [diagram, view] = canvas.key.split(':');
    changes[diagram] ??= {};
    changes[diagram][view] ??= [];
    changes[diagram][view].push(operation);
    dirty = true;
  }

  function position(event) {
    return new DOMPoint(event.clientX, event.clientY).matrixTransform(svg.getScreenCTM().inverse());
  }

  function shapeSize(kind) {
    if (['start', 'end', 'event'].includes(kind)) return [36, 36];
    if (['parallel', 'exclusive', 'inclusive'].includes(kind)) return [50, 50];
    return [140, 64];
  }

  function snapped(box, candidates, disabled) {
    const bounded = value => Math.min(99000, Math.max(-99000, value));
    const [x, y, w, h] = box;
    if (!snap || disabled) return {box: [bounded(x), bounded(y), w, h], guides: []};
    const scale = Math.max(renderedScale, .15);
    const tolerance = 7 / scale;
    const center = [x + w / 2, y + h / 2];
    const origins = [x, y], sizes = [w, h];
    const best = [null, null];
    const anchors = axis => [center[axis], origins[axis], origins[axis] + sizes[axis]];
    for (const {box: target} of candidates) {
      for (const axis of [0, 1]) {
        const other = 1 - axis;
        const gap = Math.max(0, Math.max(origins[other], target[other]) - Math.min(origins[other] + sizes[other], target[other] + target[other + 2]));
        if (gap > 520 / scale) continue;
        const points = [target[axis] + target[axis + 2] / 2, target[axis], target[axis] + target[axis + 2]];
        anchors(axis).forEach((anchor, index) => points.forEach((value, targetIndex) => {
          const delta = value - anchor;
          if (Math.abs(delta) > tolerance) return;
          const previous = best[axis], rank = Number(index !== targetIndex);
          if (previous && (Math.abs(previous.delta) < Math.abs(delta) ||
            (Math.abs(previous.delta) === Math.abs(delta) && (previous.rank < rank || (previous.rank === rank && previous.gap <= gap))))) return;
          best[axis] = {delta, value, rank, gap, target};
        }));
      }
    }
    const placed = origins.map((value, axis) => bounded(best[axis] ? value + best[axis].delta
      : Math.round(center[axis] / 12) * 12 - sizes[axis] / 2));
    const guides = [];
    best.forEach((hit, axis) => {
      if (!hit || placed[axis] !== origins[axis] + hit.delta) return;
      const other = 1 - axis, tail = 9 / scale;
      const low = Math.min(placed[other], hit.target[other]) - tail;
      const high = Math.max(placed[other] + sizes[other], hit.target[other] + hit.target[other + 2]) + tail;
      guides.push(axis === 0 ? [hit.value, low, hit.value, high] : [low, hit.value, high, hit.value]);
    });
    return {box: [...placed, w, h], guides};
  }

  function placementPreview(event) {
    const point = position(event);
    const [w, h] = shapeSize(tool);
    return snapped([point.x - w / 2, point.y - h / 2, w, h], canvas.nodes, event.altKey || event.metaKey);
  }

  function ghost(box, kind) {
    const [x, y, w, h] = box;
    const cx = x + w / 2, cy = y + h / 2;
    const style = {fill: colors[kind] || '#cfebff', 'fill-opacity': '.65', stroke: '#1679b8',
      'stroke-width': '1.75', 'vector-effect': 'non-scaling-stroke', 'stroke-dasharray': '5 3'};
    if (['start', 'end', 'event'].includes(kind)) {
      element('ellipse', {...style, cx, cy, rx: w / 2, ry: h / 2}, overlay);
    } else if (['exclusive', 'parallel', 'inclusive'].includes(kind)) {
      const points = [[cx, y], [x + w, cy], [cx, y + h], [x, cy]].map(point => point.join(',')).join(' ');
      element('polygon', {...style, points}, overlay);
    } else {
      element('rect', {...style, x, y, width: w, height: h, rx: 7}, overlay);
    }
  }

  function showGuides(guides) {
    for (const [x1, y1, x2, y2] of guides) {
      element('line', {x1, y1, x2, y2, stroke: '#008e83', 'stroke-width': 1,
        'stroke-dasharray': '4 3', 'vector-effect': 'non-scaling-stroke'}, overlay);
    }
  }

  function preview() {
    previewFrame = 0;
    if (!overlay || !pointer) return;
    overlay.replaceChildren();
    if (drag) {
      const point = new DOMPoint(pointer.clientX, pointer.clientY).matrixTransform(drag.transform);
      const dx = point.x - drag.origin.x, dy = point.y - drag.origin.y;
      if (!drag.changed && Math.abs(dx) + Math.abs(dy) < 3 / Math.max(renderedScale, .15)) return;
      drag.changed = true;
      const [x, y, w, h] = drag.originals[0];
      const result = snapped([x + dx, y + dy, w, h], drag.candidates, pointer.altKey || pointer.metaKey);
      const offsetX = result.box[0] - x, offsetY = result.box[1] - y;
      drag.boxes = drag.originals.map(([left, top, width, height]) => [left + offsetX, top + offsetY, width, height]);
      drag.boxes.forEach((box, index) => ghost(box, drag.affected[index].kind));
      showGuides(result.guides);
    } else if (form && shapes.includes(tool)) {
      const result = placementPreview(pointer);
      ghost(result.box, tool);
      showGuides(result.guides);
    }
  }

  function contains(band, x, y) {
    const [left, top, width, height] = band.box;
    return x >= left && x <= left + width && y >= top && y <= top + height;
  }

  function poolFor(band) {
    let currentBand = band;
    const seen = new Set();
    while (currentBand?.kind === 'lane' && !seen.has(currentBand.id)) {
      seen.add(currentBand.id);
      currentBand = canvas.bands.find(candidate => candidate.id === currentBand.parent);
    }
    return currentBand?.kind === 'pool' ? currentBand : null;
  }

  function placement(x, y, owner = '') {
    const lane = [...canvas.bands].reverse().find(band => band.kind === 'lane' && contains(band, x, y)
      && (!owner || poolFor(band)?.owner === owner));
    const pool = lane ? poolFor(lane) : canvas.bands.find(band => band.kind === 'pool' && contains(band, x, y));
    return {owner: owner || pool?.owner || canvas.owners[0]?.id, lane: lane?.id || ''};
  }

  function uuid() {
    return '10000000-1000-4000-8000-100000000000'.replace(/[018]/g, char =>
      (Number(char) ^ (crypto.getRandomValues(new Uint8Array(1))[0] & 15 >> Number(char) / 4)).toString(16));
  }

  function addNode(kind, box, name = labels[kind], docs = '') {
    const target = placement(box[0] + box[2] / 2, box[1] + box[3] / 2);
    if (!target.owner) return null;
    const item = {id: uuid(), kind, box, name, docs, ...target};
    canvas.nodes.push(item);
    record({action: 'addNode', ...item});
    return item;
  }

  function addEdge(from, to, name = '', condition = '', kind = 'Transition') {
    if (!from?.box || !to?.box || from === to) return null;
    const participant = item => item.kind === 'pool' ? item.owner || item.id : item.owner;
    if (kind === 'Transition' && (!canvas.nodes.includes(from) || !canvas.nodes.includes(to) || !from.owner || from.owner !== to.owner)) return null;
    if (kind === 'MessageFlow' && (!participant(from) || !participant(to) || participant(from) === participant(to))) return null;
    if (canvas.sub && kind !== 'Transition') return null;
    const edge = {id: uuid(), from: from.id, to: to.id, name, condition, kind, points: connector(from, to)};
    canvas.edges.push(edge);
    record({action: 'addEdge', id: edge.id, from: edge.from, to: edge.to, name, condition, kind});
    return edge;
  }

  function drawEdges(ids) {
    const items = new Map([...canvas.bands, ...canvas.nodes].map(item => [item.id, item]));
    for (const edge of canvas.edges) {
      if (!ids.has(edge.from) && !ids.has(edge.to)) continue;
      if (items.has(edge.from) && items.has(edge.to)) edge.points = connector(items.get(edge.from), items.get(edge.to));
    }
  }

  function geometry(node) {
    const [x, y, w, h] = node.box;
    const operation = {action: 'geometry', id: node.id, box: node.box};
    if (node.owner && !node.boundary) {
      node.lane = placement(x + w / 2, y + h / 2, node.owner).lane;
      operation.lane = node.lane;
    }
    record(operation);
  }

  function activate(id, multiple = false) {
    if (links[tool]) {
      const node = [...canvas.nodes, ...canvas.bands].find(item => item.id === id);
      if (!node) return;
      if (!source) {
        source = node;
        selected.clear();
        selected.add(id);
        hint.textContent = 'Pilih aktivitas tujuan dalam proses yang sama.';
      } else {
        const edge = addEdge(source, node, '', '', links[tool]);
        if (!edge) {
          hint.textContent = tool === 'message' ? 'Pilih tujuan pada peserta yang berbeda.'
            : tool === 'connect' ? 'Pilih tujuan pada proses yang sama.' : 'Pilih tujuan yang berbeda pada diagram induk.';
          return;
        }
        selected.clear();
        selected.add(edge.id);
        setTool('select');
      }
    } else if (multiple) {
      if (selected.has(id)) selected.delete(id);
      else selected.add(id);
    } else {
      selected.clear();
      if (id) selected.add(id);
    }
    showProperties();
    render();
  }

  svg.addEventListener('pointerdown', event => {
    if (event.button !== 0 || sending) return;
    const id = event.target.closest('[data-ak-node]')?.dataset.akNode;
    if (form && shapes.includes(tool)) {
      const item = addNode(tool, placementPreview(event).box);
      setTool('select');
      if (item) activate(item.id);
      else notice('Diagram tidak memiliki proses untuk menambahkan aktivitas.', true);
      return;
    }
    if (!form || tool !== 'select' || event.shiftKey || !id) {
      activate(id, event.shiftKey && !!id);
      return;
    }
    if (!selected.has(id)) activate(id);
    const items = canvas.nodes.filter(item => selected.has(item.id) && !item.boundary);
    if (!items.length) return;
    const transform = svg.getScreenCTM().inverse();
    const origin = new DOMPoint(event.clientX, event.clientY).matrixTransform(transform);
    const attached = canvas.nodes.filter(item => items.some(parent => item.boundary === parent.id));
    const affected = [...items, ...attached];
    drag = {items, affected, originals: affected.map(item => item.box), origin, transform, changed: false,
      candidates: canvas.nodes.filter(item => !affected.includes(item))};
    svg.setPointerCapture(event.pointerId);
    svg.classList.add('ak-dragging');
  });

  svg.addEventListener('pointermove', event => {
    if (!drag && (!form || !shapes.includes(tool))) return;
    pointer = event;
    if (!previewFrame) previewFrame = requestAnimationFrame(preview);
  });
  svg.addEventListener('pointerleave', () => {
    if (!drag) {
      pointer = null;
      overlay?.replaceChildren();
    }
  });

  function finishDrag(event, cancelled) {
    if (!drag) return;
    if (previewFrame) cancelAnimationFrame(previewFrame);
    pointer = event;
    preview();
    if (!cancelled && drag.changed) {
      drag.affected.forEach((item, index) => { item.box = drag.boxes[index]; });
      drawEdges(new Set(drag.affected.map(item => item.id)));
      drag.items.forEach(geometry);
      render();
      showProperties();
    }
    pointer = null;
    overlay?.replaceChildren();
    drag = null;
    svg.classList.remove('ak-dragging');
  }
  svg.addEventListener('pointerup', event => finishDrag(event, false));
  svg.addEventListener('pointercancel', event => finishDrag(event, true));
  svg.addEventListener('keydown', event => {
    const item = event.target.closest('[data-ak-node]');
    if (item && ['Enter', ' '].includes(event.key)) {
      event.preventDefault();
      activate(item.dataset.akNode, event.shiftKey);
      [...svg.querySelectorAll('[data-ak-node]')].find(node => node.dataset.akNode === item.dataset.akNode)?.focus();
    }
  });

  function chooseCanvas() {
    const next = canvases.find(item => item.key === select.value);
    if (!next || next === canvas) return;
    canvas = next;
    selected.clear();
    simulationMark = null;
    setTool('select');
    manualScale = 1;
    render();
    showProperties();
    viewport.scrollTo(0, 0);
    const url = new URL(location.href);
    url.searchParams.set('diagram', canvas.key);
    history.replaceState(history.state, '', url);
    simulation?.switchCanvas();
  }

  const initializeDropdown = () => {
    if (!root.isConnected) return;
    const $ = window.jQuery;
    $(select).on('change.alurKerja', chooseCanvas);
    $('#ak-diagram', root).dropdown();
  };
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initializeDropdown, {once: true});
  else initializeDropdown();

  for (const button of root.querySelectorAll('[data-ak-zoom]')) button.addEventListener('click', () => {
    const type = button.dataset.akZoom;
    if (type === 'fit') {
      manualScale = null;
      render();
      viewport.scrollTo(0, 0);
      return;
    }
    const centerX = viewport.clientWidth / 2;
    const centerY = viewport.clientHeight / 2;
    const view = svg.viewBox.baseVal;
    const worldX = view.x + (viewport.scrollLeft + centerX) / renderedScale;
    const worldY = view.y + (viewport.scrollTop + centerY) / renderedScale;
    manualScale = Math.max(Math.min(.12, renderedScale), Math.min(3, renderedScale * (type === 'in' ? 1.25 : .8)));
    render();
    viewport.scrollTo((worldX - view.x) * renderedScale - centerX, (worldY - view.y) * renderedScale - centerY);
  });

  // The navigation drawer and window can change the canvas size independently.
  const resize = new ResizeObserver(() => {
    if (root.isConnected && !drag) render();
  });
  resize.observe(viewport);
  const unmount = new MutationObserver(() => {
    if (root.isConnected) return;
    resize.disconnect();
    unmount.disconnect();
    if (previewFrame) cancelAnimationFrame(previewFrame);
    simulation?.destroy();
    inspector.remove();
    if (!inspectorSlot.childElementCount) inspectorSlot.hidden = true;
  });
  unmount.observe(root.parentNode, {childList: true});

  get('[data-ak-grid]').addEventListener('click', event => {
    gridVisible = !gridVisible;
    event.currentTarget.setAttribute('aria-pressed', String(gridVisible));
    render();
  });
  get('[data-ak-snap]')?.addEventListener('click', event => {
    snap = !snap;
    event.currentTarget.setAttribute('aria-pressed', String(snap));
    event.currentTarget.classList.toggle('active', snap);
    overlay?.replaceChildren();
  });

  get('[data-ak-validate]').addEventListener('click', () => {
    const problems = [];
    for (const owner of canvas.owners) {
      const activities = canvas.nodes.filter(node => node.owner === owner.id);
      if (!activities.length) continue;
      const start = activities.filter(node => node.kind === 'start');
      const ends = activities.filter(node => node.kind === 'end');
      if (!start.length || !ends.length) {
        problems.push(owner.name + ' perlu event mulai dan selesai.');
        continue;
      }
      const queue = start.map(node => node.id), visited = new Set(queue);
      for (let i = 0; i < queue.length; i++) {
        for (const edge of canvas.edges) {
          if (edge.kind !== 'Transition' || edge.from !== queue[i] || visited.has(edge.to)) continue;
          visited.add(edge.to);
          queue.push(edge.to);
        }
        for (const node of activities) {
          if (node.boundary !== queue[i] || visited.has(node.id)) continue;
          visited.add(node.id);
          queue.push(node.id);
        }
      }
      const unreachable = activities.filter(node => !visited.has(node.id));
      if (unreachable.length) problems.push(owner.name + ' memiliki ' + unreachable.length + ' elemen yang tidak terjangkau dari awal.');
    }
    if (!canvas.nodes.some(node => node.owner)) problems.push('Diagram belum berisi aktivitas.');
    notice(problems.length ? problems.join(' ') : 'Pemeriksaan alur selesai. Semua aktivitas dapat dijangkau dari event mulai.', !!problems.length);
  });

  function download(blob, format) {
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = (canvas.title.replace(/[<>:"/\|?*]/g, '-').trim() || 'alur-kerja') + '.' + format;
    link.click();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
  }

  for (const button of root.querySelectorAll('[data-ak-vector]')) button.addEventListener('click', () => {
    const copy = svg.cloneNode(true);
    copy.querySelector('[data-ak-overlay]')?.remove();
    copy.querySelector('[data-ak-sim-annotation]')?.remove();
    const [, , width, height] = drawingBounds;
    copy.setAttribute('viewBox', drawingBounds.join(' '));
    const ratio = Math.min(1, 4096 / Math.max(width, height));
    copy.removeAttribute('style');
    copy.setAttribute('width', Math.ceil(width * ratio));
    copy.setAttribute('height', Math.ceil(height * ratio));
    const style = element('style', {}, copy);
    style.textContent = 'text{font:13px system-ui,sans-serif;fill:#192c42}.ak-band-label{font-weight:650}';
    const data = new Blob([new XMLSerializer().serializeToString(copy)], {type: 'image/svg+xml;charset=utf-8'});
    if (button.dataset.akVector === 'svg') {
      download(data, 'svg');
      return;
    }
    const image = new Image();
    const url = URL.createObjectURL(data);
    image.onload = () => {
      const output = document.createElement('canvas');
      output.width = image.naturalWidth;
      output.height = image.naturalHeight;
      output.getContext('2d').drawImage(image, 0, 0);
      output.toBlob(blob => {
        if (blob) download(blob, 'png');
        else notice('Ekspor PNG gagal.', true);
      });
      URL.revokeObjectURL(url);
    };
    image.onerror = () => { URL.revokeObjectURL(url); notice('Ekspor PNG gagal.', true); };
    image.src = url;
  });

  setTool('select');
  render();
  if (!form) {
    properties.addEventListener('submit', event => event.preventDefault());
    return;
  }

  let draggingTool = false;
  for (const button of paletteButtons) {
    const kind = button.dataset.akTool;
    button.addEventListener('click', () => setTool(kind));
    if (!shapes.includes(kind)) continue;
    button.draggable = true;
    button.addEventListener('dragstart', event => {
      if (sending) {
        event.preventDefault();
        return;
      }
      draggingTool = true;
      setTool(kind);
      event.dataTransfer.effectAllowed = 'copy';
      event.dataTransfer.setData('application/x-sesendok-bpmn-tool', kind);
    });
    button.addEventListener('dragend', () => {
      draggingTool = false;
      pointer = null;
      setTool('select');
    });
  }
  svg.addEventListener('dragover', event => {
    if (!draggingTool || !shapes.includes(tool)) return;
    event.preventDefault();
    event.dataTransfer.dropEffect = 'copy';
    pointer = event;
    if (!previewFrame) previewFrame = requestAnimationFrame(preview);
  });
  svg.addEventListener('dragleave', event => {
    if (event.relatedTarget instanceof Node && svg.contains(event.relatedTarget)) return;
    pointer = null;
    overlay?.replaceChildren();
  });
  svg.addEventListener('drop', event => {
    if (!draggingTool || !shapes.includes(tool)) return;
    event.preventDefault();
    const item = addNode(tool, placementPreview(event).box);
    draggingTool = false;
    setTool('select');
    if (item) activate(item.id);
    else notice('Diagram tidak memiliki proses untuk menambahkan aktivitas.', true);
  });
  properties.addEventListener('submit', event => {
    event.preventDefault();
    const item = current();
    if (!item || sending) return;
    const values = new FormData(properties);
    const name = values.get('name');
    const edit = {action: 'properties', id: item.id, name};
    let textChanged = name !== item.name;
    item.name = name;
    for (const field of ['docs', 'condition']) {
      if (!values.has(field) || item[field] === values.get(field)) continue;
      edit[field] = item[field] = values.get(field);
      textChanged = true;
    }
    if (textChanged) record(edit);
    const style = {action: 'style', id: item.id, box: item.box};
    if (values.has('fill') && values.get('fill') !== (item.fill || colors[item.kind] || '#ffffff')) style.fill = item.fill = values.get('fill');
    if (values.has('stroke') && values.get('stroke') !== (item.stroke || '#426387')) style.stroke = item.stroke = values.get('stroke');
    if (style.fill || style.stroke) record(style);
    if (values.has('width') && values.has('height')) {
      const box = ['x', 'y', 'width', 'height'].map(key => Number(values.get(key)));
      if (box[2] >= 12 && box[3] >= 12 && box.some((value, index) => value !== item.box[index])) {
        const dx = box[0] - item.box[0], dy = box[1] - item.box[1];
        item.box = box;
        const moved = new Set([item.id]);
        for (const child of canvas.nodes.filter(node => node.boundary === item.id)) {
          const [x, y, w, h] = child.box;
          child.box = [x + dx, y + dy, w, h];
          moved.add(child.id);
        }
        geometry(item);
        drawEdges(moved);
      }
    }
    render();
  });

  inspector.querySelector('[data-ak-delete]').addEventListener('click', async () => {
    const item = current();
    if (!item || sending) return;
    if (item.kind === 'subprocess' || canvas.nodes.some(node => node.boundary === item.id)) {
      notice('Subproses atau aktivitas dengan event batas tidak dapat dihapus dari kanvas ini.', true);
      return;
    }
    const confirmed = await DialogEngine.ask('Hapus elemen dan konektor terkait?', {
      title: 'Hapus Elemen', approveText: 'Hapus', icon: 'trash alternate outline',
    });
    if (!confirmed || !root.isConnected || sending) return;
    canvas.nodes = canvas.nodes.filter(node => node !== item);
    canvas.edges = canvas.edges.filter(edge => edge !== item && edge.from !== item.id && edge.to !== item.id);
    record({action: 'delete', id: item.id});
    selected.clear();
    showProperties();
    render();
  });

  get('[data-ak-lane]').addEventListener('click', () => {
    if (sending) return;
    const item = current();
    const pool = item ? poolFor(item) || canvas.bands.find(band => band.kind === 'pool' && band.owner === item.owner)
      : canvas.bands.find(band => band.kind === 'pool');
    if (!pool) {
      notice('Pilih pool pada diagram induk untuk menambah lajur.', true);
      return;
    }
    const lanes = canvas.bands.filter(band => band.kind === 'lane' && band.parent === pool.id);
    const [x, y, width, height] = pool.box;
    const bottom = lanes.reduce((last, lane) => Math.max(last, lane.box[1] - y + lane.box[3]), 0);
    const lane = {id: uuid(), name: 'Lajur ' + (lanes.length + 1), kind: 'lane', parent: pool.id, visible: true,
      box: [x + 50, y + bottom, Math.max(80, width - 50), 130]};
    pool.visible = true;
    if (bottom) pool.box = [x, y, width, Math.max(height, bottom + 130)];
    canvas.bands.push(lane);
    record({action: 'addLane', id: lane.id, name: lane.name, parent: pool.id});
    setTool('select');
    activate(lane.id);
  });

  function copy() {
    const nodes = canvas.nodes.filter(node => selected.has(node.id) && shapes.includes(node.kind) && !node.boundary);
    if (!nodes.length) {
      notice('Pilih aktivitas, event, atau gateway yang akan disalin.', true);
      return;
    }
    const ids = new Set(nodes.map(node => node.id));
    const edges = canvas.edges.filter(edge => edge.kind === 'Transition' && ids.has(edge.from) && ids.has(edge.to));
    clipboard = JSON.stringify({nodes, edges});
    try { sessionStorage.setItem(clipboardKey, clipboard); } catch (_) { /* Salinan tetap tersedia pada halaman ini. */ }
    notice(nodes.length + ' elemen disalin.');
  }

  function paste() {
    if (sending) return;
    let data;
    try { data = JSON.parse(clipboard || sessionStorage.getItem(clipboardKey) || 'null'); } catch (_) { data = null; }
    if (!data?.nodes?.length) {
      notice('Belum ada elemen yang disalin.', true);
      return;
    }
    const pasted = new Map();
    const offset = 25 + 12 * selected.size;
    selected.clear();
    for (const node of data.nodes) {
      const [x, y, w, h] = node.box;
      const result = addNode(node.kind, [Math.min(99000, x + offset), Math.min(99000, y + offset), w, h], node.name, node.docs);
      if (result) {
        pasted.set(node.id, result);
        selected.add(result.id);
      }
    }
    for (const edge of data.edges) addEdge(pasted.get(edge.from), pasted.get(edge.to), edge.name, edge.condition);
    setTool('select');
    render();
    showProperties();
    notice(pasted.size ? pasted.size + ' elemen ditempelkan.' : 'Diagram tidak memiliki proses untuk menerima elemen.', !pasted.size);
  }

  get('[data-ak-copy]').addEventListener('click', copy);
  get('[data-ak-paste]').addEventListener('click', paste);
  root.addEventListener('keydown', event => {
    if (event.key === 'Escape' && !event.target.closest('[role="dialog"]')) {
      setTool('select');
      selected.clear();
      showProperties();
      render();
      return;
    }
    if (!(event.ctrlKey || event.metaKey) || event.target.closest('input, textarea, select')) return;
    const action = {c: copy, v: paste}[event.key.toLowerCase()];
    if (action && root.isConnected) {
      event.preventDefault();
      action();
    }
  });
  form.addEventListener('input', () => { dirty = true; });
  window.addEventListener('beforeunload', event => {
    if (root.isConnected && dirty) {
      event.preventDefault();
      event.returnValue = '';
    }
  });
  for (const link of root.querySelectorAll('[data-ak-export]')) link.addEventListener('click', async event => {
    if (!dirty) return;
    event.preventDefault();
    const confirmed = await DialogEngine.ask('Ada perubahan di kanvas. Ekspor versi yang terakhir disimpan?', {
      title: 'Ekspor Alur Kerja', approveText: 'Ekspor', icon: 'download',
    });
    if (confirmed && root.isConnected) location.assign(link.href);
  });
  get('[data-ak-replace]').addEventListener('submit', async event => {
    event.preventDefault();
    const replaceForm = event.currentTarget;
    if (dirty) {
      ui.hide('ak-desktop');
      notice('Simpan perubahan kanvas sebelum mengganti berkas BPM.', true);
      return;
    }
    const confirmed = await DialogEngine.ask('Ganti diagram tersimpan dengan berkas BPM yang dipilih?', {
      title: 'Ganti Berkas BPM', approveText: 'Ganti', icon: 'file outline',
    });
    if (confirmed && root.isConnected) HTMLFormElement.prototype.submit.call(replaceForm);
  });

  form.addEventListener('submit', async event => {
    event.preventDefault();
    if (sending) return;
    const data = new FormData(form);
    data.set('changes', JSON.stringify(changes));
    data.set('canvas', canvas.key);
    sending = true;
    const button = get('button[form="ak-save"]');
    button.disabled = true;
    root.setAttribute('aria-busy', 'true');
    const locked = [...new Set([...root.querySelectorAll('input, textarea, select'), ...form.querySelectorAll('input, textarea'),
      ...inspector.querySelectorAll('input, textarea, select')])].filter(input => !input.disabled);
    locked.forEach(input => { input.disabled = true; });
    try {
      const response = await fetch(form.action, {method: 'POST', body: data,
        headers: {'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json'}});
      const result = await response.json().catch(() => null);
      if (!response.ok || !result?.success) throw new Error(result?.message || 'Alur kerja gagal disimpan. Periksa sesi dan coba kembali.');
      dirty = false;
      location.assign(result.url);
    } catch (error) {
      notice(error.message, true);
    } finally {
      sending = false;
      button.disabled = false;
      locked.forEach(input => { input.disabled = false; });
      root.removeAttribute('aria-busy');
    }
  });
})();
