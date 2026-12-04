import 'package:cached_network_image/cached_network_image.dart';
import 'package:flutter/material.dart';
import 'package:url_launcher/url_launcher.dart';
import '../network/api_client.dart';
import '../network/api_error_helper.dart';

class LazyR2Image extends StatelessWidget {
  final String? url;
  final double width;
  final double height;
  final int memCacheWidth;
  final BorderRadius borderRadius;
  final BoxFit fit;
  final VoidCallback? onTap;

  const LazyR2Image({
    super.key,
    required this.url,
    this.width = 56,
    this.height = 56,
    this.memCacheWidth = 240,
    this.borderRadius = const BorderRadius.all(Radius.circular(8)),
    this.fit = BoxFit.cover,
    this.onTap,
  });

  bool get _isRunningInWidgetTest {
    return WidgetsBinding.instance.runtimeType.toString().contains('TestWidgetsFlutterBinding');
  }

  @override
  Widget build(BuildContext context) {
    final resolved = ApiClient.resolveMediaUrl(url);
    if (resolved == null || resolved.isEmpty) {
      return _fallbackBox();
    }

    final widget = ClipRRect(
      borderRadius: borderRadius,
      child: _isRunningInWidgetTest
          ? _fallbackBox()
          : CachedNetworkImage(
              imageUrl: resolved,
              width: width,
              height: height,
              memCacheWidth: memCacheWidth,
              fit: fit,
              placeholder: (_, __) => Container(
                width: width,
                height: height,
                color: const Color(0xFFF1F5F9),
                alignment: Alignment.center,
                child: const Icon(
                  Icons.image_outlined,
                  size: 18,
                  color: Color(0xFF94A3B8),
                ),
              ),
              errorWidget: (_, failedUrl, err) {
                debugPrint('LazyR2Image failed [$failedUrl]: $err');
                return _fallbackBox(isError: true);
              },
            ),
    );

    if (onTap == null) {
      return widget;
    }

    return InkWell(
      onTap: onTap,
      borderRadius: borderRadius,
      child: widget,
    );
  }

  Widget _fallbackBox({bool isError = false}) {
    return Container(
      width: width,
      height: height,
      decoration: BoxDecoration(
        color: isError ? const Color(0xFFFEE2E2) : const Color(0xFFE2E8F0),
        borderRadius: borderRadius,
      ),
      alignment: Alignment.center,
      child: Icon(
        isError ? Icons.broken_image_outlined : Icons.photo_outlined,
        size: 20,
        color: isError ? const Color(0xFFDC2626) : const Color(0xFF64748B),
      ),
    );
  }
}

/// Opens an in-app zoomable lightbox viewer for uploaded photos with clear HTTP/URL diagnostics.
Future<void> showR2ImageViewer(
  BuildContext context, {
  required String? url,
  String title = 'Photo Preview',
}) async {
  final resolved = ApiClient.resolveMediaUrl(url);
  if (resolved == null || resolved.isEmpty) {
    if (context.mounted) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(
          content: Text('Image URL is not available yet.'),
          backgroundColor: Color(0xFFB91C1C),
        ),
      );
    }
    return;
  }

  await showDialog<void>(
    context: context,
    builder: (ctx) => _R2ImageViewerDialog(
      title: title,
      resolvedUrl: resolved,
    ),
  );
}

class _R2ImageViewerDialog extends StatefulWidget {
  final String title;
  final String resolvedUrl;

  const _R2ImageViewerDialog({
    required this.title,
    required this.resolvedUrl,
  });

  @override
  State<_R2ImageViewerDialog> createState() => _R2ImageViewerDialogState();
}

class _R2ImageViewerDialogState extends State<_R2ImageViewerDialog> {
  int _reloadNonce = 0;
  Map<String, String>? _headers;
  bool _headersReady = false;

  @override
  void initState() {
    super.initState();
    _loadHeaders();
  }

  Future<void> _loadHeaders() async {
    final hdrs = await ApiClient.instance.authHeadersForUrl(widget.resolvedUrl);
    if (!mounted) return;
    setState(() {
      _headers = hdrs;
      _headersReady = true;
    });
  }

  Future<void> _openExternal() async {
    final uri = Uri.tryParse(widget.resolvedUrl);
    if (uri == null) return;
    try {
      final launched = await launchUrl(uri, mode: LaunchMode.externalApplication);
      if (!launched && mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(
            content: Text('Could not open browser for ${widget.resolvedUrl}'),
            backgroundColor: const Color(0xFFB91C1C),
          ),
        );
      }
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(
            content: Text('Unable to open file viewer on this device.'),
            backgroundColor: Color(0xFFB91C1C),
          ),
        );
      }
    }
  }

  String _formatImageError(Object error) {
    if (error is NetworkImageLoadException) {
      return ApiErrorHelper.forStatusCode(error.statusCode);
    }
    return ApiErrorHelper.format(error);
  }

  @override
  Widget build(BuildContext context) {
    return Dialog(
      insetPadding: const EdgeInsets.all(14),
      clipBehavior: Clip.antiAlias,
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          AppBar(
            title: Text(
              widget.title,
              style: const TextStyle(fontSize: 15),
              overflow: TextOverflow.ellipsis,
            ),
            automaticallyImplyLeading: false,
            actions: [
              IconButton(
                tooltip: 'Retry',
                icon: const Icon(Icons.refresh),
                onPressed: () {
                  imageCache.evict(NetworkImage(widget.resolvedUrl, headers: _headers));
                  setState(() => _reloadNonce += 1);
                },
              ),
              IconButton(
                tooltip: 'Open in Browser',
                icon: const Icon(Icons.open_in_new),
                onPressed: _openExternal,
              ),
              IconButton(
                tooltip: 'Close',
                icon: const Icon(Icons.close),
                onPressed: () => Navigator.pop(context),
              ),
            ],
          ),
          Container(
            color: const Color(0xFF0F172A),
            constraints: const BoxConstraints(minHeight: 240, maxHeight: 480),
            width: double.infinity,
            child: !_headersReady
                ? const Center(
                    child: Padding(
                      padding: EdgeInsets.all(32),
                      child: CircularProgressIndicator(color: Colors.white),
                    ),
                  )
                : InteractiveViewer(
                    minScale: 0.8,
                    maxScale: 4.0,
                    child: Center(
                      child: Image.network(
                        widget.resolvedUrl,
                        key: ValueKey('${widget.resolvedUrl}#$_reloadNonce'),
                        headers: _headers,
                        fit: BoxFit.contain,
                        loadingBuilder: (context, child, progress) {
                          if (progress == null) return child;
                          final total = progress.expectedTotalBytes;
                          final pct = total != null && total > 0
                              ? (progress.cumulativeBytesLoaded / total)
                              : null;
                          return Padding(
                            padding: const EdgeInsets.all(32),
                            child: Column(
                              mainAxisSize: MainAxisSize.min,
                              children: [
                                CircularProgressIndicator(value: pct, color: const Color(0xFFFCD34D)),
                                const SizedBox(height: 12),
                                const Text(
                                  'Loading image...',
                                  style: TextStyle(color: Colors.white70, fontSize: 12),
                                ),
                              ],
                            ),
                          );
                        },
                        errorBuilder: (context, error, _) {
                          final diag = _formatImageError(error);
                          return Padding(
                            padding: const EdgeInsets.all(16),
                            child: Column(
                              mainAxisSize: MainAxisSize.min,
                              children: [
                                const Icon(Icons.broken_image_outlined, size: 42, color: Color(0xFFFCA5A5)),
                                const SizedBox(height: 8),
                                const Text(
                                  'Failed to load image',
                                  style: TextStyle(color: Colors.white, fontWeight: FontWeight.bold, fontSize: 14),
                                ),
                                const SizedBox(height: 6),
                                Text(
                                  diag,
                                  textAlign: TextAlign.center,
                                  style: const TextStyle(color: Color(0xFFFECACA), fontSize: 12),
                                ),
                                const SizedBox(height: 6),
                                SelectableText(
                                  widget.resolvedUrl,
                                  textAlign: TextAlign.center,
                                  style: const TextStyle(
                                    color: Colors.white60,
                                    fontSize: 11,
                                    fontFamily: 'monospace',
                                  ),
                                ),
                                const SizedBox(height: 12),
                                Wrap(
                                  spacing: 8,
                                  children: [
                                    ElevatedButton.icon(
                                      onPressed: () {
                                        imageCache.evict(NetworkImage(widget.resolvedUrl, headers: _headers));
                                        setState(() => _reloadNonce += 1);
                                      },
                                      icon: const Icon(Icons.refresh, size: 16),
                                      label: const Text('Retry'),
                                    ),
                                    OutlinedButton.icon(
                                      style: OutlinedButton.styleFrom(foregroundColor: Colors.white),
                                      onPressed: _openExternal,
                                      icon: const Icon(Icons.open_in_new, size: 16),
                                      label: const Text('Open External'),
                                    ),
                                  ],
                                ),
                              ],
                            ),
                          );
                        },
                      ),
                    ),
                  ),
          ),
        ],
      ),
    );
  }
}
