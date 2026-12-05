/// Formatting numbers for display.
extension NumFormatExtensions on num? {
  /// Drops the decimals when the number is whole, keeps 2 otherwise.
  /// `12.0` -> `'12'`, `12.5` -> `'12.50'`, `null` -> `'0'`.
  String get roundTo2numberString => _round(2);

  /// Same as [roundTo2numberString] with 4 decimals.
  String get roundTo4numberString => _round(4);

  String _round(int digits) {
    final value = this;
    if (value == null) return "0";
    return value.truncateToDouble() == value
        ? value.toStringAsFixed(0)
        : value.toStringAsFixed(digits);
  }
}
