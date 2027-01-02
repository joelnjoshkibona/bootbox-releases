<script setup lang="ts">
import { Icon } from '@/components/ui/icon'
import { useNotificationsStore } from '@/app/stores/notifications'
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute } from 'vue-router'
import { go, root } from '@/app/lib/nav'
import { alertsOnHome } from '@/app/product'
import { useMe } from '@/app/lib/session'
import { hasModule, moduleQuickAdds, moduleTabs } from '@/app/modules'
import AddSheet from '@/components/ui/AddSheet.vue'

/**
 * The bottom bar (phone kit TabBar): Home, the places modules declare in their module.ts (`tabs`, at most three), and
 * Alerts when the Notifications module is in the app (with the unread count), unless the product puts it on Home
 * (`alerts` in src/product/settings.json). When a module declares `quickAdd`, the
 * round + sits in the middle and opens the Add sheet. Shown on the pages whose route has `meta.tab`; 56px plus the
 * gesture bar.
 */
const { t } = useI18n()
const route = useRoute()
const notifs = useNotificationsStore()
const { can } = useMe()
const adds = computed(() => moduleQuickAdds.filter((a) => !a.perm || can(a.perm)))
const places = computed(() => [
  { name: 'home', path: '', title: t('phone.tabs.home'), icon: 'House' },
  ...moduleTabs.filter((m) => !m.perm || can(m.perm)).slice(0, 3).map((m) => ({ name: m.key, path: m.path, title: t(m.title), icon: m.icon })),
  ...(hasModule('Notifications') && !alertsOnHome() ? [{ name: 'notifications', path: '/notifications', title: t('phone.tabs.alerts'), icon: 'Bell' }] : []),
])
// the round + goes in the middle of the places (before the second half)
const items = computed(() => {
  const list: { name: string; path: string; title: string; icon: string }[] = [...places.value]
  if (adds.value.length) list.splice(Math.ceil(list.length / 2), 0, { name: 'add', path: '', title: t('phone.tabs.add'), icon: 'Plus' })
  return list
})
const current = computed(() => String(route.name ?? ''))
const sheet = ref(false)
function choose(a: { path: string; query?: Record<string, string> }) {
  sheet.value = false
  void go(a.path, a.query ?? { new: '1' })
}
function press(it: { name: string; path: string }) {
  if (it.name === 'add') {
    // one thing to add: straight to it; several: the sheet
    if (adds.value.length === 1) choose(adds.value[0])
    else sheet.value = true
  } else void root(it.path)
}
</script>

<template>
  <nav class="relative z-20 flex shrink-0 items-end border-t bg-background px-1" :style="{ paddingBottom: 'var(--sa-bottom)', height: 'calc(56px + var(--sa-bottom))' }" :aria-label="t('phone.tabs.main')">
    <template v-for="it in items" :key="it.name">
      <button v-if="it.name === 'add'" type="button" class="press relative flex flex-1 flex-col items-center pb-1.5" :aria-label="t('phone.tabs.addHint')" data-testid="add-button" @click="press(it)">
        <span :class="['glow -mt-5 grid h-14 w-14 place-items-center rounded-full bg-primary text-primary-foreground ring-4 ring-background transition-transform duration-200', sheet && 'rotate-45']"><Icon :name="it.icon" :size="26" /></span>
        <span class="mt-0.5 text-[11px] font-semibold text-primary">{{ it.title }}</span>
      </button>
      <button v-else type="button" class="press flex h-14 flex-1 flex-col items-center justify-center gap-0.5" :aria-current="current === it.name ? 'page' : undefined" @click="press(it)">
        <span :class="['relative grid h-7 w-12 place-items-center rounded-full transition-colors', current === it.name ? 'bg-primary/10 text-primary' : 'text-muted-foreground']">
          <Icon :name="it.icon" :size="20" />
          <span v-if="it.name === 'notifications' && notifs.unread" class="absolute right-3 top-0.5 grid h-4 min-w-4 place-items-center rounded-full bg-destructive px-1 text-[10px] font-bold text-white">{{ notifs.unread > 9 ? '9+' : notifs.unread }}</span>
        </span>
        <span :class="['text-[11px]', current === it.name ? 'font-semibold text-primary' : 'font-medium text-muted-foreground']">{{ it.title }}</span>
      </button>
    </template>
  </nav>
  <AddSheet :open="sheet" :items="adds" @close="sheet = false" @choose="choose" />
</template>
