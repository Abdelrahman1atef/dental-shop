/// Base intro state. [selectedLanguageCode] lives on the base class because
/// core's `LanguageBottomSheet` reads it regardless of the concrete state.
abstract class IntroStates {
  final String selectedLanguageCode;

  const IntroStates({required this.selectedLanguageCode});
}

class IntroInitial extends IntroStates {
  const IntroInitial({required super.selectedLanguageCode});
}

/// Splash finished deciding where to go next.
class SplashNavigate extends IntroStates {
  final String route;

  const SplashNavigate({
    required this.route,
    required super.selectedLanguageCode,
  });
}

class IntroLanguageSelected extends IntroStates {
  const IntroLanguageSelected({required super.selectedLanguageCode});
}

class OnboardingPageChanged extends IntroStates {
  final int pageIndex;

  const OnboardingPageChanged({
    required this.pageIndex,
    required super.selectedLanguageCode,
  });

  bool get isLastPage => pageIndex == totalPages - 1;

  static const int totalPages = 3;
}
