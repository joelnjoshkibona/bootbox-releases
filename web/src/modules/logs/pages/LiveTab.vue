<script setup lang="ts">
import { LogTail, useLogStream } from '@/components/app/log-tail'
import { logsClient } from '@/app/lib/logs'

/*
 * Logs → Live: the server log, tailed over SSE (GET /logs/stream). This component exists only while the Live tab is
 * shown; useLogStream connects when it mounts and aborts the request when it unmounts (leaving the tab or the page).
 */
const { lines, status, pause, resume, clear, reconnect } = useLogStream(logsClient().streamPath ?? '/logs/stream')
</script>

<template>
  <LogTail :lines="lines" :status="status" @pause="pause" @resume="resume" @clear="clear" @reconnect="reconnect" />
</template>
