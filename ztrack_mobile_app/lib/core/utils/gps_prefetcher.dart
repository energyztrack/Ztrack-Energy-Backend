import 'dart:async';
import 'package:flutter/services.dart';
import 'package:geolocator/geolocator.dart';
import 'package:intl/intl.dart';

/// Fresh GPS acquisition helper with `LocationAccuracy.best`, 4-second timeout,
/// `getLastKnownPosition()` fallback, and exact device shutter timestamp formatting.
class GpsPrefetcher {
  static Position? _sharedCached;

  Position? _cached;
  Future<Position?>? _inFlight;

  static String _formatOffset(Duration offset) {
    final sign = offset.isNegative ? '-' : '+';
    final absMins = offset.inMinutes.abs();
    final hh = (absMins ~/ 60).toString().padLeft(2, '0');
    final mm = (absMins % 60).toString().padLeft(2, '0');
    return '$sign$hh:$mm';
  }

  /// Format local device shutter time as ISO-8601 including explicit timezone offset (e.g. +05:30).
  static String formatIsoWithOffset(DateTime dt) {
    final local = dt.toLocal();
    final iso = local.toIso8601String().replaceFirst(RegExp(r'Z$'), '');
    return '$iso${_formatOffset(local.timeZoneOffset)}';
  }

  /// Format exact local device capture timestamp for photo overlay (e.g. Thursday, 03/12/2026 01:35 PM GMT +05:30).
  static String formatDeviceTimestamp(DateTime dt) {
    final local = dt.toLocal();
    final formatted = DateFormat('EEEE, dd/MM/yyyy hh:mm a', 'en_US').format(local);
    return '$formatted GMT ${_formatOffset(local.timeZoneOffset)}';
  }

  void prefetch() {
    if (_inFlight != null) return;
    _inFlight = _acquireInternal().whenComplete(() {
      _inFlight = null;
    });
  }

  Future<Position> acquireFast() async {
    if (_inFlight != null) {
      final res = await _inFlight;
      if (res != null) return res;
    }

    final pos = await _acquireInternal(rethrowIfEmpty: true);
    if (pos != null) return pos;

    throw Exception('Unable to acquire GPS fix. Please enable Location services and retry.');
  }

  void _storePosition(Position pos) {
    _cached = pos;
    _sharedCached = pos;
  }

  Future<Position?> _acquireInternal({bool rethrowIfEmpty = false}) async {
    try {
      LocationPermission perm = await Geolocator.checkPermission();
      if (perm == LocationPermission.denied) {
        perm = await Geolocator.requestPermission();
      }
      if (perm == LocationPermission.denied || perm == LocationPermission.deniedForever) {
        if (rethrowIfEmpty) {
          throw Exception('Location permission is required for GPS stamping.');
        }
        return null;
      }

      try {
        final fresh = await Geolocator.getCurrentPosition(
          locationSettings: const LocationSettings(
            accuracy: LocationAccuracy.best,
            timeLimit: Duration(seconds: 4),
          ),
        );
        _storePosition(fresh);
        return fresh;
      } catch (_) {
        Position? lastKnown;
        try {
          lastKnown = await Geolocator.getLastKnownPosition();
        } catch (_) {
          lastKnown = null;
        }
        if (lastKnown != null) {
          _storePosition(lastKnown);
          return lastKnown;
        }
        if (_cached != null) return _cached;
        if (_sharedCached != null) return _sharedCached;
        if (rethrowIfEmpty) rethrow;
        return null;
      }
    } on MissingPluginException {
      return _cached ?? _sharedCached;
    } catch (_) {
      if (_cached != null) return _cached;
      if (_sharedCached != null) return _sharedCached;
      if (rethrowIfEmpty) rethrow;
      return null;
    }
  }
}
