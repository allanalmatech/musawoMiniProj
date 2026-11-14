import '../core/utils/format.dart';

class ServiceItem {
  const ServiceItem({required this.id, required this.key, required this.name});
  final int id;
  final String key;
  final String name;

  factory ServiceItem.fromJson(Map<String, dynamic> j) => ServiceItem(id: toInt(j['id']), key: '${j['key']}', name: '${j['name']}');
  Map<String, dynamic> toJson() => {'id': id, 'key': key, 'name': name};
}

/// Public facility data for the map. Clinician COUNTS only, never names.
class Facility {
  const Facility({
    required this.id,
    required this.name,
    required this.type,
    required this.lat,
    required this.lng,
    required this.emergencyPhone,
    required this.marker,
    this.address = '',
    this.district = '',
    this.isOpen = false,
    this.is247 = false,
    this.emergencyUnitOpen = true,
    this.availableDoctors = 0,
    this.onCallDoctors = 0,
    this.distanceKm,
    this.bedsAvailable,
    this.ambulanceAvailable = false,
    this.services = const [],
  });

  final int id;
  final String name;
  final String type;
  final String address;
  final String district;
  final double lat;
  final double lng;
  final String emergencyPhone;
  final bool isOpen;
  final bool is247;
  final bool emergencyUnitOpen;
  final int availableDoctors;
  final int onCallDoctors;
  final double? distanceKm;
  final int? bedsAvailable;
  final bool ambulanceAvailable;
  final String marker;
  final List<String> services;

  factory Facility.fromJson(Map<String, dynamic> j) => Facility(
        id: toInt(j['id']),
        name: '${j['name'] ?? ''}',
        type: '${j['type'] ?? ''}',
        address: '${j['address'] ?? ''}',
        district: '${j['district'] ?? ''}',
        lat: toDouble(j['lat']),
        lng: toDouble(j['lng']),
        emergencyPhone: '${j['emergency_phone'] ?? ''}',
        isOpen: toBool(j['is_open']),
        is247: toBool(j['is_24_7']),
        emergencyUnitOpen: j['emergency_unit_open'] == null ? true : toBool(j['emergency_unit_open']),
        availableDoctors: toInt(j['available_doctors']),
        onCallDoctors: toInt(j['on_call_doctors']),
        distanceKm: j['distance_km'] == null ? null : toDouble(j['distance_km']),
        bedsAvailable: j['beds_available'] == null ? null : toInt(j['beds_available']),
        ambulanceAvailable: toBool(j['ambulance_available']),
        marker: '${j['marker'] ?? 'grey'}',
        services: (j['services'] as List? ?? const []).map((s) => s is Map ? '${s['name']}' : '$s').toList(),
      );

  Map<String, dynamic> toJson() => {
        'id': id,
        'name': name,
        'type': type,
        'address': address,
        'district': district,
        'lat': lat,
        'lng': lng,
        'emergency_phone': emergencyPhone,
        'is_open': isOpen,
        'is_24_7': is247,
        'emergency_unit_open': emergencyUnitOpen,
        'available_doctors': availableDoctors,
        'on_call_doctors': onCallDoctors,
        'distance_km': distanceKm,
        'beds_available': bedsAvailable,
        'ambulance_available': ambulanceAvailable,
        'marker': marker,
        'services': services.map((s) => {'name': s}).toList(),
      };
}

class FacilityOption {
  const FacilityOption({required this.id, required this.name, required this.district});
  final int id;
  final String name;
  final String district;
  factory FacilityOption.fromJson(Map<String, dynamic> j) => FacilityOption(id: toInt(j['id']), name: '${j['name']}', district: '${j['district'] ?? ''}');
}
