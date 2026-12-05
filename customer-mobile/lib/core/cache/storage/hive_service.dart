import 'dart:io';

import 'package:hive_flutter/hive_flutter.dart';
import 'package:path_provider/path_provider.dart';

import '../../utils/log.dart';

class HiveService {
  static final HiveService _instance = HiveService._internal();

  factory HiveService() => _instance;

  HiveService._internal();

  final Map<String, Future<Box>> _openingBoxes = {};

  static Future<void> init() async {
    await Hive.initFlutter();

    if (Platform.isIOS) {
      final dir = await getApplicationDocumentsDirectory();
      final hiveDir = Directory(dir.path);
      if (await hiveDir.exists()) {
        try {
          await Process.run('xattr', [
            '-w',
            'com.apple.MobileBackup',
            '1',
            hiveDir.path,
          ]);
        } catch (e) {
          Log.error(e.toString());
        }
      }
    }
  }

  Future<Box> openBox(String boxName) async {
    if (Hive.isBoxOpen(boxName)) {
      return Hive.box(boxName);
    }
    if (_openingBoxes.containsKey(boxName)) {
      return _openingBoxes[boxName]!;
    }
    final future = Hive.openBox(boxName);
    _openingBoxes[boxName] = future;
    final box = await future;
    _openingBoxes.remove(boxName);
    return box;
  }

  Future<void> put(String boxName, String key, dynamic value) async {
    final box = await openBox(boxName);
    await box.put(key, value);
  }

  Future<dynamic> get(String boxName, String key) async {
    final box = await openBox(boxName);
    return box.get(key);
  }

  Future<void> delete(String boxName, String key) async {
    final box = await openBox(boxName);
    await box.delete(key);
  }

  Future<void> clearBox(String boxName) async {
    final box = await openBox(boxName);
    await box.clear();
  }

  Future<void> closeBox(String boxName) async {
    try {
      if (Hive.isBoxOpen(boxName)) {
        final box = Hive.box(boxName);
        await box.close();
      }
    } catch (e) {
      Log.error('Hive closeBox error', e);
    }
  }

  Future<void> logBoxKeys(String boxName) async {
    final box = await openBox(boxName);
    Log.debug('Hive box [$boxName] keys:');
    for (var key in box.keys) {
      Log.debug(' - $key');
    }
  }

  Future<void> logBoxData(String boxName) async {
    final box = await openBox(boxName);
    Log.debug('Hive box [$boxName] data:');
    for (var key in box.keys) {
      Log.debug(' - $key: ${box.get(key)}');
    }
  }
}
