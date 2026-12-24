<script setup lang="ts">
import { FactSections, type FactSection } from '@/components/app/facts'

// A sample expense: its fields as the generator passes them; the same record full width and in a phone-wide box
const sections: FactSection[] = [
  { key: 'details', title: 'Details', facts: [
    { icon: 'Hash', label: 'Number', value: 'EX-2026-0001', mono: true },
    { icon: 'Calendar', label: 'Expense date', value: '10 Nov 2026', required: true },
    { icon: 'Phone', label: 'Recovery phone', value: '0700001237' },
    { icon: 'Mail', label: 'Email', value: 'amina.juma@kilima-retail.example' },
    { icon: 'Banknote', label: 'Total', value: '17,700', num: true },
    { icon: 'Tag', label: 'Payment method', value: 'M-Pesa' },
  ] },
  { key: 'links', title: 'Links', facts: [
    { icon: 'MapPin', label: 'Location', value: 'Kilima Retail' },
    { icon: 'Truck', label: 'Vendor', value: 'Mlimani Wholesalers' },
  ] },
  { key: 'notes', title: 'Notes', facts: [{ icon: 'AlignLeft', label: 'Description', value: 'Delivery to Kariakoo after 5 pm.\nThe driver waited 40 minutes at the gate.', long: true }] },
  { key: 'timeline', title: 'Timeline', facts: [
    { icon: 'CalendarPlus', label: 'Created', value: '21 Nov 2026, 20:25', required: true },
    { icon: 'UserRound', label: 'Created by', value: 'Amina Juma' },
    { icon: 'CalendarClock', label: 'Updated', value: '23 Nov 2026, 12:20' },
    { icon: 'UserRound', label: 'Updated by', value: 'Joseph Mrema' },
  ] },
]
</script>

<template>
  <div class="grid gap-6">
    <div data-testid="overview-demo-wide"><FactSections :sections="sections" /></div>
    <div class="max-w-[360px] rounded-xl border border-dashed p-2" data-testid="overview-demo-narrow"><FactSections :sections="sections" /></div>
  </div>
</template>
