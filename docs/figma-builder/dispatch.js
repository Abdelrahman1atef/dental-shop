// ===== plugin entry: one menu command per task =====
const TASKS = {
  foundations: T01_foundations,
  web: T03_web,
  mobile: T04_mobile,
  admin: T05_admin,
  dark: T06_dark,
  light: T06_light
};
(async () => {
  try {
    const fn = TASKS[figma.command];
    if (!fn) throw new Error('Unknown or missing task: ' + figma.command);
    const msg = await fn();
    figma.notify('OK: ' + msg, { timeout: 120000 });
  } catch (e) {
    const m = (e && e.message ? e.message : String(e)) + (e && e.stack ? '\n' + String(e.stack).split('\n').slice(0, 4).join('\n') : '');
    figma.notify('ERROR: ' + m, { timeout: 30000, error: true });
  }
  figma.closePlugin();
})();
