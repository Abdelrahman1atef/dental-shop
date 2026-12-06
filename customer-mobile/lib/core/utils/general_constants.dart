/// الثوابت العامة للتطبيق
/// General Constants for the Application
class GeneralConstants {
  GeneralConstants._();

  /// المفتاح الوحيد للتبديل بين البيانات الوهمية والـ API الحقيقي
  /// The single switch between fake data and the real API.
  ///
  /// `true`  → every feature's DI registers `MockXRemoteDataSource`.
  /// `false` → every feature's DI registers the real `XRemoteDataSourceImpl`.
  ///
  /// Nothing else in the app branches on this — the swap happens only in DI.
  /// Keep synthetic feature sources enabled unless an explicit local run opts in.
  static const bool useFakeData = bool.fromEnvironment('CUSTOMER_USE_FAKE_DATA', defaultValue: true);

  /// اسم صندوق Hive للتطبيق
  static const String appBoxName = "APP-Box";

  /// اسم صندوق Hive لكاش التطبيق الموحد
  /// Hive box backing the unified [CacheConsumer] cache.
  static const String appCacheBox = 'app_cache';

  /// اسم صندوق Hive للإعدادات
  static const String settingsBoxName = "SETTINGS-Box";
}
