import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { inspectGraph } from './typescript_architecture.mjs';
import { loadTypeScript } from './typescript_architecture.mjs';

const ts = loadTypeScript(path.resolve('admin-web'));
const fixtureRoots = [];
function fixture(files) {
  const root = fs.mkdtempSync(path.join(os.tmpdir(), 'dental-arch-'));
  fixtureRoots.push(root);
  fs.mkdirSync(path.join(root, 'src'), { recursive: true });
  fs.writeFileSync(path.join(root, 'tsconfig.json'), JSON.stringify({ compilerOptions: { target: 'ES2022', module: 'ESNext', moduleResolution: 'Bundler', baseUrl: '.', paths: { '@/*': ['src/*'] } }, include: ['src'] }));
  for (const [name, content] of Object.entries(files)) { const file = path.join(root, name); fs.mkdirSync(path.dirname(file), { recursive: true }); fs.writeFileSync(file, content); }
  return root;
}
test.after(() => fixtureRoots.forEach((root) => fs.rmSync(root, { recursive: true, force: true })));
test('ARCH-WEB checker discovers nested sources and resolves legal alias and relative imports', () => {
  const root = fixture({ 'src/core/x.ts': 'export const x = 1;', 'src/features/a/a.ts': "export { x } from '@/core/x';" });
  const result = inspectGraph(root, ts);
  assert.equal(result.files, 2); assert.equal(result.edges, 1); assert.deepEqual(result.diagnostics, []);
});
test('ARCH-WEB checker rejects static, re-export and dynamic cross-feature edges, with source line', () => {
  const root = fixture({ 'src/features/a/a.ts': "import { b as staticB } from '../b/b';\nimport('../../features/b/b');\nexport { b } from '../b/b';", 'src/features/b/b.ts': 'export const b = 1;' });
  const result = inspectGraph(root, ts);
  assert.equal(result.diagnostics.length, 3);
  assert.ok(result.diagnostics.every((d) => d.includes('ARCH-WEB-003') && d.includes(':')));
});
test('ARCH-WEB checker rejects direct feature fetch while ignoring text lookalikes', () => {
  const root = fixture({ 'src/features/a/a.ts': 'const example = "fetch(\\\"/api\\\")";\nfetch("/api");' });
  const result = inspectGraph(root, ts);
  assert.equal(result.diagnostics.length, 1);
  assert.ok(result.diagnostics[0].includes('ARCH-WEB-005') && result.diagnostics[0].includes(':2'));
});
test('ARCH-WEB checker ignores comments and strings and reports malformed syntax and empty roots', () => {
  const legal = fixture({ 'src/features/a/a.ts': "// import '@/features/b/b';\nconst example = \"import('@/features/b/b')\"; export { example };", 'src/features/b/b.ts': 'export const b = 1;' });
  assert.deepEqual(inspectGraph(legal, ts).diagnostics, []);
  const malformed = fixture({ 'src/core/x.ts': 'export const = ;' });
  assert.throws(() => inspectGraph(malformed, ts), /ARCH-WEB-002/);
  const empty = fixture({});
  assert.throws(() => inspectGraph(empty, ts), /ARCH-WEB-001.*No inputs were found/);
  const cycle = fixture({ 'src/features/a/a.ts': "import '../b/b';", 'src/features/b/b.ts': "import '../a/a';" });
  assert.ok(inspectGraph(cycle, ts).diagnostics.some((d) => d.includes('ARCH-WEB-004')));
});

test('ARCH-WEB rejects aliased transport clients, browser fetch aliases and unresolved internal imports', () => {
  const root = fixture({
    'src/features/a/a.ts': "import request from 'axios';\nimport { fetch as webFetch } from 'cross-fetch';\nrequest.get('/x');\nwebFetch('/y');\nwindow.fetch('/z');",
    'src/features/a/transport.d.ts': "declare module 'axios' { const client: { get(path: string): void }; export default client; }\ndeclare module 'cross-fetch' { export function fetch(path: string): void; }",
  });
  const result = inspectGraph(root, ts);
  assert.equal(result.diagnostics.filter((d) => d.includes('ARCH-WEB-005')).length, 3);
  const unresolved = fixture({ 'src/features/a/a.ts': "import '@/features/missing/not-here';" });
  assert.ok(inspectGraph(unresolved, ts).diagnostics.some((d) => d.includes('ARCH-WEB-007')));
});

test('ARCH-WEB rejects source files excluded by tsconfig instead of silently under-scanning', () => {
  const root = fixture({ 'src/core/included.ts': 'export const included = true;', 'src/core/omitted.ts': 'export const omitted = true;' });
  const config = JSON.parse(fs.readFileSync(path.join(root, 'tsconfig.json'), 'utf8'));
  config.exclude = ['src/core/omitted.ts'];
  fs.writeFileSync(path.join(root, 'tsconfig.json'), JSON.stringify(config));
  assert.throws(() => inspectGraph(root, ts), /ARCH-WEB-001 tsconfig omits production sources/);
});

test('ARCH-WEB catches aliased global and re-exported transport while preserving the approved client boundary', () => {
  const root = fixture({
    'src/core/api/client.ts': "import axios from 'axios'; export const client = axios.create(); export async function request(url: string) { return fetch(url); }",
    'src/core/transport.ts': "export { default as http } from 'axios';",
    'src/core/fetcher.ts': "const send = globalThis['fetch']; export const get = (url: string) => send(url);",
    'src/features/a/a.ts': "import { http } from '@/core/transport'; import { get } from '@/core/fetcher'; http.get('/x'); get('/y');",
    'src/core/axios.d.ts': "declare module 'axios' { const axios: { create(): { get(path: string): void }; get(path: string): void }; export default axios; }",
  });
  const result = inspectGraph(root, ts);
  assert.equal(result.diagnostics.filter((diagnostic) => diagnostic.includes('ARCH-WEB-005')).length, 2, result.diagnostics.join('\n'));
});

test('ARCH-WEB rejects aliased fetch in shared helpers, not just feature source', () => {
  const root = fixture({ 'src/core/bad.ts': 'const transport = fetch; export const get = (url: string) => transport(url);' });
  assert.ok(inspectGraph(root, ts).diagnostics.some((diagnostic) => diagnostic.includes('ARCH-WEB-005')));
});

test('ARCH-WEB rejects literal dynamic imports that acquire an unapproved transport client', () => {
  const root = fixture({
    'src/features/a/a.ts': "async function client() { return await import('axios'); }",
    'src/core/axios.d.ts': "declare module 'axios' { const axios: unknown; export default axios; }",
  });
  assert.ok(inspectGraph(root, ts).diagnostics.some((diagnostic) => diagnostic.includes('ARCH-WEB-005')));
});
