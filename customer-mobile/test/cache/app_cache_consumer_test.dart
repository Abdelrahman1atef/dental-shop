import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:hive_flutter/hive_flutter.dart';

import 'package:customer_mobile/core/cache/storage/hive_service.dart';
import 'package:customer_mobile/core/cache/impl/app_cache_consumer.dart';
import 'package:customer_mobile/core/error/failures.dart';
import 'package:customer_mobile/core/utils/general_constants.dart';

// Secure-storage paths (secure: true / includeSecure: true) are NOT covered
// here: flutter_secure_storage needs platform channels, unavailable in pure
// Dart tests. Assertions are on failure TYPES (not messages) via fold.

class _Person {
  final String name;
  final int age;

  _Person(this.name, this.age);

  factory _Person.fromJson(Map<String, dynamic> json) =>
      _Person(json['name'] as String, json['age'] as int);

  Map<String, dynamic> toJson() => {'name': name, 'age': age};
}

void main() {
  late AppCacheConsumer consumer;
  final hiveService = HiveService();

  setUpAll(() {
    // Pure Dart Hive init — no platform channels (do NOT use initFlutter).
    Hive.init(Directory.systemTemp.createTempSync('cache_test').path);
    consumer = AppCacheConsumer(hiveService);
  });

  tearDownAll(() async {
    await Hive.close();
  });

  setUp(() async {
    final box = await hiveService.openBox(GeneralConstants.appCacheBox);
    await box.clear();
  });

  test('map roundtrip with parser returns the parsed model', () async {
    await consumer.put(key: 'person', value: _Person('Ali', 30).toJson());

    final result = await consumer.get<_Person>(
      key: 'person',
      parser: _Person.fromJson,
    );

    result.fold((failure) => fail('Expected success, got $failure'), (person) {
      expect(person.name, 'Ali');
      expect(person.age, 30);
    });
  });

  test('primitive roundtrip returns the stored value', () async {
    await consumer.put(key: 'counter', value: 42);

    final result = await consumer.get<int>(key: 'counter');

    result.fold(
      (failure) => fail('Expected success, got $failure'),
      (value) => expect(value, 42),
    );
  });

  test('list roundtrip via getList maps every entry', () async {
    await consumer.put(
      key: 'people',
      value: [_Person('Ali', 30).toJson(), _Person('Sara', 25).toJson()],
    );

    final result = await consumer.getList<_Person>(
      key: 'people',
      parser: _Person.fromJson,
    );

    result.fold((failure) => fail('Expected success, got $failure'), (people) {
      expect(people, hasLength(2));
      expect(people[1].name, 'Sara');
    });
  });

  test('missing key returns NoDataFailure', () async {
    final result = await consumer.get<int>(key: 'missing');

    result.fold(
      (failure) => expect(failure, isA<NoDataFailure>()),
      (_) => fail('Expected NoDataFailure'),
    );
  });

  test('expired entry returns NoDataFailure and containsKey false', () async {
    await consumer.put(
      key: 'ttl',
      value: 'short-lived',
      maxAge: const Duration(milliseconds: 50),
    );

    await Future<void>.delayed(const Duration(milliseconds: 80));

    final result = await consumer.get<String>(key: 'ttl');
    result.fold(
      (failure) => expect(failure, isA<NoDataFailure>()),
      (_) => fail('Expected NoDataFailure after TTL expiry'),
    );

    expect(await consumer.containsKey('ttl'), isFalse);
  });

  test('delete removes the entry', () async {
    await consumer.put(key: 'gone', value: 'value');
    await consumer.delete('gone');

    expect(await consumer.containsKey('gone'), isFalse);

    final result = await consumer.get<String>(key: 'gone');
    expect(result.isLeft(), isTrue);
  });

  test('clear wipes every regular entry', () async {
    await consumer.put(key: 'a', value: 1);
    await consumer.put(key: 'b', value: 2);

    final result = await consumer.clear();
    expect(result.isRight(), isTrue);

    expect(await consumer.containsKey('a'), isFalse);
    expect(await consumer.containsKey('b'), isFalse);
  });

  test('corrupt envelope written raw returns a failure', () async {
    // Bypass the consumer and write a raw non-envelope value.
    await hiveService.put(
      GeneralConstants.appCacheBox,
      'corrupt',
      'not-an-envelope',
    );

    final result = await consumer.get<_Person>(
      key: 'corrupt',
      parser: _Person.fromJson,
    );

    expect(result.isLeft(), isTrue);
    result.fold(
      (failure) =>
          expect(failure, anyOf(isA<CacheFailure>(), isA<NoDataFailure>())),
      (_) => fail('Expected a failure for a corrupt envelope'),
    );
  });
}
