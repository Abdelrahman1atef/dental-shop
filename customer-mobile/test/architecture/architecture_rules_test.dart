import 'dart:io';
import 'dart:convert';

import 'package:analyzer/dart/analysis/utilities.dart';
import 'package:analyzer/dart/ast/ast.dart';
import 'package:analyzer/dart/ast/visitor.dart';
import 'package:flutter_test/flutter_test.dart';

class ScanResult {
  const ScanResult(this.files, this.edges, this.violations, [this.cycles = const []]);
  final int files;
  final int edges;
  final List<String> violations;
  final List<CycleEvidence> cycles;
}

class CycleEvidence {
  CycleEvidence(Iterable<String> members, Iterable<String> edges)
      : members = members.toList()..sort(),
        edges = edges.toList()..sort();

  final List<String> members;
  final List<String> edges;

  String get signature => '${members.join(',')}|${edges.join(',')}';
}

ScanResult scan(Map<String, String> sources, {String? rootPath}) {
  if (sources.isEmpty) {
    return const ScanResult(0, 0, ['ARCH-MOB-001 no Dart sources discovered']);
  }
  final graph = <String, Set<String>>{};
  String canonical(String value) => Platform.isWindows ? value.replaceAll('/', r'\').toLowerCase() : value;
  final canonicalSources = sources.map((key, value) => MapEntry(canonical(key), value));
  String displayPath(String value) {
    final normalized = value.replaceAll('\\', '/');
    if (rootPath == null) return normalized;
    final normalizedRoot = rootPath.replaceAll('\\', '/');
    if (Platform.isWindows) {
      final candidate = normalized.toLowerCase();
      final root = normalizedRoot.toLowerCase();
      if (candidate.startsWith('$root/')) return candidate.substring(root.length + 1);
    } else if (normalized.startsWith('$normalizedRoot/')) {
      return normalized.substring(normalizedRoot.length + 1);
    }
    return normalized;
  }
  final violations = <String>[];
  for (final entry in sources.entries) {
    graph[canonical(entry.key)] = {};
    final unit = parseString(content: entry.value, path: entry.key, throwIfDiagnostics: false);
    for (final error in unit.errors) {
      violations.add('ARCH-MOB-002 ${entry.key}:${error.offset} ${error.message}');
    }
    final imports = <String>[];
    for (final directive in unit.unit.directives.where((item) => item is ImportDirective || item is ExportDirective)) {
      final uris = <String?>[];
      if (directive is ImportDirective) {
        uris.add(directive.uri.stringValue);
        uris.addAll(directive.configurations.map((item) => item.uri.stringValue));
      } else if (directive is ExportDirective) {
        uris.add(directive.uri.stringValue);
        uris.addAll(directive.configurations.map((item) => item.uri.stringValue));
      }
      for (final uri in uris.whereType<String>()) {
        imports.add(uri);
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
    violations.addAll(_layerViolations(entry.key, imports, unit.unit));
  }
  final cycles = _cyclicComponents(graph).map((component) {
    final members = component.map(displayPath).toList()..sort();
    final memberSet = component.toSet();
    final edges = <String>[];
    for (final from in component) {
      for (final to in graph[from]!.where(memberSet.contains)) {
        edges.add('${displayPath(from)} -> ${displayPath(to)}');
      }
    }
    return CycleEvidence(members, edges);
  }).toList()
    ..sort((a, b) => a.signature.compareTo(b.signature));
  for (final cycle in cycles) {
    violations.add('ARCH-MOB-004 SCC members=[${cycle.members.join(', ')}] edges=[${cycle.edges.join('; ')}]');
  }
  return ScanResult(sources.length, graph.values.fold(0, (count, edges) => count + edges.length), violations, cycles);
}

List<Set<String>> _cyclicComponents(Map<String, Set<String>> graph) {
  var nextIndex = 0;
  final index = <String, int>{};
  final low = <String, int>{};
  final stack = <String>[];
  final onStack = <String>{};
  final components = <Set<String>>[];

  void connect(String node) {
    index[node] = nextIndex;
    low[node] = nextIndex;
    nextIndex++;
    stack.add(node);
    onStack.add(node);
    final children = graph[node]!.toList()..sort();
    for (final child in children) {
      if (!index.containsKey(child)) {
        connect(child);
        low[node] = low[node]! < low[child]! ? low[node]! : low[child]!;
      } else if (onStack.contains(child)) {
        low[node] = low[node]! < index[child]! ? low[node]! : index[child]!;
      }
    }
    if (low[node] == index[node]) {
      final component = <String>{};
      String current;
      do {
        current = stack.removeLast();
        onStack.remove(current);
        component.add(current);
      } while (current != node);
      if (component.length > 1 || graph[node]!.contains(node)) components.add(component);
    }
  }

  final nodes = graph.keys.toList()..sort();
  for (final node in nodes) {
    if (!index.containsKey(node)) connect(node);
  }
  return components;
}

List<String> cycleGraphRegressions(List<CycleEvidence> current, List<CycleEvidence> baseline) {
  final baselineEdges = <String, Set<String>>{};
  for (final cycle in baseline) {
    for (final edge in cycle.edges) {
      baselineEdges[edge] = cycle.members.toSet();
    }
  }
  final regressions = <String>[];
  for (final cycle in current) {
    for (final edge in cycle.edges) {
      final oldMembers = baselineEdges[edge];
      if (oldMembers == null || !cycle.members.every(oldMembers.contains)) {
        regressions.add('new or worsened cyclic edge: $edge (SCC ${cycle.members.join(',')})');
      }
    }
  }
  return regressions;
}

List<String> _layerViolations(String path, List<String> imports, CompilationUnit unit) {
  final normalized = path.replaceAll('\\', '/').toLowerCase();
  final violations = <String>[];
  bool importsPath(bool Function(String) predicate) => imports.any(predicate);
  String? resolvedImport(String uri) {
    if (uri.startsWith('package:customer_mobile/')) return '/lib/${uri.substring('package:customer_mobile/'.length)}'.toLowerCase();
    if (uri.startsWith('package:') || uri.startsWith('dart:') || Uri.parse(uri).hasScheme) return null;
    return Uri.file(path, windows: Platform.isWindows).resolve(uri).path.replaceAll('\\', '/').toLowerCase();
  }
  bool importsCubit(String uri) => (resolvedImport(uri) ?? '').contains('/cubit/');
  bool importsPresentationLayer(String uri, String layer) => (resolvedImport(uri) ?? '').contains('/presentation/$layer/');
  bool isTransport(String uri) => uri.startsWith('package:dio/') || uri.startsWith('package:http/');
  final approvedTransportBoundary = normalized.contains('/lib/core/network/') || normalized.contains('/lib/src/core/network/')
      || normalized.contains('/lib/core/error/');
  if (!approvedTransportBoundary && imports.any(isTransport)) {
    violations.add('ARCH-MOB-011 $path: transport clients are restricted to approved core network adapters');
  }

  if (normalized.contains('/presentation/widgets/')) {
    if (importsPath((uri) => importsCubit(uri)) ||
        imports.any((uri) => uri == 'package:flutter_bloc/flutter_bloc.dart')) {
      violations.add('ARCH-MOB-006 $path: widgets must be pure and cannot access Cubit/Bloc APIs');
    }
    if (importsPath((uri) => importsPresentationLayer(uri, 'sections') || importsPresentationLayer(uri, 'views'))) {
      violations.add('ARCH-MOB-007 $path: Widget cannot depend on Section/View');
    }
  }
  if (normalized.contains('/presentation/views/')) {
    if (imports.any((uri) => uri == 'package:flutter_bloc/flutter_bloc.dart') ||
        importsPath((uri) => importsCubit(uri))) {
      violations.add('ARCH-MOB-008 $path: View delegates state and Cubit composition to Section');
    }
    if (importsPath((uri) => importsPresentationLayer(uri, 'widgets'))) {
      violations.add('ARCH-MOB-009 $path: View must compose Sections, not individual Widgets');
    }
  }
  if (normalized.contains('/cubit/')) {
    if (importsPath((uri) => uri.contains('/data/data_source/')) ||
        importsPath((uri) => uri.contains('/presentation/'))) {
      violations.add('ARCH-MOB-010 $path: Cubit depends on Repository only, not DataSource or UI');
    }
  }
  if (normalized.contains('/data/repo/')) {
    if (importsPath((uri) => uri.contains('/cubit/') || uri.contains('/presentation/'))) {
      violations.add('ARCH-MOB-012 $path: Repository cannot depend on Cubit or presentation');
    }
  }
  if (normalized.contains('/data/data_source/')) {
    if (normalized.contains('/remote/') && !normalized.endsWith('/endpoints.dart') &&
        !imports.any((uri) => uri.endsWith('/api_consumer.dart'))) {
      violations.add('ARCH-MOB-014 $path: remote DataSource must depend on ApiConsumer');
    }
    if (importsPath((uri) => uri.contains('/cubit/') || uri.contains('/presentation/'))) {
      violations.add('ARCH-MOB-015 $path: DataSource cannot depend on Cubit or presentation');
    }
  }
  if (imports.any((uri) => uri == 'package:flutter_bloc/flutter_bloc.dart') &&
      !normalized.contains('/router/') && !normalized.contains('/routes/')) {
    final hasProvider = _AstUseFinder('BlocProvider').find(unit);
    if (hasProvider) violations.add('ARCH-MOB-016 $path: BlocProvider is composed in feature routers only');
  }
  final serviceLocatorImport = imports.any((uri) => uri.endsWith('/service_locator.dart')) ||
      imports.any((uri) => uri == 'package:get_it/get_it.dart');
  if (serviceLocatorImport && !normalized.contains('/lib/core/') &&
      !normalized.contains('/di/') && !normalized.contains('/router/') &&
      !normalized.contains('/routes/') && !normalized.endsWith('/main.dart')) {
    violations.add('ARCH-MOB-017 $path: GetIt lookups/registration belong in DI and router composition');
  }
  if (normalized.contains('/di/') && _AstUseFinder('BlocProvider').find(unit)) {
    violations.add('ARCH-MOB-016 $path: BlocProvider is composed in feature routers only');
  }
  return violations;
}

class _AstUseFinder extends RecursiveAstVisitor<void> {
  _AstUseFinder(this.name);
  final String name;
  bool found = false;

  bool find(CompilationUnit unit) {
    unit.accept(this);
    return found;
  }

  @override
  void visitSimpleIdentifier(SimpleIdentifier node) {
    if (node.name == name) found = true;
    super.visitSimpleIdentifier(node);
  }
}

ScanResult scanProject(Directory root) {
  final source = Directory('${root.path}${Platform.pathSeparator}lib');
  if (!source.existsSync()) return const ScanResult(0, 0, ['ARCH-MOB-001 missing customer-mobile/lib']);
  final files = <String, String>{};
  for (final entry in source.listSync(recursive: true).whereType<File>()) {
    if (entry.path.endsWith('.dart')) files[entry.absolute.path] = entry.readAsStringSync();
  }
  return scan(files, rootPath: root.absolute.path);
}

void main() {
  test('ARCH-MOB discovers and parses the full production source set', () {
    final result = scanProject(Directory.current);
    expect(result.files, greaterThan(0));
    final otherViolations = result.violations.where((item) => !item.startsWith('ARCH-MOB-004 ')).toList();
    expect(otherViolations, isEmpty, reason: otherViolations.join('\n'));
    final baselineFile = File('test/architecture/legacy_cycle_baseline.json');
    expect(baselineFile.existsSync(), isTrue, reason: 'The reviewed graph baseline must be explicit and versioned.');
    final snapshot = jsonDecode(baselineFile.readAsStringSync()) as Map<String, dynamic>;
    expect(snapshot['source_commit'], '4e8ecb91fd2ac338ecebaaad2c8077e3c490ac33');
    expect(snapshot['historical_dfs_cycle_diagnostics'], 9,
        reason: 'The former DFS diagnostic count is historical, not the SCC count.');
    final baseline = (snapshot['cycles'] as List<dynamic>).map((item) {
      final row = item as Map<String, dynamic>;
      return CycleEvidence((row['members'] as List<dynamic>).cast<String>(),
          (row['edges'] as List<dynamic>).cast<String>());
    }).toList();
    expect(result.cycles.expand((cycle) => cycle.members).every((path) => path.startsWith('lib/')), isTrue,
        reason: 'Production graph signatures must use normalized repository-relative paths.');
    expect(cycleGraphRegressions(result.cycles, baseline), isEmpty,
        reason: 'Known cycles may shrink or disappear; new or worsened cyclic edges fail.');
  });

  test('ARCH-MOB cycle baseline rejects replacement/addition and permits reduction/removal', () {
    final baseline = [
      CycleEvidence(['lib/a.dart', 'lib/b.dart', 'lib/c.dart'], [
        'lib/a.dart -> lib/b.dart', 'lib/b.dart -> lib/a.dart',
        'lib/b.dart -> lib/c.dart', 'lib/c.dart -> lib/b.dart',
      ]),
      CycleEvidence(['lib/d.dart', 'lib/e.dart'], ['lib/d.dart -> lib/e.dart', 'lib/e.dart -> lib/d.dart']),
    ];
    final reduced = [
      CycleEvidence(['lib/a.dart', 'lib/b.dart'], ['lib/a.dart -> lib/b.dart', 'lib/b.dart -> lib/a.dart']),
    ];
    expect(cycleGraphRegressions(reduced, baseline), isEmpty);
    expect(cycleGraphRegressions([], baseline), isEmpty);

    final equalCountReplacement = [
      CycleEvidence(['lib/a.dart', 'lib/c.dart'], ['lib/a.dart -> lib/c.dart', 'lib/c.dart -> lib/a.dart']),
      baseline[1],
    ];
    expect(cycleGraphRegressions(equalCountReplacement, baseline), isNotEmpty,
        reason: 'Equal SCC/edge counts cannot hide a different cyclic dependency.');
    final additionalEdge = [
      CycleEvidence(['lib/a.dart', 'lib/b.dart', 'lib/c.dart'], [
        'lib/a.dart -> lib/b.dart', 'lib/b.dart -> lib/a.dart',
        'lib/b.dart -> lib/c.dart', 'lib/c.dart -> lib/b.dart', 'lib/a.dart -> lib/c.dart',
      ]),
    ];
    expect(cycleGraphRegressions(additionalEdge, baseline), isNotEmpty,
        reason: 'An additional cyclic internal edge is a regression even when SCC count is unchanged.');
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
      final conditionalExport = scan({a: "export 'b.dart' if (dart.library.io) 'b_io.dart';", b: 'const value = 1;', ioFile: 'const value = 2;'});
      expect(conditionalExport.edges, 2);
      expect(scan({a: 'void main( {'}).violations.first, contains('ARCH-MOB-002'));
      expect(scan({}).violations.first, contains('ARCH-MOB-001'));
    } finally { root.deleteSync(recursive: true); }
  });

  test('ARCH-MOB permits the existing core transport adapter while scanning entrypoint imports', () {
    final core = '/tmp/lib/core/network/impl/consumer.dart';
    final adapter = parseString(content: "import 'package:dio/dio.dart'; final dio = Dio();", path: core).unit;
    expect(_layerViolations(core, ['package:dio/dio.dart'], adapter), isEmpty);
  });

  test('ARCH-MOB enforces View-Section-Widget, repository, ApiConsumer and DI boundaries', () {
    final viewPath = '/tmp/feature/presentation/views/example.dart';
    final view = parseString(content: "import '../widgets/item.dart';", path: viewPath).unit;
    expect(_layerViolations(viewPath, ["../widgets/item.dart"], view).join(), contains('ARCH-MOB-009'));

    final widgetPath = '/tmp/feature/presentation/widgets/item.dart';
    final widget = parseString(content: "import '../../cubit/example_cubit.dart';", path: widgetPath).unit;
    expect(_layerViolations(widgetPath, ["../../cubit/example_cubit.dart"], widget).join(), contains('ARCH-MOB-006'));

    final repositoryPath = '/tmp/feature/data/repo/example_repository.dart';
    final repository = parseString(content: "import 'package:dio/dio.dart'; final dio = Dio(); void send() => dio.get('/x');", path: repositoryPath).unit;
    expect(_layerViolations(repositoryPath, ['package:dio/dio.dart'], repository).join(), contains('ARCH-MOB-011'));

    final remotePath = '/tmp/feature/data/data_source/remote/example_source.dart';
    final remote = parseString(content: "import 'package:dio/dio.dart'; final dio = Dio(); void send() => dio.get('/x');", path: remotePath).unit;
    expect(_layerViolations(remotePath, ['package:dio/dio.dart'], remote).join(), contains('ARCH-MOB-011'));

    final statePath = '/tmp/feature/presentation/sections/example.dart';
    final state = parseString(content: "import 'package:flutter_bloc/flutter_bloc.dart'; void f() => BlocProvider(create: (_) => Object());", path: statePath).unit;
    expect(_layerViolations(statePath, ['package:flutter_bloc/flutter_bloc.dart'], state).join(), contains('ARCH-MOB-016'));

    final getItPath = '/tmp/feature/presentation/sections/example.dart';
    final getIt = parseString(content: "import 'package:get_it/get_it.dart';", path: getItPath).unit;
    expect(_layerViolations(getItPath, ['package:get_it/get_it.dart'], getIt).join(), contains('ARCH-MOB-017'));
  });

  test('ARCH-MOB resolves relative layer edges and blocks feature transport outside core adapters', () {
    final widgetPath = '/tmp/lib/features/demo/presentation/widgets/item.dart';
    final widget = parseString(content: "import 'package:dio/dio.dart'; final dio = Dio(); void load() => dio.get('/x');", path: widgetPath).unit;
    expect(_layerViolations(widgetPath, ['package:dio/dio.dart'], widget).join(), contains('ARCH-MOB-011'));

    final cubitPath = '/tmp/lib/features/demo/cubit/demo_cubit.dart';
    final cubit = parseString(content: "import '../data/data_source/remote/demo_source.dart';", path: cubitPath).unit;
    expect(_layerViolations(cubitPath, ['../data/data_source/remote/demo_source.dart'], cubit).join(), contains('ARCH-MOB-010'));

    final repositoryPath = '/tmp/lib/features/demo/data/repo/demo_repository.dart';
    final repository = parseString(content: "import '../../presentation/views/demo_view.dart';", path: repositoryPath).unit;
    expect(_layerViolations(repositoryPath, ['../../presentation/views/demo_view.dart'], repository).join(), contains('ARCH-MOB-012'));

    final allowedAuthCubitPath = '/tmp/lib/features/auth/cubit/auth_cubit.dart';
    final allowedAuthCubit = parseString(content: "import 'package:firebase_auth/firebase_auth.dart';", path: allowedAuthCubitPath).unit;
    expect(_layerViolations(allowedAuthCubitPath, ['package:firebase_auth/firebase_auth.dart'], allowedAuthCubit), isEmpty);
  });
}
