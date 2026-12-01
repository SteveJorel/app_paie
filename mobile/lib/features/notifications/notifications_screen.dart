import 'package:flutter/material.dart';
import '../../core/api_exception.dart';
import '../../core/date_format.dart';
import '../../core/paged_list.dart';
import '../transactions/transaction_detail_screen.dart';
import 'notification_repository.dart';

class NotificationsScreen extends StatefulWidget {
  const NotificationsScreen({super.key});

  @override
  State<NotificationsScreen> createState() => _NotificationsScreenState();
}

class _NotificationsScreenState extends State<NotificationsScreen> {
  final _repository = NotificationRepository();
  int _version = 0; // change après "tout marquer comme lu" : recharge la liste depuis la page 1

  (IconData, Color) _visual(String type) {
    if (type == 'payment.paid') return (Icons.check_circle, Colors.green);
    if (type == 'payment.failed' || type == 'payment.expired') return (Icons.error, Colors.red);
    if (type == 'payment.refunded' || type.startsWith('refund.')) return (Icons.undo, Colors.blueGrey);
    if (type == 'payment.disputed' || type.startsWith('dispute.')) return (Icons.gavel, Colors.orange);
    if (type == 'payment.requires_action') return (Icons.touch_app, Colors.orange);
    if (type == 'payment.created') return (Icons.hourglass_top, Colors.blueGrey);
    if (type == 'settlement.confirmed') return (Icons.account_balance_wallet, Colors.green);
    return (Icons.notifications, Colors.blueGrey);
  }

  void _open(Map<String, dynamic> row) {
    final id = row['id'];

    if (id is int && row['is_read'] != true) {
      setState(() => row['is_read'] = true);
      _repository.markRead(id).catchError((_) {}); // meilleur effort : la lecture se resynchronise au rechargement
    }

    final payment = row['payment'];
    final paymentId = payment is Map ? payment['id'] : null;

    if (paymentId is int) {
      Navigator.of(context).push(
        MaterialPageRoute(builder: (_) => TransactionDetailScreen(paymentId: paymentId)),
      );
    }
  }

  Future<void> _markAll() async {
    final messenger = ScaffoldMessenger.of(context);

    try {
      await _repository.markAllRead();
      if (mounted) setState(() => _version++);
    } on ApiException catch (e) {
      messenger.showSnackBar(SnackBar(content: Text(e.message)));
    } catch (_) {
      messenger.showSnackBar(const SnackBar(content: Text('Connexion impossible. Vérifiez votre réseau.')));
    }
  }

  Widget _item(BuildContext context, Map<String, dynamic> row) {
    final unread = row['is_read'] != true;
    final (icon, color) = _visual('${row['type']}');
    final payment = row['payment'];
    final reference = payment is Map ? payment['reference'] : null;

    return ListTile(
      leading: Icon(icon, color: color),
      title: Text(
        '${row['title'] ?? 'Notification'}',
        style: TextStyle(fontWeight: unread ? FontWeight.bold : FontWeight.normal),
      ),
      subtitle: Text([
        '${row['message'] ?? ''}',
        if (reference != null) 'Réf. $reference',
        formatDateTime(row['created_at']),
      ].join('\n')),
      isThreeLine: true,
      trailing: unread ? const Icon(Icons.circle, size: 10, color: Colors.blue) : null,
      onTap: () => _open(row),
    );
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: const Text('Notifications'),
        actions: [
          IconButton(
            tooltip: 'Tout marquer comme lu',
            icon: const Icon(Icons.done_all),
            onPressed: _markAll,
          ),
        ],
      ),
      body: PagedList(
        key: ValueKey(_version),
        loader: _repository.page,
        itemBuilder: _item,
        emptyMessage: 'Aucune notification pour le moment.',
      ),
    );
  }
}