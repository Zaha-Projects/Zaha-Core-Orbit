// Use cases for the Movement user guide: one entry per UC, in guide order.
// Each: { mode?: 'auto_confirm' | 'manager_approval', joining?: 'true' | 'false', hidden?: true, dir?: 'UC-xx',
//         firstStep?: n, run: async (h) => {} }
// h = { as, shot, submit, confirmDialog, withConfirm, settle, log, BASE } (see capture.mjs).
//
// Ids of the demo records (MovementDemoSeeder creates them in this order on a fresh database).
export const T = {
  completed: 1, running: 2, late: 3, main: 4, back: 5, full: 6, closed: 7, cancelled: 8, approval: 9, scheduled: 10,
  draft: 11, target: 12, source: 13, outbound: 14, return: 15, conflict: 16, zarqa: 17, mergeTarget: 18, mergeSource: 19,
};
export const V = { bus1: 1, bus2: 2, mini1: 3, mini2: 4, van1: 5, van2: 6, van3: 7, car1: 8, car2: 9 };
export const D = { d1: 1, d2: 2, d3: 3, d4: 4, d5: 5, d6: 6, d7: 7 };
export const R = { draft: 1, submitted: 2, review: 3, returned: 4, approved: 5, allocated: 6, partial: 7, rejected: 8, cancelled: 9, completed: 10 };

const M = '/dashboard/movement';
const sidebarGroup = (p) => p.locator('a[data-bs-toggle="collapse"]', { hasText: 'الحركة' }).first();

async function openMovementMenu(p) {
  const group = sidebarGroup(p);
  if ((await group.getAttribute('aria-expanded')) !== 'true') {
    await group.click();
    await p.waitForTimeout(400);
  }
  return p.locator(`${await group.getAttribute('href')}`);
}

/** Pick pickup/drop-off stops and passengers on the join form. */
async function fillJoin(p, pickup, dropoff, pax) {
  // Indexes are clamped to the options present (the drop-off list never contains the first stop).
  const last = async (sel) => (await p.locator(`${sel} option`).count()) - 1;
  await p.selectOption('[data-join-pickup]', { index: Math.min(pickup, await last('[data-join-pickup]')) });
  await p.selectOption('[data-join-dropoff]', { index: Math.min(dropoff, await last('[data-join-dropoff]')) });
  await p.fill('[data-join-passengers]', String(pax));
  await p.locator('[data-join-passengers]').dispatchEvent('input');
  await p.waitForTimeout(300);
}

async function bell(p) {
  const button = p.locator('.topbar-notification-btn, a.nxl-head-link[data-bs-toggle="dropdown"]').filter({ visible: true }).first();
  await button.click();
  await p.waitForTimeout(500);
  return button;
}

export const CASES = {
  'UC-00': {
    hidden: true,
    async run({ navigating, as, shot }) {
      const m = await as('manager');
      for (const [name, url] of [['overview', `${M}/overview`], ['trip', `${M}/trips/${T.main}`], ['published', `${M}/published-trips/${T.main}`]]) {
        await m.goto(url);
        await shot(m, name, { full: true });
      }
    },
  },

  // ------------------------------------------------------------------ chapter 1: everyone
  'UC-01': {
    async run({ navigating, as, shot }) {
      const e = await as('employee');
      await e.goto('/dashboard');
      await shot(e, 'sidebar-group', { marks: [{ target: sidebarGroup(e) }] });
      const items = await openMovementMenu(e);
      await shot(e, 'employee-items', { marks: [{ target: items }] });
      const m = await as('manager');
      await m.goto('/dashboard');
      const managerItems = await openMovementMenu(m);
      await shot(m, 'manager-items', { marks: [{ target: managerItems }] });
      await e.goto(M);
      await shot(e, 'home-opens-overview', { marks: [{ target: 'h1, .page-title, [class*=header] h2' }] });
    },
  },
  'UC-02': {
    async run({ navigating, as, shot, submit }) {
      const e = await as('employee');
      await e.goto(`${M}/overview`);
      await shot(e, 'window', { marks: [{ target: '#window-from' }, { target: '#window-until' }, { target: '[data-movement-window] button' }] });
      await shot(e, 'tiles', { marks: [{ target: '[data-overview-tiles]' }] });
      await shot(e, 'by-type', { marks: [{ target: '[data-overview-types]' }] });
      await e.fill('#window-from', '2026-12-16 07:00');
      await e.fill('#window-until', '2026-12-16 11:00');
      await submit(e, '[data-movement-window] button');
      await shot(e, 'window-applied', { marks: [{ target: '[data-overview-tiles]' }] });
    },
  },
  'UC-03': {
    async run({ navigating, as, shot, submit }) {
      const e = await as('employee');
      await e.goto(`${M}/availability/vehicles?from=2026-12-16 07:00&until=2026-12-16 11:00`);
      await shot(e, 'filters', { marks: [{ target: '#window-from' }, { target: '#window-until' }, { target: 'select[name=vehicle_type_id]' }, { target: 'input[name=min_capacity]' }, { target: '[data-movement-window] button' }] });
      await shot(e, 'counts', { marks: [{ target: '[data-vehicle-counts]' }] });
      await e.fill('input[name=min_capacity]', '20');
      await submit(e, '[data-movement-window] button');
      await shot(e, 'min-capacity', { marks: [{ target: '[data-vehicle-counts]' }] });
    },
  },
  'UC-04': {
    async run({ navigating, as, shot }) {
      const e = await as('employee');
      await e.goto(`${M}/availability/drivers?from=2026-12-15 10:00&until=2026-12-15 14:00`);
      await shot(e, 'driver-counts', { marks: [{ target: '[data-driver-counts]' }] });
    },
  },
  'UC-05': {
    async run({ navigating, as, shot, submit }) {
      const e = await as('employee');
      await e.goto(`${M}/schedule`);
      await shot(e, 'list', { marks: [{ target: '[data-view-link="list"]' }, { target: '[data-schedule-filters]' }, { target: 'table' }] });
      const em = await as('employee', { mobile: true });
      await em.goto(`${M}/schedule`);
      await shot(em, 'list', { again: true, full: true });
      await e.selectOption('#schedule-from', { label: 'المقر الرئيسي - عبدون' });
      await e.fill('#schedule-free', '3');
      await submit(e, '[data-schedule-filters] button.btn-outline-primary');
      await shot(e, 'filtered', { marks: [{ target: '#schedule-from' }, { target: '#schedule-free' }] });
      await e.fill('#schedule-stop', 'ماركا');
      await submit(e, '[data-schedule-filters] button.btn-outline-primary');
      await shot(e, 'stop-name', { marks: [{ target: '#schedule-stop' }] });
    },
  },
  'UC-06': {
    async run({ navigating, as, shot }) {
      const e = await as('employee');
      const em = await as('employee', { mobile: true });
      for (const view of ['day', 'week', 'month']) {
        await e.goto(`${M}/schedule?view=${view}&date=2026-12-15`);
        await shot(e, view, { marks: [{ target: `[data-view-link="${view}"]` }, { target: '[data-nav="previous"]' }, { target: '[data-nav="next"]' }, { target: '[data-range-title]' }] });
        await em.goto(`${M}/schedule?view=${view}&date=2026-12-15`);
        await shot(em, view, { again: true, full: true });
      }
      await e.goto(`${M}/schedule?view=week&date=2026-12-15`);
      await navigating(e, () => e.locator('[data-nav="next"]').click());
      await shot(e, 'next-week', { marks: [{ target: '[data-range-title]' }] });
    },
  },
  'UC-07': {
    async run({ navigating, as, shot }) {
      const e = await as('employee');
      await e.goto(`${M}/published-trips/${T.main}`);
      await shot(e, 'trip-page', { marks: [{ target: '[data-free-seats]' }, { target: '[data-join-link]' }] });
      const em = await as('employee', { mobile: true });
      await em.goto(`${M}/published-trips/${T.main}`);
      await shot(em, 'trip-page', { again: true, full: true });
      await shot(e, 'stops-and-loads', { marks: [{ target: '[data-stop="1"]' }, { target: '[data-section="1"], [data-section="0"]' }], full: true });
      const matrix = e.locator('text=المقاعد الشاغرة حسب الجزء').first();
      await shot(e, 'matrix', { marks: [{ target: matrix }] });
    },
  },
  'UC-08': {
    async run({ navigating, as, shot, submit }) {
      const e = await as('employee');
      await e.goto(`${M}/published-trips/${T.main}`);
      await shot(e, 'open-trip', { marks: [{ target: '[data-join-link]' }] });
      await navigating(e, () => e.locator('[data-join-link]').first().click());
      await shot(e, 'join-form', { marks: [{ target: '[data-join-pickup]' }, { target: '[data-join-dropoff]' }, { target: '[data-join-passengers]' }, { target: '[data-join-seats]' }, { target: '[data-join-submit]' }] });
      await fillJoin(e, 0, 2, 2);
      await e.fill('input[name=contact_phone]', '0790000101');
      await shot(e, 'live-seats', { marks: [{ target: '[data-join-seats]' }, { target: 'input[name=contact_phone]' }] });
      const em = await as('employee2', { mobile: true });
      await em.goto(`${M}/published-trips/${T.zarqa}/join`);
      await shot(em, 'join-form', { again: true, full: true });
      await submit(e, '[data-join-submit]');
      await shot(e, 'confirmed', { marks: [{ target: '.alert-success, .alert' }] });
      await bell(e);
      await shot(e, 'receipt-notification', { marks: [{ target: '.notification-chat-menu.show' }] });
      // Refusals
      await e.goto(`${M}/published-trips/${T.full}`);
      await shot(e, 'refused-full', { marks: [{ target: '[data-join-refusal]' }] });
      await e.goto(`${M}/published-trips/${T.closed}`);
      await shot(e, 'refused-closed', { marks: [{ target: '[data-join-refusal]' }] });
      await e.goto(`${M}/published-trips/${T.outbound}`);
      await shot(e, 'refused-already-joined', { marks: [{ target: '[data-join-refusal]' }] });
      await e.goto(`${M}/published-trips/${T.back}/join`);
      await fillJoin(e, 0, 2, 11);
      // The field's max attribute makes the browser refuse first (a native tooltip that cannot be captured); removed
      // here so the server's own message, the one any other route would show, is captured.
      await e.locator('[data-join-passengers]').evaluate((x) => x.removeAttribute('max'));
      await submit(e, '[data-join-submit]');
      await shot(e, 'refused-too-many', { marks: [{ target: '.invalid-feedback:visible, .alert-danger' }], note: 'max attribute removed to show the server message' });
    },
  },
  'UC-08-off': {
    dir: 'UC-08', firstStep: 10, joining: 'false',
    async run({ navigating, as, shot }) {
      const e = await as('employee');
      await e.goto(`${M}/published-trips/${T.back}`);
      await shot(e, 'refused-joining-off', { marks: [{ target: '[data-join-refusal]' }], note: 'MOVEMENT_JOINING_ENABLED=false' });
    },
  },
  'UC-09': {
    mode: 'manager_approval',
    async run({ navigating, as, shot, submit }) {
      const e = await as('employee');
      await e.goto(`${M}/published-trips/${T.main}/join`);
      await fillJoin(e, 0, 2, 2);
      await shot(e, 'join-form', { marks: [{ target: '[data-join-seats]' }, { target: '[data-join-submit]' }] });
      await submit(e, '[data-join-submit]');
      await shot(e, 'pending', { marks: [{ target: '.alert' }] });
      await e.goto(`${M}/bookings`);
      await shot(e, 'my-bookings-pending', { marks: [{ target: e.locator('[data-booking]').filter({ hasText: 'معلّق' }).first() }] });
      await bell(e);
      await shot(e, 'pending-receipt', { marks: [{ target: '.notification-chat-menu.show' }] });
    },
  },
  'UC-10': {
    async run({ navigating, as, shot, withConfirm }) {
      const e = await as('employee');
      await e.goto(`${M}/bookings`);
      const row = e.locator(`[data-booking]`).first();
      await shot(e, 'my-bookings', { marks: [{ target: 'select[name=status]' }, { target: row }] });
      const em = await as('employee', { mobile: true });
      await em.goto(`${M}/bookings`);
      await shot(em, 'my-bookings', { again: true, full: true });
      const card = e.locator('[data-booking]').filter({ has: e.locator('input[name=reason]') }).first();
      await card.locator('input[name=reason]').fill('تغيّر موعد الاجتماع');
      await shot(e, 'cancel-reason', { marks: [{ target: card.locator('input[name=reason]') }, { target: card.locator('button[type=submit], button').last() }] });
      await withConfirm(e, card.locator('button[type=submit], button').last(), 'cancel-confirm');
      await shot(e, 'cancelled', { marks: [{ target: '.alert' }] });
      await e.selectOption('select[name=status]', 'cancelled');
      await navigating(e, () => e.locator('select[name=status]').evaluate((s) => s.form.submit()));
      await shot(e, 'filter-cancelled', { marks: [{ target: 'select[name=status]' }] });
    },
  },
  'UC-11': {
    async run({ navigating, as, shot }) {
      const p = await as('employee2');
      await p.goto(`${M}/overview`);
      const b = await bell(p);
      const first = p.locator('.notification-chat-menu.show a[href*="notifications"]').first();
      await shot(p, 'bell', { marks: [{ target: b }, { target: '.notification-chat-menu.show' }, { target: first }] });
      const href = await first.getAttribute('href').catch(() => null);
      if (href) {
        await p.goto(href);
        await shot(p, 'notification-target', { note: href });
      }
    },
  },

  // ------------------------------------------------------------------ chapter 2: requester
  'UC-12': {
    async run({ navigating, as, shot, submit, settle }) {
      const r = await as('requester');
      await r.goto(`${M}/requests`);
      await shot(r, 'my-requests', { marks: [{ target: `a[href$="/requests/create"]` }] });
      await navigating(r, () => r.locator(`a[href$="/requests/create"]`).first().click());
      await shot(r, 'form', { marks: [{ target: '#trip-direction' }, { target: '#purpose' }, { target: '[data-leg="outbound"]' }] });
      await r.selectOption('#trip-direction', 'round_trip');
      await r.fill('#purpose', 'زيارة تعريفية لمدينة الحسين للشباب');
      await r.selectOption('#outbound-origin-location', { label: 'المقر الرئيسي - عبدون' });
      await r.selectOption('#outbound-destination-location', { label: 'مدينة الحسين للشباب' });
      await r.fill('#outbound-passengers', '8');
      await r.fill('#outbound-arrival', '2026-12-17 10:00');
      await r.locator('#outbound-arrival').dispatchEvent('change');
      await r.locator('#outbound-passengers').dispatchEvent('change');
      await r.waitForTimeout(1500);
      await settle(r);
      await shot(r, 'outbound-leg', { marks: [{ target: '#outbound-origin-location' }, { target: '#outbound-destination-location' }, { target: '#outbound-passengers' }, { target: '#outbound-arrival' }, { target: '#outbound-departure' }] });
      await shot(r, 'availability-and-suggestions', { marks: [{ target: '[data-availability-panel]' }, { target: '[data-suggestions-panel]' }] });
      await r.selectOption('#return-origin-location', { label: 'مدينة الحسين للشباب' });
      await r.selectOption('#return-destination-location', { label: 'المقر الرئيسي - عبدون' });
      await r.fill('#return-passengers', '8');
      await r.fill('#return-arrival', '2026-12-17 14:00');
      await shot(r, 'return-leg', { marks: [{ target: '[data-return-leg]' }] });
      await shot(r, 'save-buttons', { marks: [{ target: 'button[value=draft]' }, { target: 'button[value=submit]' }] });
      await submit(r, 'button[value=draft]');
      await shot(r, 'draft-saved', { marks: [{ target: '.alert' }] });
    },
  },
  'UC-13': {
    async run({ navigating, as, shot, submit }) {
      const r = await as('requester');
      await r.goto(`${M}/requests/${R.draft}`);
      await shot(r, 'draft', { marks: [{ target: `a[href$="/requests/${R.draft}/edit"]` }, { target: `form[action$="/requests/${R.draft}/submit"] button` }] });
      await navigating(r, () => r.locator(`a[href$="/requests/${R.draft}/edit"]`).click());
      await r.fill('#outbound-passengers', '6');
      await shot(r, 'edit', { marks: [{ target: '#outbound-passengers' }, { target: 'button[value=draft]' }, { target: 'button[value=submit]' }] });
      await submit(r, 'button[value=submit]');
      await shot(r, 'submitted', { marks: [{ target: '.alert' }] });
    },
  },
  'UC-14': {
    async run({ navigating, as, shot, withConfirm }) {
      const r = await as('requester');
      await r.goto(`${M}/requests/${R.draft}`);
      const del = r.locator(`form[action$="/requests/${R.draft}"] button`).first();
      await shot(r, 'delete-button', { marks: [{ target: del }] });
      await withConfirm(r, del, 'delete-confirm');
      await shot(r, 'deleted', { marks: [{ target: '.alert' }] });
    },
  },
  'UC-15': {
    async run({ navigating, as, shot, submit }) {
      const s = await as('supervisor');
      await s.goto(`${M}/requests`);
      await shot(s, 'returned-in-list', { marks: [{ target: `a[href$="/requests/${R.returned}"]` }] });
      await s.goto(`${M}/requests/${R.returned}`);
      await shot(s, 'return-comment', { marks: [{ target: 'text=يرجى تحديد عدد الركاب' }] , full: true });
      await s.goto(`${M}/requests/${R.returned}/edit`);
      await s.fill('#outbound-passengers', '7');
      await s.fill('#request-notes', 'نقطة التجمّع: البوابة الرئيسية لفرع ماركا.');
      await shot(s, 'corrected', { marks: [{ target: '#outbound-passengers' }, { target: '#request-notes' }] });
      await submit(s, 'button[value=submit]');
      await shot(s, 'resubmitted', { marks: [{ target: '.alert' }] });
    },
  },
  'UC-16': {
    async run({ navigating, as, shot, submit }) {
      const r = await as('requester');
      await r.goto(`${M}/requests/${R.allocated}`);
      await r.fill('#cancel-reason', 'أُجّل الاجتماع.');
      await shot(r, 'cancel-reason', { marks: [{ target: '#cancel-reason' }, { target: `form[action$="/requests/${R.allocated}/cancel"] button` }] });
      await submit(r, `form[action$="/requests/${R.allocated}/cancel"] button`);
      await shot(r, 'cancelled', { marks: [{ target: '.alert' }], full: true });
    },
  },
  'UC-17': {
    async run({ navigating, as, shot }) {
      const r = await as('requester');
      await r.goto(`${M}/requests`);
      await shot(r, 'list', { marks: [{ target: '#request-status' }, { target: 'table' }] });
      await r.selectOption('#request-status', 'approved');
      await navigating(r, () => r.locator('#request-status').evaluate((x) => x.form.submit()));
      await shot(r, 'filtered', { marks: [{ target: '#request-status' }] });
      await r.goto(`${M}/requests/${R.allocated}`);
      await shot(r, 'fulfilment', { full: true });
      await r.goto(`${M}/requests/${R.completed}`);
      await shot(r, 'completed', { full: true });
    },
  },

  // ------------------------------------------------------------------ chapter 3: manager, requests
  'UC-18': {
    async run({ navigating, as, shot, submit }) {
      const m = await as('manager');
      await m.goto(`${M}/requests/review`);
      await shot(m, 'queue', { marks: [{ target: '#review-status' }, { target: 'input[name=replanning]' }, { target: 'table' }] });
      await m.goto(`${M}/requests/${R.submitted}`);
      await shot(m, 'request', { marks: [{ target: `form[action$="/requests/${R.submitted}/review"] button` }], full: true });
      await submit(m, `form[action$="/requests/${R.submitted}/review"] button`);
      await shot(m, 'under-review', { marks: [{ target: '.alert' }] });
    },
  },
  'UC-19': {
    async run({ navigating, as, shot, submit }) {
      const m = await as('manager');
      await m.goto(`${M}/requests/${R.review}`);
      await shot(m, 'decision', { marks: [{ target: '#decision-comment' }, { target: 'button[value=approve]' }] });
      await submit(m, 'button[value=approve]');
      await shot(m, 'approved', { marks: [{ target: '.alert' }], full: true });
      const r = await as('requester');
      await r.goto(`${M}/requests`);
      const b = r.locator('.topbar-notification-btn, a.nxl-head-link[data-bs-toggle="dropdown"]').filter({ visible: true }).first();
      await b.click();
      await r.waitForTimeout(500);
      await shot(r, 'requester-notified', { marks: [{ target: '.notification-chat-menu.show' }] });
    },
  },
  'UC-20': {
    async run({ navigating, as, shot, submit }) {
      const m = await as('manager');
      await m.goto(`${M}/requests/${R.review}`);
      await submit(m, 'button[value=reject]');
      await shot(m, 'comment-required', { marks: [{ target: '.alert, .invalid-feedback' }] });
      await m.fill('#decision-comment', 'يرجى تقديم الطلب لفرع الزرقاء عبر منسّق الفرع.');
      await shot(m, 'reject-with-comment', { marks: [{ target: '#decision-comment' }, { target: 'button[value=reject]' }] });
      await submit(m, 'button[value=reject]');
      await shot(m, 'rejected', { marks: [{ target: '.alert' }] });
      await m.goto(`${M}/requests/${R.submitted}`);
      await submit(m, `form[action$="/requests/${R.submitted}/review"] button`);
      await m.fill('#decision-comment', 'يرجى إضافة أسماء أعضاء الوفد في الملاحظات.');
      await shot(m, 'return-with-comment', { marks: [{ target: '#decision-comment' }, { target: 'button[value=return]' }] });
      await submit(m, 'button[value=return]');
      await shot(m, 'returned', { marks: [{ target: '.alert' }] });
    },
  },
  'UC-21': {
    async run({ navigating, as, shot, submit }) {
      const m = await as('manager');
      await m.goto(`${M}/requests/${R.approved}`);
      const form = m.locator('form[action*="/legs/"]').first();
      await form.locator('input[name=passenger_count]').fill('4');
      await form.locator('input[name=reason]').fill('اعتذر شخصان عن المشاركة.');
      await shot(m, 'reduce', { marks: [{ target: form.locator('input[name=passenger_count]') }, { target: form.locator('input[name=reason]') }, { target: form.locator('button') }] });
      await submit(m, form.locator('button'));
      await shot(m, 'reduced', { marks: [{ target: '.alert' }], full: true });
    },
  },
  'UC-22': {
    async run({ navigating, as, shot, submit }) {
      const m = await as('manager');
      await m.goto(`${M}/requests/${R.approved}`);
      await m.fill('#cancel-reason', 'أُلغيت المشاركة في الفعالية من الجهة المنظمة.');
      await shot(m, 'cancel', { marks: [{ target: '#cancel-reason' }, { target: `form[action$="/requests/${R.approved}/cancel"] button` }] });
      await submit(m, `form[action$="/requests/${R.approved}/cancel"] button`);
      await shot(m, 'cancelled', { marks: [{ target: '.alert' }] });
    },
  },

  // ------------------------------------------------------------------ chapter 4: fleet
  'UC-23': {
    async run({ navigating, as, shot, submit, withConfirm }) {
      const m = await as('manager');
      await m.goto(`${M}/vehicle-types`);
      await shot(m, 'types', { full: true });
      await m.fill('#type-code', 'pickup');
      await m.fill('#type-name-ar', 'شاحنة صغيرة (بيك أب)');
      await m.fill('#type-name-en', 'Pickup');
      await m.selectOption('#type-size', 'small');
      await m.fill('#type-capacity', '2');
      await shot(m, 'new-type', { marks: [{ target: '#type-code' }, { target: '#type-name-ar' }, { target: '#type-name-en' }, { target: '#type-size' }, { target: '#type-capacity' }, { target: `form[action$="/vehicle-types"] button[type=submit], form[action$="/vehicle-types"] button` }] });
      await submit(m, `form[action$="/vehicle-types"] button`);
      await shot(m, 'type-added', { marks: [{ target: '.alert' }] });
      await m.goto(`${M}/vehicle-types/2/edit`);
      await m.fill('#type-capacity', '26');
      await shot(m, 'edit-type', { marks: [{ target: '#type-capacity' }, { target: '#type-active' }] });
      await submit(m, `form[action$="/vehicle-types/2"] button[type=submit], form[action$="/vehicle-types/2"] button`);
      await shot(m, 'type-saved', { marks: [{ target: '.alert' }] });
      const del = m.locator('form[action$="/vehicle-types/5"] button').first();
      await withConfirm(m, del, 'archive-confirm');
      await shot(m, 'archived', { marks: [{ target: '.alert' }] });
      const restore = m.locator('form[action$="/vehicle-types/6/restore"] button').first();
      await shot(m, 'restore-button', { marks: [{ target: restore }] });
      await submit(m, restore);
      await shot(m, 'restored', { marks: [{ target: '.alert' }] });
    },
  },
  'UC-24': {
    async run({ navigating, as, shot, submit }) {
      const m = await as('manager');
      await m.goto(`${M}/vehicles`);
      await shot(m, 'vehicles', { marks: [{ target: '#vehicle-search' }, { target: '#vehicle-type' }, { target: '#vehicle-status' }, { target: `a[href$="/vehicles/create"]` }] });
      await navigating(m, () => m.locator(`a[href$="/vehicles/create"]`).first().click());
      await m.fill('#fleet-number', 'DEMO-501');
      await m.fill('#plate-number', '00-50501');
      await m.selectOption('#vehicle-type-id', { label: 'سيارة دفع رباعي' });
      await m.fill('#manufacturer', 'نيسان');
      await m.fill('#model', 'باترول');
      await m.fill('#model-year', '2024');
      await m.fill('#capacity', '6');
      await m.selectOption('#home-location', { label: 'المقر الرئيسي - عبدون' });
      await shot(m, 'new-vehicle', { marks: [{ target: '#fleet-number' }, { target: '#plate-number' }, { target: '#vehicle-type-id' }, { target: '#capacity' }, { target: '#status' }, { target: '#home-location' }], full: true });
      await submit(m, 'form[action$="/vehicles"] button[type=submit], form[action$="/vehicles"] .btn-primary');
      await shot(m, 'vehicle-page', { marks: [{ target: '.alert' }], full: true });
      await m.goto(`${M}/vehicles/${V.bus1}/edit`);
      await m.fill('#notes', 'مزوّدة بمنحدر لكراسي الحركة.');
      await shot(m, 'edit-vehicle', { marks: [{ target: '#notes' }] });
      await submit(m, `form[action$="/vehicles/${V.bus1}"] .btn-primary, form[action$="/vehicles/${V.bus1}"] button[type=submit]`);
      await shot(m, 'vehicle-saved', { marks: [{ target: '.alert' }] });
    },
  },
  'UC-25': {
    async run({ navigating, as, shot, submit }) {
      const m = await as('manager');
      await m.goto(`${M}/vehicles/${V.bus2}`);
      await m.selectOption('#new-status', 'maintenance');
      await m.fill('#status-reason', 'تغيير الإطارات');
      await shot(m, 'status-form', { marks: [{ target: '#new-status' }, { target: '#status-reason' }, { target: `form[action$="/vehicles/${V.bus2}/status"] button` }] });
      await submit(m, `form[action$="/vehicles/${V.bus2}/status"] button`);
      await shot(m, 'refused-has-trips', { marks: [{ target: '.alert' }] });
      await m.goto(`${M}/vehicles/${V.van3}`);
      await m.selectOption('#new-status', 'operational');
      await m.fill('#status-reason', 'أُصلحت بعد الحادث واجتازت الفحص.');
      await submit(m, `form[action$="/vehicles/${V.van3}/status"] button`);
      await shot(m, 'status-changed', { marks: [{ target: '.alert' }], full: true });
    },
  },
  'UC-26': {
    async run({ navigating, as, shot, submit, withConfirm }) {
      const m = await as('manager');
      await m.goto(`${M}/vehicles/${V.van1}`);
      await m.selectOption('#window-type', 'maintenance');
      await m.fill('#window-starts', '2026-12-21 08:00');
      await m.fill('#window-ends', '2026-12-21 16:00');
      await m.fill('#window-reason', 'تغيير زيت وفلاتر');
      await shot(m, 'window-form', { marks: [{ target: '#window-type' }, { target: '#window-starts' }, { target: '#window-ends' }, { target: '#window-reason' }, { target: 'form[action$="/unavailabilities"] button' }] });
      await submit(m, 'form[action$="/unavailabilities"] button');
      await shot(m, 'window-added', { marks: [{ target: '.alert' }], full: true });
      await m.goto(`${M}/vehicles/${V.bus1}`);
      await m.selectOption('#window-type', 'inspection');
      await m.fill('#window-starts', '2026-12-17 08:00');
      await m.fill('#window-ends', '2026-12-17 12:00');
      await m.fill('#window-reason', 'فحص عاجل');
      await submit(m, 'form[action$="/unavailabilities"] button');
      await shot(m, 'window-overlaps-trip', { marks: [{ target: '.alert' }] });
      // Allowed but flagged (plan §13, Revision 6): the trip's conflict shows on the overview and on the trip.
      await m.goto(`${M}/overview`);
      await shot(m, 'overview-conflict', { marks: [{ target: '[data-panel="conflicts"]' }] });
      await m.goto(`${M}/vehicles/${V.mini2}`);
      const del = m.locator('form[action*="/unavailabilities/"] button').first();
      await withConfirm(m, del, 'remove-window');
      await shot(m, 'window-removed', { marks: [{ target: '.alert' }] });
    },
  },
  'UC-27': {
    async run({ navigating, as, shot, submit, withConfirm }) {
      const m = await as('manager');
      await m.goto(`${M}/vehicles/${V.car2}`);
      const del = m.locator(`form[action$="/vehicles/${V.car2}"] button`).first();
      await shot(m, 'archive-button', { marks: [{ target: del }] });
      await withConfirm(m, del, 'archive-confirm');
      await shot(m, 'archived', { marks: [{ target: '.alert' }] });
      await m.goto(`${M}/vehicles?trashed=1`);
      await shot(m, 'show-archived', { marks: [{ target: '#vehicle-trashed' }] });
      const restore = m.locator(`form[action$="/vehicles/${V.car2}/restore"] button`).first();
      await submit(m, restore);
      await shot(m, 'restored', { marks: [{ target: '.alert' }] });
      await m.goto(`${M}/vehicles/${V.bus2}`);
      await withConfirm(m, m.locator(`form[action$="/vehicles/${V.bus2}"] button`).first(), 'archive-in-use-confirm');
      await shot(m, 'refused-in-use', { marks: [{ target: '.alert' }] });
    },
  },
  'UC-28': {
    async run({ navigating, as, shot, submit }) {
      const m = await as('manager');
      await m.goto(`${M}/drivers`);
      await shot(m, 'drivers', { marks: [{ target: '#driver-search' }, { target: '#driver-status' }, { target: `a[href$="/drivers/create"]` }], full: true });
      await navigating(m, () => m.locator(`a[href$="/drivers/create"]`).first().click());
      await m.fill('#driver-name', 'سائق جديد تجريبي');
      await m.fill('#driver-phone', '0790000299');
      await m.fill('#licence-number', 'DL-DEMO-0099');
      await m.fill('#licence-category', 'C');
      await m.fill('#licence-expires', '2027-06-30');
      await shot(m, 'new-driver', { marks: [{ target: '#driver-name' }, { target: '#driver-phone' }, { target: '#licence-number' }, { target: '#licence-category' }, { target: '#licence-expires' }, { target: '#employment-status' }] });
      await submit(m, 'form[action$="/drivers"] .btn-primary, form[action$="/drivers"] button[type=submit]');
      await shot(m, 'driver-page', { marks: [{ target: '.alert' }], full: true });
      await m.goto(`${M}/drivers/${D.d3}`);
      await shot(m, 'expired-licence', { full: true });
      await m.goto(`${M}/drivers/${D.d2}/edit`);
      await m.fill('#licence-expires', '2031-01-04');
      await shot(m, 'renew-licence', { marks: [{ target: '#licence-expires' }] });
      await submit(m, `form[action$="/drivers/${D.d2}"] .btn-primary, form[action$="/drivers/${D.d2}"] button[type=submit]`);
      await shot(m, 'licence-renewed', { marks: [{ target: '.alert' }] });
    },
  },
  'UC-29': {
    async run({ navigating, as, shot, submit }) {
      const m = await as('manager');
      await m.goto(`${M}/drivers/${D.d6}`);
      await m.fill('input[name=user_search]', 'سائق');
      await shot(m, 'search', { marks: [{ target: 'input[name=user_search]' }] });
      await navigating(m, () => m.locator('input[name=user_search]').press('Enter'));
      const link = m.locator(`form[action$="/drivers/${D.d6}/link"]`).first();
      await shot(m, 'candidates', { marks: [{ target: link }] });
      await submit(m, link.locator('button'));
      await shot(m, 'linked', { marks: [{ target: '.alert' }] });
      const unlink = m.locator(`form[action$="/drivers/${D.d6}/link"] button`).first();
      await shot(m, 'unlink-button', { marks: [{ target: unlink }] });
      await submit(m, unlink);
      await shot(m, 'unlinked', { marks: [{ target: '.alert' }] });
    },
  },
  'UC-30': {
    async run({ navigating, as, shot, submit }) {
      const m = await as('manager');
      await m.goto(`${M}/drivers/${D.d7}`);
      await m.selectOption('#window-type', 'leave');
      await m.fill('#window-starts', '2026-12-22 00:00');
      await m.fill('#window-ends', '2026-12-24 00:00');
      await m.fill('#window-reason', 'إجازة مرضية');
      await shot(m, 'leave-form', { marks: [{ target: '#window-type' }, { target: '#window-starts' }, { target: '#window-ends' }, { target: '#window-reason' }] });
      await submit(m, 'form[action$="/unavailabilities"] button');
      await shot(m, 'leave-added', { marks: [{ target: '.alert' }], full: true });
      await m.goto(`${M}/drivers/${D.d4}`);
      await shot(m, 'driver-on-leave', { full: true });
    },
  },
  'UC-31': {
    async run({ navigating, as, shot, submit, withConfirm }) {
      const m = await as('manager');
      await m.goto(`${M}/drivers/${D.d5}`);
      await withConfirm(m, m.locator(`form[action$="/drivers/${D.d5}"] button`).first(), 'archive-confirm');
      await shot(m, 'archived', { marks: [{ target: '.alert' }] });
      await m.goto(`${M}/drivers?trashed=1`);
      await shot(m, 'show-archived', { marks: [{ target: '#driver-trashed' }] });
      await submit(m, m.locator(`form[action$="/drivers/${D.d5}/restore"] button`).first());
      await shot(m, 'restored', { marks: [{ target: '.alert' }] });
    },
  },
  'UC-32': {
    async run({ navigating, as, shot, submit, withConfirm }) {
      const m = await as('manager');
      await m.goto(`${M}/locations`);
      await shot(m, 'locations', { marks: [{ target: '#location-search' }, { target: '#location-trashed' }, { target: `a[href$="/locations/create"]` }], full: true });
      await navigating(m, () => m.locator(`a[href$="/locations/create"]`).first().click());
      await m.fill('#location-name-ar', 'مركز شابات الهاشمي');
      await m.fill('#location-name-en', 'Al-Hashmi youth centre');
      await m.fill('#location-address', 'الهاشمي الشمالي، عمّان');
      await m.fill('#location-maps-url', 'https://www.google.com/maps?q=31.9712,35.9481');
      await shot(m, 'new-location', { marks: [{ target: '#location-name-ar' }, { target: '#location-name-en' }, { target: '#location-address' }, { target: '#location-maps-url' }, { target: '#location-lat' }, { target: '#location-lng' }], full: true });
      await submit(m, 'form[action$="/locations"] .btn-primary, form[action$="/locations"] button[type=submit]');
      await shot(m, 'location-saved', { marks: [{ target: '.alert' }], full: true });
      await m.goto(`${M}/locations?trashed=1`);
      await shot(m, 'archived', { marks: [{ target: '#location-trashed' }] });
      await submit(m, m.locator('form[action$="/locations/10/restore"] button').first());
      await shot(m, 'restored', { marks: [{ target: '.alert' }] });
      await m.goto(`${M}/locations`);
      await withConfirm(m, m.locator('form[action$="/locations/10"] button').first(), 'archive-confirm');
      await shot(m, 're-archived', { marks: [{ target: '.alert' }] });
    },
  },
  'UC-33': {
    async run({ navigating, as, shot }) {
      const m = await as('manager');
      await m.goto(`${M}/availability/vehicles?from=2026-12-15 10:00&until=2026-12-15 14:00`);
      await shot(m, 'vehicle-details', { marks: [{ target: '[data-vehicle-details]' }], full: true });
      await m.goto(`${M}/availability/drivers?from=2026-12-15 10:00&until=2026-12-15 14:00`);
      await shot(m, 'driver-timeline', { marks: [{ target: '[data-driver-details]' }], full: true });
    },
  },
  'UC-34': {
    async run({ navigating, as, shot }) {
      const m = await as('manager');
      await m.goto(`${M}/overview`);
      await shot(m, 'manager-overview', { full: true });
      for (const panel of ['today-trips', 'conflicts', 'pending-requests', 'licences']) {
        await shot(m, panel, { marks: [{ target: `[data-panel="${panel}"]` }] });
      }
    },
  },

  // ------------------------------------------------------------------ chapter 5: trip planning and publication
  'UC-35': {
    async run({ navigating, as, shot, submit }) {
      const m = await as('manager');
      await m.goto(`${M}/trips`);
      await shot(m, 'trips', { marks: [{ target: '#trip-status' }, { target: `form[action$="/trips"] button` }], full: true });
      await submit(m, `form[action$="/trips"] button`);
      await shot(m, 'new-draft', { marks: [{ target: '.alert' }, { target: '#trip-stops' }], full: true });
    },
  },
  'UC-36': {
    async run({ navigating, as, shot, submit, withConfirm }) {
      const m = await as('manager');
      await m.goto(`${M}/trips`);
      await submit(m, `form[action$="/trips"] button`);
      await m.selectOption('#stop-location', { label: 'المقر الرئيسي - عبدون' });
      await shot(m, 'first-stop', { marks: [{ target: '#stop-location' }, { target: '#stop-position' }, { target: '[data-add-stop-form] .btn-primary' }] });
      await submit(m, '[data-add-stop-form] .btn-primary');
      await m.selectOption('#stop-location', { label: 'فرع ماركا' });
      await m.fill('#stop-running', '35');
      await m.fill('#stop-distance', '14');
      await shot(m, 'next-stop', { marks: [{ target: '#stop-location' }, { target: '#stop-running' }, { target: '#stop-distance' }] });
      await submit(m, '[data-add-stop-form] .btn-primary');
      await m.selectOption('#stop-location', '');
      await m.fill('#stop-name', 'بوابة مستشفى البشير');
      await m.fill('#stop-address', 'شارع الأمير حسن، عمّان');
      await m.selectOption('#stop-position', { index: 2 });
      await m.fill('#stop-running', '15');
      await m.fill('#stop-next-running', '20');
      await shot(m, 'custom-stop-before', { marks: [{ target: '#stop-name' }, { target: '#stop-address' }, { target: '#stop-position' }, { target: '#stop-running' }, { target: '#stop-next-running' }] });
      await submit(m, '[data-add-stop-form] .btn-primary');
      await shot(m, 'stops-list', { marks: [{ target: '[data-stop-list]' }] });
      const edit = m.locator('[data-stop-list] [data-bs-toggle="collapse"]').last();
      await edit.click();
      await m.waitForTimeout(400);
      const form = m.locator('[data-stop-list] form.collapse.show').first();
      await form.locator('input[type=checkbox][name=allows_pickup]').uncheck();
      await shot(m, 'edit-stop-flags', { marks: [{ target: form.locator('input[type=checkbox][name=allows_pickup]') }, { target: form.locator('button') }] });
      await submit(m, form.locator('button'));
      await m.locator('[data-stop-move="up"]').last().click();
      await m.waitForTimeout(300);
      await shot(m, 'reorder', { marks: [{ target: '[data-stop-move="up"]' }, { target: '[data-reorder-form] button' }] });
      await submit(m, '[data-reorder-form] button');
      await shot(m, 'order-saved', { marks: [{ target: '.alert' }] });
      const remove = m.locator('[data-stop-list] form[data-confirm] button').nth(1);
      await withConfirm(m, remove, 'remove-stop');
      await shot(m, 'stop-removed', { marks: [{ target: '.alert' }] });
    },
  },
  'UC-37': {
    async run({ navigating, as, shot, submit }) {
      const m = await as('manager');
      await m.goto(`${M}/trips/${T.draft}#trip-timetable`);
      await shot(m, 'timetable', { marks: [{ target: '[data-timetable-form] input[name^=running]' }, { target: m.locator('[data-anchor-type]').first().locator('xpath=..') }, { target: '#anchor-at' }], clip: '#trip-timetable' });
      await m.check('input[name=anchor_type][value=arrive_by]');
      await m.fill('#anchor-at', '2026-12-18 10:00');
      await shot(m, 'arrive-by', { marks: [{ target: m.locator('input[name=anchor_type][value=arrive_by]').locator('xpath=..') }, { target: '#anchor-at' }, { target: '#anchor-stop' }], clip: '#trip-timetable' });
      await submit(m, '[data-timetable-form] .btn-primary');
      await shot(m, 'times-computed', { marks: [{ target: '.alert' }, { target: '#trip-stops' }] });
      // "Latest possible" needs a required arrival time on a stop (from an allocated request); disabled here.
      await shot(m, 'latest-disabled', { marks: [{ target: m.locator('input[name=anchor_type][value=latest]').locator('xpath=..') }], clip: '#trip-timetable' });
    },
  },
  'UC-38': {
    async run({ navigating, as, shot, submit, log }) {
      const m = await as('manager');
      await m.goto(`${M}/trips/${T.conflict}#trip-resources`);
      await shot(m, 'resources', { marks: [{ target: '#assign-vehicle' }, { target: '#assign-driver' }, { target: '#assign-seats' }], clip: '#trip-resources' });
      // Only vehicles free in the window are offered: DEMO-102 is on another trip at 11:00, so it is absent.
      const opts = await m.locator('#assign-vehicle option').allTextContents();
      log({ note: 'vehicle-options', options: opts });
      const v = opts.findIndex((t) => t.includes('DEMO-101'));
      await m.selectOption('#assign-vehicle', { index: v > 0 ? v : 1 });
      await submit(m, '[data-assign-form] button');
      await shot(m, 'vehicle-assigned', { marks: [{ target: '.alert-success' }, { target: '#trip-conflicts' }] });
      const dopts = await m.locator('#assign-driver option').allTextContents();
      log({ note: 'driver-options', options: dopts });
      const ok = dopts.findIndex((t) => t.includes('خامس'));
      await m.selectOption('#assign-driver', { index: ok > 0 ? ok : 1 });
      await submit(m, '[data-assign-form] button');
      await shot(m, 'assigned', { marks: [{ target: '.alert-success' }, { target: '#trip-conflicts' }] });
    },
  },
  'UC-39': {
    async run({ navigating, as, shot, submit }) {
      const m = await as('manager');
      await m.goto(`${M}/trips/${T.zarqa}#trip-resources`);
      await shot(m, 'seats', { marks: [{ target: '#trip-seats' }], clip: '#trip-resources' });
      await m.fill('#trip-seats', '20');
      await submit(m, 'form[action$="/seats"] button');
      await shot(m, 'seats-saved', { marks: [{ target: '.alert' }] });
      await m.goto(`${M}/trips/${T.zarqa}#trip-publication`);
      await shot(m, 'booking-close', { marks: [{ target: 'form[action$="/booking-close"]' }], clip: '#trip-publication' });
      await m.fill('form[action$="/booking-close"] input[name=booking_closes_at]', '2026-12-19 18:00');
      await submit(m, 'form[action$="/booking-close"] button');
      await shot(m, 'manual-close', { marks: [{ target: '.alert' }, { target: '#trip-publication' }] });
    },
  },
  'UC-40': {
    async run({ navigating, as, shot, submit }) {
      const m = await as('manager');
      await m.goto(`${M}/trips/${T.outbound}#trip-resources`);
      await shot(m, 'paired', { marks: [{ target: 'form[action$="/pair"]' }], clip: '#trip-resources' });
      await submit(m, `form[action$="/trips/${T.outbound}/pair"] button`);
      await shot(m, 'unpaired', { marks: [{ target: '.alert' }] });
      await m.goto(`${M}/trips/${T.outbound}#trip-resources`);
      await m.selectOption('#pair-trip', String(T.return));
      await m.check('input[type=checkbox][name=vehicle_waits_between]').catch(() => {});
      await shot(m, 'pair-form', { marks: [{ target: '#pair-trip' }, { target: 'input[type=checkbox][name=vehicle_waits_between]' }, { target: '#pair-driver-waits' }], clip: '#trip-resources' });
      await submit(m, `form[action$="/trips/${T.outbound}/pair"] button`);
      await shot(m, 'paired-again', { marks: [{ target: '.alert' }] });
    },
  },
  'UC-41': {
    async run({ navigating, as, shot, submit }) {
      const m = await as('manager');
      await m.goto(`${M}/trips/${T.draft}#trip-allocation`);
      await shot(m, 'allocation', { marks: [{ target: '#allocate-leg' }, { target: '#allocate-pickup' }, { target: '#allocate-dropoff' }, { target: '#allocate-pax' }], clip: '#trip-allocation' });
      await m.selectOption('#allocate-leg', { index: 1 });
      await m.fill('#allocate-pax', '6');
      await submit(m, 'form[action$="/allocations"] button');
      await shot(m, 'needs-seats', { marks: [{ target: '.alert-danger' }] });
      await m.goto(`${M}/trips/${T.draft}#trip-resources`);
      await m.fill('#trip-seats', '24');
      await submit(m, 'form[action$="/seats"] button');
      await m.goto(`${M}/trips/${T.draft}#trip-allocation`);
      await m.selectOption('#allocate-leg', { index: 1 });
      await m.fill('#allocate-pax', '6');
      await submit(m, 'form[action$="/allocations"] button');
      await shot(m, 'allocated', { marks: [{ target: '.alert-success' }, { target: '#trip-allocation' }] });
      const toggle = m.locator('[data-bs-target^="#release-"]').first();
      await toggle.click();
      await m.waitForTimeout(400);
      const release = m.locator('form[action*="/release"]').first();
      await release.locator('input[name=passengers]').fill('2').catch(() => {});
      await release.locator('input[name=reason]').fill('اعتذر راكبان').catch(() => {});
      await shot(m, 'release', { marks: [{ target: release }] });
      await submit(m, release.locator('button'));
      await shot(m, 'released', { marks: [{ target: '.alert' }] });
      await m.goto(`${M}/trips/${T.main}#trip-allocation`);
      await m.locator('[data-bs-target^="#move-"]').first().click();
      await m.waitForTimeout(400);
      await shot(m, 'move-form', { marks: [{ target: '[data-move-form]' }] });
    },
  },
  'UC-42': {
    async run({ navigating, as, shot }) {
      const m = await as('manager');
      await m.goto(`${M}/trips/${T.main}`);
      await shot(m, 'loads', { marks: [{ target: '[data-section-loads]' }], clip: '#trip-loads' });
      await shot(m, 'map', { marks: [{ target: '[data-maps-link]' }, { target: '[data-maps-embed]' }], clip: '#trip-map' });
      await shot(m, 'planner-overview', { full: true });
    },
  },
  'UC-43': {
    async run({ navigating, as, shot, submit, withConfirm }) {
      const m = await as('manager');
      await m.goto(`${M}/trips/${T.scheduled}`);
      const unschedule = m.locator(`form[action$="/trips/${T.scheduled}/unschedule"] button`);
      await shot(m, 'scheduled', { marks: [{ target: unschedule }, { target: `form[action$="/trips/${T.scheduled}/publish"] button` }] });
      await withConfirm(m, unschedule, 'unschedule-confirm');
      await shot(m, 'back-to-draft', { marks: [{ target: '.alert' }] });
      const schedule = m.locator(`form[action$="/trips/${T.scheduled}/schedule"] button`);
      await shot(m, 'schedule-button', { marks: [{ target: schedule }] });
      await submit(m, schedule);
      await shot(m, 'scheduled-again', { marks: [{ target: '.alert' }] });
      await m.goto(`${M}/trips/${T.draft}`);
      await shot(m, 'schedule-blocked', { marks: [{ target: `form[action$="/trips/${T.draft}/schedule"] button` }, { target: '[data-conflicts]' }] });
    },
  },
  'UC-44': {
    async run({ navigating, as, shot, submit, withConfirm }) {
      const m = await as('manager');
      await m.goto(`${M}/trips/${T.scheduled}`);
      await withConfirm(m, m.locator(`form[action$="/trips/${T.scheduled}/publish"] button`), 'publish-confirm');
      await shot(m, 'published', { marks: [{ target: '.alert' }] });
      await m.goto(`${M}/trips/${T.zarqa}`);
      await withConfirm(m, m.locator(`form[action$="/trips/${T.zarqa}/unpublish"] button`), 'unpublish-confirm');
      await shot(m, 'unpublished', { marks: [{ target: '.alert' }] });
      await m.goto(`${M}/trips/${T.back}#trip-publication`);
      await shot(m, 'joining-switch', { marks: [{ target: 'form[action$="/joining"]' }], clip: '#trip-publication' });
      await submit(m, 'form[action$="/joining"] button');
      await shot(m, 'joining-off', { marks: [{ target: '.alert' }] });
      const e = await as('employee');
      await e.goto(`${M}/published-trips/${T.back}`);
      await shot(e, 'employee-sees-closed', { marks: [{ target: '[data-join-refusal]' }] });
    },
  },
  'UC-44-off': {
    dir: 'UC-44', firstStep: 8, joining: 'false',
    async run({ navigating, as, shot }) {
      const m = await as('manager');
      await m.goto(`${M}/trips/${T.scheduled}`);
      await shot(m, 'publish-blocked-joining-off', {
        marks: [{ target: `form[action$="/trips/${T.scheduled}/publish"] button` }, { target: m.locator('.alert, .form-text').filter({ hasText: 'متوقفان' }).first() }],
        note: 'MOVEMENT_JOINING_ENABLED=false',
      });
    },
  },
  'UC-45': {
    async run({ navigating, as, shot, withConfirm }) {
      const m = await as('manager');
      await m.goto(`${M}/trips/${T.zarqa}`);
      await m.fill('#trip-cancel-reason', 'تعذّر توفير قاعة التدريب في الزرقاء.');
      const button = m.locator(`form[action$="/trips/${T.zarqa}/cancel"] button`);
      await shot(m, 'cancel-reason', { marks: [{ target: '#trip-cancel-reason' }, { target: button }] });
      await withConfirm(m, button, 'cancel-confirm');
      await shot(m, 'cancelled', { marks: [{ target: '.alert' }] });
      const r = await as('requester');
      await r.goto(`${M}/bookings`);
      await r.locator('.topbar-notification-btn, a.nxl-head-link[data-bs-toggle="dropdown"]').filter({ visible: true }).first().click();
      await r.waitForTimeout(500);
      await shot(r, 'booker-notified', { marks: [{ target: '.notification-chat-menu.show' }] });
    },
  },

  // ------------------------------------------------------------------ chapter 6: bookings and merging
  'UC-46': {
    async run({ navigating, as, shot }) {
      const m = await as('manager');
      await m.goto(`${M}/bookings/manage`);
      await shot(m, 'manage', { marks: [{ target: '#manage-trip' }, { target: '#manage-status' }, { target: '#manage-source' }], full: true });
      await m.selectOption('#manage-status', 'confirmed');
      await navigating(m, () => m.locator('#manage-status').evaluate((x) => x.form.submit()));
      await shot(m, 'filtered', { marks: [{ target: '#manage-status' }] });
    },
  },
  'UC-47': {
    mode: 'manager_approval',
    async run({ navigating, as, shot, submit }) {
      const m = await as('manager');
      await m.goto(`${M}/bookings/manage?status=pending`);
      await shot(m, 'pending', { marks: [{ target: 'form[action$="/confirm"] button' }, { target: 'form[action$="/reject"]' }] });
      await submit(m, m.locator('form[action$="/confirm"] button').first());
      await shot(m, 'confirmed', { marks: [{ target: '.alert' }] });
      const reject = m.locator('form[action$="/reject"]').first();
      await reject.locator('input[name=comment], textarea[name=comment]').fill('الرحلة مخصّصة لوفد رسمي.');
      await shot(m, 'reject-comment', { marks: [{ target: reject }] });
      await submit(m, reject.locator('button'));
      await shot(m, 'rejected', { marks: [{ target: '.alert' }] });
      const e = await as('employee2');
      await e.goto(`${M}/bookings`);
      await e.locator('.topbar-notification-btn, a.nxl-head-link[data-bs-toggle="dropdown"]').filter({ visible: true }).first().click();
      await e.waitForTimeout(500);
      await shot(e, 'booker-notified', { marks: [{ target: '.notification-chat-menu.show' }] });
    },
  },
  'UC-48': {
    async run({ navigating, as, shot, withConfirm }) {
      const m = await as('manager');
      await m.goto(`${M}/bookings/manage?trip=${encodeURIComponent('')}`);
      const form = m.locator('form[action$="/manager-cancel"]').first();
      await form.locator('input[name=reason], textarea[name=reason]').fill('طلب صاحب الحجز الإلغاء هاتفيًا.');
      await shot(m, 'cancel-reason', { marks: [{ target: form }] });
      await withConfirm(m, form.locator('button'), 'cancel-confirm');
      await shot(m, 'cancelled', { marks: [{ target: '.alert' }] });
    },
  },
  'UC-49': {
    async run({ navigating, as, shot, submit, withConfirm }) {
      const m = await as('manager');
      await m.goto(`${M}/trips/${T.mergeTarget}`);
      await shot(m, 'merge-link', { marks: [{ target: `a[href$="/trips/${T.mergeTarget}/merge"]` }] });
      await m.goto(`${M}/trips/${T.mergeTarget}/merge`);
      await shot(m, 'candidates', { marks: [{ target: '[data-merge-candidates]' }], full: true });
      await m.locator(`[data-merge-candidate="${T.mergeSource}"] input[name="sources[]"]`).check();
      await submit(m, '[data-merge-preview-button]');
      await shot(m, 'preview', { marks: [{ target: '[data-merge-stops]' }, { target: '[data-merge-loads]' }, { target: '[data-merge-extra-minutes]' }], full: true });
      await m.fill('#merge-reason', 'رحلتان إلى المدينة الرياضية بفارق نصف ساعة؛ تكفي حافلة واحدة.');
      await shot(m, 'reason', { marks: [{ target: '#merge-reason' }, { target: '[data-merge-confirm]' }] });
      await withConfirm(m, '[data-merge-confirm] button.btn-success', 'merge-confirm');
      await shot(m, 'merged', { marks: [{ target: '.alert' }, { target: '#trip-merges' }], full: true });
      await m.goto(`${M}/trips/${T.mergeSource}`);
      await shot(m, 'source-merged', { marks: [{ target: '[data-merged-into]' }] });
    },
  },
  'UC-50': {
    async run({ navigating, as, shot, withConfirm }) {
      const m = await as('manager');
      await m.goto(`${M}/trips/${T.target}#trip-merges`);
      const row = m.locator('[data-merge-row]').first();
      await row.locator('input[name=reason], textarea[name=reason]').fill('الحافلة الكبيرة مطلوبة لنشاط آخر.');
      await shot(m, 'revert', { marks: [{ target: row }], clip: '#trip-merges' });
      await withConfirm(m, row.locator('[data-merge-revert] button, button').last(), 'revert-confirm');
      await shot(m, 'reverted', { marks: [{ target: '.alert' }], full: true });
    },
  },

  // ------------------------------------------------------------------ chapter 7: execution
  'UC-51': {
    async run({ navigating, as, shot, withConfirm }) {
      const m = await as('manager');
      await m.goto(`${M}/trips/${T.late}#trip-execution`);
      await shot(m, 'execution-panel', { marks: [{ target: '[data-execution-record="departure"]' }], clip: '#trip-execution' });
      const depart = m.locator('[data-execution-record="departure"]').first();
      await depart.locator('input[name=at]').fill('2026-12-15 08:55');
      await withConfirm(m, depart.locator('button'), 'start-confirm');
      await shot(m, 'started', { marks: [{ target: '.alert' }], clip: '#trip-execution' });
      const arrive = m.locator('[data-execution-record="arrival"]').first();
      await withConfirm(m, arrive.locator('button'), 'arrive-confirm');
      await shot(m, 'completed', { marks: [{ target: '.alert' }] });
      await m.goto(`${M}/trips/${T.running}#trip-execution`);
      await shot(m, 'running-trip', { clip: '#trip-execution' });
    },
  },
  'UC-52': {
    async run({ navigating, as, shot, withConfirm, submit }) {
      const m = await as('manager');
      await m.goto(`${M}/trips/${T.running}#trip-execution`);
      const line = m.locator('[data-execution-booking]').filter({ has: m.locator('form[action*="/no-show"]') }).first();
      await shot(m, 'no-show-button', { marks: [{ target: line.locator('form[action*="/no-show"] button') }], clip: '#trip-execution' });
      await withConfirm(m, line.locator('form[action*="/no-show"] button'), 'no-show-confirm');
      await shot(m, 'no-show', { marks: [{ target: '.alert' }], clip: '#trip-execution' });
      const revoke = m.locator('form[action*="/revoke-no-show"]').first();
      await revoke.locator('input[name=reason]').fill('حضر الراكب متأخرًا وصعد من المحطة التالية.').catch(() => {});
      await shot(m, 'revoke', { marks: [{ target: revoke }], clip: '#trip-execution' });
      await submit(m, revoke.locator('button'));
      await shot(m, 'revoked', { marks: [{ target: '.alert' }] });
    },
  },
  'UC-53': {
    async run({ navigating, as, shot, submit }) {
      const m = await as('manager');
      await m.goto(`${M}/trips/${T.running}#trip-execution`);
      const details = m.locator('#trip-execution details').first();
      await details.locator('summary').click();
      const form = details.locator('form[data-execution-correct]');
      await form.locator('input[name=at]').fill('2026-12-15 08:31');
      await form.locator('input[name=reason]').fill('سُجّل الانطلاق متأخرًا دقيقتين؛ الوقت الصحيح من سجل البوابة.').catch(() => {});
      await shot(m, 'correction', { marks: [{ target: form }], clip: '#trip-execution' });
      await submit(m, form.locator('button'));
      await shot(m, 'corrected', { marks: [{ target: '.alert' }], clip: '#trip-execution' });
    },
  },
  'UC-54': {
    async run({ navigating, as, shot, submit, withConfirm }) {
      const m = await as('manager');
      await m.goto(`${M}/trips/${T.main}?booker_search=${encodeURIComponent('موظف')}#trip-execution`);
      await shot(m, 'booker-search', { marks: [{ target: 'input[name=booker_search]' }, { target: '#exec-booker' }], clip: '[data-manager-booking]' });
      await m.selectOption('#exec-mode', 'on_behalf');
      await m.selectOption('#exec-booker', { index: 1 });
      await m.selectOption('#exec-pickup', { index: 0 });
      await m.selectOption('#exec-dropoff', { index: 0 });
      await m.fill('#exec-pax', '1');
      await shot(m, 'on-behalf', { marks: [{ target: '#exec-mode' }, { target: '#exec-booker' }, { target: '#exec-pickup' }, { target: '#exec-dropoff' }, { target: '#exec-pax' }], clip: '[data-manager-booking]' });
      await submit(m, '[data-manager-booking] button.btn-success');
      await shot(m, 'on-behalf-saved', { marks: [{ target: '.alert' }] });
      await m.goto(`${M}/trips/${T.running}#trip-execution`);
      await m.selectOption('#exec-mode', 'walk_in');
      await m.fill('#exec-pax', '1');
      await m.fill('#exec-note', 'متطوّع انضم من البوابة، هاتفه 0790000301');
      await shot(m, 'walk-in', { marks: [{ target: '#exec-mode' }, { target: '#exec-note' }, { target: '#exec-pickup' }], clip: '[data-manager-booking]' });
      await submit(m, '[data-manager-booking] button.btn-success');
      await shot(m, 'walk-in-departed-stop', { marks: [{ target: '.alert-danger, .invalid-feedback:visible' }] });
      await m.selectOption('#exec-mode', 'walk_in');
      const lastPick = (await m.locator('#exec-pickup option').count()) - 1;
      await m.selectOption('#exec-pickup', { index: lastPick });
      const lastDrop = (await m.locator('#exec-dropoff option').count()) - 1;
      await m.selectOption('#exec-dropoff', { index: lastDrop });
      await m.fill('#exec-pax', '1');
      await m.fill('#exec-note', 'متطوّع انضم من البوابة، هاتفه 0790000301');
      await submit(m, '[data-manager-booking] button.btn-success');
      await shot(m, 'walk-in-saved', { marks: [{ target: '[data-execution-booking]:has(form[action$="/cancel"])' }] });
      const cancel = m.locator('form[action*="/execution/bookings/"][action$="/cancel"]').first();
      await cancel.locator('input[name=reason]').fill('أُدخل الحجز بالخطأ.').catch(() => {});
      await withConfirm(m, cancel.locator('button'), 'cancel-confirm');
      await shot(m, 'cancelled', { marks: [{ target: '.alert-success' }] });
    },
  },

  // ------------------------------------------------------------------ chapter 8: driver workspace, settings
  'UC-58': {
    async run({ navigating, as, shot, withConfirm }) {
      const d = await as('driver');
      await d.goto('/dashboard');
      const items = await openMovementMenu(d);
      await shot(d, 'workspace-absent', { marks: [{ target: items }], note: 'driver self-service off' });
      await d.goto(`${M}/driver`);
      await shot(d, 'workspace-refused', { note: 'driver self-service off' });
      const m = await as('manager');
      await m.goto(`${M}/settings`);
      await shot(m, 'settings-off', { marks: [{ target: '[data-current-state]' }, { target: '[data-movement-settings] form button' }] });
      await withConfirm(m, '[data-movement-settings] form button', 'turn-on-confirm');
      await shot(m, 'settings-on', { marks: [{ target: '.alert' }, { target: '[data-current-state]' }] });
    },
  },
  'UC-55': {
    async run({ navigating, as, shot, withConfirm }) {
      const m = await as('manager');
      await m.goto(`${M}/settings`);
      await withConfirm(m, '[data-movement-settings] form button', 'self-service-on');
      const d = await as('driver');
      await d.goto('/dashboard');
      const items = await openMovementMenu(d);
      await shot(d, 'workspace-item', { marks: [{ target: items.locator(`a[href$="/movement/driver"]`) }] });
      await d.goto(`${M}/driver`);
      await shot(d, 'my-trips', { marks: [{ target: '[data-driver-trip]' }], full: true });
      const dm = await as('driver', { mobile: true });
      await dm.goto(`${M}/driver`);
      await shot(dm, 'my-trips', { again: true, full: true });
    },
  },
  'UC-56': {
    async run({ navigating, as, shot, submit, withConfirm }) {
      const m = await as('manager');
      await m.goto(`${M}/settings`);
      await withConfirm(m, '[data-movement-settings] form button', 'self-service-on');
      const d = await as('driver');
      await d.goto(`${M}/driver/trips/${T.main}`);
      await shot(d, 'trip', { marks: [{ target: 'form[action$="/acknowledge"] button' }, { target: 'a[href*="google.com/maps"]' }], full: true });
      const dm = await as('driver', { mobile: true });
      await dm.goto(`${M}/driver/trips/${T.main}`);
      await shot(dm, 'trip', { again: true, full: true });
      await submit(d, 'form[action$="/acknowledge"] button');
      await shot(d, 'acknowledged', { marks: [{ target: '.alert' }] });
    },
  },
  'UC-57': {
    async run({ navigating, as, shot, withConfirm }) {
      const m = await as('manager');
      await m.goto(`${M}/settings`);
      await withConfirm(m, '[data-movement-settings] form button', 'self-service-on');
      const d = await as('driver2');
      await d.goto(`${M}/driver/trips/${T.running}`);
      await shot(d, 'running-trip', { marks: [{ target: '[data-driver-record]' }], full: true });
      const dm = await as('driver2', { mobile: true });
      await dm.goto(`${M}/driver/trips/${T.running}`);
      await shot(dm, 'running-trip', { again: true, full: true });
      const noShow = d.locator('form[action*="/no-show"] button').first();
      await withConfirm(d, noShow, 'no-show-confirm');
      await shot(d, 'no-show', { marks: [{ target: '.alert' }] });
      const record = d.locator('[data-driver-record]').first();
      await withConfirm(d, record.locator('button'), 'record-confirm');
      await shot(d, 'recorded', { marks: [{ target: '.alert' }], full: true });
      await dm.goto(`${M}/driver/trips/${T.running}`);
      await shot(dm, 'recorded', { again: true, full: true });
    },
  },

  // ------------------------------------------------------------------ chapter 9: reports
  'UC-59': {
    async run({ navigating, as, shot }) {
      const m = await as('manager');
      await m.goto(`${M}/reports`);
      await shot(m, 'reports', { marks: [{ target: '[data-movement-reports]' }] });
      for (const report of ['trips', 'vehicles', 'seats', 'drivers', 'cancellations']) {
        await m.goto(`${M}/reports/${report}?from=2026-12-01&to=2026-12-31`);
        await shot(m, report, { marks: [{ target: '[data-report-filters]' }, { target: '[data-report-totals]' }], full: true });
      }
    },
  },
  'UC-60': {
    async run({ navigating, as, shot, log }) {
      const m = await as('manager');
      await m.goto(`${M}/reports/trips?from=2026-12-01&to=2026-12-31`);
      await shot(m, 'export-button', { marks: [{ target: '[data-report-export]' }] });
      const [download] = await Promise.all([m.waitForEvent('download'), m.locator('[data-report-export]').first().click()]);
      const path = await download.path();
      const fs = await import('node:fs');
      const csv = fs.readFileSync(path, 'utf8').split('\n').slice(0, 6).join('\n');
      log({ note: 'csv-head', file: download.suggestedFilename(), csv });
      await m.evaluate(({ name, csv }) => {
        document.body.innerHTML = `<div dir="ltr" style="font:14px monospace;padding:24px"><div style="font:600 15px sans-serif;margin-bottom:12px">${name}</div><pre style="white-space:pre-wrap;background:#f6f8fa;border:1px solid #ddd;padding:16px;border-radius:6px"></pre></div>`;
        document.querySelector('pre').textContent = csv;
      }, { name: download.suggestedFilename(), csv });
      await shot(m, 'csv-content', { note: 'first lines of the downloaded CSV' });
    },
  },
  'UC-61': {
    async run({ navigating, as, shot }) {
      const x = await as('executive');
      await x.goto('/dashboard');
      const items = await openMovementMenu(x);
      await shot(x, 'executive-menu', { marks: [{ target: items }] });
      await x.goto(`${M}/reports/vehicles?from=2026-12-01&to=2026-12-31`);
      await shot(x, 'anonymised-vehicles', { marks: [{ target: '[data-report-table]' }], full: true });
      await x.goto(`${M}/reports/drivers?from=2026-12-01&to=2026-12-31`);
      await shot(x, 'anonymised-drivers', { marks: [{ target: '[data-report-table]' }], full: true });
      await x.goto(`${M}/trips`);
      await shot(x, 'no-planner-access', { note: 'executive manager opening the trips list' });
    },
  },
};
