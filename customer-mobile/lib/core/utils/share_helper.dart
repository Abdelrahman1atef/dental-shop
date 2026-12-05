import 'dart:io';

import 'package:easy_localization/easy_localization.dart';
import 'package:package_info_plus/package_info_plus.dart';
import 'package:share_plus/share_plus.dart';

import '../localization/locale_keys.g.dart';

/// Shares the app together with its store link.
///
/// The Android link is built from the real package id resolved at runtime, so
/// nothing has to be edited when this template is copied into a new app. On
/// iOS, set [iosAppId] to the numeric App Store id once the app is published —
/// while it is empty only the message is shared.
class ShareHelper {
  /// Numeric App Store id, e.g. `'1234567890'`. Empty until the app ships.
  static const String iosAppId = '';

  static Future<void> shareApp() async {
    final packageInfo = await PackageInfo.fromPlatform();
    final storeUrl = _storeUrl(packageInfo.packageName);
    final message = LocaleKeys.common_share_body.tr(
      namedArgs: {'app': LocaleKeys.app_name.tr()},
    );

    await SharePlus.instance.share(
      ShareParams(text: storeUrl.isEmpty ? message : '$message\n\n$storeUrl'),
    );
  }

  static String _storeUrl(String packageName) {
    if (Platform.isIOS) {
      return iosAppId.isEmpty ? '' : 'https://apps.apple.com/app/id$iosAppId';
    }
    return 'https://play.google.com/store/apps/details?id=$packageName';
  }
}
