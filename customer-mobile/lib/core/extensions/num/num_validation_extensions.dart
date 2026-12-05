/// Null-safe checks on a nullable number.
///
/// A number cannot be "empty", so the string `isNullOrEmpty` pair maps to
/// *zero* here: a null amount and a `0` amount almost always need the same
/// branch (hide the row, disable the button, skip the API call).
extension NumValidationExtensions on num? {
  /// True when the number is null or exactly `0`.
  bool get isNullOrZero => this == null || this == 0;

  /// The inverse of [isNullOrZero] — a real, non-zero value.
  bool get isNotNullOrZero => !isNullOrZero;

  /// True when the number is null or negative — e.g. an invalid price or a
  /// count that the backend sent as `-1`.
  bool get isNullOrNegative => this == null || this! < 0;

  /// The number, or `0` when it is null.
  num get orZero => this ?? 0;
}
