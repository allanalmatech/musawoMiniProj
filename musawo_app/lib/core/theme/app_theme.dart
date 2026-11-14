import 'package:flutter/material.dart';

/// Medical green / teal theme with large touch targets and high-contrast emergency colours.
class AppTheme {
  AppTheme._();

  static const teal = Color(0xFF0F766E);
  static const tealDark = Color(0xFF115E59);
  static const emergency = Color(0xFFC62828);
  static const critical = Color(0xFFDC2626);
  static const urgent = Color(0xFFF59E0B);
  static const moderate = Color(0xFF0EA5E9);
  static const low = Color(0xFF64748B);
  static const markerGreen = Color(0xFF16A34A);
  static const markerAmber = Color(0xFFF59E0B);
  static const markerGrey = Color(0xFF94A3B8);

  static ThemeData light() {
    final scheme = ColorScheme.fromSeed(seedColor: teal, primary: teal, error: emergency);
    return ThemeData(
      useMaterial3: true,
      colorScheme: scheme,
      scaffoldBackgroundColor: const Color(0xFFF4F8F7),
      appBarTheme: const AppBarTheme(backgroundColor: teal, foregroundColor: Colors.white, centerTitle: false),
      filledButtonTheme: FilledButtonThemeData(
        style: FilledButton.styleFrom(minimumSize: const Size(64, 52), textStyle: const TextStyle(fontSize: 16, fontWeight: FontWeight.w600)),
      ),
      outlinedButtonTheme: OutlinedButtonThemeData(
        style: OutlinedButton.styleFrom(minimumSize: const Size(64, 52), textStyle: const TextStyle(fontSize: 16, fontWeight: FontWeight.w600)),
      ),
      inputDecorationTheme: const InputDecorationTheme(border: OutlineInputBorder(), filled: true, fillColor: Colors.white),
      cardTheme: const CardTheme(elevation: 0, margin: EdgeInsets.zero, shape: RoundedRectangleBorder(borderRadius: BorderRadius.all(Radius.circular(14)), side: BorderSide(color: Color(0xFFDFE9E7)))),
      listTileTheme: const ListTileThemeData(minVerticalPadding: 12),
    );
  }

  static Color severityColor(String? severity) {
    switch (severity) {
      case 'critical':
        return critical;
      case 'urgent':
        return urgent;
      case 'moderate':
        return moderate;
      default:
        return low;
    }
  }

  static Color markerColor(String? marker) {
    switch (marker) {
      case 'green':
        return markerGreen;
      case 'amber':
        return markerAmber;
      default:
        return markerGrey;
    }
  }

  static Color availabilityColor(String? status) {
    switch (status) {
      case 'available':
        return markerGreen;
      case 'on_call':
        return moderate;
      case 'busy':
        return urgent;
      case 'unknown':
        return Colors.black87;
      default:
        return low;
    }
  }
}
