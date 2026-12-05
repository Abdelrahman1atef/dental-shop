import '../network/config/network_config.dart';
import 'package:url_launcher/url_launcher.dart';

import 'log.dart';

class LauncherHelper {
  static Future<bool> openUrl(
    String url, {
    LaunchMode mode = LaunchMode.externalApplication,
    String debugLabel = 'url',
  }) async {
    final urlParse = _resolveUrl(url);
    Log.info(
      '[LauncherHelper] openUrl requested: label=$debugLabel, '
      'rawUrl=$url, resolvedUrl=$urlParse, mode=$mode',
    );

    try {
      final canLaunch = await canLaunchUrl(urlParse);
      Log.info(
        '[LauncherHelper] canLaunchUrl: label=$debugLabel, '
        'result=$canLaunch',
      );

      if (!canLaunch) {
        return false;
      }

      final launched = await launchUrl(urlParse, mode: mode);
      Log.info(
        '[LauncherHelper] launchUrl result: label=$debugLabel, '
        'result=$launched',
      );
      return launched;
    } catch (error, stackTrace) {
      Log.error(
        '[LauncherHelper] launchUrl error: label=$debugLabel',
        error,
        stackTrace,
      );
      return false;
    }
  }

  static Uri _resolveUrl(String url) {
    final uri = Uri.parse(url);
    if (uri.hasScheme) {
      return uri;
    }

    final baseUri = Uri.parse(NetworkConfig.development.baseUrl);
    if (url.startsWith('/')) {
      return baseUri.replace(path: url);
    }

    return Uri.parse('${NetworkConfig.development.baseUrl}/$url');
  }

  // call
  static void call(
    String phone, {
    LaunchMode mode = LaunchMode.platformDefault,
  }) {
    final phoneUrl = Uri.parse("tel:$phone");
    launchUrl(phoneUrl);
  }
  // WhatsApp whatsapp = WhatsApp();

  //wa
  static Future<void> openWhatsApp(
    String phone, {
    LaunchMode mode = LaunchMode.platformDefault,
  }) async {
    Log.debug(phone);
    var whatsappUrl = Uri.parse(
      "https://api.whatsapp.com/send?phone=+966$phone",
    );
    Log.debug(whatsappUrl.toString());
    await canLaunchUrl(whatsappUrl)
        ? launchUrl(whatsappUrl, mode: LaunchMode.externalApplication)
        : Log.debug(
            "open whatsapp app link or do a snackbar with notification that there is no whatsapp installed",
          );
  }

  static void openGoogleMaps(double latitude, double longitude) async {
    Uri googleMapsUrl = Uri.parse(
      'https://www.google.com/maps/search/?api=1&query=$latitude,$longitude',
    );

    if (await canLaunchUrl(googleMapsUrl)) {
      await launchUrl(googleMapsUrl);
    } else {
      throw 'Could not open the map.';
    }
  }
}
