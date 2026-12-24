<script setup lang="ts">
import { useListQuery } from '@/app/composables/useListQuery'
import { useAuthStore } from '@/app/stores/auth'
import { ListCard, ListRows, type ListColumn } from '@/components/app/list-card'
import { RecordLink } from '@/components/app/record-link'
import { EmptyState, Skeleton } from '@/components/app/states'
import { Button } from '@/components/ui/button'
import { Icon } from '@/components/ui/icon'
import { Sheet } from '@/components/ui/sheet'
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { grantingRoles, holders, type GrantingRole, type Holder, type PermissionRow } from '@/modules/permissions/pages/permissions'

/*
 * /:org/permissions (prototype PermissionsPage in parts_system.js): every permission in words, with its name and
 * module, how many of the organization's roles grant it and how many users hold it. Opening one lists the roles that
 * grant it (links) and the users who hold it. Permissions are granted through roles, never here.
 */
const { t } = useI18n()
const auth = useAuthStore()

const LS = useListQuery<PermissionRow>('/permissions/list', {
  noun: t('permissions.noun'),
  sorts: [
    { value: 'module', label: t('permissions.sorts.module') },
    { value: 'title', label: t('permissions.sorts.title') },
    { value: 'name', label: t('permissions.sorts.name') },
  ],
  defaultSort: 'module',
  defaultOrder: 'asc',
  perPage: 50,
})

const columns = computed<ListColumn<PermissionRow>[]>(() => [
  { key: 'title', label: t('permissions.columns.permission'), identity: true, priority: 1, min: 240, sort: 'title', text: (p) => p.title || p.name },
  { key: 'name', label: t('permissions.columns.name'), priority: 4, min: 170, fold: 'badge', sort: 'name', text: (p) => p.name, variant: () => 'outline' },
  { key: 'module', label: t('permissions.columns.module'), priority: 3, min: 130, fold: 'meta', sort: 'module', text: (p) => p.module },
  { key: 'roles', label: t('permissions.columns.roles'), priority: 2, min: 90, fold: 'meta', text: (p) => t('permissions.rolesCount', { n: p.roles_count }, p.roles_count) },
  { key: 'users', label: t('permissions.columns.users'), priority: 2, min: 90, fold: 'meta', text: (p) => t('permissions.usersCount', { n: p.users_count }, p.users_count) },
])

/* The details sheet: the roles that grant it and the users who hold it. */
const open = ref<PermissionRow | null>(null)
const roles = ref<GrantingRole[] | null>(null)
const users = ref<Holder[] | null>(null)
const failed = ref(false)
const canSeeUsers = computed(() => auth.can('UserLocations.list'))
let ctrl: AbortController | null = null
watch(open, async (p) => {
  ctrl?.abort()
  roles.value = users.value = null
  failed.value = false
  if (!p) return
  ctrl = new AbortController()
  const signal = ctrl.signal
  try {
    const [r, u] = await Promise.all([grantingRoles(p.uuid, signal), canSeeUsers.value ? holders(p.uuid, signal) : Promise.resolve([])])
    if (signal.aborted) return
    roles.value = r
    users.value = u
  } catch {
    if (!signal.aborted) failed.value = true
  }
})
const filtered = computed(() => LS.activeCount.value > 0 || !!LS.search.value)
</script>

<template>
  <div class="page-wide grid grid-cols-[minmax(0,1fr)] gap-4">
    <div class="flex items-center gap-3">
      <span class="grid h-11 w-11 shrink-0 place-items-center rounded-lg bg-primary/10 text-primary"><Icon name="KeyRound" :size="20" /></span>
      <div class="min-w-0">
        <h2 class="text-xl font-semibold tracking-tight sm:text-2xl">{{ t('permissions.title') }}</h2>
        <p class="text-sm text-muted-foreground">{{ t('permissions.subtitle') }}</p>
      </div>
    </div>

    <div v-if="LS.error.value && !LS.rows.value.length" class="grid justify-items-center gap-2 rounded-xl border border-dashed p-10 text-center" role="alert">
      <p class="flex items-center gap-2 text-sm text-destructive"><Icon name="CircleAlert" :size="15" />{{ t('permissions.loadFailed') }}</p>
      <Button variant="outline" size="sm" @click="LS.load()">{{ t('permissions.retry') }}</Button>
    </div>
    <ListCard v-else :list="LS">
      <ListRows v-if="LS.rows.value.length" :list="LS" :rows="LS.rows.value" :columns="columns" :row-key="(p) => p.uuid" @open="(p) => (open = p)">
        <template #icon><span class="grid h-9 w-9 place-items-center rounded-lg bg-primary/10 text-primary"><Icon name="KeyRound" :size="16" /></span></template>
      </ListRows>
      <EmptyState v-else-if="filtered" variant="list" icon="SearchX" :title="t('permissions.noMatch')" :action="{ label: t('listToolbar.clearAll'), onClick: () => LS.clearAll() }" />
      <EmptyState v-else-if="!LS.loading.value" variant="list" icon="KeyRound" :title="t('permissions.empty')" />
    </ListCard>

    <Sheet :open="!!open" :title="open?.title || open?.name || ''" @update:open="(v) => { if (!v) open = null }">
      <div v-if="open" class="flex h-full min-h-0 flex-col" data-testid="permission-sheet">
        <div class="border-b p-4 pr-12">
          <p class="font-mono text-xs text-muted-foreground">{{ open.name }}</p>
          <h2 class="mt-0.5 font-semibold">{{ open.title || open.name }}</h2>
          <p class="text-sm text-muted-foreground">{{ open.module }}</p>
          <p v-if="open.description" class="mt-2 text-sm">{{ open.description }}</p>
        </div>
        <div class="grid gap-5 overflow-y-auto p-4 text-sm">
          <Skeleton v-if="roles === null && !failed" />
          <p v-else-if="failed" class="flex items-center gap-2 text-destructive" role="alert"><Icon name="CircleAlert" :size="15" />{{ t('permissions.sheet.failed') }}</p>
          <template v-else>
            <section>
              <h3 class="mb-1.5 text-xs font-medium text-muted-foreground">{{ t('permissions.sheet.roles', { n: roles!.length }) }}</h3>
              <ul v-if="roles!.length" class="grid gap-1.5">
                <li v-for="r in roles!" :key="r.uuid" class="flex items-center justify-between gap-3">
                  <RecordLink module="Roles" :value="{ id: r.uuid, uuid: r.uuid, label: r.name }" />
                  <span class="shrink-0 text-xs text-muted-foreground">{{ t('permissions.usersCount', { n: r.holders_count }, r.holders_count) }}</span>
                </li>
              </ul>
              <p v-else class="text-muted-foreground">{{ t('permissions.sheet.noRoles') }}</p>
            </section>
            <section v-if="canSeeUsers">
              <h3 class="mb-1.5 text-xs font-medium text-muted-foreground">{{ t('permissions.sheet.users', { n: users!.length }) }}</h3>
              <ul v-if="users!.length" class="divide-y rounded-lg border">
                <li v-for="u in users!" :key="u.uuid" class="px-3 py-2"><RecordLink module="Users" :value="{ id: u.uuid, uuid: u.uuid, label: u.name }" /></li>
              </ul>
              <p v-else class="text-muted-foreground">{{ t('permissions.sheet.noUsers') }}</p>
            </section>
            <p class="text-xs text-muted-foreground">{{ t('permissions.sheet.how') }}</p>
          </template>
        </div>
      </div>
    </Sheet>
  </div>
</template>
