import 'dart:convert';
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';

/// Guards ar.json and en.json against drifting apart: every key that exists
/// in one language must exist in the other.
void main() {
  const translationsDir = 'assets/translations';

  Map<String, dynamic> loadJson(String language) {
    final file = File('$translationsDir/$language.json');
    return json.decode(file.readAsStringSync()) as Map<String, dynamic>;
  }

  /// Flattens a nested translation map into dot-path keys
  /// (e.g. `auth.otp.invalid`).
  Set<String> flattenKeys(Map<String, dynamic> map, [String prefix = '']) {
    final keys = <String>{};
    for (final entry in map.entries) {
      final path = prefix.isEmpty ? entry.key : '$prefix.${entry.key}';
      final value = entry.value;
      if (value is Map<String, dynamic>) {
        keys.addAll(flattenKeys(value, path));
      } else {
        keys.add(path);
      }
    }
    return keys;
  }

  test('ar.json and en.json contain the exact same keys', () {
    final arKeys = flattenKeys(loadJson('ar'));
    final enKeys = flattenKeys(loadJson('en'));

    final missingFromEn = arKeys.difference(enKeys);
    final missingFromAr = enKeys.difference(arKeys);

    if (missingFromEn.isNotEmpty) {
      // ignore: avoid_print
      print('Keys missing from en.json: ${missingFromEn.toList()..sort()}');
    }
    if (missingFromAr.isNotEmpty) {
      // ignore: avoid_print
      print('Keys missing from ar.json: ${missingFromAr.toList()..sort()}');
    }

    expect(
      missingFromEn,
      isEmpty,
      reason:
          'These keys exist in ar.json but not in en.json: '
          '${missingFromEn.toList()..sort()}',
    );
    expect(
      missingFromAr,
      isEmpty,
      reason:
          'These keys exist in en.json but not in ar.json: '
          '${missingFromAr.toList()..sort()}',
    );
  });
}
