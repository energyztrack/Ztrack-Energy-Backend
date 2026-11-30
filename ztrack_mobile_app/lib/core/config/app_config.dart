class AppConfig {
  // Override at build time: flutter run --dart-define=API_BASE_URL=https://api.ztrackenergy.com/api
  static const String apiBaseUrl = String.fromEnvironment(
    'API_BASE_URL',
    defaultValue: 'http://10.0.2.2:8000/api',
  );
}
