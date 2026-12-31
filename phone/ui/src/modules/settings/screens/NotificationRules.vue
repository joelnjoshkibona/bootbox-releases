<script setup lang="ts">
import { toast } from '@/components/app/toast'
import { orgPath } from '@/app/lib/nav'
import { useMe } from '@/app/lib/session'
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import Empty from '@/components/ui/Empty.vue'
import Header from '@/components/ui/Header.vue'
import { Icon } from '@/components/ui/icon'
import ListState from '@/components/ui/ListState.vue'
import Sheet from '@/components/ui/Sheet.vue'
import Toggle from '@/components/ui/Toggle.vue'
import { CHANNELS, channelWords, rulesApi, sendsBy, type Rule } from './organization'
import { NotSavedYet } from '@/app/lib/held'

/*
 * Settings › Notification rules (prototype NotifRules; website Notifications › Rules, Notifications.manage): every
 * notification the platform sends, how it goes out and who else follows it, each with its switch. Switching one is for
 * this organization only; sign-in and account messages are always on. A rule opens a sheet with what it is, who gets it
 * and by which channels, and its switch. Which channels a rule uses is the platform's, the same in every organization,
 * and the followers are kept on the website, so the sheet shows them; each user picks their own channels in Alerts and
 * reminders.
 */
const { t } = useI18n()
const { can } = useMe()
const rules = ref<Rule[]>([])
const loading = ref(true)
const failed = ref(false)
const busy = ref<string | null>(null)
const openKey = ref<string | null>(null)
const open = computed(() => rules.value.find((r) => r.key === openKey.value) ?? null)
const canManage = computed(() => can('Notifications.manage'))

async function load() {
  loading.value = true
  failed.value = false
  try {
    rules.value = await rulesApi.list()
  } catch {
    failed.value = true
  } finally {
    loading.value = false
  }
}
onMounted(load)

async function flip(rule: Rule, on: boolean) {
  if (rule.always_on || busy.value) return
  const before = rule.on
  rule.on = on
  busy.value = rule.key
  try {
    await rulesApi.set(rule.key, on)
    toast(on ? t('orgSettings.rules.on') : t('orgSettings.rules.off'), rule.label, on ? 'Bell' : 'BellOff')
  } catch (e) {
    rule.on = before
    if (!(e instanceof NotSavedYet)) toast(t('orgSettings.rules.failed'), rule.label, 'CircleAlert')
  } finally {
    busy.value = null
  }
}
const followers = (r: Rule) => r.followers.map((f) => f.name).join(', ')
const line = (r: Rule) => [r.followers.length ? t('orgSettings.rules.alsoTells', { list: followers(r) }) : '', channelWords(r, t)].filter(Boolean).join(' · ')
</script>

<template>
  <div class="flex min-h-0 flex-1 flex-col">
    <Header :title="t('orgSettings.rules.title')" pushed hide-search :parent="orgPath('/settings')" />
    <div v-if="!canManage" class="scroll min-h-0 flex-1 overflow-y-auto"><Empty icon="Lock" :title="t('phone.system.noAccess')" :text="t('phone.system.noAccessText')" /></div>
    <div v-else class="scroll min-h-0 flex-1 overflow-y-auto">
      <div class="space-y-3 p-3 pb-8" data-testid="notification-rules">
        <p class="px-1 text-sm text-muted-foreground">{{ t('orgSettings.rules.intro', { page: t('notifications.settings') }) }}</p>
        <ListState :loading="loading" :failed="failed" :empty="!rules.length" empty-icon="BellOff" :empty-title="t('orgSettings.rules.empty')" :failed-text="t('orgSettings.rules.loadFailed')" @retry="load">
          <div class="divide-y overflow-hidden rounded-xl border bg-card">
            <div v-for="r in rules" :key="r.key" class="flex items-center gap-3 pr-4" :data-rule="r.key">
              <button type="button" class="press flex min-w-0 flex-1 items-center gap-3 py-3 pl-4 text-left" @click="openKey = r.key">
                <span class="min-w-0 flex-1"><span :class="['block text-sm font-medium', r.on ? '' : 'text-muted-foreground']">{{ r.label }}</span><span class="block text-xs text-muted-foreground">{{ line(r) }}</span></span>
                <Icon name="ChevronRight" :size="16" class="shrink-0 text-muted-foreground/60" />
              </button>
              <Toggle :model-value="r.on" :locked="r.always_on || busy === r.key" :label="r.always_on ? t('orgSettings.rules.alwaysOnLabel', { name: r.label }) : t('orgSettings.rules.switch', { name: r.label })" @update:model-value="flip(r, $event)" />
            </div>
          </div>
        </ListState>
      </div>
    </div>

    <Sheet :open="!!open" :title="open?.label ?? ''" :sub="t('orgSettings.rules.forThis')" @close="openKey = null">
      <div v-if="open" class="space-y-4 px-4 pb-4" data-testid="rule-sheet">
        <p v-if="open.description" class="text-sm text-muted-foreground">{{ open.description }}</p>
        <div class="flex items-center gap-3 rounded-xl border px-3.5 py-3">
          <span class="min-w-0 flex-1"><span class="block text-sm font-medium">{{ open.always_on ? t('orgSettings.rules.alwaysOn') : open.on ? t('orgSettings.rules.sent') : t('orgSettings.rules.notSent') }}</span><span class="block text-xs text-muted-foreground">{{ open.always_on ? t('orgSettings.rules.alwaysOnWhy') : t('orgSettings.rules.onlyHere') }}</span></span>
          <Toggle :model-value="open.on" :locked="open.always_on || busy === open.key" :label="t('orgSettings.rules.switch', { name: open.label })" @update:model-value="flip(open, $event)" />
        </div>
        <div>
          <p class="mb-1.5 text-[11px] font-semibold uppercase tracking-wider text-muted-foreground">{{ t('orgSettings.rules.who') }}</p>
          <div class="divide-y overflow-hidden rounded-xl border">
            <div class="flex items-center gap-3 px-3.5 py-2.5 text-sm"><Icon name="UserCheck" :size="17" class="text-muted-foreground" /><span class="min-w-0 flex-1">{{ t('orgSettings.rules.always') }}</span></div>
            <div v-for="f in open.followers" :key="f.type + f.name" class="flex items-center gap-3 px-3.5 py-2.5 text-sm"><Icon :name="f.type === 'role' ? 'Shield' : 'User'" :size="17" class="text-muted-foreground" /><span class="min-w-0 flex-1">{{ f.name }}</span><span class="text-xs text-muted-foreground">{{ f.type === 'role' ? t('orgSettings.rules.role') : t('orgSettings.rules.user') }}</span></div>
          </div>
        </div>
        <div>
          <p class="mb-1.5 text-[11px] font-semibold uppercase tracking-wider text-muted-foreground">{{ t('orgSettings.rules.by') }}</p>
          <div class="divide-y overflow-hidden rounded-xl border">
            <div class="flex items-center gap-3 px-3.5 py-2.5"><Icon name="Bell" :size="17" class="text-muted-foreground" /><span class="min-w-0 flex-1 text-sm">{{ t('notifications.channels.in_app') }} <span class="text-xs text-muted-foreground">· {{ t('orgSettings.rules.inAppAlways') }}</span></span><Icon name="Check" :size="17" class="text-primary" /></div>
            <div v-for="[c, icon] in CHANNELS" :key="c" class="flex items-center gap-3 px-3.5 py-2.5" :data-channel="c">
              <Icon :name="icon" :size="17" class="text-muted-foreground" /><span class="min-w-0 flex-1 text-sm">{{ t(`notifications.channels.${c}`) }}</span>
              <span v-if="sendsBy(open, c)" class="flex items-center gap-1 text-xs font-medium text-primary"><Icon name="Check" :size="15" />{{ t('orgSettings.rules.used') }}</span><span v-else class="text-xs text-muted-foreground">{{ t('orgSettings.rules.notUsed') }}</span>
            </div>
          </div>
          <p class="mt-2 text-xs text-muted-foreground">{{ t('orgSettings.rules.channelsNote', { page: t('notifications.settings') }) }}</p>
        </div>
      </div>
    </Sheet>
  </div>
</template>
