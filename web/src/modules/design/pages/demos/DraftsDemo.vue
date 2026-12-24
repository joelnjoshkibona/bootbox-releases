<script setup lang="ts">
import { DraftBanner, DraftStatus, MyDraftsSheet } from '@/components/app/drafts'
import { toast } from '@/components/app/toast'
import { Button } from '@/components/ui/button'
import { Icon } from '@/components/ui/icon'
import { provideDraftsClient, useFormDraft, type DraftRecord, type DraftsClient, type DraftSummary } from '@/app/composables/useDraft'
import { openModal } from '@/app/composables/useModal'
import { onMounted, reactive } from 'vue'

/*
 * Offline demo (prototype DS_COMPONENTS "Drafts"): an in-memory drafts store seeded with the
 * prototype's drafts. Create banner → picker; edit banner → Discard / Restore; footer states; My drafts.
 */
const hoursAgo = (h: number) => new Date(Date.now() - h * 3600e3).toISOString()
const rows = reactive<Array<DraftSummary & { payload: Record<string, unknown> }>>([
  { uuid: 'd1', module: 'Locations', form_type: 'create', record_key: 'k-loc-1', title: 'New location: Dodoma Branch', updated_at: hoursAgo(3), payload: { name: 'Dodoma Branch', code: 'DOD-01' } },
  { uuid: 'd3', module: 'Locations', form_type: 'create', record_key: 'k-loc-2', title: 'New location: Tanga Branch', updated_at: hoursAgo(26), payload: { name: 'Tanga Branch', code: 'TNG-01' } },
  { uuid: 'd2', module: 'Locations', form_type: 'edit', record_key: 'aru', title: 'Arusha Branch: details', updated_at: hoursAgo(2), payload: { phone: '+255 700 022 414' } },
])
const record = (r: (typeof rows)[number]): DraftRecord => ({ uuid: r.uuid, payload: r.payload, updated_at: r.updated_at })
const drop = (uuid: string) => {
  const i = rows.findIndex((r) => r.uuid === uuid)
  if (i >= 0) rows.splice(i, 1)
}
const client: DraftsClient = {
  async save(body) {
    let r = rows.find((x) => x.module === body.module && x.form_type === body.form_type && x.record_key === body.record_key)
    if (!r) rows.push((r = { uuid: `d${rows.length + 10}`, module: body.module, form_type: body.form_type, record_key: body.record_key, updated_at: '', payload: {} }))
    Object.assign(r, { payload: body.payload, title: body.title, updated_at: new Date().toISOString() })
    return { uuid: r.uuid }
  },
  async find(q) {
    const r = rows.find((x) => x.module === q.module && x.form_type === q.form_type && x.record_key === q.record_key)
    return r ? record(r) : null
  },
  async forContext(q) {
    return rows.filter((r) => r.module === q.module && r.form_type === 'create')
  },
  async mine() {
    return [...rows]
  },
  async discard(uuid) {
    drop(uuid)
  },
}
provideDraftsClient(client) // for MyDraftsSheet; this component's own drafts get the client directly

const createForm = reactive<Record<string, unknown>>({ name: '', code: '' })
const editForm = reactive<Record<string, unknown>>({ phone: '+255 700 033 121' })
const createDraft = useFormDraft({ client, module: 'Locations', title: () => `New location: ${createForm.name || 'Untitled'}`, getPayload: () => ({ ...createForm }), applyPayload: (p) => Object.assign(createForm, p) })
const editDraft = useFormDraft({ client, module: 'Locations', uuid: 'aru', title: () => 'Arusha Branch: details', getPayload: () => ({ ...editForm }), applyPayload: (p) => Object.assign(editForm, p) })

// Footer states, frozen for the style guide.
const saving = useFormDraft({ client, module: 'Demo', getPayload: () => ({}), applyPayload: () => undefined })
saving.state.value = 'saving'
const saved = useFormDraft({ client, module: 'Demo', getPayload: () => ({}), applyPayload: () => undefined })
saved.state.value = 'saved'
saved.savedAt.value = new Date().setHours(12, 41, 0, 0)

onMounted(() => {
  createDraft.arm()
  editDraft.arm()
})

const openMyDrafts = () => openModal(MyDraftsSheet, { organization: 'Kilima Retail', onResume: resume })
const resume = (d: DraftSummary) => toast(`Opening ${d.title || d.module}`, '', 'History')
</script>

<template>
  <div class="grid max-w-lg gap-3">
    <DraftBanner :draft="createDraft" />
    <DraftBanner :draft="editDraft" />
    <div class="flex flex-wrap items-center gap-4 text-xs text-muted-foreground">
      <DraftStatus :draft="saving" />
      <DraftStatus :draft="saved" />
      <Button variant="outline" size="sm" @click="openMyDrafts"><Icon name="FilePen" :size="14" />Open My drafts</Button>
    </div>
  </div>
</template>
