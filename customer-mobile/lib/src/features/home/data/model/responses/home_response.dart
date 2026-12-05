/// Single item shown on the home screen — replace with the project's real
/// home content (banners, categories, orders, ...).
class HomeItemModel {
  final int? id;
  final String? title;
  final String? subtitle;

  HomeItemModel({this.id, this.title, this.subtitle});

  factory HomeItemModel.fromJson(Map<String, dynamic> json) {
    return HomeItemModel(
      id: json['id'] is int ? json['id'] as int : int.tryParse('${json['id']}'),
      title: json['title']?.toString(),
      subtitle: json['subtitle']?.toString(),
    );
  }

  Map<String, dynamic> toJson() {
    return {'id': id, 'title': title, 'subtitle': subtitle};
  }
}

class HomeResponse {
  final List<HomeItemModel> items;

  HomeResponse({required this.items});

  factory HomeResponse.fromJson(Map<String, dynamic> json) {
    final rawItems = json['items'];
    return HomeResponse(
      items: rawItems is List
          ? rawItems
                .map(
                  (e) => HomeItemModel.fromJson(Map<String, dynamic>.from(e)),
                )
                .toList()
          : [],
    );
  }

  Map<String, dynamic> toJson() {
    return {'items': items.map((e) => e.toJson()).toList()};
  }
}
