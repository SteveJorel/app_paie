import '../../core/api_client.dart';
import '../../core/paged_list.dart';

class NotificationRepository {
  final ApiClient _client;

  NotificationRepository({ApiClient? client}) : _client = client ?? ApiClient();

  Future<PagedResult> page(int page) async {
    return PagedResult.fromJson(await _client.get('/me/notifications?page=$page&per_page=20'));
  }

  Future<int> unreadCount() async {
    final response = await _client.get('/me/notifications?unread=1&per_page=1');
    return (response is Map ? (response['unread_count'] as num?)?.toInt() : null) ?? 0;
  }

  Future<void> markRead(int id) async {
    await _client.post('/me/notifications/$id/read', {});
  }

  Future<void> markAllRead() async {
    await _client.post('/me/notifications/read-all', {});
  }
}