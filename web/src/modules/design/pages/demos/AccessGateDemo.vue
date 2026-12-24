<script setup lang="ts">
import { NoAccess } from '@/components/app/states'
import { Tabs } from '@/components/ui/tabs'
import { accessFor, type ApiMenu } from '@/app/lib/menus'
import { computed, ref } from 'vue'

// The decision AccessGate makes, run on a sample menu tree: the same accessFor() the menus store uses.
const tree: ApiMenu[] = [{ id: 'roles', title: 'Roles', icon: 'Shield', route: 'roles', permission: 'Roles.list', permission_title: 'View roles' }]
const user = ref('allowed')
const segment = computed(() => (user.value === 'unknown' ? 'nothing-here' : 'roles'))
const can = (p: string) => user.value === 'allowed' && p === 'Roles.list'
const access = computed(() => accessFor(tree, segment.value, can))
const requested = ref(false)
</script>

<template>
  <div class="grid gap-3">
    <Tabs v-model="user" :items="[{ value: 'allowed', label: 'Has Roles.list' }, { value: 'denied', label: 'Lacks it' }, { value: 'unknown', label: 'Unknown page' }]" />
    <div class="rounded-xl border bg-card">
      <p v-if="access.kind === 'ok'" class="p-6 text-center text-sm">The page renders (default slot).</p>
      <p v-else-if="access.kind === 'unknown'" class="p-6 text-center text-sm text-muted-foreground">Not found page (404).</p>
      <NoAccess v-else :page="access.found.leaf.title" :permission="access.found.leaf.permission ?? undefined" :permission-label="access.found.leaf.permission_title ?? undefined" organization="Kilima Retail" :requested="requested" home-label="Go to Forms" @request="requested = true" />
    </div>
  </div>
</template>
