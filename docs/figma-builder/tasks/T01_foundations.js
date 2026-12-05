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
