import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:in_app_purchase/in_app_purchase.dart';

import 'api.dart';
import 'models.dart';

/// Google Play Billing for ZAVENTRA Premium subscriptions.
/// Every purchase is verified on our server (api.php?r=premium/google) before Premium is granted,
/// and only then completed (acknowledged) with Google Play.
class Billing extends ChangeNotifier {
  Billing._();
  static final Billing instance = Billing._();

  final InAppPurchase _iap = InAppPurchase.instance;
  StreamSubscription<List<PurchaseDetails>>? _sub;
  bool available = false;
  bool loadingProducts = false;
  bool busy = false;
  Map<String, ProductDetails> products = {};
  List<String> notFound = [];

  /// Shown to the user by whichever screen is open.
  void Function(String message, bool success)? onResult;

  /// Called after the server confirmed a purchase, so the app can refresh the profile.
  Future<void> Function()? onPremiumChanged;

  Future<void> init() async {
    if (_sub != null) return;
    try {
      _sub = _iap.purchaseStream.listen(_onPurchases, onError: (Object e) {
        busy = false;
        _emit('The purchase could not be completed. Please try again.', false);
      });
      available = await _iap.isAvailable();
    } catch (_) {
      available = false;
    }
    notifyListeners();
  }

  Future<void> loadProducts(Set<String> ids) async {
    if (!available || ids.isEmpty) return;
    loadingProducts = true;
    notifyListeners();
    try {
      final r = await _iap.queryProductDetails(ids);
      final map = <String, ProductDetails>{};
      for (final p in r.productDetails) {
        map.putIfAbsent(p.id, () => p);
      }
      products = map;
      notFound = r.notFoundIDs;
    } catch (_) {}
    loadingProducts = false;
    notifyListeners();
  }

  Future<void> buy(String productId) async {
    final pd = products[productId];
    if (pd == null) {
      _emit('This plan is not available on Google Play yet. Please try again later.', false);
      return;
    }
    busy = true;
    notifyListeners();
    try {
      final started = await _iap.buyNonConsumable(purchaseParam: PurchaseParam(productDetails: pd));
      if (!started) {
        busy = false;
        notifyListeners();
      }
    } catch (e) {
      busy = false;
      notifyListeners();
      _emit('Could not open Google Play checkout. Please try again.', false);
    }
  }

  /// Re-sync active subscriptions (renewals, reinstalls, new phone).
  Future<void> restore() async {
    if (!available || Api.token == null) return;
    try {
      await _iap.restorePurchases();
    } catch (_) {}
  }

  Future<void> _onPurchases(List<PurchaseDetails> list) async {
    for (final p in list) {
      final st = p.status;
      if (st == PurchaseStatus.pending) {
        _emit('Payment pending — Premium will switch on as soon as Google Play confirms it.', true);
      } else if (st == PurchaseStatus.error) {
        busy = false;
        _emit(p.error?.message ?? 'Payment failed. You have not been charged.', false);
        if (p.pendingCompletePurchase) await _iap.completePurchase(p);
      } else if (st == PurchaseStatus.purchased || st == PurchaseStatus.restored) {
        await _deliver(p, restored: st == PurchaseStatus.restored);
      } else {
        // canceled or any future status
        busy = false;
        notifyListeners();
        if (p.pendingCompletePurchase) await _iap.completePurchase(p);
      }
    }
  }

  Future<void> _deliver(PurchaseDetails p, {required bool restored}) async {
    if (Api.token == null) {
      busy = false;
      notifyListeners();
      return; // restored again after the member logs in
    }
    try {
      final r = await Api.post('premium/google', {
        'product_id': p.productID,
        'purchase_token': p.verificationData.serverVerificationData,
        'order_id': p.purchaseID ?? '',
      });
      if (p.pendingCompletePurchase) await _iap.completePurchase(p);
      busy = false;
      if (!restored) _emit(asStr(r['message']) ?? 'Premium activated! 👑', true);
      final cb = onPremiumChanged;
      if (cb != null) await cb();
    } on ApiException catch (e) {
      busy = false;
      // Not completed: Google refunds automatically if a purchase is never confirmed.
      if (!restored) _emit(e.message, false);
    }
    notifyListeners();
  }

  void _emit(String msg, bool success) {
    final cb = onResult;
    if (cb != null) cb(msg, success);
    notifyListeners();
  }

  @override
  void dispose() {
    _sub?.cancel();
    super.dispose();
  }
}
