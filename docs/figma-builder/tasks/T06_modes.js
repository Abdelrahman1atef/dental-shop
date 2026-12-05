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
