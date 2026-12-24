<script setup lang="ts">
import { declaredSections } from '@/app/extensions'
import { modules } from '@/app/modules'
import { useAuthStore } from '@/app/stores/auth'
import { computed, defineAsyncComponent, type Component } from 'vue'

/*
 * A record page's Overview, section by section: the page's own sections (its `#section-<key>` slots, in `own` order)
 * and the ones other modules declare for it (extendModule(key, { record: { sections } })), placed after the section
 * they name, hidden or moved first by key. A declared section gets `record` and `record-id`.
 *
 *   <RecordSections module="Users" :own="['profile', 'access']" :record="user" :record-id="uuid">
 *     <template #section-profile>…</template>
 *   </RecordSections>
 */
const props = defineProps<{ module: string; own: string[]; record: Record<string, unknown> | null; recordId: string }>()
const auth = useAuthStore()

const asComponent = (c: Component | (() => Promise<Component | { default: Component }>)): Component =>
  typeof c === 'function' && !('setup' in c) && !('render' in c) ? defineAsyncComponent(c as () => Promise<Component>) : (c as Component)

const sections = computed(() =>
  declaredSections(props.module, props.own, modules, { can: (p) => auth.can(p), feature: (f) => auth.feature(f) }).map((s) => ({ key: s.key, component: s.component ? asComponent(s.component) : null })),
)
</script>

<template>
  <template v-for="s in sections" :key="s.key">
    <component :is="s.component" v-if="s.component" :record="record" :record-id="recordId" :data-section="s.key" />
    <slot v-else :name="`section-${s.key}`" />
  </template>
</template>
