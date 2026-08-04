import 'package:dartz/dartz.dart';
import 'package:flutter_test/flutter_test.dart';

import 'package:almasader_base/core/cache/interfaces/cache_policy.dart';
import 'package:almasader_base/core/error/failures.dart';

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
}
