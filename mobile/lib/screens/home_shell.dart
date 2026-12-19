import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../core/api_client.dart';
import '../core/app_theme.dart';
import '../core/auth_state.dart';
import '../widgets/richmount_components.dart';
import 'dashboard_screen.dart';
import 'expenses_screen.dart';
import 'lead_detail_screen.dart';
import 'leads_screen.dart';
import 'profile_screen.dart';
import 'project_detail_screen.dart';
import 'projects_screen.dart';
import 'quotation_builder_screen.dart';
import 'quotation_detail_screen.dart';
import 'quotations_screen.dart';
import 'reports_screen.dart';

class HomeShell extends StatefulWidget {
  const HomeShell({super.key, required this.auth});

  final AuthState auth;

  @override
  State<HomeShell> createState() => _HomeShellState();
}

class _HomeShellState extends State<HomeShell> {
  int _tabIndex = 0;
  int _unreadCount = 0;
  int _dashboardRefreshTick = 0;
  Timer? _syncTimer;

  @override
  void initState() {
    super.initState();
    _loadUnreadNotifications();
    _syncTimer = Timer.periodic(const Duration(seconds: 15), (_) {
      if (!mounted) return;
      _loadUnreadNotifications();
      widget.auth.refreshMe().catchError((_) {});
    });
  }

  @override
  void dispose() {
    _syncTimer?.cancel();
    super.dispose();
  }

  Future<void> _loadUnreadNotifications() async {
    try {
      final res = await ApiClient.instance.getJson('/notifications');
      if (mounted) {
        setState(() => _unreadCount = asInt(res['unread_count']));
      }
    } catch (_) {}
  }

  bool _ensureUnlockedForModule(String? allowedModule) {
    if (!widget.auth.isTransferLocked) return true;
    if (allowedModule == 'expenses' || allowedModule == 'profile') return true;
    final msg = widget.auth.transferLockMessage ??
        'Other actions are locked because a pending internal transfer has awaited your approval for over 24 hours.';
    showAppSnack(context, msg, isError: true);
    _openModule('expenses', initialSection: 'transfers');
    return false;
  }

  void _selectTab(int index) {
    if (index != 0 && !_ensureUnlockedForModule(null)) return;
    setState(() => _tabIndex = index);
  }

  void _openModule(String module, {bool scanImmediately = false, String initialSection = 'expenses'}) {
    if (module == 'more') {
      Navigator.push(
        context,
        MaterialPageRoute(
          builder: (_) => Scaffold(
            appBar: AppBar(title: const Text('More')),
            body: _MoreHubScreen(
              auth: widget.auth,
              unreadCount: _unreadCount,
              onOpenModule: (m, {bool scan = false}) {
                Navigator.pop(context);
                _openModule(m, scanImmediately: scan);
              },
              onOpenNotifications: () {
                Navigator.pop(context);
                _openNotifications();
              },
            ),
          ),
        ),
      );
      return;
    }
    if (!_ensureUnlockedForModule(module)) return;
    switch (module) {
      case 'quotations':
        setState(() => _tabIndex = 2);
        break;
      case 'expenses':
        Navigator.push(
          context,
          MaterialPageRoute(
            builder: (_) => ExpensesScreen(
              auth: widget.auth,
              openScanOnMount: !widget.auth.isTransferLocked && scanImmediately,
              initialSection: widget.auth.isTransferLocked ? 'transfers' : initialSection,
            ),
          ),
        ).then((_) {
          widget.auth.refreshMe().catchError((_) {});
          if (mounted) setState(() => _dashboardRefreshTick++);
        });
        break;
      case 'reports':
        Navigator.push(
          context,
          MaterialPageRoute(builder: (_) => ReportsScreen(auth: widget.auth)),
        );
        break;
      case 'profile':
        Navigator.push(
          context,
          MaterialPageRoute(builder: (_) => ProfileScreen(auth: widget.auth)),
        );
        break;
    }
  }

  void _openLead(int id) {
    if (!_ensureUnlockedForModule(null)) return;
    Navigator.push(
      context,
      MaterialPageRoute(builder: (_) => LeadDetailScreen(leadId: id, auth: widget.auth)),
    );
  }

  void _openProject(int id) {
    if (!_ensureUnlockedForModule(null)) return;
    Navigator.push(
      context,
      MaterialPageRoute(builder: (_) => ProjectDetailScreen(projectId: id, auth: widget.auth)),
    );
  }

  void _openCreateQuoteFromLead(Map<String, dynamic> lead) {
    if (!_ensureUnlockedForModule(null)) return;
    final draftId = leadExistingDraftQuoteId(lead) ?? 0;
    Navigator.push(
      context,
      MaterialPageRoute(
        builder: (_) => draftId > 0
            ? QuotationBuilderScreen(auth: widget.auth, quotationId: draftId)
            : QuotationBuilderScreen(auth: widget.auth, initialLead: lead),
      ),
    );
  }

  Future<void> _openGlobalSearch() async {
    await showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      useSafeArea: true,
      backgroundColor: Colors.white,
      shape: const RoundedRectangleBorder(borderRadius: BorderRadius.vertical(top: Radius.circular(20))),
      builder: (_) => _GlobalSearchSheet(
        onOpenEntity: (type, id) {
          Navigator.pop(context);
          if (type == 'lead') {
            _openLead(id);
          } else if (type == 'quotation') {
            Navigator.push(
              context,
              MaterialPageRoute(builder: (_) => QuotationDetailScreen(quotationId: id, auth: widget.auth)),
            );
          } else if (type == 'project') {
            _openProject(id);
          } else if (type == 'expense') {
            _openModule('expenses');
          }
        },
      ),
    );
  }

  Future<void> _openNotifications() async {
    await showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      useSafeArea: true,
      backgroundColor: Colors.white,
      shape: const RoundedRectangleBorder(borderRadius: BorderRadius.vertical(top: Radius.circular(20))),
      builder: (sheetContext) => _NotificationsSheet(
        onChanged: _loadUnreadNotifications,
        onNavigate: (target) {
          Navigator.of(sheetContext).pop();
          _handleNotificationTarget(target);
        },
      ),
    );
    _loadUnreadNotifications();
  }

  void _handleNotificationTarget(NotificationTarget target) {
    if (!mounted) return;
    switch (target.type) {
      case NotificationTargetType.lead:
        if (target.id != null) _openLead(target.id!);
        break;
      case NotificationTargetType.leadsList:
        setState(() => _tabIndex = 1);
        break;
      case NotificationTargetType.quotation:
        if (target.id != null) {
          Navigator.push(
            context,
            MaterialPageRoute(builder: (_) => QuotationDetailScreen(quotationId: target.id!, auth: widget.auth)),
          );
        }
        break;
      case NotificationTargetType.quotationsList:
        _selectTab(2);
        break;
      case NotificationTargetType.project:
        if (target.id != null) _openProject(target.id!);
        break;
      case NotificationTargetType.projectsList:
        _selectTab(3);
        break;
      case NotificationTargetType.expenses:
        _openModule('expenses');
        break;
      case NotificationTargetType.dashboard:
        setState(() => _tabIndex = 0);
        break;
    }
  }

  @override
  Widget build(BuildContext context) {
    final pages = [
      DashboardScreen(
        auth: widget.auth,
        refreshTick: _dashboardRefreshTick,
        onNavigateTab: _selectTab,
        onOpenModule: (m) => _openModule(m),
        onOpenLead: _openLead,
        onCreateQuotationFromLead: _openCreateQuoteFromLead,
        onScanReceipt: () => _openModule('expenses', scanImmediately: true),
      ),
      LeadsScreen(
        auth: widget.auth,
        onOpenLead: _openLead,
        onCreateQuotationFromLead: _openCreateQuoteFromLead,
      ),
      QuotationsScreen(
        auth: widget.auth,
        embedded: true,
      ),
      ProjectsScreen(
        auth: widget.auth,
        onOpenProject: _openProject,
      ),
    ];

    return AnnotatedRegion<SystemUiOverlayStyle>(
      value: SystemUiOverlayStyle.light,
      child: Scaffold(
        drawer: _buildDrawer(),
        body: Column(
          children: [
            _buildTopNavyHeader(),
            if (widget.auth.isTransferLocked)
              Container(
                margin: const EdgeInsets.fromLTRB(12, 10, 12, 0),
                padding: const EdgeInsets.all(12),
                decoration: BoxDecoration(
                  color: const Color(0xFFFEF2F2),
                  borderRadius: BorderRadius.circular(12),
                  border: Border.all(color: const Color(0xFFFCA5A5)),
                ),
                child: Row(
                  children: [
                    const Icon(Icons.lock_clock_outlined, color: Color(0xFFDC2626), size: 22),
                    const SizedBox(width: 10),
                    Expanded(
                      child: Text(
                        widget.auth.transferLockMessage ??
                            'Actions locked: Approve or reject overdue pending transfer(s).',
                        style: const TextStyle(color: Color(0xFF991B1B), fontSize: 12, fontWeight: FontWeight.w600),
                      ),
                    ),
                    TextButton(
                      onPressed: () => _openModule('expenses', initialSection: 'transfers'),
                      child: const Text('Resolve'),
                    ),
                  ],
                ),
              ),
            Expanded(
              child: IndexedStack(index: _tabIndex, children: pages),
            ),
          ],
        ),
        bottomNavigationBar: _buildBottomNav(),
      ),
    );
  }

  Widget _buildTopNavyHeader() {
    return Container(
      decoration: const BoxDecoration(
        gradient: LinearGradient(
          colors: [RmColors.navyDark, RmColors.navy],
          begin: Alignment.topCenter,
          end: Alignment.bottomCenter,
        ),
        borderRadius: BorderRadius.vertical(bottom: Radius.circular(24)),
      ),
      child: SafeArea(
        bottom: false,
        child: Padding(
          padding: const EdgeInsets.fromLTRB(12, 8, 12, 16),
          child: Column(
            children: [
              Row(
                children: [
                  Builder(
                    builder: (ctx) => IconButton(
                      icon: const Icon(Icons.menu, color: Colors.white),
                      onPressed: () => Scaffold.of(ctx).openDrawer(),
                    ),
                  ),
                  Container(
                    width: 34,
                    height: 34,
                    decoration: BoxDecoration(
                      color: RmColors.crimson,
                      borderRadius: BorderRadius.circular(10),
                    ),
                    child: const Icon(Icons.home_outlined, color: Colors.white, size: 20),
                  ),
                  const SizedBox(width: 10),
                  const Expanded(
                    child: Text(
                      'RICH MOUNT ERP',
                      style: TextStyle(
                        color: Colors.white,
                        fontSize: 15.5,
                        fontWeight: FontWeight.w800,
                        letterSpacing: 0.5,
                      ),
                    ),
                  ),
                  IconButton(
                    icon: const Icon(Icons.apps_rounded, color: Colors.white, size: 23),
                    tooltip: 'More',
                    onPressed: () => _openModule('more'),
                  ),
                  Stack(
                    clipBehavior: Clip.none,
                    children: [
                      IconButton(
                        icon: const Icon(Icons.notifications_none_rounded, color: Colors.white, size: 24),
                        onPressed: _openNotifications,
                      ),
                      if (_unreadCount > 0)
                        Positioned(
                          right: 6,
                          top: 6,
                          child: Container(
                            padding: const EdgeInsets.symmetric(horizontal: 5, vertical: 1),
                            decoration: const BoxDecoration(color: RmColors.crimson, shape: BoxShape.circle),
                            child: Text(
                              _unreadCount > 9 ? '9+' : '$_unreadCount',
                              style: const TextStyle(color: Colors.white, fontSize: 10, fontWeight: FontWeight.w800),
                            ),
                          ),
                        ),
                    ],
                  ),
                  const SizedBox(width: 4),
                  InkWell(
                    onTap: () => _openModule('profile'),
                    borderRadius: BorderRadius.circular(20),
                    child: Row(
                      children: [
                        Container(
                          width: 34,
                          height: 34,
                          decoration: const BoxDecoration(color: RmColors.crimson, shape: BoxShape.circle),
                          alignment: Alignment.center,
                          child: Text(
                            widget.auth.initials,
                            style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w800, fontSize: 13),
                          ),
                        ),
                        const Icon(Icons.keyboard_arrow_down, color: Colors.white70, size: 18),
                      ],
                    ),
                  ),
                ],
              ),
              const SizedBox(height: 10),
              InkWell(
                onTap: _openGlobalSearch,
                borderRadius: BorderRadius.circular(28),
                child: Container(
                  padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 11),
                  decoration: BoxDecoration(
                    color: Colors.white,
                    borderRadius: BorderRadius.circular(28),
                  ),
                  child: const Row(
                    children: [
                      Icon(Icons.search, color: RmColors.textMuted, size: 19),
                      SizedBox(width: 10),
                      Expanded(
                        child: Text(
                          'Search leads, projects, quotes...',
                          style: TextStyle(color: RmColors.textMuted, fontSize: 13.5),
                        ),
                      ),
                      Icon(Icons.tune_rounded, color: RmColors.textMuted, size: 19),
                    ],
                  ),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _buildBottomNav() {
    return Container(
      decoration: const BoxDecoration(
        color: Colors.white,
        border: Border(top: BorderSide(color: RmColors.border)),
      ),
      child: SafeArea(
        top: false,
        child: Padding(
          padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 8),
          child: Row(
            children: [
              _NavItem(
                icon: Icons.home_rounded,
                label: 'Dashboard',
                selected: _tabIndex == 0,
                onTap: () => _selectTab(0),
              ),
              _NavItem(
                icon: Icons.groups_rounded,
                label: 'Leads',
                selected: _tabIndex == 1,
                onTap: () => _selectTab(1),
              ),

              _NavItem(
                icon: Icons.description_rounded,
                label: 'Quotations',
                selected: _tabIndex == 2,
                onTap: () => _selectTab(2),
              ),
              _NavItem(
                icon: Icons.work_rounded,
                label: 'Projects',
                selected: _tabIndex == 3,
                onTap: () => _selectTab(3),
              ),

            ],
          ),
        ),
      ),
    );
  }

  Widget _buildDrawer() {
    return Drawer(
      width: 280,
      backgroundColor: const Color(0xFF13133D),
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.only(topRight: Radius.circular(20)),
      ),
      child: Column(
        children: [
          // White Brand Header matching web mobile sidebar
          Container(
            decoration: const BoxDecoration(
              color: Colors.white,
              borderRadius: BorderRadius.only(topRight: Radius.circular(20)),
            ),
            child: SafeArea(
              bottom: false,
              child: SizedBox(
                height: 76,
                child: Padding(
                  padding: const EdgeInsets.symmetric(horizontal: 14),
                  child: Row(
                    children: [
                      Image.asset(
                        'assets/images/logo.png',
                        width: 52,
                        height: 44,
                        fit: BoxFit.contain,
                        errorBuilder: (_, _, _) => const Icon(Icons.business, color: RmColors.crimson, size: 32),
                      ),
                      const SizedBox(width: 10),
                      const Expanded(
                        child: Column(
                          mainAxisAlignment: MainAxisAlignment.center,
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(
                              'RICH MOUNT',
                              style: TextStyle(
                                color: RmColors.crimson,
                                fontWeight: FontWeight.w800,
                                fontSize: 16.5,
                                height: 1,
                              ),
                            ),
                            SizedBox(height: 5),
                            Text(
                              'ERP SYSTEM',
                              style: TextStyle(
                                color: Color(0xFF555B63),
                                fontSize: 10.5,
                                letterSpacing: 3.0,
                                fontWeight: FontWeight.w600,
                              ),
                            ),
                          ],
                        ),
                      ),
                      Material(
                        color: const Color(0xFFF1F5F9),
                        borderRadius: BorderRadius.circular(8),
                        child: InkWell(
                          borderRadius: BorderRadius.circular(8),
                          onTap: () => Navigator.pop(context),
                          child: const SizedBox(
                            width: 30,
                            height: 30,
                            child: Icon(Icons.close, size: 17, color: Color(0xFF475569)),
                          ),
                        ),
                      ),
                    ],
                  ),
                ),
              ),
            ),
          ),

          // Deep Navy Sidebar Body with web glowing curves & colored icon tiles
          Expanded(
            child: ClipRect(
              child: CustomPaint(
                painter: _SidebarBgPainter(),
                child: SafeArea(
                  top: false,
                  child: Padding(
                    padding: const EdgeInsets.fromLTRB(14, 18, 14, 10),
                    child: Column(
                      children: [
                        _DrawerTile(
                          icon: Icons.grid_view_rounded,
                          iconColor: const Color(0xFFA5B4FC),
                          label: 'Dashboard',
                          selected: _tabIndex == 0,
                          onTap: () {
                            Navigator.pop(context);
                            _selectTab(0);
                          },
                        ),
                        if (widget.auth.can('leads.view'))
                          _DrawerTile(
                            icon: Icons.person_add_alt_1_outlined,
                            iconColor: const Color(0xFF7DD3FC),
                            label: 'Lead Management',
                            selected: _tabIndex == 1,
                            onTap: () {
                              Navigator.pop(context);
                              _selectTab(1);
                            },
                          ),
                        if (widget.auth.can('quotes.view'))
                          _DrawerTile(
                            icon: Icons.description_outlined,
                            iconColor: const Color(0xFFF9A8D4),
                            label: 'Quotations',
                            selected: _tabIndex == 2,
                            onTap: () {
                              Navigator.pop(context);
                              _selectTab(2);
                            },
                          ),
                        if (widget.auth.can('projects.view'))
                          _DrawerTile(
                            icon: Icons.work_outline,
                            iconColor: const Color(0xFFFCD34D),
                            label: 'Projects',
                            selected: _tabIndex == 3,
                            onTap: () {
                              Navigator.pop(context);
                              _selectTab(3);
                            },
                          ),
                        if (widget.auth.can('expenses.view'))
                          _DrawerTile(
                            icon: Icons.account_balance_wallet_outlined,
                            iconColor: const Color(0xFF6EE7B7),
                            label: 'Expenses',
                            onTap: () {
                              Navigator.pop(context);
                              _openModule('expenses');
                            },
                          ),
                        if (widget.auth.can('reports.view'))
                          _DrawerTile(
                            icon: Icons.bar_chart_rounded,
                            iconColor: const Color(0xFFC4B5FD),
                            label: 'Reports',
                            onTap: () {
                              Navigator.pop(context);
                              _openModule('reports');
                            },
                          ),
                        const Spacer(),
                        const Divider(color: Colors.white12, height: 18),
                        _DrawerTile(
                          icon: Icons.settings_outlined,
                          iconColor: const Color(0xFFCBD5E1),
                          label: 'Profile & Settings',
                          onTap: () {
                            Navigator.pop(context);
                            _openModule('profile');
                          },
                        ),
                        _DrawerTile(
                          icon: Icons.logout_rounded,
                          iconColor: const Color(0xFFFCA5A5),
                          label: 'Sign Out',
                          onTap: () {
                            Navigator.pop(context);
                            widget.auth.logout();
                          },
                        ),
                      ],
                    ),
                  ),
                ),
              ),
            ),
          ),
        ],
      ),
    );
  }
}

class _NavItem extends StatelessWidget {
  const _NavItem({
    required this.icon,
    required this.label,
    required this.selected,
    required this.onTap,
  });

  final IconData icon;
  final String label;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return Expanded(
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(14),
        child: Container(
          padding: const EdgeInsets.symmetric(vertical: 8),
          decoration: BoxDecoration(
            color: selected ? RmColors.crimson : Colors.transparent,
            borderRadius: BorderRadius.circular(14),
          ),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              Icon(icon, size: 20, color: selected ? Colors.white : RmColors.navyMid),
              const SizedBox(height: 2),
              Text(
                label,
                style: TextStyle(
                  fontSize: 11.5,
                  fontWeight: selected ? FontWeight.w700 : FontWeight.w600,
                  color: selected ? Colors.white : RmColors.navyMid,
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class _DrawerTile extends StatelessWidget {
  const _DrawerTile({
    required this.icon,
    required this.iconColor,
    required this.label,
    required this.onTap,
    this.selected = false,
  });

  final IconData icon;
  final Color iconColor;
  final String label;
  final VoidCallback onTap;
  final bool selected;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.only(bottom: 4),
      child: Material(
        color: selected ? RmColors.crimson : Colors.transparent,
        borderRadius: BorderRadius.circular(10),
        child: InkWell(
          onTap: onTap,
          borderRadius: BorderRadius.circular(10),
          child: Container(
            height: 46,
            padding: const EdgeInsets.symmetric(horizontal: 12),
            child: Row(
              children: [
                Container(
                  width: 30,
                  height: 30,
                  decoration: BoxDecoration(
                    color: selected ? Colors.white : iconColor.withValues(alpha: 0.16),
                    borderRadius: BorderRadius.circular(9),
                    boxShadow: selected
                        ? const [BoxShadow(color: Color(0x2E000000), blurRadius: 6, offset: Offset(0, 2))]
                        : null,
                  ),
                  child: Icon(
                    icon,
                    size: 17,
                    color: selected ? RmColors.crimson : iconColor,
                  ),
                ),
                const SizedBox(width: 12),
                Expanded(
                  child: Text(
                    label,
                    style: TextStyle(
                      color: selected ? Colors.white : const Color(0xFFEDEFF1),
                      fontSize: 14,
                      fontWeight: selected ? FontWeight.w600 : FontWeight.w500,
                    ),
                    overflow: TextOverflow.ellipsis,
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

/// Recreates the web sidebar SVG's deep navy radial glow and crimson curved lines.
class _SidebarBgPainter extends CustomPainter {
  @override
  void paint(Canvas canvas, Size size) {
    final rect = Offset.zero & size;
    canvas.drawRect(rect, Paint()..color = const Color(0xFF13133D));

    // Right orb with subtle crimson lower glow
    final orbCenter = Offset(size.width * 1.18, size.height * 0.54);
    final orbRadius = size.width * 0.72;
    final orbPaint = Paint()
      ..shader = const RadialGradient(
        colors: [Color(0xFF1D2050), Color(0xFF3A1B45), Color(0xFF6A1A3C)],
        stops: [0.0, 0.75, 1.0],
      ).createShader(Rect.fromCircle(center: orbCenter, radius: orbRadius));
    canvas.drawCircle(orbCenter, orbRadius, orbPaint);

    final orbStroke = Paint()
      ..style = PaintingStyle.stroke
      ..strokeWidth = 1.4
      ..shader = const LinearGradient(
        begin: Alignment.topCenter,
        end: Alignment.bottomCenter,
        colors: [Color(0x663B3F86), Color(0x99B02A4F)],
      ).createShader(rect);
    canvas.drawCircle(orbCenter, orbRadius, orbStroke);

    // Bottom crimson hill arc
    final hillCenter = Offset(-size.width * 0.35, size.height * 1.24);
    final hillRadius = size.height * 0.56;
    final hillPaint = Paint()
      ..shader = const LinearGradient(
        begin: Alignment.topLeft,
        end: Alignment.bottomRight,
        colors: [Color(0xCC171943), Color(0xCC2A1A40)],
      ).createShader(rect);
    canvas.drawCircle(hillCenter, hillRadius, hillPaint);

    final hillStroke = Paint()
      ..style = PaintingStyle.stroke
      ..strokeWidth = 1.6
      ..shader = const LinearGradient(
        begin: Alignment.topLeft,
        end: Alignment.bottomRight,
        colors: [Color(0x333A3E8A), Color(0xCCD0315A)],
      ).createShader(rect);
    canvas.drawCircle(hillCenter, hillRadius, hillStroke);

    // Secondary outer arc
    canvas.drawCircle(
      Offset(-size.width * 0.45, size.height * 1.25),
      size.height * 0.47,
      Paint()
        ..style = PaintingStyle.stroke
        ..strokeWidth = 1.2
        ..color = const Color(0x55C02C55),
    );
  }

  @override
  bool shouldRepaint(covariant CustomPainter oldDelegate) => false;
}

class _MoreHubScreen extends StatelessWidget {
  const _MoreHubScreen({
    required this.auth,
    required this.unreadCount,
    required this.onOpenModule,
    required this.onOpenNotifications,
  });

  final AuthState auth;
  final int unreadCount;
  final void Function(String module, {bool scan}) onOpenModule;
  final VoidCallback onOpenNotifications;

  @override
  Widget build(BuildContext context) {
    return ListView(
      padding: const EdgeInsets.all(16),
      children: [
        Card(
          child: ListTile(
            leading: AvatarBadge(name: auth.name, size: 46, background: RmColors.crimsonSoft, foreground: RmColors.crimson),
            title: Text(auth.name, style: const TextStyle(fontWeight: FontWeight.w800)),
            subtitle: Text('${auth.roleLabel} · ${formatAed(auth.cashBalance)} Cash in Hand'),
            trailing: const Icon(Icons.chevron_right),
            onTap: () => onOpenModule('profile'),
          ),
        ),
        const SizedBox(height: 16),
        const SectionHeader(title: 'Engineer Workspace'),
        const SizedBox(height: 10),
        if (auth.can('quotes.view'))
          _MenuCard(
            icon: Icons.description_outlined,
            color: RmColors.blue,
            title: 'Quotations & Builder',
            subtitle: 'Create, edit draft / revision quotes & submit for approval',
            onTap: () => onOpenModule('quotations'),
          ),
        if (auth.can('expenses.view'))
          _MenuCard(
            icon: Icons.receipt_long_outlined,
            color: RmColors.amber,
            title: 'Expenses, Transfers & Cash Ledger',
            subtitle: 'Expense claims, cash allocations & running float balance',
            onTap: () => onOpenModule('expenses'),
          ),
        if (auth.can('expenses.create'))
          _MenuCard(
            icon: Icons.document_scanner_outlined,
            color: RmColors.crimson,
            title: 'Scan Receipt / Log Expense',
            subtitle: 'Camera or PDF OCR auto-fill for TRN, vendor, address, LPO & items',
            onTap: () => onOpenModule('expenses', scan: true),
          ),
        if (auth.can('reports.view'))
          _MenuCard(
            icon: Icons.analytics_outlined,
            color: RmColors.purple,
            title: 'Reports & Analytics',
            subtitle: 'Project profitability, VAT summary, cash ledgers & PDF export',
            onTap: () => onOpenModule('reports'),
          ),
        _MenuCard(
          icon: Icons.notifications_outlined,
          color: RmColors.green,
          title: 'Notifications${unreadCount > 0 ? ' ($unreadCount unread)' : ''}',
          subtitle: 'Lead assignments, quotation & cash allocation updates',
          onTap: onOpenNotifications,
        ),
        _MenuCard(
          icon: Icons.manage_accounts_outlined,
          color: RmColors.navy,
          title: 'Profile, Password & Server URL',
          subtitle: 'Account info, permissions & API settings',
          onTap: () => onOpenModule('profile'),
        ),
      ],
    );
  }
}

class _MenuCard extends StatelessWidget {
  const _MenuCard({
    required this.icon,
    required this.color,
    required this.title,
    required this.subtitle,
    required this.onTap,
  });

  final IconData icon;
  final Color color;
  final String title;
  final String subtitle;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return Card(
      margin: const EdgeInsets.only(bottom: 10),
      child: ListTile(
        leading: Container(
          width: 42,
          height: 42,
          decoration: BoxDecoration(
            color: color.withValues(alpha: 0.12),
            borderRadius: BorderRadius.circular(12),
          ),
          child: Icon(icon, color: color),
        ),
        title: Text(title, style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 14)),
        subtitle: Text(subtitle, style: const TextStyle(fontSize: 12, color: RmColors.textMuted)),
        trailing: const Icon(Icons.chevron_right),
        onTap: onTap,
      ),
    );
  }
}

class _GlobalSearchSheet extends StatefulWidget {
  const _GlobalSearchSheet({required this.onOpenEntity});

  final void Function(String type, int id) onOpenEntity;

  @override
  State<_GlobalSearchSheet> createState() => _GlobalSearchSheetState();
}

class _GlobalSearchSheetState extends State<_GlobalSearchSheet> {
  final _ctrl = TextEditingController();
  bool _loading = false;
  List<Map<String, dynamic>> _groups = [];

  Future<void> _search(String q) async {
    if (q.trim().length < 2) {
      setState(() => _groups = []);
      return;
    }
    setState(() => _loading = true);
    try {
      final res = await ApiClient.instance.getJson('/search', query: {'q': q.trim()});
      final rows = (res['groups'] as List? ?? []).whereType<Map>().map((e) => Map<String, dynamic>.from(e)).toList();
      if (mounted) setState(() => _groups = rows);
    } catch (_) {} finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: EdgeInsets.fromLTRB(16, 16, 16, MediaQuery.of(context).viewInsets.bottom + 16),
      child: Column(
        children: [
          Row(
            children: [
              Expanded(
                child: TextField(
                  controller: _ctrl,
                  autofocus: true,
                  decoration: const InputDecoration(
                    hintText: 'Search leads, quotes, projects, expenses...',
                    prefixIcon: Icon(Icons.search),
                  ),
                  onChanged: _search,
                ),
              ),
              IconButton(onPressed: () => Navigator.pop(context), icon: const Icon(Icons.close)),
            ],
          ),
          const SizedBox(height: 12),
          if (_loading) const LinearProgressIndicator(color: RmColors.crimson),
          Expanded(
            child: _groups.isEmpty
                ? const Center(child: Text('Type at least 2 characters to search.', style: TextStyle(color: RmColors.textMuted)))
                : ListView(
                    children: _groups.expand((g) {
                      final items = (g['items'] as List? ?? []).whereType<Map>().toList();
                      return [
                        Padding(
                          padding: const EdgeInsets.symmetric(vertical: 6),
                          child: Text(
                            (g['label'] ?? '').toString().toUpperCase(),
                            style: const TextStyle(fontSize: 11.5, fontWeight: FontWeight.w800, color: RmColors.textMuted),
                          ),
                        ),
                        ...items.map((it) => ListTile(
                              title: Text((it['title'] ?? '').toString(), style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 13.5)),
                              subtitle: Text((it['subtitle'] ?? '').toString(), style: const TextStyle(fontSize: 12)),
                              trailing: const Icon(Icons.chevron_right),
                              onTap: () => widget.onOpenEntity(
                                (it['entity_type'] ?? '').toString(),
                                asInt(it['entity_id']),
                              ),
                            )),
                      ];
                    }).toList(),
                  ),
          ),
        ],
      ),
    );
  }
}

enum NotificationTargetType {
  lead,
  leadsList,
  quotation,
  quotationsList,
  project,
  projectsList,
  expenses,
  dashboard,
}

class NotificationTarget {
  const NotificationTarget({required this.type, this.id});

  final NotificationTargetType type;
  final int? id;
}

/// Parses a notification payload's `link` (e.g. `/leads/12`, `/quotations/builder?id=7`)
/// into a strongly typed in-app navigation target.
NotificationTarget? parseNotificationTarget(Map<String, dynamic> notification) {
  final rawLink = (notification['link'] ?? '').toString().trim();
  if (rawLink.isEmpty) return null;

  final uri = Uri.tryParse(rawLink);
  if (uri == null) return null;

  final segments = uri.pathSegments.where((s) => s.isNotEmpty).toList();
  if (segments.isEmpty) return null;

  switch (segments.first) {
    case 'leads':
      final id = segments.length >= 2 ? int.tryParse(segments[1]) : null;
      return id != null && id > 0
          ? NotificationTarget(type: NotificationTargetType.lead, id: id)
          : const NotificationTarget(type: NotificationTargetType.leadsList);
    case 'quotations':
      int? id;
      if (segments.length >= 2) {
        id = segments[1] == 'builder'
            ? int.tryParse(uri.queryParameters['id'] ?? '')
            : int.tryParse(segments[1]);
      }
      return id != null && id > 0
          ? NotificationTarget(type: NotificationTargetType.quotation, id: id)
          : const NotificationTarget(type: NotificationTargetType.quotationsList);
    case 'projects':
      final id = segments.length >= 2 ? int.tryParse(segments[1]) : null;
      return id != null && id > 0
          ? NotificationTarget(type: NotificationTargetType.project, id: id)
          : const NotificationTarget(type: NotificationTargetType.projectsList);
    case 'expenses':
      return const NotificationTarget(type: NotificationTargetType.expenses);
    case 'dashboard':
      return const NotificationTarget(type: NotificationTargetType.dashboard);
    default:
      return null;
  }
}

class _NotificationsSheet extends StatefulWidget {
  const _NotificationsSheet({required this.onChanged, required this.onNavigate});

  final VoidCallback onChanged;
  final void Function(NotificationTarget target) onNavigate;

  @override
  State<_NotificationsSheet> createState() => _NotificationsSheetState();
}

class _NotificationsSheetState extends State<_NotificationsSheet> {
  bool _loading = true;
  List<Map<String, dynamic>> _items = [];

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    try {
      final res = await ApiClient.instance.getJson('/notifications');
      if (mounted) {
        setState(() {
          _items = (res['notifications'] as List? ?? [])
              .whereType<Map>()
              .map((e) => Map<String, dynamic>.from(e))
              .toList();
          _loading = false;
        });
      }
    } catch (_) {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _markAll() async {
    await ApiClient.instance.postJson('/notifications/read-all');
    await _load();
    widget.onChanged();
  }

  Future<void> _markOne(String id) async {
    await ApiClient.instance.postJson('/notifications/$id/read');
    await _load();
    widget.onChanged();
  }

  Future<void> _handleTap(Map<String, dynamic> notification) async {
    final id = notification['id']?.toString() ?? '';
    final unread = notification['unread'] == true;
    final target = parseNotificationTarget(notification);

    if (target == null) {
      if (id.isNotEmpty) await _markOne(id);
      return;
    }

    if (unread && id.isNotEmpty) {
      try {
        await ApiClient.instance.postJson('/notifications/$id/read');
      } catch (_) {}
      widget.onChanged();
    }
    if (!mounted) return;
    widget.onNavigate(target);
  }

  @override
  Widget build(BuildContext context) {
    return Column(
      children: [
        Padding(
          padding: const EdgeInsets.fromLTRB(16, 14, 8, 8),
          child: Row(
            children: [
              const Expanded(
                child: Text('Notifications', style: TextStyle(fontSize: 17, fontWeight: FontWeight.w800)),
              ),
              TextButton(onPressed: _markAll, child: const Text('Mark all read')),
              IconButton(onPressed: () => Navigator.pop(context), icon: const Icon(Icons.close)),
            ],
          ),
        ),
        const Divider(height: 1),
        Expanded(
          child: _loading
              ? const Center(child: CircularProgressIndicator(color: RmColors.crimson))
              : _items.isEmpty
                  ? const Center(child: Text('No notifications yet.', style: TextStyle(color: RmColors.textMuted)))
                  : ListView.separated(
                      itemCount: _items.length,
                      separatorBuilder: (_, _) => const Divider(height: 1),
                      itemBuilder: (_, i) {
                        final n = _items[i];
                        final unread = n['unread'] == true;
                        final navigable = parseNotificationTarget(n) != null;
                        return ListTile(
                          tileColor: unread ? RmColors.crimsonSoft.withValues(alpha: 0.35) : null,
                          leading: Icon(
                            unread ? Icons.notifications_active : Icons.notifications_none,
                            color: unread ? RmColors.crimson : RmColors.textMuted,
                          ),
                          title: Text((n['title'] ?? 'Notification').toString(), style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 13.5)),
                          subtitle: Text('${n['text'] ?? ''}\n${n['created_at'] ?? ''}'),
                          trailing: navigable ? const Icon(Icons.chevron_right, size: 18, color: RmColors.textMuted) : null,
                          isThreeLine: true,
                          onTap: () => _handleTap(n),
                        );
                      },
                    ),
        ),
      ],
    );
  }
}
