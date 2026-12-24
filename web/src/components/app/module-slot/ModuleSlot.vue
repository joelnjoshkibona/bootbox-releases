<script setup lang="ts">
import { slotFillers, type SlotName } from '@/app/extensions'
import { modules } from '@/app/modules'
import { computed, defineAsyncComponent, useAttrs, type Component } from 'vue'

/*
 * One of the platform's named places (ModuleDefinition.slots): draws what the modules put there, in module order, each
 * given this element's attributes as props; with nothing there it draws its own content (the platform's).
 *
 *   <ModuleSlot name="approvals.subject" :request="req" :subject="req.subject" />
 *   <ModuleSlot name="signIn.brand"><BrandPanel /></ModuleSlot>
 */
defineOptions({ inheritAttrs: false })
const props = defineProps<{ name: SlotName }>()
const attrs = useAttrs()

const loaded = new Map<unknown, Component>()
const asComponent = (c: unknown): Component => {
  if (!loaded.has(c)) loaded.set(c, typeof c === 'function' && !('setup' in c) && !('render' in c) ? defineAsyncComponent(c as () => Promise<Component>) : (c as Component))
  return loaded.get(c)!
}
const fillers = computed(() =>
  slotFillers(props.name, modules)
    .filter((f) => !f.when || f.when(attrs))
    .map((f, n) => ({ key: `${f.from}:${n}`, component: asComponent(f.component) })),
)
</script>

<template>
  <template v-if="fillers.length">
    <component :is="f.component" v-for="f in fillers" :key="f.key" v-bind="attrs" :data-slot="name" />
  </template>
  <slot v-else />
</template>
