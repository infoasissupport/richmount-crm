import 'package:flutter/material.dart';
import 'package:printing/printing.dart';

import '../core/api_client.dart';
import '../core/app_theme.dart';

class StatusPill extends StatelessWidget {
  const StatusPill({
    super.key,
    required this.label,
    required this.tone,
    this.compact = false,
  });

  final String label;
  final String tone;
  final bool compact;

  static String toneForStatus(String? status) {
    switch ((status ?? '').toLowerCase()) {
      case 'won':
      case 'awarded':
      case 'approved':
      case 'completed':
      case 'paid':
      case 'cash received':
        return 'green';
      case 'pending':
      case 'popending':
      case 'po pending':
      case 'onhold':
      case 'on hold':
      case 'draft':
      case 'revision':
        return 'amber';
      case 'pending approval':
        return 'purple';
      case 'rejected':
      case 'revision req.':
      case 'revision required':
      case 'lost':
      case 'cancelled':
      case 'overdue':
        return 'red';
      case 'closed':
      case 'void':
        return 'gray';
      case 'opened':
      case 'inprogress':
      case 'in progress':
      case 'open':
      case 'invoiced':
        return 'blue';
      case 'quoted':
      case 'sent':
      case 'receiver_approved':
        return 'purple';
      default:
        return 'crimson';
    }
  }

  @override
  Widget build(BuildContext context) {
    final (Color bg, Color fg) = switch (tone) {
      'green' => (RmColors.greenSoft, RmColors.green),
      'blue' => (RmColors.blueSoft, RmColors.blue),
      'amber' => (RmColors.amberSoft, RmColors.amber),
      'purple' => (RmColors.purpleSoft, RmColors.purple),
      'red' => (RmColors.redSoft, RmColors.red),
      'primary' || 'crimson' => (RmColors.crimsonSoft, RmColors.crimson),
      _ => (const Color(0xFFEEF2F7), RmColors.textMuted),
    };

    return Container(
      padding: EdgeInsets.symmetric(
        horizontal: compact ? 8 : 10,
        vertical: compact ? 3 : 4,
      ),
      decoration: BoxDecoration(
        color: bg,
        borderRadius: BorderRadius.circular(999),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Container(
            width: 6,
            height: 6,
            decoration: BoxDecoration(color: fg, shape: BoxShape.circle),
          ),
          const SizedBox(width: 5),
          Text(
            label,
            style: TextStyle(
              color: fg,
              fontSize: compact ? 11 : 12,
              fontWeight: FontWeight.w600,
            ),
          ),
        ],
      ),
    );
  }
}

class RmKpiCard extends StatelessWidget {
  const RmKpiCard({
    super.key,
    required this.value,
    required this.label,
    required this.subtitle,
    required this.icon,
    required this.accentColor,
    required this.iconBgColor,
    this.onTap,
    this.fullWidth = false,
  });

  final String value;
  final String label;
  final String subtitle;
  final IconData icon;
  final Color accentColor;
  final Color iconBgColor;
  final VoidCallback? onTap;
  final bool fullWidth;

  @override
  Widget build(BuildContext context) {
    return Material(
      color: Colors.white,
      borderRadius: BorderRadius.circular(12),
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(12),
        child: Container(
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(12),
            border: Border.all(color: RmColors.border),
            boxShadow: const [
              BoxShadow(
                color: Color(0x0A10193B),
                blurRadius: 12,
                offset: Offset(0, 4),
              ),
            ],
          ),
          clipBehavior: Clip.antiAlias,
          child: Stack(
            children: [
              Positioned(
                right: -22,
                bottom: -24,
                child: Container(
                  width: fullWidth ? 130 : 96,
                  height: fullWidth ? 130 : 96,
                  decoration: BoxDecoration(
                    shape: BoxShape.circle,
                    color: accentColor.withValues(alpha: 0.08),
                  ),
                ),
              ),
              Padding(
                padding: EdgeInsets.all(fullWidth ? 14 : 12),
                child: fullWidth
                    ? Row(
                        children: [
                          Container(
                            width: 44,
                            height: 44,
                            decoration: BoxDecoration(
                              color: iconBgColor,
                              borderRadius: BorderRadius.circular(12),
                            ),
                            child: Icon(icon, color: accentColor, size: 22),
                          ),
                          const SizedBox(width: 14),
                          Expanded(
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                FittedBox(
                                  fit: BoxFit.scaleDown,
                                  alignment: Alignment.centerLeft,
                                  child: Text(
                                    value,
                                    style: TextStyle(
                                      color: accentColor,
                                      fontSize: 20,
                                      fontWeight: FontWeight.w800,
                                    ),
                                  ),
                                ),
                                const SizedBox(height: 2),
                                Text(
                                  label,
                                  style: const TextStyle(
                                    color: RmColors.text,
                                    fontSize: 13,
                                    fontWeight: FontWeight.w700,
                                  ),
                                ),
                                Text(
                                  subtitle,
                                  style: const TextStyle(
                                    color: RmColors.textMuted,
                                    fontSize: 11,
                                  ),
                                  maxLines: 1,
                                  overflow: TextOverflow.ellipsis,
                                ),
                              ],
                            ),
                          ),
                          Container(
                            width: 30,
                            height: 30,
                            decoration: BoxDecoration(
                              shape: BoxShape.circle,
                              border: Border.all(color: RmColors.border),
                              color: Colors.white,
                            ),
                            child: const Icon(
                              Icons.chevron_right,
                              size: 18,
                              color: RmColors.text,
                            ),
                          ),
                        ],
                      )
                    : Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Row(
                            children: [
                              Container(
                                width: 34,
                                height: 34,
                                decoration: BoxDecoration(
                                  color: iconBgColor,
                                  borderRadius: BorderRadius.circular(10),
                                ),
                                child: Icon(icon, color: accentColor, size: 18),
                              ),
                              const SizedBox(width: 8),
                              Expanded(
                                child: FittedBox(
                                  fit: BoxFit.scaleDown,
                                  alignment: Alignment.centerLeft,
                                  child: Text(
                                    value,
                                    style: TextStyle(
                                      color: accentColor,
                                      fontSize: 16.5,
                                      fontWeight: FontWeight.w800,
                                    ),
                                  ),
                                ),
                              ),
                              const SizedBox(width: 4),
                              Container(
                                width: 24,
                                height: 24,
                                decoration: BoxDecoration(
                                  shape: BoxShape.circle,
                                  border: Border.all(color: RmColors.border),
                                  color: Colors.white,
                                ),
                                child: const Icon(
                                  Icons.chevron_right,
                                  size: 14,
                                  color: RmColors.text,
                                ),
                              ),
                            ],
                          ),
                          const SizedBox(height: 12),
                          Text(
                            label,
                            style: const TextStyle(
                              color: RmColors.text,
                              fontSize: 13,
                              fontWeight: FontWeight.w700,
                            ),
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                          ),
                          const SizedBox(height: 2),
                          Text(
                            subtitle,
                            style: const TextStyle(
                              color: RmColors.textMuted,
                              fontSize: 11,
                            ),
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                          ),
                        ],
                      ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class AvatarBadge extends StatelessWidget {
  const AvatarBadge({
    super.key,
    required this.name,
    this.size = 38,
    this.background = const Color(0xFFE7EFFD),
    this.foreground = RmColors.blue,
  });

  final String name;
  final double size;
  final Color background;
  final Color foreground;

  String get _initials {
    final parts = name.trim().split(RegExp(r'\s+')).where((p) => p.isNotEmpty).toList();
    if (parts.isEmpty) return '?';
    if (parts.length == 1) return parts.first[0].toUpperCase();
    return (parts.first[0] + parts.last[0]).toUpperCase();
  }

  @override
  Widget build(BuildContext context) {
    return Container(
      width: size,
      height: size,
      decoration: BoxDecoration(color: background, shape: BoxShape.circle),
      alignment: Alignment.center,
      child: Text(
        _initials,
        style: TextStyle(
          color: foreground,
          fontWeight: FontWeight.w700,
          fontSize: size * 0.36,
        ),
      ),
    );
  }
}

class SectionHeader extends StatelessWidget {
  const SectionHeader({
    super.key,
    required this.title,
    this.trailing,
  });

  final String title;
  final Widget? trailing;

  @override
  Widget build(BuildContext context) {
    return Row(
      children: [
        Container(
          width: 4,
          height: 20,
          decoration: BoxDecoration(
            color: RmColors.crimson,
            borderRadius: BorderRadius.circular(4),
          ),
        ),
        const SizedBox(width: 8),
        Expanded(
          child: Text(
            title,
            style: const TextStyle(
              color: RmColors.text,
              fontSize: 18,
              fontWeight: FontWeight.w800,
            ),
          ),
        ),
        ?trailing,
      ],
    );
  }
}

class EmptyStateCard extends StatelessWidget {
  const EmptyStateCard({
    super.key,
    required this.icon,
    required this.title,
    this.subtitle,
  });

  final IconData icon;
  final String title;
  final String? subtitle;

  @override
  Widget build(BuildContext context) {
    return Container(
      width: double.infinity,
      padding: const EdgeInsets.symmetric(horizontal: 20, vertical: 28),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(16),
        border: Border.all(color: RmColors.border),
      ),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          Icon(icon, size: 36, color: RmColors.textMuted.withValues(alpha: 0.6)),
          const SizedBox(height: 10),
          Text(
            title,
            style: const TextStyle(
              color: RmColors.text,
              fontWeight: FontWeight.w700,
              fontSize: 15,
            ),
            textAlign: TextAlign.center,
          ),
          if (subtitle != null && subtitle!.isNotEmpty) ...[
            const SizedBox(height: 4),
            Text(
              subtitle!,
              style: const TextStyle(color: RmColors.textMuted, fontSize: 12),
              textAlign: TextAlign.center,
            ),
          ],
        ],
      ),
    );
  }
}

class PdfViewerScreen extends StatelessWidget {
  const PdfViewerScreen({
    super.key,
    required this.title,
    required this.apiPath,
    this.query,
    this.postBody,
  });

  final String title;
  final String apiPath;
  final Map<String, dynamic>? query;
  final Map<String, dynamic>? postBody;

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: Text(title)),
      body: PdfPreview(
        canChangeOrientation: false,
        canChangePageFormat: false,
        canDebug: false,
        pdfFileName: '${title.replaceAll(RegExp(r'[^A-Za-z0-9_-]'), '_')}.pdf',
        build: (_) => postBody != null
            ? ApiClient.instance.postBytes(apiPath, body: postBody, query: query)
            : ApiClient.instance.getBytes(apiPath, query: query),
      ),
    );
  }
}

void showAppSnack(BuildContext context, String message, {bool isError = false}) {
  if (!context.mounted) return;
  ScaffoldMessenger.of(context).showSnackBar(
    SnackBar(
      content: Text(message),
      backgroundColor: isError ? RmColors.crimson : RmColors.navy,
      behavior: SnackBarBehavior.floating,
    ),
  );
}

/// Square icon-only row action button matching the web `.act` buttons (`34x34`, rounded square).
class RmActionIconButton extends StatelessWidget {
  const RmActionIconButton({
    super.key,
    required this.icon,
    required this.backgroundColor,
    required this.tooltip,
    required this.onTap,
    this.foregroundColor = Colors.white,
    this.size = 34,
  });

  const RmActionIconButton.view({
    super.key,
    required this.onTap,
    this.tooltip = 'View details',
  })  : icon = Icons.visibility_outlined,
        backgroundColor = const Color(0xFF3A3A86),
        foregroundColor = Colors.white,
        size = 34;

  const RmActionIconButton.edit({
    super.key,
    required this.onTap,
    this.tooltip = 'Edit',
  })  : icon = Icons.edit_outlined,
        backgroundColor = const Color(0xFFB8355A),
        foregroundColor = Colors.white,
        size = 34;

  const RmActionIconButton.quote({
    super.key,
    required this.onTap,
    bool isDraft = false,
    String? tooltip,
  })  : icon = isDraft ? Icons.edit_note_outlined : Icons.post_add_outlined,
        backgroundColor = const Color(0xFFB8355A),
        foregroundColor = Colors.white,
        tooltip = tooltip ?? (isDraft ? 'Open Draft Quotation' : 'Create Quotation'),
        size = 34;

  final IconData icon;
  final Color backgroundColor;
  final Color foregroundColor;
  final String tooltip;
  final VoidCallback onTap;
  final double size;

  @override
  Widget build(BuildContext context) {
    return Tooltip(
      message: tooltip,
      child: Material(
        color: backgroundColor,
        borderRadius: BorderRadius.circular(9),
        child: InkWell(
          onTap: onTap,
          borderRadius: BorderRadius.circular(9),
          child: SizedBox(
            width: size,
            height: size,
            child: Icon(icon, size: 17, color: foregroundColor),
          ),
        ),
      ),
    );
  }
}

/// Source badge matching the web Lead source pill colors and icons.
class RmSourcePill extends StatelessWidget {
  const RmSourcePill({super.key, required this.source});

  final String source;

  @override
  Widget build(BuildContext context) {
    final label = source.trim().isEmpty ? 'Direct' : source.trim();
    final lower = label.toLowerCase();
    final (IconData icon, Color bg, Color fg) = switch (lower) {
      'phone call' || 'phone' => (Icons.call_outlined, RmColors.amberSoft, RmColors.amber),
      'gmail' || 'email' => (Icons.mail_outline, RmColors.redSoft, RmColors.red),
      'domain email (info)' => (Icons.mail_outline, const Color(0xFFFDF2F8), const Color(0xFFBE185D)),
      'client portal' => (Icons.work_outline, RmColors.greenSoft, RmColors.green),
      'direct person' || 'referral' || 'whatsapp' => (Icons.person_outline, RmColors.greenSoft, RmColors.green),
      'social media' => (Icons.share_outlined, RmColors.purpleSoft, RmColors.purple),
      'exhibition' => (Icons.emoji_events_outlined, const Color(0xFFFDF2F8), const Color(0xFFBE185D)),
      'website' => (Icons.language_outlined, RmColors.blueSoft, RmColors.blue),
      _ => (Icons.info_outline, const Color(0xFFF1F5F9), RmColors.textMuted),
    };

    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 5),
      decoration: BoxDecoration(
        color: bg,
        borderRadius: BorderRadius.circular(8),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Icon(icon, size: 13, color: fg),
          const SizedBox(width: 5),
          Text(
            label,
            style: TextStyle(
              fontSize: 11.5,
              fontWeight: FontWeight.w600,
              color: fg,
            ),
          ),
        ],
      ),
    );
  }
}
