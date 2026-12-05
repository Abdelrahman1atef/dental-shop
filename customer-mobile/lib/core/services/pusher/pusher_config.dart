import '../../config/remote_config_service.dart';

/// Pusher configuration for the app.
///
/// SECURITY: only the PUBLIC key and cluster belong in the app. The app
/// secret must NEVER be shipped in the client — private channels are
/// authorized by the backend through [authEndpointFor].
class PusherConfig {
  PusherConfig._();

  /// Public app key — set once per project (safe to commit).
  static const String appKey = '';

  /// True once [appKey] is filled in; [PusherService] no-ops until then.
  static bool get isConfigured => appKey.isNotEmpty;

  static const String cluster = 'eu';

  /// Auth endpoints per channel prefix. A channel is matched against these
  /// prefixes to pick its broadcasting-auth endpoint; unmatched channels use
  /// [defaultAuthPath]. Example:
  /// `{'private-Chat.': '/broadcasting/auth'}`
  static const String defaultAuthPath = '/broadcasting/auth';
  static const Map<String, String> authPathsByChannelPrefix = {};

  /// Resolves the full auth endpoint for [channelName].
  static String authEndpointFor(String channelName) {
    final path = authPathsByChannelPrefix.entries
        .where((entry) => channelName.startsWith(entry.key))
        .map((entry) => entry.value)
        .firstOrNull;
    return '${RemoteConfigService.baseUrl}${path ?? defaultAuthPath}';
  }

  /// Builds a private channel name, e.g. `privateChannel('Chat', chatId)`
  /// → `private-Chat.7`. Pair it with
  /// `PusherService().registerEventHandler(channel, event, callback)`.
  static String privateChannel(String name, Object id) => 'private-$name.$id';
}
