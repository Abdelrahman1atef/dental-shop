import 'dart:convert';

import 'package:dartz/dartz.dart';

import '../../error/failures.dart';
import '../../error/result_extensions.dart';
import '../../utils/general_constants.dart';
import '../interfaces/cache_consumer.dart';
import '../storage/hive_service.dart';
import '../storage/secure_storage.dart';

/// [CacheConsumer] implementation backed by Hive (regular entries) and
/// [SecureStorage] (secure entries).
///
/// Regular entries are stored in the [GeneralConstants.appCacheBox] box as an
/// envelope map: `{'v': value, 'savedAt': epochMillis, 'maxAge': millis?}`,
/// which enables TTL expiry on read. Secure entries are stored as a plain
/// JSON-encoded value — no envelope and NO TTL support.
///
/// Never throws — every error surfaces as `Left(CacheFailure)`.
class AppCacheConsumer implements CacheConsumer {
  final HiveService _hiveService;

  AppCacheConsumer(this._hiveService);

  static const String _valueField = 'v';
  static const String _savedAtField = 'savedAt';
  static const String _maxAgeField = 'maxAge';

  @override
  Future<Result<T>> get<T>({
    required String key,
    T Function(Map<String, dynamic> json)? parser,
    bool secure = false,
  }) async {
    try {
      final value = secure ? await _readSecure(key) : await _readEnvelope(key);
      if (value == null) {
        return Left(NoDataFailure(message: 'No cached data for key: $key'));
      }
      if (parser != null) {
        return Right(parser(Map<String, dynamic>.from(value as Map)));
      }
      if (value is Map) {
        return Right(Map<String, dynamic>.from(value) as T);
      }
      return Right(value as T);
    } catch (e) {
      return Left(CacheFailure(message: 'Cache read failed: $e'));
    }
  }

  @override
  Future<Result<List<T>>> getList<T>({
    required String key,
    required T Function(Map<String, dynamic> json) parser,
  }) async {
    try {
      final value = await _readEnvelope(key);
      if (value == null) {
        return Left(NoDataFailure(message: 'No cached data for key: $key'));
      }
      final items = (value as List)
          .map((item) => parser(Map<String, dynamic>.from(item as Map)))
          .toList();
      return Right(items);
    } catch (e) {
      return Left(CacheFailure(message: 'Cache list read failed: $e'));
    }
  }

  @override
  Future<Result<void>> put({
    required String key,
    required Object? value,
    Duration? maxAge,
    bool secure = false,
  }) async {
    try {
      if (secure) {
        await SecureStorage.write(key, jsonEncode(value));
        return const Right(null);
      }
      final envelope = {
        _valueField: value,
        _savedAtField: DateTime.now().millisecondsSinceEpoch,
        _maxAgeField: maxAge?.inMilliseconds,
      };
      await _hiveService.put(GeneralConstants.appCacheBox, key, envelope);
      return const Right(null);
    } catch (e) {
      return Left(CacheFailure(message: 'Cache write failed: $e'));
    }
  }

  @override
  Future<Result<void>> delete(String key, {bool secure = false}) async {
    try {
      if (secure) {
        await SecureStorage.delete(key);
      } else {
        await _hiveService.delete(GeneralConstants.appCacheBox, key);
      }
      return const Right(null);
    } catch (e) {
      return Left(CacheFailure(message: 'Cache delete failed: $e'));
    }
  }

  @override
  Future<Result<void>> clear({bool includeSecure = false}) async {
    try {
      final box = await _hiveService.openBox(GeneralConstants.appCacheBox);
      await box.clear();
      if (includeSecure) {
        await SecureStorage.deleteAll();
      }
      return const Right(null);
    } catch (e) {
      return Left(CacheFailure(message: 'Cache clear failed: $e'));
    }
  }

  @override
  Future<bool> containsKey(String key, {bool secure = false}) async {
    try {
      if (secure) {
        return await SecureStorage.containsKey(key);
      }
      return await _readEnvelope(key) != null;
    } catch (_) {
      return false;
    }
  }

  /// Reads a regular entry, unwrapping the envelope and enforcing TTL.
  /// Expired entries are deleted and reported as missing (null).
  Future<dynamic> _readEnvelope(String key) async {
    final raw = await _hiveService.get(GeneralConstants.appCacheBox, key);
    if (raw == null) return null;

    final envelope = Map<String, dynamic>.from(raw as Map);
    final savedAt = envelope[_savedAtField] as int?;
    final maxAge = envelope[_maxAgeField] as int?;

    if (savedAt != null && maxAge != null) {
      final expiresAt = savedAt + maxAge;
      if (expiresAt < DateTime.now().millisecondsSinceEpoch) {
        await _hiveService.delete(GeneralConstants.appCacheBox, key);
        return null;
      }
    }
    return envelope[_valueField];
  }

  /// Reads a secure entry (JSON-decoded raw value, no envelope, no TTL).
  Future<dynamic> _readSecure(String key) async {
    final raw = await SecureStorage.read(key);
    if (raw == null) return null;
    return jsonDecode(raw);
  }
}
