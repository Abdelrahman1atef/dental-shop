import 'package:dartz/dartz.dart';
import 'package:flutter_test/flutter_test.dart';

import 'package:customer_mobile/core/cache/interfaces/cache_policy.dart';
import 'package:customer_mobile/core/error/failures.dart';

void main() {
  final networkFailure = NetworkFailure(message: 'network down');
  final cacheFailure = NoDataFailure(message: 'cache miss');

  group('networkFirst', () {
    test('network success saves the data and returns Right', () async {
      String? saved;

      final result = await CachePolicy.networkFirst<String>(
        network: () async => const Right('fresh'),
        cache: () async => fail('cache must not be called'),
        save: (data) async => saved = data,
      );

      expect(result, const Right<Failure, String>('fresh'));
      expect(saved, 'fresh');
    });

    test('network failure with cache hit returns the cached data', () async {
      final result = await CachePolicy.networkFirst<String>(
        network: () async => Left(networkFailure),
        cache: () async => const Right('stale'),
      );

      expect(result, const Right<Failure, String>('stale'));
    });

    test('both failing returns the network failure instance', () async {
      final result = await CachePolicy.networkFirst<String>(
        network: () async => Left(networkFailure),
        cache: () async => Left(cacheFailure),
      );

      result.fold(
        (failure) => expect(identical(failure, networkFailure), isTrue),
        (_) => fail('Expected the network failure'),
      );
    });
  });

  group('cacheFirst', () {
    test('cache hit returns immediately without calling network', () async {
      var networkCalled = false;

      final result = await CachePolicy.cacheFirst<String>(
        cache: () async => const Right('cached'),
        network: () async {
          networkCalled = true;
          return const Right('fresh');
        },
      );

      expect(result, const Right<Failure, String>('cached'));
      expect(networkCalled, isFalse);
    });

    test('cache miss falls back to network and saves', () async {
      String? saved;

      final result = await CachePolicy.cacheFirst<String>(
        cache: () async => Left(cacheFailure),
        network: () async => const Right('fresh'),
        save: (data) async => saved = data,
      );

      expect(result, const Right<Failure, String>('fresh'));
      expect(saved, 'fresh');
    });

    test('both failing returns the network failure', () async {
      final result = await CachePolicy.cacheFirst<String>(
        cache: () async => Left(cacheFailure),
        network: () async => Left(networkFailure),
      );

      result.fold(
        (failure) => expect(identical(failure, networkFailure), isTrue),
        (_) => fail('Expected the network failure'),
      );
    });
  });

  group('cacheThenNetwork', () {
    test('cache hit + network ok emits cached then fresh and saves', () async {
      String? saved;

      final emissions = await CachePolicy.cacheThenNetwork<String>(
        cache: () async => const Right('stale'),
        network: () async => const Right('fresh'),
        save: (data) async => saved = data,
      ).toList();

      expect(emissions, const [
        Right<Failure, String>('stale'),
        Right<Failure, String>('fresh'),
      ]);
      expect(saved, 'fresh');
    });

    test(
      'cache hit + network fail emits cached only (silent refresh fail)',
      () async {
        var saveCalled = false;

        final emissions = await CachePolicy.cacheThenNetwork<String>(
          cache: () async => const Right('stale'),
          network: () async => Left(networkFailure),
          save: (_) async => saveCalled = true,
        ).toList();

        expect(emissions, const [Right<Failure, String>('stale')]);
        expect(saveCalled, isFalse);
      },
    );

    test('cache miss + network ok emits fresh only', () async {
      String? saved;

      final emissions = await CachePolicy.cacheThenNetwork<String>(
        cache: () async => Left(cacheFailure),
        network: () async => const Right('fresh'),
        save: (data) async => saved = data,
      ).toList();

      expect(emissions, const [Right<Failure, String>('fresh')]);
      expect(saved, 'fresh');
    });

    test('cache miss + network fail emits the network failure', () async {
      final emissions = await CachePolicy.cacheThenNetwork<String>(
        cache: () async => Left(cacheFailure),
        network: () async => Left(networkFailure),
      ).toList();

      expect(emissions, hasLength(1));
      emissions.single.fold(
        (failure) => expect(identical(failure, networkFailure), isTrue),
        (_) => fail('Expected the network failure'),
      );
    });
  });

  group('networkOnly', () {
    test('success saves and returns Right without reading the cache', () async {
      String? saved;

      final result = await CachePolicy.networkOnly<String>(
        network: () async => const Right('fresh'),
        save: (data) async => saved = data,
      );

      expect(result, const Right<Failure, String>('fresh'));
      expect(saved, 'fresh');
    });

    test('failure passes through without saving', () async {
      var saveCalled = false;

      final result = await CachePolicy.networkOnly<String>(
        network: () async => Left(networkFailure),
        save: (_) async => saveCalled = true,
      );

      result.fold(
        (failure) => expect(identical(failure, networkFailure), isTrue),
        (_) => fail('Expected the network failure'),
      );
      expect(saveCalled, isFalse);
    });
  });

  group('cacheOnly', () {
    test('passes a cache hit through', () async {
      final result = await CachePolicy.cacheOnly<String>(
        cache: () async => const Right('cached'),
      );

      expect(result, const Right<Failure, String>('cached'));
    });

    test('passes a cache miss through', () async {
      final result = await CachePolicy.cacheOnly<String>(
        cache: () async => Left(cacheFailure),
      );

      result.fold(
        (failure) => expect(identical(failure, cacheFailure), isTrue),
        (_) => fail('Expected the cache failure'),
      );
    });
  });
}
