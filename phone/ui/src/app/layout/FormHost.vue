<script setup lang="ts">
import { defineAsyncComponent, shallowRef, watch, type Component } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { modulePath } from '@/app/data'
import { closeForm, openFormState, useFormLink, type OpenForm } from '@/app/forms'

/*
 * The form opened with settings (openForm, or a link's form=), drawn as its module's sheet. Save does what `after` says:
 * stay (the sheet again, empty, for another), open (the new record's page) or back (closed).
 */
useFormLink()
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
</template>
