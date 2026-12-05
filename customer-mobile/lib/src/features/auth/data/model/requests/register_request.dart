class RegisterRequest {
  final String name;
  final String phone;

  const RegisterRequest({required this.name, required this.phone});

  Map<String, dynamic> toJson() {
    return {'name': name, 'mobile': phone};
  }
}
