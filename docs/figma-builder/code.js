// ===== Dental Shop builder v3: tokens + shared helpers (standard Figma Plugin API only) =====
const FONT_FAMILY = 'Atkinson Hyperlegible Next';
const AR_FONT = 'Cairo';

// name: [light, dark]
const PALETTE = {
  'color/surface': ['#F7F8F6', '#0E181B'], 'color/surface-low': ['#EFF2EE', '#142024'], 'color/surface-high': ['#E4E9E4', '#1D2D32'],
  'color/line': ['#DBE0DC', '#2A3A40'], 'color/ink': ['#121F23', '#EDF2F0'], 'color/ink-muted': ['#58696E', '#9DAEB2'],
  'color/ink-inverse': ['#FFFFFF', '#121F23'],
  'color/primary': ['#1236A8', '#8FA5FF'], 'color/on-primary': ['#FFFFFF', '#0B1650'], 'color/primary-soft': ['#E1E8FC', '#1B2868'],
  'color/rose': ['#B84A5E', '#F08CA0'], 'color/rose-soft': ['#F7DDE2', '#4A1E2A'], 'color/error': ['#B3261E', '#FF8A80'],
  'color/white': ['#FFFFFF', '#1A2A2F'],
  'shade/a1': ['#F4EBDC', '#4A4132'], 'shade/a2': ['#E9D9BF', '#5A4C38'], 'shade/a3': ['#DCC3A0', '#6B5840'],
  'shade/b1': ['#F6EFE1', '#443C2E'], 'shade/b2': ['#ECDEC6', '#52472F'], 'shade/c1': ['#E3D3B9', '#5C4F3A'],
  'shade/c2': ['#D5C1A1', '#6E5C42'], 'shade/d2': ['#E8DAC8', '#4E4333']
};
const SPACE = { 'space/1': 4, 'space/2': 8, 'space/3': 12, 'space/4': 16, 'space/6': 24, 'space/8': 32, 'space/12': 48, 'space/16': 64 };
const SP = { 4: 'space/1', 8: 'space/2', 12: 'space/3', 16: 'space/4', 24: 'space/6', 32: 'space/8', 48: 'space/12', 64: 'space/16' };
const RADIUS = { 'radius/xs': 6, 'radius/tab': 8, 'radius/control': 14, 'radius/tile': 24, 'radius/sheet': 28 };
const RADIUS_BY_VALUE = { 6: 'radius/xs', 8: 'radius/tab', 14: 'radius/control', 24: 'radius/tile', 28: 'radius/sheet' };
const TYPE = { // name: [weight, size, lineHeight, letterSpacingPercent]
  'Display': [700, 48, 52, -1.5], 'Headline L': [700, 32, 38, -1], 'Headline M': [600, 24, 30, -0.5],
  'Body L': [400, 20, 30, 0], 'Body M': [400, 16, 26, 0], 'Label M': [600, 15, 20, 0], 'Label S': [500, 13, 18, 0]
};
const WEIGHT_NAMES = { 400: ['Regular'], 500: ['Medium'], 600: ['SemiBold', 'Semi Bold'], 700: ['Bold'] };

// 24x24 line icons, drawn here (no external assets)
const ICONS = {
  search: '<circle cx="11" cy="11" r="7"/><path d="M21 21l-4.5-4.5"/>',
  cart: '<path d="M3 4h2l2.4 11h9.2L19 8H6"/><circle cx="9" cy="19" r="1.5"/><circle cx="17" cy="19" r="1.5"/>',
  user: '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 3.6-7 8-7s8 3 8 7"/>',
  home: '<path d="M3 11l9-8 9 8v10h-6v-6H9v6H3z"/>',
  grid: '<rect x="3" y="3" width="7" height="7" rx="2"/><rect x="14" y="3" width="7" height="7" rx="2"/><rect x="3" y="14" width="7" height="7" rx="2"/><rect x="14" y="14" width="7" height="7" rx="2"/>',
  box: '<path d="M12 3l8 4v10l-8 4-8-4V7z"/><path d="M4 7l8 4 8-4"/><path d="M12 11v10"/>',
  tag: '<path d="M3 12V4h8l10 10-8 8z"/><circle cx="7.5" cy="8.5" r="1.2"/>',
  truck: '<path d="M2 6h12v9H2z"/><path d="M14 9h4l4 3v3h-8z"/><circle cx="6" cy="18" r="2"/><circle cx="17" cy="18" r="2"/>',
  clipboard: '<path d="M8 4h8v3H8z"/><path d="M6 5H5v16h14V5h-1"/><path d="M9 12h6"/><path d="M9 16h6"/>',
  undo: '<path d="M4 9h10a5 5 0 0 1 0 10H8"/><path d="M8 5L4 9l4 4"/>',
  wallet: '<path d="M3 7h16a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><path d="M3 7l12-3v3"/><path d="M16 14h2"/>',
  bars: '<path d="M5 20V10"/><path d="M12 20V4"/><path d="M19 20v-7"/>',
  shield: '<path d="M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z"/>',
  chevleft: '<path d="M15 5l-7 7 7 7"/>',
  check: '<path d="M5 12l5 5 9-10"/>'
};

const H = { ready: false, vars: {}, styles: {}, fontOf: {}, arFontOf: {} };

function rgb(hex) {
  const h = hex.replace('#', '');
  return { r: parseInt(h.slice(0, 2), 16) / 255, g: parseInt(h.slice(2, 4), 16) / 255, b: parseInt(h.slice(4, 6), 16) / 255 };
}
async function resolveFont(family, weight) {
  for (const style of WEIGHT_NAMES[weight]) {
    if (H.fonts.find(f => f.fontName.family === family && f.fontName.style === style)) return { family, style };
  }
  throw new Error('Font not available: ' + family + ' weight ' + weight);
}
async function refreshH() {
  H.vars = {};
  for (const v of await figma.variables.getLocalVariablesAsync()) H.vars[v.name] = v;
  H.styles = {};
  for (const s of await figma.getLocalTextStylesAsync()) H.styles[s.name] = s;
}
async function initH() {
  H.fonts = await figma.listAvailableFontsAsync();
  for (const w of [400, 500, 600, 700]) {
    H.fontOf[w] = await resolveFont(FONT_FAMILY, w);
    await figma.loadFontAsync(H.fontOf[w]);
    try { H.arFontOf[w] = await resolveFont(AR_FONT, w); await figma.loadFontAsync(H.arFontOf[w]); } catch (e) { H.arFontOf[w] = H.fontOf[w]; }
  }
  await refreshH();
  H.ready = true;
}
async function getPage(name) {
  let p = figma.root.children.find(x => x.name === name);
  if (!p) { p = figma.createPage(); p.name = name; }
  await figma.setCurrentPageAsync(p);
  // light canvas so dark text is readable even when Figma uses a dark canvas colour
  if (/^\d\d /.test(name)) p.backgrounds = [{ type: 'SOLID', color: rgb('#E6E9E5') }];
  return p;
}

// ---------- binding helpers ----------
function boundPaint(varName) {
  const v = H.vars[varName];
  if (!v) throw new Error('Missing variable ' + varName);
  return figma.variables.setBoundVariableForPaint({ type: 'SOLID', color: { r: 0, g: 0, b: 0 } }, 'color', v);
}
function bindFill(node, varName) { node.fills = [boundPaint(varName)]; }
function bindStroke(node, varName, weight) {
  node.strokes = [boundPaint(varName)];
  node.strokeWeight = weight || 1;
  node.strokeAlign = 'INSIDE';
}
function setSp(node, prop, n) {
  if (n == null) return;
  node[prop] = n;
  const t = SP[n];
  if (t && H.vars[t]) node.setBoundVariable(prop, H.vars[t]);
}
function setRadius(node, r) {
  const arr = Array.isArray(r) ? r : [r, r, r, r];
  const props = ['topLeftRadius', 'topRightRadius', 'bottomRightRadius', 'bottomLeftRadius'];
  props.forEach((p, i) => {
    node[p] = arr[i];
    const t = RADIUS_BY_VALUE[arr[i]];
    if (t && H.vars[t]) node.setBoundVariable(p, H.vars[t]);
  });
}

// ---------- layout helpers ----------
// dir: 'H' | 'V'. o: name, gap, pad (n | [v,h] | [t,r,b,l]), fill, stroke, strokeW, radius, main, cross, w, h, clip
function AL(dir, o) {
  o = o || {};
  const f = figma.createFrame(); // standard API (figma.createAutoLayout exists only in the cloud connector)
  f.layoutMode = dir === 'H' ? 'HORIZONTAL' : 'VERTICAL';
  f.primaryAxisSizingMode = 'AUTO';
  f.counterAxisSizingMode = 'AUTO';
  f.fills = [];
  f.name = o.name || (dir === 'H' ? 'Row' : 'Stack');
  if (o.gap) setSp(f, 'itemSpacing', o.gap);
  if (o.pad != null) {
    const p = o.pad;
    const [t, r, b, l] = Array.isArray(p) ? (p.length === 2 ? [p[0], p[1], p[0], p[1]] : p) : [p, p, p, p];
    setSp(f, 'paddingTop', t); setSp(f, 'paddingRight', r); setSp(f, 'paddingBottom', b); setSp(f, 'paddingLeft', l);
  }
  if (o.fill) bindFill(f, o.fill);
  if (o.stroke) bindStroke(f, o.stroke, o.strokeW || 1);
  if (o.radius != null) setRadius(f, o.radius);
  f.primaryAxisAlignItems = o.main || 'MIN';
  f.counterAxisAlignItems = o.cross || 'MIN';
  f.clipsContent = !!o.clip;
  if (o.w) { f.resize(o.w, f.height); f.layoutSizingHorizontal = 'FIXED'; f.layoutSizingVertical = o.h ? 'FIXED' : 'HUG'; }
  if (o.h) { f.resize(f.width, o.h); f.layoutSizingVertical = 'FIXED'; }
  return f;
}
function add(parent, child, o) {
  parent.appendChild(child);
  o = o || {};
  if (o.fillW) child.layoutSizingHorizontal = 'FILL';
  if (o.fillH) child.layoutSizingVertical = 'FILL';
  return child;
}
function bottomLine(f) { f.strokeTopWeight = 0; f.strokeLeftWeight = 0; f.strokeRightWeight = 0; f.strokeBottomWeight = 1; }
function topLine(f) { f.strokeBottomWeight = 0; f.strokeLeftWeight = 0; f.strokeRightWeight = 0; f.strokeTopWeight = 1; }
function rightLine(f) { f.strokeBottomWeight = 0; f.strokeLeftWeight = 0; f.strokeTopWeight = 0; f.strokeRightWeight = 1; }
function hasArabic(s) { return /[؀-ۿ]/.test(s); }

// style: name from TYPE, color: variable name, o: {w (fixed width, wraps), align, opacity, name}
async function T(str, style, color, o) {
  o = o || {};
  const spec = TYPE[style];
  if (!spec) throw new Error('Unknown type style ' + style);
  const t = figma.createText();
  t.name = o.name || str.slice(0, 24);
  t.fontName = H.fontOf[spec[0]];
  t.characters = str;
  const s = H.styles['Type/' + style];
  if (s) await t.setTextStyleIdAsync(s.id);
  if (hasArabic(str)) { t.fontName = H.arFontOf[spec[0]]; }
  bindFill(t, color || 'color/ink');
  if (o.opacity != null) t.opacity = o.opacity;
  if (o.align) t.textAlignHorizontal = o.align;
  if (o.w) { t.textAutoResize = 'HEIGHT'; t.resize(o.w, t.height); }
  return t;
}

// line icon from the ICONS table, sized and recoloured with a colour variable
function icon(name, size, color) {
  const body = ICONS[name];
  if (!body) throw new Error('Unknown icon ' + name);
  const svg = '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#000000" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">' + body + '</svg>';
  const f = figma.createNodeFromSvg(svg);
  f.name = 'icon/' + name;
  f.fills = [];
  f.clipsContent = false;
  f.resize(size || 20, size || 20);
  for (const n of f.findAll(x => 'strokes' in x && x.strokes && x.strokes.length)) n.strokes = [boundPaint(color || 'color/ink')];
  return f;
}

function setProp(inst, name, value) {
  const keys = Object.keys(inst.componentProperties);
  const k = keys.find(x => x === name || x.startsWith(name + '#'));
  if (!k) throw new Error('No component property ' + name + ' on ' + inst.name);
  inst.setProperties({ [k]: value });
}

// ===== kit: component instance helpers and sample products =====
async function loadKit() {
  const cp = figma.root.children.find(p => p.name === '01 Components');
  if (!cp) throw new Error('Run step 1 (Foundations and components) first');
  await cp.loadAsync();
  const q = (n) => cp.findOne(x => (x.type === 'COMPONENT_SET' || x.type === 'COMPONENT') && x.name === n);
  H.kit = { tab: q('Shade tab'), btn: q('Button'), field: q('Field'), tile: q('Product tile'), row: q('List row'), chip: q('Status chip') };
  for (const [k, v] of Object.entries(H.kit)) if (!v) throw new Error('Missing component: ' + k + '. Run step 1 again.');
}
function mk(comp, variantName) {
  const c = comp.type === 'COMPONENT_SET' ? (comp.children.find(x => x.name === variantName) || comp.defaultVariant) : comp;
  return c.createInstance();
}
function rowInst(label, value, w) { const r = mk(H.kit.row); setProp(r, 'Label', label); setProp(r, 'Value', value); r.resize(w, r.height); return r; }
function fieldInst(label, value, w) { const r = mk(H.kit.field); setProp(r, 'Label', label); setProp(r, 'Value', value); r.resize(w, r.height); return r; }
function mkBtn(label, variant, w) {
  const b = mk(H.kit.btn, 'Type=' + (variant || 'Primary'));
  setProp(b, 'Label', label);
  if (w) b.resize(w, 48);
  return b;
}
function tabInst(label, selected) { const t = mk(H.kit.tab, selected ? 'State=Selected' : 'State=Default'); setProp(t, 'Label', label); return t; }
function chipInst(label, tone) { const c = mk(H.kit.chip, 'Tone=' + (tone || 'Neutral')); setProp(c, 'Label', label); return c; }
function tileInst(it, w, groundH) {
  const t = mk(H.kit.tile, it.out ? 'Stock=Out of stock' : 'Stock=In stock');
  setProp(t, 'Name', it.name); setProp(t, 'Pack', it.pack); setProp(t, 'Price', it.price);
  t.resize(w, t.height);
  const g = t.findOne(n => n.name === 'Photo ground');
  if (g) {
    // shade/a2 is the component default; overriding with the identical variable renders black, so skip it
    if (it.shade && it.shade !== 'shade/a2') g.fills = [boundPaint(it.shade)];
    if (groundH) { g.resize(w, groundH); g.layoutSizingVertical = 'FIXED'; }
  }
  return t;
}
async function radioRow(label, selected, note, w) {
  const r = AL('H', { name: 'Radio row', gap: 12, pad: 16, cross: 'CENTER', stroke: selected ? 'color/primary' : 'color/line', strokeW: selected ? 2 : 1, radius: 14, w });
  const dot = AL('H', { name: 'Radio', main: 'CENTER', cross: 'CENTER', fill: 'color/white', stroke: selected ? 'color/primary' : 'color/ink-muted', strokeW: 2, w: 20, h: 20 });
  dot.cornerRadius = 10;
  if (selected) { const inner = AL('H', { name: 'Dot', fill: 'color/primary', w: 10, h: 10 }); inner.cornerRadius = 5; add(dot, inner); }
  add(r, dot);
  add(r, await T(label, 'Body M', selected ? 'color/ink' : 'color/ink-muted'));
  if (note) add(r, await T(note, 'Label S', 'color/ink-muted'));
  if (!selected) r.opacity = 0.7;
  return r;
}
// sample products. shade picks the tile tint from the shade palette
const PRODUCTS = [
  { name: 'Composite syringe A2, 4 g', pack: 'Pack of 1 syringe', price: 'EGP 420.00', shade: 'shade/a2' },
  { name: 'Nitrile gloves, medium', pack: 'Box of 100', price: 'EGP 285.00', shade: 'shade/b1' },
  { name: 'Dental mirror no. 5', pack: 'Pack of 3', price: 'EGP 190.00', shade: 'shade/a3' },
  { name: 'Bonding agent, 5 ml', pack: 'Bottle of 5 ml', price: 'EGP 650.00', shade: 'shade/c1' },
  { name: 'Etching gel 37%, 3 ml', pack: 'Syringe with 10 tips', price: 'EGP 130.00', shade: 'shade/b2' },
  { name: 'Alginate impression material', pack: 'Bag of 453 g', price: 'EGP 210.00', shade: 'shade/d2' },
  { name: 'Diamond burs set, coarse', pack: 'Set of 10', price: 'EGP 340.00', shade: 'shade/c2' },
  { name: 'Cotton rolls no. 2', pack: 'Pack of 2,000', price: 'EGP 160.00', shade: 'shade/a1', out: true }
];

// ===== engine: block renderer + app shells (web, mobile, admin) =====
// Block forms:
//  ['h', text] ['h2', text] ['p', text] ['note', text]
//  ['links', labels, selectedIndex, 'primary'?]  ['vlinks', labels]  ['tabsrow', labels, selectedIndex]  ['pills', labels, selectedIndex]
//  ['tabs', label, labels, selectedIndex]        ['rows', title|null, [[l, v]...]]
//  ['fields', title|null, [[l, v]...]]           ['checks', [[label, checked]...]]
//  ['radio', [[label, selected, note]...]]       ['btn', label, variant?, width?]  ['btns', [[label, variant]...]]
//  ['notice', text, action?]  ['tiles', items, cols]  ['table', cols, rows]  ['photo', w, h, shadeVar?]
//  ['buy']  ['split', leftW, rightW, leftBlocks, rightBlocks]
// Table cells: '>text' = link colour, '!text' = error colour, column titled 'Status' renders as a status chip.

async function langChip() {
  const c = AL('H', { name: 'Language', pad: [6, 14], cross: 'CENTER', stroke: 'color/line', radius: 999 });
  add(c, await T('العربية', 'Label M', 'color/ink'));
  return c;
}
async function iconLabel(iconName, label, color) {
  const r = AL('H', { name: label, gap: 8, cross: 'CENTER' });
  add(r, icon(iconName, 20, color || 'color/ink'));
  add(r, await T(label, 'Label M', color || 'color/ink'));
  return r;
}
async function webHeader(W, full) {
  const h = AL('H', { name: 'Header', pad: [16, 48], main: 'SPACE_BETWEEN', cross: 'CENTER', fill: 'color/surface', stroke: 'color/line', w: W });
  bottomLine(h);
  const left = AL('H', { name: 'Left', gap: 32, cross: 'CENTER' });
  add(left, await T('Dental Shop', 'Headline M', 'color/ink', { name: 'Wordmark' }));
  if (full) {
    const sb = AL('H', { name: 'Search', pad: [12, 18], gap: 12, cross: 'CENTER', fill: 'color/surface-low', radius: 999, w: 460, h: 48 });
    add(sb, icon('search', 20, 'color/ink-muted'));
    add(sb, await T('Search products or SKU', 'Body M', 'color/ink-muted'));
    add(left, sb);
  }
  add(h, left);
  const right = AL('H', { name: 'Actions', gap: 24, cross: 'CENTER' });
  add(right, await langChip());
  if (full) { add(right, await iconLabel('user', 'Sign in')); add(right, await iconLabel('cart', 'Cart')); }
  add(h, right);
  return h;
}
async function webFooter(W) {
  const f = AL('H', { name: 'Footer', pad: [24, 48], gap: 24, stroke: 'color/line', w: W });
  topLine(f);
  for (const s of ['Help', 'Terms', 'Privacy']) add(f, await T(s, 'Label M', 'color/ink-muted'));
  return f;
}

async function renderBlock(parent, b, W, app) {
  const k = b[0];
  const narrow = W <= 640;
  if (k === 'h') { add(parent, await T(b[1], 'Headline L', 'color/ink', { w: W })); }
  else if (k === 'h2') { add(parent, await T(b[1], 'Headline M', 'color/ink', { w: W })); }
  else if (k === 'p') { add(parent, await T(b[1], 'Body M', 'color/ink-muted', { w: Math.min(W, 640) })); }
  else if (k === 'note') { add(parent, await T(b[1], 'Label S', 'color/ink-muted', { w: Math.min(W, 640) })); }
  else if (k === 'links') {
    const r = AL('H', { name: 'Links', gap: 24 });
    for (const [i, l] of b[1].entries()) {
      const t = await T(l, 'Label M', b[3] === 'primary' ? 'color/primary' : 'color/ink');
      if (b[2] === i) t.textDecoration = 'UNDERLINE';
      add(r, t);
    }
    add(parent, r);
  }
  else if (k === 'vlinks') {
    const r = AL('V', { name: 'Links', gap: 12 });
    for (const l of b[1]) add(r, await T(l, 'Label M', 'color/primary'));
    add(parent, r);
  }
  else if (k === 'tabsrow') {
    const r = AL('H', { name: 'Tabs', gap: 24 });
    for (const [i, l] of b[1].entries()) {
      const t = await T(l, 'Label M', b[2] === i ? 'color/ink' : 'color/ink-muted');
      if (b[2] === i) t.textDecoration = 'UNDERLINE';
      add(r, t);
    }
    add(parent, r);
  }
  else if (k === 'pills') {
    const r = app === 'mobile' ? AL('H', { name: 'Pills', gap: 8, w: W, clip: true }) : AL('H', { name: 'Pills', gap: 8 });
    for (const [i, l] of b[1].entries()) {
      const sel = b[2] === i;
      const p = AL('H', { name: 'Pill', pad: [8, 16], cross: 'CENTER', radius: 999, fill: sel ? 'color/ink' : null, stroke: sel ? null : 'color/line' });
      add(p, await T(l, 'Label M', sel ? 'color/ink-inverse' : 'color/ink'));
      add(r, p);
    }
    add(parent, r);
  }
  else if (k === 'tabs') {
    const v = AL('V', { name: 'Choice', gap: 8 });
    add(v, await T(b[1], 'Label M', 'color/ink'));
    const r = AL('H', { name: 'Tabs', gap: 8 });
    for (const [i, l] of b[2].entries()) r.appendChild(tabInst(l, b[3] === i));
    add(v, r); add(parent, v);
  }
  else if (k === 'rows') {
    const v = AL('V', { name: b[1] || 'Rows', gap: 8 });
    if (b[1]) add(v, await T(b[1], 'Headline M', 'color/ink'));
    for (const [l, val] of b[2]) v.appendChild(rowInst(l, val, W));
    add(parent, v);
  }
  else if (k === 'fields') {
    const v = AL('V', { name: b[1] || 'Fields', gap: 16 });
    if (b[1]) add(v, await T(b[1], 'Headline M', 'color/ink'));
    for (const [l, val] of b[2]) v.appendChild(fieldInst(l, val, Math.min(W, 640)));
    add(parent, v);
  }
  else if (k === 'checks') {
    const v = AL('V', { name: 'Checks', gap: 12 });
    for (const [label, on] of b[1]) {
      const r = AL('H', { name: 'Check', gap: 12 });
      const box = AL('H', { name: 'Box', main: 'CENTER', cross: 'CENTER', fill: on ? 'color/primary' : 'color/white', stroke: on ? 'color/primary' : 'color/ink-muted', strokeW: 2, radius: 6, w: 22, h: 22 });
      if (on) add(box, icon('check', 14, 'color/on-primary'));
      add(r, box);
      add(r, await T(label, 'Body M', 'color/ink', { w: Math.min(W, 640) - 34 }));
      add(v, r);
    }
    add(parent, v);
  }
  else if (k === 'radio') {
    const v = AL('V', { name: 'Options', gap: 12 });
    for (const [l, s, n] of b[1]) v.appendChild(await radioRow(l, !!s, n || null, Math.min(W, 640)));
    add(parent, v);
  }
  else if (k === 'btn') { parent.appendChild(mkBtn(b[1], b[2], b[3] || (narrow ? W : 240))); }
  else if (k === 'btns') {
    const r = AL('H', { name: 'Buttons', gap: 16 });
    for (const [l, v] of b[1]) r.appendChild(mkBtn(l, v, null));
    add(parent, r);
  }
  else if (k === 'buy') {
    const r = AL('H', { name: 'Buy', gap: 16, cross: 'CENTER' });
    const qty = AL('H', { name: 'Quantity', pad: [12, 16], cross: 'CENTER', main: 'SPACE_BETWEEN', fill: 'color/white', stroke: 'color/line', radius: 14, w: 132, h: 48 });
    for (const s of ['-', '1', '+']) add(qty, await T(s, 'Body M', 'color/ink'));
    add(r, qty);
    r.appendChild(mkBtn('Add to cart', 'Primary', 220));
    add(parent, r);
  }
  else if (k === 'notice') {
    const hasA = !!b[2];
    const r = AL('H', { name: 'Notice', pad: 16, gap: 16, fill: 'color/surface-high', radius: 14, cross: 'CENTER', main: 'SPACE_BETWEEN', w: Math.min(W, 760) });
    add(r, await T(b[1], 'Body M', 'color/ink', { w: Math.min(W, 760) - 32 - (hasA ? 180 : 0) }));
    if (hasA) add(r, await T(b[2], 'Label M', 'color/primary'));
    add(parent, r);
  }
  else if (k === 'tiles') {
    const cols = b[2] || 4;
    const gap = app === 'mobile' ? 16 : 24;
    const tw = Math.floor((W - (cols - 1) * gap) / cols);
    const gh = app === 'mobile' ? 170 : null;
    const g = AL('V', { name: 'Product grid', gap: app === 'mobile' ? 24 : 40 });
    for (let i = 0; i < b[1].length; i += cols) {
      const row = AL('H', { name: 'Tiles', gap });
      for (const it of b[1].slice(i, i + cols)) row.appendChild(tileInst(it, tw, gh));
      add(g, row);
    }
    add(parent, g);
  }
  else if (k === 'table') {
    const cols = b[1], rows = b[2];
    const units = cols.map((c, i) => (i === 0 ? 1.4 : 1));
    const total = units.reduce((a, c) => a + c, 0);
    const widths = units.map(u => Math.floor(W * u / total));
    const isNum = (s) => /^(-?EGP|-?\d)/.test(String(s)) && !/\d{4}-\d{2}/.test(String(s));
    const align = cols.map((c, i) => (rows.length && rows.every(r => isNum(String(r[i]).replace(/^[>!]/, ''))) ? 'RIGHT' : 'LEFT'));
    const padY = app === 'admin' ? 10 : 14;
    const t = AL('V', { name: 'Table', w: W });
    const head = AL('H', { name: 'Header row', pad: [10, 0], stroke: 'color/line', w: W });
    bottomLine(head);
    for (const [i, c] of cols.entries()) add(head, await T(c, 'Label S', 'color/ink-muted', { w: widths[i] - 12, align: align[i] }));
    add(t, head);
    for (const r of rows) {
      const row = AL('H', { name: 'Row', pad: [padY, 0], stroke: 'color/line', w: W, cross: 'CENTER' });
      bottomLine(row);
      for (const [i, cell] of r.entries()) {
        let txt = String(cell), col = 'color/ink';
        if (txt[0] === '>') { txt = txt.slice(1); col = 'color/primary'; }
        else if (txt[0] === '!') { txt = txt.slice(1); col = 'color/error'; }
        else if (txt === 'UNKNOWN') col = 'color/ink-muted';
        if (cols[i] === 'Status') {
          const wrap = AL('H', { name: 'Status', w: widths[i] - 12 });
          wrap.appendChild(chipInst(txt, /blocked|below cost|failed|missing|recount/i.test(txt) || cell[0] === '!' ? 'Error' : 'Neutral'));
          add(row, wrap);
        } else {
          add(row, await T(txt, 'Body M', col, { w: widths[i] - 12, align: align[i] }));
        }
      }
      add(t, row);
    }
    add(parent, t);
  }
  else if (k === 'photo') {
    const w = b[1], h = b[2];
    const g = AL('V', { name: 'Photo ground', fill: b[3] || 'shade/a2', radius: [24, 24, 8, 8], main: 'CENTER', cross: 'CENTER', w, h });
    const ph = figma.createRectangle(); ph.name = 'Product photo placeholder'; ph.resize(Math.round(w / 4), Math.round(h / 2.2));
    bindFill(ph, 'color/white'); ph.opacity = 0.5; ph.cornerRadius = 20;
    g.appendChild(ph);
    const hole = figma.createEllipse(); hole.name = 'Ring hole'; hole.resize(12, 12); bindFill(hole, 'color/surface');
    g.appendChild(hole);
    hole.layoutPositioning = 'ABSOLUTE';
    hole.constraints = { horizontal: 'CENTER', vertical: 'MIN' };
    hole.x = Math.round((w - 12) / 2); hole.y = 16;
    add(parent, g);
  }
  else if (k === 'split') {
    const r = AL('H', { name: 'Columns', gap: 64 });
    const left = AL('V', { name: 'Left', gap: 24, w: b[1] });
    const right = AL('V', { name: 'Right', gap: 24, w: b[2] });
    for (const x of b[3]) await renderBlock(left, x, b[1], app);
    for (const x of b[4]) await renderBlock(right, x, b[2], app);
    add(r, left); add(r, right); add(parent, r);
  }
  else throw new Error('Unknown block ' + k);
}

async function buildWebScreen(sc) {
  const W = 1280, col = sc.narrow ? 640 : 1152;
  const root = AL('V', { name: sc.id + ' ' + sc.name, fill: 'color/surface', w: W, cross: 'CENTER' });
  add(root, await webHeader(W, !sc.min), { fillW: true });
  const body = AL('V', { name: 'Body', pad: [56, 0], gap: 40, w: col });
  add(root, body);
  for (const b of sc.blocks) await renderBlock(body, b, col, 'web');
  add(root, await webFooter(W), { fillW: true });
  return root;
}

async function buildMobileScreen(sc) {
  const W = 390, col = 358;
  const root = AL('V', { name: sc.id + ' ' + sc.name, fill: 'color/surface', w: W });
  const top = AL('H', { name: 'Top bar', pad: [14, 16], gap: 8, cross: 'CENTER', main: sc.back ? 'MIN' : 'SPACE_BETWEEN' });
  if (sc.back) add(top, icon('chevleft', 24, 'color/ink'));
  add(top, await T(sc.title || sc.name, 'Headline M', 'color/ink'));
  if (!sc.back) add(top, await langChip());
  add(root, top, { fillW: true });
  if (sc.search) {
    const wrap = AL('V', { name: 'Search wrap', pad: [0, 16] });
    const sb = AL('H', { name: 'Search', pad: [12, 16], gap: 12, cross: 'CENTER', fill: 'color/surface-low', radius: 999, w: col, h: 48 });
    add(sb, icon('search', 20, 'color/ink-muted'));
    add(sb, await T('Search products or SKU', 'Body M', 'color/ink-muted'));
    add(wrap, sb); add(root, wrap, { fillW: true });
  }
  const content = AL('V', { name: 'Content', pad: [16, 16], gap: 28 });
  add(root, content, { fillW: true });
  for (const b of sc.blocks) await renderBlock(content, b, col, 'mobile');
  if (sc.bar) {
    const bar = AL('V', { name: 'Action bar', pad: 16, gap: 8, fill: 'color/surface', stroke: 'color/line', w: W, cross: 'CENTER' });
    topLine(bar);
    bar.appendChild(mkBtn(sc.bar, 'Primary', col));
    if (sc.barNote) add(bar, await T(sc.barNote, 'Label S', 'color/ink-muted'));
    add(root, bar, { fillW: true });
  }
  if (sc.nav != null) {
    const nav = AL('H', { name: 'Bottom navigation', pad: [10, 8], main: 'SPACE_AROUND', cross: 'CENTER', fill: 'color/surface', stroke: 'color/line', w: W });
    topLine(nav);
    const items = [['Home', 'home'], ['Catalog', 'grid'], ['Cart', 'cart'], ['Orders', 'box'], ['Account', 'user']];
    for (const [i, [n, ic]] of items.entries()) {
      const col2 = i === sc.nav ? 'color/primary' : 'color/ink-muted';
      const it = AL('V', { name: n, gap: 4, cross: 'CENTER' });
      add(it, icon(ic, 22, col2));
      add(it, await T(n, 'Label S', col2));
      add(nav, it);
    }
    add(root, nav, { fillW: true });
  }
  return root;
}

const ADMIN_NAV = [['Dashboard', 'grid'], ['Catalog and pricing', 'tag'], ['Inventory and QC', 'box'], ['Purchasing', 'truck'], ['Orders', 'clipboard'], ['Returns and claims', 'undo'], ['Finance', 'wallet'], ['Reports', 'bars'], ['Users and audit', 'shield']];
async function buildAdminScreen(sc) {
  const W = 1280;
  if (sc.auth) {
    const root = AL('V', { name: sc.id + ' ' + sc.name, fill: 'color/surface', w: W, cross: 'CENTER' });
    const col = AL('V', { name: 'Column', pad: [72, 0], gap: 28, w: 400 });
    add(root, col);
    add(col, await T('Dental Shop', 'Headline M', 'color/ink'));
    for (const b of sc.blocks) await renderBlock(col, b, 400, 'admin');
    return root;
  }
  const root = AL('H', { name: sc.id + ' ' + sc.name, fill: 'color/surface', w: W });
  const side = AL('V', { name: 'Sidebar', pad: [24, 16], gap: 4, fill: 'color/surface-low', stroke: 'color/line', w: 248, h: 600 });
  rightLine(side);
  const brand = AL('V', { name: 'Brand', gap: 4, pad: [0, 12, 24, 12] });
  add(brand, await T('Dental Shop', 'Headline M', 'color/ink'));
  add(brand, await T('Admin', 'Label S', 'color/ink-muted'));
  add(side, brand);
  for (const [i, [n, ic]] of ADMIN_NAV.entries()) {
    const on = i === sc.nav;
    const it = AL('H', { name: 'Nav ' + n, pad: [10, 12], gap: 12, cross: 'CENTER', radius: 14, fill: on ? 'color/primary-soft' : null, w: 216 });
    add(it, icon(ic, 20, on ? 'color/primary' : 'color/ink-muted'));
    add(it, await T(n, 'Label M', on ? 'color/primary' : 'color/ink'));
    add(side, it, { fillW: true });
  }
  add(root, side, { fillH: true });
  const main = AL('V', { name: 'Main', pad: [24, 48], gap: 36, w: 1032 });
  add(root, main);
  const topbar = AL('H', { name: 'Top bar', gap: 20, main: 'MAX', cross: 'CENTER', w: 936 });
  add(topbar, await iconLabel('user', 'Owner'));
  add(topbar, await langChip());
  add(main, topbar, { fillW: true });
  for (const b of sc.blocks) await renderBlock(main, b, 936, 'admin');
  return root;
}

// groups: [[category, [screen]]]; builds everything on the given page in labelled rows
async function layoutGroups(pageName, appTitle, groups, builder) {
  const page = await getPage(pageName);
  for (const c of [...page.children]) c.remove(); // page is dedicated to generated content
  let y = 0;
  const out = [];
  const title = await T(appTitle, 'Display', 'color/ink');
  page.appendChild(title); title.x = 0; title.y = y; y += 160;
  for (const [cat, list] of groups) {
    const h = await T(cat, 'Headline M', 'color/ink-muted');
    page.appendChild(h); h.x = 0; h.y = y; y += 80;
    let x = 0, maxH = 0;
    for (const sc of list) {
      const f = await builder(sc);
      page.appendChild(f); f.x = x; f.y = y;
      x += Math.round(f.width) + 120; maxH = Math.max(maxH, f.height);
      out.push(f.name);
    }
    y += Math.round(maxH) + 240;
  }
  return out;
}

// ---- T01_foundations.js
// ===== T01: foundations (variables with Light + Dark, text styles) + core components =====
// Safe to run again: variables and styles are updated in place, and the components page is cleared and rebuilt.
// After re-running this step, re-run steps 2 to 5 so the screens use the new components.
async function T01_foundations() {
  await initH();

  // ---- variables ----
  const cols = await figma.variables.getLocalVariableCollectionsAsync();
  const ensure = (name) => cols.find(c => c.name === name) || figma.variables.createVariableCollection(name);
  const colorCol = ensure('Color'), spaceCol = ensure('Space'), radiusCol = ensure('Radius');
  const existing = await figma.variables.getLocalVariablesAsync();
  const get = (n) => existing.find(v => v.name === n);
  let createdVars = 0;
  const lightId = colorCol.modes[0].modeId; colorCol.renameMode(lightId, 'Light');
  // Dark: a real second mode on paid plans. Figma Free allows 1 mode per collection, so fall back
  // to a separate collection "Color Dark" with variables named dark/<name>.
  const darkMode = colorCol.modes.find(m => m.name === 'Dark');
  let darkId = darkMode ? darkMode.modeId : null;
  if (!darkId) { try { darkId = colorCol.addMode('Dark'); } catch (e) { darkId = null; } }
  const darkCol = darkId ? null : ensure('Color Dark');
  const darkModeId = darkCol ? darkCol.modes[0].modeId : null;
  if (darkCol) darkCol.renameMode(darkModeId, 'Dark');
  for (const [name, [light, dark]] of Object.entries(PALETTE)) {
    let v = get(name);
    if (!v) { v = figma.variables.createVariable(name, colorCol, 'COLOR'); createdVars++; }
    v.setValueForMode(lightId, rgb(light));
    v.scopes = ['ALL_FILLS', 'STROKE_COLOR'];
    v.setVariableCodeSyntax('WEB', 'var(--' + name.replace('/', '-') + ')');
    if (darkId) {
      v.setValueForMode(darkId, rgb(dark));
    } else {
      let dv = get('dark/' + name);
      if (!dv) { dv = figma.variables.createVariable('dark/' + name, darkCol, 'COLOR'); createdVars++; }
      dv.setValueForMode(darkModeId, rgb(dark));
      dv.scopes = ['ALL_FILLS', 'STROKE_COLOR'];
    }
  }
  const sMode = spaceCol.modes[0].modeId; spaceCol.renameMode(sMode, 'Value');
  for (const [name, n] of Object.entries(SPACE)) {
    let v = get(name);
    if (!v) { v = figma.variables.createVariable(name, spaceCol, 'FLOAT'); createdVars++; }
    v.setValueForMode(sMode, n); v.scopes = ['GAP'];
    v.setVariableCodeSyntax('WEB', 'var(--' + name.replace('/', '-') + ')');
  }
  const rMode = radiusCol.modes[0].modeId; radiusCol.renameMode(rMode, 'Value');
  for (const [name, n] of Object.entries(RADIUS)) {
    let v = get(name);
    if (!v) { v = figma.variables.createVariable(name, radiusCol, 'FLOAT'); createdVars++; }
    v.setValueForMode(rMode, n); v.scopes = ['CORNER_RADIUS'];
    v.setVariableCodeSyntax('WEB', 'var(--' + name.replace('/', '-') + ')');
  }

  // ---- text styles ----
  const styles = await figma.getLocalTextStylesAsync();
  let createdStyles = 0;
  for (const [name, [w, size, lh, ls]] of Object.entries(TYPE)) {
    let s = styles.find(x => x.name === 'Type/' + name);
    if (!s) { s = figma.createTextStyle(); s.name = 'Type/' + name; createdStyles++; }
    s.fontName = H.fontOf[w]; s.fontSize = size;
    s.lineHeight = { unit: 'PIXELS', value: lh };
    s.letterSpacing = { unit: 'PERCENT', value: ls };
  }
  await refreshH();

  // ---- components page (cleared and rebuilt) ----
  const page = await getPage('01 Components');
  for (const c of [...page.children]) c.remove();

  // Shade tab: the signature element (tab shape, rounded top, flat bottom)
  const tabs = [];
  for (const state of ['Default', 'Selected']) {
    const f = AL('H', { name: 'State=' + state, pad: [10, 16], main: 'CENTER', cross: 'CENTER',
      fill: state === 'Selected' ? 'shade/a2' : 'shade/b1',
      stroke: state === 'Selected' ? 'color/primary' : 'color/line', strokeW: state === 'Selected' ? 2 : 1,
      radius: [14, 14, 4, 4] });
    add(f, await T('A2', 'Label M', 'color/ink', { name: 'Label' }));
    tabs.push(figma.createComponentFromNode(f));
  }
  const tabSet = figma.combineAsVariants(tabs, page);
  tabSet.name = 'Shade tab';
  tabSet.description = 'Shade-guide tab. Used for shade, pack and variant choices.';
  const tabKey = tabSet.addComponentProperty('Label', 'TEXT', 'A2');
  for (const c of tabSet.children) c.findOne(n => n.type === 'TEXT').componentPropertyReferences = { characters: tabKey };

  // Button
  const btns = [];
  const btnSpec = { Primary: { fill: 'color/primary', text: 'color/on-primary' }, Secondary: { stroke: 'color/ink-muted', text: 'color/ink' }, Text: { text: 'color/primary' } };
  for (const [type, sp] of Object.entries(btnSpec)) {
    const f = AL('H', { name: 'Type=' + type, pad: type === 'Text' ? [14, 8] : [14, 24], main: 'CENTER', cross: 'CENTER', fill: sp.fill, stroke: sp.stroke, radius: 14 });
    add(f, await T('Add to cart', 'Label M', sp.text, { name: 'Label' }));
    btns.push(figma.createComponentFromNode(f));
  }
  const btnSet = figma.combineAsVariants(btns, page);
  btnSet.name = 'Button';
  btnSet.description = 'One Primary button per screen. Secondary and Text for everything else.';
  const btnKey = btnSet.addComponentProperty('Label', 'TEXT', 'Add to cart');
  for (const c of btnSet.children) c.findOne(n => n.type === 'TEXT').componentPropertyReferences = { characters: btnKey };

  // Field
  const field = AL('V', { name: 'Field', gap: 8, w: 320 });
  add(field, await T('Label', 'Label M', 'color/ink', { name: 'Label' }));
  const box = AL('H', { name: 'Input', pad: [14, 16], cross: 'CENTER', fill: 'color/white', stroke: 'color/line', radius: 14, w: 320, h: 48 });
  add(field, box, { fillW: true });
  add(box, await T('Value', 'Body M', 'color/ink-muted', { name: 'Value' }));
  const fieldComp = figma.createComponentFromNode(field);
  fieldComp.name = 'Field';
  const fLabelKey = fieldComp.addComponentProperty('Label', 'TEXT', 'Label');
  const fValueKey = fieldComp.addComponentProperty('Value', 'TEXT', 'Value');
  fieldComp.findOne(n => n.type === 'TEXT' && n.name === 'Label').componentPropertyReferences = { characters: fLabelKey };
  fieldComp.findOne(n => n.type === 'TEXT' && n.name === 'Value').componentPropertyReferences = { characters: fValueKey };

  // Product tile: a shade-guide swatch (tab shape with a ring hole), tinted per product
  const tiles = [];
  for (const stock of ['In stock', 'Out of stock']) {
    const f = AL('V', { name: 'Stock=' + stock, gap: 14, w: 280 });
    const ground = AL('V', { name: 'Photo ground', fill: 'shade/a2', radius: [24, 24, 8, 8], main: 'CENTER', cross: 'CENTER', w: 280, h: 220 });
    add(f, ground, { fillW: true });
    const ph = figma.createRectangle(); ph.name = 'Product photo placeholder'; ph.resize(84, 132);
    bindFill(ph, 'color/white'); ph.opacity = 0.5; ph.cornerRadius = 20;
    ground.appendChild(ph);
    const hole = figma.createEllipse(); hole.name = 'Ring hole'; hole.resize(12, 12);
    bindFill(hole, 'color/surface');
    ground.appendChild(hole);
    hole.layoutPositioning = 'ABSOLUTE';
    hole.constraints = { horizontal: 'CENTER', vertical: 'MIN' };
    hole.x = 134; hole.y = 16;
    const info = AL('V', { name: 'Info', gap: 4 });
    add(f, info, { fillW: true });
    add(info, await T('Product name', 'Label M', 'color/ink', { name: 'Name' }));
    add(info, await T('Pack size', 'Label S', 'color/ink-muted', { name: 'Pack' }));
    const priceRow = AL('H', { name: 'Price row', main: 'SPACE_BETWEEN', cross: 'CENTER' });
    add(info, priceRow, { fillW: true });
    add(priceRow, await T('EGP 0', 'Body M', 'color/ink', { name: 'Price' }));
    add(priceRow, await T(stock === 'In stock' ? 'Add to cart' : 'Out of stock', 'Label M', stock === 'In stock' ? 'color/primary' : 'color/rose', { name: 'Action' }));
    tiles.push(figma.createComponentFromNode(f));
  }
  const tileSet = figma.combineAsVariants(tiles, page);
  tileSet.name = 'Product tile';
  tileSet.description = 'Shade-guide swatch: tab shape with a ring hole, tinted per product. Name, pack, price, one action.';
  const tk = {};
  for (const n of ['Name', 'Pack', 'Price']) tk[n] = tileSet.addComponentProperty(n, 'TEXT', n === 'Price' ? 'EGP 0' : (n === 'Name' ? 'Product name' : 'Pack size'));
  for (const c of tileSet.children) for (const n of ['Name', 'Pack', 'Price']) c.findOne(x => x.type === 'TEXT' && x.name === n).componentPropertyReferences = { characters: tk[n] };

  // List row
  const row = AL('H', { name: 'List row', pad: [14, 0], main: 'SPACE_BETWEEN', cross: 'CENTER', stroke: 'color/line', w: 560 });
  bottomLine(row);
  add(row, await T('Label', 'Body M', 'color/ink', { name: 'Label' }));
  add(row, await T('Value', 'Body M', 'color/ink-muted', { name: 'Value' }));
  const rowComp = figma.createComponentFromNode(row);
  rowComp.name = 'List row';
  const rl = rowComp.addComponentProperty('Label', 'TEXT', 'Label');
  const rv = rowComp.addComponentProperty('Value', 'TEXT', 'Value');
  rowComp.findOne(n => n.type === 'TEXT' && n.name === 'Label').componentPropertyReferences = { characters: rl };
  rowComp.findOne(n => n.type === 'TEXT' && n.name === 'Value').componentPropertyReferences = { characters: rv };

  // Status chip: dot plus text, never colour alone
  const chips = [];
  const chipSpec = { Neutral: { fill: 'color/surface-high', dot: 'color/ink-muted', text: 'color/ink' }, Warning: { fill: 'color/rose-soft', dot: 'color/rose', text: 'color/rose' }, Error: { fill: 'color/rose-soft', dot: 'color/error', text: 'color/error' } };
  for (const [tone, sp] of Object.entries(chipSpec)) {
    const f = AL('H', { name: 'Tone=' + tone, pad: [4, 10], gap: 8, cross: 'CENTER', fill: sp.fill, radius: 999 });
    const dot = figma.createEllipse(); dot.name = 'Dot'; dot.resize(6, 6); bindFill(dot, sp.dot);
    f.appendChild(dot);
    add(f, await T('Status', 'Label S', sp.text, { name: 'Label' }));
    chips.push(figma.createComponentFromNode(f));
  }
  const chipSet = figma.combineAsVariants(chips, page);
  chipSet.name = 'Status chip';
  chipSet.description = 'Status with a dot and text. Never colour alone.';
  const ck = chipSet.addComponentProperty('Label', 'TEXT', 'Status');
  for (const c of chipSet.children) c.findOne(n => n.type === 'TEXT').componentPropertyReferences = { characters: ck };

  // arrange (variants stack at 0,0 after combine)
  for (const set of [tabSet, btnSet, tileSet, chipSet]) {
    set.layoutMode = 'HORIZONTAL'; set.itemSpacing = 24;
    set.paddingLeft = set.paddingRight = set.paddingTop = set.paddingBottom = 24;
    set.primaryAxisSizingMode = 'AUTO'; set.counterAxisSizingMode = 'AUTO';
  }
  tabSet.x = 0; tabSet.y = 0;
  btnSet.x = 0; btnSet.y = 220;
  chipSet.x = 0; chipSet.y = 420;
  fieldComp.x = 0; fieldComp.y = 600;
  rowComp.x = 0; rowComp.y = 800;
  tileSet.x = 620; tileSet.y = 0;

  return 'Foundations ready: ' + createdVars + ' new variables (' + (darkId ? 'Light and Dark modes' : 'Dark in separate collection, Free plan') + '), ' + createdStyles + ' new text styles, 6 components.';
}

// ---- T03_web.js
// ===== T03: all 16 Customer Web screens, grouped by category =====
// Content is placeholder: names, prices, numbers and dates are samples. Anything not decided is TBD.
async function T03_web() {
  await initH();
  await loadKit();
  const CATS = ['Consumables', 'Restorative materials', 'Instruments', 'Equipment'];
  const S = (id, name, blocks, extra) => Object.assign({ id, name, blocks }, extra || {});
  const groups = [
    ['1.1 Discover and browse', [
      S('W01', 'Home', [['h', 'Dental supplies for your clinic'], ['pills', ['All'].concat(CATS), 0], ['tiles', PRODUCTS, 4]]),
      S('W02', 'Catalog', [['h', 'Catalog'], ['pills', ['All'].concat(CATS), 1], ['links', ['Category', 'Pack size', 'Shade', 'Sort by'], -1, 'primary'], ['tiles', PRODUCTS, 4]]),
      S('W03', 'Product detail', [
        ['links', ['Restorative materials'], -1],
        ['split', 560, 528,
          [['photo', 560, 560]],
          [['h', 'Composite syringe, 4 g'], ['note', 'SKU 4892-A2'], ['h2', 'EGP 420.00'],
           ['tabs', 'Shade', ['A1', 'A2', 'A3', 'B1'], 1], ['tabs', 'Pack', ['1 syringe', '5 syringes'], 0], ['p', 'In stock'], ['buy']]],
        ['rows', null, [['Expiry', 'Shown per lot'], ['Storage', 'TBD'], ['Who can buy this', 'TBD, set after legal review']]]
      ])
    ]],
    ['1.2 Cart and checkout', [
      S('W04', 'Cart', [
        ['h', 'Cart'],
        ['notice', 'Price changed since you added Composite syringe A2. Was EGP 420.00, now EGP 450.00.', 'Accept new price'],
        ['rows', 'Items', [['Composite syringe A2, 4 g x 2', 'EGP 900.00'], ['Nitrile gloves, medium x 1', 'EGP 285.00'], ['Cotton rolls no. 2 x 1', 'Out of stock, remove to continue']]],
        ['rows', 'Total', [['Subtotal', 'EGP 1,185.00'], ['Delivery and fees', 'TBD']]],
        ['btn', 'Continue to checkout', 'Primary', 280]
      ]),
      S('W10', 'Checkout', [
        ['rows', 'Your order', [['Composite syringe A2, 4 g x 2', 'EGP 840.00'], ['Nitrile gloves, medium x 1', 'EGP 285.00'], ['Bonding agent, 5 ml x 1', 'EGP 650.00'], ['Total', 'EGP 1,775.00']]],
        ['fields', 'Delivery for this order', [['Recipient name', 'Full name'], ['Mobile number', '01XXXXXXXXX'], ['Address', 'Street, building, floor'], ['Area', 'Select an area']]],
        ['h2', 'Payment'],
        ['radio', [['Cash on delivery', 1], ['Pay online', 0, 'Not available yet']]],
        ['btn', 'Confirm order'], ['note', 'You can cancel within 30 minutes.']
      ], { narrow: true, min: true }),
      S('W11', 'Order received', [
        ['h', 'Order received'],
        ['rows', null, [['Order number', 'DS-000123'], ['Status', 'Received'], ['Payment', 'Cash on delivery'], ['Total', 'EGP 1,775.00']]],
        ['p', 'We process orders during working hours. Hours: TBD.'],
        ['btn', 'View order']
      ], { narrow: true })
    ]],
    ['1.3 Account and access', [
      S('W05', 'Create account', [
        ['h', 'Create account'], ['p', 'You need an account to place an order.'],
        ['fields', null, [['Full name', 'Your name'], ['Mobile number', 'Egyptian mobile, 01XXXXXXXXX'], ['Email (optional)', 'name@example.com'], ['Password', 'At least 8 characters']]],
        ['checks', [['I agree to the Terms and Privacy policy', 1], ['Send me offers and news (optional)', 0]]],
        ['btn', 'Create account'], ['links', ['Already have an account? Sign in'], -1, 'primary']
      ], { narrow: true }),
      S('W06', 'Sign in', [
        ['h', 'Sign in'], ['note', 'Sign in to continue to checkout.'],
        ['fields', null, [['Mobile number', '01XXXXXXXXX'], ['Password', 'Password']]],
        ['btn', 'Sign in'], ['links', ['Forgot access', 'Create account'], -1, 'primary']
      ], { narrow: true }),
      S('W07', 'Recover access', [
        ['h', 'Recover access'], ['p', 'Enter your mobile number. We will show the steps that are available for your account.'],
        ['fields', null, [['Mobile number', '01XXXXXXXXX']]], ['btn', 'Continue'],
        ['note', 'If you cannot recover access, contact support. Contact channels: TBD.']
      ], { narrow: true }),
      S('W08', 'Account', [
        ['h', 'Account'], ['links', ['Profile', 'Eligibility', 'Orders', 'Cases', 'Help'], 0],
        ['rows', 'Your details', [['Name', 'Dr. Sample Name'], ['Mobile number', '01XXXXXXXXX'], ['Email', 'Not set'], ['Language', 'English'], ['Eligibility', 'Pending review']]],
        ['checks', [['Order updates by SMS or call (needed for delivery)', 1], ['Offers and news (optional)', 0]]],
        ['note', 'Changing your mobile number needs a security check.'],
        ['btns', [['Edit details', 'Secondary']]]
      ], { narrow: true }),
      S('W09', 'Eligibility', [
        ['h', 'Eligibility to buy restricted items'],
        ['rows', null, [['Status', 'Pending review'], ['Submitted', 'TBD']]],
        ['p', 'Documents required: TBD, set after legal review.'],
        ['btn', 'Upload documents'],
        ['note', 'Some items cannot be bought until your eligibility is approved.']
      ], { narrow: true })
    ]],
    ['1.4 Orders and tracking', [
      S('W12', 'Orders', [
        ['h', 'Orders'],
        ['table', ['Order', 'Date', 'Status', 'Payment', 'Total', ''], [
          ['DS-000123', '12 Nov 2026', 'Received', 'Cash on delivery', 'EGP 1,775.00', '>Reorder'],
          ['DS-000118', '03 Nov 2026', 'Delivered', 'Cash on delivery', 'EGP 640.00', '>Reorder'],
          ['DS-000104', '21 Oct 2026', 'Cancelled', 'Cash on delivery', 'EGP 285.00', '>Reorder']]],
        ['note', 'Reorder fills a new cart with current prices and stock. It does not place an order.']
      ]),
      S('W13', 'Order detail', [
        ['h', 'Order DS-000123'],
        ['rows', 'Status', [['Order', 'Received'], ['Delivery', 'Not shipped'], ['Payment', 'Cash on delivery, due on delivery']]],
        ['rows', 'Items', [['Composite syringe A2, 4 g x 2', 'EGP 840.00'], ['Nitrile gloves, medium x 1', 'EGP 285.00'], ['Bonding agent, 5 ml x 1', 'EGP 650.00'], ['Total', 'EGP 1,775.00']]],
        ['links', ['Cancel order, 28 minutes left', 'Request a change', 'Return or complaint', 'Reorder'], -1, 'primary'],
        ['note', 'You can cancel for 30 minutes after confirming. Changes are possible until the carrier collects the order.']
      ])
    ]],
    ['1.5 Returns and support', [
      S('W14', 'Return or complaint', [
        ['h', 'Return, complaint or change'],
        ['fields', null, [['Order', 'Select an order'], ['Item and quantity', 'Select an item'], ['Reason', 'Select a reason'], ['What do you want?', 'Select an outcome'], ['Photos (optional)', 'Add photos'], ['Contact details', 'Mobile number']]],
        ['note', 'This sends a request for review. It is not an instant decision.'],
        ['btn', 'Send request']
      ], { narrow: true }),
      S('W15', 'Case status', [
        ['h', 'Case C-0045'],
        ['rows', null, [['Type', 'Return'], ['Order', 'DS-000123'], ['Status', 'Under review']]],
        ['rows', 'Steps', [['Request received', 'Done'], ['Item received', 'Waiting'], ['Quality check', 'Waiting'], ['Refund approved', 'Waiting'], ['Refund paid', 'Waiting']]],
        ['note', 'Refund approved and refund paid are separate steps. Time limits: TBD.']
      ]),
      S('W16', 'Help and policies', [
        ['h', 'Help'],
        ['rows', 'Contact', [['Phone', 'TBD'], ['WhatsApp', 'TBD'], ['Working hours', 'TBD']]],
        ['rows', 'Policies', [['Terms', 'Placeholder, pending legal review'], ['Privacy', 'Placeholder, pending legal review'], ['Delivery', 'Placeholder, pending legal review'], ['Returns', 'Placeholder, pending legal review'], ['Cancellation', 'Placeholder, pending legal review']]]
      ])
    ]]
  ];
  const out = await layoutGroups('03 Customer Web', 'Customer Web', groups, buildWebScreen);
  return 'Customer Web built: ' + out.length + ' screens (' + out.join(', ') + ')';
}

// ---- T04_mobile.js
// ===== T04: all 16 Customer Mobile screens, grouped by category =====
// Placeholder content: names, prices, numbers and dates are samples. Anything not decided is TBD.
async function T04_mobile() {
  await initH();
  await loadKit();
  const S = (id, name, extra) => Object.assign({ id, name }, extra);
  const MOBILE_TILES = [PRODUCTS[0], PRODUCTS[1], PRODUCTS[2], PRODUCTS[3], PRODUCTS[4], PRODUCTS[7]];
  const groups = [
    ['2.1 Discover and browse', [
      S('M01', 'Home', { title: 'Dental Shop', search: true, nav: 0, blocks: [
        ['pills', ['All', 'Consumables', 'Restorative', 'Instruments', 'Equipment'], 0], ['tiles', MOBILE_TILES, 2]] }),
      S('M02', 'Catalog', { title: 'Catalog', search: true, nav: 1, blocks: [
        ['links', ['Category', 'Pack', 'Shade', 'Sort'], -1, 'primary'], ['tiles', MOBILE_TILES, 2]] }),
      S('M03', 'Product detail', { title: 'Product', back: true, bar: 'Add to cart', blocks: [
        ['photo', 358, 300], ['h', 'Composite syringe, 4 g'], ['note', 'SKU 4892-A2'], ['h2', 'EGP 420.00'],
        ['tabs', 'Shade', ['A1', 'A2', 'A3', 'B1'], 1], ['tabs', 'Pack', ['1 syringe', '5 syringes'], 0], ['p', 'In stock'],
        ['rows', null, [['Expiry', 'Shown per lot'], ['Storage', 'TBD'], ['Who can buy this', 'TBD']]]] })
    ]],
    ['2.2 Cart and checkout', [
      S('M04', 'Cart', { title: 'Cart', back: true, bar: 'Continue to checkout', blocks: [
        ['notice', 'Price changed since you added Composite syringe A2. Was EGP 420.00, now EGP 450.00.', 'Accept'],
        ['rows', 'Items', [['Composite syringe A2 x 2', 'EGP 900.00'], ['Nitrile gloves x 1', 'EGP 285.00'], ['Cotton rolls no. 2 x 1', 'Out of stock']]],
        ['rows', 'Total', [['Subtotal', 'EGP 1,185.00'], ['Delivery and fees', 'TBD']]]] }),
      S('M10', 'Checkout', { title: 'Checkout', back: true, bar: 'Confirm order', barNote: 'You can cancel within 30 minutes.', blocks: [
        ['rows', 'Your order', [['Composite syringe A2 x 2', 'EGP 840.00'], ['Nitrile gloves x 1', 'EGP 285.00'], ['Bonding agent x 1', 'EGP 650.00'], ['Total', 'EGP 1,775.00']]],
        ['fields', 'Delivery for this order', [['Recipient name', 'Full name'], ['Mobile number', '01XXXXXXXXX'], ['Address', 'Street, building, floor'], ['Area', 'Select an area']]],
        ['h2', 'Payment'], ['radio', [['Cash on delivery', 1], ['Pay online', 0, 'Not available yet']]]] }),
      S('M11', 'Order received', { title: 'Order received', blocks: [
        ['rows', null, [['Order number', 'DS-000123'], ['Status', 'Received'], ['Payment', 'Cash on delivery'], ['Total', 'EGP 1,775.00']]],
        ['p', 'We process orders during working hours. Hours: TBD.'], ['btn', 'View orders']] })
    ]],
    ['2.3 Account and access', [
      S('M05', 'Create account', { title: 'Create account', back: true, blocks: [
        ['p', 'You need an account to place an order.'],
        ['fields', null, [['Full name', 'Your name'], ['Mobile number', 'Egyptian mobile, 01XXXXXXXXX'], ['Email (optional)', 'name@example.com'], ['Password', 'At least 8 characters']]],
        ['checks', [['I agree to the Terms and Privacy policy', 1], ['Send me offers and news (optional)', 0]]],
        ['btn', 'Create account']] }),
      S('M06', 'Sign in', { title: 'Sign in', back: true, blocks: [
        ['note', 'Sign in to continue to checkout.'],
        ['fields', null, [['Mobile number', '01XXXXXXXXX'], ['Password', 'Password']]],
        ['btn', 'Sign in'], ['links', ['Forgot access', 'Create account'], -1, 'primary']] }),
      S('M07', 'Recover access', { title: 'Recover access', back: true, blocks: [
        ['p', 'Enter your mobile number. We will show the steps that are available for your account.'],
        ['fields', null, [['Mobile number', '01XXXXXXXXX']]], ['btn', 'Continue'],
        ['note', 'If you cannot recover access, contact support. Contact channels: TBD.']] }),
      S('M08', 'Account', { title: 'Account', nav: 4, blocks: [
        ['rows', 'Your details', [['Name', 'Dr. Sample Name'], ['Mobile number', '01XXXXXXXXX'], ['Email', 'Not set'], ['Language', 'English'], ['Eligibility', 'Pending review']]],
        ['checks', [['Order updates by SMS or call (needed for delivery)', 1], ['Push notifications for order status (optional)', 0], ['Offers and news (optional)', 0]]],
        ['note', 'Notifications are optional. Your order page is always the source of truth.']] }),
      S('M09', 'Eligibility', { title: 'Eligibility', back: true, blocks: [
        ['rows', null, [['Status', 'Pending review'], ['Submitted', 'TBD']]],
        ['p', 'Documents required: TBD, set after legal review.'], ['btn', 'Upload documents'],
        ['note', 'Some items cannot be bought until your eligibility is approved.']] })
    ]],
    ['2.4 Orders and tracking', [
      S('M12', 'Orders', { title: 'Orders', nav: 3, blocks: [
        ['rows', null, [['DS-000123, 12 Nov', 'Received'], ['DS-000118, 03 Nov', 'Delivered'], ['DS-000104, 21 Oct', 'Cancelled']]],
        ['vlinks', ['Reorder DS-000123', 'Reorder DS-000118']],
        ['note', 'Reorder fills a new cart with current prices and stock. It does not place an order.']] }),
      S('M13', 'Order detail', { title: 'Order DS-000123', back: true, blocks: [
        ['rows', 'Status', [['Order', 'Received'], ['Delivery', 'Not shipped'], ['Payment', 'Cash on delivery']]],
        ['rows', 'Items', [['Composite syringe A2 x 2', 'EGP 840.00'], ['Nitrile gloves x 1', 'EGP 285.00'], ['Bonding agent x 1', 'EGP 650.00'], ['Total', 'EGP 1,775.00']]],
        ['vlinks', ['Cancel order, 28 minutes left', 'Request a change', 'Return or complaint']],
        ['note', 'You can cancel for 30 minutes after confirming. Changes are possible until the carrier collects the order.']] })
    ]],
    ['2.5 Returns and support', [
      S('M14', 'Return or complaint', { title: 'Return or complaint', back: true, bar: 'Send request', blocks: [
        ['fields', null, [['Order', 'Select an order'], ['Item and quantity', 'Select an item'], ['Reason', 'Select a reason'], ['What do you want?', 'Select an outcome'], ['Photos (optional)', 'Add photos']]],
        ['note', 'This sends a request for review. It is not an instant decision.']] }),
      S('M15', 'Case status', { title: 'Case C-0045', back: true, blocks: [
        ['rows', null, [['Type', 'Return'], ['Order', 'DS-000123'], ['Status', 'Under review']]],
        ['rows', 'Steps', [['Request received', 'Done'], ['Item received', 'Waiting'], ['Quality check', 'Waiting'], ['Refund approved', 'Waiting'], ['Refund paid', 'Waiting']]],
        ['note', 'Refund approved and refund paid are separate steps. Time limits: TBD.']] }),
      S('M16', 'Help and policies', { title: 'Help', nav: 4, blocks: [
        ['rows', 'Contact', [['Phone', 'TBD'], ['WhatsApp', 'TBD'], ['Working hours', 'TBD']]],
        ['rows', 'Policies', [['Terms', 'Pending legal review'], ['Privacy', 'Pending legal review'], ['Delivery', 'Pending legal review'], ['Returns', 'Pending legal review'], ['Cancellation', 'Pending legal review']]],
        ['note', 'Notification settings are in Account.']] })
    ]]
  ];
  const out = await layoutGroups('04 Customer Mobile', 'Customer Mobile', groups, buildMobileScreen);
  return 'Customer Mobile built: ' + out.length + ' screens (' + out.join(', ') + ')';
}

// ---- T05_admin.js
// ===== T05: all 32 Super Admin screens, grouped by area =====
// Placeholder content: names, numbers and dates are samples. Anything not decided is TBD. Missing money is UNKNOWN, never zero.
async function T05_admin() {
  await initH();
  await loadKit();
  const S = (id, name, nav, blocks, extra) => Object.assign({ id, name, nav, blocks }, extra || {});
  const groups = [
    ['3.1 Access and overview', [
      S('A01', 'Sign in and two-step check', null, [
        ['h', 'Sign in'], ['fields', null, [['Email', 'name@example.com'], ['Password', 'Password']]], ['btn', 'Continue', 'Primary', 400],
        ['h2', 'Two-step verification'], ['fields', null, [['Code', '6-digit code']]], ['btn', 'Verify', 'Secondary', 400],
        ['note', 'Every sign-in attempt is logged. Owner and finance users must use two-step verification.']], { auth: true }),
      S('A02', 'Dashboard', 0, [['h', 'Today'],
        ['rows', 'To do today', [['Orders to confirm', '3'], ['Orders to pack', '5'], ['Deliveries to hand over', '2'], ['Stock alerts', 'UNKNOWN'], ['Cash differences open', 'UNKNOWN']]],
        ['rows', 'Waiting for your approval', [['Price change', 'Review'], ['Purchase order', 'Review'], ['Refund', 'Review']]]])
    ]],
    ['3.2 Catalog and pricing', [
      S('A03', 'SKU list', 1, [['h', 'SKUs'], ['btns', [['New SKU', 'Primary']]], ['tabsrow', ['All', 'Draft', 'In review', 'Published'], 0],
        ['table', ['SKU', 'Name', 'Category', 'Status', 'Stock'], [
          ['4892-A2', 'Composite syringe A2, 4 g', 'Restorative', 'Published', 'In stock'],
          ['5120-M', 'Nitrile gloves, medium', 'Consumables', 'Published', 'In stock'],
          ['6310-D', 'Diamond burs set, coarse', 'Instruments', 'Draft', 'No stock'],
          ['7005-C', 'Cotton rolls no. 2', 'Consumables', 'Published', '!Out of stock']]]]),
      S('A04', 'SKU editor', 1, [['h', 'Composite syringe, 4 g'], ['tabsrow', ['Details', 'Images and documents', 'Selling rules', 'Quality check', 'Approval'], 0],
        ['fields', null, [['Name', 'Composite syringe, 4 g'], ['Pack', '1 syringe'], ['Shade', 'A2'], ['Unit', 'Syringe']]],
        ['notice', 'This SKU cannot be published yet. Evidence and approval are missing.'],
        ['btns', [['Send for review', 'Primary'], ['Save draft', 'Secondary']]],
        ['note', 'Draft, then review, then owner approval. Nothing publishes automatically.']]),
      S('A05', 'Prices and approvals', 1, [['h', 'Prices'],
        ['table', ['SKU', 'Current price', 'Proposed', 'Landed cost', 'Status'], [
          ['4892-A2', 'EGP 420.00', 'EGP 450.00', 'EGP 360.00', 'Waiting for owner'],
          ['5120-M', 'EGP 285.00', 'EGP 285.00', 'UNKNOWN', 'No change'],
          ['6310-D', 'EGP 340.00', 'EGP 300.00', 'EGP 320.00', '!Below cost, blocked']]],
        ['btns', [['Approve selected', 'Primary'], ['Reject', 'Secondary']]],
        ['note', 'Staff can propose prices. Only the owner can publish them. Prices below cost are blocked.']]),
      S('A06', 'Campaigns', 1, [['h', 'Campaigns'], ['btns', [['New campaign', 'Primary']]],
        ['table', ['Campaign', 'Status', 'Items', 'Approval'], [['Campaign sample', 'Draft', '4 SKUs', 'Not requested'], ['Campaign sample 2', 'In review', '2 SKUs', 'Waiting for owner']]],
        ['note', 'Discount rules are TBD. A campaign cannot go live without owner approval.']]),
      S('A07', 'Bundles', 1, [['h', 'Bundles'], ['btns', [['New bundle', 'Primary']]],
        ['table', ['Bundle', 'Items', 'Price', 'Status'], [['Bundle sample', '3 SKUs', 'UNKNOWN', 'Draft']]],
        ['note', 'A bundle cannot be activated if a part is out of stock or has no price. Returning part of a bundle: TBD.']])
    ]],
    ['3.3 Inventory and QC', [
      S('A08', 'Inventory and lots', 2, [['h', 'Inventory'],
        ['table', ['SKU', 'Available', 'Reserved', 'Quarantine', 'Next expiry'], [['4892-A2', '12', '2', '0', '2027-03'], ['5120-M', '40', '5', '0', '2027-08'], ['7005-C', '0', '0', '0', 'Not applicable']]],
        ['note', 'Stock in quarantine or with a disputed count cannot be sold. Lots with the earliest expiry sell first.']]),
      S('A09', 'Goods receipt and quality check', 2, [['h', 'Receive goods'],
        ['fields', null, [['Purchase order', 'Select an approved PO'], ['Invoice or delivery note', 'Add document']]],
        ['table', ['SKU', 'Ordered', 'Received', 'Lot', 'Expiry'], [['4892-A2', '20', '20', 'Lot 2026-11A', '2027-03'], ['5120-M', '50', '45', 'Lot 5521', '2027-08']]],
        ['btns', [['Save receipt', 'Primary']]],
        ['note', 'Partial receipts are allowed. Stock is not released until the quality check passes.']]),
      S('A10', 'Stocktake', 2, [['h', 'Weekly stocktake'],
        ['table', ['SKU', 'Counted', 'On record', 'Difference', 'Status'], [['4892-A2', '12', '12', '0', 'Matches'], ['5120-M', '38', '40', '-2', '!Recount needed']]],
        ['btns', [['Submit count', 'Primary']]],
        ['note', 'A second person approves every adjustment. A disputed count cannot be sold.']]),
      S('A11', 'Stock and expiry alerts', 2, [['h', 'Stock and expiry alerts'],
        ['table', ['SKU', 'Alert', 'Detail', 'Status'], [['5120-M', 'Near expiry', 'Expiry threshold: TBD', 'Open'], ['7005-C', 'Low stock', 'Stock threshold: TBD', 'Acknowledged']]],
        ['note', 'No automatic purchasing. The owner sets the thresholds.']])
    ]],
    ['3.4 Purchasing', [
      S('A12', 'Distributors', 3, [['h', 'Distributors'], ['btns', [['Add distributor', 'Primary']]],
        ['table', ['Distributor', 'Contact', 'Documents', 'Verification'], [['Distributor sample', 'TBD', 'Terms on file', 'Verified'], ['Distributor sample 2', 'TBD', 'No documents', 'Not verified']]],
        ['note', 'Distributors are records for internal use. They do not get seller accounts.']]),
      S('A13', 'Compare offers', 3, [['h', 'Compare offers'],
        ['table', ['Distributor', 'Unit', 'Price', 'Date', 'Comparable'], [['Distributor sample', 'Syringe 4 g', 'EGP 340.00', '2026-11-10', 'Yes'], ['Distributor sample 2', 'Box of 5 syringes', 'EGP 1,600.00', '2026-11-12', '!No, different unit']]],
        ['note', 'Nothing is chosen automatically. Offers with different units or missing fields are marked as not comparable.']]),
      S('A14', 'Purchase orders', 3, [['h', 'Purchase orders'], ['btns', [['New purchase order', 'Primary']]], ['tabsrow', ['All', 'Draft', 'Owner approved', 'Sent', 'Partly received'], 0],
        ['table', ['PO', 'Distributor', 'Total', 'Status'], [['PO-0007', 'Distributor sample', 'EGP 8,000.00', 'Draft'], ['PO-0006', 'Distributor sample 2', 'EGP 3,200.00', 'Partly received']]],
        ['note', 'A purchase order cannot be sent before the owner approves it.']]),
      S('A15', 'Purchase order detail', 3, [['h', 'PO-0007'],
        ['rows', 'Order', [['Distributor', 'Distributor sample'], ['Status', 'Draft, waiting for owner'], ['Offer reference', 'Offer 2026-11-10']]],
        ['table', ['SKU', 'Quantity', 'Unit cost', 'Landed cost'], [['4892-A2', '20', 'EGP 340.00', 'UNKNOWN']]],
        ['notice', 'Landed cost is unknown. Add fees before sending for approval.'],
        ['btns', [['Send for owner approval', 'Primary'], ['Save draft', 'Secondary']]],
        ['note', 'Nothing is committed to a distributor without owner approval.']])
    ]],
    ['3.5 Orders and fulfillment', [
      S('A16', 'Orders', 4, [['h', 'Orders'], ['tabsrow', ['All', 'Needs review', 'To pack', 'Shipped'], 0],
        ['table', ['Order', 'Customer', 'Status', 'Payment', 'Total'], [['DS-000123', 'Dr. Sample', 'Received', 'Cash on delivery, not paid', 'EGP 1,775.00'], ['DS-000118', 'Dr. Sample 2', 'Delivered', 'Cash on delivery, with carrier', 'EGP 640.00']]],
        ['note', 'Delivery status and payment status are shown separately. Working hours: TBD.']]),
      S('A17', 'Order detail and change', 4, [['h', 'Order DS-000123'],
        ['rows', 'Order', [['Status', 'Received'], ['Reserved lots', 'Lot 2026-11A'], ['Support notes', 'None']]],
        ['h2', 'Request a change'],
        ['table', ['Item', 'Before', 'After', 'Difference'], [['Composite syringe A2 x 2', 'EGP 840.00', 'EGP 420.00', '-EGP 420.00']]],
        ['btns', [['Send change to customer', 'Primary'], ['Cancel', 'Secondary']]],
        ['note', 'Changes are possible until the carrier collects the order. The customer must agree before any change that affects them.']]),
      S('A18', 'Pick and pack', 4, [['h', 'Pick and pack'],
        ['table', ['SKU', 'Quantity', 'Lot', 'Checked'], [['4892-A2', '2', 'Lot 2026-11A', 'Yes'], ['5120-M', '1', 'Lot 5521', 'No']]],
        ['notice', 'One item is not checked. The order cannot ship in parts.'],
        ['btns', [['Mark as packed', 'Primary']]],
        ['note', 'All items must be checked before one shipment is handed to the carrier.']]),
      S('A19', 'Delivery and attempts', 4, [['h', 'Delivery'],
        ['rows', null, [['Carrier', 'TBD'], ['Shipment reference', 'TBD'], ['Attempt 1', 'Reason and date: TBD'], ['Attempt 2', 'Customer must be notified first']]],
        ['fields', null, [['Customer notice before attempt 2', 'Add proof'], ['Failure reason', 'Select a reason']]],
        ['btns', [['Save attempt', 'Primary'], ['Return to sender', 'Secondary']]],
        ['note', 'After two failed attempts the order returns to us. Notice channel: TBD.']]),
      S('A32', 'Customer cases', 4, [['h', 'Customer cases'],
        ['table', ['Case', 'Type', 'Order', 'Assigned to', 'Status'], [['C-0045', 'Return', 'DS-000123', 'Staff sample', 'Under review'], ['C-0046', 'Cancel after 30 minutes', 'DS-000118', 'Unassigned', 'Open']]],
        ['note', 'Service hours: TBD.']])
    ]],
    ['3.6 Returns and claims', [
      S('A20', 'Returns', 5, [['h', 'Returns'],
        ['table', ['Case', 'Order', 'Reason', 'Status', 'Refund'], [['C-0045', 'DS-000123', 'Damaged item', 'Under review', 'Not started'], ['C-0044', 'DS-000104', 'Wrong item', 'Item received', 'Waiting']]],
        ['note', 'Nothing is accepted automatically.']]),
      S('A21', 'Return case and quality check', 5, [['h', 'Case C-0045'],
        ['rows', null, [['Order', 'DS-000123'], ['Reason', 'Damaged item'], ['Photos', '2 files'], ['Item received', 'Not yet']]],
        ['rows', 'Quality check', [['Inspection due', 'Within 3 working days of receipt'], ['Decision', 'Restock, quarantine, destroy or return to distributor']]],
        ['btns', [['Record decision', 'Primary']]],
        ['note', 'A returned item cannot be sold again before the quality check. Time limits for non-defective returns: TBD.']]),
      S('A22', 'Distributor claims', 5, [['h', 'Distributor claims'],
        ['table', ['Claim', 'Distributor', 'PO and lot', 'Credit note', 'Status'], [['CL-0003', 'Distributor sample', 'PO-0006, Lot 5521', 'Not received', 'Open']]],
        ['note', 'Credit is recorded only when a real credit note is attached. Delay period: TBD.']])
    ]],
    ['3.7 Finance and reconciliation', [
      S('A23', 'Payments and collections', 6, [['h', 'Payments and collections'],
        ['table', ['Reference', 'Order', 'Held by', 'Gross', 'Fees', 'Net'], [['COD-0091', 'DS-000118', 'Carrier', 'EGP 640.00', 'UNKNOWN', 'UNKNOWN'], ['COD-0088', 'DS-000104', 'Company', 'EGP 285.00', 'EGP 10.00', 'EGP 275.00']]],
        ['note', 'Cash with the carrier is not counted as received by us. Unknown amounts stay unknown.']]),
      S('A24', 'Daily reconciliation', 6, [['h', 'Daily reconciliation'],
        ['table', ['Order', 'Statement', 'Fees', 'Net', 'Difference'], [['DS-000118', 'Carrier statement 11-20', 'UNKNOWN', 'UNKNOWN', 'Open']]],
        ['btns', [['Start investigation', 'Primary'], ['Add statement', 'Secondary']]],
        ['note', 'Differences are never settled automatically. An open difference starts an investigation.']]),
      S('A25', 'Weekly approval', 6, [['h', 'Weekly approval'],
        ['rows', null, [['Week', '2026-11-16 to 2026-11-22'], ['Open differences', 'UNKNOWN'], ['Escalation', 'After 2 working days']]],
        ['btns', [['Approve week', 'Primary'], ['Add correction', 'Secondary']]],
        ['note', 'Staff cannot approve losses or write-offs. A correction links to the original entry and leaves it unchanged.']]),
      S('A26', 'Refunds and disputes', 6, [['h', 'Refunds and disputes'], ['tabsrow', ['Refunds', 'Chargebacks'], 0],
        ['table', ['Refund', 'Case', 'Approved by', 'Paid', 'Proof'], [['RF-0002', 'C-0045', 'Waiting', 'No', 'Missing']]],
        ['note', 'A refund is closed only with proof of payment. Failed or late refunds are never retried automatically.']])
    ]],
    ['3.8 Reports and analytics', [
      S('A27', 'Pilot results', 7, [['h', 'Pilot results'],
        ['rows', null, [['SKUs on sale', 'Target 20 to 40'], ['Different buyers', 'Target 10 to 20'], ['Delivered and paid orders', 'Target 20 to 30 in 6 weeks'], ['Fixed costs', 'Shown separately'], ['Contribution of positive orders', 'UNKNOWN']]],
        ['note', 'Numbers without documents are not combined.']]),
      S('A28', 'Delivery and margin', 7, [['h', 'Delivery and margin'], ['tabsrow', ['Delivery by area', 'Margin by SKU'], 0],
        ['table', ['Area', 'Orders', 'Cost', 'Attempts', 'Outcome'], [['Area sample', 'UNKNOWN', 'UNKNOWN', 'UNKNOWN', 'UNKNOWN']]],
        ['note', 'Missing cost is UNKNOWN, never zero. Cash held by a carrier is not mixed with cash we received.']])
    ]],
    ['3.9 Users, audit and risk', [
      S('A29', 'Users and permissions', 8, [['h', 'Users and permissions'], ['btns', [['Add user', 'Primary']]],
        ['table', ['User', 'Role', 'Two-step', 'Finance access', 'Status'], [['Owner sample', 'Owner', 'On', 'Yes', 'Active'], ['Staff sample', 'Staff', 'On', 'Read only', 'Active']]],
        ['note', 'Every person has their own account. Access can be turned off at once.']]),
      S('A30', 'Security events', 8, [['h', 'Security events'],
        ['table', ['When', 'Who', 'What', 'Detail'], [['2026-11-22 10:14', 'Owner sample', 'Approved price', 'SKU 4892-A2'], ['2026-11-22 09:02', 'Staff sample', 'Signed in', 'Two-step passed']]],
        ['note', 'Events cannot be deleted. Retention period: TBD.']]),
      S('A31', 'Cash on delivery refusals', 8, [['h', 'Cash on delivery refusals'],
        ['table', ['Customer', 'Refusals', 'Real reason', 'Contacted', 'Decision'], [['Dr. Sample', '2', 'Customer changed mind', 'Yes', 'Owner to decide']]],
        ['btns', [['Keep cash on delivery', 'Primary'], ['Require prepayment', 'Secondary']]],
        ['note', 'No automatic limit or ban. The owner can require prepayment for a customer and review it later.']])
    ]]
  ];
  const out = await layoutGroups('05 Super Admin', 'Super Admin', groups, buildAdminScreen);
  return 'Super Admin built: ' + out.length + ' screens (' + out.join(', ') + ')';
}

// ---- T06_modes.js
// ===== T06: dark / light for the selected screens =====
// Paid plans: switches the Color collection mode on the selection.
// Free plan (1 mode per collection): "Dark" makes a recoloured dark COPY next to each selected screen.
function selectedScreens() {
  const sel = figma.currentPage.selection.filter(n => n.type === 'FRAME' || n.type === 'COMPONENT' || n.type === 'SECTION');
  if (!sel.length) throw new Error('Select one or more screens first, then run this again.');
  return sel;
}
async function T06_dark() {
  const sel = selectedScreens();
  const cols = await figma.variables.getLocalVariableCollectionsAsync();
  const col = cols.find(c => c.name === 'Color');
  if (!col) throw new Error('Run step 1 first.');
  const dm = col.modes.find(m => m.name === 'Dark');
  if (dm) { for (const n of sel) n.setExplicitVariableModeForCollection(col, dm.modeId); return 'Dark mode applied to ' + sel.length + ' screen(s).'; }
  // Free plan: copy and rebind colours to the dark collection
  const all = await figma.variables.getLocalVariablesAsync();
  const lightById = {}, darkByName = {};
  for (const v of all) { if (v.name.startsWith('dark/')) darkByName[v.name] = v; else lightById[v.id] = v; }
  if (!Object.keys(darkByName).length) throw new Error('No dark colours found. Run step 1 again.');
  let copies = 0;
  for (const n of sel) {
    const c = n.clone();
    c.name = n.name + ' (dark)';
    c.x = n.x + n.width + 120; c.y = n.y;
    const nodes = [c].concat(c.findAll(() => true));
    for (const node of nodes) {
      for (const prop of ['fills', 'strokes']) {
        const paints = node[prop];
        if (!Array.isArray(paints) || !paints.length) continue;
        node[prop] = paints.map(p => {
          const b = p.boundVariables && p.boundVariables.color;
          const lv = b && lightById[b.id];
          const dv = lv && darkByName['dark/' + lv.name];
          return dv ? figma.variables.setBoundVariableForPaint(p, 'color', dv) : p;
        });
      }
    }
    copies++;
  }
  return 'Made ' + copies + ' dark copy/copies next to the selected screen(s).';
}
async function T06_light() {
  const sel = selectedScreens();
  const cols = await figma.variables.getLocalVariableCollectionsAsync();
  const col = cols.find(c => c.name === 'Color');
  if (!col) throw new Error('Run step 1 first.');
  const lm = col.modes.find(m => m.name === 'Light');
  const dm = col.modes.find(m => m.name === 'Dark');
  if (!dm) throw new Error('On the Free plan dark screens are copies. Delete the "(dark)" copy to go back.');
  for (const n of sel) n.setExplicitVariableModeForCollection(col, lm.modeId);
  return 'Light mode applied to ' + sel.length + ' screen(s).';
}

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
