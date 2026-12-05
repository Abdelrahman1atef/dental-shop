/// Casing and trimming helpers for strings.
extension StringCasingExtensions on String {
  /// `'hELLO'.toCapitalized()` -> `'Hello'`
  String toCapitalized() =>
      length > 0 ? '${this[0].toUpperCase()}${substring(1).toLowerCase()}' : '';

  /// `'hello  world'.toTitleCase()` -> `'Hello World'`
  String toTitleCase() => replaceAll(
    RegExp(' +'),
    ' ',
  ).split(' ').map((str) => str.toCapitalized()).join(' ');

  /// Drops a single leading zero — used for local mobile numbers before
  /// prefixing a country code. `'0551234567'.removeZero` -> `'551234567'`
  String get removeZero => startsWith("0") ? substring(1) : this;
}
