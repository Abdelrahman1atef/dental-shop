import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../../../../../core/router/route_names.dart';
import '../../../../../core/session/user_session.dart';
import '../widgets/guest_button_widget.dart';

/// Enters the app without an account: flags the session as guest and goes home.
class GuestModeSection extends StatelessWidget {
  const GuestModeSection({super.key});

  void _continueAsGuest(BuildContext context) {
    UserSession.setGuest(true);
    context.go(RouteNames.home);
  }

  @override
  Widget build(BuildContext context) {
    return GuestButtonWidget(onTap: () => _continueAsGuest(context));
  }
}
