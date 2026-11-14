import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:geolocator/geolocator.dart';
import 'package:latlong2/latlong.dart';

import '../core/config/env.dart';
import '../core/storage/cache.dart';

enum LocationProblem { none, serviceOff, denied, deniedForever, timeout }

class LocationResult {
  const LocationResult({this.position, this.accuracyM, this.problem = LocationProblem.none});
  final LatLng? position;
  final double? accuracyM;
  final LocationProblem problem;
  bool get ok => position != null;
}

/// GPS location with graceful permission handling. When location is not
/// available the UI falls back to a manual pin on the map.
class LocationService {
  static const campus = LatLng(Env.defaultLat, Env.defaultLng);

  Future<LocationProblem> checkPermission({bool request = true}) async {
    if (!await Geolocator.isLocationServiceEnabled()) {
      return LocationProblem.serviceOff;
    }
    var permission = await Geolocator.checkPermission();
    if (permission == LocationPermission.denied && request) {
      permission = await Geolocator.requestPermission();
    }
    if (permission == LocationPermission.deniedForever) return LocationProblem.deniedForever;
    if (permission == LocationPermission.denied) return LocationProblem.denied;
    return LocationProblem.none;
  }

  Future<LocationResult> current({bool request = true}) async {
    final problem = await checkPermission(request: request);
    if (problem != LocationProblem.none) {
      return LocationResult(problem: problem);
    }
    try {
      final p = await Geolocator.getCurrentPosition(
        locationSettings: const LocationSettings(accuracy: LocationAccuracy.high, timeLimit: Duration(seconds: 15)),
      );
      await LocalCache.saveLastLocation(p.latitude, p.longitude);
      return LocationResult(position: LatLng(p.latitude, p.longitude), accuracyM: p.accuracy);
    } catch (_) {
      final last = await Geolocator.getLastKnownPosition();
      if (last != null) {
        return LocationResult(position: LatLng(last.latitude, last.longitude), accuracyM: last.accuracy);
      }
      return const LocationResult(problem: LocationProblem.timeout);
    }
  }

  /// Best guess for centring a map: current location, last known location, campus.
  Future<LatLng> bestCenter() async {
    final r = await current(request: false);
    if (r.ok) return r.position!;
    final cached = await LocalCache.lastLocation();
    if (cached != null) return LatLng(cached.$1, cached.$2);
    return campus;
  }

  Future<void> openSettings() => Geolocator.openAppSettings();
  Future<void> openLocationSettings() => Geolocator.openLocationSettings();
}

final locationServiceProvider = Provider<LocationService>((ref) => LocationService());
