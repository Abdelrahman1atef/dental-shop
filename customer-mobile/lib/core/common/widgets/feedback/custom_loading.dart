import 'package:flutter/material.dart';
import 'package:flutter_smart_dialog/flutter_smart_dialog.dart';
import '../../../theme/app_colors.dart';

class CustomLoading {
  static bool shown = false;

  static void show({bool fullScreen = false}) {
    if (!shown) {
      SmartDialog.show(
        keepSingle: true,
        builder: (_) => fullScreen
            ? const CustomCircularProgressIndicator()
            : const Dialog(
                child: SizedBox(
                  width: 200,
                  height: 200,
                  child: CustomCircularProgressIndicator(),
                ),
              ),
      );
      shown = true;
    }
  }

  static void dismiss() {
    if (shown) {
      SmartDialog.dismiss();
      shown = false;
    }
  }
}

class CustomCircularProgressIndicator extends StatelessWidget {
  const CustomCircularProgressIndicator({super.key});

  @override
  Widget build(BuildContext context) {
    return const Center(child: CircularProgressIndicator());
  }
}

class CustomSuccess {
  static bool shown = false;

  static void show({bool fullScreen = false}) {
    if (shown == false) {
      SmartDialog.show(
        // clickMaskDismiss: false,
        // animationType: SmartAnimationType.scale,
        // animationTime: const Duration(milliseconds: 100),
        keepSingle: true,
        builder: (_) => fullScreen
            ? const CustomSuccessWidget()
            : const Dialog(
                child: SizedBox(
                  width: 200,
                  height: 200,
                  child: CustomSuccessWidget(),
                ),
              ),
      );

      shown = true;
    }
  }

  static void dismiss() {
    if (shown) {
      SmartDialog.dismiss();
      shown = false;
    }
  }
}

class CustomSuccessWidget extends StatefulWidget {
  const CustomSuccessWidget({super.key});

  @override
  State<CustomSuccessWidget> createState() => _CustomSuccessWidgetState();
}

class _CustomSuccessWidgetState extends State<CustomSuccessWidget> {
  @override
  void initState() {
    super.initState();
    Future.delayed(const Duration(seconds: 2), () {
      CustomSuccess.dismiss();
    });
  }

  @override
  Widget build(BuildContext context) {
    return Center(
      child: Icon(
        Icons.check_circle_rounded,
        color: AppColors.success,
        size: 72,
      ),
    );
  }
}
