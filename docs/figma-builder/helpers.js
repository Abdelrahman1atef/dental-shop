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
