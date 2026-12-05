import 'dart:io';

import 'package:cached_network_image/cached_network_image.dart';
import 'package:flutter/material.dart';
import 'package:flutter_svg/flutter_svg.dart';

import 'media_kind.dart';
import 'video_player_wrapper.dart';

class CustomMediaBody extends StatelessWidget {
  final String path;
  final double? width;
  final double? height;
  final BoxFit? fit;
  final Color? color;
  final MediaSource mediaSource;
  final MediaType mediaType;

  const CustomMediaBody({
    super.key,
    required this.path,
    required this.mediaSource,
    required this.mediaType,
    this.width,
    this.height,
    this.fit,
    this.color,
  });

  @override
  Widget build(BuildContext context) {
    return switch (mediaType) {
      MediaType.image => _RasterMedia(
        path: path,
        source: mediaSource,
        width: width,
        height: height,
        fit: fit,
        color: color,
      ),
      MediaType.svg => _SvgMedia(
        path: path,
        source: mediaSource,
        width: width,
        height: height,
        fit: fit,
        color: color,
      ),
      MediaType.video => VideoPlayerWrapper(url: path, source: mediaSource),
      MediaType.unsupported => const Icon(Icons.broken_image, size: 48),
    };
  }
}

class _RasterMedia extends StatelessWidget {
  final String path;
  final MediaSource source;
  final double? width;
  final double? height;
  final BoxFit? fit;
  final Color? color;

  const _RasterMedia({
    required this.path,
    required this.source,
    this.width,
    this.height,
    this.fit,
    this.color,
  });

  @override
  Widget build(BuildContext context) {
    return switch (source) {
      MediaSource.asset => Image.asset(
        path,
        fit: fit,
        width: width,
        height: height,
        color: color,
      ),
      MediaSource.network => CachedNetworkImage(
        imageUrl: path,
        fit: fit,
        width: width,
        height: height,
        placeholder: (_, _) => const Center(child: CircularProgressIndicator()),
        errorWidget: (_, _, _) => const Icon(Icons.image_not_supported),
      ),
      MediaSource.file => Image.file(
        File(path),
        fit: fit,
        width: width,
        height: height,
      ),
      MediaSource.unsupported => const Icon(Icons.image, size: 48),
    };
  }
}

class _SvgMedia extends StatelessWidget {
  final String path;
  final MediaSource source;
  final double? width;
  final double? height;
  final BoxFit? fit;
  final Color? color;

  const _SvgMedia({
    required this.path,
    required this.source,
    this.width,
    this.height,
    this.fit,
    this.color,
  });

  @override
  Widget build(BuildContext context) {
    final colorFilter = color == null
        ? null
        : ColorFilter.mode(color!, BlendMode.srcIn);

    return switch (source) {
      MediaSource.asset => SvgPicture.asset(
        path,
        fit: fit ?? BoxFit.contain,
        width: width,
        height: height,
        colorFilter: colorFilter,
      ),
      MediaSource.network => SvgPicture.network(
        path,
        fit: fit ?? BoxFit.contain,
        width: width,
        height: height,
        placeholderBuilder: (_) =>
            const Center(child: CircularProgressIndicator()),
      ),
      MediaSource.file ||
      MediaSource.unsupported => const Icon(Icons.image_not_supported),
    };
  }
}
