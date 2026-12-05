import 'dart:io';

import 'package:chewie/chewie.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:video_player/video_player.dart';

import 'media_kind.dart';

class VideoPlayerWrapper extends StatefulWidget {
  final String url;
  final MediaSource source;

  const VideoPlayerWrapper({
    super.key,
    required this.url,
    required this.source,
  });

  @override
  State<VideoPlayerWrapper> createState() => _VideoPlayerWrapperState();
}

class _VideoPlayerWrapperState extends State<VideoPlayerWrapper> {
  VideoPlayerController? _controller;
  ChewieController? _chewieController;

  @override
  void initState() {
    super.initState();
    _initController();
  }

  Future<void> _initController() async {
    _controller = switch (widget.source) {
      MediaSource.asset => VideoPlayerController.asset(widget.url),
      MediaSource.network => VideoPlayerController.networkUrl(
        Uri.parse(widget.url),
      ),
      MediaSource.file => VideoPlayerController.file(File(widget.url)),
      MediaSource.unsupported => null,
    };

    final controller = _controller;
    if (controller == null) return;

    await controller.initialize();
    if (!mounted) return;

    _chewieController = ChewieController(
      videoPlayerController: controller,
      autoPlay: false,
      looping: false,
      allowFullScreen: true,
      allowMuting: true,
      showControls: true,
      deviceOrientationsAfterFullScreen: const [
        DeviceOrientation.portraitUp,
        DeviceOrientation.portraitDown,
      ],
    );

    setState(() {});
  }

  @override
  void dispose() {
    _chewieController?.dispose();
    _controller?.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final controller = _controller;
    final chewieController = _chewieController;

    if (controller == null || chewieController == null) {
      return const Center(child: CircularProgressIndicator());
    }

    if (!controller.value.isInitialized) {
      return const Center(child: CircularProgressIndicator());
    }

    return AspectRatio(
      aspectRatio: controller.value.aspectRatio,
      child: Chewie(controller: chewieController),
    );
  }
}
