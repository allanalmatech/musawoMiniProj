import '../core/utils/format.dart';

/// data = { items: [...], pagination: { page, per_page, total, total_pages } }
class Paginated<T> {
  const Paginated({required this.items, required this.page, required this.total, required this.totalPages});
  final List<T> items;
  final int page;
  final int total;
  final int totalPages;

  bool get hasMore => page < totalPages;

  factory Paginated.fromJson(Map<String, dynamic> j, T Function(Map<String, dynamic>) fromItem) {
    final p = j['pagination'] is Map ? Map<String, dynamic>.from(j['pagination'] as Map) : const <String, dynamic>{};
    return Paginated(
      items: (j['items'] as List? ?? const []).map((e) => fromItem(Map<String, dynamic>.from(e as Map))).toList(),
      page: toInt(p['page'], 1),
      total: toInt(p['total']),
      totalPages: toInt(p['total_pages'], 1),
    );
  }
}
