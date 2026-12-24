<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { parseForm, registeredForm, resolveContext, type FormContext } from '@/app/forms'

/*
 * A form as a full page: what Open full page on its dialog opens, with the same settings and its draft
 * (?form=locations.create&lock[parent_id]=…&draft=<key>). The form draws itself through FormHost with `page`: the same
 * fields, its status and actions in a sticky save bar.
 */
const route = useRoute()
const want = computed(() => parseForm(route.query))
const form = computed(() => (want.value ? registeredForm(want.value.id) : undefined))
const context = ref<FormContext | null>(null)
watch(
  want,
  async (w) => {
    context.value = null
    if (!w || !registeredForm(w.id)) return
    const draft = typeof route.query.draft === 'string' ? route.query.draft : ''
    context.value = { ...(await resolveContext(w.id, w.input)), draft }
  },
  { immediate: true },
)
</script>

<template>
  <component :is="form.component" v-if="form && context" :open="true" page :context="context" />
</template>
