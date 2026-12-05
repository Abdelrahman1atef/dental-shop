import 'dart:io';
import 'package:image_picker/image_picker.dart';
import 'package:permission_handler/permission_handler.dart';
import 'package:file_picker/file_picker.dart';

import '../../utils/log.dart';

class MediaService {
  final ImagePicker _picker = ImagePicker();

  /// Pick multiple or single images from the gallery
  Future<List<File>?> pickImages({bool isMultiple = true}) async {
    try {
      final images = isMultiple
          ? await _picker.pickMultiImage()
          : [
              await _picker.pickImage(
                source: ImageSource.gallery,
                imageQuality: 100,
                maxWidth: 1080,
              ),
            ];
      return images.map((xfile) => File(xfile?.path ?? "")).toList();
    } catch (e) {
      Log.error('Error picking images: $e');
      final permissionGranted = await _handlePermission(Permission.photos);
      if (permissionGranted) {
        return pickImages(isMultiple: isMultiple);
      }
      return null;
    }
  }

  /// Pick a single image from the gallery
  Future<File?> pickImageFromGallery() async {
    try {
      final image = await _picker.pickImage(
        source: ImageSource.gallery,
        imageQuality: 100,
        maxWidth: 1080,
      );
      return image != null ? File(image.path) : null;
    } catch (e) {
      Log.debug('Error picking image from gallery: $e');
      final permissionGranted = await _handlePermission(Permission.photos);
      if (permissionGranted) {
        return pickImageFromGallery();
      }
      return null;
    }
  }

  /// Pick a single image from the camera
  Future<File?> pickImageFromCamera() async {
    try {
      final image = await _picker.pickImage(
        source: ImageSource.camera,
        imageQuality: 100,
        maxWidth: 1080,
      );
      return image != null ? File(image.path) : null;
    } catch (e) {
      Log.error('Error picking image from camera: $e');
      final permissionGranted = await _handlePermission(Permission.camera);
      if (permissionGranted) {
        return pickImageFromCamera();
      }
      return null;
    }
  }

  /// Pick files with file picker
  Future<List<File>?> pickFiles({bool allowMultiple = true}) async {
    try {
      final result = await FilePicker.pickFiles(allowMultiple: allowMultiple);
      if (result != null) {
        return result.paths.map((path) => File(path!)).toList();
      }
      return null;
    } catch (e) {
      Log.error('Error picking files: $e');
      final permissionGranted = await _handlePermission(Permission.storage);
      if (permissionGranted) {
        return pickFiles(allowMultiple: allowMultiple);
      }
      return null;
    }
  }

  /// Requests [permission] after a failed pick. Returns true only when the
  /// permission was newly granted (so the caller retries exactly once — if it
  /// was already granted the failure was not permission-related).
  Future<bool> _handlePermission(Permission permission) async {
    if (await permission.isGranted) return false;

    final status = await permission.request();
    if (status.isPermanentlyDenied) {
      await openAppSettings();
      return false;
    }
    return status.isGranted;
  }
}
