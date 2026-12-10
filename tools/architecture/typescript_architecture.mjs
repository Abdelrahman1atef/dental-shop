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
  const sourceRoot = path.join(root, 'src');
  const discovered = fs.readDirectory(sourceRoot, sourceExtensions, ['**/node_modules/**'], ['**/*'])
    .filter((f) => !/\.(test|spec)\.[cm]?[jt]sx?$/.test(f) && !/\.d\.ts$/.test(f));
  const files = config.fileNames.filter((f) => /[\\/]src[\\/]/.test(f) && !/\.(test|spec)\.[cm]?[jt]sx?$/.test(f) && !/\.d\.ts$/.test(f));
  if (!files.length) throw new Error(`ARCH-WEB-001 ${configPath}: no production source files discovered`);
  const normalizedDiscovered = new Set(discovered.map((f) => path.resolve(f)));
  const normalizedConfigured = new Set(files.map((f) => path.resolve(f)));
  const missingFromConfig = [...normalizedDiscovered].filter((f) => !normalizedConfigured.has(f));
  if (missingFromConfig.length) throw new Error(`ARCH-WEB-001 tsconfig omits production sources: ${missingFromConfig.map((f) => path.relative(root, f)).join(', ')}`);
  const program = ts.createProgram(config.fileNames, { ...config.options, noEmit: true });
  const syntax = program.getSyntacticDiagnostics();
  if (syntax.length) throw new Error(syntax.map((d) => {
    const pos = d.file.getLineAndCharacterOfPosition(d.start ?? 0);
    return `ARCH-WEB-002 ${path.relative(root, d.file.fileName)}:${pos.line + 1} ${ts.flattenDiagnosticMessageText(d.messageText, ' ')}`;
  }).join('\n'));
  const semantic = program.getSemanticDiagnostics().filter((d) => d.code === 2307 || d.code === 2305 || d.code === 2306);
  if (semantic.length) throw new Error(semantic.map((d) => {
    const pos = d.file.getLineAndCharacterOfPosition(d.start ?? 0);
    return `ARCH-WEB-007 ${path.relative(root, d.file.fileName)}:${pos.line + 1} ${ts.flattenDiagnosticMessageText(d.messageText, ' ')}`;
  }).join('\n'));
  const checker = program.getTypeChecker();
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
        if (!resolved && isInternalSpecifier(specifier, config.options.paths ?? {})
          && !internalAssetExists(specifier, file, root, config.options, fs)) {
          const pos = source.getLineAndCharacterOfPosition(node.getStart(source));
          diagnosticsOut.push(`ARCH-WEB-007 ${path.relative(root, file)}:${pos.line + 1} unresolved internal dependency (${specifier})`);
        }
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
      const relativeFile = path.relative(root, file).replaceAll('\\', '/');
      const approvedTransportBoundary = relativeFile === 'src/core/api/client.ts';
      if (!approvedTransportBoundary && isTransportCall(node, checker, ts)) {
        const pos = source.getLineAndCharacterOfPosition(node.getStart(source));
        diagnosticsOut.push(`ARCH-WEB-005 ${path.relative(root, file)}:${pos.line + 1} feature bypasses the typed shared Axios/API client`);
      }
      ts.forEachChild(node, visit);
    };
    visit(source);
  }
  const cycles = findCycles(graph);
  for (const cycle of cycles) diagnosticsOut.push(`ARCH-WEB-004 ${cycle.map((f) => path.relative(root, f)).join(' -> ')}`);
  return { files: files.length, edges: [...graph.values()].reduce((n, e) => n + e.size, 0), diagnostics: diagnosticsOut };
}

function isInternalSpecifier(specifier, paths) {
  if (specifier.startsWith('.')) return true;
  return Object.keys(paths).some((pattern) => {
    const wildcard = pattern.indexOf('*');
    if (wildcard < 0) return specifier === pattern;
    const prefix = pattern.slice(0, wildcard);
    const suffix = pattern.slice(wildcard + 1);
    return specifier.startsWith(prefix) && specifier.endsWith(suffix);
  });
}

function internalAssetExists(specifier, importer, root, options, fs) {
  const candidates = [];
  if (specifier.startsWith('.')) candidates.push(path.resolve(path.dirname(importer), specifier));
  const baseUrl = options.baseUrl ? path.resolve(root, options.baseUrl) : root;
  for (const [pattern, targets] of Object.entries(options.paths ?? {})) {
    const wildcard = pattern.indexOf('*');
    let captured;
    if (wildcard < 0) {
      if (specifier !== pattern) continue;
      captured = '';
    } else {
      const prefix = pattern.slice(0, wildcard);
      const suffix = pattern.slice(wildcard + 1);
      if (!specifier.startsWith(prefix) || !specifier.endsWith(suffix)) continue;
      captured = specifier.slice(prefix.length, specifier.length - suffix.length);
    }
    for (const target of targets) candidates.push(path.resolve(baseUrl, target.replace('*', captured)));
  }
  return candidates.some((candidate) => [candidate, ...sourceExtensions.map((extension) => candidate + extension), path.join(candidate, 'index.ts'), path.join(candidate, 'index.tsx')].some((entry) => fs.fileExists(entry)));
}

function isTransportCall(node, checker, ts) {
  if (!ts.isCallExpression(node)) return false;
  const expression = node.expression;
  if (expression.kind === ts.SyntaxKind.ImportKeyword && node.arguments.length === 1
    && ts.isStringLiteral(node.arguments[0]) && /^(axios|node-fetch|cross-fetch|ky)$/.test(node.arguments[0].text)) return true;
  if (isGlobalFetchExpression(expression, checker, ts)) return true;
  if (ts.isPropertyAccessExpression(expression) || ts.isElementAccessExpression(expression)) {
    if (isTransportSymbol(checker.getSymbolAtLocation(expression.expression), checker, ts, new Set())) return true;
  }
  return isTransportSymbol(checker.getSymbolAtLocation(expression), checker, ts, new Set());
}

function isGlobalFetchExpression(node, checker, ts) {
  if (ts.isIdentifier(node) && node.text === 'fetch') {
    return !importModule(checker.getSymbolAtLocation(node), ts);
  }
  if (ts.isPropertyAccessExpression(node) && node.name.text === 'fetch'
    && ['window', 'globalThis', 'self', 'document.defaultView'].includes(node.expression.getText())) return true;
  return ts.isElementAccessExpression(node) && node.argumentExpression && ts.isStringLiteral(node.argumentExpression)
    && node.argumentExpression.text === 'fetch' && ['window', 'globalThis', 'self'].includes(node.expression.getText());
}

function isTransportSymbol(symbol, checker, ts, seen) {
  if (!symbol || seen.has(symbol)) return false;
  seen.add(symbol);
  if (symbol.flags & ts.SymbolFlags.Alias) {
    const target = checker.getAliasedSymbol(symbol);
    if (target !== symbol && isTransportSymbol(target, checker, ts, seen)) return true;
  }
  const moduleName = importModule(symbol, ts);
  if (moduleName && /^(axios|node-fetch|cross-fetch|ky)$/.test(moduleName)) return true;
  for (const declaration of symbol.declarations ?? []) {
    if (ts.isVariableDeclaration(declaration) && declaration.initializer) {
      const init = declaration.initializer;
      if (isGlobalFetchExpression(init, checker, ts)) return true;
      if (ts.isCallExpression(init) && init.expression.kind === ts.SyntaxKind.ImportKeyword
        && init.arguments[0] && ts.isStringLiteral(init.arguments[0])
        && /^(axios|node-fetch|cross-fetch|ky)$/.test(init.arguments[0].text)) return true;
      if ((ts.isIdentifier(init) || ts.isPropertyAccessExpression(init) || ts.isElementAccessExpression(init))
        && isTransportSymbol(checker.getSymbolAtLocation(init), checker, ts, seen)) return true;
    }
    if (ts.isImportSpecifier(declaration) || ts.isImportClause(declaration) || ts.isNamespaceImport(declaration)) {
      let current = declaration;
      while (current && !ts.isImportDeclaration(current)) current = current.parent;
      if (current?.moduleSpecifier && ts.isStringLiteral(current.moduleSpecifier)
        && /^(axios|node-fetch|cross-fetch|ky)$/.test(current.moduleSpecifier.text)) return true;
      const moduleSymbol = current?.moduleSpecifier && checker.getSymbolAtLocation(current.moduleSpecifier);
      if (moduleSymbol) {
        const importedName = ts.isImportSpecifier(declaration)
          ? (declaration.propertyName ?? declaration.name).text
          : ts.isImportClause(declaration) ? 'default' : '*';
        for (const exported of checker.getExportsOfModule(moduleSymbol)) {
          if (importedName === '*' || exported.name === importedName) {
            if (isTransportSymbol(exported, checker, ts, seen)) return true;
          }
        }
      }
    }
    if (ts.isExportSpecifier(declaration)) {
      const exportDeclaration = declaration.parent?.parent;
      if (ts.isExportDeclaration(exportDeclaration) && exportDeclaration.moduleSpecifier && ts.isStringLiteral(exportDeclaration.moduleSpecifier)
        && /^(axios|node-fetch|cross-fetch|ky)$/.test(exportDeclaration.moduleSpecifier.text)) return true;
      const target = checker.getExportSpecifierLocalTargetSymbol?.(declaration);
      if (target && isTransportSymbol(target, checker, ts, seen)) return true;
    }
  }
  return false;
}

function importModule(symbol, ts) {
  for (const declaration of symbol?.declarations ?? []) {
    let current = declaration;
    while (current && !ts.isImportDeclaration(current)) current = current.parent;
    if (current?.moduleSpecifier && ts.isStringLiteral(current.moduleSpecifier)) return current.moduleSpecifier.text;
  }
  return undefined;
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
