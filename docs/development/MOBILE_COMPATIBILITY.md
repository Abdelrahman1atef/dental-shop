# Flutter consumer compatibility

The existing Flutter repository at `customer-mobile/` uses Dio, Flutter Bloc and GetIt. Its Git status was clean when inspected. Retain the mobile scope and its current architecture.

Read-only inspection of the Dio consumer, auth response decoder and failure mapper found that the auth decoder reads a nested `data.user` and accepts `data.token` or `data.access_token`. Its acceptance of legacy fields does not authorize a change to S02. The failure mapper reads the response message and validation errors. Full handling of canonical error codes, pagination, correlation, ETags, and idempotent replay still requires parser fixtures against the actual consumer paths.

Use the shared API error example in the [OpenAPI draft](../architecture/openapi-draft.json) as a fixture input. Validate the complete S02 MobileSession DTO and applicable response/error headers before integrating F01-API-003. Its verification and recovery gate remains open.

Flutter parser execution: **NOT RUN**. No source, dependencies, lockfile, mobile CI, or agent instructions were modified. The Flutter architecture decision remains outside the foundation scope.

### FOUNDATION-03 checkout status

The independent checkout remains temporarily deferred from the root monorepo index at HEAD `154ca1f383e8ca903fbcc2e6d8dc8b756078962f`. The current read-only status shows the existing tracked edits and untracked agent directory. Its history, architecture, Git metadata and working tree remain preserved. Root tracking excludes the checkout under the [temporary arrangement](GETTING_STARTED.md#flutter-checkout). Parser and integration evidence remains outstanding.

### FOUNDATION-04 initial verification

The local checkout now declares `customer_mobile` and uses that name in nine Dart imports across four files and one package reference in the mobile design document. The directory retains its `customer-mobile/` name. The application display names, Android application ID `com.example.customer-mobile`, iOS bundle identifier `com.example.almasaderBase`, and all 54 Flutter agent files were preserved.

The initial rename preserved `pubspec.lock` byte for byte. Flutter 3.47.0 and 3.44.0 rejected that original lock because their SDK pins required different versions. The prepared history-preserving tree contains 320 Flutter files. Root main still excludes the independent checkout pending successful verification. [Actual checks and preservation evidence](TEST_EVIDENCE.md#foundation-04--package-correction-and-integration-verification).

The S02 MobileSession DTO, parser fixtures, response and error headers, and all identity and API consumer gates remain open.

### FOUNDATION-04 reproducible toolchain candidate

Use Flutter **3.44.0 stable** (framework `559ffa3f75`) with bundled Dart **3.12.0**, Temurin JDK **17.0.19+10**, Gradle **9.5.0**, AGP **9.1.1**, Kotlin Gradle plugin **2.4.0**, Android compile SDK **37**, and NDK **28.2.13676358**. Put the selected Flutter SDK's `bin` first on PATH and configure `ANDROID_HOME` and `JAVA_HOME` locally. On Windows put `PUB_CACHE` on the same drive as the checkout so Kotlin can resolve incremental compilation paths. The app continues to use Flutter's target and minimum SDK defaults, which resolve to 36 and 24 in this environment. Gradle uses Java and Kotlin target 17 and `com.android.tools:desugar_jdk_libs:2.1.4` for the existing notifications plugin. [Android API and AGP compatibility](https://developer.android.com/build/releases/about-agp) · [Gradle Java compatibility](https://docs.gradle.org/current/userguide/compatibility.html) · [Kotlin compatibility](https://kotlinlang.org/docs/gradle-configure-project.html).

Flutter 3.35.4 with Dart 3.9.2 reproduced the original dependency lock. The original project files suggest that SDK generation through the Dart floor and exact SDK pins. The historical metadata revision could not be resolved upstream. The locked `permission_handler_android` 14.0.0 needs Android SDK 37; Flutter 3.44.0 supplies support for the required AGP 9.x generation with five transitive Dart lock changes and retains the direct package versions. The final dependency graph is recorded by `flutter pub deps --json` in the local stabilization evidence. [Flutter SDK archive](https://docs.flutter.dev/install/archive) · [Permission Handler changelog](https://pub.dev/packages/permission_handler/changelog).

The isolated candidate restores `com.example.almasader_base` as the Java/Kotlin code namespace to match the historical activity. The Android application ID stays `com.example.customer-mobile` and is rejected by Android packaging. An owner-approved valid ID is required before the debug APK and monorepo integration can be verified. Signing, display names, iOS identity, Flutter agent files and all application behavior remain preserved. See the [executed checks](TEST_EVIDENCE.md#foundation-04--toolchain-stabilization).

### Integrated Android identity

The final Android application ID, namespace and Kotlin activity package are `com.dentalshop.customer`. Dart remains `customer_mobile` and the directory remains `customer-mobile/`. The iOS bundle ID, display names and signing configuration are preserved. Existing Flutter API consumer and identity gates remain open.

The pinned toolchain above is used for the verified debug APK. The root Android Gradle script applies the existing Kotlin plugin to the locked `file_picker` Android module, which otherwise expects built-in Kotlin under AGP 9 while this application retains Flutter's legacy Kotlin transition settings. The Dart lockfile is identical to the stabilized candidate. [Final verification](TEST_EVIDENCE.md#foundation-04--android-identity-and-integration).
