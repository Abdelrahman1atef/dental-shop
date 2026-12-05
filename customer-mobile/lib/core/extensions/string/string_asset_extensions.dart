/// Asset paths and file names built from a string.
extension StringAssetExtensions on String {
  /// `'logo'.png()` -> `assets/images/logo.png`
  String png([String? path = "images"]) => 'assets/$path/$this.png';

  /// `'home'.svg()` -> `assets/icons/home.svg`
  String svg([String path = "icons"]) => 'assets/$path/$this.svg';

  /// `'bg'.jpeg("backgrounds")` -> `assets/backgrounds/bg.jpg`
  String jpeg([String path = "icons"]) => 'assets/$path/$this.jpg';

  /// The file name at the end of a URL or path.
  ///
  /// `'https://x.com/a/b/file.pdf'.nameFromUrl()` -> `'file.pdf'`
  String nameFromUrl() {
    final index = lastIndexOf("/") + 1;
    return replaceRange(0, index, "");
  }
}
