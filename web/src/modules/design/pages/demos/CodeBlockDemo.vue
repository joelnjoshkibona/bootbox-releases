<script setup lang="ts">
import { CodeBlock } from '@/components/app/code-block'

// A JSON object (pretty-printed), a stack trace (vendor frames muted, line numbers), a long unbroken line inside a phone-width
// box (scrolls inside, or wraps with the toggle) and the empty state.
const payload = { run_id: 4821, job: 'App\\Jobs\\SendInvitations', attempts: 2, options: { queue: 'default', delay: 30 }, tags: ['mail', 'org:kilima-retail'] }
const trace = [
  'Illuminate\\Database\\QueryException: SQLSTATE[HY000]: General error: 1 no such table: jobs',
  '#0 /srv/bootbox/api/vendor/laravel/framework/src/Illuminate/Database/Connection.php(822): Illuminate\\Database\\Connection->runQueryCallback()',
  '#1 /srv/bootbox/api/vendor/laravel/framework/src/Illuminate/Database/Connection.php(779): Illuminate\\Database\\Connection->run()',
  '#2 /srv/bootbox/api/app/Project/Modules/System/QueueManager/Services/QueueRunService.php(48): Illuminate\\Database\\Connection->select()',
  '#3 {main}',
].join('\n')
const long = 'curl -X POST "https://bootbox.example/api/queue-manager/runs/4821/retry" -H "Authorization: Bearer 1|abcdefghijklmnopqrstuvwxyz0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ" -H "X-Organization: kilima-retail"'
</script>

<template>
  <div class="grid gap-4 md:grid-cols-2">
    <CodeBlock :value="payload" label="Payload" />
    <CodeBlock :value="trace" language="trace" label="Trace" :max-height="200" />
    <div class="max-w-[320px]"><CodeBlock :value="long" label="Long line (320px)" /></div>
    <CodeBlock :value="null" label="Output" empty-text="No output was recorded." />
  </div>
</template>
