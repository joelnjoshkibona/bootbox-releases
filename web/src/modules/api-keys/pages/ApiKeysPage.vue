<script setup lang="ts">
import { intl } from '@/app/i18n'
import { EmptyState, NoAccess, Skeleton } from '@/components/app/states'
import { ActionConfirmDialog } from '@/components/app/record-actions'
import { toast } from '@/components/app/toast'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Icon } from '@/components/ui/icon'
import { openModal } from '@/app/composables/useModal'
import { usePageTitle } from '@/app/composables/usePageTitle'
import { useAuthStore } from '@/app/stores/auth'
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { apiKeysClient, type ApiKey } from '@/modules/api-keys/pages/client'
import NewKeyDialog from '@/modules/api-keys/pages/NewKeyDialog.vue'

/*
 * /:org/api-keys (the avatar menu): the user's API keys (every key in the organization with ApiKeys.manageAll),
 * newest first: name, how it starts, what it can do, last used, expiry. New key shows the key once; Revoke asks first.
 */
const { t, locale } = useI18n()
const auth = useAuthStore()
usePageTitle(() => t('apiKeys.title'))

const keys = ref<ApiKey[] | null>(null)
const scopes = ref<string[]>([])
const all = ref(false)
const failed = ref(false)
const canList = computed(() => auth.can('ApiKeys.list'))
const canCreate = computed(() => !auth.viewAs && auth.can('ApiKeys.create'))
const canRevoke = computed(() => !auth.viewAs && auth.can('ApiKeys.delete'))

async function load() {
  failed.value = false
  try {
    const r = await apiKeysClient.list()
    keys.value = r.keys
    scopes.value = r.scopes
    all.value = r.all
  } catch {
    failed.value = true
    keys.value = []
  }
}
onMounted(() => canList.value && void load())

const day = (iso: string | null) => (iso ? new Date(iso).toLocaleDateString(intl(locale.value), { day: 'numeric', month: 'short', year: 'numeric' }) : t('apiKeys.columns.never'))

function newKey() {
  openModal(NewKeyDialog, { scopes: scopes.value, onMade: () => void load() })
}
function revoke(key: ApiKey) {
  openModal(ActionConfirmDialog, {
    label: t('apiKeys.revoke'),
    icon: 'KeyRound',
    name: key.name,
    danger: true,
    run: async () => {
      await apiKeysClient.revoke(key.uuid)
      toast(t('apiKeys.revoked'), key.name, 'KeyRound')
      await load()
    },
  })
}
</script>

<template>
  <NoAccess v-if="!canList" permission="ApiKeys.list" :page="t('apiKeys.title')" />
  <div v-else class="page-wide grid grid-cols-[minmax(0,1fr)] gap-4">
    <div class="flex flex-wrap items-start gap-3">
      <div class="min-w-0 flex-1">
        <h2 class="text-xl font-semibold tracking-tight sm:text-2xl">{{ t('apiKeys.title') }}</h2>
        <p class="text-sm text-muted-foreground">{{ all ? t('apiKeys.all') : t('apiKeys.subtitle') }}</p>
      </div>
      <!-- the routes open to keys come with the list: New key waits for them, or its dialog would say there are none -->
      <Button v-if="canCreate" size="sm" :disabled="canList && keys === null" data-testid="api-keys-new" @click="newKey"><Icon name="Plus" :size="15" />{{ t('apiKeys.new') }}</Button>
    </div>
    <div v-if="keys === null" class="grid gap-3" role="status"><Skeleton class="h-20 w-full" /><Skeleton class="h-20 w-full" /></div>
    <EmptyState v-else-if="failed" variant="list" icon="TriangleAlert" :title="t('apiKeys.failed')" />
    <EmptyState v-else-if="!keys.length" variant="list" icon="KeyRound" :title="t('apiKeys.empty')" :description="t('apiKeys.emptyHelp')" />
    <ul v-else class="grid gap-3" data-testid="api-keys">
      <li v-for="k in keys" :key="k.uuid">
        <Card class="grid gap-2 p-4 sm:grid-cols-[1fr_auto] sm:items-start">
          <div class="grid min-w-0 gap-1.5">
            <div class="flex flex-wrap items-center gap-2">
              <span class="font-semibold">{{ k.name }}</span>
              <Badge :variant="k.status === 'active' ? 'secondary' : 'outline'">{{ t(`apiKeys.status.${k.status}`) }}</Badge>
              <span v-if="all && k.user" class="text-xs text-muted-foreground">{{ t('apiKeys.columns.user') }}: {{ k.user.name }}</span>
            </div>
            <p class="text-xs text-muted-foreground"><span class="font-mono">{{ k.prefix }}…</span></p>
            <div class="flex flex-wrap gap-1">
              <Badge v-for="s in k.scopes" :key="s" variant="outline" class="font-mono text-[11px]">{{ s }}</Badge>
              <span v-if="!k.scopes.length" class="text-xs text-muted-foreground">{{ t('apiKeys.columns.noScope') }}</span>
            </div>
            <p class="text-xs text-muted-foreground">{{ t('apiKeys.columns.lastUsed') }}: {{ day(k.last_used_at) }} · {{ t('apiKeys.columns.expires') }}: {{ day(k.expires_at) }}</p>
          </div>
          <Button v-if="canRevoke" variant="outline" size="sm" @click="revoke(k)"><Icon name="KeyRound" :size="14" />{{ t('apiKeys.revoke') }}</Button>
        </Card>
      </li>
    </ul>
  </div>
</template>
