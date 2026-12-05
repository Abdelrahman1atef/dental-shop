import 'dart:io';

import '../../../theme/app_colors.dart';
import '../../../theme/app_typography.dart';
import '../../../extensions/extensions.dart';
import 'package:flutter/material.dart';

class ImagePickerWidget extends StatelessWidget {
  final String? imagePath;

  final VoidCallback onTap;

  final double radius;

  final Color? backgroundColor;

  final String? description;
  final String? optionalText;
  const ImagePickerWidget({
    super.key,
    required this.imagePath,
    required this.onTap,
    this.radius = 50,
    this.backgroundColor,
    this.description,
    this.optionalText,
  });

  @override
  Widget build(BuildContext context) {
    return Center(
      child: Column(
        children: [
          GestureDetector(
            onTap: onTap,
            child: Stack(
              children: [
                Container(
                  decoration: BoxDecoration(
                    shape: BoxShape.circle,
                    border: Border.all(color: AppColors.primary, width: 1.5),
                  ),
                  padding: const EdgeInsets.all(4),
                  child: CircleAvatar(
                    radius: radius,
                    backgroundColor: backgroundColor ?? AppColors.surface,
                    backgroundImage: imagePath != null
                        ? FileImage(File(imagePath!))
                        : null,
                    child: imagePath == null
                        ? Icon(
                            Icons.person_outline_rounded,
                            size: radius * 1.2,
                            color: AppColors.primary,
                          )
                        : null,
                  ),
                ),
                PositionedDirectional(
                  bottom: 4,
                  start: 4,
                  child: Container(
                    width: 24,
                    height: 24,
                    decoration: BoxDecoration(
                      color: AppColors.primary,
                      shape: BoxShape.circle,
                    ),
                    child: Icon(
                      Icons.camera_alt_outlined,
                      size: 13,
                      color: AppColors.white,
                    ),
                  ),
                ),
              ],
            ),
          ),
          8.ph,

          Text(
            optionalText ?? '',
            textAlign: TextAlign.center,
            style: AppStyles.s12Regular.copyWith(
              color: AppColors.textSecondary,
            ),
          ),

          if (description != null && description!.isNotEmpty) ...[
            4.ph,
            Padding(
              padding: const EdgeInsets.symmetric(horizontal: 60),
              child: Text(
                description!,
                textAlign: TextAlign.center,
                style: AppStyles.s12Medium.copyWith(color: AppColors.gray400),
              ),
            ),
          ],
        ],
      ),
    );
  }
}
