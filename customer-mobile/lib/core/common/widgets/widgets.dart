/// The barrel for every shared widget in the app.
///
/// Import this one file to get all of them:
/// ```dart
/// import '../../../core/common/widgets/widgets.dart';
/// ```
///
/// Widgets are grouped by concern, one folder per group:
///
/// | Folder | Contains |
/// | --- | --- |
/// | `buttons/` | app buttons, back button |
/// | `inputs/` | text field, searchable dropdown |
/// | `media/` | image/svg/video rendering, image picker |
/// | `sheets/` | bottom sheets and the shared drag handle |
/// | `feedback/` | loading, toast, dialog, empty/error states, pagination |
/// | `layout/` | app bar, logo marks, auth header |
/// | `map/` | map picker and location widgets |
///
/// Adding one? Put it in the folder that matches its concern and export it
/// here — never dump unrelated widgets into a catch-all file.
library;

export 'buttons/custom_back_button.dart';
export 'buttons/custom_button.dart';
export 'feedback/app_paged_delegate.dart';
export 'feedback/app_state_message.dart';
export 'feedback/confirm_dialog.dart';
export 'feedback/custom_loading.dart';
export 'feedback/custom_toast_widget.dart';
export 'feedback/navigation_error_page.dart';
export 'feedback/state_builder_paginated.dart';
export 'inputs/custom_text_field.dart';
export 'inputs/dropdown_item.dart';
export 'inputs/dropdown_sheet.dart';
export 'layout/auth_header_widget.dart';
export 'layout/custom_appbar.dart';
export 'layout/public_logo_mark.dart';
export 'map/location_picker_bottom_sheet.dart';
export 'map/location_picker_sheet_content.dart';
export 'map/map_address_chip.dart';
export 'map/map_picker_widget.dart';
export 'map/map_view_area.dart';
export 'media/custom_image.dart';
export 'media/custom_media_body.dart';
export 'media/image_picker_widget.dart';
export 'media/media_kind.dart';
export 'media/video_player_wrapper.dart';
export 'sheets/custom_sheet.dart';
export 'sheets/require_auth_bottom_sheet.dart';
export 'sheets/sheet_handle.dart';
export 'sheets/theme_bottom_sheet.dart';
