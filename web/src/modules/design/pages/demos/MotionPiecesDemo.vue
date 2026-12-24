<script setup lang="ts">
import { ref } from 'vue'
import { Collapse, Num, TabPanel } from '@/components/app/motion'
import { Button } from '@/components/ui/button'

/*
 * Motion pieces (prototype DS_COMPONENTS "Motion pieces"): Num tweens a number to its new value (count: from 0 on first
 * view), Collapse opens and closes one v-if child, TabPanel fades a tab's content when the tab changes. With reduced
 * motion on, each shows its value at once. The Motion tab of this page has the tokens and the rest.
 */
const total = ref(1248500)
const users = ref(36)
const open = ref(false)
const tab = ref('overview')
const tabs = [
  { key: 'overview', label: 'Overview', text: 'Arusha Branch, in Northern Zone. 12 users work here.' },
  { key: 'users', label: 'Users', text: 'Amina Juma (Owner), Omari Mwinyi (Admin), Rehema Mrema (Viewer).' },
  { key: 'history', label: 'History', text: 'Amina Juma changed the name, 3 days ago.' },
]
const money = (n: number) => `TZS ${Math.round(n).toLocaleString('en-US')}`
</script>

<template>
  <div class="grid gap-5 sm:grid-cols-3">
    <div class="grid content-start gap-2">
      <p class="text-xs font-medium text-muted-foreground">Num</p>
      <p class="text-xl font-semibold"><Num :value="total" :format="money" /></p>
      <p class="text-sm"><Num :value="users" count /> users</p>
      <Button variant="outline" size="sm" class="w-fit" @click="(total += Math.round(Math.random() * 400000)), (users += 1)">Add</Button>
    </div>
    <div class="grid content-start gap-2">
      <p class="text-xs font-medium text-muted-foreground">Collapse</p>
      <Button variant="outline" size="sm" class="w-fit" @click="open = !open">{{ open ? 'Hide' : 'Show' }} the details</Button>
      <Collapse>
        <div v-if="open" class="rounded-md border p-3 text-sm text-muted-foreground">Opened and closed by height and fade: 180ms in, 135ms out.</div>
      </Collapse>
    </div>
    <div class="grid content-start gap-2">
      <p class="text-xs font-medium text-muted-foreground">TabPanel</p>
      <div class="flex gap-1">
        <Button v-for="x in tabs" :key="x.key" size="sm" :variant="tab === x.key ? 'secondary' : 'ghost'" @click="tab = x.key">{{ x.label }}</Button>
      </div>
      <TabPanel :name="tab"><p class="text-sm">{{ tabs.find((x) => x.key === tab)?.text }}</p></TabPanel>
    </div>
  </div>
</template>
