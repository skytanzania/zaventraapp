import 'package:flutter/material.dart';
import 'package:intl/intl.dart';

import '../core/api.dart';
import '../core/calls.dart';
import '../core/i18n.dart';
import '../core/models.dart';
import '../ui/theme.dart';
import '../ui/widgets.dart';
import '../ui/notif_bell.dart';
import 'chat_screen.dart';

/// Recent voice and video calls, newest first (loads more while scrolling).
class CallHistoryScreen extends StatefulWidget {
  const CallHistoryScreen({super.key});
  @override
  State<CallHistoryScreen> createState() => _CallHistoryScreenState();
}

class _CallHistoryScreenState extends State<CallHistoryScreen> {
  final List<Map<String, dynamic>> _calls = [];
  final _scroll = ScrollController();
  bool _loading = true;
  bool _more = false;
  bool _loadingMore = false;
  String? _error;

  @override
  void initState() {
    super.initState();
    _scroll.addListener(() {
      if (_scroll.position.pixels > _scroll.position.maxScrollExtent - 400) _loadMore();
    });
    _load();
  }

  @override
  void dispose() {
    _scroll.dispose();
    super.dispose();
  }

  Future<void> _load() async {
    try {
      final r = await Api.get('calls');
      if (!mounted) return;
      setState(() {
        _calls
          ..clear()
          ..addAll(asMapList(r['calls']));
        _more = asBool(r['has_more']);
        _loading = false;
        _error = null;
      });
    } on ApiException catch (e) {
      if (mounted) {
        setState(() {
          _error = e.message;
          _loading = false;
        });
      }
    }
  }

  Future<void> _loadMore() async {
    if (!_more || _loadingMore || _calls.isEmpty) return;
    _loadingMore = true;
    try {
      final r = await Api.get('calls', {'before': _calls.last['id']});
      if (!mounted) return;
      setState(() {
        _calls.addAll(asMapList(r['calls']));
        _more = asBool(r['has_more']);
      });
    } catch (_) {}
    _loadingMore = false;
  }

  String _when(String? iso) {
    final t = DateTime.tryParse(iso ?? '')?.toLocal();
    if (t == null) return '';
    final now = DateTime.now();
    if (t.year == now.year && t.month == now.month && t.day == now.day) return DateFormat('HH:mm').format(t);
    final y = now.subtract(const Duration(days: 1));
    if (t.year == y.year && t.month == y.month && t.day == y.day) return '${tr('Yesterday')} ${DateFormat('HH:mm').format(t)}';
    return DateFormat('d MMM, HH:mm').format(t);
  }

  String _dur(int s) => s >= 3600 ? '${s ~/ 3600}h ${s % 3600 ~/ 60}m' : s >= 60 ? '${s ~/ 60}m ${s % 60}s' : '${s}s';

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: Text(tr('Calls')), actions: [NotifBell()]),
      body: _loading
          ? const Loading()
          : _error != null
              ? ErrorRetry(message: _error!, onRetry: () {
                  setState(() => _loading = true);
                  _load();
                })
              : _calls.isEmpty
                  ? EmptyState(
                      icon: Icons.call_rounded,
                      title: tr('No calls yet'),
                      text: tr('Voice and video calls with your matches will show here. Tap 📞 or 🎥 in any chat to call.'),
                    )
                  : RefreshIndicator(
                      onRefresh: _load,
                      child: ListView.separated(
                        controller: _scroll,
                        padding: const EdgeInsets.symmetric(vertical: 8),
                        itemCount: _calls.length,
                        separatorBuilder: (_, __) => Divider(indent: 82, color: ZColors.line),
                        itemBuilder: (_, i) {
                          final c = _calls[i];
                          final u = c['user'] is Map ? Member.from(c['user']) : null;
                          final status = asStr(c['status']) ?? '';
                          final incoming = asStr(c['direction']) == 'incoming';
                          final video = asStr(c['type']) == 'video';
                          final missed = incoming && (status == 'missed' || status == 'cancelled');
                          final dur = asInt(c['duration']) ?? 0;
                          final label = missed
                              ? tr('Missed')
                              : status == 'rejected'
                                  ? (incoming ? tr('Declined') : tr('Not answered'))
                                  : (status == 'missed' || status == 'cancelled')
                                      ? tr('Not answered')
                                      : dur > 0
                                          ? _dur(dur)
                                          : (incoming ? tr('Incoming') : tr('Outgoing'));
                          return ListTile(
                            contentPadding: const EdgeInsets.fromLTRB(16, 4, 8, 4),
                            leading: ZAvatar(url: u?.photo, name: u?.name, seed: u?.id ?? 0, size: 52),
                            title: Text(u?.name ?? tr('Member'), style: TextStyle(fontWeight: FontWeight.w800, color: missed ? ZColors.red : ZColors.ink)),
                            subtitle: Row(children: [
                              Icon(incoming ? Icons.call_received_rounded : Icons.call_made_rounded, size: 16, color: missed ? ZColors.red : ZColors.ok),
                              const SizedBox(width: 4),
                              Icon(video ? Icons.videocam_rounded : Icons.call_rounded, size: 15, color: ZColors.muted),
                              const SizedBox(width: 6),
                              Flexible(child: Text('$label · ${_when(asStr(c['created_at']))}', overflow: TextOverflow.ellipsis, style: TextStyle(color: ZColors.muted))),
                            ]),
                            onTap: u == null ? null : () => push(context, ChatScreen(userId: u.id, preview: u)),
                            trailing: u == null
                                ? null
                                : Row(mainAxisSize: MainAxisSize.min, children: [
                                    IconButton(tooltip: tr('Voice call'), icon: const Icon(Icons.call_rounded, color: ZColors.brand), onPressed: () => Calls.start(context, u, 'voice')),
                                    IconButton(tooltip: tr('Video call'), icon: const Icon(Icons.videocam_rounded, color: ZColors.brand), onPressed: () => Calls.start(context, u, 'video')),
                                  ]),
                          );
                        },
                      ),
                    ),
    );
  }
}
