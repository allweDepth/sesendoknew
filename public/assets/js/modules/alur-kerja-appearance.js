(() => {
  'use strict';

  const defaults = {
    fontFamily: 'Segoe UI', fontSize: 8, textAlign: 'center', verticalAlign: 'middle', textColor: '#192c42',
    bold: false, italic: false, underline: false, strike: false, lineSpacing: 1.1,
    fillMode: 'solid', gradientColor: '#ffffff', gradientAngle: 90, strokeWidth: 1.65, opacity: 100,
    cornerRadius: 7, listStyle: 'none', wrapText: true, autoContrast: false, shadow: 'none', arrowFill: 'auto',
    arrowOutline: 'auto', arrowColor: '#426387', outlineColor: '#426387', arrowOutlineWidth: 1.6,
    linePattern: 'auto', lineJumps: true, routing: 'imported', arrowEnds: 'auto', arrowPosition: 'auto', arrowSide: 'right',
    arrowFraction: 50, arrowShape: 'auto', arrowSize: 9, labelOffset: 12,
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
      const border = {stroke: ink, 'stroke-width': style.arrowOutlineWidth,
        ...(style.arrowOutline === 'dash' && {'stroke-dasharray': '2 1'}),
        ...(style.arrowOutline === 'dot' && {'stroke-dasharray': '1 2'})};
      if (type === 'circle' || type === 'hollow') {
        element('circle', {cx: 6, cy: 6, r: 4.5, fill: paint, ...border}, marker);
      } else {
        const paths = {
          diamond: 'M 1 6 L 6 1 L 11 6 L 6 11 Z',
          stealth: 'M 1 1 L 11 6 L 1 11 L 4 6 Z',
          hexagon: 'M 1 3 L 8 1 L 11 6 L 8 11 L 1 9 Z',
          square: 'M 1 1 H 11 V 11 H 1 Z',
        };
        const d = paths[type] || 'M 1 1 L 11 6 L 1 11' + (type === 'open' ? '' : ' Z');
        element('path', {d, fill: type === 'open' ? 'none' : paint, ...border}, marker);
      }
      attrs['marker-' + end] = 'url(#' + id + ')';
    }
    return attrs;
  }

  function hasTargetArrow(edge, style) {
    const association = ['Association', 'DataInputAssociation', 'DataOutputAssociation'].includes(edge.kind);
    const message = edge.kind === 'MessageFlow';
    const ends = style.arrowEnds === 'auto' ? (association
      ? {Both: 'both', To: 'end', From: 'start'}[edge.direction] || 'none'
      : message ? 'both' : 'end') : style.arrowEnds;
    return ends === 'end' || ends === 'both';
  }

  const sides = ['top', 'right', 'bottom', 'left'];
  const clamp = (value, min, max) => Math.min(max, Math.max(min, value));

  function sideAt(target, point) {
    const [x, y, width, height] = target.box;
    const distances = [Math.abs(point.y - y), Math.abs(point.x - x - width),
      Math.abs(point.y - y - height), Math.abs(point.x - x)];
    return sides[distances.indexOf(Math.min(...distances))];
  }

  function anchorAt(target, point) {
    const [x, y, width, height] = target.box;
    const side = sideAt(target, point);
    const fraction = side === 'top' || side === 'bottom'
      ? (point.x - x) / width : (point.y - y) / height;
    return {side, fraction: clamp(fraction, 0, 1)};
  }

  function distanceToBox(point, item) {
    const [x, y, width, height] = item.box;
    const dx = Math.max(x - point[0], 0, point[0] - (x + width));
    const dy = Math.max(y - point[1], 0, point[1] - (y + height));
    return Math.hypot(dx, dy);
  }

  function orientPoints(points, from, to) {
    if (points.length < 2 || !from?.box || !to?.box) return points;
    const first = points[0], last = points.at(-1);
    const forward = distanceToBox(first, from) + distanceToBox(last, to);
    const reverse = distanceToBox(last, from) + distanceToBox(first, to);
    return reverse + .01 < forward ? [...points].reverse() : points;
  }

  function pointOnSide(target, side, fraction) {
    const [x, y, width, height] = target.box;
    const position = clamp(fraction, 0, 1);
    const edge = {
      top: [x + width * position, y],
      right: [x + width, y + height * position],
      bottom: [x + width * position, y + height],
      left: [x, y + height * position],
    }[side];
    if (!['start', 'end', 'event', 'exclusive', 'parallel', 'inclusive'].includes(target.kind)) return edge;

    const center = [x + width / 2, y + height / 2];
    const delta = [edge[0] - center[0], edge[1] - center[1]];
    const inside = ratio => {
      const px = (center[0] + delta[0] * ratio - x) / width;
      const py = (center[1] + delta[1] * ratio - y) / height;
      if (['exclusive', 'parallel', 'inclusive'].includes(target.kind))
        return Math.abs(px - .5) * 2 + Math.abs(py - .5) * 2 <= 1;
      return ((px - .5) * 2) ** 2 + ((py - .5) * 2) ** 2 <= 1;
    };
    let low = 0, high = 1;
    for (let i = 0; i < 20; i++) {
      const middle = (low + high) / 2;
      if (inside(middle)) low = middle;
      else high = middle;
    }
    return [center[0] + delta[0] * low, center[1] + delta[1] * low];
  }

  function compact(points) {
    return points.filter((point, index) => index === 0 ||
      Math.abs(point[0] - points[index - 1][0]) + Math.abs(point[1] - points[index - 1][1]) > .01);
  }

  function perimeterParameter(point, rect) {
    const [left, top, right, bottom] = rect;
    const width = right - left, height = bottom - top;
    const epsilon = .01;
    if (Math.abs(point[1] - top) < epsilon) return point[0] - left;
    if (Math.abs(point[0] - right) < epsilon) return width + point[1] - top;
    if (Math.abs(point[1] - bottom) < epsilon) return width + height + right - point[0];
    return 2 * width + height + bottom - point[1];
  }

  function perimeterWalk(start, end, rect, clockwise) {
    const [left, top, right, bottom] = rect;
    const width = right - left, height = bottom - top, length = 2 * (width + height);
    const startAt = perimeterParameter(start, rect);
    let endAt = perimeterParameter(end, rect);
    if (clockwise) while (endAt <= startAt) endAt += length;
    else while (endAt >= startAt) endAt -= length;
    const corners = [
      [0, [left, top]], [width, [right, top]], [width + height, [right, bottom]],
      [2 * width + height, [left, bottom]], [length, [left, top]],
    ];
    const candidates = [];
    for (const [parameter, point] of corners) {
      for (const turn of [-length, 0, length, 2 * length]) {
        const at = parameter + turn;
        if (clockwise ? at > startAt + .01 && at < endAt - .01 : at < startAt - .01 && at > endAt + .01)
          candidates.push({at, point});
      }
    }
    candidates.sort((a, b) => clockwise ? a.at - b.at : b.at - a.at);
    return [start, ...candidates.map(item => item.point), end];
  }

  function attachArrow(points, target, style) {
    if (points.length < 2 || !target?.box) return points;
    const current = points.at(-1);
    const approach = anchorAt(target, {x: current[0], y: current[1]});
    const position = style.arrowPosition || 'auto';
    const side = position === 'custom' ? style.arrowSide : approach.side;
    let fraction = ['auto', 'edge'].includes(position) ? approach.fraction
      : position === 'custom' ? Number(style.arrowFraction) / 100 : .5;
    if (style.arrowPosition === 'corner') fraction = approach.fraction <= .5 ? 0 : 1;
    const tip = pointOnSide(target, side, fraction);

    const route = points.slice(0, -1);
    const [x, y, width, height] = target.box;
    const inside = point => point[0] >= x - .01 && point[0] <= x + width + .01
      && point[1] >= y - .01 && point[1] <= y + height + .01;
    while (route.length > 1 && inside(route.at(-1))) route.pop();
    const previous = route.at(-1);
    if (approach.side === side) {
      const distance = Math.hypot(previous[0] - current[0], previous[1] - current[1]);
      const clearance = Math.max(6, Math.min(12, distance / 2));
      const outside = {
        top: [tip[0], y - clearance],
        right: [x + width + clearance, tip[1]],
        bottom: [tip[0], y + height + clearance],
        left: [x - clearance, tip[1]],
      }[side];
      route.push(side === 'left' || side === 'right'
        ? [outside[0], previous[1]] : [previous[0], outside[1]], outside, tip);
      return compact(route);
    }

    const clearance = Math.max(2, Math.min(10, Math.hypot(previous[0] - current[0], previous[1] - current[1]) / 2));
    const outside = [x - clearance, y - clearance, x + width + clearance, y + height + clearance];
    const outsidePoint = (point, direction) => ({
      top: [point[0], outside[1]], right: [outside[2], point[1]],
      bottom: [point[0], outside[3]], left: [outside[0], point[1]],
    })[direction];
    const start = outsidePoint(current, approach.side);
    const end = outsidePoint(tip, side);
    const clockwise = perimeterWalk(start, end, outside, true);
    const counterclockwise = perimeterWalk(start, end, outside, false);
    const distance = path => path.slice(1).reduce((sum, point, index) =>
      sum + Math.hypot(point[0] - path[index][0], point[1] - path[index][1]), 0);
    const around = distance(clockwise) <= distance(counterclockwise) ? clockwise : counterclockwise;
    route.push(...around, tip);
    return compact(route);
  }

  function crossings(edges, routes) {
    const horizontalRows = new Map(), starts = new Map(), ends = new Map();
    const add = (map, key, value) => map.set(key, [...(map.get(key) || []), value]);
    for (const edge of edges) {
      const routing = defaultsFor(edge).routing;
      if (edge.kind === 'Dependency' || ['rounded', 'curved'].includes(routing)) continue;
      const points = routes.get(edge.id) || [];
      const route = routing === 'straight' && points.length > 1 ? [points[0], points.at(-1)] : points;
      route.slice(1).forEach((point, index) => {
        const previous = route[index];
        const segment = {edge, index, a: previous, b: point};
        if (Math.abs(previous[1] - point[1]) < .01 && Math.abs(previous[0] - point[0]) > 14) {
          add(horizontalRows, previous[1], segment);
        } else if (Math.abs(previous[0] - point[0]) < .01 && Math.abs(previous[1] - point[1]) > 14) {
          const low = Math.min(previous[1], point[1]) + 7;
          const high = Math.max(previous[1], point[1]) - 7;
          if (low <= high) {
            segment.low = low;
            segment.high = high;
            add(starts, low, segment);
            add(ends, high, segment);
          }
        }
      });
    }

    const effects = new Map(), active = new Map();
    const rows = [...new Set([...horizontalRows.keys(), ...starts.keys(), ...ends.keys()])].sort((a, b) => a - b);
    const effect = (id, kind, index, value) => {
      const entry = effects.get(id) || {jumps: {}, gaps: {}};
      const values = entry[kind][index] || (entry[kind][index] = []);
      if (!values.some(existing => Math.abs(existing - value) < .01)) values.push(value);
      effects.set(id, entry);
    };
    for (const y of rows) {
      for (const segment of starts.get(y) || []) {
        active.set(segment.a[0], [...(active.get(segment.a[0]) || []), segment]);
      }
      const columns = [...active.keys()].sort((a, b) => a - b);
      for (const horizontal of horizontalRows.get(y) || []) {
        const low = Math.min(horizontal.a[0], horizontal.b[0]) + 7;
        const high = Math.max(horizontal.a[0], horizontal.b[0]) - 7;
        let first = 0, last = columns.length;
        while (first < last) {
          const middle = (first + last) >> 1;
          if (columns[middle] < low) first = middle + 1;
          else last = middle;
        }
        for (let index = first; index < columns.length && columns[index] <= high; index++) {
          const x = columns[index];
          for (const vertical of active.get(x)) {
            if (vertical.edge.id === horizontal.edge.id) continue;
            if (defaultsFor(horizontal.edge).lineJumps === false) continue;
            effect(horizontal.edge.id, 'jumps', horizontal.index, x);
            effect(vertical.edge.id, 'gaps', vertical.index, y);
          }
        }
      }
      for (const segment of ends.get(y) || []) {
        const remaining = (active.get(segment.a[0]) || []).filter(item => item !== segment);
        if (remaining.length) active.set(segment.a[0], remaining);
        else active.delete(segment.a[0]);
      }
    }
    return effects;
  }

  function pathWithCrossings(points, routing, effect) {
    if (routing === 'straight' && points.length > 1) points = [points[0], points.at(-1)];
    if (!effect || ['rounded', 'curved'].includes(routing)) return path(points, routing);
    const jumps = effect.jumps || {}, gaps = effect.gaps || {};
    if (!Object.keys(jumps).length && !Object.keys(gaps).length) return path(points, routing);
    let result = 'M ' + points[0].join(' ');
    for (let index = 0; index < points.length - 1; index++) {
      const [x1, y1] = points[index], [x2, y2] = points[index + 1];
      if (Math.abs(y1 - y2) < .01) {
        const direction = x2 >= x1 ? 1 : -1;
        const positions = (jumps[index] || []).sort((a, b) => direction * (a - b));
        let cursor = x1;
        for (const x of positions) {
          const start = x - direction * 5, end = x + direction * 5;
          result += ' L ' + start + ' ' + y1 + ' Q ' + x + ' ' + (y1 - 5) + ' ' + end + ' ' + y1;
          cursor = end;
        }
        result += ' L ' + x2 + ' ' + y2;
      } else if (Math.abs(x1 - x2) < .01) {
        const direction = y2 >= y1 ? 1 : -1;
        const positions = (gaps[index] || []).sort((a, b) => direction * (a - b));
        for (const y of positions) {
          result += ' L ' + x1 + ' ' + (y - direction * 5) + ' M ' + x1 + ' ' + (y + direction * 5);
        }
        result += ' L ' + x2 + ' ' + y2;
      } else {
        result += ' L ' + x2 + ' ' + y2;
      }
    }
    return result;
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
      const anchorField = properties.querySelector('[data-ak-field="arrowAnchor"]');
      anchorField.hidden = style.arrowPosition !== 'custom';
      anchorField.querySelectorAll('input,select').forEach(input => {
        input.disabled = anchorField.hidden;
      });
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
        let points = [[20, 52], [65, 52], [65, 26], [220, 26]];
        if (hasTargetArrow(item, style))
          points = attachArrow(points, {box: [220, 14, 44, 24], kind: 'task'}, style);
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

  window.WorkflowAppearance = {
    mount, defaultsFor, typography, fontPixels, fill, stroke, shadow, path, arrows,
    hasTargetArrow, anchorAt, orientPoints, attachArrow, crossings, pathWithCrossings,
  };
})();
