import 'dart:io';

import 'package:analyzer/dart/analysis/utilities.dart';
import 'package:analyzer/dart/ast/ast.dart';
import 'package:flutter_test/flutter_test.dart';

class ScanResult {
  const ScanResult(this.files, this.edges, this.violations);
  final int files;
  final int edges;
  final List<String> violations;
}

ScanResult scan(Map<String, String> sources) {
  if (sources.isEmpty) {
    return const ScanResult(0, 0, ['ARCH-MOB-001 no Dart sources discovered']);
  }
  final graph = <String, Set<String>>{};
  String canonical(String value) => Platform.isWindows ? value.replaceAll('/', r'\').toLowerCase() : value;
  final canonicalSources = sources.map((key, value) => MapEntry(canonical(key), value));
  final violations = <String>[];
  for (final entry in sources.entries) {
    graph[canonical(entry.key)] = {};
    final unit = parseString(content: entry.value, path: entry.key, throwIfDiagnostics: false);
    for (final error in unit.errors) {
      violations.add('ARCH-MOB-002 ${entry.key}:${error.offset} ${error.message}');
    }
    for (final directive in unit.unit.directives.where((item) => item is ImportDirective || item is ExportDirective)) {
      final uris = <String?>[];
      if (directive is ImportDirective) {
        uris.add(directive.uri.stringValue);
        uris.addAll(directive.configurations.map((item) => item.uri.stringValue));
      } else if (directive is ExportDirective) {
        uris.add(directive.uri.stringValue);
      }
      for (final uri in uris.whereType<String>()) {
        if (uri.startsWith('package:customer_mobile/')) {
          violations.add('ARCH-MOB-003 ${entry.key}:${directive.offset} internal imports/exports must be relative');
        }
        if (uri.startsWith('package:') || uri.startsWith('dart:') || Uri.parse(uri).hasScheme) {
          continue;
        }
        final target = canonical(Uri.file(entry.key, windows: Platform.isWindows).resolve(uri).toFilePath(windows: Platform.isWindows));
        if (canonicalSources.containsKey(target)) {
          graph[canonical(entry.key)]!.add(target);
        } else if (target.endsWith('.dart') && !File(target).existsSync()) {
          violations.add('ARCH-MOB-005 ${entry.key}:${directive.offset} unresolved relative import/export $uri');
        }
      }
    }
  }
  final visiting = <String>{}; final visited = <String>{}; final stack = <String>[];
  void visit(String file) {
    if (visited.contains(file)) return;
    if (!visiting.add(file)) { final at = stack.indexOf(file); violations.add('ARCH-MOB-004 ${[...stack.skip(at), file].join(' -> ')}'); return; }
    stack.add(file);
    for (final next in graph[file]!) { visit(next); }
    stack.removeLast(); visiting.remove(file); visited.add(file);
  }
  for (final file in graph.keys) { visit(file); }
  return ScanResult(sources.length, graph.values.fold(0, (count, edges) => count + edges.length), violations);
}

ScanResult scanProject(Directory root) {
  final source = Directory('${root.path}${Platform.pathSeparator}lib${Platform.pathSeparator}src');
  if (!source.existsSync()) return const ScanResult(0, 0, ['ARCH-MOB-001 missing customer-mobile/lib/src']);
  final files = <String, String>{};
  for (final entry in source.listSync(recursive: true).whereType<File>()) {
    if (entry.path.endsWith('.dart')) files[entry.absolute.path] = entry.readAsStringSync();
  }
  return scan(files);
}

void main() {
  test('ARCH-MOB discovers and parses the full production source set', () {
    final result = scanProject(Directory.current);
    expect(result.files, greaterThan(0));
    expect(result.violations, isEmpty, reason: result.violations.join('\n'));
  });
  test('ARCH-MOB resolves relative imports and rejects package aliases', () {
    final root = Directory.systemTemp.createTempSync('mobile-arch-');
    try {
      final a = '${root.path}${Platform.pathSeparator}a.dart';
      final b = '${root.path}${Platform.pathSeparator}b.dart';
      final good = scan({a: "import 'b.dart';\nconst sample = \"package:customer_mobile/b.dart\";", b: 'const value = 1;'});
      expect(good.edges, 1, reason: good.violations.join(' ; ')); expect(good.violations, isEmpty);
      final bad = scan({a: "import 'package:customer_mobile/b.dart';", b: 'const value = 1;'});
      expect(bad.violations.single, contains('ARCH-MOB-003'));
      final cycle = scan({a: "import 'b.dart';", b: "import 'a.dart';"});
      expect(cycle.violations.join('\n'), contains('ARCH-MOB-004'));
      final exported = scan({a: "export 'b.dart';", b: 'const value = 1;'});
      expect(exported.edges, 1);
      final ioFile = '${root.path}${Platform.pathSeparator}b_io.dart';
      final conditional = scan({a: "import 'b.dart' if (dart.library.io) 'b_io.dart';", b: 'const value = 1;', ioFile: 'const value = 2;'});
      expect(conditional.edges, 2);
      expect(scan({a: 'void main( {'}).violations.first, contains('ARCH-MOB-002'));
      expect(scan({}).violations.first, contains('ARCH-MOB-001'));
    } finally { root.deleteSync(recursive: true); }
  });
}
