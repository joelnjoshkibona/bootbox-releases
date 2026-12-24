export type LogStatus = 'connecting' | 'live' | 'paused' | 'ended' | 'error'
export type LineTone = 'error' | 'warning' | null

/** Laravel log lines read `[2026-10-13 08:01:02] production.ERROR: message`. */
export function lineTone(line: string): LineTone {
  if (/\.(ERROR|CRITICAL|ALERT|EMERGENCY)\b|\bERROR:/.test(line)) return 'error'
  if (/\.WARNING\b/.test(line)) return 'warning'
  return null
}

/**
 * Splits streamed text into whole lines. `partial` is the unfinished line carried over from the previous chunk;
 * the returned `partial` is the new unfinished tail (a line is complete once its newline arrives).
 */
export function splitChunk(partial: string, chunk: string): { lines: string[]; partial: string } {
  const parts = (partial + chunk).split('\n')
  const rest = parts.pop() ?? ''
  return { lines: parts.map((l) => (l.endsWith('\r') ? l.slice(0, -1) : l)), partial: rest }
}

/**
 * An incremental Server-Sent Events parser: feed it decoded text in any chunking, it calls onData with each event's data.
 * Comment lines (`: heartbeat`) and fields other than data are ignored.
 */
export function createSseParser(onData: (data: string) => void) {
  let buffer = ''
  let data: string[] = []

  function line(l: string) {
    if (l === '') {
      if (data.length) onData(data.join('\n'))
      data = []
    } else if (l.startsWith('data:')) {
      data.push(l.slice(5).replace(/^ /, ''))
    }
  }

  return {
    push(text: string) {
      buffer += text
      let i: number
      while ((i = buffer.indexOf('\n')) >= 0) {
        const l = buffer.slice(0, i)
        buffer = buffer.slice(i + 1)
        line(l.endsWith('\r') ? l.slice(0, -1) : l)
      }
    },
  }
}
