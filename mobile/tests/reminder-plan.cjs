// Pure logic test for phone reminder planning; needs no server, device or UI.
const fs = require('node:fs');
const vm = require('node:vm');
const assert = require('node:assert/strict');
const ts = require('typescript');

const source = ts.transpileModule(fs.readFileSync('src/reminderPlan.ts', 'utf8'), { compilerOptions: { module: ts.ModuleKind.CommonJS, target: ts.ScriptTarget.ES2022 } }).outputText;
const mod = { exports: {} };
vm.runInNewContext(source, { exports: mod.exports, Date, Number, Math });
const { planReminders, eventReminderTime, MAX_SCHEDULED } = mod.exports;

const now = new Date(2027, 5, 1, 12, 0, 0); // 1 June 2027, noon local time
const day = (offset, hour = 0) => new Date(2027, 5, 1 + offset, hour, 0, 0);
const iso = (d) => d.toISOString();
const titles = (plan) => Array.from(plan, (p) => p.title); // copy out of the vm realm so deepEqual compares like with like
const dateKey = (offset) => { const d = day(offset); return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`; };
const garden = (tasks, hour) => ({ user: { name: 'G', email: 'g@example.com', ...(hour === undefined ? {} : { reminder_hour: hour }) }, spaces: [{ plants: [{ name: 'Basil', tasks }] }] });
const task = (offsetHours, extra = {}) => ({ id: offsetHours, instruction: 'Check soil', due_at: iso(new Date(now.getTime() + offsetHours * 3600000)), completed_at: null, ...extra });
const event = (offsetDays, type = 'maintenance', title = 'Pinch tips') => ({ id: title, type, title, date: dateKey(offsetDays), advice: 'Pinch above a leaf pair.', plant_name: 'Basil', plant_id: 1 });

// eventReminderTime: local calendar day at the requested hour, 9 by default.
assert.equal(eventReminderTime('2027-06-03').getTime(), new Date(2027, 5, 3, 9, 0, 0).getTime());
assert.equal(eventReminderTime('2027-06-03', 18).getHours(), 18);

// Open future soil checks are planned; completed and past ones are not.
let plan = planReminders(garden([task(5), task(6, { completed_at: iso(now) }), task(-2)]), [], now);
assert.equal(plan.length, 1);
assert.equal(plan[0].title, 'Time to check Basil');
assert.equal(plan[0].body, 'Check soil');

// Maintenance and weather events fire at the preferred hour (default 9); watering events are not duplicated.
plan = planReminders(garden([]), [event(2), event(3, 'weather', 'Frost forecast'), event(1, 'watering', 'Check soil moisture')], now);
assert.deepEqual(titles(plan), ['Basil: Pinch tips', 'Basil: Frost forecast']);
assert.equal(plan[0].at.getHours(), 9);
plan = planReminders(garden([], 18), [event(2)], now);
assert.equal(plan[0].at.getHours(), 18, 'uses the user reminder hour');

// An event today whose reminder hour has already passed is not scheduled in the past.
assert.equal(planReminders(garden([]), [event(0)], now).length, 0, '9 am today is before noon');
assert.equal(planReminders(garden([], 18), [event(0)], now).length, 1, '6 pm today is still ahead');

// Everything is merged in time order.
plan = planReminders(garden([task(30)]), [event(1), event(5, 'weather', 'Heat')], now);
assert.deepEqual(titles(plan), ['Basil: Pinch tips', 'Time to check Basil', 'Basil: Heat']);

// The earliest reminders win when over the cap.
const many = Array.from({ length: 80 }, (_, i) => task(i + 1));
plan = planReminders(garden(many), [], now);
assert.equal(plan.length, MAX_SCHEDULED);
assert.equal(plan[0].at.getTime(), now.getTime() + 3600000);
assert.equal(plan[plan.length - 1].at.getTime(), now.getTime() + MAX_SCHEDULED * 3600000);
assert.ok(plan.every((p, i) => i === 0 || plan[i - 1].at <= p.at));

console.log('reminder planning tests passed');
