const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

let app;
vm.runInNewContext(fs.readFileSync('assets/app.js', 'utf8'), {
  Vue: { createApp(options) { app = options; return { mount() {} }; } },
  window: {},
  document: { addEventListener() {} },
});
const context = Object.assign({}, app.methods, {
  queueData: { items: [], spooler: [] },
});
Object.defineProperty(context, 'queueWidgetAppJobs', {
  get() { return app.computed.queueWidgetAppJobs.call(context); },
});
const job = { id: 42, status: 'submitted', printer: 'Epson', spooler_job_id: 7 };
context.queueData.items = [job];
context.queueData.spooler = [
  { printer: 'Epson', job_id: 7, print_job_id: 42 },
  { printer: 'Brother', job_id: 7 },
];
assert.equal(context.unmatchedSpoolerJobs().length, 1);
assert.equal(app.computed.queueWidgetCount.call(context), 2);
assert.equal(context.appJobSpooler(job), context.queueData.spooler[0]);

// A snapshot can have the spooler ID before the backend attaches print_job_id.
delete context.queueData.spooler[0].print_job_id;
job.status = 'cancel_requested';
assert.equal(context.unmatchedSpoolerJobs().length, 1);
assert.equal(context.appJobSpooler(job), context.queueData.spooler[0]);
assert.equal(context.unmatchedSpoolerJobs()[0].printer, 'Brother');

// Missing IDs must never cause unrelated jobs to be hidden or linked.
job.spooler_job_id = null;
assert.equal(context.unmatchedSpoolerJobs().length, 2);
assert.equal(context.appJobSpooler(job), null);
job.spooler_job_id = 7;
job.status = 'completed';
assert.equal(context.unmatchedSpoolerJobs().length, 2);
context.queueData = { items: [], spooler: [] };
assert.equal(app.computed.queueWidgetCount.call(context), 0);
console.log('Queue job display tests passed');
