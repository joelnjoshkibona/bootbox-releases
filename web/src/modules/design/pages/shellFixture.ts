/*
 * Sample shell data for the dev-only Design page, so it renders inside the app shell exactly like
 * the prototype's screenshot (docs/design/screenshots/design__*.png). Copied from the prototype
 * (parts_shell.js: MENU, ORGS, FORMS, the header's notification and user menus). Real pages get
 * these from the API (menus, organizations, recent forms).
 */
import type { MenuItem } from '@/components/ui/dropdown-menu'
import type { MenuNode } from '@/components/app/sidebar'
import type { Org } from '@/components/app/org-switcher'

export const DESIGN_MENUS: MenuNode[] = [
  {
    "id": "dashboard",
    "title": "Dashboard",
    "icon": "LayoutDashboard",
    "route": "/dashboard"
  },
  {
    "id": "forms",
    "title": "Forms",
    "icon": "ClipboardList",
    "route": "/forms",
    "permission": "Forms.list",
    "count": 8
  },
  {
    "id": "templates",
    "title": "Templates",
    "icon": "LayoutTemplate",
    "route": "/templates",
    "permission": "Templates.list"
  },
  {
    "id": "access",
    "title": "Users and access",
    "icon": "ShieldCheck",
    "mode": "dropdown",
    "animation": "default",
    "children": [
      {
        "id": "members",
        "title": "Users",
        "icon": "Users",
        "route": "/members",
        "permission": "Users.list"
      },
      {
        "id": "roles",
        "title": "Roles",
        "icon": "Shield",
        "route": "/roles",
        "permission": "Roles.list"
      },
      {
        "id": "permissions",
        "title": "Permissions",
        "icon": "KeyRound",
        "route": "/permissions",
        "permission": "Permissions.list"
      }
    ]
  },
  {
    "id": "geo",
    "title": "Locations",
    "icon": "MapPin",
    "mode": "dropdown",
    "animation": "default",
    "children": [
      {
        "id": "locations",
        "title": "Locations",
        "icon": "MapPin",
        "route": "/locations",
        "permission": "Locations.list"
      },
      {
        "id": "countries",
        "title": "Countries",
        "icon": "Globe",
        "route": "/countries",
        "permission": "Countries.list"
      }
    ]
  },
  {
    "id": "approvals-menu",
    "title": "Approvals",
    "icon": "Stamp",
    "mode": "dropdown",
    "animation": "default",
    "children": [
      {
        "id": "approvals",
        "title": "Inbox",
        "icon": "Inbox",
        "route": "/approvals",
        "permission": "Requests.list"
      },
      {
        "id": "delegations",
        "title": "Delegations",
        "icon": "Forward",
        "route": "/delegations",
        "permission": "Delegations.list"
      }
    ]
  },
  {
    "id": "phone-releases",
    "title": "Phone Releases",
    "icon": "Smartphone",
    "route": "/phone-releases",
    "permission": "PhoneReleases.list"
  },
  {
    "id": "reports",
    "title": "Reports",
    "icon": "ChartColumn",
    "route": "/reports",
    "permission": "Reports.list"
  },
  {
    "id": "system",
    "title": "System",
    "icon": "Server",
    "mode": "panel",
    "animation": "default",
    "children": [
      {
        "id": "logs",
        "title": "Logs",
        "icon": "History",
        "route": "/logs",
        "permission": "Logs.list",
        "group_label": "Monitoring"
      },
      {
        "id": "queue",
        "title": "Queue",
        "icon": "ListOrdered",
        "route": "/queue",
        "permission": "Queue.list",
        "badge": "3",
        "group_label": "Monitoring"
      },
      {
        "id": "tasks",
        "title": "Scheduled Tasks",
        "icon": "CalendarClock",
        "route": "/tasks",
        "permission": "ScheduledTasks.list",
        "group_label": "Monitoring"
      },
      {
        "id": "notifications",
        "title": "Notifications",
        "icon": "Bell",
        "route": "/notifications",
        "permission": "Notifications.list",
        "group_label": "Messaging"
      },
      {
        "id": "notif-settings",
        "title": "Notification settings",
        "icon": "Settings2",
        "route": "/notif-settings",
        "permission": "NotificationSettings.manage",
        "group_label": "Messaging"
      },
      {
        "id": "announcements",
        "title": "Announcements",
        "icon": "Megaphone",
        "route": "/announcements",
        "permission": "Announcements.send",
        "group_label": "Messaging"
      },
      {
        "id": "media",
        "title": "Media",
        "icon": "FolderOpen",
        "route": "/media",
        "permission": "Media.list",
        "group_label": "Content"
      }
    ]
  },
  {
    "id": "config",
    "title": "Configuration",
    "icon": "SlidersHorizontal",
    "mode": "panel",
    "animation": "default",
    "children": [
      {
        "id": "settings",
        "title": "Settings",
        "icon": "Settings",
        "route": "/settings",
        "permission": "Settings.manage"
      },
      {
        "id": "menus",
        "title": "Menu Management",
        "icon": "ListTree",
        "route": "/menus",
        "permission": "Menus.manage"
      },
      {
        "id": "request-types",
        "title": "Approval workflows",
        "icon": "Workflow",
        "route": "/request-types",
        "permission": "RequestTypes.list"
      }
    ]
  }
]

export const DESIGN_ORGS: Org[] = [
  { id: 'k', name: 'Kilima Retail', slug: 'kilima-retail', initial: 'K', accent: 'teal', role: 'owner', formCount: 8 },
  { id: 'w', name: 'Kilima Wholesale', slug: 'kilima-wholesale', initial: 'W', accent: 'amber', role: 'admin', formCount: 4 },
  { id: 'p', name: 'Pwani Agro Dealers', slug: 'pwani-agro', initial: 'P', accent: 'blue', role: 'viewer', formCount: 2 },
]

export const DESIGN_RECENT = [
  { id: 'f1', title: 'Customer Service Assessment Q4', accent: 'teal' },
  { id: 'f2', title: 'Staff Satisfaction Survey 2026', accent: 'violet' },
  { id: 'f3', title: 'Product Training: Solar Home Systems', accent: 'amber' },
]

export const DESIGN_FOOTER = [
  { id: 'help', label: 'Help and guides', icon: 'LifeBuoy' },
  { id: 'design', label: 'Design system', icon: 'Palette', route: '/design' },
]

export const DESIGN_NOTIFICATIONS: MenuItem[] = [
  { id: 'n1', label: 'Export ready: Supplier Evaluation Q3 (xlsx)', icon: 'FileSpreadsheet' },
  { id: 'n2', label: '12 new responses on Customer Service Assessment Q4', icon: 'Inbox' },
  { id: 'n3', label: 'Rehema has not turned on two-step verification', icon: 'ShieldAlert' },
]

export const DESIGN_USER_ITEMS: MenuItem[] = [
  { id: 'p', label: 'Profile', icon: 'UserRound' },
  { id: 'notifs', label: 'Notification settings', icon: 'BellRing' },
  { id: 'drafts', label: 'My drafts', icon: 'FilePen' },
  { id: '2fa', label: 'Two-step verification: on', icon: 'ShieldCheck' },
  { id: 'dev', label: 'Trusted devices (2)', icon: 'MonitorSmartphone' },
  { separator: true },
  { id: 'out', label: 'Sign out', icon: 'LogOut' },
]
