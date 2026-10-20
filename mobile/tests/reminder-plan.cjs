// Pure logic test for phone reminder planning and notification taps; needs no server, device or UI.
const assert = require('node:assert/strict');
const { loadTs } = require('./load-ts.cjs');

const { planReminders, eventReminderTime, MAX_SCHEDULED } = loadTs('src/reminderPlan.ts');
const { interpretResponse, DEFAULT_ACTION } = loadTs('src/notificationActions.ts');

const now = new Date(2027, 5, 1, 12, 0, 0); // 1 June 2027, noon local time
const day = (offset, hour = 0) => new Date(2027, 5, 1 + offset, hour, 0, 0);
const iso = (d) => d.toISOString();
const titles = (plan) => Array.from(plan, (p) => p.title); // copy out of the vm realm so deepEqual compares like with like
const plain = (value) => JSON.parse(JSON.stringify(value));
const dateKey = (offset) => { const d = day(offset); return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`; };
const garden = (tasks, hour) => ({ user: { name: 'G', email: 'g@example.com', ...(hour === undefined ? {} : { reminder_hour: hour }) }, spaces: [{ plants: [{ id: 7, name: 'Basil', tasks }] }] });
const task = (offsetHours, extra = {}) => ({ id: offsetHours, instruction: 'Check soil', due_at: iso(new Date(now.getTime() + offsetHours * 3600000)), completed_at: null, ...extra });
const event = (offsetDays, type = 'maintenance', title = 'Pinch tips') => ({ id: title.toLowerCase().replace(/ /g, '-'), type, title, date: dateKey(offsetDays), key_date: dateKey(offsetDays), advice: 'Pinch above a leaf pair.', plant_name: 'Basil', plant_id: 7 });

// eventReminderTime: local calendar day at the requested hour, 9 by default.
assert.equal(eventReminderTime('2027-06-03').getTime(), new Date(2027, 5, 3, 9, 0, 0).getTime());
assert.equal(eventReminderTime('2027-06-03', 18).getHours(), 18);

// Open future soil checks are planned; completed and past ones are not.
let plan = planReminders(garden([task(5), task(6, { completed_at: iso(now) }), task(-2)]), [], now);
assert.equal(plan.length, 1);
assert.equal(plan[0].title, 'Time to check Basil');
assert.equal(plan[0].body, 'Check soil');

// Soil-check reminders carry the data and category that give them a Checked button.
assert.equal(plan[0].category, 'care-task');
assert.deepEqual(plain(plan[0].data), { kind: 'task', task_id: 5, plant_id: 7 });

// Maintenance and weather events fire at the preferred hour (default 9); watering events are not duplicated.
plan = planReminders(garden([]), [event(2), event(3, 'weather', 'Frost forecast'), event(1, 'watering', 'Check soil moisture')], now);
assert.deepEqual(titles(plan), ['Basil: Pinch tips', 'Basil: Frost forecast']);
assert.equal(plan[0].at.getHours(), 9);
assert.equal(plan[0].category, 'care-event');
assert.deepEqual(plain(plan[0].data), { kind: 'event', plant_id: 7, event_id: 'pinch-tips', key_date: dateKey(2) });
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

// A yearly task of a tree stays on the list all month with a moving display date, but is reminded once, on the day its month began.
const yearly = { ...event(2, 'maintenance', 'Winter pruning'), monthly: true, date: dateKey(0), key_date: dateKey(2) };
plan = planReminders(garden([]), [yearly], now);
assert.equal(plan.length, 1, 'a task whose month starts in two days is reminded then');
assert.equal(plan[0].at.getTime(), eventReminderTime(dateKey(2)).getTime(), 'on its first day, not on the moving display date');
assert.equal(plan[0].data.key_date, dateKey(2));
assert.equal(planReminders(garden([]), [{ ...yearly, key_date: dateKey(-5) }], now).length, 0, 'a month that began days ago was already announced');

// Taps and buttons on a soil-check notification.
const taskData = { kind: 'task', task_id: 12, plant_id: 7 };
assert.deepEqual(plain(interpretResponse('checked', taskData)), { kind: 'complete-task', taskId: 12 });
assert.deepEqual(plain(interpretResponse(DEFAULT_ACTION, taskData)), { kind: 'open', tab: 'care' }, 'tapping the notification itself just opens the app');
assert.deepEqual(plain(interpretResponse('checked', { kind: 'task', task_id: '12' })), { kind: 'complete-task', taskId: 12 }, 'ids arrive as strings from some push payloads');
assert.deepEqual(plain(interpretResponse('checked', { kind: 'task', task_id: 'abc' })), { kind: 'open', tab: 'care' }, 'a bad id never triggers an action');
assert.deepEqual(plain(interpretResponse('checked', { kind: 'task', task_id: -3 })), { kind: 'open', tab: 'care' });

// Taps and buttons on an event notification.
const eventData = { kind: 'event', plant_id: 7, event_id: 'pinch-tips', key_date: '2027-06-03' };
assert.deepEqual(plain(interpretResponse('done', eventData)), { kind: 'event-done', plantId: 7, eventId: 'pinch-tips', keyDate: '2027-06-03' });
assert.deepEqual(plain(interpretResponse('snooze', eventData)), { kind: 'event-snooze', plantId: 7, eventId: 'pinch-tips', keyDate: '2027-06-03' });
assert.deepEqual(plain(interpretResponse(DEFAULT_ACTION, eventData)), { kind: 'open', tab: 'care' });
assert.deepEqual(plain(interpretResponse('done', { ...eventData, event_id: '../../admin' })), { kind: 'open', tab: 'care' }, 'event ids are validated before being put in a URL');
assert.deepEqual(plain(interpretResponse('done', { ...eventData, key_date: 'yesterday' })), { kind: 'open', tab: 'care' });

// Digest and planting notifications open the relevant tab; anything unrecognised is ignored.
assert.deepEqual(plain(interpretResponse(DEFAULT_ACTION, { kind: 'digest' })), { kind: 'open', tab: 'garden' });
assert.deepEqual(plain(interpretResponse(DEFAULT_ACTION, { kind: 'planting', space_id: 3 })), { kind: 'open', tab: 'suggestions' });
assert.equal(interpretResponse('checked', { kind: 'mystery' }), null);
assert.equal(interpretResponse('checked', null), null);
assert.equal(interpretResponse('checked', 'text'), null);

console.log('reminder planning and notification action tests passed');
