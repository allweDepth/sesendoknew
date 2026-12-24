(() => {
  'use strict';

  const defaults = {
    fontFamily: 'Segoe UI', fontSize: 8, textAlign: 'center', verticalAlign: 'middle', textColor: '#192c42',
    bold: false, italic: false, underline: false, strike: false, lineSpacing: 1.1,
    fillMode: 'solid', gradientColor: '#ffffff', gradientAngle: 90, strokeWidth: 1.65, opacity: 100,
    cornerRadius: 7, listStyle: 'none', wrapText: true, autoContrast: false, shadow: 'none', arrowFill: 'auto',
    arrowOutline: 'auto', arrowColor: '#426387', outlineColor: '#426387', linePattern: 'auto', routing: 'imported', arrowEnds: 'auto', arrowShape: 'auto', arrowSize: 9, labelOffset: 12,
  };
  const patterns = {dash: '7 4', dot: '2 5', dashdot: '8 4 2 4'};
  const defaultsFor = item => ({
    ...defaults, strokeWidth: item.kind === 'end' ? 2.8 : item.box ? 1.65 : 1.6,
    cornerRadius: item.kind === 'annotation' ? 0 : 7, ...item.appearance,
  });
  const fontPixels = style => style.fontSize * 1.625;
  const contrast = color => {
    const channels = color && /^#[a-f0-9]{6}$/i.test(color) ? color.slice(1).match(/../g).map(hex => parseInt(hex, 16)) : [255, 255, 255];
    return channels[0] * .299 + channels[1] * .587 + channels[2] * .114 > 145 ? '#192c42' : '#ffffff';
  };
  const typography = style => ({
    'font-family': style.fontFamily + ', system-ui, sans-serif', 'font-size': fontPixels(style) + 'px', fill: style.autoContrast ? contrast(style.backgroundColor) : style.textColor,
    'font-weight': style.bold ? 700 : 400, 'font-style': style.italic ? 'italic' : 'normal',
    'text-decoration': [style.underline ? 'underline' : '', style.strike ? 'line-through' : ''].filter(Boolean).join(' ') || 'none',
  });

  function stroke(style, fallback, active, defaultPattern) {
    const pattern = style.linePattern === 'auto' ? defaultPattern : patterns[style.linePattern];
    return {
      stroke: active ? '#0075cf' : style.linePattern === 'none' ? 'none' : fallback,
      'stroke-width': active ? Math.max(style.strokeWidth + 1, 2.5) : style.strokeWidth,
      ...(pattern && { 'stroke-dasharray': pattern }),
    };
  }

  function fill(style, color, defs, serial, element) {
    if (style.fillMode === 'none') return 'none';
    if (style.fillMode !== 'gradient') return color;
    const id = 'ak-fill-gradient-' + serial;
    const gradient = element('linearGradient', {id, gradientTransform: 'rotate(' + style.gradientAngle + ' .5 .5)'}, defs);
    element('stop', {offset: 0, 'stop-color': color}, gradient);
    element('stop', {offset: 1, 'stop-color': style.gradientColor}, gradient);
    return 'url(#' + id + ')';
  }

  function shadow(style, defs, serial, element) {
    if (style.shadow === 'none') return '';
    const id = 'ak-shadow-' + serial;
    const filter = element('filter', {id, x: '-30%', y: '-40%', width: '160%', height: '180%'}, defs);
    const raised = style.shadow === 'raised';
    element('feDropShadow', {dx: 0, dy: raised ? 5 : 2, stdDeviation: raised ? 4 : 2, 'flood-opacity': raised ? .33 : .22}, filter);
    return 'url(#' + id + ')';
  }

  function path(points, routing) {
    const pair = p => p.join(' ');
    const first = points[0], last = points.at(-1);
    if (routing === 'straight') return 'M ' + pair(first) + ' L ' + pair(last);
    if (routing === 'curved') {
      const horizontal = points[1][1] === first[1];
      const mid = horizontal ? (first[0] + last[0]) / 2 : (first[1] + last[1]) / 2;
      return 'M ' + pair(first) + ' C ' + (horizontal
        ? [mid, first[1], mid, last[1], ...last] : [first[0], mid, last[0], mid, ...last]).join(' ');
    }
    if (routing !== 'rounded') return 'M ' + points.map(pair).join(' L ');
    const fitted = [first, ...points.slice(1).filter((point, i) => point[0] !== points[i][0] || point[1] !== points[i][1])];
    let result = 'M ' + pair(first);
    for (let index = 1; index < fitted.length - 1; index++) {
      const pivot = fitted[index];
      const toward = point => {
        const dx = point[0] - pivot[0], dy = point[1] - pivot[1];
        const ratio = Math.min(.5, 12 / Math.hypot(dx, dy));
        return [pivot[0] + dx * ratio, pivot[1] + dy * ratio];
      };
      result += ' L ' + pair(toward(fitted[index - 1])) + ' Q ' + pair(pivot) + ' ' + pair(toward(fitted[index + 1]));
    }
    return result + ' L ' + pair(last);
  }

  function arrows(edge, style, color, defs, serial, element) {
    const association = ['Association', 'DataInputAssociation', 'DataOutputAssociation'].includes(edge.kind);
    const message = edge.kind === 'MessageFlow';
    const ends = style.arrowEnds === 'auto' ? (association
      ? {Both: 'both', To: 'end', From: 'start'}[edge.direction] || 'none'
      : message ? 'both' : 'end') : style.arrowEnds;
    const attrs = {};
    for (const end of ['start', 'end']) {
      if (ends !== end && ends !== 'both') continue;
      const type = style.arrowShape === 'auto'
        ? (message ? (end === 'start' ? 'hollow' : 'open') : association ? 'open' : 'triangle') : style.arrowShape;
      const id = 'ak-arrow-' + serial + '-' + end;
      const size = style.arrowSize;
      const marker = element('marker', {id, viewBox: '0 0 12 12', markerWidth: size, markerHeight: size,
        orient: 'auto-start-reverse', refX: 11, refY: 6, markerUnits: 'userSpaceOnUse'}, defs);
      const ink = style.arrowOutline === 'none' ? 'none' : style.arrowOutline === 'auto' ? color : style.outlineColor;
      const paint = style.arrowFill === 'transparent' ? 'none' : style.arrowFill === 'solid' ? style.arrowColor
        : type === 'hollow' ? 'white' : color;
      const border = {stroke: ink, ...(style.arrowOutline === 'dash' && {'stroke-dasharray': '2 1'})};
      if (type === 'circle' || type === 'hollow') {
        element('circle', {cx: 6, cy: 6, r: 4.5, fill: paint, ...border}, marker);
      } else {
        const d = type === 'diamond' ? 'M 1 6 L 6 1 L 11 6 L 6 11 Z' : 'M 1 1 L 11 6 L 1 11' + (type === 'open' ? '' : ' Z');
        element('path', {d, fill: type === 'open' ? 'none' : paint, ...border}, marker);
      }
      attrs['marker-' + end] = 'url(#' + id + ')';
    }
    return attrs;
  }

  function mount(properties, current) {
    const inputs = [...properties.querySelectorAll('[data-ak-appearance]')];
    const preview = properties.querySelector('[data-ak-style-preview]');
    if (!preview) return null;
    const $ = window.jQuery;
    const choices = () => new FormData(properties);
    const read = input => input.type === 'checkbox' ? input.checked : input.type === 'number' ? input.valueAsNumber : input.value;
    function collect(item, values = choices()) {
      const base = defaultsFor(item);
      return Object.fromEntries(inputs.filter(input => !input.disabled && (values.has(input.name) || input.type === 'checkbox'))
        .map(input => [input.name, read(input)]).filter(([key, value]) => value !== base[key] && !(typeof value === 'number' && !Number.isFinite(value))));
    }
    function refresh() {
      const item = current();
      if (!item) return;
      const style = {...defaultsFor(item), ...collect(item)};
      properties.querySelector('[data-ak-gradient]').hidden = style.fillMode !== 'gradient';
      properties.querySelector('[data-ak-fill-colors]').hidden = style.fillMode === 'none';
      preview.replaceChildren();
      function add(tag, attrs, parent = preview) {
        const shape = document.createElementNS('http://www.w3.org/2000/svg', tag);
        for (const [key, value] of Object.entries(attrs)) shape.setAttribute(key, value);
        parent.append(shape);
        return shape;
      }
      const defs = add('defs', {});
      const color = properties.elements.stroke.value;
      style.backgroundColor = item.box && style.fillMode !== 'none' ? properties.elements.fill.value : '#ffffff';
      const group = add('g', {opacity: style.opacity / 100});
      if (item.box) {
        add('rect', {x: 40, y: 12, width: 160, height: 54, rx: style.cornerRadius,
          fill: fill(style, properties.elements.fill.value, defs, 'preview', add), ...stroke(style, color),
          filter: shadow(style, defs, 'preview', add) || 'none'}, group);
      } else {
        const points = [[20, 52], [65, 52], [65, 26], [220, 26]];
        add('path', {d: path(points, style.routing), fill: 'none', ...stroke(style, color),
          ...arrows(item, style, color, defs, 'preview', add)}, group);
      }
      add('text', {x: 120, y: item.box ? 40 : 54, 'text-anchor': 'middle', 'dominant-baseline': 'middle',
        ...typography(style), 'font-size': Math.min(fontPixels(style), 30) + 'px'}, group).textContent = 'Contoh teks';
    }
    for (const input of inputs.filter(input => input.tagName === 'SELECT')) $(input).dropdown({onChange: refresh});
    properties.addEventListener('input', refresh);
    properties.addEventListener('change', refresh);
    properties.addEventListener('click', event => {
      const preset = event.target.closest('[data-ak-style-preset]');
      if (!preset) return;
      properties.elements.fill.value = preset.dataset.akStylePreset;
      const borders = {'#ffffff':'#626d7a','#e5f1ff':'#3572b3','#dff4ed':'#177962','#fff2d6':'#9b6411','#fbe6eb':'#b44a62','#eee8fd':'#7251ab'};
      properties.elements.stroke.value = borders[preset.dataset.akStylePreset];
      $(properties.elements.fillMode.closest('.ui.dropdown')).dropdown('set selected', 'solid');
      refresh();
    });
    return {
      collect,
      show(item) {
        const style = defaultsFor(item);
        for (const input of inputs) {
          const value = style[input.name];
          if (input.type === 'checkbox') input.checked = value;
          else if (input.tagName === 'SELECT') {
            const dropdown = $(input.closest('.ui.dropdown'));
            if (!Array.from(input.options).some(option => option.value === value)) {
              input.add(new Option(value, value));
              dropdown.dropdown('refresh');
            }
            input.value = value;
            dropdown.dropdown('set selected', String(value));
          } else input.value = value;
        }
        refresh();
      },
    };
  }

  window.WorkflowAppearance = {mount, defaultsFor, typography, fontPixels, fill, stroke, shadow, path, arrows};
})();
