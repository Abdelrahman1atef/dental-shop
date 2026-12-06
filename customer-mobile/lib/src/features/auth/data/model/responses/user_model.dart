class UserModel {
  final String? id;
  final String? name;
  final String? email;
  final String? mobile;
  final String? image;

  final String? locale;
  final String? status;
  final int? version;

  const UserModel({
    this.id,
    this.name,
    this.email,
    this.mobile,
    this.image,
    this.locale,
    this.status,
    this.version,
  });

  /// Decodes inherited auth and cache payloads.
  factory UserModel.fromJson(Map<String, dynamic> json) {
    final Object? id = json['id'];

    return UserModel(
      id: id is String ? id : (id is int ? id.toString() : null),
      name: json['name']?.toString(),
      email: json['email']?.toString(),
      mobile: json['mobile']?.toString(),
      image: json['image']?.toString(),
    );
  }

  /// Decodes the F01 current-customer projection. Invalid data fails closed.
  factory UserModel.fromCustomerJson(Map<String, dynamic> json) {
    final Object? id = json['id'];
    const Set<String> fields = {
      'id',
      'mobile',
      'email',
      'display_name',
      'locale',
      'status',
      'version',
    };
    final Object? mobile = json['mobile'];
    final Object? email = json['email'];
    final Object? name = json['display_name'];
    final Object? locale = json['locale'];
    final Object? status = json['status'];
    final Object? version = json['version'];
    if (json.length != fields.length ||
        !json.keys.every(fields.contains) ||
        id is! String ||
        id.length != 26 ||
        mobile is! String ||
        !RegExp(r'^\+201[0125][0-9]{8}$').hasMatch(mobile) ||
        (email != null &&
            (email is! String ||
                email.length > 254 ||
                !RegExp(r'^[^\s@]+@[^\s@]+$').hasMatch(email))) ||
        (name != null &&
            (name is! String || name.isEmpty || name.length > 150)) ||
        (locale != null && locale != 'ar' && locale != 'en') ||
        (status != 'active' && status != 'disabled') ||
        version is! int ||
        version < 1 ||
        version > 4294967295) {
      throw const FormatException('Invalid customer projection');
    }
    return UserModel(
      id: id,
      name: name as String?,
      email: email as String?,
      mobile: mobile,
      locale: locale as String?,
      status: status as String,
      version: version,
    );
  }

  Map<String, dynamic> toJson() {
    if (version != null) {
      return {
        'id': id,
        'mobile': mobile,
        'email': email,
        'display_name': name,
        'locale': locale,
        'status': status,
        'version': version,
      };
    }
    return {
      'id': id,
      'name': name,
      'email': email,
      'mobile': mobile,
      'image': image,
    };
  }
}
