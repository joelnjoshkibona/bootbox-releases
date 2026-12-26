<script setup lang="ts">
import { go } from '@/app/lib/nav'
import { useMe } from '@/app/lib/session'
import { connection } from '@/app/lib/connection'
import { computed, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { Icon } from '@/components/ui/icon'
import Empty from '@/components/ui/Empty.vue'
import Header from '@/components/ui/Header.vue'
import ListState from '@/components/ui/ListState.vue'
import Pill from '@/components/ui/Pill.vue'
import RowsCard from '@/components/ui/RowsCard.vue'
import SystemFab from '@/components/ui/SystemFab.vue'
import LocationSheet from './LocationSheet.vue'
import { inTreeOrder, locationsApi, typeIcon, typeName, type TreeRow, type TypeOption } from './locations'

/*
 * Locations (prototype LocationsList): every location this user reaches in one card, the organization first and each
 * location under the one it sits in, its type, code and how many users are assigned there; Inactive ones say so. The
 * search finds one by name or code. A row opens its page; the round button makes a new one (Locations.create).
 */
const { t, te } = useI18n()
const { can } = useMe()

const rows = ref<TreeRow[]>([])
const loading = ref(true)
const failed = ref(false)
const q = ref('')
const types = ref<TypeOption[]>([])
const making = ref(false)

async function load() {
  loading.value = true
  failed.value = false
  try {
    rows.value = await locationsApi.tree()
  } catch {
    failed.value = true
  } finally {
    loading.value = false
  }
}
onMounted(() => void load())
watch(() => connection.reloads, () => void load())

async function startNew() {
  making.value = true
  if (!types.value.length) types.value = await locationsApi.types().catch(() => [])
}

const shown = computed(() => inTreeOrder(rows.value, q.value))
const line = (r: TreeRow) => [typeName(r.type, te, t), r.code, t('locations.usersCount', { n: r.users_count }, r.users_count)].filter(Boolean).join(' · ')
</script>

<template>
  <div class="relative flex min-h-0 flex-1 flex-col">
    <Header :title="t('locations.title')" />
    <div v-if="!can('Locations.list')" class="scroll min-h-0 flex-1 overflow-y-auto"><Empty icon="Lock" :title="t('phone.system.noAccess')" :text="t('phone.system.noAccessText')" /></div>
    <div v-else class="scroll min-h-0 flex-1 overflow-y-auto">
      <div class="space-y-3 p-3 pb-20" data-testid="locations">
        <label v-if="rows.length > 1" class="flex h-11 items-center gap-2.5 rounded-xl border bg-card px-3.5"><Icon name="Search" :size="18" class="text-muted-foreground" /><input v-model="q" type="search" class="min-w-0 flex-1 bg-transparent text-[15px] outline-none" :placeholder="t('locations.search')" :aria-label="t('locations.search')" /></label>
        <ListState :loading="loading" :failed="failed" :empty="!shown.length" empty-icon="MapPin" :empty-title="q.trim() ? t('locations.noMatch') : t('locations.empty')" :failed-text="t('locations.loadFailed')" @retry="load">
          <RowsCard>
            <button v-for="p in shown" :key="p.row.uuid" type="button" class="press flex w-full items-center gap-3 py-2.5 pr-3.5 text-left" :style="{ paddingLeft: `${14 + Math.min(p.depth, 4) * 16}px` }" :data-location="p.row.code" @click="go(`/locations/${p.row.uuid}`)">
              <span :class="['grid h-9 w-9 shrink-0 place-items-center rounded-lg', p.row.is_root ? 'bg-primary/10 text-primary' : 'bg-muted text-muted-foreground']"><Icon :name="typeIcon(p.row.type, p.row.type_code)" :size="18" /></span>
              <span class="min-w-0 flex-1"><span class="block break-words text-sm font-medium">{{ p.row.name }}</span><span class="block break-words text-xs text-muted-foreground">{{ line(p.row) }}</span></span>
              <Pill v-if="p.row.status === 'inactive'">{{ t('locations.status.inactive') }}</Pill>
              <Icon name="ChevronRight" :size="16" class="shrink-0 text-muted-foreground/60" />
            </button>
          </RowsCard>
        </ListState>
      </div>
    </div>
    <SystemFab v-if="can('Locations.create')" icon="Plus" :label="t('locations.new')" data-testid="location-new" @click="startNew" />
    <LocationSheet :open="making" :location="null" :tree="rows" :types="types" @close="making = false" @created="(uuid) => go(`/locations/${uuid}`)" />
  </div>
</template>
