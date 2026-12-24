import { execFileSync } from 'node:child_process'
import { LOGS_DB, MAIN_DB } from './env'

/** Reads the e2e database through PHP's PDO (the same driver the API uses), so no sqlite CLI is needed. */
export function rows<T = Record<string, unknown>>(sql: string): T[] {
  const out = execFileSync('php', ['-r', 'echo json_encode((new PDO("sqlite:".$argv[1]))->query($argv[2])->fetchAll(PDO::FETCH_ASSOC));', '--', MAIN_DB, sql], { encoding: 'utf8' })
  return JSON.parse(out) as T[]
}

export const one = <T = Record<string, unknown>>(sql: string): T | undefined => rows<T>(sql)[0]

/** Empties the cache (it lives in the logs database), which holds the rate limiters' counters. The specs never fake application data. */
export function clearRateLimits(): void {
  execFileSync('php', ['-r', '(new PDO("sqlite:".$argv[1]))->exec("delete from cache");', '--', LOGS_DB])
}
