import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../core/api/musawo_api.dart';
import '../../models/availability.dart';

final availabilityProvider = FutureProvider.autoDispose<Availability>((ref) => ref.read(apiProvider).availability());
final doctorCasesProvider = FutureProvider.autoDispose<DoctorCases>((ref) => ref.read(apiProvider).doctorCases());
