<script setup lang="ts">
import { useAuthStore } from '@/app/stores/auth'
import { EmptyState, Skeleton } from '@/components/app/states'
import { toast } from '@/components/app/toast'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Icon } from '@/components/ui/icon'
import { Switch } from '@/components/ui/switch'
import { onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { rulesApi, type Rule } from '@/modules/notifications/pages/notificationsAdmin'
import { NotSavedYet } from '@/app/lib/held'

/*
 * Notifications > Rules (prototype NotificationsPage, tab rules; Notifications.manage): every notification the
 * platform sends, the channels it goes out on and who follows it, switched on or off for this organization only.
 * Sign-in and account messages are always on.
 */
const { t } = useI18n()
const auth = useAuthStore()
const rules = ref<Rule[] | null>(null)
const failed = ref(false)
const busy = ref<string | null>(null)

async function load() {
  failed.value = false
  try {
    rules.value = await rulesApi.list()
  } catch {
    failed.value = true
    rules.value = []
  }
}
onMounted(load)

async function set(rule: Rule, on: boolean) {
  const before = rule.on
  rule.on = on
  busy.value = rule.key
  try {
    await rulesApi.set(rule.key, on)
    toast(on ? t('notifications.rules.on') : t('notifications.rules.off'), rule.label, on ? 'Bell' : 'BellOff')
  } catch (e) {
    rule.on = before
    if (!(e instanceof NotSavedYet)) toast(t('notifications.failed'), { tone: 'danger', icon: 'CircleAlert' })
  } finally {
    busy.value = null
  }
}
const followers = (r: Rule) => r.followers.map((f) => f.name).join(', ')
</script>

<template>
  <div class="grid gap-3" data-testid="notification-rules">
    <p class="text-sm text-muted-foreground">{{ t('notifications.rules.intro') }}</p>
    <Skeleton v-if="rules === null" />
    <div v-else-if="failed" class="grid justify-items-center gap-2 rounded-xl border border-dashed p-8 text-center" role="alert">
      <p class="flex items-center gap-2 text-sm text-destructive"><Icon name="CircleAlert" :size="15" />{{ t('notifications.rules.failed') }}</p>
      <Button variant="outline" size="sm" @click="load">{{ t('notifications.retry') }}</Button>
    </div>
    <EmptyState v-else-if="!rules.length" icon="BellOff" :title="t('notifications.rules.empty')" />
    <Card v-else class="overflow-hidden">
      <ul class="divide-y">
        <li v-for="r in rules" :key="r.key" class="flex flex-wrap items-center gap-3 px-4 py-3" :data-rule="r.key">
          <span class="min-w-0 flex-1">
            <span class="block text-sm font-medium">{{ r.label }}</span>
            <span v-if="r.description" class="block text-xs text-muted-foreground">{{ r.description }}</span>
            <span v-if="r.followers.length" class="block text-xs text-muted-foreground">{{ t('notifications.rules.alsoTells', { list: followers(r) }) }}</span>
          </span>
          <span class="flex flex-wrap gap-1">
            <Badge v-for="c in r.channels" :key="c" variant="outline">{{ t(`notifications.channels.${c === 'inapp' ? 'in_app' : c}`) }}</Badge>
          </span>
          <span v-if="r.always_on" class="flex items-center gap-1 text-xs text-muted-foreground"><Icon name="Lock" :size="13" />{{ t('notifications.rules.alwaysOn') }}</span>
          <Switch v-else :model-value="r.on" :disabled="busy === r.key || !auth.can('Notifications.manage')" :aria-label="t('notifications.rules.switch', { name: r.label })" @update:model-value="set(r, $event)" />
        </li>
      </ul>
    </Card>
  </div>
</template>
