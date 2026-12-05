import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:infinite_scroll_pagination/infinite_scroll_pagination.dart';

import '../../../extensions/extensions.dart';
import '../../../localization/locale_keys.g.dart';
import '../../../theme/app_colors.dart';
import '../../../theme/app_spacing.dart';
import '../../../theme/app_typography.dart';
import '../feedback/state_builder_paginated.dart';
import '../sheets/sheet_handle.dart';

/// The searchable bottom sheet opened by `DropDownItem`.
class DropdownSheetContent<T> extends StatefulWidget {
  const DropdownSheetContent({
    super.key,
    required this.title,
    required this.options,
    required this.pagingController,
    required this.initialSelectedValue,
    required this.initialSelectedItems,
    required this.multi,
    required this.itemAsString,
    required this.onOptionTapped,
    required this.pagination,
    required this.fetchPage,
    required this.getObjectId,
  });

  final String? title;
  final Future<List<T>> Function() options;
  final PagingController<int, T>? pagingController;
  final T? initialSelectedValue;
  final List<T> initialSelectedItems;
  final bool multi;
  final String Function(T)? itemAsString;
  final void Function(T) onOptionTapped;
  final bool pagination;
  final Future<void> Function(int page, {String? search}) fetchPage;
  final dynamic Function(T) getObjectId;

  @override
  State<DropdownSheetContent<T>> createState() =>
      _DropdownSheetContentState<T>();
}

class _DropdownSheetContentState<T> extends State<DropdownSheetContent<T>> {
  final TextEditingController _searchController = TextEditingController();
  List<T> _allData = [];
  List<T> _filteredData = [];

  T? _currentSelectedValue;
  Set<dynamic> _currentSelectedIds = {};

  @override
  void initState() {
    super.initState();
    _currentSelectedValue = widget.initialSelectedValue;
    _currentSelectedIds = widget.initialSelectedItems
        .map(widget.getObjectId)
        .toSet();

    if (!widget.pagination) {
      widget.options().then((value) {
        if (!mounted) return;
        setState(() {
          _allData = value;
          _filteredData = value;
        });
      });
    }
  }

  @override
  void dispose() {
    _searchController.dispose();
    super.dispose();
  }

  String _asString(T value) =>
      widget.itemAsString?.call(value) ?? value.toString();

  void _filter(String query) {
    if (widget.pagination) {
      widget.pagingController?.refresh();
      widget.fetchPage(1, search: query);
      return;
    }
    setState(() {
      _filteredData = _allData
          .where(
            (e) => _asString(e).toLowerCase().contains(query.toLowerCase()),
          )
          .toList();
    });
  }

  bool _isSelected(T option) {
    if (widget.multi) {
      return _currentSelectedIds.contains(widget.getObjectId(option));
    }
    final selected = _currentSelectedValue;
    return selected != null &&
        widget.getObjectId(selected) == widget.getObjectId(option);
  }

  void _handleTap(T option) {
    setState(() {
      if (widget.multi) {
        final optionId = widget.getObjectId(option);
        if (_currentSelectedIds.contains(optionId)) {
          _currentSelectedIds.remove(optionId);
        } else {
          _currentSelectedIds.add(optionId);
        }
      } else {
        _currentSelectedValue = option;
      }
    });
    widget.onOptionTapped(option);
  }

  @override
  Widget build(BuildContext context) {
    return Container(
      height: context.height * 0.75,
      decoration: BoxDecoration(
        color: AppColors.surface,
        borderRadius: const BorderRadius.vertical(
          top: Radius.circular(AppSizes.r24),
        ),
      ),
      child: Column(
        children: [
          AppSizes.s12.ph,
          const SheetHandle(),
          AppSizes.s16.ph,
          if (widget.title != null) _buildHeader(context),
          _buildSearchBar(),
          AppSizes.s8.ph,
          Divider(height: 1, thickness: 0.5, color: AppColors.border),
          Expanded(
            child: widget.pagination
                ? _buildPagedListView()
                : _buildFilteredListView(),
          ),
          context.safeBottomPadding.ph,
        ],
      ),
    );
  }

  Widget _buildHeader(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.symmetric(
        horizontal: AppSizes.s24,
        vertical: AppSizes.s8,
      ),
      child: Row(
        mainAxisAlignment: MainAxisAlignment.spaceBetween,
        children: [
          Expanded(
            child: Text(
              widget.title ?? LocaleKeys.common_select_option.tr(),
              style: AppStyles.s20Bold.primary,
            ),
          ),
          Material(
            color: AppColors.gray100,
            shape: const CircleBorder(),
            child: InkWell(
              customBorder: const CircleBorder(),
              onTap: () => Navigator.pop(context),
              child: Padding(
                padding: const EdgeInsets.all(AppSizes.s6),
                child: Icon(
                  Icons.close,
                  color: AppColors.textSecondary,
                  size: AppSizes.s20,
                ),
              ),
            ),
          ),
        ],
      ),
    );
  }

  Widget _buildSearchBar() {
    return Padding(
      padding: const EdgeInsets.symmetric(
        horizontal: AppSizes.s20,
        vertical: AppSizes.s12,
      ),
      child: TextField(
        controller: _searchController,
        onChanged: _filter,
        style: AppStyles.s14Medium,
        decoration: InputDecoration(
          hintText: LocaleKeys.common_search_hint.tr(),
          hintStyle: AppStyles.s14Regular.secondary,
          prefixIcon: Icon(
            Icons.search,
            color: AppColors.primary,
            size: AppSizes.s20,
          ),
          filled: true,
          fillColor: AppColors.surfaceAlt,
          contentPadding: const EdgeInsets.symmetric(
            vertical: AppSizes.s12,
            horizontal: AppSizes.s16,
          ),
          border: _searchBorder(AppColors.transparent),
          enabledBorder: _searchBorder(AppColors.border),
          focusedBorder: _searchBorder(AppColors.primary),
        ),
      ),
    );
  }

  OutlineInputBorder _searchBorder(Color color) => OutlineInputBorder(
    borderRadius: BorderRadius.circular(AppSizes.r16),
    borderSide: BorderSide(color: color),
  );

  Widget _buildFilteredListView() {
    if (_filteredData.isEmpty) {
      return Center(
        child: Text(
          LocaleKeys.common_no_results.tr(),
          style: AppStyles.s14Regular.secondary,
        ),
      );
    }
    return ListView.builder(
      padding: const EdgeInsets.symmetric(vertical: AppSizes.s8),
      itemCount: _filteredData.length,
      itemBuilder: (context, index) {
        final option = _filteredData[index];
        return DropdownOptionTile<T>(
          label: _asString(option),
          isSelected: _isSelected(option),
          onTap: () => _handleTap(option),
        );
      },
    );
  }

  Widget _buildPagedListView() {
    return StateBuilderPaginated<int, T>(
      controller: widget.pagingController!,
      padding: const EdgeInsets.symmetric(vertical: AppSizes.s8),
      emptyTitle: LocaleKeys.common_no_results.tr(),
      itemBuilder: (context, option, index) => DropdownOptionTile<T>(
        label: _asString(option),
        isSelected: _isSelected(option),
        onTap: () => _handleTap(option),
      ),
    );
  }
}

/// One selectable row inside [DropdownSheetContent].
class DropdownOptionTile<T> extends StatelessWidget {
  const DropdownOptionTile({
    super.key,
    required this.label,
    required this.isSelected,
    required this.onTap,
  });

  final String label;
  final bool isSelected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.symmetric(
        horizontal: AppSizes.s16,
        vertical: AppSizes.s6,
      ),
      child: Material(
        color: AppColors.transparent,
        child: InkWell(
          onTap: onTap,
          borderRadius: BorderRadius.circular(AppSizes.r16),
          child: Container(
            padding: const EdgeInsets.all(AppSizes.s16),
            decoration: BoxDecoration(
              borderRadius: BorderRadius.circular(AppSizes.r16),
              color: isSelected
                  ? AppColors.primary.withValues(alpha: 0.06)
                  : AppColors.transparent,
              border: Border.all(
                color: isSelected
                    ? AppColors.primary.withValues(alpha: 0.15)
                    : AppColors.borderSoft,
                width: isSelected ? 1.5 : 1,
              ),
            ),
            child: Row(
              children: [
                if (isSelected) ...[
                  Container(
                    width: AppSizes.s4,
                    height: AppSizes.s20,
                    decoration: BoxDecoration(
                      color: AppColors.primary,
                      borderRadius: BorderRadius.circular(AppSizes.r4),
                    ),
                  ),
                  AppSizes.s12.pw,
                ],
                Expanded(
                  child: Text(
                    label,
                    textAlign: TextAlign.start,
                    style: isSelected
                        ? AppStyles.s16Bold.primary
                        : AppStyles.s16Bold.textPrimary,
                  ),
                ),
                if (isSelected)
                  Icon(
                    Icons.check_circle,
                    color: AppColors.primary,
                    size: AppSizes.s24,
                  ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}
