import 'package:flutter/material.dart';

extension AnimationExtension on Widget {
  Widget setHero(String heroKey) => Hero(tag: heroKey, child: this);

  Widget opacity({
    required double opacity,
    int durationInSecond = 1,
    Duration? duration,
  }) {
    return AnimatedOpacity(
      opacity: opacity,
      duration: duration ?? const Duration(milliseconds: 500),
      child: this,
    );
  }

  Widget animationSwitch() {
    return AnimatedSwitcher(
      duration: const Duration(milliseconds: 500),
      transitionBuilder: (Widget child, Animation<double> animation) {
        return FadeTransition(opacity: animation, child: child);
      },
      child: this,
    );
  }

  Widget setAnimatedContainer({
    Duration? duration,
    double? width,
    double? hight,
  }) {
    return AnimatedContainer(
      width: width,
      height: hight,
      curve: Curves.fastOutSlowIn,
      duration: duration ?? const Duration(seconds: 5),
      child: this,
    );
  }
}
