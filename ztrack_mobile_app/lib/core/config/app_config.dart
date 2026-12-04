class AppConfig {
  static const String _envApiBaseUrl = String.fromEnvironment('API_BASE_URL');

  // Override at build time: flutter run --dart-define=API_BASE_URL=https://api.ztrackenergy.com/api
  static const String apiBaseUrl = String.fromEnvironment(
    'API_BASE_URL',
    defaultValue: 'http://192.168.1.34:8085/api',
  );

  static const int defaultDevPort = 8085;

  /// True when an explicit remote HTTPS API base URL was compiled in.
  static bool get isExplicitRemoteBuild =>
      _envApiBaseUrl.trim().toLowerCase().startsWith('https://');

  /// Ordered fast dev candidates (configured LAN, USB adb reverse, emulator host).
  static List<String> get fastDiscoveryCandidates {
    final seen = <String>{};
    final out = <String>[];
    for (final raw in [
      apiBaseUrl,
      'http://127.0.0.1:$defaultDevPort/api',
      'http://10.0.2.2:$defaultDevPort/api',
    ]) {
      final norm = normalizeBaseUrl(raw);
      if (norm != null && seen.add(norm)) {
        out.add(norm);
      }
    }
    return out;
  }

  /// Normalize IP/host/URL input (e.g. `192.168.1.34`, `127.0.0.1:8085`, `https://...`)
  /// into a canonical `.../api` base URL without trailing slash.
  static String? normalizeBaseUrl(String rawInput) {
    var trimmed = rawInput.trim();
    if (trimmed.isEmpty) return null;
    if (!trimmed.contains('://')) {
      final lower = trimmed.toLowerCase();
      final isLocal = lower.startsWith('localhost') ||
          lower.startsWith('127.') ||
          lower.startsWith('10.') ||
          lower.startsWith('192.168.') ||
          RegExp(r'^172\.(1[6-9]|2\d|3[01])\.').hasMatch(lower) ||
          RegExp(r'^\d{1,3}(\.\d{1,3}){3}(:\d+)?(/.*)?$').hasMatch(lower);
      trimmed = '${isLocal ? 'http' : 'https'}://$trimmed';
    }
    final parsed = Uri.tryParse(trimmed);
    if (parsed == null || parsed.host.isEmpty) return null;

    final scheme = parsed.scheme.toLowerCase();
    int? port = parsed.hasPort ? parsed.port : null;
    if (port == null && scheme == 'http') {
      port = defaultDevPort;
    }

    var path = parsed.path.replaceFirst(RegExp(r'/+$'), '');
    if (path.isEmpty) {
      path = '/api';
    } else if (!path.endsWith('/api')) {
      path = '$path/api';
    }

    return Uri(
      scheme: scheme,
      host: parsed.host,
      port: port,
      path: path,
    ).toString();
  }
}
