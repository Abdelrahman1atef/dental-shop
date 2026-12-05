import 'package:customer_mobile/src/features/auth/data/model/responses/auth_response.dart';
import 'package:customer_mobile/src/features/auth/data/model/responses/user_model.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  group('UserModel', () {
    test('parses a flat user json', () {
      final user = UserModel.fromJson({
        'id': 7,
        'name': 'Ahmed',
        'mobile': '512345678',
        'email': 'a@a.com',
      });

      expect(user.id, 7);
      expect(user.name, 'Ahmed');
      expect(user.mobile, '512345678');
    });

    test('parses a string id', () {
      final user = UserModel.fromJson({'id': '12'});
      expect(user.id, 12);
    });
  });

  group('AuthResponse', () {
    test('parses nested data payload with token and user', () {
      final response = AuthResponse.fromJson({
        'message': 'ok',
        'data': {
          'token': 'abc',
          'user': {'id': 1, 'name': 'Ahmed'},
        },
      });

      expect(response.token, 'abc');
      expect(response.user.name, 'Ahmed');
      expect(response.raw['message'], 'ok');
    });

    test('parses flat payload with access_token', () {
      final response = AuthResponse.fromJson({
        'access_token': 'xyz',
        'id': 3,
        'name': 'Sara',
      });

      expect(response.token, 'xyz');
      expect(response.user.id, 3);
    });
  });
}
