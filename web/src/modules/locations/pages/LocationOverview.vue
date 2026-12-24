<script setup lang="ts">
import { locationsClient } from '@/modules/locations/pages/lib'
import { Avatar } from '@/components/app/avatar'
import { KpiTile } from '@/components/app/kpi-tile'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Icon } from '@/components/ui/icon'
import { onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { activityEntry } from '@/modules/locations/pages/activity'
import { typeIcon, type LocationView } from '@/modules/locations/pages/lib'

/* Overview tab (prototype LocationPage OVERVIEW): KPIs, team here, children and recent activity. */
const props = defineProps<{ loc: LocationView; uuid: string }>()
const emit = defineEmits<{ tab: [key: string]; open: [uuid: string] }>()
const { t } = useI18n()

const recent = ref<ReturnType<typeof activityEntry>[]>([])
async function loadActivity() {
  try {
    const res = await locationsClient().activity(props.uuid, 1, 4)
    recent.value = (res.data ?? []).map(activityEntry)
  } catch {
    recent.value = []
  }
}
onMounted(loadActivity)
watch(() => props.uuid, loadActivity)

</script>

<template>
  <div class="grid grid-cols-2 gap-2 [&>*]:min-w-0">
    <KpiTile :label="t('locations.overview.users')" icon="Users" :value="loc.counts.users_total" :hint="t('locations.overview.assignedHere', { n: loc.counts.users_here })" />
    <KpiTile :label="t('locations.overview.below')" icon="MapPin" :value="loc.counts.descendants" :hint="t('locations.overview.directly', { name: loc.name })" :delay="60" />
  </div>

  <div class="grid grid-cols-1 gap-3 lg:grid-cols-2 [&>*]:min-w-0">
    <Card class="kpi" style="animation-delay: 260ms">
      <div class="p-4">
        <div class="flex items-center justify-between">
          <h3 class="text-sm font-semibold">{{ t('locations.overview.team') }}</h3>
          <Button variant="ghost" size="sm" class="-mr-2 h-7" @click="emit('tab', 'users')">{{ t('locations.overview.all') }}<Icon name="ChevronRight" :size="13" /></Button>
        </div>
        <ul v-if="loc.team.length" class="mt-2 grid gap-2">
          <li v-for="p in loc.team" :key="p.uuid" class="flex items-center gap-2.5">
            <Avatar :name="p.name" />
            <div class="min-w-0 flex-1">
              <p class="truncate text-sm font-medium">{{ p.name }}<Icon v-if="p.is_primary" name="Star" :size="11" class="ml-1 inline text-warning" fill="currentColor" :aria-label="t('locations.users.primary')" /></p>
              <p class="truncate text-xs text-muted-foreground">{{ p.roles.length ? p.roles.join(', ') : t('locations.overview.mainRoleOnly', { role: p.main_role ?? '' }) }}</p>
            </div>
          </li>
        </ul>
        <p v-else class="mt-4 text-sm text-muted-foreground">{{ t('locations.overview.noTeam') }}</p>
      </div>
    </Card>
    <Card class="kpi" style="animation-delay: 340ms">
      <div class="p-4">
        <h3 class="text-sm font-semibold">{{ t('locations.overview.recent') }}</h3>
        <ol v-if="recent.length" class="mt-2 grid gap-3">
          <li v-for="(e, i) in recent" :key="i" class="flex gap-3">
            <span class="grid h-7 w-7 shrink-0 place-items-center rounded-full bg-muted text-muted-foreground"><Icon :name="e.icon ?? 'Pencil'" :size="13" /></span>
            <div class="min-w-0 text-sm"><p class="font-medium">{{ e.what }}</p><p class="text-xs text-muted-foreground">{{ e.who }} · {{ e.when }}</p></div>
          </li>
        </ol>
        <p v-else class="mt-4 text-sm text-muted-foreground">{{ t('locations.overview.noActivity') }}</p>
      </div>
    </Card>
    <Card v-if="loc.children.length" class="kpi" style="animation-delay: 300ms">
      <div class="p-4">
        <h3 class="text-sm font-semibold">{{ t('locations.overview.under', { name: loc.name }) }}</h3>
        <ul class="mt-2 divide-y">
          <li v-for="k in loc.children" :key="k.uuid">
            <button type="button" class="flex min-h-10 w-full items-center gap-2.5 py-2 text-left hover:bg-muted/40" @click="emit('open', k.uuid)">
              <span class="grid h-7 w-7 place-items-center rounded-md bg-primary/10 text-primary"><Icon :name="typeIcon(k.type_code)" :size="13" /></span>
              <span class="min-w-0 flex-1"><span class="block truncate text-sm font-medium">{{ k.name }}</span><span class="tnum block text-xs text-muted-foreground">{{ t('locations.overview.childMeta', { users: k.users_count }) }}</span></span>
              <span :class="['h-2 w-2 rounded-full', k.status === 'active' ? 'bg-c1' : 'bg-muted-foreground/60']"></span>
              <Icon name="ChevronRight" :size="14" class="text-muted-foreground" />
            </button>
          </li>
        </ul>
      </div>
    </Card>
  </div>
</template>
