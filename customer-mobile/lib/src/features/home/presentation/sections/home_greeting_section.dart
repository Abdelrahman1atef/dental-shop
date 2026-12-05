import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';

import '../../../../../core/localization/locale_keys.g.dart';
import '../../../../../core/session/user_session.dart';
import '../../../auth/data/model/responses/user_model.dart';
import '../widgets/home_greeting_widget.dart';

/// Resolves the greeting name from the session (user name or guest label)
/// and hands it to the greeting widget.
class HomeGreetingSection extends StatelessWidget {
  const HomeGreetingSection({super.key});

  @override
  Widget build(BuildContext context) {
    return ValueListenableBuilder<UserModel?>(
      valueListenable: UserSession.userNotifier,
      builder: (context, user, _) {
        final String name = (user?.name?.isNotEmpty ?? false)
            ? user!.name!
            : LocaleKeys.home_guest.tr();
        return HomeGreetingWidget(name: name);
      },
    );
  }
}
