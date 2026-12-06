import 'package:flutter_test/flutter_test.dart';

import 'package:customer_mobile/src/features/auth/data/model/responses/user_model.dart';

void main() {
  const customer = <String, dynamic>{
    'id': '01J00000000000000000000000',
    'mobile': '+201012345678',
    'email': 'synthetic@example.test',
    'display_name': null,
    'locale': 'ar',
    'status': 'active',
    'version': 1,
  };

  test('parses the canonical customer projection strictly', () {
    final model = UserModel.fromCustomerJson(customer);

    expect(model.id, customer['id']);
    expect(model.email, customer['email']);
    expect(model.mobile, customer['mobile']);
    expect(model.version, 1);
  });

  test('rejects missing email and unnormalized Egyptian mobile', () {
    expect(
      () => UserModel.fromCustomerJson({...customer}..remove('email')),
      throwsFormatException,
    );
    expect(
      () => UserModel.fromCustomerJson({...customer, 'mobile': '01012345678'}),
      throwsFormatException,
    );
  });

  test('rejects extra credential fields in the customer projection', () {
    expect(
      () => UserModel.fromCustomerJson({...customer, 'idToken': 'secret'}),
      throwsFormatException,
    );
  });
}
