import 'package:flutter/material.dart';

class ZColors {
  static const brand = Color(0xFFE11D74);
  static const pink = Color(0xFFFF4D94);
  static const violet = Color(0xFF7C3AED);
  static const ink = Color(0xFF111827);
  static const muted = Color(0xFF6B7280);
  static const bg = Color(0xFFF6F7FB);
  static const line = Color(0xFFE7E9F0);
  static const soft = Color(0xFFFDECF4);
  static const gold = Color(0xFFF59E0B);
  static const ok = Color(0xFF16A34A);
  static const blue = Color(0xFF1D9BF0);
  static const red = Color(0xFFEF4444);
  static const skeleton = Color(0xFFECEEF3);
}

const zGradient = LinearGradient(
  colors: [ZColors.pink, ZColors.brand, ZColors.violet],
  begin: Alignment.topLeft,
  end: Alignment.bottomRight,
);

const zGoldGradient = LinearGradient(colors: [Color(0xFFFBBF24), Color(0xFFF97316)], begin: Alignment.topLeft, end: Alignment.bottomRight);

const zNightGradient = LinearGradient(
  colors: [Color(0xFF1E1033), Color(0xFF4C1D6B), Color(0xFFA3165A)],
  begin: Alignment.topLeft,
  end: Alignment.bottomRight,
);

/// Soft shadow used on cards across the app.
List<BoxShadow> zShadow([double a = .07]) => [BoxShadow(color: const Color(0xFF111827).withValues(alpha: a), blurRadius: 18, offset: const Offset(0, 6))];

ThemeData buildTheme() {
  final scheme = ColorScheme.fromSeed(seedColor: ZColors.brand, primary: ZColors.brand, secondary: ZColors.violet, surface: Colors.white);
  final border = OutlineInputBorder(borderRadius: BorderRadius.circular(14), borderSide: const BorderSide(color: ZColors.line, width: 1.2));
  final base = ThemeData(useMaterial3: true, colorScheme: scheme);
  return base.copyWith(
    scaffoldBackgroundColor: ZColors.bg,
    textTheme: base.textTheme.apply(bodyColor: ZColors.ink, displayColor: ZColors.ink),
    appBarTheme: const AppBarTheme(
      backgroundColor: ZColors.bg,
      foregroundColor: ZColors.ink,
      elevation: 0,
      scrolledUnderElevation: 0,
      centerTitle: false,
      titleTextStyle: TextStyle(color: ZColors.ink, fontSize: 20, fontWeight: FontWeight.w800, letterSpacing: -.2),
    ),
    dividerTheme: const DividerThemeData(color: ZColors.line, thickness: 1, space: 1),
    inputDecorationTheme: InputDecorationTheme(
      filled: true,
      fillColor: Colors.white,
      contentPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 15),
      border: border,
      enabledBorder: border,
      focusedBorder: border.copyWith(borderSide: const BorderSide(color: ZColors.brand, width: 1.8)),
      labelStyle: const TextStyle(color: ZColors.muted),
      hintStyle: const TextStyle(color: Color(0xFF9CA3AF)),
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
        side: const BorderSide(color: ZColors.line, width: 1.2),
        foregroundColor: ZColors.ink,
        textStyle: const TextStyle(fontWeight: FontWeight.w700, fontSize: 15),
      ),
    ),
    chipTheme: ChipThemeData(
      backgroundColor: Colors.white,
      selectedColor: ZColors.ink,
      checkmarkColor: Colors.white,
      secondarySelectedColor: ZColors.ink,
      side: const BorderSide(color: ZColors.line),
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(30)),
      labelStyle: TextStyle(
        fontWeight: FontWeight.w600,
        fontSize: 13.5,
        color: WidgetStateColor.resolveWith((states) => states.contains(WidgetState.selected) ? Colors.white : ZColors.ink),
      ),
      padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 2),
    ),
    navigationBarTheme: NavigationBarThemeData(
      backgroundColor: Colors.white,
      surfaceTintColor: Colors.transparent,
      indicatorColor: ZColors.soft,
      elevation: 0,
      height: 74,
      labelBehavior: NavigationDestinationLabelBehavior.alwaysShow,
      iconTheme: WidgetStateProperty.resolveWith((states) => IconThemeData(
            size: 30,
            color: states.contains(WidgetState.selected) ? ZColors.brand : const Color(0xFF8A90A0),
          )),
      labelTextStyle: WidgetStateProperty.resolveWith((states) => TextStyle(
            fontSize: 12,
            fontWeight: FontWeight.w700,
            color: states.contains(WidgetState.selected) ? ZColors.brand : const Color(0xFF8A90A0),
          )),
    ),
    bottomSheetTheme: const BottomSheetThemeData(backgroundColor: Colors.white, surfaceTintColor: Colors.transparent),
    dialogTheme: DialogThemeData(backgroundColor: Colors.white, surfaceTintColor: Colors.transparent, shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(24))),
    snackBarTheme: SnackBarThemeData(behavior: SnackBarBehavior.floating, shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(14))),
    progressIndicatorTheme: const ProgressIndicatorThemeData(color: ZColors.brand),
  );
}
