<script setup lang="ts">
import { Button } from '@/components/ui/button'
import { Field } from '@/components/ui/field'
import { Input } from '@/components/ui/input'
import { Select } from '@/components/ui/select'
import { ref } from 'vue'

// Label, control, help, error; with an error the control is marked aria-invalid and drawn red
const name = ref('')
const type = ref('')
const shown = ref(true)
</script>

<template>
  <div class="grid max-w-sm gap-4">
    <Field label="Name" required help="As it appears on receipts." :error="shown ? 'Give it a name.' : ''"><Input v-model="name" placeholder="Dodoma Branch" /></Field>
    <Field label="Type" :error="shown ? 'Choose a type.' : ''"><Select v-model="type" :options="[{ value: 'branch', label: 'Branch' }, { value: 'store', label: 'Store' }]" placeholder="Select" /></Field>
    <Button size="sm" variant="outline" class="justify-self-start" @click="shown = !shown">{{ shown ? 'Clear the errors' : 'Show the errors' }}</Button>
  </div>
</template>
