const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '../public/assets/js/modules/alur-kerja-appearance.js'), 'utf8');
const context = {window: {}};
vm.runInNewContext(source, context);
const appearance = context.window.WorkflowAppearance;

const target = {kind: 'task', box: [100, 100, 100, 60]};
const points = [[0, 130], [100, 130]];
assert.equal(JSON.stringify(appearance.anchorAt(target, {x: 100, y: 130})), JSON.stringify({side: 'left', fraction: 0.5}));
const auto = appearance.attachArrow([[0, 130], [100, 130], [100, 120]], target, {arrowPosition: 'auto'});
assert.equal(JSON.stringify(auto.at(-1)), JSON.stringify([100, 120]));
assert.equal(JSON.stringify(auto.at(-2)), JSON.stringify([88, 120]));

const sourceNode = {kind: 'task', box: [0, 100, 100, 60]};
const reversed = [[100, 130], [0, 130]];
const oriented = appearance.orientPoints(reversed, sourceNode, target);
assert.equal(JSON.stringify(oriented), JSON.stringify(points));
const corner = appearance.attachArrow(oriented, target, {arrowPosition: 'corner'});
assert.equal(JSON.stringify(corner.at(-1)), JSON.stringify([100, 100]));
assert.equal(JSON.stringify(corner.at(-2)), JSON.stringify([88, 100]));

const custom = appearance.attachArrow(points, target, {
  arrowPosition: 'custom', arrowSide: 'top', arrowFraction: 50,
});
assert.equal(JSON.stringify(custom.at(-1)), JSON.stringify([150, 100]));
assert.ok(custom.length > points.length);

const diamond = appearance.attachArrow([[200, 50], [100, 50]], {
  kind: 'exclusive', box: [0, 0, 100, 100],
}, {arrowPosition: 'custom', arrowSide: 'top', arrowFraction: 0});
assert.ok(Math.abs(diamond.at(-1)[0] - 25) < 0.01);
assert.ok(Math.abs(diamond.at(-1)[1] - 25) < 0.01);

const horizontal = {id: 'horizontal', kind: 'Transition', appearance: {}};
const vertical = {id: 'vertical', kind: 'Transition', appearance: {}};
const routes = new Map([
  [horizontal.id, [[0, 20], [100, 20]]],
  [vertical.id, [[50, 0], [50, 50]]],
]);
const crossing = appearance.crossings([horizontal, vertical], routes);
assert.equal(JSON.stringify(crossing.get(horizontal.id).jumps[0]), JSON.stringify([50]));
assert.equal(JSON.stringify(crossing.get(vertical.id).gaps[0]), JSON.stringify([20]));
assert.match(appearance.pathWithCrossings(routes.get(horizontal.id), 'imported', crossing.get(horizontal.id)), /Q 50 15 55 20/);
assert.match(appearance.pathWithCrossings(routes.get(vertical.id), 'imported', crossing.get(vertical.id)), /M 50 25/);

horizontal.appearance.lineJumps = false;
assert.equal(appearance.crossings([horizontal, vertical], routes).size, 0);

const markerElements = [];
const add = (tag, attrs) => {
  const marker = {tag, attrs, children: []};
  markerElements.push(marker);
  return marker;
};
appearance.arrows({kind: 'Transition'}, {
  ...appearance.defaultsFor({kind: 'Transition'}),
  arrowEnds: 'end', arrowShape: 'hexagon',
}, '#123456', null, 'test', add);
assert.ok(markerElements.some(item => item.tag === 'path' && item.attrs.d.includes('L 8 1')));

console.log('Alur Kerja appearance passed: custom arrow anchors, crossing jumps and arrow shapes.');
