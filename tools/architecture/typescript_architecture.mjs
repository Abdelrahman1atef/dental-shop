import path from 'node:path';
import { createRequire } from 'node:module';
import { fileURLToPath } from 'node:url';

const sourceExtensions = ['.ts', '.tsx', '.js', '.jsx', '.mts', '.cts'];

export function inspectGraph(root, ts) {
  const fs = ts.sys;
  const configPath = path.join(root, 'tsconfig.json');
  const configFile = ts.readConfigFile(configPath, fs.readFile);
  if (configFile.error) throw new Error(`ARCH-WEB-001 ${configPath}: ${ts.flattenDiagnosticMessageText(configFile.error.messageText, '\n')}`);
  const config = ts.parseJsonConfigFileContent(configFile.config, fs, root, undefined, configPath);
  if (config.errors.length) throw new Error(config.errors.map((e) => `ARCH-WEB-001 ${ts.flattenDiagnosticMessageText(e.messageText, '\n')}`).join('\n'));
  const files = config.fileNames.filter((f) => /[\\/]src[\\/]/.test(f) && !/\.(test|spec)\.[cm]?[jt]sx?$/.test(f) && !/\.d\.ts$/.test(f));
  if (!files.length) throw new Error(`ARCH-WEB-001 ${configPath}: no production source files discovered`);
  const program = ts.createProgram(files, { ...config.options, noEmit: true });
  const syntax = program.getSyntacticDiagnostics();
  if (syntax.length) throw new Error(syntax.map((d) => {
    const pos = d.file.getLineAndCharacterOfPosition(d.start ?? 0);
    return `ARCH-WEB-002 ${path.relative(root, d.file.fileName)}:${pos.line + 1} ${ts.flattenDiagnosticMessageText(d.messageText, ' ')}`;
  }).join('\n'));
  const graph = new Map(files.map((f) => [path.resolve(f), new Set()]));
  const diagnosticsOut = [];
  for (const file of files) {
    const source = program.getSourceFile(file);
    if (!source) continue;
    const visit = (node) => {
      let specifier;
      if ((ts.isImportDeclaration(node) || ts.isExportDeclaration(node)) && node.moduleSpecifier && ts.isStringLiteral(node.moduleSpecifier)) specifier = node.moduleSpecifier.text;
      if (ts.isCallExpression(node) && node.arguments.length === 1 && ts.isStringLiteral(node.arguments[0]) && (node.expression.kind === ts.SyntaxKind.ImportKeyword || (ts.isIdentifier(node.expression) && node.expression.text === 'require'))) specifier = node.arguments[0].text;
      if (specifier) {
        const resolved = ts.resolveModuleName(specifier, file, config.options, fs).resolvedModule?.resolvedFileName;
        if (resolved && path.resolve(resolved) !== path.resolve(root) && /[\\/]customer-(?:web|mobile)[\\/]src[\\/]|[\\/]admin-web[\\/]src[\\/]/.test(path.resolve(resolved)) && !path.resolve(resolved).startsWith(path.resolve(root) + path.sep)) {
          const pos = source.getLineAndCharacterOfPosition(node.getStart(source));
          diagnosticsOut.push(`ARCH-WEB-006 ${path.relative(root, file)}:${pos.line + 1} cross-application import is forbidden (${specifier})`);
        }
        if (resolved && graph.has(path.resolve(resolved))) {
          graph.get(path.resolve(file)).add(path.resolve(resolved));
          const from = layer(root, file);
          const to = layer(root, resolved);
          const sameFeature = from.startsWith('feature:') && from === to;
          const allowed = from === 'app' || from === 'outside' || to === 'core' || sameFeature;
          if (!allowed) {
            const pos = source.getLineAndCharacterOfPosition(node.getStart(source));
            diagnosticsOut.push(`ARCH-WEB-003 ${path.relative(root, file)}:${pos.line + 1} ${from} cannot import ${to} (${specifier})`);
          }
        }
      }
      if (layer(root, file).startsWith('feature:') && ts.isCallExpression(node) && ts.isIdentifier(node.expression) && node.expression.text === 'fetch') {
        const pos = source.getLineAndCharacterOfPosition(node.getStart(source));
        diagnosticsOut.push(`ARCH-WEB-005 ${path.relative(root, file)}:${pos.line + 1} feature bypasses the typed shared API client`);
      }
      ts.forEachChild(node, visit);
    };
    visit(source);
  }
  const cycles = findCycles(graph);
  for (const cycle of cycles) diagnosticsOut.push(`ARCH-WEB-004 ${cycle.map((f) => path.relative(root, f)).join(' -> ')}`);
  return { files: files.length, edges: [...graph.values()].reduce((n, e) => n + e.size, 0), diagnostics: diagnosticsOut };
}

function layer(root, file) {
  const rel = path.relative(path.join(root, 'src'), file).replaceAll('\\', '/');
  if (rel.startsWith('app/')) return 'app';
  if (rel.startsWith('core/')) return 'core';
  if (rel.startsWith('features/')) return `feature:${rel.split('/')[1]}`;
  return 'outside';
}

function findCycles(graph) {
  const state = new Map(); const stack = []; const cycles = [];
  const visit = (node) => {
    if (state.get(node) === 2) return;
    if (state.get(node) === 1) { const start = stack.indexOf(node); cycles.push([...stack.slice(start), node]); return; }
    state.set(node, 1); stack.push(node);
    for (const next of graph.get(node) ?? []) visit(next);
    stack.pop(); state.set(node, 2);
  };
  for (const node of graph.keys()) visit(node);
  return cycles;
}

export function loadTypeScript(appRoot) {
  const require = createRequire(path.join(appRoot, 'package.json'));
  return require('typescript');
}

if (process.argv[1] && path.resolve(process.argv[1]) === path.resolve(fileURLToPath(import.meta.url))) {
  const root = path.resolve(process.argv[2] ?? '.');
  try {
    const result = inspectGraph(root, loadTypeScript(root));
    console.log(`ARCH-WEB: ${result.files} source files, ${result.edges} resolved edges`);
    result.diagnostics.forEach((line) => console.error(line));
    if (!result.files || result.diagnostics.length) process.exitCode = 1;
  } catch (error) { console.error(String(error)); process.exitCode = 1; }
}
