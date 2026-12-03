import 'dart:io';
import 'package:flutter/foundation.dart';
import 'package:flutter/services.dart';
import 'package:flutter_image_compress/flutter_image_compress.dart';
import 'package:path_provider/path_provider.dart';

class ImageCompressor {
  ImageCompressor._();

  /// Compresses captured photos (max 1280px, JPEG quality 75) to ~200-300 KB.
  /// Safely returns the original [file] on unsupported platforms (Web, Windows,
  /// Linux, or unit tests) without throwing a [MissingPluginException].
  static Future<File> compressForUpload(
    File file, {
    int maxWidth = 1280,
    int maxHeight = 1280,
    int quality = 75,
  }) async {
    if (kIsWeb) {
      return file;
    }

    if (!(Platform.isAndroid || Platform.isIOS || Platform.isMacOS)) {
      return file;
    }

    try {
      if (!await file.exists()) {
        return file;
      }

      final tempDir = await getTemporaryDirectory();
      final targetPath =
          '${tempDir.path}${Platform.pathSeparator}ztrack_cmp_${DateTime.now().microsecondsSinceEpoch}.jpg';

      final XFile? compressed = await FlutterImageCompress.compressAndGetFile(
        file.absolute.path,
        targetPath,
        minWidth: maxWidth,
        minHeight: maxHeight,
        quality: quality,
        format: CompressFormat.jpeg,
      );

      if (compressed == null) {
        return file;
      }

      final outFile = File(compressed.path);
      if (!await outFile.exists() || await outFile.length() == 0) {
        return file;
      }

      return outFile;
    } on MissingPluginException {
      return file;
    } on UnsupportedError {
      return file;
    } catch (_) {
      return file;
    }
  }
}
