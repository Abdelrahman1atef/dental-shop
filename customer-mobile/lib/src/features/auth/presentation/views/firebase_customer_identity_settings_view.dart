import 'package:flutter/material.dart';

import '../sections/firebase_customer_identity_settings_section.dart';

/// Route-level shell for customer identity settings.
class FirebaseCustomerIdentitySettingsView extends StatelessWidget {
  const FirebaseCustomerIdentitySettingsView({super.key});

  @override
  Widget build(BuildContext context) =>
      const FirebaseCustomerIdentitySettingsSection();
}
