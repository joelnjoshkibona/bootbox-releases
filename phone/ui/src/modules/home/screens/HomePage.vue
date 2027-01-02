<script setup lang="ts">
import { intl } from '@/app/i18n'
import { Icon } from '@/components/ui/icon'
import { api } from '@/app/lib/api'
import { payload } from '@/app/lib/payload'
import { connection } from '@/app/lib/connection'
import { backend, has, type HomeFigure } from '@/app/backend'
import { useNotificationsStore } from '@/app/stores/notifications'
import { useOrgStore } from '@/app/stores/org'
import { alertsOnHome } from '@/app/product'
import type { RequestRow, InboxExtra } from '@/modules/approvals/pages/approvals'
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { go, hasPage } from '@/app/lib/nav'
import { useMe } from '@/app/lib/session'
import { useWaiting } from '@/app/lib/waiting'
import Header from '@/components/ui/Header.vue'
import { waitingItems } from '@/modules/approvals/screens/waitingItems'
import SyncLine from '@/app/sync/SyncLine.vue'
import { collectHomeActions, collectHomeCards, collectHomeFigures, hasModule } from '@/app/modules'
import HomeFigureCard from './HomeFigureCard.vue'
import HomeSection from './HomeSection.vue'
import { ON_PHONE } from '@/app/lib/thisPhone'

/*
 * Home (prototype Home), from the top: the greeting on the colored top; figures (the server's and the modules' own) and
 * what is kept on this phone; four round buttons, the modules' before the platform's; what waits for this user's decision
 * (when Approvals is on and they may act) or the requests they sent; the modules' own cards. Each part shows only when
 * there is something in it for this user. A product adds to it from its module.ts: `homeFigures`, `homeActions`, `homeCards`.
 */
const { t, locale } = useI18n()
const { auth, name, can } = useMe()
const orgs = useOrgStore()
const notifs = useNotificationsStore()
const bell = computed(() => hasModule('Notifications') && alertsOnHome())
const { setWaiting } = useWaiting()

const approver = computed(() => can('Requests.act'))
const hour = new Date().getHours()
const greeting = computed(() => t(hour < 12 ? 'dashboard.greeting.morning' : hour < 17 ? 'dashboard.greeting.afternoon' : 'dashboard.greeting.evening'))
const firstName = computed(() => (auth.viewAs?.name ?? name.value).split(' ')[0])
const today = computed(() => new Date().toLocaleDateString(intl(locale.value), { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric' }))

const waiting = reactive<{ rows: RequestRow[]; total: number; state: 'loading' | 'ok' | 'failed' }>({ rows: [], total: 0, state: 'loading' })
async function loadWaiting() {
  waiting.state = 'loading'
  try {
    const scope = approver.value ? 'waiting' : 'mine'
    const res = payload<{ data: RequestRow[] } & InboxExtra>(await api('/requests/list', { query: { params: { page: 1, per_page: 20, sort: 'created_at', order: 'desc', scope } } }))
    waiting.rows = approver.value ? res.data : res.data.filter((r) => r.status === 'submitted' || r.status === 'in_review')
    waiting.total = approver.value ? (res.counts?.waiting ?? res.data.length) : waiting.rows.length
    if (approver.value) setWaiting(waiting.total)
    waiting.state = 'ok'
  } catch {
    waiting.state = 'failed'
  }
}
const approvals = computed(() => has('approvals') && hasModule('Approvals') && can('Requests.list'))
/* the figures: the modules' own are read on this phone, the server's when there is one; one that cannot be read is left out */
const figures = ref<HomeFigure[]>([])
async function loadFigures() {
  const own = collectHomeFigures().filter((f) => !f.perm || can(f.perm))
  const [mine, server] = await Promise.all([
    Promise.all(own.map((f) => f.read().then((v) => ({ key: f.key, label: t(f.label), icon: f.icon, ...v }), () => null))),
    ON_PHONE || !backend().figures ? [] : backend().figures!().catch(() => figures.value.filter((f) => !own.some((o) => o.key === f.key))),
  ])
  figures.value = [...mine.filter((f) => f !== null), ...server]
}
function loadAll() {
  void loadFigures()
  if (approvals.value) void loadWaiting()
}
onMounted(loadAll)
watch(() => connection.reloads, loadAll)
const items = computed(() => waitingItems(waiting.rows, true, hasPage))
const openWaiting = () => go('/approvals', approver.value ? undefined : { tab: 'mine' })

const actions = computed(() =>
  [
    ...collectHomeActions().map((a) => ({ id: a.key, icon: a.icon, perm: a.perm, label: t(a.title), run: () => go(a.path, a.query) })),
    { id: 'notifications', icon: 'Bell', module: 'Notifications', label: t('phone.tabs.alerts'), run: () => go('/notifications') },
    { id: 'users', icon: 'Users', module: 'Users', perm: 'Users.list', label: t('users.title'), run: () => go('/users') },
    { id: 'settings', icon: 'Settings', module: 'Settings', perm: 'Settings.list', label: t('settingsPage.menu'), run: () => go('/settings') },
    { id: 'profile', icon: 'UserRound', label: t('phone.home.profile'), run: () => go('/profile') },
  ]
    .filter((a: { module?: string; perm?: string }) => (!a.module || hasModule(a.module)) && (!a.perm || can(a.perm)))
    .slice(0, 4),
)
const orgName = computed(() => orgs.current?.name ?? '')
/** The modules' own cards (a product's "my work"), for the users who may see them. */
const cards = computed(() => collectHomeCards().filter((c) => !c.perm || can(c.perm)))
</script>

<template>
  <div class="flex min-h-0 flex-1 flex-col">
    <Header :title="t('phone.tabs.home')">
      <template v-if="bell" #right><button type="button" class="press relative grid h-9 w-9 place-items-center rounded-full" :aria-label="notifs.unread ? t('phone.home.alertsUnread', { n: notifs.unread }) : t('phone.tabs.alerts')" data-testid="home-bell" @click="go('/notifications')"><Icon name="Bell" :size="21" /><span v-if="notifs.unread" class="absolute right-0 top-0 grid h-4 min-w-4 place-items-center rounded-full bg-destructive px-1 text-[10px] font-bold text-white" aria-hidden="true">{{ notifs.unread > 9 ? '9+' : notifs.unread }}</span></button></template>
    </Header>
    <div class="scroll min-h-0 flex-1 overflow-y-auto" data-testid="home">
      <!-- the first cards overlap the top's lower edge -->
      <div class="top px-4 pb-14 pt-4">
        <p class="text-xs text-white/75">{{ auth.viewAs ? t('dashboard.asSees', { name: auth.viewAs.name }) : orgName }} · {{ today }}</p>
        <h2 class="mt-0.5 break-words text-xl font-bold leading-tight tracking-tight">{{ ON_PHONE ? greeting : t('dashboard.hello', { greeting, name: firstName }) }}</h2>
      </div>
      <div class="relative -mt-10 px-3 pb-6">
        <div v-if="figures.length" class="mb-3 grid grid-cols-2 gap-3" data-testid="home-figures"><HomeFigureCard v-for="f in figures" :key="f.key" :figure="f" /></div>
        <div class="grid grid-cols-4 gap-2">
          <button v-for="a in actions" :key="a.id" type="button" class="press rise flex min-h-[88px] min-w-0 flex-col items-center gap-2 rounded-xl border bg-card px-1 py-3 text-center" :data-testid="`quick-${a.id}`" @click="a.run()">
            <span class="glow grid h-10 w-10 shrink-0 place-items-center rounded-full bg-primary text-primary-foreground"><Icon :name="a.icon" :size="19" /></span>
            <span class="max-w-full break-words text-xs font-semibold leading-tight">{{ a.label }}</span>
          </button>
        </div>
        <SyncLine />
        <template v-if="approvals">
          <div v-if="waiting.state === 'loading' && !waiting.total" class="skel mt-4 h-[74px] rounded-xl"></div>
          <template v-else-if="waiting.total">
            <HomeSection :title="approver ? t('phone.home.waitingN', { n: waiting.total }, waiting.total) : t('phone.home.askedN', { n: waiting.total }, waiting.total)" :link="t('phone.home.seeAll')" @link="openWaiting()" />
            <div class="overflow-hidden rounded-xl border bg-card" data-testid="home-waiting">
              <button v-for="(w, i) in items.slice(0, 3)" :key="w.key" type="button" :class="['press flex w-full items-center gap-3 px-4 py-3 text-left', i ? 'border-t' : '']" @click="go(`/approvals/${w.key}`)">
                <span :class="['grid h-9 w-9 shrink-0 place-items-center rounded-lg', approver ? 'bg-warning/15 text-warning' : 'bg-muted text-muted-foreground']"><Icon :name="w.icon" :size="18" /></span>
                <span class="min-w-0 flex-1"><span class="block break-words text-sm font-medium leading-snug">{{ w.label }}</span><span class="block break-words text-xs text-muted-foreground">{{ w.sub }}</span></span>
                <Icon name="ChevronRight" :size="18" class="shrink-0 text-muted-foreground" />
              </button>
            </div>
          </template>
          <div v-else-if="waiting.state === 'failed'" class="mt-4 flex items-center justify-between rounded-xl border border-destructive/30 bg-destructive/10 p-4 text-sm text-destructive" role="alert"><span>{{ t('phone.common.loadFailed') }}</span><button type="button" class="press h-8 px-2 font-semibold underline" @click="loadWaiting">{{ t('phone.common.retry') }}</button></div>
        </template>
        <component :is="c.component" v-for="c in cards" :key="c.key" />
      </div>
    </div>
  </div>
</template>
