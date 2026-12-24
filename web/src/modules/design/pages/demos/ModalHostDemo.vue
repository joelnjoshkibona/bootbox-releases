<script setup lang="ts">
import { NotificationSettingsSheet } from '@/components/app/approvals'
import { NewOrgDialog } from '@/components/app/org-switcher'
import { ViewAsDialog, type ViewAsLoaders } from '@/components/app/view-as'
import { Button } from '@/components/ui/button'
import { closeAll, openModal } from '@/app/composables/useModal'
import { reactive, ref } from 'vue'
import DemoStackDialog from '@/modules/design/pages/demos/DemoStackDialog.vue'

// useModal().openModal(Component, props?, { onClose }) → { id, close, result }. The host is mounted once in App.vue.
const last = ref('')
function open() {
  const m = openModal(DemoStackDialog, { level: 1 })
  void m.result.then(() => (last.value = 'The first dialog closed.'))
}

// The organization shell's dialogs, with sample data: the app feeds them from the API (pages/org/OrgLayout.vue).
function newOrg() {
  const state = reactive({ submitting: false, error: '', checkSlug: async (s: string) => s !== 'kilima-wholesale', onCreate: () => handle.close() })
  const handle = openModal(NewOrgDialog, state)
}
const team = [
  { uuid: 'p1', name: 'Neema Kimaro', sub: 'Admin · Head Office' },
  { uuid: 'p2', name: 'Baraka Mushi', sub: 'Editor · Northern Zone', locations: [{ value: 'nz', label: 'Northern Zone (primary)' }, { value: 'aru', label: 'Arusha Branch' }] },
  { uuid: 'p3', name: 'Hamisi Swai', sub: 'Viewer · Arusha Branch' },
]
const loaders: ViewAsLoaders = {
  users: async (q) => team.filter((p) => !q || p.name.toLowerCase().includes(q.toLowerCase())),
  roles: async () => [{ value: 'sup', label: 'Branch supervisor' }, { value: 'aud', label: 'Auditor' }],
  locations: async () => [{ value: 'aru', label: 'Arusha Branch' }, { value: 'msh', label: 'Moshi Branch' }],
  preview: async (p) => ({ perms_count: p.role_uuid ? 17 : 9, scope_label: p.location_uuid ? 'Arusha Branch and 1 below it' : 'No locations (main role only)', menus: ['Dashboard', 'Forms', 'Users and access'] }),
}
function viewAs() {
  const state = reactive({ loaders, starting: false, error: '', onStart: () => handle.close() })
  const handle = openModal(ViewAsDialog, state)
}
const notifications = () => openModal(NotificationSettingsSheet, { email: 'amina.juma@kilimaretail.example', phone: '+255 700 046 102', hasPush: true })
</script>

<template>
  <div class="grid gap-2">
    <div class="flex flex-wrap gap-2">
      <Button variant="outline" @click="open">Open a dialog</Button><Button variant="ghost" @click="closeAll()">Close all</Button>
      <Button variant="outline" @click="newOrg">New organization</Button><Button variant="outline" @click="viewAs">View as</Button><Button variant="outline" @click="notifications">Notification settings</Button>
    </div>
    <p class="text-xs text-muted-foreground">{{ last || 'Open one, then "Open another": they stack, and Escape closes the top-most only.' }}</p>
  </div>
</template>
