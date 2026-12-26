<script setup lang="ts">
import { defineAsyncComponent, defineComponent, provide, shallowRef, watch, type Component } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { modulePath } from '@/app/data'
import { announceChange } from '@/app/dialogs/changes'
import { useRecordLink } from '@/app/dialogs/linkTo'
import { PICK_FORM, closeForm, closePickForm, openFormState, useFormLink, type OpenForm } from '@/app/forms'

/*
 * The form opened with settings (openForm, or a link's form=), drawn as its module's sheet. Save does what `after` says:
 * stay (the sheet again, empty, for another), open (the new record's page) or back (closed).
 *
 * Over it, or over a page's own form, the form a picker's create row opened (openPickForm): its own sheet on top, one
 * level deep (PICK_FORM: its pickers offer no create row). Its save is announced `by` it, so the picker that asked picks
 * the new record; closing it, saved or not, leaves the form underneath as it was.
 */
useFormLink()
// a link to a record (?open=, the web's record dialog) opens its page
useRecordLink()
const route = useRoute()
const router = useRouter()
const sheet = shallowRef<Component | null>(null)
const round = shallowRef(0)
watch(
  () => openFormState.current,
  (open: OpenForm | null) => {
    sheet.value = open ? defineAsyncComponent(open.component) : null
    round.value++
  },
)

// a sheet emits close right after saved: what `after` said wins, so that close is not the user's
let justSaved = false
function closed() {
  if (justSaved) justSaved = false
  else closeForm()
}

function saved(record?: { uuid?: string } | null) {
  const open = openFormState.current
  if (!open) return
  justSaved = true
  const after = open.context.after
  if (after === 'stay') {
    round.value++
    return
  }
  closeForm(record ?? null)
  if (after === 'open' && record?.uuid) void router.push(`/${String(route.params.org)}/${modulePath(open.module)}/${record.uuid}`)
}

/* ---- the picker's form on top */

const pickSheet = shallowRef<Component | null>(null)
const pickRound = shallowRef(0)
watch(
  () => openFormState.pick,
  (open) => {
    pickSheet.value = open ? defineAsyncComponent(open.component) : null
    pickRound.value++
  },
)
// what it holds knows it is a picker's form: its own pickers offer no create row
const PickScope = defineComponent({
  name: 'PickFormScope',
  setup(_, { slots }) {
    provide(PICK_FORM, true)
    return () => slots.default?.()
  },
})

// a sheet emits close right after saved: by then the form is closed, so that close changes nothing
const pickClosed = () => closePickForm()

function pickDone(record?: Record<string, unknown> | null) {
  const open = openFormState.pick
  if (!open) return
  const id = (record?.uuid ?? record?.id ?? null) as string | number | null
  if (id !== null) announceChange({ module: open.module, id, change: 'created', by: open.by, record: record ?? null })
  closePickForm(record ?? null)
}
</script>

<template>
  <component
    :is="sheet"
    v-if="sheet && openFormState.current"
    :key="round"
    :open="true"
    :row="null"
    :context="openFormState.current.context"
    v-bind="openFormState.current.props"
    @saved="saved"
    @close="closed"
  />
  <PickScope v-if="pickSheet && openFormState.pick" :key="`pick-${pickRound}`">
    <component :is="pickSheet" :open="true" :row="null" :context="openFormState.pick.context" v-bind="openFormState.pick.props" @saved="pickDone" @close="pickClosed" />
  </PickScope>
</template>
