const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
let app;
vm.runInNewContext(fs.readFileSync('assets/app.js', 'utf8'), {
  Vue: {createApp(options) {app = options; return {mount() {}};}},
  window: {}, document: {addEventListener() {}},
});
const isSixHole = app.methods.isSixHole;
const title = 'ZIPLOCK BINDER - Kantong Zipper Transparan B5 9/26 Lubang A5 6 Lubang Pouch Penyimpanan';
assert.equal(isSixHole({item_name: title, model_name: 'B5 (9/26 Lubang)'}), false);
assert.equal(isSixHole({item_name: title, model_name: 'B5 (26 Lubang)'}), false);
assert.equal(isSixHole({item_name: title, model_name: 'A5 (20 Lubang)'}), false);
assert.equal(isSixHole({item_name: title, model_name: 'A5 (6 Lubang)'}), true);
assert.equal(isSixHole({model_name: 'A5 6 hole'}), true);
assert.equal(isSixHole({item_name: 'Refill A5 6 Lubang', model_name: '  '}), true);
assert.equal(isSixHole({item_name: 'Refill B5 26 Lubang'}), false);
assert.equal(isSixHole({}), false);
console.log('Six-hole indicator tests passed');
