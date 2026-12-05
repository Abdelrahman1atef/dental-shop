/// The barrel for every extension in the app.
///
/// Import this one file to get all of them:
/// ```dart
/// import '../../../core/extensions/extensions.dart';
/// ```
///
/// Extensions are grouped by the type they extend, one file per concern:
///
/// | Folder | Extends | Files |
/// | --- | --- | --- |
/// | `string/` | `String` | asset paths, casing, dates, parsing, digits |
/// | `num/` | `num` | spacing (`.ph`/`.pw`), number formatting |
/// | `date_time/` | `DateTime` | formatting |
/// | `list/` | `List` | locale-aware helpers |
/// | `context/` | `BuildContext` | `MediaQuery` and `Theme` shorthands |
/// | `widget/` | `Widget` | padding, layout, clipping, effects, animation, … |
///
/// Adding one? Put it in the file that matches the type and concern — never
/// create a catch-all `extensions.dart` with everything in it again.
library;

export 'context/context_extensions.dart';
export 'date_time/date_time_extensions.dart';
export 'list/list_locale_extensions.dart';
export 'num/num_format_extensions.dart';
export 'num/num_spacing_extensions.dart';
export 'num/num_validation_extensions.dart';
export 'string/string_asset_extensions.dart';
export 'string/string_casing_extensions.dart';
export 'string/string_date_extensions.dart';
export 'string/string_digit_extensions.dart';
export 'string/string_parse_extensions.dart';
export 'string/string_validation_extensions.dart';
export 'widget_extensions.dart';
