<script setup lang="ts">
import { computed, provide, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { mayOpenForm, parseForm, parseFormSettings, registeredForm, resolveContext, type FormContext } from '@/app/forms'
import { connection } from '@/app/lib/connection'
import { findLeafBySegment, orgPath } from '@/app/lib/menus'
import { useMenusStore } from '@/app/stores/menus'
import { formPageFrame } from '@/components/app/forms/pageFrame'

/*
 * A form as a full page, reached two ways:
 *  - Open full page on its dialog: /:org/form?form=locations.create&lock[parent_id]=…&draft=<key>
 *  - a form that opens as a page (`opens: 'page'` in its module's forms): /:org/invoices/create, /:org/invoices/<uuid>/edit,
 *    with the settings after it. Its record comes to the form as `context.prefill.id`.
 * The form draws itself through FormHost with `page`: the same fields, its status and actions in a sticky save bar.
 */
const route = useRoute()
const router = useRouter()
const menus = useMenusStore()
const org = computed(() => String(route.params.org ?? ''))
const own = computed(() => route.meta.form ?? '')
const want = computed(() => {
  if (!own.value) return parseForm(route.query)
  const input = parseFormSettings(route.query)
  const record = typeof route.params.record === 'string' ? route.params.record : ''
  return { id: own.value, input: record ? { ...input, prefill: { ...input.prefill, id: record } } : input }
})
const form = computed(() => (want.value ? registeredForm(want.value.id) : undefined))
const context = ref<FormContext | null>(null)
/* what the page shows depends on the form and its settings, not on every new object: a form in use is never drawn again */
watch(
  () => JSON.stringify([want.value, route.query.draft]),
  async (now) => {
    context.value = null
    const w = want.value
    if (!w || !registeredForm(w.id)) return
    if (!mayOpenForm(w.id)) {
      void router.replace(orgPath(org.value, '/')) // the toast has said why
      return
    }
    const draft = typeof route.query.draft === 'string' ? route.query.draft : ''
    const resolved = await resolveContext(w.id, w.input)
    if (now !== JSON.stringify([want.value, route.query.draft])) return // another form was asked for meanwhile
    // refused settings open the plain form, but an edit is still of its record
    const record = w.input.prefill?.id
    context.value = { ...resolved, prefill: record === undefined ? resolved.prefill : { ...resolved.prefill, id: record }, draft }
    // a new record's form may have asked the API nothing: a save or a search that finds no connection must not take it, and what is typed, off the screen
    if (record === undefined) connection.pageLoaded = true
  },
  { immediate: true },
)

/* a form that opens as a page: where Back goes (what opened it, else the module's list) and how wide it is */
const list = computed(() => orgPath(org.value, `/${form.value?.path ?? ''}`))
const back = computed(() => (typeof route.query.back === 'string' && route.query.back.startsWith(`/${org.value}/`) ? route.query.back : list.value))
provide(formPageFrame, computed(() => (own.value && form.value ? { width: form.value.width, bare: form.value.bare, list: list.value, listLabel: findLeafBySegment(menus.tree, form.value.path)?.leaf.title ?? '' } : null)))
/* the form is done or was closed. One that goes to its new record right after takes the place of this */
const onOpen = (open: boolean) => {
  if (!open && own.value) void router.push(back.value)
}
</script>

<template>
  <component :is="form.component" v-if="form && context" :key="form.id" :open="true" page :context="context" @update:open="onOpen" />
</template>
