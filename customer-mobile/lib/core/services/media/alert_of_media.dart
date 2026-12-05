import 'dart:io';

import '../../extensions/extensions.dart';
import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import '../../localization/locale_keys.g.dart';
import 'my_media.dart';

import '../alerts.dart';
import 'media_option_tile.dart';

class AlertOfMedia extends StatelessWidget {
  const AlertOfMedia({
    super.key,
    required this.onCameraSelected,
    required this.onGallerySelected,
  });

  final ValueChanged<File?>? onCameraSelected;
  final ValueChanged<File?>? onGallerySelected;

  Future<void> _handleMediaSelection(
    BuildContext context,
    Future<File?> Function() pickMedia,
    ValueChanged<File?>? onMediaSelected,
  ) async {
    try {
      final File? selectedMedia = await pickMedia();
      if (!context.mounted) return;
      context.pop(); // Close the dialog
      if (selectedMedia != null) {
        onMediaSelected?.call(selectedMedia);
      } else {
        Alerts.snack(
          state: SnackState.failed,
          text: LocaleKeys.common_no_images_selected.tr(),
        );
      }
    } catch (e) {
      if (context.mounted) context.pop();
      Alerts.snack(
        state: SnackState.failed,
        text: LocaleKeys.errors_title.tr(),
      );
    }
  }

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.symmetric(horizontal: 24, vertical: 32),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          GestureDetector(
            onTap: () => _handleMediaSelection(
              context,
              MediaService().pickImageFromCamera,
              onCameraSelected,
            ),
            child: ItemOfContact(
              title: LocaleKeys.common_camera.tr(),
              choose: true,
              isImage: true,
            ),
          ),
          16.ph,
          GestureDetector(
            onTap: () => _handleMediaSelection(
              context,
              MediaService().pickImageFromGallery,
              onGallerySelected,
            ),
            child: ItemOfContact(
              title: LocaleKeys.common_gallery.tr(),
              choose: false,
              isImage: true,
            ),
          ),
        ],
      ),
    );
  }
}
