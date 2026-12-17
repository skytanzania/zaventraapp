import 'package:flutter/material.dart';

class ZColors {
  static const brand = Color(0xFFE11D74);
  static const pink = Color(0xFFFF4D94);
  static const violet = Color(0xFF7C3AED);
  static const ink = Color(0xFF1C1330);
  static const muted = Color(0xFF6E6585);
  static const bg = Color(0xFFF8F5FB);
  static const line = Color(0xFFECE5F3);
  static const soft = Color(0xFFF4ECFB);
  static const gold = Color(0xFFF59E0B);
  static const ok = Color(0xFF16A34A);
  static const blue = Color(0xFF1D9BF0);
  static const red = Color(0xFFEF4444);
}

const zGradient = LinearGradient(
  colors: [ZColors.pink, ZColors.brand, ZColors.violet],
  begin: Alignment.topLeft,
  end: Alignment.bottomRight,
);

const zGoldGradient = LinearGradient(colors: [Color(0xFFFBBF24), Color(0xFFF97316)], begin: Alignment.topLeft, end: Alignment.bottomRight);

const zNightGradient = LinearGradient(
  colors: [Color(0xFF2A0F45), Color(0xFF5B1A7A), Color(0xFFB0175E)],
  begin: Alignment.topLeft,
  end: Alignment.bottomRight,
);

ThemeData buildTheme() {
  final scheme = ColorScheme.fromSeed(seedColor: ZColors.brand, primary: ZColors.brand, secondary: ZColors.violet, surface: Colors.white);
  final border = OutlineInputBorder(borderRadius: BorderRadius.circular(16), borderSide: const BorderSide(color: ZColors.line, width: 1.5));
  return ThemeData(
    useMaterial3: true,
    colorScheme: scheme,
    scaffoldBackgroundColor: ZColors.bg,
    appBarTheme: const AppBarTheme(
      backgroundColor: ZColors.bg,
      foregroundColor: ZColors.ink,
      elevation: 0,
      scrolledUnderElevation: 0,
      centerTitle: false,
      titleTextStyle: TextStyle(color: ZColors.ink, fontSize: 20, fontWeight: FontWeight.w800),
    ),
    inputDecorationTheme: InputDecorationTheme(
      filled: true,
      fillColor: Colors.white,
      contentPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 16),
      border: border,
      enabledBorder: border,
      focusedBorder: border.copyWith(borderSide: const BorderSide(color: ZColors.brand, width: 2)),
      labelStyle: const TextStyle(color: ZColors.muted),
    ),
    filledButtonTheme: FilledButtonThemeData(
      style: FilledButton.styleFrom(
        padding: const EdgeInsets.symmetric(horizontal: 20, vertical: 14),
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(14)),
        textStyle: const TextStyle(fontWeight: FontWeight.w700, fontSize: 15),
      ),
    ),
    outlinedButtonTheme: OutlinedButtonThemeData(
      style: OutlinedButton.styleFrom(
        padding: const EdgeInsets.symmetric(horizontal: 20, vertical: 14),
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(14)),
        side: const BorderSide(color: ZColors.line, width: 1.5),
        foregroundColor: ZColors.ink,
        textStyle: const TextStyle(fontWeight: FontWeight.w700, fontSize: 15),
      ),
    ),
    chipTheme: ChipThemeData(
      backgroundColor: Colors.white,
      selectedColor: ZColors.soft,
      side: const BorderSide(color: ZColors.line),
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(30)),
      labelStyle: const TextStyle(fontWeight: FontWeight.w600, color: ZColors.ink),
    ),
    navigationBarTheme: NavigationBarThemeData(
      backgroundColor: Colors.white,
      indicatorColor: ZColors.soft,
      elevation: 0,
      height: 78,
      iconTheme: WidgetStateProperty.resolveWith((states) => IconThemeData(
            size: 31,
            color: states.contains(WidgetState.selected) ? ZColors.brand : ZColors.muted,
          )),
      labelTextStyle: WidgetStateProperty.resolveWith((states) => TextStyle(
            fontSize: 12.5,
            fontWeight: FontWeight.w800,
            color: states.contains(WidgetState.selected) ? ZColors.brand : ZColors.muted,
          )),
    ),
    snackBarTheme: SnackBarThemeData(behavior: SnackBarBehavior.floating, shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(14))),
  );
}
