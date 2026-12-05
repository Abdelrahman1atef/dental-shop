import 'package:flutter/foundation.dart';

class Log {
  Log._();

  static void success(String message) {
    if (kDebugMode) {
      print('✅ SUCCESS: $message');
    }
  }

  static void error(String message, [dynamic error, StackTrace? stackTrace]) {
    if (kDebugMode) {
      print('❌ ERROR: $message');
      if (error != null) print('   Detail: $error');
      if (stackTrace != null) print(stackTrace);
    }
  }

  static void warning(String message) {
    if (kDebugMode) {
      print('⚠️ WARNING: $message');
    }
  }

  static void info(String message) {
    if (kDebugMode) {
      print('ℹ️ INFO: $message');
    }
  }

  static void debug(String message) {
    if (kDebugMode) {
      print('🐞 DEBUG: $message');
    }
  }
}
