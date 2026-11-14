import 'package:flutter/material.dart';
import 'package:flutter_map/flutter_map.dart';
import 'package:latlong2/latlong.dart';

import '../theme/app_theme.dart';

/// OpenStreetMap tile layer shared by every map in the app.
TileLayer osmTiles() => TileLayer(
      urlTemplate: 'https://tile.openstreetmap.org/{z}/{x}/{y}.png',
      userAgentPackageName: 'ug.ac.must.musawo',
      maxZoom: 19,
    );

/// Map with the patient's position and (optionally) the facility, joined by a line.
class CaseMap extends StatelessWidget {
  const CaseMap({super.key, required this.patient, this.facility, this.facilityName, this.height = 220});
  final LatLng patient;
  final LatLng? facility;
  final String? facilityName;
  final double height;

  @override
  Widget build(BuildContext context) {
    final points = [patient, if (facility != null) facility!];
    final options = points.length > 1
        ? MapOptions(initialCameraFit: CameraFit.bounds(bounds: LatLngBounds.fromPoints(points), padding: const EdgeInsets.all(48)))
        : MapOptions(initialCenter: patient, initialZoom: 15);
    return ClipRRect(
      borderRadius: BorderRadius.circular(14),
      child: SizedBox(
        height: height,
        child: FlutterMap(
          options: options,
          children: [
            osmTiles(),
            if (facility != null)
              PolylineLayer(polylines: [Polyline(points: points, color: AppTheme.teal, strokeWidth: 4)]),
            MarkerLayer(markers: [
              Marker(point: patient, width: 40, height: 40, child: const Icon(Icons.person_pin_circle, color: AppTheme.critical, size: 40)),
              if (facility != null)
                Marker(point: facility!, width: 40, height: 40, child: const Icon(Icons.local_hospital, color: AppTheme.teal, size: 36)),
            ]),
            const RichAttributionWidget(attributions: [TextSourceAttribution('OpenStreetMap contributors')]),
          ],
        ),
      ),
    );
  }
}
