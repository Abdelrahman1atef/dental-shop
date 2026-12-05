import 'package:flutter/material.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

import '../../../../../core/common/widgets/widgets.dart';
import '../../cubit/home_cubit.dart';
import '../../cubit/home_states.dart';
import '../widgets/home_item_card.dart';

/// Bridges [HomeCubit]'s home-data flow to the items list UI.
class HomeItemsSection extends StatelessWidget {
  const HomeItemsSection({super.key});

  @override
  Widget build(BuildContext context) {
    return BlocBuilder<HomeCubit, HomeStates>(
      buildWhen: (previous, current) =>
          current is HomeLoading ||
          current is HomeSuccess ||
          current is HomeError,
      builder: (context, state) {
        if (state is HomeLoading) {
          return const CustomCircularProgressIndicator();
        }
        if (state is HomeError) {
          return AppStateMessage.error(
            message: state.message,
            onRetry: () => context.read<HomeCubit>().getHomeData(),
          );
        }
        if (state is HomeSuccess) {
          final items = state.homeResponse.items;
          return RefreshIndicator(
            onRefresh: () => context.read<HomeCubit>().refreshHomeData(),
            child: ListView.builder(
              physics: const AlwaysScrollableScrollPhysics(),
              itemCount: items.length,
              itemBuilder: (context, index) => HomeItemCard(
                title: items[index].title ?? '',
                subtitle: items[index].subtitle ?? '',
              ),
            ),
          );
        }
        return const SizedBox.shrink();
      },
    );
  }
}
