import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

/// App colours. Brand colours are fixed; neutral colours (text, backgrounds, lines, cards)
/// follow the light or dark appearance chosen in Settings.
class ZColors {
  /// Set by the app before building, from the chosen appearance (System / Light / Dark).
  static bool dark = false;

  static const brand = Color(0xFFE11D74);
  static const pink = Color(0xFFFF4D94);
  static const violet = Color(0xFF7C3AED);
  static const gold = Color(0xFFF59E0B);
  static const ok = Color(0xFF16A34A);
  static const blue = Color(0xFF1D9BF0);
  static const red = Color(0xFFEF4444);

  static Color get ink => dark ? const Color(0xFFF2F3F7) : const Color(0xFF111827);
  static Color get muted => dark ? const Color(0xFF9CA3B4) : const Color(0xFF6B7280);
  static Color get bg => dark ? const Color(0xFF0D0E13) : const Color(0xFFF6F7FB);
  static Color get card => dark ? const Color(0xFF181A22) : Colors.white;
  static Color get line => dark ? const Color(0xFF2A2D39) : const Color(0xFFE7E9F0);
  static Color get soft => dark ? const Color(0xFF3B1630) : const Color(0xFFFDECF4);
  static Color get skeleton => dark ? const Color(0xFF22252F) : const Color(0xFFECEEF3);
  static Color get navIdle => dark ? const Color(0xFF7D8394) : const Color(0xFF8A90A0);
  static Color get amberText => dark ? const Color(0xFFFCD34D) : const Color(0xFF92400E);
  static Color get greenText => dark ? const Color(0xFF86EFAC) : const Color(0xFF166534);
  static Color get pillText => dark ? const Color(0xFFE9D5FF) : const Color(0xFF5B2A86);

  /// A light tint in light mode; a deep, readable version of the same hue in dark mode.
  static Color tint(Color light) => dark ? Color.alphaBlend(light.withValues(alpha: .16), const Color(0xFF181A22)) : light;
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

/// Soft shadow used on cards across the app (lighter in dark mode).
List<BoxShadow> zShadow([double a = .07]) =>
    [BoxShadow(color: (ZColors.dark ? Colors.black : const Color(0xFF111827)).withValues(alpha: ZColors.dark ? a * 2.2 : a), blurRadius: 18, offset: const Offset(0, 6))];

SystemUiOverlayStyle zOverlay(bool dark) => SystemUiOverlayStyle(
      statusBarColor: Colors.transparent,
      statusBarIconBrightness: dark ? Brightness.light : Brightness.dark,
      statusBarBrightness: dark ? Brightness.dark : Brightness.light,
      systemNavigationBarColor: dark ? const Color(0xFF181A22) : Colors.white,
      systemNavigationBarIconBrightness: dark ? Brightness.light : Brightness.dark,
    );

ThemeData buildTheme({bool dark = false}) {
  ZColors.dark = dark;
  final scheme = ColorScheme.fromSeed(
    seedColor: ZColors.brand,
    brightness: dark ? Brightness.dark : Brightness.light,
    primary: ZColors.brand,
    secondary: ZColors.violet,
    surface: ZColors.card,
    onSurface: ZColors.ink,
  );
  final border = OutlineInputBorder(borderRadius: BorderRadius.circular(14), borderSide: BorderSide(color: ZColors.line, width: 1.2));
  final base = ThemeData(useMaterial3: true, colorScheme: scheme, brightness: dark ? Brightness.dark : Brightness.light);
  return base.copyWith(
    scaffoldBackgroundColor: ZColors.bg,
    canvasColor: ZColors.bg,
    cardColor: ZColors.card,
    textTheme: base.textTheme.apply(bodyColor: ZColors.ink, displayColor: ZColors.ink),
    iconTheme: IconThemeData(color: ZColors.ink),
    appBarTheme: AppBarTheme(
      backgroundColor: ZColors.bg,
      foregroundColor: ZColors.ink,
      elevation: 0,
      scrolledUnderElevation: 0,
      centerTitle: false,
      systemOverlayStyle: zOverlay(dark),
      titleTextStyle: TextStyle(color: ZColors.ink, fontSize: 20, fontWeight: FontWeight.w800, letterSpacing: -.2),
    ),
    dividerTheme: DividerThemeData(color: ZColors.line, thickness: 1, space: 1),
    listTileTheme: ListTileThemeData(iconColor: ZColors.ink, textColor: ZColors.ink),
    inputDecorationTheme: InputDecorationTheme(
      filled: true,
      fillColor: ZColors.card,
      contentPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 15),
      border: border,
      enabledBorder: border,
      focusedBorder: border.copyWith(borderSide: const BorderSide(color: ZColors.brand, width: 1.8)),
      labelStyle: TextStyle(color: ZColors.muted),
      hintStyle: TextStyle(color: ZColors.muted.withValues(alpha: .8)),
      prefixIconColor: ZColors.muted,
      suffixIconColor: ZColors.muted,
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
        side: BorderSide(color: ZColors.line, width: 1.2),
        foregroundColor: ZColors.ink,
        textStyle: const TextStyle(fontWeight: FontWeight.w700, fontSize: 15),
      ),
    ),
    chipTheme: ChipThemeData(
      backgroundColor: ZColors.card,
      selectedColor: dark ? ZColors.brand : const Color(0xFF111827),
      checkmarkColor: Colors.white,
      secondarySelectedColor: dark ? ZColors.brand : const Color(0xFF111827),
      side: BorderSide(color: ZColors.line),
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(30)),
      labelStyle: TextStyle(
        fontWeight: FontWeight.w600,
        fontSize: 13.5,
        color: WidgetStateColor.resolveWith((states) => states.contains(WidgetState.selected) ? Colors.white : ZColors.ink),
      ),
      padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 2),
    ),
    navigationBarTheme: NavigationBarThemeData(
      backgroundColor: ZColors.card,
      surfaceTintColor: Colors.transparent,
      indicatorColor: ZColors.soft,
      elevation: 0,
      height: 74,
      labelBehavior: NavigationDestinationLabelBehavior.alwaysShow,
      iconTheme: WidgetStateProperty.resolveWith((states) => IconThemeData(
            size: 30,
            color: states.contains(WidgetState.selected) ? ZColors.brand : ZColors.navIdle,
          )),
      labelTextStyle: WidgetStateProperty.resolveWith((states) => TextStyle(
            fontSize: 12,
            fontWeight: FontWeight.w700,
            color: states.contains(WidgetState.selected) ? ZColors.brand : ZColors.navIdle,
          )),
    ),
    bottomSheetTheme: BottomSheetThemeData(backgroundColor: ZColors.card, surfaceTintColor: Colors.transparent, modalBackgroundColor: ZColors.card),
    dialogTheme: DialogThemeData(backgroundColor: ZColors.card, surfaceTintColor: Colors.transparent, shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(24))),
    popupMenuTheme: PopupMenuThemeData(color: ZColors.card, surfaceTintColor: Colors.transparent),
    snackBarTheme: SnackBarThemeData(behavior: SnackBarBehavior.floating, shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(14))),
    progressIndicatorTheme: const ProgressIndicatorThemeData(color: ZColors.brand),
    switchTheme: SwitchThemeData(
      thumbColor: WidgetStateProperty.resolveWith((s) => s.contains(WidgetState.selected) ? Colors.white : null),
      trackColor: WidgetStateProperty.resolveWith((s) => s.contains(WidgetState.selected) ? ZColors.brand : null),
    ),
  );
}
