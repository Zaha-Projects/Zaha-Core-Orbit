// Use cases for the bazaars & Ramadan iftars user guide (docs/events-user-guide), one entry per UC in guide order.
// Each: { hidden?: true, run: async (h) => {} }, h = { as, shot, submit, navigating, withConfirm, settle, log, BASE }.
// Data: EventsGuideDemoSeeder (branch 23; bazaars dated in the current month; iftars in Ramadan 1448 / 2027).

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

export const CASES = {
  'UC-00': {
    hidden: true,
    async run({ as, shot }) {
      const pages = {
        relations: ['/dashboard/events/bazaars', '/dashboard/events/bazaars/create', '/dashboard/events/bazaars/1', '/dashboard/events/bazaars/3/execution',
          '/dashboard/events/ramadan/iftars', '/dashboard/events/ramadan/iftars/create', '/dashboard/events/ramadan/iftars/6', '/dashboard/events/ramadan/iftars/5/execution'],
        supervisor: ['/dashboard/events/bazaars/2', '/dashboard/events/bazaars/4', '/dashboard/events/bazaars/6', '/dashboard/events/ramadan/approvals', '/dashboard/events/ramadan/monitoring-reviews'],
        followup: ['/dashboard', '/dashboard/events/bazaars/5', '/dashboard/events/ramadan/iftars/6/monitoring'],
        manager2: ['/dashboard/events/ramadan/iftars/create'],
        admin: ['/dashboard/events/ramadan/admin', '/dashboard/admin/ramadan-reference-data'],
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
};
