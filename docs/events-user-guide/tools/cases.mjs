// Use cases for the bazaars & Ramadan iftars user guide: one entry per UC, in guide order.
// Each: { hidden?: true, dir?: 'UC-xx', firstStep?: n, run: async (h) => {} }
// h = { as, shot, submit, navigating, confirmDialog, withConfirm, settle, log, BASE } (see docs/guide-tools/capture.mjs).
//
// Demo data: EventsGuideDemoSeeder (bazaars, in this order) and RamadanIftarDemoSeeder (iftars DEMO-RAMADAN-01 … 10).

export const PASSWORD = 'Demo@2026';
export const USERS = {
  relations: 'ramadan.demo.relations_officer@zaha.invalid',
  supervisor: 'ramadan.demo.supervisor@zaha.invalid',
  coordinator: 'ramadan.demo.branch_coordinator@zaha.invalid',
  manager: 'ramadan.demo.relations_manager@zaha.invalid',
  executive: 'ramadan.demo.executive_manager@zaha.invalid',
  followup: 'followup@events-demo.test',
  manager2: 'manager2@events-demo.test',
  admin: 'admin@events-demo.test',
};

/** Bazaar ids: draft, submitted, approved, executing (pending discount), post_execution, verified, completed. */
export const B = { draft: 1, submitted: 2, approved: 3, executing: 4, post: 5, verified: 6, completed: 7 };
/** Iftar ids by demo key: 01 draft … 09 closed, 10 = draft version 2 of 04. */
export const I = { draft: 1, pending: 2, inProgress: 3, approved: 4, executing: 5, executed: 6, monitored: 7, monitorApproved: 8, closed: 9, changeable: 11 };
// 11 = '[DEMO-EVENTS] إفطار قابل لطلب تعديل' (EventsGuideDemoSeeder): approved, not started, no newer version.

const BZ = '/dashboard/events/bazaars';
const IF = '/dashboard/events/ramadan/iftars';
const side = (p, text) => p.locator('.side-item a', { hasText: text }).first();
const card = (p, text) => p.locator('.card', { hasText: text }).last();
const btn = (p, text) => p.locator('button, a.btn', { hasText: text }).first();

export const CASES = {
  // ------------------------------------------------------------------ chapter 1: bazaars, relations officer
  'UC-01': {
    async run({ as, shot }) {
      const p = await as('relations');
      await p.goto(BZ);
      await shot(p, 'list', { marks: [{ target: side(p, 'البازارات') }, { target: btn(p, 'إضافة بازار') }, { target: p.getByText('تصفية البازارات').first() }, { target: p.locator('a', { hasText: 'عرض التفاصيل' }).first() }] });
      const calendar = p.locator('a, button', { hasText: 'تقويم' }).first();
      if (await calendar.count()) {
        await calendar.click();
        await p.waitForTimeout(500);
        await shot(p, 'calendar', { marks: [{ target: calendar }] });
      }
    },
  },
  'UC-02': {
    async run({ as, shot }) {
      const p = await as('relations');
      await p.goto(`${BZ}/create`);
      await shot(p, 'header', { marks: [{ target: p.locator('h1, h2').first() }, { target: p.getByText('التخطيط').first() }] });
      await p.fill('input[name="name"]', 'بازار الربيع (تجريبي)');
      await shot(p, 'info-location', { clip: p.locator('form').first(), marks: [{ target: 'input[name="name"]' }, { target: p.getByText('مكان البازار').first() }, { target: p.getByText('الفئات المستهدفة').first() }] });
      const toggle = p.locator('.form-switch input, input[type=checkbox][role=switch]').first();
      await shot(p, 'needs', { clip: card(p, 'احتياجات التنفيذ'), marks: [{ target: toggle }] });
      await shot(p, 'tables', { clip: card(p, 'حجوزات الطاولات'), marks: [{ target: p.locator('.rental-type').first() }, { target: p.locator('.rental-amount').first() }, { target: p.locator('.liaison-select').first() }] });
      await shot(p, 'actions', { marks: [{ target: p.locator('button[value="draft"]') }, { target: p.locator('button[value="submit"]') }] });
    },
  },
  'UC-03': {
    async run({ as, shot, submit }) {
      const p = await as('relations');
      await p.goto(`${BZ}/${B.draft}`);
      await shot(p, 'details', { full: true, marks: [{ target: btn(p, 'تعديل') }, { target: p.locator('form button', { hasText: 'إرسال' }).first() }] });
      await submit(p, p.locator('form button', { hasText: 'إرسال' }).first());
      await shot(p, 'submitted', { marks: [{ target: p.locator('.alert-success').first() }, { target: p.getByText('الحالة:').first() }] });
    },
  },
  'UC-04': {
    async run({ as, shot, submit }) {
      const p = await as('relations');
      await p.goto(`${BZ}/${B.approved}/execution`);
      await shot(p, 'header', { marks: [{ target: p.locator('h1').first() }] });
      const t = p.locator('.card').filter({ hasText: 'الطاولة رقم 1' }).first();
      await t.locator('select[name$="[paid]"], select[name*="is_paid"]').first().selectOption({ index: 0 }).catch(() => {});
      await t.locator('select[name*="discount"]').first().selectOption({ index: 1 }).catch(() => {});
      await t.locator('input[name*="discount"][name*="amount"], input[placeholder="قيمة الخصم"]').first().fill('5').catch(() => {});
      await t.locator('input[placeholder="سبب الخصم"]').first().fill('مستأجرة من الأسر المحتاجة.').catch(() => {});
      await shot(p, 'table', { clip: t, marks: [{ target: t.locator('select[name$="[was_booked]"]') }, { target: t.locator('select[name$="[actual_renter_matches]"]') }, { target: t.locator('select[name$="[material_matches]"]') }, { target: t.getByText('طلب خصم').first() }] });
      await shot(p, 'buttons', { marks: [{ target: btn(p, 'حفظ التنفيذ') }, { target: btn(p, 'إرسال ما بعد التنفيذ') }] });
      await submit(p, btn(p, 'حفظ التنفيذ'));
      await shot(p, 'saved', { marks: [{ target: p.locator('.alert-success').first() }] });
    },
  },

  // ------------------------------------------------------------------ chapter 2: bazaars, review chain
  'UC-05': {
    async run({ as, shot, submit }) {
      const p = await as('supervisor');
      await p.goto(`${BZ}/${B.submitted}`);
      const decision = card(p, 'اعتماد رئيس الفرع');
      await decision.locator('textarea[name="note"]').fill('معتمد، يرجى تأكيد ضباط الارتباط قبل يومين.');
      await shot(p, 'decision', { marks: [{ target: decision.locator('textarea') }, { target: decision.locator('button[value="approve"]') }, { target: decision.locator('button[value="return"]') }, { target: decision.locator('button[value="reject"]') }] });
      await submit(p, decision.locator('button[value="approve"]'));
      await shot(p, 'approved', { marks: [{ target: p.locator('.alert-success').first() }, { target: p.getByText('الحالة:').first() }] });
    },
  },
  'UC-06': {
    async run({ as, shot, submit }) {
      const p = await as('supervisor');
      await p.goto(`${BZ}/${B.executing}`);
      const box = p.locator('form', { has: p.locator('input[name="decision_note"]') }).first();
      await box.locator('input[name="decision_note"]').fill('موافق على الخصم.');
      await shot(p, 'discount', { clip: p.locator('.card', { hasText: 'الخصم' }).filter({ has: box }).last(), marks: [{ target: p.getByText('قيد الانتظار').first() }, { target: box.locator('button[value="approve"]') }, { target: box.locator('button[value="return"]') }, { target: box.locator('button[value="reject"]') }] });
      await submit(p, box.locator('button[value="approve"]'));
      await shot(p, 'decided', { marks: [{ target: p.locator('.alert-success').first() }] });
    },
  },
  'UC-07': {
    async run({ as, shot, submit }) {
      const p = await as('followup');
      await p.goto(`${BZ}/${B.post}`);
      const box = card(p, 'متابعة ومطابقة');
      await box.locator('textarea[name="verification_note"]').fill('طابقت الطاولات المنفذة مع كشف الحجز.');
      await shot(p, 'tables', { full: true, marks: [{ target: p.getByText('الفعلي:').first() }, { target: box }] });
      await shot(p, 'verify', { clip: box, marks: [{ target: box.locator('textarea') }, { target: box.locator('button[value="verify"]') }, { target: box.locator('button[value="return"]') }] });
      await submit(p, box.locator('button[value="verify"]'));
      await shot(p, 'verified', { marks: [{ target: p.locator('.alert-success').first() }, { target: p.getByText('الحالة:').first() }] });
    },
  },
  'UC-08': {
    async run({ as, shot, submit }) {
      const p = await as('supervisor');
      await p.goto(`${BZ}/${B.verified}`);
      const box = card(p, 'الاعتماد النهائي');
      await shot(p, 'close', { marks: [{ target: box.locator('button') }] });
      await submit(p, box.locator('button'));
      await shot(p, 'closed', { marks: [{ target: p.locator('.alert-success').first() }, { target: p.getByText('الحالة:').first() }] });
    },
  },

  // ------------------------------------------------------------------ chapter 3: iftars, planning
  'UC-09': {
    async run({ as, shot, submit }) {
      const p = await as('manager2');
      await p.goto(`${IF}/create`);
      await shot(p, 'guidance', { marks: [{ target: p.locator('h1, h2').first() }, { target: p.getByText('يرجى قراءة').first() }] });
      const check = p.locator('input[name="accept_guidance"]');
      await check.check();
      await shot(p, 'accept', { marks: [{ target: check }, { target: btn(p, 'قبول الإرشادات') }] });
      await submit(p, btn(p, 'قبول الإرشادات'));
      await shot(p, 'form-opens', { marks: [{ target: p.locator('h1, h2').first() }] });
    },
  },
  'UC-10': {
    async run({ as, shot }) {
      const p = await as('relations');
      await p.goto(IF);
      await shot(p, 'list', { marks: [{ target: side(p, 'الإفطارات الرمضانية') }, { target: p.locator('a.btn', { hasText: 'إضافة' }).first() }, { target: p.locator('form').first() }] });
      await p.goto(`${IF}/calendar`);
      await shot(p, 'calendar', {});
    },
  },
  'UC-11': {
    async run({ as, shot }) {
      const p = await as('relations');
      await p.goto(`${IF}/create`);
      await shot(p, 'form', { full: true });
    },
  },
  'UC-12': {
    async run({ as, shot, submit }) {
      const p = await as('relations');
      await p.goto(`${IF}/${I.draft}`);
      await shot(p, 'workspace', { full: true, marks: [{ target: p.getByText('التخطيط').first() }, { target: p.locator('form[action$="/submit"] button').first() }] });
      await submit(p, p.locator('form[action$="/submit"] button').first());
      // Current behaviour: after sending, the app opens the dashboard instead of the iftar (documented in the chapter).
      await shot(p, 'after-submit', { marks: [{ target: p.locator('a', { hasText: 'DEMO-RAMADAN-01' }).first() }] });
    },
  },

  // ------------------------------------------------------------------ chapter 4: iftars, approval and changes
  'UC-13': {
    async run({ as, shot, submit }) {
      const p = await as('supervisor');
      await p.goto('/dashboard/events/ramadan/approvals');
      await shot(p, 'inbox', { marks: [{ target: side(p, 'اعتمادات الخطط') }, { target: p.locator('tr', { hasText: 'DEMO-RAMADAN-03' }).locator('a, button').first() }] });
      await p.goto(`/dashboard/events/ramadan/approvals/${I.inProgress}`);
      await p.locator('textarea[name="comment"]').first().fill('الخطة مكتملة، يرجى مراجعة عدد المتطوعين.');
      await shot(p, 'decision', { full: true, marks: [{ target: p.locator('textarea[name="comment"]').first() }, { target: p.locator('button[value="approved"]').first() }, { target: p.locator('button[value="changes_requested"], button[value="returned"]').first() }] });
      await submit(p, p.locator('button[value="approved"]').first());
      await shot(p, 'next-step', { marks: [{ target: p.locator('.alert').first() }] });
    },
  },
  'UC-14': {
    async run({ as, shot, submit }) {
      // The branch head approves DEMO-RAMADAN-03; the request moves to the branch coordinator.
      const sup = await as('supervisor');
      await sup.goto(`/dashboard/events/ramadan/approvals/${I.inProgress}`);
      await submit(sup, sup.locator('button[value="approved"]').first());
      const p = await as('relations');
      await p.goto(`${IF}/${I.inProgress}`);
      const flow = p.locator('.card', { has: p.locator('.card-header, h2, h3, h5', { hasText: 'سير الاعتماد' }) }).last();
      await shot(p, 'workflow', { clip: flow, marks: [{ target: flow.getByText('اعتماد رئيس الفرع').first() }] });
      const c = await as('coordinator');
      await c.goto('/dashboard/events/ramadan/approvals');
      await shot(c, 'inbox-coordinator', { marks: [{ target: c.locator('tr', { hasText: 'DEMO-RAMADAN-03' }).first() }] });
    },
  },
  'UC-15': {
    async run({ as, shot, submit }) {
      const p = await as('relations');
      await p.goto(`${IF}/${I.changeable}/change-request`);
      await p.locator('textarea[name="reason"]').fill('تغيير موعد الإفطار بسبب تزامنه مع نشاط آخر في المركز.');
      await shot(p, 'request', { marks: [{ target: 'textarea[name="reason"]' }, { target: btn(p, 'طلب') }] });
      await submit(p, p.locator('form button.btn-primary').last());
      await shot(p, 'requested', { marks: [{ target: p.locator('.alert').first() }] });
      // First review step: the branch head (then the branch coordinator, relations manager and executive manager).
      const m = await as('supervisor');
      await m.goto('/dashboard/events/ramadan/change-requests');
      await shot(m, 'reviews', { marks: [{ target: m.locator('tr', { hasText: 'DEMO-EVENTS' }).locator('a, button').first() }] });
      const open = m.locator('a[href*="/change-requests/"]').first();
      if (await open.count()) {
        await open.click();
        await m.waitForLoadState();
        await shot(m, 'review', { full: true, marks: [{ target: m.locator('button[value="approved"]').first() }, { target: m.locator('button[value="rejected"]').first() }] });
      }
    },
  },

  // ------------------------------------------------------------------ chapter 5: iftars, execution, monitoring, closure
  'UC-16': {
    async run({ as, shot, submit }) {
      const p = await as('relations');
      await p.goto(`${IF}/${I.changeable}/execution`);
      await shot(p, 'start', { marks: [{ target: btn(p, 'بدء التنفيذ') }] });
      await p.goto(`${IF}/${I.executing}/execution`);
      await shot(p, 'execution', { full: true, marks: [{ target: 'input[name="actual_date"]' }, { target: p.locator('button[name="submit_for_monitoring"]') }] });
    },
  },
  'UC-17': {
    async run({ as, shot, submit }) {
      const p = await as('followup');
      await p.goto('/dashboard');
      await shot(p, 'sidebar', { marks: [{ target: side(p, 'إفطارات بانتظار المتابعة') }, { target: side(p, 'بازارات بانتظار المتابعة') }] });
      await p.goto(`${IF}/${I.executed}/monitoring`);
      await p.selectOption('select[name="monitoring_method_id"]', { index: 1 });
      await p.locator('textarea[name="general_notes"]').fill('حضور منظم، والوجبات وصلت في الموعد.');
      const rows = p.locator('select[name$="[match_status]"]');
      for (let i = 0; i < await rows.count(); i++) await rows.nth(i).selectOption({ label: 'مطابق' }).catch(() => {});
      // One mismatch: the attendance was 83 of 85 planned. A mismatch needs a note before sending.
      await rows.first().selectOption({ label: 'غير مطابق' });
      await p.locator('input[name$="[note]"], textarea[name$="[note]"]').first().fill('تغيّب طفلان بسبب المرض.');
      await shot(p, 'report', { marks: [{ target: 'select[name="monitoring_method_id"]' }, { target: 'textarea[name="general_notes"]' }] });
      await shot(p, 'checks', { clip: card(p, 'التحققات الميدانية'), marks: [{ target: rows.first() }, { target: p.locator('input[name$="[note]"], textarea[name$="[note]"]').first() }] });
      await submit(p, p.locator('button', { hasText: 'إرسال' }).last());
      await shot(p, 'submitted', { marks: [{ target: p.locator('.alert').first() }] });
    },
  },
  'UC-18': {
    async run({ as, shot, submit }) {
      const p = await as('supervisor');
      await p.goto('/dashboard/events/ramadan/monitoring-reviews');
      const review = p.locator('tr', { hasText: 'DEMO-RAMADAN-07' }).locator('a, button').first();
      await shot(p, 'list', { marks: [{ target: review }] });
      await review.click();
      await p.waitForLoadState();
      await shot(p, 'review', { full: true, marks: [{ target: p.locator('button[value="approved"]').first() }, { target: p.locator('button[value="returned"]').first() }] });
      await submit(p, p.locator('button[value="approved"]').first());
      await shot(p, 'approved', { marks: [{ target: p.getByText('لا توجد تقارير متابعة').first() }] });
    },
  },
  'UC-19': {
    async run({ as, shot, submit, settle }) {
      const p = await as('supervisor');
      await p.goto(`${IF}/${I.monitorApproved}`);
      const open = p.locator('button[data-bs-target="#closeRamadanIftarModal"]');
      await shot(p, 'workspace', { marks: [{ target: open }] });
      await open.click();
      const modal = p.locator('#closeRamadanIftarModal.show');
      await modal.waitFor();
      await p.waitForTimeout(400);
      const confirm = modal.locator('form button');
      await shot(p, 'modal', { marks: [{ target: confirm }] });
      await submit(p, confirm);
      await shot(p, 'closed', { marks: [{ target: p.locator('.alert').first() }] });
    },
  },

  // ------------------------------------------------------------------ chapter 6: admin
  'UC-20': {
    async run({ as, shot }) {
      const p = await as('admin');
      await p.goto('/dashboard/events/ramadan/admin');
      await shot(p, 'settings', { full: true });
      await p.goto('/dashboard/admin/ramadan-reference-data');
      await shot(p, 'reference', { full: true });
    },
  },
};
