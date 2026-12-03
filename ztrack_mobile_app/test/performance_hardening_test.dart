import 'dart:io';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:ztrack_solar_ops/core/utils/image_compressor.dart';
import 'package:ztrack_solar_ops/core/widgets/lazy_r2_image.dart';

void main() {
  group('Production Hardening Utilities & Widgets', () {
    test('ImageCompressor safely returns original file on unsupported/test platforms without throwing MissingPluginException', () async {
      final tempFile = File('${Directory.systemTemp.path}${Platform.pathSeparator}ztrack_unit_test_img.jpg');
      await tempFile.writeAsBytes(const <int>[0xFF, 0xD8, 0xFF, 0xD9]);
      try {
        final result = await ImageCompressor.compressForUpload(tempFile);
        expect(result.path, tempFile.path);
      } finally {
        if (await tempFile.exists()) {
          await tempFile.delete();
        }
      }
    });

    test('ImageCompressor handles missing file safely without throwing', () async {
      final missing = File('${Directory.systemTemp.path}${Platform.pathSeparator}ztrack_missing_file_12345.jpg');
      final result = await ImageCompressor.compressForUpload(missing);
      expect(result.path, missing.path);
    });

    testWidgets('LazyR2Image renders fallback placeholder safely for null or empty URLs', (WidgetTester tester) async {
      await tester.pumpWidget(
        const MaterialApp(
          home: Scaffold(
            body: Row(
              children: [
                LazyR2Image(url: null, width: 48, height: 48),
                LazyR2Image(url: '', width: 48, height: 48),
              ],
            ),
          ),
        ),
      );

      expect(find.byIcon(Icons.photo_outlined), findsNWidgets(2));
    });

    testWidgets('LazyR2Image builds CachedNetworkImage widget cleanly with memCacheWidth bounding', (WidgetTester tester) async {
      await tester.pumpWidget(
        MaterialApp(
          home: Scaffold(
            body: LazyR2Image(
              url: 'https://cdn.ztrackenergy.com/sample/photo.jpg',
              width: 60,
              height: 60,
              memCacheWidth: 240,
              onTap: () {},
            ),
          ),
        ),
      );

      expect(find.byType(LazyR2Image), findsOneWidget);
      expect(find.byType(InkWell), findsOneWidget);
    });
  });
}
