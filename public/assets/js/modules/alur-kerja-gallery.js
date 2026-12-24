(() => {
  'use strict';

  window.mountWorkflowGallery = function ({root, canvases, current, open}) {
    const find = selector => root.querySelector(selector);
    const gallery = find('#ak-gallery');
    const workspace = find('.ak-workspace');
    const results = find('[data-ak-gallery-results]');
    const status = find('[data-ak-gallery-status]');
    const search = find('[data-ak-gallery-search]');
    const toggle = find('[data-ak-gallery-toggle]');
    const linkToggle = find('[data-ak-link-map]');
    const group = find('[data-ak-gallery-group]');
    const sort = find('[data-ak-gallery-sort]');
    const byKey = new Map(canvases.map(canvas => [canvas.key, canvas]));
    const collator = new Intl.Collator('id', {numeric: true, sensitivity: 'base'});
    const svgNS = 'http://www.w3.org/2000/svg';
    let shown = false;
    let observer;

    function node(tag, className, text) {
      const element = document.createElement(tag);
      if (className) element.className = className;
      if (text != null) element.textContent = text;
      return element;
    }

    function catalog(canvas, depth) {
      const level = /^L(\d+)(?=\s|\||$)/i.exec(canvas.title)?.[1];
      if (level !== undefined) return {label: 'Level ' + level, badge: 'L' + level, order: +level};
      if (/^REL[- ]/.test(canvas.title)) return {label: 'Peta Relasi', badge: 'REL', order: 100};
      if (/^(?:CFM-|TANPA KODE|\d+(?:\.\d+){4}(?:\s|$))/.test(canvas.title)) {
        return {label: 'CFM · Subkegiatan', badge: 'CFM', order: 101};
      }
      if (/^SR-/.test(canvas.title)) return {label: 'Subrutin', badge: 'SR', order: 102};
      return depth === undefined
        ? {label: 'Jaringan Tanpa Akar', badge: '', order: Infinity}
        : {label: 'Jarak Jaringan ' + depth, badge: 'N' + depth, order: 1000 + depth};
    }

    function connections() {
      const incoming = new Map();
      const outgoing = new Map();
      for (const canvas of canvases) {
        const links = canvas.nodes.filter(item => byKey.has(item.targetCanvas))
          .map(item => ({from: canvas.key, to: item.targetCanvas, name: item.name}));
        outgoing.set(canvas.key, links);
        for (const link of links) {
          if (!incoming.has(link.to)) incoming.set(link.to, []);
          incoming.get(link.to).push(link);
        }
      }
      const distance = new Map();
      const pending = canvases.filter(canvas => !incoming.has(canvas.key)).map(canvas => canvas.key);
      for (const key of pending) distance.set(key, 0);
      for (let index = 0; index < pending.length; index++) {
        const from = pending[index];
        for (const {to} of outgoing.get(from)) {
          if (distance.has(to)) continue;
          distance.set(to, distance.get(from) + 1);
          pending.push(to);
        }
      }
      return {incoming, outgoing, distance};
    }

    function drawPreview(svg, canvas) {
      const bands = canvas.bands.filter(item => item.visible);
      const items = [...bands, ...canvas.nodes];
      if (!items.length) return;
      const left = Math.min(...items.map(item => item.box[0]));
      const top = Math.min(...items.map(item => item.box[1]));
      const right = Math.max(...items.map(({box}) => box[0] + box[2]));
      const bottom = Math.max(...items.map(({box}) => box[1] + box[3]));
      const pad = Math.max(right - left, bottom - top) * .07 + 1;
      svg.setAttribute('viewBox', [left - pad, top - pad, right - left + pad * 2, bottom - top + pad * 2].join(' '));
      function shape(tag, attrs) {
        const element = document.createElementNS(svgNS, tag);
        for (const [name, value] of Object.entries(attrs)) element.setAttribute(name, value);
        svg.append(element);
      }
      for (const {box: [x, y, width, height]} of bands) {
        shape('rect', {x, y, width, height, fill: '#edf4fb', stroke: '#8ca8c2', 'vector-effect': 'non-scaling-stroke'});
      }
      for (const edge of canvas.edges) {
        if (edge.points.length < 2) continue;
        shape('polyline', {points: edge.points.map(point => point.join(',')).join(' '),
          fill: 'none', stroke: '#6f889f', 'vector-effect': 'non-scaling-stroke'});
      }
      for (const item of canvas.nodes) {
        const [x, y, width, height] = item.box;
        const appearance = {fill: item.kind === 'group' ? 'none' : item.fill || '#acd2e8',
          stroke: item.stroke || '#5483a7', 'vector-effect': 'non-scaling-stroke'};
        if (['start', 'end', 'event'].includes(item.kind)) {
          shape('ellipse', {cx: x + width / 2, cy: y + height / 2, rx: width / 2, ry: height / 2, ...appearance});
        } else if (['exclusive', 'inclusive', 'parallel'].includes(item.kind)) {
          shape('polygon', {points: [[x + width / 2, y], [x + width, y + height / 2],
            [x + width / 2, y + height], [x, y + height / 2]].map(point => point.join(',')).join(' '), ...appearance});
        } else {
          shape('rect', {x, y, width, height, rx: Math.min(6, height / 5), ...appearance});
        }
      }
    }

    function render() {
      if (!shown) return;
      observer?.disconnect();
      const graph = connections();
      const active = current();
      const categories = new Map(canvases.map(canvas => [canvas.key, catalog(canvas, graph.distance.get(canvas.key))]));
      const term = search.value.trim().toLocaleLowerCase('id');
      const matches = (canvas, note = '') => !term || [canvas.title, categories.get(canvas.key).label, note,
        ...canvas.bands.map(band => band.name)].some(value => value.toLocaleLowerCase('id').includes(term));
      const groupMode = group.querySelector('input').value;
      const order = sort.querySelector('input').value;
      const kind = canvas => canvas.sub ? 'Subproses tertanam'
        : (graph.incoming.get(canvas.key)?.length ?? 0) > 1 ? 'Subproses bersama' : 'Diagram';
      const sections = new Map();
      const categoryOrder = new Map();
      const add = (section, item) => {
        if (!sections.has(section)) sections.set(section, []);
        sections.get(section).push(item);
      };
      if (groupMode === 'links') {
        for (const [direction, links] of [['Masuk', graph.incoming.get(active.key)], ['Keluar', graph.outgoing.get(active.key)]]) {
          for (const link of links ?? []) {
            const canvas = byKey.get(direction === 'Masuk' ? link.from : link.to);
            if (matches(canvas, link.name)) add(direction, {canvas, note: link.name});
          }
        }
      } else {
        for (const canvas of canvases) {
          if (!matches(canvas)) continue;
          const category = categories.get(canvas.key);
          categoryOrder.set(category.label, category.order);
          const section = groupMode === 'file' ? root.querySelector('h1').textContent
            : groupMode === 'type' ? kind(canvas) : category.label;
          add(section, {canvas});
        }
      }
      const list = document.createDocumentFragment();
      observer = typeof IntersectionObserver === 'function' ? new IntersectionObserver(entries => {
        for (const entry of entries) {
          if (!entry.isIntersecting) continue;
          drawPreview(entry.target, byKey.get(entry.target.dataset.key));
          observer.unobserve(entry.target);
        }
      }, {root: results, rootMargin: '160px'}) : null;
      const headings = [...sections.keys()];
      if (groupMode === 'level') headings.sort((a, b) => (categoryOrder.get(a) - categoryOrder.get(b)) || collator.compare(a, b));
      let count = 0;
      for (const heading of headings) {
        const rows = sections.get(heading);
        count += rows.length;
        if (order !== 'file') rows.sort((a, b) => (order === 'type' ? collator.compare(kind(a.canvas), kind(b.canvas)) : 0)
          || collator.compare(a.canvas.title, b.canvas.title));
        const section = node('section', 'ak-gallery-group');
        section.append(node('h3', '', heading + ' · ' + rows.length));
        const cards = node('div', 'ak-gallery-cards');
        for (const {canvas, note} of rows) {
          const button = node('button', 'ak-gallery-card');
          button.type = 'button';
          button.dataset.akGalleryOpen = canvas.key;
          if (canvas.key === active.key) button.setAttribute('aria-current', 'true');
          const image = node('div', 'ak-gallery-thumbnail');
          const svg = document.createElementNS(svgNS, 'svg');
          svg.setAttribute('aria-hidden', 'true');
          svg.dataset.key = canvas.key;
          image.append(svg);
          const {badge} = categories.get(canvas.key);
          if (badge) image.append(node('span', 'ak-gallery-level', badge));
          if (observer) observer.observe(svg);
          else drawPreview(svg, canvas);
          button.append(image, node('strong', '', canvas.title),
            node('span', 'ak-gallery-caption', note || (graph.incoming.get(canvas.key)?.length ?? 0) + ' masuk · '
              + (graph.outgoing.get(canvas.key)?.length ?? 0) + ' keluar'));
          cards.append(button);
        }
        section.append(cards);
        list.append(section);
      }
      if (!count) list.append(node('p', 'ak-gallery-empty', term ? 'Tidak ada diagram yang cocok.' : 'Diagram ini belum memiliki tautan.'));
      results.replaceChildren(list);
      status.textContent = groupMode === 'links' ? active.title + ' · ' + count + ' tautan' : count + ' dari ' + canvases.length + ' diagram';
    }

    function show(value, mode) {
      shown = value;
      gallery.hidden = !value;
      workspace.hidden = value;
      if (mode) window.jQuery(group).dropdown('set selected', mode);
      const linkMode = group.querySelector('input').value === 'links';
      for (const [button, active] of [[toggle, value && !linkMode], [linkToggle, value && linkMode]]) {
        button.classList.toggle('active', active);
        button.setAttribute('aria-pressed', String(active));
      }
      if (value) render();
      else observer?.disconnect();
      const url = new URL(location.href);
      if (value) url.searchParams.set('view', 'grid');
      else url.searchParams.delete('view');
      history.replaceState(history.state, '', url);
    }

    const initialize = () => {
      const $ = window.jQuery;
      if (!root.isConnected) return;
      $(group).dropdown({onChange: () => {
        render();
        const linkMode = group.querySelector('input').value === 'links';
        for (const [button, active] of [[toggle, shown && !linkMode], [linkToggle, shown && linkMode]]) {
          button.classList.toggle('active', active);
          button.setAttribute('aria-pressed', String(active));
        }
      }});
      $(sort).dropdown({onChange: render});
      if (root.dataset.akView === 'grid') show(true);
    };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initialize, {once: true});
    else initialize();
    search.addEventListener('input', render);
    gallery.addEventListener('click', event => {
      const card = event.target.closest('[data-ak-gallery-open]');
      if (card) open(card.dataset.akGalleryOpen);
    });
    toggle.addEventListener('click', () => show(!(shown && group.querySelector('input').value !== 'links'), 'level'));
    linkToggle.addEventListener('click', () => show(!(shown && group.querySelector('input').value === 'links'), 'links'));
    const cleanup = new MutationObserver(() => {
      if (root.isConnected) return;
      observer?.disconnect();
      cleanup.disconnect();
    });
    cleanup.observe(root.parentNode, {childList: true});
    return {show, render};
  };
})();
