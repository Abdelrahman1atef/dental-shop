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
