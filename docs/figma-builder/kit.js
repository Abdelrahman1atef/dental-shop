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
