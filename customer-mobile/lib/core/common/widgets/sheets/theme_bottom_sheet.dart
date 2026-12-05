import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';

import '../../../extensions/extensions.dart';
import '../../../localization/locale_keys.g.dart';
import '../../../theme/app_colors.dart';
import '../../../theme/app_spacing.dart';
import '../../../theme/app_typography.dart';
import '../../../theme/theme_manager.dart';
import 'sheet_handle.dart';

/// Lets the user pick System / Light / Dark.
///
/// Nothing here is app-specific — a new project gets the whole flow for free.
/// When `AppThemeManager.supportsDarkMode` is `false` the caller should not
/// show the entry point at all; calling [show] anyway is a no-op.
class ThemeBottomSheet extends StatelessWidget {
  const ThemeBottomSheet({super.key});

  static Future<void> show(BuildContext context) {
    if (!AppThemeManager.supportsDarkMode) return Future.value();
    return showModalBottomSheet(
      context: context,
      isScrollControlled: true,
      backgroundColor: AppColors.transparent,
      useRootNavigator: true,
      builder: (_) => const ThemeBottomSheet(),
    );
  }

  /// The label for a mode, used here and by the badge in the More screen.
  static String labelOf(ThemeMode mode) => switch (mode) {
    ThemeMode.system => LocaleKeys.theme_system.tr(),
    ThemeMode.light => LocaleKeys.theme_light.tr(),
    ThemeMode.dark => LocaleKeys.theme_dark.tr(),
  };

  static IconData _iconOf(ThemeMode mode) => switch (mode) {
    ThemeMode.system => Icons.brightness_auto_outlined,
    ThemeMode.light => Icons.light_mode_outlined,
    ThemeMode.dark => Icons.dark_mode_outlined,
  };

  static String _subtitleOf(ThemeMode mode) => switch (mode) {
    ThemeMode.system => LocaleKeys.theme_system_hint.tr(),
    ThemeMode.light => LocaleKeys.theme_light_hint.tr(),
    ThemeMode.dark => LocaleKeys.theme_dark_hint.tr(),
  };

  @override
  Widget build(BuildContext context) {
    final manager = AppThemeManager.instance;

    return ValueListenableBuilder<ThemeMode>(
      valueListenable: manager.themeNotifier,
      builder: (context, current, _) {
        return Container(
          padding: const EdgeInsets.fromLTRB(
            AppSizes.s24,
            AppSizes.s16,
            AppSizes.s24,
            AppSizes.s40,
          ),
          decoration: BoxDecoration(
            color: AppColors.surface,
            borderRadius: const BorderRadius.vertical(
              top: Radius.circular(AppSizes.r24),
            ),
          ),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              const SheetHandle(),
              AppSizes.s24.ph,
              Text(
                LocaleKeys.theme_choose.tr(),
                style: AppStyles.s22ExtraBold.textPrimary,
              ),
              AppSizes.s24.ph,
              for (final mode in ThemeMode.values) ...[
                _ThemeOptionCard(
                  mode: mode,
                  isSelected: current == mode,
                  onTap: () {
                    manager.setThemeMode(mode);
                    Navigator.of(context).pop();
                  },
                ),
                if (mode != ThemeMode.values.last) AppSizes.s12.ph,
              ],
            ],
          ),
        );
      },
    );
  }
}

class _ThemeOptionCard extends StatelessWidget {
  const _ThemeOptionCard({
    required this.mode,
    required this.isSelected,
    required this.onTap,
  });

  final ThemeMode mode;
  final bool isSelected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return InkWell(
      onTap: onTap,
      borderRadius: BorderRadius.circular(AppSizes.r14),
      child: Container(
        padding: const EdgeInsets.all(AppSizes.s16),
        decoration: BoxDecoration(
          color: isSelected ? AppColors.primary50 : AppColors.surfaceAlt,
          borderRadius: BorderRadius.circular(AppSizes.r14),
          border: Border.all(
            color: isSelected ? AppColors.primary : AppColors.border,
            width: isSelected ? 2 : 1,
          ),
        ),
        child: Row(
          children: [
            Icon(
              ThemeBottomSheet._iconOf(mode),
              color: isSelected ? AppColors.primary : AppColors.gray600,
              size: AppSizes.s24,
            ),
            AppSizes.s16.pw,
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    ThemeBottomSheet.labelOf(mode),
                    style: AppStyles.s15Bold.textPrimary,
                  ),
                  Text(
                    ThemeBottomSheet._subtitleOf(mode),
                    style: AppStyles.s12Regular.secondary,
                  ),
                ],
              ),
            ),
            if (isSelected)
              Icon(
                Icons.check_circle,
                color: AppColors.primary,
                size: AppSizes.s24,
              ),
          ],
        ),
      ),
    );
  }
}
