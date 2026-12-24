<script setup lang="ts">
import { AppShell } from '@/components/app/shell'
import DesignPage from '@/modules/design/pages/DesignPage.vue'
import { DESIGN_FOOTER, DESIGN_MENUS, DESIGN_NOTIFICATIONS, DESIGN_ORGS, DESIGN_RECENT, DESIGN_USER_ITEMS } from '@/modules/design/pages/shellFixture'
import { useRouter } from 'vue-router'

// The Design page inside the app shell, as in the prototype. Navigation targets other than
// /design do not exist yet, so the shell's links stay on this page.
const router = useRouter()
const go = (route?: string) => {
  if (route && router.resolve(route).matched.length) router.push(route)
}
</script>

<template>
  <AppShell
    :menus="DESIGN_MENUS"
    :org="DESIGN_ORGS[0]"
    :orgs="DESIGN_ORGS"
    :recent="DESIGN_RECENT"
    :footer="DESIGN_FOOTER"
    title="Design system"
    user-name="Amina Juma"
    user-initials="AJ"
    :user-items="DESIGN_USER_ITEMS"
    :notifications="DESIGN_NOTIFICATIONS"
    :unread="1"
    can-view-as
    :search-scope="null"
    @navigate="go"
    @footer="(f) => go(f.route)"
  >
    <DesignPage />
  </AppShell>
</template>
