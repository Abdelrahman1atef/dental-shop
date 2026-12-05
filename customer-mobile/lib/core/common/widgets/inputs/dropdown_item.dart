import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:infinite_scroll_pagination/infinite_scroll_pagination.dart';

import '../../../theme/app_colors.dart';
import 'custom_text_field.dart';
import 'dropdown_sheet.dart';

/// A dropdown that opens a searchable bottom sheet instead of a menu, so long
/// option lists stay usable on a phone.
///
/// Supports single and multi select, an eagerly loaded list ([options]) or a
/// paginated one ([pageOptions] with `pagination: true`).
///
/// [getObjectId] is how the widget knows two instances are the same option —
/// models rebuilt from JSON are not identical, so equality alone is not enough.
///
/// ```dart
/// DropDownItem<CityModel>(
///   label: LocaleKeys.common_select_option.tr(),
///   options: () => cubit.loadCities(),
///   itemAsString: (city) => city.name,
///   getObjectId: (city) => city.id,
///   onChanged: (city) => cubit.selectCity(city),
/// )
/// ```
class DropDownItem<T> extends StatefulWidget {
  const DropDownItem({
    super.key,
    required this.options,
    required this.onChanged,
    required this.getObjectId,
    this.onMultiSelect,
    this.initialValue,
    this.initialValues,
    this.prefixWidget,
    this.title,
    this.validator,
    this.hint,
    this.backgroundColor,
    this.itemAsString,
    this.bottomSheetTitle,
    this.pagination = false,
    this.controller,
    this.pageOptions,
    this.multi = false,
    this.onTapOption,
    this.onRemove,
    this.label,
    this.showDropIcon = true,
  }) : assert(
         !pagination || pageOptions != null,
         'pagination: true requires pageOptions',
       );

  /// Loads the full list at once. Used when [pagination] is false.
  final Future<List<T>> Function() options;

  /// Loads one page. Required when [pagination] is true.
  final Future<List<T>> Function(int page, String search)? pageOptions;

  final T? initialValue;
  final List<T>? initialValues;

  /// How an option is rendered as text. Falls back to `toString()`.
  final String Function(T)? itemAsString;

  /// Identity of an option — see the class docs.
  final dynamic Function(T) getObjectId;

  final String? hint;
  final String? label;
  final String? title;

  /// Bottom sheet header. Falls back to [title].
  final String? bottomSheetTitle;

  final String? Function(String?)? validator;
  final Color? backgroundColor;
  final bool showDropIcon;
  final bool multi;
  final bool pagination;

  final void Function(T) onChanged;
  final void Function(List<T>)? onMultiSelect;

  /// Called when an option is added in multi-select mode.
  final VoidCallback? onTapOption;

  /// Called when an option is removed in multi-select mode.
  final VoidCallback? onRemove;

  final TextEditingController? controller;
  final Widget? prefixWidget;

  @override
  State<DropDownItem<T>> createState() => _DropDownItemState<T>();
}

class _DropDownItemState<T> extends State<DropDownItem<T>> {
  T? _selectedValue;
  List<T> _selectedItems = [];
  late final TextEditingController _textController;
  PagingController<int, T>? _pagingController;

  /// True when the controller belongs to us and we must dispose it.
  late final bool _ownsController;

  @override
  void initState() {
    super.initState();
    _ownsController = widget.controller == null;
    _textController = widget.controller ?? TextEditingController();
    _initializeState();

    if (widget.pagination) {
      _pagingController = PagingController<int, T>(firstPageKey: 1)
        ..addPageRequestListener(_fetchPage);
    }
  }

  @override
  void dispose() {
    _pagingController?.dispose();
    if (_ownsController) _textController.dispose();
    super.dispose();
  }

  @override
  void didUpdateWidget(covariant DropDownItem<T> oldWidget) {
    super.didUpdateWidget(oldWidget);
    if ((widget.multi && widget.initialValues != oldWidget.initialValues) ||
        (!widget.multi && widget.initialValue != oldWidget.initialValue)) {
      _initializeState();
    }
  }

  void _initializeState() {
    if (widget.multi) {
      _selectedItems = List<T>.from(widget.initialValues ?? const []);
    } else {
      _selectedValue = widget.initialValue;
    }
    _updateControllerText();
  }

  String _asString(T value) =>
      widget.itemAsString?.call(value) ?? value.toString();

  void _updateControllerText() {
    if (widget.multi) {
      final separator = context.locale.languageCode == 'ar' ? '، ' : ', ';
      _textController.text = _selectedItems.map(_asString).join(separator);
    } else {
      final value = _selectedValue;
      _textController.text = value == null ? '' : _asString(value);
    }
  }

  Future<void> _fetchPage(int pageKey, {String? search}) async {
    try {
      final newItems = await widget.pageOptions!(pageKey, search ?? '');
      if (newItems.isEmpty) {
        _pagingController!.appendLastPage(newItems);
      } else {
        _pagingController!.appendPage(newItems, pageKey + 1);
      }
    } catch (error) {
      _pagingController!.error = error;
    }
  }

  void _onOptionTapped(T option) {
    setState(() {
      if (widget.multi) {
        final optionId = widget.getObjectId(option);
        final isSelected = _selectedItems.any(
          (item) => widget.getObjectId(item) == optionId,
        );

        if (isSelected) {
          _selectedItems.removeWhere(
            (item) => widget.getObjectId(item) == optionId,
          );
          widget.onRemove?.call();
        } else {
          _selectedItems.add(option);
          widget.onTapOption?.call();
        }
        widget.onMultiSelect?.call(_selectedItems);
      } else {
        _selectedValue = option;
        widget.onChanged(option);
        Navigator.pop(context);
      }
      _updateControllerText();
    });
  }

  Future<void> _showBottomSheet() async {
    await showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      backgroundColor: AppColors.transparent,
      builder: (_) => DropdownSheetContent<T>(
        title: widget.bottomSheetTitle ?? widget.title,
        options: widget.options,
        pagingController: _pagingController,
        initialSelectedValue: _selectedValue,
        initialSelectedItems: _selectedItems,
        multi: widget.multi,
        itemAsString: widget.itemAsString,
        onOptionTapped: _onOptionTapped,
        pagination: widget.pagination,
        fetchPage: _fetchPage,
        getObjectId: widget.getObjectId,
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    return CustomTextField(
      label: widget.label,
      fillColor: widget.backgroundColor,
      onTap: _showBottomSheet,
      readOnly: true,
      prefixIcon: widget.prefixWidget,
      controller: _textController,
      hintText: widget.hint ?? '',
      validator: widget.validator,
      suffixIcon: widget.showDropIcon
          ? Icon(Icons.keyboard_arrow_down, color: AppColors.textSecondary)
          : null,
    );
  }
}
