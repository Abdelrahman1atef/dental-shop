import '../common/widgets/feedback/custom_toast_widget.dart';
import 'package:bot_toast/bot_toast.dart';
import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import '../localization/locale_keys.g.dart';
import '../theme/app_colors.dart';

enum SnackState { success, failed }

class Alerts {
  static Future<T?> dialog<T>(
    BuildContext context, {
    required Widget child,
    RouteSettings? routeSettings,
    EdgeInsets? insetPadding,
    AlignmentGeometry? alignment,
    Color? backgroundColor,
  }) {
    return showDialog<T>(
      context: context,
      routeSettings: routeSettings,
      builder: (context) => Dialog(
        clipBehavior: Clip.hardEdge,
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(20)),
        backgroundColor: backgroundColor,
        insetPadding: insetPadding ?? const EdgeInsets.all(50),
        alignment: alignment,
        child: child,
      ),
    );
  }

  static Future<T?> bottomSheet<T>(
    BuildContext context, {
    required Widget child,
    RouteSettings? routeSettings,
    EdgeInsets? insetPadding,
    double? height,
    AlignmentGeometry? alignment,
    Color? backgroundColor,

    Color? barrierColor,
    bool isShape = true,
  }) {
    return showModalBottomSheet<T>(
      useRootNavigator: true,
      barrierColor: barrierColor,
      enableDrag: true,
      isScrollControlled: true,
      clipBehavior: Clip.hardEdge,
      elevation: 0,

      backgroundColor: backgroundColor ?? AppColors.surface,
      context: context,
      builder: (context) => SafeArea(
        minimum: const EdgeInsets.only(top: 20),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            if (isShape)
              Container(
                height: 5,
                width: 50,
                decoration: BoxDecoration(
                  color: AppColors.textSecondary.withValues(alpha: 0.4),
                  borderRadius: BorderRadius.circular(10),
                ),
              ),
            child,
          ],
        ),
      ),
    );
  }

  static Future<bool?> confirmDialog(
    BuildContext context, {
    required String text,
  }) async {
    return await showDialog<bool>(
      barrierDismissible: false,
      context: context,
      builder: ((context) => AlertDialog(
        actionsAlignment: MainAxisAlignment.center,
        title: Text(text),
        actions: [
          TextButton(
            onPressed: () {
              Navigator.pop(context, false);
            },
            child: Text(LocaleKeys.common_no.tr()),
          ),
          TextButton(
            onPressed: () {
              Navigator.pop(context, true);
            },
            child: Text(LocaleKeys.common_yes.tr()),
          ),
        ],
      )),
    );
  }

  static void snack({required String text, required SnackState state}) {
    BotToast.showCustomText(
      align: Alignment.center,
      onlyOne: true,
      toastBuilder: (s) => CustomToastWidget(state: state, text: text),
    );
  }
}
