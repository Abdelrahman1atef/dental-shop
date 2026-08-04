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
  static const bool useFakeData = true;

  /// اسم صندوق Hive للتطبيق
  static const String appBoxName = "APP-Box";

  /// اسم صندوق Hive للمستخدم
  static const String hiveUserBox = "USER-Box";
  static const String hiveUserKey = "user-data";
  static const String hiveAuthTokenKey = "auth-token";

  /// اسم صندوق Hive للإعدادات
  static const String settingsBoxName = "SETTINGS-Box";
}
