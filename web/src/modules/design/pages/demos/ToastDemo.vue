<script setup lang="ts">
import { toast } from '@/components/app/toast'
import { Button } from '@/components/ui/button'
import { Icon } from '@/components/ui/icon'
import { Tooltip } from '@/components/ui/tooltip'

function withActions() {
  toast('Excel (.xlsx) ready', {
    description: 'Download link valid for 24 hours. Also emailed to you.',
    icon: 'FileSpreadsheet',
    duration: 10000,
    actions: [
      { label: 'Download', onClick: () => toast('Downloading', 'cs-assessment.xlsx', 'Download') },
      { label: 'View', onClick: () => toast('Opening the export') },
    ],
  })
}
</script>

<template>
  <div class="flex flex-wrap items-center gap-2">
    <Tooltip content="Copy responder link"><Button variant="outline" size="icon" aria-label="Copy link"><Icon name="Link" /></Button></Tooltip>
    <Button variant="outline" @click="toast('Link copied', 'https://bootbox.uzasystems.com/f/cs-assessment-q4', 'Link')">Show toast</Button>
    <Button variant="outline" @click="withActions">Toast with actions</Button>
  </div>
</template>
