import 'package:customer_mobile/src/features/intro/cubit/intro_cubit.dart';
import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

import 'core/base/bloc_observer.dart';
import 'core/bootstrap/firebase_bootstrap.dart';
import 'core/cache/storage/cache_helper.dart';
import 'core/localization/app_locales.dart';
import 'core/locator/service_locator.dart';
import 'core/network/util/auth_listener.dart';
import 'core/theme/theme_manager.dart';
import 'src/app.dart';

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();
  await EasyLocalization.ensureInitialized();

  Bloc.observer = MyBlocObserver();

  await AppThemeManager.instance.initialize();
  // Firebase restores its native identity before any API/session resolution.
  await FirebaseBootstrap.init();
  await ServiceLocator.init();

  // 401 responses clear the session and return the user to login.
  setupAuthListener();

  final String startLocale =
      CacheHelper.getString(IntroCubit.languageKey) ??
      AppLocales.fallback.languageCode;

  runApp(
    EasyLocalization(
      supportedLocales: AppLocales.supported,
      path: AppLocales.translationsPath,
      fallbackLocale: AppLocales.fallback,
      startLocale: Locale(startLocale),
      child: const MyApp(),
    ),
  );
}
