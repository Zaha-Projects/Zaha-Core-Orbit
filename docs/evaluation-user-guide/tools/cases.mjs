// Use cases for the evaluation & follow-up user guide: one entry per UC, in guide order.
// Each: { hidden?: true, dir?: 'UC-xx', firstStep?: n, run: async (h) => {} }
// h = { as, shot, submit, navigating, confirmDialog, withConfirm, settle, log, BASE } (see docs/guide-tools/capture.mjs).
//
// Ids of the demo records (EvaluationDemoSeeder creates them in this order after the base seeders, which add one
// showcase activity with id 1).
export const PASSWORD = 'Demo@2026';
export const USERS = {
  followup: 'followup@evaluation-demo.test', evaluator: 'evaluator@evaluation-demo.test', viewer: 'viewer@evaluation-demo.test',
  relations: 'relations@evaluation-demo.test', manager: 'manager@evaluation-demo.test', admin: 'admin@evaluation-demo.test',
};
export const A = { paint: 2, poetry: 3, books: 4, health: 5, quran: 6, clean: 7, chess: 8 };
export const PRE = { books: 1 };
export const EV = { clean: 1, chess: 2 };
export const BR = { main: 1 };

const side = (p, text) => p.locator('.side-item a', { hasText: text }).first();
const bell = (p) => p.locator('.topbar-notification-btn, a.nxl-head-link[data-bs-toggle="dropdown"]').filter({ visible: true }).first();
const section = (p, key) => p.locator(`[data-post-execution="${key}"]`);

/** Fills the post-execution evaluation form of the ready activity (UC-05 … UC-08). */
async function fillEvaluation(p, { questions = true, satisfaction = true, conformity = true, impact = true, departments = true } = {}) {
  if (questions) {
    const scores = [9, 8, 9, 8, 7, 9, 8, 9, 10, 9];
    const inputs = p.locator('input[name^="answers["][name$="[score]"]');
    for (let i = 0; i < await inputs.count(); i++) await inputs.nth(i).fill(String(scores[i % scores.length]));
  }
  if (satisfaction) {
    await p.fill('#satisfaction-service_recipients-percent', '90');
    await p.fill('#satisfaction-service_recipients-respondents', '28');
    await p.selectOption('#satisfaction-service_recipients-method', 'electronic');
    await p.check('#satisfaction-partners-na');
    await p.fill('#satisfaction-employees-percent', '85');
    await p.selectOption('#satisfaction-employees-method', 'paper');
    await p.fill('#attendance-suitable', '40');
  }
  if (conformity) {
    await p.selectOption('#conformity-location', 'as_planned');
    await p.selectOption('#conformity-target_group', 'partial');
    await p.fill('#conformity-notes', 'حضر عدد من أولياء الأمور مع الأطفال.');
  }
  if (impact) {
    await p.fill('#impact-percent', '80');
    await p.fill('#impact-notes', 'ارتفاع عدد الحفظة المسجلين في الحلقات بعد المسابقة.');
  }
  if (departments) {
    const selects = p.locator('select[name^="departments["]');
    for (let i = 0; i < await selects.count(); i++) {
      const s = selects.nth(i);
      if (!(await s.inputValue())) await s.selectOption({ index: 1 });
    }
  }
}

export const CASES = {
  'UC-00': {
    hidden: true,
    async run({ as, shot }) {
      const pages = {
        followup: ['/dashboard/followup', `/dashboard/evaluations/${EV.clean}`],
        evaluator: ['/dashboard/pre-evaluations', '/dashboard/branch-scorecard'],
        viewer: ['/dashboard', '/dashboard/evaluations'],
        relations: [`/dashboard/evaluations/${EV.clean}`],
      };
      for (const [user, urls] of Object.entries(pages)) {
        const p = await as(user);
        for (const url of urls) {
          await p.goto(url);
          await shot(p, `${user}${url.replace(/[^a-z0-9]+/gi, '-')}`, { full: true });
        }
      }
    },
  },

  // ------------------------------------------------------------------ chapter 1: follow-up officer
  'UC-01': {
    async run({ as, shot }) {
      const p = await as('followup');
      await p.goto('/dashboard/followup');
      await shot(p, 'sidebar', { marks: [{ target: side(p, 'لوحة التحكم') }, { target: side(p, 'الخطط الشهرية') }, { target: side(p, 'بانتظار التقييم') }, { target: side(p, 'التقييمات السابقة') }] });
      await shot(p, 'counters', { marks: [{ target: p.locator('.card, section', { hasText: 'جميع خطط الفرع' }).filter({ hasText: 'تم التقييم' }).last() }] });
      await shot(p, 'needs-action', { marks: [{ target: p.locator('section, .card', { hasText: 'تحتاج إلى إجراء' }).last() }, { target: p.locator('a', { hasText: 'مراجعة البيانات' }).first() }, { target: p.locator('section, .card', { hasText: 'أحدث التقييمات' }).last() }] });
    },
  },
  'UC-02': {
    async run({ as, shot }) {
      const p = await as('followup');
      await p.goto('/dashboard/followup/monthly-plans');
      await shot(p, 'calendar', { marks: [{ target: p.locator('h1, h2, h3').first() }] });
      await p.goto(`/dashboard/followup/monthly-plans/${A.health}`);
      await shot(p, 'plan-details', { full: true, marks: [{ target: p.getByText('عدد الحضور الفعلي').first() }, { target: p.getByText('المهام المنجزة').first() }] });
    },
  },
  'UC-03': {
    async run({ as, shot }) {
      const p = await as('followup');
      await p.goto('/dashboard/followup/awaiting-evaluation');
      await shot(p, 'list', { marks: [{ target: p.locator('tr, .card, article', { hasText: 'يوم صحي مجتمعي' }).last() }, { target: p.locator('tr, .card, article', { hasText: 'مسابقة حفظ القرآن' }).last() }] });
    },
  },
  'UC-04': {
    async run({ as, shot, submit }) {
      const p = await as('followup');
      await p.goto(`/dashboard/evaluations/activities/${A.health}/verification`);
      await shot(p, 'overview', { marks: [{ target: p.locator('h1').first() }, { target: p.getByText('تقدم مراجعة البيانات').first() }] });
      const item = p.locator('article, .verification-item, .card', { hasText: 'عدد الحضور الفعلي — الفريق رقم 2' }).last();
      const status = item.locator('select[name$="[status]"]');
      await status.selectOption('incorrect');
      await status.dispatchEvent('change');
      await p.waitForTimeout(300);
      await item.locator('input[name$="[corrected_value]"]').fill('2');
      await item.locator('input[name$="[note]"]').fill('حسب كشف الحضور الموقّع حضر عضوان.');
      await shot(p, 'incorrect-value', { marks: [{ target: status }, { target: item.locator('input[name$="[corrected_value]"]') }, { target: item.locator('input[name$="[note]"]') }] });
      await shot(p, 'save-bar', { marks: [{ target: p.locator('button[type=submit]', { hasText: 'حفظ' }).first() }] });
      await submit(p, p.locator('button[type=submit]', { hasText: 'حفظ' }).first());
      await p.evaluate(() => window.scrollTo(0, 0));
      await shot(p, 'saved', { marks: [{ target: p.locator('.alert-success').first() }, { target: p.locator('.verification-overview__stats .is-incorrect') }] });
    },
  },
  'UC-05': {
    async run({ as, shot }) {
      const p = await as('followup');
      await p.goto(`/dashboard/evaluations/activities/${A.quran}/create`);
      await shot(p, 'header', { marks: [{ target: p.locator('h1').first() }, { target: p.getByText('نسبة اكتمال النموذج').first() }] });
      await fillEvaluation(p, { satisfaction: false, conformity: false, impact: false, departments: false });
      const first = p.locator('input[name^="answers["][name$="[score]"]').first();
      await shot(p, 'question', { marks: [{ target: first }, { target: p.locator('textarea[name^="answers["]').first() }] });
    },
  },
  'UC-06': {
    async run({ as, shot }) {
      const p = await as('followup');
      await p.goto(`/dashboard/evaluations/activities/${A.quran}/create`);
      await fillEvaluation(p, { conformity: false, impact: false, departments: false });
      await shot(p, 'satisfaction', { clip: section(p, 'satisfaction'), marks: [{ target: '#satisfaction-service_recipients-percent' }, { target: '#satisfaction-service_recipients-respondents' }, { target: '#satisfaction-service_recipients-method' }, { target: '#satisfaction-partners-na' }] });
      await shot(p, 'attendance', { clip: section(p, 'attendance'), marks: [{ target: '#attendance-total' }, { target: '#attendance-suitable' }] });
    },
  },
  'UC-07': {
    async run({ as, shot }) {
      const p = await as('followup');
      await p.goto(`/dashboard/evaluations/activities/${A.quran}/create`);
      await fillEvaluation(p, { departments: false });
      await shot(p, 'conformity', { clip: section(p, 'conformity'), marks: [{ target: '#conformity-location' }, { target: '#conformity-target_group' }, { target: section(p, 'conformity').getByText('المخطط:').first() }] });
      await shot(p, 'impact', { clip: section(p, 'impact'), marks: [{ target: '#impact-percent' }, { target: '#impact-notes' }] });
    },
  },
  'UC-08': {
    async run({ as, shot, submit }) {
      const p = await as('followup');
      await p.goto(`/dashboard/evaluations/activities/${A.quran}/create`);
      await fillEvaluation(p, { impact: false });
      const dept = section(p, 'departments');
      await shot(p, 'departments', { clip: dept, marks: [{ target: dept.locator('select[name="departments[invitation_cards][option]"]') }, { target: dept.locator('select[name="departments[volunteers_source][option]"]') }] });
      // Submitting without the impact percentage: the browser blocks it, so remove the required flag to show the server message.
      await p.evaluate(() => document.querySelector('#impact-percent')?.removeAttribute('required'));
      await submit(p, p.locator('button[type=submit]', { hasText: 'اعتماد' }).first());
      await p.evaluate(() => window.scrollTo(0, 0));
      await shot(p, 'error', { marks: [{ target: p.locator('.alert-danger').first() }] });
      await fillEvaluation(p, { questions: true, departments: true });
      await submit(p, p.locator('button[type=submit]', { hasText: 'اعتماد' }).first());
      await shot(p, 'submitted', { marks: [{ target: p.locator('.alert').first() }] });
    },
  },
  'UC-09': {
    async run({ as, shot }) {
      const p = await as('followup');
      await p.goto('/dashboard/followup/evaluations');
      await shot(p, 'previous', { marks: [{ target: p.locator('tr, article, .card', { hasText: 'حملة النظافة البيئية' }).last() }] });
      await p.goto(`/dashboard/evaluations/${EV.clean}`);
      await shot(p, 'result', { marks: [{ target: p.locator('.display-5').first() }, { target: p.getByText('نتيجة التقييم').nth(1) }] });
      const summary = p.locator('[data-post-execution-summary]');
      await summary.evaluate((el) => el.scrollIntoView({ block: 'start' }));
      await p.evaluate(() => window.scrollBy(0, -90));
      await shot(p, 'post-summary', { marks: [{ target: summary.locator('.row').first() }] });
    },
  },

  // ------------------------------------------------------------------ chapter 2: evaluation officer
  'UC-10': {
    async run({ as, shot, navigating }) {
      const p = await as('evaluator');
      await p.goto('/dashboard/pre-evaluations');
      await bell(p).click();
      await p.waitForTimeout(500);
      await shot(p, 'notification', { marks: [{ target: bell(p) }, { target: p.getByText('فعالية بانتظار التقييم القبلي').first() }, { target: p.getByText('فتح الإشعار').first() }] });
      await p.keyboard.press('Escape');
      await p.goto('/dashboard/pre-evaluations');
      await shot(p, 'awaiting', { marks: [{ target: p.locator('.nav-link', { hasText: 'بانتظار' }) }, { target: p.locator('a', { hasText: 'بدء التقييم القبلي' }).first() }, { target: '#pre-branch' }] });
      await navigating(p, () => p.locator('.nav-link', { hasText: 'تم تقييمها' }).click());
      await shot(p, 'done', { marks: [{ target: p.locator('.nav-link', { hasText: 'تم تقييمها' }) }, { target: p.locator('tbody tr').first() }] });
    },
  },
  'UC-11': {
    async run({ as, shot, submit }) {
      const p = await as('evaluator');
      await p.goto(`/dashboard/pre-evaluations/activities/${A.paint}/create`);
      await shot(p, 'planning', { marks: [{ target: p.locator('.card', { hasText: 'بيانات التخطيط' }).first() }] });
      const vol = p.locator('.border.rounded-3', { hasText: 'الفرق التطوعية' }).first();
      await vol.locator('input[value="1"]').first().check();
      await vol.locator('input[type=radio][value="1"]').nth(1).check();
      const corr = p.locator('.border.rounded-3', { hasText: 'مخاطب' }).first();
      await corr.locator('input[value="1"]').first().check();
      await corr.locator('input[name^="need_notes"]').fill('تحتاج الورشة مخاطبة المدارس المجاورة.');
      await shot(p, 'needs', { marks: [{ target: vol.locator('.badge') }, { target: vol.locator('input[value="1"]').first() }, { target: vol.locator('input[type=radio][value="1"]').nth(1) }, { target: corr.locator('.badge') }, { target: corr.locator('input[name^="need_notes"]') }] });
      // Answer the rest as the branch planned (selected → yes, not requested → no; details yes).
      await p.evaluate(() => {
        document.querySelectorAll('input[type=radio]').forEach((r) => {
          const group = document.querySelectorAll(`input[name="${CSS.escape(r.name)}"]`);
          if ([...group].some((g) => g.checked)) return;
          const card = r.closest('.border.rounded-3');
          const requested = card?.querySelector('.badge')?.textContent.includes('طلبه الفرع');
          const want = r.name.startsWith('detail') || requested ? '1' : '0';
          if (r.value === want) r.checked = true;
        });
      });
      await p.selectOption('#target_group_fit', 'very_suitable');
      await p.selectOption('#goals_fit', 'suitable');
      await p.fill('#pre-notes', 'خطة مناسبة؛ يُنصح بمخاطبة المدارس لزيادة الحضور.');
      await shot(p, 'fit', { marks: [{ target: '#target_group_fit' }, { target: '#goals_fit' }, { target: '#pre-notes' }, { target: p.locator('button[type=submit]', { hasText: 'اعتماد التقييم القبلي' }) }] });
      await submit(p, p.locator('button[type=submit]', { hasText: 'اعتماد التقييم القبلي' }));
      await shot(p, 'result', { marks: [{ target: p.locator('.alert').first() }, { target: p.getByText('نسبة التطابق').first() }] });
    },
  },
  'UC-12': {
    async run({ as, shot }) {
      const p = await as('evaluator');
      await p.goto(`/dashboard/pre-evaluations/${PRE.books}`);
      await shot(p, 'show', { full: true, marks: [{ target: p.getByText('نسبة التطابق').first() }] });
    },
  },
  'UC-13': {
    async run({ as, shot }) {
      const p = await as('evaluator');
      await p.goto('/dashboard/evaluation-workflow');
      await shot(p, 'dashboard', { full: true });
    },
  },
  'UC-14': {
    async run({ as, shot, submit }) {
      const p = await as('evaluator');
      await p.goto('/dashboard/branch-scorecard');
      await shot(p, 'period', { marks: [{ target: '#sc-period' }, { target: '#sc-year' }, { target: '#sc-month' }, { target: p.locator('[data-scorecard-period] button') }] });
      await shot(p, 'ranking', { marks: [{ target: p.locator('table thead th', { hasText: 'النتيجة' }) }, { target: p.locator('table tbody tr').first().locator('td').first() }, { target: p.locator('table thead th').nth(4) }] });
      await p.selectOption('#sc-period', 'quarterly');
      await p.locator('#sc-period').dispatchEvent('change');
      await p.waitForTimeout(300);
      await shot(p, 'quarterly', { marks: [{ target: '#sc-period' }, { target: '#sc-quarter' }] });
    },
  },
  'UC-15': {
    async run({ as, shot }) {
      const p = await as('evaluator');
      await p.goto(`/dashboard/branch-scorecard/${BR.main}`);
      await shot(p, 'branch', { full: true });
    },
  },

  // ------------------------------------------------------------------ chapter 3: relations
  'UC-16': {
    async run({ as, shot, submit }) {
      const p = await as('relations');
      await p.goto('/dashboard/evaluations');
      await shot(p, 'list', { marks: [{ target: 'select[name="has_evaluation"]' }, { target: p.locator('tbody a', { hasText: '/10' }).first() }] });
      await p.goto(`/dashboard/evaluations/${EV.clean}`);
      const form = p.locator('[data-evaluation-visibility]');
      await form.locator('select').selectOption('authorized_users');
      await shot(p, 'visibility', { marks: [{ target: form.locator('select') }, { target: form.locator('button') }] });
      await submit(p, form.locator('button'));
      await shot(p, 'visibility-saved', { marks: [{ target: p.locator('.alert-success').first() }] });
    },
  },
  'UC-17': {
    async run({ as, shot }) {
      const p = await as('manager');
      await p.goto('/dashboard/evaluation-forms');
      await shot(p, 'forms', { full: true });
    },
  },

  // ------------------------------------------------------------------ chapter 4: viewer and administrator
  'UC-18': {
    async run({ as, shot }) {
      const p = await as('viewer');
      await p.goto('/dashboard');
      await shot(p, 'sidebar', { marks: [{ target: side(p, 'التقييم القبلي') }, { target: side(p, 'التقييم العام للفروع') }, ]});
      await p.goto('/dashboard/pre-evaluations');
      await shot(p, 'pre-read-only', { marks: [{ target: p.locator('tbody tr').first() }] });
    },
  },
  'UC-19': {
    async run({ as, shot }) {
      const p = await as('admin');
      await p.goto('/dashboard/admin/relations-reference-data');
      const tab = p.locator('[data-bs-target="#relations-pre_evaluation_questions"]');
      await tab.click();
      await p.waitForTimeout(500);
      const pane = p.locator('#relations-pre_evaluation_questions');
      await shot(p, 'questions', { marks: [{ target: tab }, { target: pane.locator('form').first() }] });
    },
  },
};
