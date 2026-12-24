<script setup lang="ts">
import { NewOrgDialog, OrgAvatar } from '@/components/app/org-switcher'
import { Button } from '@/components/ui/button'
import { openModal } from '@/app/composables/useModal'

const emit = defineEmits<{ toast: [title: string] }>()
const orgs = [
  { name: 'Kilima Retail', accent: 'blue' },
  { name: 'Kilima Wholesale', accent: 'amber' },
  { name: 'Pwani Agro Dealers', accent: 'teal' },
]
// "kilima-retail" is taken, every other address is free.
const checkSlug = (slug: string) => new Promise<boolean>((r) => setTimeout(() => r(slug !== 'kilima-retail'), 400))
function newOrg() {
  const m = openModal(NewOrgDialog, {
    checkSlug,
    onCreate: (o: { name: string }) => {
      m.close()
      emit('toast', `Created ${o.name}`)
    },
  })
}
</script>

<template>
  <div class="grid gap-4">
    <div class="flex flex-wrap items-center gap-3"><template v-for="o in orgs" :key="o.name"><OrgAvatar :org="o" size="sm" /><OrgAvatar :org="o" /><OrgAvatar :org="o" size="lg" /></template></div>
    <div><Button variant="outline" @click="newOrg">New organization</Button></div>
  </div>
</template>
