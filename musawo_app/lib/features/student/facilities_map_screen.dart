import 'package:flutter/material.dart';
import 'package:flutter_map/flutter_map.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:latlong2/latlong.dart';

import '../../core/api/musawo_api.dart';
import '../../core/l10n/strings.dart';
import '../../core/theme/app_theme.dart';
import '../../core/utils/format.dart';
import '../../core/utils/launcher.dart';
import '../../core/widgets/case_map.dart';
import '../../core/widgets/common.dart';
import '../../models/facility.dart';
import '../../services/location_service.dart';

final _centerProvider = FutureProvider.autoDispose<LatLng>((ref) => ref.read(locationServiceProvider).bestCenter());
final _servicesProvider = FutureProvider.autoDispose<List<ServiceItem>>((ref) => ref.read(apiProvider).services());
final _facilitiesProvider = FutureProvider.autoDispose.family<List<Facility>, (LatLng, String?)>((ref, args) {
  return ref.read(apiProvider).facilities(lat: args.$1.latitude, lng: args.$1.longitude, service: args.$2);
});

/// Facilities map (OpenStreetMap) with marker colours by availability, a
/// distance-sorted list view and a service filter. Only facility data is shown:
/// clinician counts, never names or personal details.
class FacilitiesMapScreen extends ConsumerStatefulWidget {
  const FacilitiesMapScreen({super.key});

  @override
  ConsumerState<FacilitiesMapScreen> createState() => _FacilitiesMapScreenState();
}

class _FacilitiesMapScreenState extends ConsumerState<FacilitiesMapScreen> {
  bool _list = false;
  String? _service;

  void _openSheet(Facility f) {
    showModalBottomSheet<void>(
      context: context,
      showDragHandle: true,
      isScrollControlled: true,
      builder: (_) => SafeArea(
        child: Padding(
          padding: const EdgeInsets.fromLTRB(20, 0, 20, 20),
          child: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.start, children: [
            Text(f.name, style: Theme.of(context).textTheme.titleLarge?.copyWith(fontWeight: FontWeight.bold)),
            Text('${humanize(f.type)} - ${formatDistance(f.distanceKm)} away'),
            const SizedBox(height: 10),
            Wrap(spacing: 8, runSpacing: 6, children: [
              Chip(
                avatar: Icon(Icons.circle, color: AppTheme.markerColor(f.marker), size: 14),
                label: Text(f.is247 ? 'Open 24/7' : (f.isOpen ? S.openNow : S.closedNow)),
              ),
              Chip(label: Text('${f.availableDoctors} ${S.availableNow}, ${f.onCallDoctors} ${S.onCall}')),
              if (!f.emergencyUnitOpen) const Chip(label: Text('Emergency unit closed')),
              if (f.ambulanceAvailable) const Chip(avatar: Icon(Icons.airport_shuttle, size: 16), label: Text('Ambulance')),
              if (f.bedsAvailable != null) Chip(label: Text('${f.bedsAvailable} beds')),
            ]),
            const SizedBox(height: 8),
            Text('Services: ${f.services.join(', ')}'),
            const SizedBox(height: 16),
            Row(children: [
              Expanded(child: FilledButton.icon(onPressed: f.emergencyPhone.isEmpty ? null : () => Launcher.call(f.emergencyPhone), icon: const Icon(Icons.call), label: const Text(S.call))),
              const SizedBox(width: 12),
              Expanded(child: OutlinedButton.icon(onPressed: () => Launcher.directions(f.lat, f.lng, label: f.name), icon: const Icon(Icons.directions), label: const Text(S.directions))),
            ]),
          ]),
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final center = ref.watch(_centerProvider);
    final services = ref.watch(_servicesProvider).valueOrNull ?? const <ServiceItem>[];
    return Scaffold(
      appBar: AppBar(title: const Text(S.facilitiesMap), actions: [
        TextButton.icon(
          style: TextButton.styleFrom(foregroundColor: Colors.white),
          onPressed: () => setState(() => _list = !_list),
          icon: Icon(_list ? Icons.map_outlined : Icons.list),
          label: Text(_list ? S.mapView : S.listView),
        ),
      ]),
      body: Column(children: [
        const OfflineBanner(),
        SizedBox(
          height: 56,
          child: ListView(scrollDirection: Axis.horizontal, padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8), children: [
            Padding(padding: const EdgeInsets.only(right: 8), child: ChoiceChip(label: const Text(S.allServices), selected: _service == null, onSelected: (_) => setState(() => _service = null))),
            for (final s in services)
              Padding(padding: const EdgeInsets.only(right: 8), child: ChoiceChip(label: Text(s.name), selected: _service == s.key, onSelected: (_) => setState(() => _service = s.key))),
          ]),
        ),
        Expanded(
          child: center.when(
            loading: () => const LoadingView(message: S.locating),
            error: (e, _) => ErrorView(message: '$e'),
            data: (c) {
              final facilities = ref.watch(_facilitiesProvider((c, _service)));
              return facilities.when(
                loading: () => const LoadingView(),
                error: (e, _) => ErrorView(message: '$e', onRetry: () => ref.invalidate(_facilitiesProvider((c, _service)))),
                data: (list) => _list ? _listView(list) : _mapView(c, list),
              );
            },
          ),
        ),
      ]),
    );
  }

  Widget _mapView(LatLng center, List<Facility> list) => Stack(children: [
        FlutterMap(
          options: MapOptions(initialCenter: center, initialZoom: 13.5),
          children: [
            osmTiles(),
            MarkerLayer(markers: [
              Marker(point: center, width: 24, height: 24, child: Container(decoration: BoxDecoration(color: Colors.blue, shape: BoxShape.circle, border: Border.all(color: Colors.white, width: 3)))),
              for (final f in list)
                Marker(
                  point: LatLng(f.lat, f.lng),
                  width: 46,
                  height: 46,
                  child: GestureDetector(
                    onTap: () => _openSheet(f),
                    child: Semantics(
                      label: '${f.name}, ${f.availableDoctors} available',
                      button: true,
                      child: Container(
                        decoration: BoxDecoration(color: AppTheme.markerColor(f.marker), shape: BoxShape.circle, border: Border.all(color: Colors.white, width: 3), boxShadow: const [BoxShadow(blurRadius: 4, color: Colors.black38)]),
                        child: const Icon(Icons.local_hospital, color: Colors.white, size: 24),
                      ),
                    ),
                  ),
                ),
            ]),
            const RichAttributionWidget(attributions: [TextSourceAttribution('OpenStreetMap contributors')]),
          ],
        ),
        Positioned(
          left: 12,
          bottom: 12,
          child: Card(
            child: Padding(
              padding: const EdgeInsets.all(10),
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, mainAxisSize: MainAxisSize.min, children: [
                _legend(AppTheme.markerGreen, '2+ available'),
                _legend(AppTheme.markerAmber, '1 available / on call'),
                _legend(AppTheme.markerGrey, 'Closed / none'),
              ]),
            ),
          ),
        ),
      ]);

  Widget _legend(Color c, String t) => Padding(padding: const EdgeInsets.symmetric(vertical: 2), child: Row(mainAxisSize: MainAxisSize.min, children: [Icon(Icons.circle, color: c, size: 14), const SizedBox(width: 6), Text(t, style: const TextStyle(fontSize: 12))]));

  Widget _listView(List<Facility> list) => list.isEmpty
      ? const EmptyView(message: 'No facility offers this service nearby.')
      : ListView.separated(
          padding: const EdgeInsets.all(12),
          itemCount: list.length,
          separatorBuilder: (_, __) => const SizedBox(height: 8),
          itemBuilder: (_, i) {
            final f = list[i];
            return Card(
              child: ListTile(
                leading: CircleAvatar(backgroundColor: AppTheme.markerColor(f.marker), child: const Icon(Icons.local_hospital, color: Colors.white)),
                title: Text(f.name),
                subtitle: Text('${formatDistance(f.distanceKm)} - ${f.isOpen ? S.openNow : S.closedNow} - ${f.availableDoctors} ${S.availableNow}'),
                trailing: IconButton(icon: const Icon(Icons.call, color: AppTheme.teal), onPressed: () => Launcher.call(f.emergencyPhone)),
                onTap: () => _openSheet(f),
              ),
            );
          },
        );
}
