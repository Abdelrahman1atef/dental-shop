import 'dart:io';

import 'package:firebase_remote_config/firebase_remote_config.dart';
import 'package:package_info_plus/package_info_plus.dart';

import '../utils/log.dart';

class RemoteConfigService {
  /// Fallback API base URL, used until Firebase Remote Config is initialized
  /// (and as its default value). Set this once per project.
  static const String _configuredApiUrl = String.fromEnvironment(
    'CUSTOMER_API_BASE_URL',
  );
  static const String defaultBaseUrl = 'http://127.0.0.1:1/api/v1';

  static FirebaseRemoteConfig? __remoteConfig;

  /// Lazily resolved so that merely importing this class never touches
  /// Firebase before `Firebase.initializeApp()` has run.
  static FirebaseRemoteConfig get _remoteConfig =>
      __remoteConfig ??= FirebaseRemoteConfig.instance;

  static String _localAppVersion = "";
  static Future<void> init() async {
    try {
      final PackageInfo info = await PackageInfo.fromPlatform();
      _localAppVersion = '${info.version}+${info.buildNumber}';
      await _remoteConfig.setDefaults(const {
        "base_url": defaultBaseUrl,
        "android_version": "1.0.0+1",
        "ios_version": "1.0.0+1",
        "android_store_link": "",
        "ios_store_link": "",
        "force_update": false,
      });
      await _remoteConfig.setConfigSettings(
        RemoteConfigSettings(
          fetchTimeout: const Duration(minutes: 1),
          minimumFetchInterval: Duration(seconds: 1),
        ),
      );
      await _remoteConfig.fetchAndActivate();
      Log.success("Remote Config Fetched Successfully!");
    } catch (e) {
      Log.error("Remote Config Error", e);
    }
  }

  /// The API base URL. Falls back to [defaultBaseUrl] whenever Firebase is
  /// not initialized (the base template ships without `flutterfire configure`).
  static String get baseUrl {
    final candidate = Uri.tryParse(_configuredApiUrl);
    if (candidate == null ||
        candidate.userInfo.isNotEmpty ||
        candidate.query.isNotEmpty ||
        candidate.fragment.isNotEmpty ||
        !candidate.path.replaceFirst(RegExp(r'/+$'), '').endsWith('/api/v1') ||
        (candidate.scheme != 'https' &&
            !(candidate.scheme == 'http' &&
                (candidate.host == '127.0.0.1' ||
                    candidate.host == 'localhost')))) {
      return defaultBaseUrl;
    }
    return candidate
        .replace(path: candidate.path.replaceFirst(RegExp(r'/+$'), ''))
        .toString();
  }

  static String get androidVersion =>
      _remoteConfig.getString("android_version");
  static String get iosVersion => _remoteConfig.getString("ios_version");
  static bool get isForceUpdate => _remoteConfig.getBool("force_update");
  static String get androidStoreLink =>
      _remoteConfig.getString("android_store_link");
  static String get iosStoreLink => _remoteConfig.getString("ios_store_link");
  // For Force Update
  static bool get needsForceUpdate {
    if (!isForceUpdate) return false;

    final String remoteVersion = Platform.isIOS ? iosVersion : androidVersion;
    if (remoteVersion.isEmpty) return false;

    return _isLower(_localAppVersion, remoteVersion);
  }

  static bool _isLower(String local, String remote) {
    try {
      List<String> localParts = local.split('+')[0].split('.');
      List<String> remoteParts = remote.split('+')[0].split('.');
      int minLength = localParts.length < remoteParts.length
          ? localParts.length
          : remoteParts.length;
      for (int i = 0; i < minLength; i++) {
        int l = int.parse(localParts[i]);
        int r = int.parse(remoteParts[i]);

        if (l < r) return true;
        if (l > r) return false;
      }

      int localBuild = int.parse(
        local.contains('+') ? local.split('+')[1] : '0',
      );
      int remoteBuild = int.parse(
        remote.contains('+') ? remote.split('+')[1] : '0',
      );

      return localBuild < remoteBuild;
    } catch (e) {
      Log.error("Error parsing version in _isLower", e);
      return local != remote;
    }
  }
}
