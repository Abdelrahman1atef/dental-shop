import 'package:flutter_bloc/flutter_bloc.dart';

import '../../../../core/cache/storage/cache_helper.dart';
import '../../../../core/router/route_names.dart';
import '../../../../core/session/user_session.dart';
import '../../auth/routes/auth_routes.dart';
import '../router/intro_routes.dart';
import 'intro_states.dart';

class IntroCubit extends Cubit<IntroStates> {
  IntroCubit()
    : super(IntroInitial(selectedLanguageCode: _storedLanguageCode()));

  static const String languageKey = 'app_language';
  static const String hasChosenLanguageKey = 'has_chosen_language';
  static const String hasSeenOnboardingKey = 'has_seen_onboarding';

  static const Duration _splashDuration = Duration(milliseconds: 1800);

  static String _storedLanguageCode() {
    return CacheHelper.getString(languageKey) ?? 'ar';
  }

  String get selectedLanguageCode => state.selectedLanguageCode;

  // ── Splash ─────────────────────────────────────────────────────────────────

  /// Waits for the splash animation then emits where the app should go:
  /// authenticated → home, first run → language/onboarding, else → login.
  Future<void> decideStartDestination() async {
    await Future.delayed(_splashDuration);

    final bool hasChosenLanguage =
        CacheHelper.getBool(hasChosenLanguageKey) ?? false;
    final bool hasSeenOnboarding =
        CacheHelper.getBool(hasSeenOnboardingKey) ?? false;

    final String route;
    if (UserSession.isAuthenticated) {
      route = RouteNames.home;
    } else if (!hasChosenLanguage) {
      route = IntroRoutes.language;
    } else if (!hasSeenOnboarding) {
      route = IntroRoutes.onboarding;
    } else {
      route = AuthRoutes.login;
    }

    emit(
      SplashNavigate(route: route, selectedLanguageCode: selectedLanguageCode),
    );
  }

  // ── Language selection ─────────────────────────────────────────────────────

  Future<void> selectLanguage(String code) async {
    await CacheHelper.saveString(languageKey, code);
    await CacheHelper.saveBool(hasChosenLanguageKey, true);
    emit(IntroLanguageSelected(selectedLanguageCode: code));
  }

  // ── Onboarding ─────────────────────────────────────────────────────────────

  void setOnboardingPage(int index) {
    emit(
      OnboardingPageChanged(
        pageIndex: index,
        selectedLanguageCode: selectedLanguageCode,
      ),
    );
  }

  Future<void> completeOnboarding() async {
    await CacheHelper.saveBool(hasSeenOnboardingKey, true);
  }
}
