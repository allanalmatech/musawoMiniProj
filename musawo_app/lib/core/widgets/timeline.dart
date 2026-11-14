import 'package:flutter/material.dart';

import '../../models/emergency_case.dart';
import '../theme/app_theme.dart';
import '../utils/format.dart';

class CaseTimeline extends StatelessWidget {
  const CaseTimeline(this.entries, {super.key});
  final List<TimelineEntry> entries;

  @override
  Widget build(BuildContext context) {
    final visible = entries.where((e) => e.event != 'note' && e.event != 'declined').toList();
    return Column(
      children: [
        for (var i = 0; i < visible.length; i++)
          IntrinsicHeight(
            child: Row(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
              SizedBox(
                width: 28,
                child: Column(children: [
                  Container(width: 14, height: 14, margin: const EdgeInsets.only(top: 4), decoration: BoxDecoration(color: i == visible.length - 1 ? AppTheme.teal : AppTheme.low, shape: BoxShape.circle)),
                  if (i < visible.length - 1) Expanded(child: Container(width: 2, color: const Color(0xFFCFE0DD))),
                ]),
              ),
              Expanded(
                child: Padding(
                  padding: const EdgeInsets.only(bottom: 14),
                  child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                    Text(visible[i].label, style: TextStyle(fontWeight: i == visible.length - 1 ? FontWeight.bold : FontWeight.normal)),
                    Text(formatTime(visible[i].createdAt), style: Theme.of(context).textTheme.bodySmall),
                  ]),
                ),
              ),
            ]),
          ),
      ],
    );
  }
}
