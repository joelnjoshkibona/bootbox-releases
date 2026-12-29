<script setup lang="ts">
import { EntryRows } from '@/components/app/entry-rows'
import { Field } from '@/components/ui/field'
import { Input } from '@/components/ui/input'
import { NumberInput } from '@/components/ui/number-input'
import { ref } from 'vue'

/* Goods received from one paper: every field is typed for every item. The second row shows its error. */
const blank = () => ({ name: '', qty: '', cost: '' })
const rows = ref([
  { id: 'r1', name: 'Printer paper A4, 500 sheets', qty: '40', cost: '9800' },
  { id: 'r2', name: 'Toner cartridge, black', qty: '', cost: '' },
])
const errors = { r2: 'Enter a quantity above 0.' }
</script>

<template>
  <EntryRows v-slot="{ row }" v-model="rows" :blank="blank" :errors="errors">
    <Field :id="`${row.id}-name`" label="Item" class="sm:col-span-2"><Input v-model="row.name" /></Field>
    <Field :id="`${row.id}-qty`" label="Quantity"><NumberInput v-model="row.qty" /></Field>
    <Field :id="`${row.id}-cost`" label="Cost"><NumberInput v-model="row.cost" :decimals="2" /></Field>
  </EntryRows>
</template>
