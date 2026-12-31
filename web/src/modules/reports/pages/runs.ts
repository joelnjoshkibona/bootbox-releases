import { fileNameFrom } from '@/components/app/list-card/exportList'
import { registerStatusMap } from '@/components/app/status-pill/types'
import { toast } from '@/components/app/toast'
import { API_URL, ApiError, apiContext, apiHeaders, apiHooks } from '@/app/lib/api'
import { refusal } from '@/app/lib/refused'
import { downloadFile } from '@/app/lib/shareFile'
import { reportsClient } from '@/modules/reports/pages/client'
import type { ReportRun } from '@/modules/reports/pages/report'

/* what the job page and My exports and reports share: the statuses' pills and downloading a run's file. */
registerStatusMap('reportRun', {
  pending: { label: 'reports.run.status.pending', cls: 'bg-muted text-muted-foreground', dot: 'bg-muted-foreground animate-pulse' },
  running: { label: 'reports.run.status.running', cls: 'bg-primary/10 text-foreground', dot: 'bg-primary animate-pulse' },
  completed: { label: 'reports.run.status.completed', cls: 'bg-c1/15 text-foreground', dot: 'bg-c1' },
  failed: { label: 'reports.run.status.failed', cls: 'bg-destructive/10 text-destructive', dot: 'bg-destructive' },
  canceled: { label: 'reports.run.status.canceled', cls: 'bg-muted text-muted-foreground', dot: 'bg-muted-foreground/60' },
  expired: { label: 'reports.run.status.expired', cls: 'bg-muted text-muted-foreground', dot: 'bg-muted-foreground/60' },
})

/** What a run's page asks of the API: the app's by default (reportsClient and downloadRun). */
export type RunPageClient = Pick<typeof reportsClient, 'showRun' | 'rerun' | 'cancelRun'> & { download: typeof downloadRun }

export const isWorking = (run: Pick<ReportRun, 'status'> | null | undefined) => run?.status === 'pending' || run?.status === 'running'

export const formatIcon = (format: string) => (format === 'xlsx' ? 'Sheet' : format === 'pdf' ? 'FileDown' : 'FileText')

/** Whole days until the file is deleted (0 on its last day). */
export function daysLeft(run: Pick<ReportRun, 'expires_at'>, now = Date.now()): number | null {
  if (!run.expires_at) return null
  return Math.max(0, Math.ceil((Date.parse(run.expires_at) - now) / 86_400_000))
}

/** Downloads a ready run's file with the user's token (the file is theirs alone) and says how it went. */
export async function downloadRun(run: ReportRun, t: (key: string) => string): Promise<void> {
  const name = run.result?.file ?? 'report'
  try {
    const res = await fetch(`${API_URL}${reportsClient.runDownloadPath(run.uuid)}`, { headers: apiHeaders('*/*') })
    if (res.status === 401 && apiContext.token) apiHooks.onUnauthorized?.()
    if (!res.ok) throw new ApiError(res.status, refusal(res.status, await res.json().catch(() => null)) ?? '')
    const file = fileNameFrom(res.headers.get('Content-Disposition')) ?? name
    downloadFile(await res.blob(), file)
    toast(t('reports.run.downloaded'), file, 'Download')
  } catch (e) {
    toast(t('reports.run.downloadFailed'), { description: (e instanceof ApiError && e.message) || name, icon: 'TriangleAlert', tone: 'danger' })
  }
}
