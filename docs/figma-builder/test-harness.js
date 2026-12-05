// Local smoke test: runs code.js against a mock of the Figma Plugin API (no Figma, no network).
// Catches typos, undefined names and wrong function calls. It does NOT prove the layout looks right.
// usage: node build.js && node test-harness.js
const fs = require('fs');
const vm = require('vm');
const path = require('path');
const code = fs.readFileSync(path.join(__dirname, 'code.js'), 'utf8');

let id = 0;
class N {
  constructor(type) { this.type = type; this.name = ''; this.children = []; this.parent = null; this.id = String(++id); this.width = 100; this.height = 100; this.x = 0; this.y = 0; this.fills = []; this.strokes = []; }
  appendChild(c) { if (c.parent) c.parent.children = c.parent.children.filter(x => x !== c); c.parent = this; this.children.push(c); return c; }
  remove() { if (this.parent) this.parent.children = this.parent.children.filter(x => x !== this); }
  resize(w, h) { this.width = w; this.height = h; }
  findAll(fn) { const out = []; const walk = (n) => { for (const c of n.children) { if (fn(c)) out.push(c); walk(c); } }; walk(this); return out; }
  findOne(fn) { return this.findAll(fn)[0] || null; }
  setBoundVariable() {}
  setProperties(p) { for (const k of Object.keys(p)) if (!(k in this.componentProperties)) throw new Error('bad prop ' + k); }
  async setTextStyleIdAsync() {}
  setExplicitVariableModeForCollection() {}
  addComponentProperty(name) { this._keys = this._keys || {}; const k = name + '#' + (++id); this._keys[name] = k; return k; }
  createInstance() {
    const i = this.clone(); i.type = 'INSTANCE';
    const set = this.parent && this.parent.type === 'COMPONENT_SET' ? this.parent : this;
    i.componentProperties = {};
    for (const k of Object.values(set._keys || {})) i.componentProperties[k] = { value: '' };
    return i;
  }
  clone() { const c = new N(this.type); Object.assign(c, this, { id: String(++id), children: [], parent: null }); for (const ch of this.children) c.appendChild(ch.clone()); return c; }
}
const msgs = [];
const fonts = [];
for (const fam of ['Atkinson Hyperlegible Next', 'Cairo']) for (const st of ['Regular', 'Medium', 'SemiBold', 'Bold']) fonts.push({ fontName: { family: fam, style: st } });
const colls = [], vars = [], styles = [];
const root = new N('DOCUMENT');
const page1 = new N('PAGE'); page1.backgrounds = []; page1.name = 'Page 1'; page1.loadAsync = async () => {}; page1.selection = []; root.appendChild(page1);
const figma = {
  root, currentPage: page1, command: '',
  async setCurrentPageAsync(p) { figma.currentPage = p; },
  createPage() { const p = new N('PAGE'); p.backgrounds = []; p.loadAsync = async () => {}; p.selection = []; root.appendChild(p); return p; },
  createFrame() { const f = new N('FRAME'); figma.currentPage.appendChild(f); return f; },
  createText() { const t = new N('TEXT'); figma.currentPage.appendChild(t); return t; },
  createRectangle() { const r = new N('RECTANGLE'); figma.currentPage.appendChild(r); return r; },
  createEllipse() { const r = new N('ELLIPSE'); figma.currentPage.appendChild(r); return r; },
  createNodeFromSvg() { const f = new N('FRAME'); const v = new N('VECTOR'); v.strokes = [{ type: 'SOLID' }]; f.appendChild(v); figma.currentPage.appendChild(f); return f; },
  createComponentFromNode(f) { f.type = 'COMPONENT'; return f; },
  combineAsVariants(list, parent) { const s = new N('COMPONENT_SET'); parent.appendChild(s); for (const c of list) s.appendChild(c); s.defaultVariant = list[0]; return s; },
  async listAvailableFontsAsync() { return fonts; },
  async loadFontAsync() {},
  createTextStyle() { const s = new N('STYLE'); styles.push(s); return s; },
  async getLocalTextStylesAsync() { return styles; },
  notify(m) { msgs.push(String(m)); },
  closePlugin() { figma._done(); },
  variables: {
    createVariableCollection(name) { const c = { name, modes: [{ modeId: 'm' + (++id), name: 'Mode 1' }], renameMode(mid, n) { this.modes.find(m => m.modeId === mid).name = n; }, addMode(n) { if (process.env.FREE_PLAN) throw new Error('Limited to 1 modes only'); const mid = 'm' + (++id); this.modes.push({ modeId: mid, name: n }); return mid; } }; colls.push(c); return c; },
    async getLocalVariableCollectionsAsync() { return colls; },
    createVariable(name, col, type) { if (!col || !col.modes) throw new Error('collection object required'); const v = { id: 'v' + (++id), name, type, setValueForMode() {}, setVariableCodeSyntax() {} }; vars.push(v); return v; },
    async getLocalVariablesAsync() { return vars; },
    setBoundVariableForPaint(p, f, v) { if (!v || !v.id) throw new Error('bad variable'); return Object.assign({}, p, { bound: v.id, boundVariables: { color: { id: v.id } } }); }
  }
};

async function run(command, setup) {
  figma.command = command;
  msgs.length = 0;
  if (setup) setup();
  const done = new Promise((r) => { figma._done = r; });
  vm.runInContext(code, vm.createContext({ figma, console, Promise, Object, Array, Math, JSON, String, Error, parseInt }));
  await done;
  return msgs[0] || '(no message)';
}
const pageOf = (n) => root.children.find(p => p.name === n);
const frames = (n) => (pageOf(n) ? pageOf(n).children.filter(c => c.type === 'FRAME' && /^[WMA]\d\d /.test(c.name)).length : -1);

(async () => {
  let failed = false;
  const check = (label, msg, extra) => { const ok = msg.startsWith('OK'); if (!ok) failed = true; console.log((ok ? 'PASS ' : 'FAIL ') + label + ' -> ' + msg.slice(0, 200) + (extra ? ' ' + extra : '')); };
  check('1 foundations', await run('foundations'), 'components on page: ' + pageOf('01 Components').children.length);
  check('3 web', await run('web'), 'frames: ' + frames('03 Customer Web') + ' (expect 16)');
  check('4 mobile', await run('mobile'), 'frames: ' + frames('04 Customer Mobile') + ' (expect 16)');
  check('5 admin', await run('admin'), 'frames: ' + frames('05 Super Admin') + ' (expect 32)');
  const target = pageOf('03 Customer Web').children.find(c => c.type === 'FRAME');
  const before = pageOf('03 Customer Web').children.length;
  check('dark', await run('dark', () => { figma.currentPage = pageOf('03 Customer Web'); figma.currentPage.selection = [target]; }));
  if (process.env.FREE_PLAN) { console.log('dark copies added: ' + (pageOf('03 Customer Web').children.length - before) + ' (expect 1)'); } else { check('light', await run('light', () => { figma.currentPage.selection = [target]; })); }
  check('1 foundations again (idempotent)', await run('foundations'), 'components on page: ' + pageOf('01 Components').children.length + ' (expect same as first run)');
  process.exit(failed ? 1 : 0);
})();
