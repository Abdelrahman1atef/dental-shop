import 'dart:io';

import 'package:analyzer/dart/analysis/utilities.dart';
import 'package:analyzer/dart/ast/ast.dart';
import 'package:analyzer/dart/ast/visitor.dart';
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
  return scan(files);
}

void main() {
  test('ARCH-MOB discovers and parses the full production source set', () {
    final result = scanProject(Directory.current);
    expect(result.files, greaterThan(0));
    final legacyCycles = result.violations.where((item) => item.startsWith('ARCH-MOB-004 ')).toList();
    final otherViolations = result.violations.where((item) => !item.startsWith('ARCH-MOB-004 ')).toList();
    expect(otherViolations, isEmpty, reason: otherViolations.join('\n'));
    expect(legacyCycles, hasLength(9), reason: 'This exact pre-existing full-lib cycle baseline must not grow.');
    final cycleFiles = legacyCycles.join('\n').replaceAll('\\', '/').toLowerCase();
    for (final expected in [
      '/core/router/app_router.dart',
      '/core/locator/service_locator.dart',
      '/core/common/widgets/feedback/custom_toast_widget.dart',
    ]) {
      expect(cycleFiles, contains(expected.toLowerCase()));
    }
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
