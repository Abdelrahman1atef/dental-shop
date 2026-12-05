/// Null-safe emptiness checks on a nullable string.
///
/// These exist so call sites never have to write `x == null || x.isEmpty`,
/// which is easy to get subtly wrong (`x!.isEmpty` throws, `x?.isEmpty ?? true`
/// reads badly).
extension StringValidationExtensions on String? {
  /// True when the string is null or has no characters at all.
  ///
  /// A string of only spaces is **not** empty — use [isNullOrBlank] for form
  /// validation, where `'   '` should count as no input.
  bool get isNullOrEmpty => this == null || this!.isEmpty;

  /// The inverse of [isNullOrEmpty]. Prefer this over `!x.isNullOrEmpty`.
  bool get isNotNullOrEmpty => !isNullOrEmpty;

  /// True when the string is null, empty, or only whitespace. This is what a
  /// text field validator usually wants.
  bool get isNullOrBlank => this == null || this!.trim().isEmpty;

  /// The inverse of [isNullOrBlank].
  bool get isNotNullOrBlank => !isNullOrBlank;

  /// The string, or `''` when it is null — for passing straight into a `Text`.
  String get orEmpty => this ?? '';
}
