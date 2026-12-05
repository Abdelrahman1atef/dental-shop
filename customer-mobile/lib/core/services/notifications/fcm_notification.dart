import 'dart:convert';

class FCMNotification {
  final String? title;
  final String? message;
  final String? type;
  final String? relatedData;

  FCMNotification({this.title, this.message, this.type, this.relatedData});

  factory FCMNotification.fromMap(Map<String, dynamic> map) {
    return FCMNotification(
      title: map["title"]?.toString(),
      message: map["message"]?.toString() ?? map["body"]?.toString(),
      type: map["type"]?.toString(),
      relatedData: map["related_data"]?.toString(),
    );
  }

  factory FCMNotification.fromPayload(String payload) {
    final data = json.decode(payload);
    if (data is Map<String, dynamic>) {
      return FCMNotification.fromMap(data);
    }
    return FCMNotification.fromMap(Map<String, dynamic>.from(data as Map));
  }

  Map<String, dynamic> toMap() {
    return {
      "title": title,
      "message": message,
      "type": type,
      "related_data": relatedData,
    };
  }

  @override
  String toString() {
    return 'FCMNotification(title: $title, message: $message, type: $type, relatedData: $relatedData)';
  }
}
