import 'package:flutter/material.dart';

import '../sections/firebase_customer_auth_section.dart';

/// Route-level shell; form state and Cubit presentation live in the section.
class FirebaseCustomerAuthView extends StatelessWidget {
  const FirebaseCustomerAuthView({super.key, this.registerMode = false});

  final bool registerMode;

  @override
  Widget build(BuildContext context) =>
      FirebaseCustomerAuthSection(registerMode: registerMode);
}
