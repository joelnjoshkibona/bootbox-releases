<script setup lang="ts">
import { defineComponent, h } from 'vue'
import { addRecordModule } from '@/app/recordModules'
import { RecordLink } from '@/components/app/record-link'

/*
 * Record link (prototype DS_COMPONENTS "Record link"): a related record as a link. A module with a details page opens
 * it in a record dialog; one without keeps the side-sheet preview; no value shows a dash. It flows as text, so a long
 * name wraps word by word inside a sentence and the icon stays with the first word. Without the view permission it is
 * plain text with a lock; a deleted record is struck through, a missing one says so. The demo registers a sample module
 * with a page; "DesignUser" has none. The samples need no permission (`permission=""`), except the one shown
 * without it.
 */
const SamplePage = defineComponent({
  props: { embedId: String, embedTab: String },
  emits: ['update:embedTab', 'tabs', 'meta'],
  setup(p, { emit }) {
    emit('tabs', [{ key: 'overview', label: 'Overview' }, { key: 'history', label: 'History' }])
    emit('meta', { title: p.embedId === 'nzone' ? 'Northern Zone' : 'Moshi Branch, Kilimanjaro Road Office 2' })
    return () => h('p', { class: 'text-sm text-muted-foreground' }, `The ${p.embedTab} tab of the record's own details page.`)
  },
})
addRecordModule({ key: 'DesignLinkSample', path: 'design-link-sample', label: 'locations.curtain.show', page: SamplePage, permission: '' })
</script>

<template>
  <div class="grid gap-3 text-sm">
    <p>Parent: <RecordLink module="DesignLinkSample" permission="" :value="{ id: 'nzone', label: 'Northern Zone', sub: 'NZ' }" /> (a page: a record dialog)</p>
    <p>Admin: <RecordLink module="DesignUser" permission="" :value="{ id: 'omari', label: 'Omari Mwinyi', sub: 'Admin' }" /> (no page: the side sheet)</p>
    <p>Primary location: <RecordLink module="DesignLinkSample" permission="" :value="null" /> (empty)</p>
    <p>Approver: <RecordLink module="DesignLinkSample" permission="DesignLinkSample.view" :value="{ id: 'rehema', label: 'Rehema Mrema' }" /> (no permission)</p>
    <p>Old branch: <RecordLink module="DesignLinkSample" permission="" :value="{ id: 'kisutu', label: 'Kisutu Branch', deleted: true }" /> (deleted)</p>
    <p>Supplier: <RecordLink module="DesignLinkSample" permission="" :value="{ id: 'gone', label: '', missing: true }" /> (missing)</p>
    <p class="max-w-xs rounded-md border p-3">
      Rehema Mrema moved the request to <RecordLink module="DesignLinkSample" permission="" :value="{ id: 'njiro', label: 'Moshi Branch, Kilimanjaro Road Office 2', sub: 'MSH-02' }" tab="history" /> yesterday, and Amina Juma approved it.
    </p>
  </div>
</template>
