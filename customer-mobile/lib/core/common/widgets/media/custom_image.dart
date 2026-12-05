import 'package:flutter/material.dart';

import 'custom_media_body.dart';
import 'media_kind.dart';

/// Universal media renderer: asset/network/file × raster/svg/video.
///
/// Detects the source and type from [path] and delegates the actual rendering
/// to [CustomMediaBody].
class CustomImage extends StatelessWidget {
  final String path;
  final double? width;
  final double? height;
  final BoxFit? fit;
  final double? radius;
  final bool? isCircle;
  final Color? color;

  const CustomImage(
    this.path, {
    super.key,
    this.width,
    this.height,
    this.fit,
    this.radius,
    this.isCircle,
    this.color,
  });

  bool get isNetwork => path.startsWith('http');
  bool get isAsset => path.startsWith('assets/');
  bool get isFile => !isNetwork && !isAsset;

  MediaSource get mediaSource => isAsset
      ? MediaSource.asset
      : isNetwork
      ? MediaSource.network
      : isFile
      ? MediaSource.file
      : MediaSource.unsupported;

  MediaType get mediaType {
    final ext = path.toLowerCase();
    if (ext.contains('.png') ||
        ext.contains('.jpg') ||
        ext.contains('.avif') ||
        ext.contains('.jpeg') ||
        ext.contains('.gif') ||
        ext.contains('.heic') ||
        ext.contains('.heif') ||
        ext.contains('.webp')) {
      return MediaType.image;
    } else if (ext.contains('.svg')) {
      return MediaType.svg;
    } else if (ext.contains('.mp4') || ext.contains('.mov')) {
      return MediaType.video;
    } else {
      if (isNetwork) {
        return MediaType.image; // Assume image for unknown network paths
      }
      return MediaType.unsupported;
    }
  }

  @override
  Widget build(BuildContext context) {
    if (path.isEmpty) {
      return const Icon(Icons.broken_image, size: 48);
    }

    // SVGs historically default to icon size when no size is given.
    final bool isSvg = mediaType == MediaType.svg;
    final child = CustomMediaBody(
      path: path,
      mediaSource: mediaSource,
      mediaType: mediaType,
      width: width ?? (isSvg ? 28 : null),
      height: height ?? (isSvg ? 28 : null),
      fit: fit,
      color: color,
    );

    if (isCircle == true) {
      return CircleAvatar(child: child);
    }

    return ClipRRect(
      borderRadius: BorderRadius.circular(radius ?? 0),
      child: SizedBox(width: width, height: height, child: child),
    );
  }
}
