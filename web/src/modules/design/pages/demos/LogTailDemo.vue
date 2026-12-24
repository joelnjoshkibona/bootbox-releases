<script setup lang="ts">
import { LogTail, type LogStatus } from '@/components/app/log-tail'
import { onBeforeUnmount, ref } from 'vue'

// Fed by a timer in this demo only: a line every 800 ms while live. In the app the lines come from useLogStream.
const SAMPLES = [
  '[2026-10-13 08:01:02] production.INFO: Invitation sent {"form":"cs-assessment-q4"}',
  '[2026-10-13 08:01:04] production.WARNING: Slow query (1240 ms) select * from "responses"',
  '[2026-10-13 08:01:09] production.ERROR: SQLSTATE[HY000]: General error: 1 no such table: jobs',
  '[2026-10-13 08:01:11] production.INFO: Scheduled task finished {"task":"attempts:expire"}',
]
const lines = ref<string[]>(SAMPLES.slice(0, 2))
const status = ref<LogStatus>('live')
let n = 2
const timer = setInterval(() => {
  if (status.value === 'live') lines.value = [...lines.value, SAMPLES[n++ % SAMPLES.length]]
}, 800)
onBeforeUnmount(() => clearInterval(timer))
</script>

<template>
  <LogTail
    :lines="lines"
    :status="status"
    :height="260"
    @pause="status = 'paused'"
    @resume="status = 'live'"
    @clear="lines = []"
    @reconnect="status = 'live'"
  />
</template>
